<?php

namespace App\Http\Controllers;

use App\Services\AI\GrokAiClient;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class TwelliumBillingCompareController extends Controller
{
    private const TEMP_DIR = 'twellium_compare';
    private const EXPORTS_DIR = 'twellium_compare_exports';

    public function index()
    {
        return Inertia::render('Twelliumpay/BillingCompare', [
            'availableMonths' => $this->getAvailableTwelliumMonths(),
            'availableCompanies' => $this->getAvailableEmployeeCompanies(),
            'generatedFiles' => $this->listGeneratedFiles(),
        ]);
    }

    public function searchEmployees(Request $request)
    {
        $q = trim((string) $request->input('q', ''));
        $company = trim((string) $request->input('company', 'all'));

        if (mb_strlen($q) < 2) {
            return response()->json(['employees' => []]);
        }

        if (!Schema::hasTable('newemployeedata')) {
            return response()->json(['employees' => []]);
        }

        $query = DB::table('newemployeedata')
            ->select(['staffid', 'employeename', 'company', 'shop', 'position'])
            ->whereNotNull('staffid')
            ->where('staffid', '!=', '')
            ->where(function ($sub) use ($q) {
                $sub->where('employeename', 'LIKE', "%{$q}%")
                    ->orWhere('staffid', 'LIKE', "%{$q}%");
            });

        if ($company === 'twellium_kumasi') {
            $query->where(function ($sub) {
                $sub->where('company', 'LIKE', '%twellium%')
                    ->orWhere('staffid', 'LIKE', 'SBPTWLM%');
            })->whereRaw("LOWER(COALESCE(company, '')) NOT LIKE '%accra%'");
        } elseif ($company === 'twellium_auto') {
            $query->where(function ($sub) {
                $sub->where('company', 'LIKE', '%twellium%')
                    ->orWhere('staffid', 'LIKE', 'SBPTWLM%');
            });
        } elseif ($company !== '' && $company !== 'all') {
            $query->where(function ($sub) use ($company) {
                $sub->where('company', $company)
                    ->orWhere('company', 'LIKE', "%{$company}%");
            });
        }

        $employees = $query->orderBy('employeename')->limit(25)->get();

        return response()->json([
            'employees' => $employees,
        ]);
    }

    public function analyze(Request $request)
    {
        $sourceMode = $request->input('source_mode', 'employee_db');

        $request->validate([
            'source_mode' => ['nullable', 'in:employee_db,database,excel'],
            'doc1' => ['required', 'file', 'mimes:xlsx,xls', 'max:20480'],
            'company' => ['nullable', 'string', 'max:150'],
            'month' => [$sourceMode === 'database' ? 'required' : 'nullable', 'date_format:Y-m'],
            'doc2' => [$sourceMode === 'excel' ? 'required' : 'nullable', 'file', 'mimes:xlsx,xls', 'max:20480'],
        ]);

        $this->cleanupOldTempFiles();

        $token = (string) Str::uuid();
        $dir = storage_path('app/private/' . self::TEMP_DIR);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $doc1Ext = $request->file('doc1')->getClientOriginalExtension() ?: 'xlsx';
        $doc1Path = $dir . '/' . $token . '_doc1.' . $doc1Ext;
        $request->file('doc1')->move($dir, $token . '_doc1.' . $doc1Ext);

        $doc2Path = null;
        try {
            $doc1Parsed = $this->parseDoc1($doc1Path);

            if ($sourceMode === 'employee_db') {
                $doc2Parsed = $this->loadFromEmployeeDatabase($request->input('company', 'twellium_kumasi'));
                $doc2Filename = $doc2Parsed['sheet_name'];
            } elseif ($sourceMode === 'database') {
                $doc2Parsed = $this->loadFromDatabase($request->input('month'));
                $doc2Filename = $doc2Parsed['sheet_name'];
            } else {
                $doc2Ext = $request->file('doc2')->getClientOriginalExtension() ?: 'xlsx';
                $doc2Path = $dir . '/' . $token . '_doc2.' . $doc2Ext;
                $request->file('doc2')->move($dir, $token . '_doc2.' . $doc2Ext);
                $doc2Parsed = $this->parseDoc2($doc2Path);
                $doc2Filename = $request->file('doc2')->getClientOriginalName();
            }
        } catch (\Throwable $e) {
            @unlink($doc1Path);
            if ($doc2Path) {
                @unlink($doc2Path);
            }
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        $isOvertime = ($doc1Parsed['doc1_type'] ?? 'billing') === 'overtime';

        $comparison = $this->compareDocuments(
            $doc1Parsed['rows'],
            $doc2Parsed['rows'],
            !$isOvertime && (bool) ($doc2Parsed['has_financials'] ?? true)
        );

        $meta = [
            'doc1_path' => $doc1Path,
            'doc1_type' => $doc1Parsed['doc1_type'] ?? 'billing',
            'doc1_sheet_name' => $doc1Parsed['sheet_name'] ?? null,
            'doc1_header_row' => $doc1Parsed['header_row'],
            'doc1_header_rows' => $doc1Parsed['header_rows'] ?? [$doc1Parsed['header_row']],
            'doc1_id_col' => $doc1Parsed['id_col'],
            'doc1_name_col' => $doc1Parsed['name_col'] ?? 'C',
            'status_col' => $doc1Parsed['status_col'] ?? 'V',
            'orig_id_col' => $doc1Parsed['orig_id_col'] ?? 'W',
            'secondary_sheets' => $doc1Parsed['secondary_sheets'] ?? [],
            'doc1_filename' => $request->file('doc1')->getClientOriginalName(),
            'doc2_filename' => $doc2Filename,
            'matches' => $comparison['matches_map'],
            'unmatched_doc1_rows' => $comparison['unmatched_doc1_rows'],
            'unmatched_doc1_details' => array_values(array_filter(
                $comparison['rows'],
                fn ($r) => $r['match_type'] === 'unmatched'
            )),
            'unmatched_doc2_details' => $comparison['unmatched_doc2'],
            'summary' => $comparison['summary'],
            'shifted_covid_detected' => $doc2Parsed['shifted_covid_detected'],
            'sample_diffs' => array_slice(array_values(array_filter(
                $comparison['rows'],
                fn ($r) => $r['has_diffs']
            )), 0, 15),
        ];
        file_put_contents($dir . '/' . $token . '_meta.json', json_encode($meta));

        return response()->json([
            'token' => $token,
            'source_mode' => $sourceMode,
            'doc1_meta' => $doc1Parsed['meta'],
            'doc2_meta' => [
                'sheet_name' => $doc2Parsed['sheet_name'],
                'total_rows' => count($doc2Parsed['rows']),
                'shifted_covid_detected' => $doc2Parsed['shifted_covid_detected'],
            ],
            'summary' => $comparison['summary'],
            'rows' => $comparison['rows'],
            'unmatched_doc2' => $comparison['unmatched_doc2'],
            'doc2_options' => array_map(fn ($r) => [
                'staff_id' => $r['staff_id'],
                'name' => $r['name'],
                'department' => $r['department'],
            ], $doc2Parsed['rows']),
        ]);
    }

    public function aiAssist(Request $request, GrokAiClient $ai)
    {
        $request->validate([
            'token' => ['required', 'string'],
        ]);

        if (!$ai->isConfigured()) {
            return response()->json([
                'message' => 'AI is not configured. Please set GROK_API_KEY in .env to enable AI matching & audit.',
            ], 422);
        }

        $token = basename($request->input('token'));
        $metaPath = storage_path('app/private/' . self::TEMP_DIR . '/' . $token . '_meta.json');
        if (!is_file($metaPath)) {
            return response()->json(['message' => 'Session expired. Please re-upload and compare both files.'], 404);
        }

        $meta = json_decode(file_get_contents($metaPath), true);
        $unmatchedDoc1 = array_slice($meta['unmatched_doc1_details'] ?? [], 0, 40);
        $unmatchedDoc2 = array_slice($meta['unmatched_doc2_details'] ?? [], 0, 80);

        $doc1Slim = array_map(fn ($r) => [
            'row_number' => $r['row_number'],
            'doc1_id' => $r['doc1_id'],
            'name' => $r['doc1_name'],
            'department' => $r['department'],
            'role' => $r['role'],
            'basic' => $r['doc1_basic'],
        ], $unmatchedDoc1);

        $doc2Slim = array_map(fn ($r) => [
            'staff_id' => $r['staff_id'],
            'name' => $r['name'],
            'department' => $r['department'],
            'basic' => $r['basic'],
        ], $unmatchedDoc2);

        $diffSamples = array_map(fn ($r) => [
            'name' => $r['doc1_name'],
            'diffs' => $r['diffs'],
        ], $meta['sample_diffs'] ?? []);

        $systemPrompt = <<<'PROMPT'
You are an expert HR Payroll & Billing Reconciliation Auditor for SBP Africa (Twellium account).
You are given:
1. Summary counts of comparing Document 1 (Client Billing Sheet) vs Document 2 (Master Payroll/C2C Sheet).
2. Unmatched employees from Document 1 (each with row_number, doc1_id, name, department, role, basic).
3. Unmatched employees from Document 2 (each with staff_id like SBPTWLM..., name, department, basic).
4. Sample figure discrepancies from matched rows.

Your tasks:
A) Match any unmatched Doc 1 employees to unmatched Doc 2 employees where they are clearly the same person despite spelling variations, initials, middle-name differences, or name order, especially when basic salary or department/role aligns. Never guess wildly; only suggest matches with >= 70 confidence.
B) Provide a concise executive audit summary (3-5 short bullet points) highlighting match quality, why figures differ (e.g., WHT, Food Allowance, SSNIT eligibility, shifted COVID column), and what the user should verify before exporting.

Return strictly valid JSON with this exact schema:
{
  "audit_summary": ["string", ...],
  "suggested_matches": [
    {
      "row_number": 123,
      "doc2_staff_id": "SBPTWLM...",
      "doc2_name": "NAME IN DOC 2",
      "confidence": 92,
      "reason": "Short explanation"
    }
  ]
}
PROMPT;

        $userPayload = json_encode([
            'summary' => $meta['summary'] ?? [],
            'shifted_covid_detected' => $meta['shifted_covid_detected'] ?? false,
            'unmatched_doc1' => $doc1Slim,
            'unmatched_doc2_candidates' => $doc2Slim,
            'sample_figure_diffs' => $diffSamples,
        ], JSON_UNESCAPED_UNICODE);

        $aiResult = $ai->chatJson($systemPrompt, $userPayload, 0.1);
        if ($aiResult === null) {
            return response()->json([
                'message' => 'AI service did not return a valid response. Please try again.',
            ], 502);
        }

        // Validate suggested_matches against actual doc1 row numbers & doc2 staff IDs
        $validDoc1Rows = array_flip(array_column($unmatchedDoc1, 'row_number'));
        $validDoc2Ids = [];
        foreach ($unmatchedDoc2 as $r2) {
            $validDoc2Ids[$r2['staff_id']] = $r2['name'];
        }

        $cleanMatches = [];
        foreach ($aiResult['suggested_matches'] ?? [] as $m) {
            $rowNum = $m['row_number'] ?? null;
            $staffId = trim((string) ($m['doc2_staff_id'] ?? ''));
            if ($rowNum !== null && isset($validDoc1Rows[$rowNum]) && isset($validDoc2Ids[$staffId])) {
                $cleanMatches[] = [
                    'row_number' => (int) $rowNum,
                    'doc2_staff_id' => $staffId,
                    'doc2_name' => $validDoc2Ids[$staffId],
                    'confidence' => (int) ($m['confidence'] ?? 80),
                    'reason' => (string) ($m['reason'] ?? 'Name & salary/role match'),
                ];
            }
        }

        return response()->json([
            'audit_summary' => array_values(array_filter(array_map('strval', $aiResult['audit_summary'] ?? []))),
            'suggested_matches' => $cleanMatches,
        ]);
    }

    public function export(Request $request)
    {
        $request->validate([
            'token' => ['required', 'string'],
            'overrides' => ['nullable', 'array'],
        ]);

        $token = basename($request->input('token'));
        $metaPath = storage_path('app/private/' . self::TEMP_DIR . '/' . $token . '_meta.json');
        if (!is_file($metaPath)) {
            return response()->json(['message' => 'Session expired. Please re-upload and analyze both files.'], 404);
        }

        $meta = json_decode(file_get_contents($metaPath), true);
        $doc1Path = $meta['doc1_path'] ?? '';
        if (!is_file($doc1Path)) {
            return response()->json(['message' => 'Original Document 1 file not found. Please re-upload.'], 404);
        }

        $overrides = $request->input('overrides', []);
        $matchesMap = $meta['matches'] ?? [];
        foreach ($overrides as $rowNum => $newStaffId) {
            if (is_string($newStaffId) && trim($newStaffId) !== '') {
                $matchesMap[(string) $rowNum] = trim($newStaffId);
            }
        }

        $reader = IOFactory::createReaderForFile($doc1Path);
        $spreadsheet = $reader->load($doc1Path);

        $doc1Type = $meta['doc1_type'] ?? 'billing';
        $primarySheetName = $meta['doc1_sheet_name'] ?? null;
        $sheet = ($primarySheetName && $spreadsheet->sheetNameExists($primarySheetName))
            ? $spreadsheet->getSheetByName($primarySheetName)
            : $spreadsheet->getActiveSheet();

        $headerRow = (int) ($meta['doc1_header_row'] ?? 6);
        $headerRows = $meta['doc1_header_rows'] ?? [$headerRow];
        $idCol = $meta['doc1_id_col'] ?? 'B';
        $nameCol = $meta['doc1_name_col'] ?? 'C';

        $statusCol = $meta['status_col'] ?? 'V';
        $origIdCol = $meta['orig_id_col'] ?? 'W';

        foreach ($headerRows as $hRow) {
            $hRowInt = (int) $hRow;
            $sheet->setCellValue($statusCol . $hRowInt, 'MATCH_STATUS');
            $sheet->setCellValue($origIdCol . $hRowInt, 'ORIGINAL_DOC1_ID');
            $headerRange = $statusCol . $hRowInt . ':' . $origIdCol . $hRowInt;
            $sheet->getStyle($headerRange)->getFont()->setBold(true);
            if ($doc1Type === 'overtime') {
                $sheet->getStyle($headerRange)->applyFromArray([
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FF1F5F8B'],
                    ],
                ]);
                $sheet->getStyle($headerRange)->getFont()->getColor()->setARGB('FFFFFFFF');
            }
        }
        $sheet->getColumnDimension($statusCol)->setWidth(24);
        $sheet->getColumnDimension($origIdCol)->setWidth(22);

        $allEmployeeRows = array_unique(array_merge(
            array_keys($matchesMap),
            array_map('strval', $meta['unmatched_doc1_rows'] ?? [])
        ));

        $oldIdToNewId = [];
        $nameToNewId = [];

        foreach ($allEmployeeRows as $rowStr) {
            $rowNum = (int) $rowStr;
            $origId = trim((string) $sheet->getCell($idCol . $rowNum)->getValue());
            $empName = trim((string) $sheet->getCell($nameCol . $rowNum)->getValue());
            $sheet->setCellValue($origIdCol . $rowNum, $origId);

            if (isset($matchesMap[$rowStr]) && $matchesMap[$rowStr] !== '') {
                $newId = $matchesMap[$rowStr];
                $sheet->setCellValue($idCol . $rowNum, $newId);
                $sheet->setCellValue($statusCol . $rowNum, 'MATCHED');

                if ($origId !== '') {
                    $oldIdToNewId[strtoupper($origId)] = $newId;
                }
                if ($empName !== '') {
                    $nameToNewId[$this->normalizeName($empName)] = $newId;
                }
            } else {
                // Flag unmatched rows visually and in status column
                $sheet->setCellValue($statusCol . $rowNum, 'UNMATCHED - FLAG');
                $sheet->getStyle('A' . $rowNum . ':' . $origIdCol . $rowNum)->applyFromArray([
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FFFEE2E2'],
                    ],
                ]);
                $sheet->getStyle($statusCol . $rowNum)->getFont()->getColor()->setARGB('FFB91C1C');
                $sheet->getStyle($statusCol . $rowNum)->getFont()->setBold(true);
            }
        }

        // Update any secondary sheets (e.g. "Policy Component Audit" in Overtime workbooks)
        foreach ($meta['secondary_sheets'] ?? [] as $sec) {
            $secName = $sec['sheet_name'] ?? '';
            if ($secName === '' || !$spreadsheet->sheetNameExists($secName)) {
                continue;
            }
            $secSheet = $spreadsheet->getSheetByName($secName);
            $secHeaderRow = (int) ($sec['header_row'] ?? 1);
            $secIdCol = $sec['id_col'] ?? 'B';
            $secNameCol = $sec['name_col'] ?? 'C';
            $secStatusCol = $sec['status_col'] ?? 'Q';
            $secOrigIdCol = $sec['orig_id_col'] ?? 'R';

            $secHeaderRange = $secStatusCol . $secHeaderRow . ':' . $secOrigIdCol . $secHeaderRow;
            $secSheet->setCellValue($secStatusCol . $secHeaderRow, 'MATCH_STATUS');
            $secSheet->setCellValue($secOrigIdCol . $secHeaderRow, 'ORIGINAL_DOC1_ID');
            $secSheet->getStyle($secHeaderRange)->getFont()->setBold(true);
            $secSheet->getStyle($secHeaderRange)->applyFromArray([
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FF1F5F8B'],
                ],
            ]);
            $secSheet->getStyle($secHeaderRange)->getFont()->getColor()->setARGB('FFFFFFFF');
            $secSheet->getColumnDimension($secStatusCol)->setWidth(24);
            $secSheet->getColumnDimension($secOrigIdCol)->setWidth(22);

            $highestRow = $secSheet->getHighestDataRow();
            for ($r = $secHeaderRow + 1; $r <= $highestRow; $r++) {
                $origId = trim((string) $secSheet->getCell($secIdCol . $r)->getValue());
                $empName = trim((string) $secSheet->getCell($secNameCol . $r)->getValue());
                if ($origId === '' && $empName === '') {
                    continue;
                }

                $secSheet->setCellValue($secOrigIdCol . $r, $origId);
                $matchedId = ($origId !== '' && isset($oldIdToNewId[strtoupper($origId)]))
                    ? $oldIdToNewId[strtoupper($origId)]
                    : ($empName !== '' ? ($nameToNewId[$this->normalizeName($empName)] ?? null) : null);

                if ($matchedId !== null && $matchedId !== '') {
                    $secSheet->setCellValue($secIdCol . $r, $matchedId);
                    $secSheet->setCellValue($secStatusCol . $r, 'MATCHED');
                } else {
                    $secSheet->setCellValue($secStatusCol . $r, 'UNMATCHED - FLAG');
                    $secSheet->getStyle('A' . $r . ':' . $secOrigIdCol . $r)->applyFromArray([
                        'fill' => [
                            'fillType' => Fill::FILL_SOLID,
                            'startColor' => ['argb' => 'FFFEE2E2'],
                        ],
                    ]);
                    $secSheet->getStyle($secStatusCol . $r)->getFont()->getColor()->setARGB('FFB91C1C');
                    $secSheet->getStyle($secStatusCol . $r)->getFont()->setBold(true);
                }
            }
        }

        $exportDir = storage_path('app/private/' . self::EXPORTS_DIR);
        if (!is_dir($exportDir)) {
            mkdir($exportDir, 0755, true);
        }

        $prefix = $doc1Type === 'overtime' ? 'twellium_overtime_matched_' : 'twellium_billing_matched_';
        $filename = $prefix . now()->format('Ymd_His') . '.xlsx';
        $exportPath = $exportDir . '/' . $filename;
        $writer = new Xlsx($spreadsheet);
        $writer->save($exportPath);

        return response()->download($exportPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function listDownloads()
    {
        return response()->json([
            'files' => $this->listGeneratedFiles(),
        ]);
    }

    public function downloadFile(string $filename)
    {
        $safeName = basename($filename);
        if (!str_ends_with(strtolower($safeName), '.xlsx')) {
            abort(404);
        }

        $path = storage_path('app/private/' . self::EXPORTS_DIR . '/' . $safeName);
        if (!is_file($path)) {
            abort(404, 'Generated file not found.');
        }

        return response()->download($path, $safeName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function deleteFile(string $filename)
    {
        $safeName = basename($filename);
        if (!str_ends_with(strtolower($safeName), '.xlsx')) {
            return response()->json(['message' => 'Invalid file name.'], 422);
        }

        $path = storage_path('app/private/' . self::EXPORTS_DIR . '/' . $safeName);
        if (is_file($path)) {
            @unlink($path);
        }

        return response()->json([
            'message' => 'File deleted.',
            'files' => $this->listGeneratedFiles(),
        ]);
    }

    public function deleteSession(string $token)
    {
        $safeToken = basename($token);
        $dir = storage_path('app/private/' . self::TEMP_DIR);
        foreach (glob($dir . '/' . $safeToken . '_*') ?: [] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        return response()->json(['message' => 'Comparison session cleared.']);
    }

    private function listGeneratedFiles(): array
    {
        $dir = storage_path('app/private/' . self::EXPORTS_DIR);
        if (!is_dir($dir)) {
            return [];
        }

        $files = [];
        foreach (glob($dir . '/*.xlsx') ?: [] as $path) {
            if (!is_file($path)) {
                continue;
            }
            $files[] = [
                'filename' => basename($path),
                'size_bytes' => filesize($path) ?: 0,
                'created_at' => date('Y-m-d H:i:s', filemtime($path) ?: time()),
                'mtime' => filemtime($path) ?: 0,
            ];
        }

        usort($files, fn ($a, $b) => $b['mtime'] <=> $a['mtime']);
        return array_map(fn ($f) => [
            'filename' => $f['filename'],
            'size_bytes' => $f['size_bytes'],
            'created_at' => $f['created_at'],
        ], $files);
    }

    private function getAvailableTwelliumMonths(): array
    {
        $months = [];
        try {
            $tables = DB::select("SHOW TABLES LIKE 'twellium%'");
            foreach ($tables as $t) {
                $name = (string) array_values((array) $t)[0];
                if (preg_match('/^twellium([a-z]+)(\d{2})$/', $name, $m)) {
                    try {
                        $date = Carbon::createFromFormat('F y', ucfirst($m[1]) . ' ' . $m[2]);
                        $months[] = [
                            'month' => $date->format('Y-m'),
                            'label' => $date->format('F Y'),
                            'table' => $name,
                        ];
                    } catch (\Throwable) {
                        // Ignore non-monthly tables
                    }
                }
            }
        } catch (\Throwable) {
            return [];
        }

        usort($months, fn ($a, $b) => strcmp($b['month'], $a['month']));
        return $months;
    }

    private function loadFromDatabase(string $month): array
    {
        $date = Carbon::createFromFormat('Y-m', $month);
        $tableName = 'twellium' . strtolower($date->format('F')) . $date->format('y');

        if (!Schema::hasTable($tableName)) {
            throw new \RuntimeException(
                "No Twellium payroll table found in database for {$date->format('F Y')} ({$tableName}). Please upload payroll for that month first or switch to Excel mode."
            );
        }

        $cols = array_flip(Schema::getColumnListing($tableName));
        $records = DB::table($tableName)->get();

        if ($records->isEmpty()) {
            throw new \RuntimeException("Database table {$tableName} has 0 records.");
        }

        $parsedRows = [];
        $idx = 1;
        foreach ($records as $r) {
            $staffId = trim((string) ($r->employ ?? ''));
            $name = trim((string) ($r->name ?? ''));
            if ($staffId === '' || $name === '') {
                continue;
            }

            $gfl = isset($cols['gfl']) ? $this->toFloat($r->gfl) : 0.0;
            $nhil = isset($cols['nhil']) ? $this->toFloat($r->nhil) : 0.0;

            $parsedRows[] = [
                'row_number' => $idx++,
                'staff_id' => $staffId,
                'name' => $name,
                'department' => trim((string) ($r->department ?? '')),
                'basic' => isset($cols['basic']) ? $this->toFloat($r->basic) : 0.0,
                'earned' => isset($cols['basic_earned']) ? $this->toFloat($r->basic_earned) : 0.0,
                'food_allow' => isset($cols['food_allowance']) ? $this->toFloat($r->food_allowance) : 0.0,
                'ssf' => isset($cols['ssf']) ? $this->toFloat($r->ssf) : 0.0,
                'med' => isset($cols['medical_insurance']) ? $this->toFloat($r->medical_insurance) : 0.0,
                'wmc' => isset($cols['workmens_compensation']) ? $this->toFloat($r->workmens_compensation) : 0.0,
                'risk_allow' => isset($cols['risk_allowance']) ? $this->toFloat($r->risk_allowance) : 0.0,
                'eoy' => isset($cols['end_of_year']) ? $this->toFloat($r->end_of_year) : 0.0,
                'staff_cost' => isset($cols['staff_cost']) ? $this->toFloat($r->staff_cost) : 0.0,
                'mgt_fee' => isset($cols['mgt_fee']) ? $this->toFloat($r->mgt_fee) : 0.0,
                'gfl_nhil' => round($gfl + $nhil, 2),
                'vat' => isset($cols['vat']) ? $this->toFloat($r->vat) : 0.0,
                'c2c' => isset($cols['c2c']) ? $this->toFloat($r->c2c) : 0.0,
                'net_pay' => isset($cols['netpay']) ? $this->toFloat($r->netpay) : 0.0,
            ];
        }

        return [
            'sheet_name' => "DB: {$tableName} ({$date->format('F Y')})",
            'shifted_covid_detected' => false,
            'has_financials' => true,
            'rows' => $parsedRows,
        ];
    }

    private function getAvailableEmployeeCompanies(): array
    {
        try {
            if (Schema::hasTable('client')) {
                $clients = DB::table('client')
                    ->where('is_active', 1)
                    ->orderBy('display_order')
                    ->orderBy('client_name')
                    ->get(['client_name', 'short_name']);

                $names = [];
                foreach ($clients as $c) {
                    $label = trim((string) ($c->short_name ?: $c->client_name));
                    if ($label !== '' && !in_array($label, $names, true)) {
                        $names[] = $label;
                    }
                }
                if (!empty($names)) {
                    return $names;
                }
            }

            if (!Schema::hasTable('newemployeedata')) {
                return [];
            }

            return DB::table('newemployeedata')
                ->whereNotNull('company')
                ->where('company', '!=', '')
                ->selectRaw('DISTINCT TRIM(company) as company_name')
                ->orderBy('company_name')
                ->pluck('company_name')
                ->filter(fn ($v) => trim((string) $v) !== '')
                ->values()
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    private function loadFromEmployeeDatabase(?string $companyFilter): array
    {
        if (!Schema::hasTable('newemployeedata')) {
            throw new \RuntimeException('Employee table (newemployeedata) not found in database.');
        }

        $query = DB::table('newemployeedata')
            ->select(['staffid', 'employeename', 'company', 'shop', 'position'])
            ->whereNotNull('staffid')
            ->where('staffid', '!=', '')
            ->whereNotNull('employeename')
            ->where('employeename', '!=', '');

        $filter = trim((string) $companyFilter);
        if ($filter === '' || $filter === 'twellium_kumasi') {
            $query->where(function ($q) {
                $q->where('company', 'LIKE', '%twellium%')
                  ->orWhere('staffid', 'LIKE', 'SBPTWLM%');
            })->whereRaw("LOWER(COALESCE(company, '')) NOT LIKE '%accra%'");
            $label = 'Twellium Kumasi (newemployeedata)';
        } elseif ($filter === 'twellium_auto') {
            $query->where(function ($q) {
                $q->where('company', 'LIKE', '%twellium%')
                  ->orWhere('staffid', 'LIKE', 'SBPTWLM%');
            });
            $label = 'Twellium — All Branches (newemployeedata)';
        } elseif ($filter === 'all') {
            $label = 'All Companies (newemployeedata)';
        } else {
            $query->where(function ($q) use ($filter) {
                $q->where('company', $filter)
                  ->orWhere('company', 'LIKE', "%{$filter}%");
            });
            $label = "{$filter} (newemployeedata)";
        }

        $records = $query->get();
        if ($records->isEmpty()) {
            throw new \RuntimeException("No employee records found in newemployeedata for filter: {$label}.");
        }

        $parsedRows = [];
        $idx = 1;
        foreach ($records as $r) {
            $staffId = trim((string) $r->staffid);
            $name = trim((string) $r->employeename);
            if ($staffId === '' || $name === '') {
                continue;
            }
            $deptParts = array_filter([
                trim((string) ($r->position ?? '')),
                trim((string) ($r->shop ?? '')),
            ]);

            $parsedRows[] = [
                'row_number' => $idx++,
                'staff_id' => $staffId,
                'name' => $name,
                'department' => implode(' — ', $deptParts) ?: trim((string) ($r->company ?? '')),
                'basic' => 0.0,
                'earned' => 0.0,
                'food_allow' => 0.0,
                'ssf' => 0.0,
                'med' => 0.0,
                'wmc' => 0.0,
                'risk_allow' => 0.0,
                'eoy' => 0.0,
                'staff_cost' => 0.0,
                'mgt_fee' => 0.0,
                'gfl_nhil' => 0.0,
                'vat' => 0.0,
                'c2c' => 0.0,
                'net_pay' => 0.0,
            ];
        }

        return [
            'sheet_name' => $label,
            'shifted_covid_detected' => false,
            'has_financials' => false,
            'rows' => $parsedRows,
        ];
    }

    private function parseDoc1(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($path);

        // Prefer active sheet first, then scan remaining sheets for Billing (ID + NAME) or Overtime (ID + STAFF)
        $sheetsToCheck = [$spreadsheet->getActiveSheet()];
        foreach ($spreadsheet->getAllSheets() as $s) {
            if ($s->getTitle() !== $sheetsToCheck[0]->getTitle()) {
                $sheetsToCheck[] = $s;
            }
        }

        $detectedSheet = null;
        $detectedRows = null;
        $detectedType = null;
        $headerRowIdx = null;
        $colMap = [];

        foreach ($sheetsToCheck as $candidate) {
            $rows = $candidate->toArray(null, true, false, true);
            foreach ($rows as $rIdx => $row) {
                $normalized = array_map(fn ($v) => strtoupper(trim((string) $v)), $row);
                $hasId = in_array('ID', $normalized, true);
                $hasName = in_array('NAME', $normalized, true);
                $hasStaff = in_array('STAFF', $normalized, true);

                if ($hasId && ($hasName || $hasStaff)) {
                    $detectedSheet = $candidate;
                    $detectedRows = $rows;
                    $detectedType = $hasStaff && !$hasName ? 'overtime' : 'billing';
                    $headerRowIdx = (int) $rIdx;
                    foreach ($normalized as $col => $label) {
                        if ($label !== '' && !isset($colMap[$label])) {
                            $colMap[$label] = $col;
                        }
                    }
                    break 2;
                }
            }
        }

        if ($detectedSheet === null || $headerRowIdx === null) {
            throw new \RuntimeException(
                'Could not find ID + NAME (Billing Summary) or ID + STAFF (Overtime Summary) headers in Document 1.'
            );
        }

        if ($detectedType === 'overtime') {
            return $this->parseOvertimeDoc1($spreadsheet, $detectedSheet, $detectedRows, $headerRowIdx, $colMap);
        }

        $sheet = $detectedSheet;
        $rows = $detectedRows;

        $titleLines = [];
        for ($i = 1; $i < $headerRowIdx; $i++) {
            if (!isset($rows[$i])) {
                continue;
            }
            $nonEmpty = array_values(array_filter(array_map(fn ($v) => trim((string) $v), $rows[$i])));
            if (!empty($nonEmpty)) {
                $titleLines[] = implode(' ', $nonEmpty);
            }
        }

        $idCol = $colMap['ID'] ?? 'B';
        $nameCol = $colMap['NAME'] ?? 'C';
        $daysCol = $colMap['DAYS'] ?? 'D';
        $hrsCol = $colMap['HRS'] ?? 'E';
        $basicCol = $colMap['BASIC'] ?? 'F';
        $earnedCol = $colMap['EARNED'] ?? 'G';
        $allowCol = $colMap['ALLOW'] ?? 'H';
        $dedCol = $colMap['DED'] ?? 'I';
        $ssnitCol = $colMap['SSNIT'] ?? 'J';
        $medCol = $colMap['MED'] ?? 'K';
        $eoyCol = $colMap['EOY'] ?? 'L';
        $wmcCol = $colMap['WMC'] ?? 'M';
        $riskCol = $colMap['RISK_ALLOW'] ?? 'N';
        $foodCol = $colMap['FOOD_ALLOW'] ?? 'O';
        $costCol = $colMap['COST'] ?? 'P';
        $mgntCol = $colMap['MGNT_FEE'] ?? 'Q';
        $vatCol = $colMap['VAT'] ?? 'R';
        $gtfCol = $colMap['GTF_NHIL'] ?? 'S';
        $whtCol = $colMap['WHT'] ?? 'T';
        $totalCol = $colMap['TOTAL'] ?? 'U';

        $parsedRows = [];
        $currentDept = '';
        $currentRole = '';

        foreach ($rows as $rIdx => $row) {
            if ((int) $rIdx <= $headerRowIdx) {
                continue;
            }

            $aVal = trim((string) ($row['A'] ?? ''));
            $idVal = trim((string) ($row[$idCol] ?? ''));
            $nameVal = trim((string) ($row[$nameCol] ?? ''));
            $basicRaw = $row[$basicCol] ?? null;

            $joinedText = strtoupper(trim($aVal . ' ' . $idVal . ' ' . $nameVal));
            if (
                str_contains($joinedText, 'GRAND TOTAL') ||
                str_contains($joinedText, 'REPORT GENERATED') ||
                str_contains($joinedText, 'RATES ARE EMPLOYEE')
            ) {
                continue;
            }
            if (str_contains($joinedText, 'SUB TOTAL')) {
                continue;
            }

            // Detect Department / Role banner rows (no numeric basic/days and no sequential index)
            if ($idVal !== '' && $nameVal === '' && !is_numeric($basicRaw)) {
                if (stripos($idVal, 'Department') !== false) {
                    $currentDept = $idVal;
                    $currentRole = '';
                } else {
                    $currentRole = $idVal;
                }
                continue;
            }
            if ($idVal === '' && $nameVal !== '' && !is_numeric($basicRaw)) {
                $currentRole = $nameVal;
                continue;
            }

            if ($idVal === '' || $nameVal === '') {
                continue;
            }

            $parsedRows[] = [
                'row_number' => (int) $rIdx,
                'seq' => $aVal,
                'doc1_id' => $idVal,
                'name' => $nameVal,
                'department' => $currentDept,
                'role' => $currentRole,
                'days' => $this->toFloat($row[$daysCol] ?? 0),
                'hrs' => trim((string) ($row[$hrsCol] ?? '')),
                'basic' => $this->toFloat($basicRaw),
                'earned' => $this->toFloat($row[$earnedCol] ?? 0),
                'allow' => $this->toFloat($row[$allowCol] ?? 0),
                'ded' => $this->toFloat($row[$dedCol] ?? 0),
                'ssnit' => $this->toFloat($row[$ssnitCol] ?? 0),
                'med' => $this->toFloat($row[$medCol] ?? 0),
                'eoy' => $this->toFloat($row[$eoyCol] ?? 0),
                'wmc' => $this->toFloat($row[$wmcCol] ?? 0),
                'risk_allow' => $this->toFloat($row[$riskCol] ?? 0),
                'food_allow' => $this->toFloat($row[$foodCol] ?? 0),
                'cost' => $this->toFloat($row[$costCol] ?? 0),
                'mgnt_fee' => $this->toFloat($row[$mgntCol] ?? 0),
                'vat' => $this->toFloat($row[$vatCol] ?? 0),
                'gtf_nhil' => $this->toFloat($row[$gtfCol] ?? 0),
                'wht' => $this->toFloat($row[$whtCol] ?? 0),
                'total' => $this->toFloat($row[$totalCol] ?? 0),
            ];
        }

        $maxColIdx = 21; // Column U default
        foreach ($colMap as $colLetter) {
            $maxColIdx = max($maxColIdx, Coordinate::columnIndexFromString($colLetter));
        }
        $statusCol = Coordinate::stringFromColumnIndex($maxColIdx + 1);
        $origIdCol = Coordinate::stringFromColumnIndex($maxColIdx + 2);

        return [
            'doc1_type' => 'billing',
            'sheet_name' => $sheet->getTitle(),
            'header_row' => $headerRowIdx,
            'header_rows' => [$headerRowIdx],
            'id_col' => $idCol,
            'name_col' => $nameCol,
            'status_col' => $statusCol,
            'orig_id_col' => $origIdCol,
            'secondary_sheets' => [],
            'meta' => [
                'doc1_type' => 'billing',
                'sheet_name' => $sheet->getTitle(),
                'title' => implode(' — ', $titleLines),
                'total_rows' => count($parsedRows),
                'secondary_sheets' => [],
            ],
            'rows' => $parsedRows,
        ];
    }

    private function parseOvertimeDoc1($spreadsheet, $sheet, array $rows, int $firstHeaderRow, array $colMap): array
    {
        $titleLines = [];
        for ($i = 1; $i < $firstHeaderRow; $i++) {
            if (!isset($rows[$i])) {
                continue;
            }
            $nonEmpty = array_values(array_filter(array_map(fn ($v) => trim((string) $v), $rows[$i])));
            if (empty($nonEmpty)) {
                continue;
            }
            $joined = implode(' ', $nonEmpty);
            if (stripos($joined, 'DESIGNATION:') === 0) {
                break;
            }
            $titleLines[] = $joined;
        }

        $idCol = $colMap['ID'] ?? 'B';
        $nameCol = $colMap['STAFF'] ?? 'C';
        $basicCol = $colMap['BAS. SAL.'] ?? ($colMap['BASIC'] ?? 'D');
        $totalCol = $colMap['TOTAL AMNT.'] ?? ($colMap['TOTAL'] ?? 'N');
        $hrsCol = $colMap['TOTAL HRS'] ?? ($colMap['HRS'] ?? 'O');

        $maxColIdx = 0;
        foreach ($colMap as $colLetter) {
            $maxColIdx = max($maxColIdx, Coordinate::columnIndexFromString($colLetter));
        }
        if ($maxColIdx < 15) {
            $maxColIdx = 15; // Column O default
        }
        $statusCol = Coordinate::stringFromColumnIndex($maxColIdx + 1); // P
        $origIdCol = Coordinate::stringFromColumnIndex($maxColIdx + 2); // Q

        $parsedRows = [];
        $headerRows = [];
        $currentRole = '';

        foreach ($rows as $rIdx => $row) {
            $rNum = (int) $rIdx;
            $aVal = trim((string) ($row['A'] ?? ''));
            $idVal = trim((string) ($row[$idCol] ?? ''));
            $nameVal = trim((string) ($row[$nameCol] ?? ''));

            // Collect repeated header rows across designation blocks
            if (strtoupper($idVal) === 'ID' && strtoupper($nameVal) === 'STAFF') {
                $headerRows[] = $rNum;
                continue;
            }

            if ($rNum < $firstHeaderRow) {
                if (stripos($aVal, 'DESIGNATION:') === 0 && stripos($aVal, 'DESIGNATION TOTAL') === false) {
                    $rolePart = explode('|', substr($aVal, strlen('DESIGNATION:')))[0] ?? '';
                    $currentRole = trim($rolePart);
                }
                continue;
            }

            if (stripos($aVal, 'DESIGNATION:') === 0 && stripos($aVal, 'DESIGNATION TOTAL') === false) {
                $rolePart = explode('|', substr($aVal, strlen('DESIGNATION:')))[0] ?? '';
                $currentRole = trim($rolePart);
                continue;
            }

            $joinedText = strtoupper(trim($aVal . ' ' . $idVal . ' ' . $nameVal));
            if (
                str_contains($joinedText, 'DESIGNATION TOTAL') ||
                str_contains($joinedText, 'GRAND TOTAL') ||
                str_contains($joinedText, 'REPORT GENERATED') ||
                str_contains($joinedText, 'OVERTIME SUMMARY REPORT')
            ) {
                continue;
            }

            if ($idVal === '' || $nameVal === '') {
                continue;
            }

            $parsedRows[] = [
                'row_number' => $rNum,
                'seq' => $aVal,
                'doc1_id' => $idVal,
                'name' => $nameVal,
                'department' => 'Overtime Summary',
                'role' => $currentRole,
                'days' => 0.0,
                'hrs' => trim((string) ($row[$hrsCol] ?? '')),
                'basic' => $this->toFloat($row[$basicCol] ?? 0),
                'earned' => 0.0,
                'allow' => 0.0,
                'ded' => 0.0,
                'ssnit' => 0.0,
                'med' => 0.0,
                'eoy' => 0.0,
                'wmc' => 0.0,
                'risk_allow' => 0.0,
                'food_allow' => 0.0,
                'cost' => 0.0,
                'mgnt_fee' => 0.0,
                'vat' => 0.0,
                'gtf_nhil' => 0.0,
                'wht' => 0.0,
                'total' => $this->toFloat($row[$totalCol] ?? 0),
            ];
        }

        if (empty($headerRows)) {
            $headerRows = [$firstHeaderRow];
        }

        // Detect secondary employee sheets such as "Policy Component Audit"
        $secondarySheets = [];
        $secondarySummary = [];
        $primaryTitle = $sheet->getTitle();
        foreach ($spreadsheet->getAllSheets() as $otherSheet) {
            if ($otherSheet->getTitle() === $primaryTitle) {
                continue;
            }
            $otherRows = $otherSheet->toArray(null, true, false, true);
            $secHeaderRow = null;
            $secColMap = [];
            foreach ($otherRows as $rIdx => $row) {
                if ((int) $rIdx > 10) {
                    break;
                }
                $norm = array_map(fn ($v) => strtoupper(trim((string) $v)), $row);
                $hasIdCol = in_array('EMPLOYEE ID', $norm, true) || in_array('ID', $norm, true);
                $hasNameCol = in_array('EMPLOYEE', $norm, true) || in_array('STAFF', $norm, true) || in_array('NAME', $norm, true);
                if ($hasIdCol && $hasNameCol) {
                    $secHeaderRow = (int) $rIdx;
                    foreach ($norm as $col => $label) {
                        if ($label !== '') {
                            $secColMap[$label] = $col;
                        }
                    }
                    break;
                }
            }
            if ($secHeaderRow === null) {
                continue;
            }

            $secIdCol = $secColMap['EMPLOYEE ID'] ?? ($secColMap['ID'] ?? 'B');
            $secNameCol = $secColMap['EMPLOYEE'] ?? ($secColMap['STAFF'] ?? ($secColMap['NAME'] ?? 'C'));
            $secMaxColIdx = 0;
            foreach ($secColMap as $colLetter) {
                $secMaxColIdx = max($secMaxColIdx, Coordinate::columnIndexFromString($colLetter));
            }
            $secStatusCol = Coordinate::stringFromColumnIndex($secMaxColIdx + 1);
            $secOrigIdCol = Coordinate::stringFromColumnIndex($secMaxColIdx + 2);

            $dataCount = 0;
            foreach ($otherRows as $rIdx => $row) {
                if ((int) $rIdx <= $secHeaderRow) {
                    continue;
                }
                if (trim((string) ($row[$secIdCol] ?? '')) !== '' || trim((string) ($row[$secNameCol] ?? '')) !== '') {
                    $dataCount++;
                }
            }

            $secondarySheets[] = [
                'sheet_name' => $otherSheet->getTitle(),
                'header_row' => $secHeaderRow,
                'id_col' => $secIdCol,
                'name_col' => $secNameCol,
                'status_col' => $secStatusCol,
                'orig_id_col' => $secOrigIdCol,
                'rows' => $dataCount,
            ];
            $secondarySummary[] = [
                'name' => $otherSheet->getTitle(),
                'rows' => $dataCount,
            ];
        }

        return [
            'doc1_type' => 'overtime',
            'sheet_name' => $primaryTitle,
            'header_row' => $headerRows[0],
            'header_rows' => $headerRows,
            'id_col' => $idCol,
            'name_col' => $nameCol,
            'status_col' => $statusCol,
            'orig_id_col' => $origIdCol,
            'secondary_sheets' => $secondarySheets,
            'meta' => [
                'doc1_type' => 'overtime',
                'sheet_name' => $primaryTitle,
                'title' => implode(' — ', $titleLines),
                'total_rows' => count($parsedRows),
                'secondary_sheets' => $secondarySummary,
            ],
            'rows' => $parsedRows,
        ];
    }

    private function parseDoc2(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($path);
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, false, true);

        $headerRowIdx = null;
        $colMap = [];
        foreach ($rows as $rIdx => $row) {
            $normalized = [];
            foreach ($row as $col => $val) {
                $norm = strtolower(preg_replace('/\s+/', ' ', trim((string) $val)));
                if ($norm !== '') {
                    $normalized[$col] = $norm;
                }
            }
            if (in_array('staff id', $normalized, true) && in_array('name', $normalized, true)) {
                $headerRowIdx = (int) $rIdx;
                foreach ($normalized as $col => $label) {
                    $colMap[$label] = $col;
                }
                break;
            }
        }

        if ($headerRowIdx === null) {
            throw new \RuntimeException('Could not find Staff ID and Name headers in Document 2.');
        }

        $idCol = $colMap['staff id'] ?? 'A';
        $nameCol = $colMap['name'] ?? 'B';
        $deptCol = $colMap['department'] ?? 'C';
        $basicCol = $colMap['basic'] ?? 'G';
        $earnedCol = $colMap['basic earned'] ?? ($colMap['earned'] ?? 'H');
        $foodCol = $colMap['food allowance'] ?? 'I';
        $ssfCol = $colMap['ssf'] ?? 'T';
        $medCol = $colMap['medical insurance'] ?? 'V';
        $wmcCol = $colMap['workmens compensation'] ?? 'W';
        $riskCol = $colMap['risk allowance'] ?? 'X';
        $eoyCol = $colMap['end of year'] ?? 'Y';
        $costCol = $colMap['staff cost'] ?? 'AA';
        $mgntCol = $colMap['mgt fee'] ?? 'AB';
        $gflCol = $colMap['gfl'] ?? 'AC';
        $nhilCol = $colMap['nhil'] ?? 'AD';
        $covidCol = $colMap['covid'] ?? null;
        $vatCol = $colMap['vat'] ?? 'AF';
        $c2cCol = $colMap['c2c'] ?? 'AG';
        $netPayCol = $colMap['net pay'] ?? 'AU';

        $parsedRows = [];
        $shiftedCovidDetected = false;

        foreach ($rows as $rIdx => $row) {
            if ((int) $rIdx <= $headerRowIdx) {
                continue;
            }

            $staffId = trim((string) ($row[$idCol] ?? ''));
            $name = trim((string) ($row[$nameCol] ?? ''));
            if ($staffId === '' || $name === '') {
                continue;
            }

            $staffCost = $this->toFloat($row[$costCol] ?? 0);
            $mgtFee = $this->toFloat($row[$mgntCol] ?? 0);
            $gfl = $this->toFloat($row[$gflCol] ?? 0);
            $nhil = $this->toFloat($row[$nhilCol] ?? 0);

            $rawVat = $this->toFloat($row[$vatCol] ?? 0);
            $rawC2c = $this->toFloat($row[$c2cCol] ?? 0);
            $rawCovid = $covidCol ? $this->toFloat($row[$covidCol] ?? 0) : 0.0;

            // Detect 1-column left shift when COVID header is present but data omitted COVID
            if ($covidCol !== null && $rawC2c == 0.0 && $rawVat > $staffCost && $mgtFee > 0 && abs($rawCovid - round($mgtFee * 0.15, 2)) <= 0.05) {
                $vat = $rawCovid;
                $c2c = $rawVat;
                $shiftedCovidDetected = true;
            } else {
                $vat = $rawVat;
                $c2c = $rawC2c;
            }

            $parsedRows[] = [
                'row_number' => (int) $rIdx,
                'staff_id' => $staffId,
                'name' => $name,
                'department' => trim((string) ($row[$deptCol] ?? '')),
                'basic' => $this->toFloat($row[$basicCol] ?? 0),
                'earned' => $this->toFloat($row[$earnedCol] ?? 0),
                'food_allow' => $this->toFloat($row[$foodCol] ?? 0),
                'ssf' => $this->toFloat($row[$ssfCol] ?? 0),
                'med' => $this->toFloat($row[$medCol] ?? 0),
                'wmc' => $this->toFloat($row[$wmcCol] ?? 0),
                'risk_allow' => $this->toFloat($row[$riskCol] ?? 0),
                'eoy' => $this->toFloat($row[$eoyCol] ?? 0),
                'staff_cost' => $staffCost,
                'mgt_fee' => $mgtFee,
                'gfl_nhil' => round($gfl + $nhil, 2),
                'vat' => $vat,
                'c2c' => $c2c,
                'net_pay' => $this->toFloat($row[$netPayCol] ?? 0),
            ];
        }

        return [
            'sheet_name' => $sheet->getTitle(),
            'shifted_covid_detected' => $shiftedCovidDetected,
            'rows' => $parsedRows,
        ];
    }

    private function compareDocuments(array $doc1Rows, array $doc2Rows, bool $compareFinancials = true): array
    {
        $exactIndex = [];
        $tokenIndex = [];
        foreach ($doc2Rows as $idx => $r2) {
            $norm = $this->normalizeName($r2['name']);
            if ($norm !== '' && !isset($exactIndex[$norm])) {
                $exactIndex[$norm] = $idx;
            }
            $tokenKey = $this->tokenKey($norm);
            if ($tokenKey !== '' && !isset($tokenIndex[$tokenKey])) {
                $tokenIndex[$tokenKey] = $idx;
            }
        }

        $usedDoc2 = [];
        $matchesMap = [];
        $unmatchedDoc1Rows = [];
        $resultRows = [];
        $matchedCount = 0;
        $fuzzyCount = 0;
        $diffCount = 0;

        foreach ($doc1Rows as $r1) {
            $norm1 = $this->normalizeName($r1['name']);
            $token1 = $this->tokenKey($norm1);

            $matchIdx = null;
            $matchType = 'unmatched';
            $confidence = 0;

            if (isset($exactIndex[$norm1])) {
                $matchIdx = $exactIndex[$norm1];
                $matchType = 'exact';
                $confidence = 100;
            } elseif (isset($tokenIndex[$token1])) {
                $matchIdx = $tokenIndex[$token1];
                $matchType = 'reordered';
                $confidence = 95;
            } else {
                // Fuzzy fallback
                $bestPct = 0.0;
                $bestIdx = null;
                foreach ($doc2Rows as $idx => $r2) {
                    similar_text($norm1, $this->normalizeName($r2['name']), $pct);
                    if ($pct > $bestPct) {
                        $bestPct = $pct;
                        $bestIdx = $idx;
                    }
                }
                if ($bestIdx !== null && $bestPct >= 86.0) {
                    $matchIdx = $bestIdx;
                    $matchType = 'fuzzy';
                    $confidence = (int) round($bestPct);
                    $fuzzyCount++;
                }
            }

            if ($matchIdx !== null) {
                $r2 = $doc2Rows[$matchIdx];
                $usedDoc2[$matchIdx] = true;
                $matchedCount++;
                $matchesMap[(string) $r1['row_number']] = $r2['staff_id'];

                $diffs = $compareFinancials ? $this->computeDiffs($r1, $r2) : [];
                if (!empty($diffs)) {
                    $diffCount++;
                }

                $resultRows[] = [
                    'row_number' => $r1['row_number'],
                    'doc1_id' => $r1['doc1_id'],
                    'doc2_id' => $r2['staff_id'],
                    'doc1_name' => $r1['name'],
                    'doc2_name' => $r2['name'],
                    'department' => $r1['department'],
                    'role' => $r1['role'],
                    'match_type' => $matchType,
                    'confidence' => $confidence,
                    'has_diffs' => !empty($diffs),
                    'diffs' => $diffs,
                    'doc1_basic' => $r1['basic'],
                    'doc2_basic' => $compareFinancials ? $r2['basic'] : null,
                    'doc1_cost' => $r1['cost'],
                    'doc2_cost' => $compareFinancials ? $r2['staff_cost'] : null,
                    'doc1_total' => $r1['total'],
                    'doc2_c2c' => $compareFinancials ? $r2['c2c'] : null,
                ];
            } else {
                $unmatchedDoc1Rows[] = $r1['row_number'];
                $resultRows[] = [
                    'row_number' => $r1['row_number'],
                    'doc1_id' => $r1['doc1_id'],
                    'doc2_id' => null,
                    'doc1_name' => $r1['name'],
                    'doc2_name' => null,
                    'department' => $r1['department'],
                    'role' => $r1['role'],
                    'match_type' => 'unmatched',
                    'confidence' => 0,
                    'has_diffs' => false,
                    'diffs' => [],
                    'doc1_basic' => $r1['basic'],
                    'doc2_basic' => null,
                    'doc1_cost' => $r1['cost'],
                    'doc2_cost' => null,
                    'doc1_total' => $r1['total'],
                    'doc2_c2c' => null,
                ];
            }
        }

        $unmatchedDoc2 = [];
        foreach ($doc2Rows as $idx => $r2) {
            if (!isset($usedDoc2[$idx])) {
                $unmatchedDoc2[] = $r2;
            }
        }

        return [
            'matches_map' => $matchesMap,
            'unmatched_doc1_rows' => $unmatchedDoc1Rows,
            'rows' => $resultRows,
            'unmatched_doc2' => $unmatchedDoc2,
            'summary' => [
                'doc1_total' => count($doc1Rows),
                'doc2_total' => count($doc2Rows),
                'matched' => $matchedCount,
                'fuzzy' => $fuzzyCount,
                'unmatched_doc1' => count($unmatchedDoc1Rows),
                'unmatched_doc2' => count($unmatchedDoc2),
                'with_figure_diffs' => $diffCount,
            ],
        ];
    }

    private function computeDiffs(array $r1, array $r2): array
    {
        $pairs = [
            'Basic' => [$r1['basic'], $r2['basic']],
            'Earned' => [$r1['earned'], $r2['earned']],
            'SSNIT/SSF' => [$r1['ssnit'], $r2['ssf']],
            'Medical' => [$r1['med'], $r2['med']],
            'EOY' => [$r1['eoy'], $r2['eoy']],
            'WMC' => [$r1['wmc'], $r2['wmc']],
            'Risk Allow' => [$r1['risk_allow'], $r2['risk_allow']],
            'Food Allow' => [$r1['food_allow'], $r2['food_allow']],
            'Cost' => [$r1['cost'], $r2['staff_cost']],
            'Mgt Fee' => [$r1['mgnt_fee'], $r2['mgt_fee']],
            'VAT' => [$r1['vat'], $r2['vat']],
            'GFL/NHIL' => [$r1['gtf_nhil'], $r2['gfl_nhil']],
        ];

        $diffs = [];
        foreach ($pairs as $label => [$v1, $v2]) {
            if (abs($v1 - $v2) > 0.05) {
                $diffs[] = [
                    'field' => $label,
                    'doc1' => round($v1, 2),
                    'doc2' => round($v2, 2),
                    'delta' => round($v1 - $v2, 2),
                ];
            }
        }
        return $diffs;
    }

    private function normalizeName(string $name): string
    {
        $clean = strtoupper(trim($name));
        $clean = preg_replace('/[^A-Z0-9\s]/', ' ', $clean);
        return preg_replace('/\s+/', ' ', trim($clean));
    }

    private function tokenKey(string $normalized): string
    {
        $parts = array_filter(explode(' ', $normalized));
        sort($parts);
        return implode(' ', $parts);
    }

    private function toFloat(mixed $val): float
    {
        if (is_numeric($val)) {
            return (float) $val;
        }
        $cleaned = str_replace([',', ' '], '', (string) $val);
        return is_numeric($cleaned) ? (float) $cleaned : 0.0;
    }

    private function cleanupOldTempFiles(): void
    {
        $dir = storage_path('app/private/' . self::TEMP_DIR);
        if (!is_dir($dir)) {
            return;
        }
        $cutoff = time() - 7200;
        foreach (glob($dir . '/*') ?: [] as $file) {
            if (is_file($file) && filemtime($file) < $cutoff) {
                @unlink($file);
            }
        }
    }
}
