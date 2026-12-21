<?php

namespace App\Http\Controllers;

use App\Services\AI\GrokAiClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class TwelliumBillingCompareController extends Controller
{
    private const TEMP_DIR = 'twellium_compare';

    public function index()
    {
        return Inertia::render('Twelliumpay/BillingCompare');
    }

    public function analyze(Request $request)
    {
        $request->validate([
            'doc1' => ['required', 'file', 'mimes:xlsx,xls', 'max:20480'],
            'doc2' => ['required', 'file', 'mimes:xlsx,xls', 'max:20480'],
        ]);

        $this->cleanupOldTempFiles();

        $token = (string) Str::uuid();
        $dir = storage_path('app/private/' . self::TEMP_DIR);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $doc1Ext = $request->file('doc1')->getClientOriginalExtension() ?: 'xlsx';
        $doc2Ext = $request->file('doc2')->getClientOriginalExtension() ?: 'xlsx';
        $doc1Path = $dir . '/' . $token . '_doc1.' . $doc1Ext;
        $doc2Path = $dir . '/' . $token . '_doc2.' . $doc2Ext;

        $request->file('doc1')->move($dir, $token . '_doc1.' . $doc1Ext);
        $request->file('doc2')->move($dir, $token . '_doc2.' . $doc2Ext);

        try {
            $doc1Parsed = $this->parseDoc1($doc1Path);
            $doc2Parsed = $this->parseDoc2($doc2Path);
        } catch (\Throwable $e) {
            @unlink($doc1Path);
            @unlink($doc2Path);
            return response()->json([
                'message' => 'Failed to parse uploaded Excel files: ' . $e->getMessage(),
            ], 422);
        }

        $comparison = $this->compareDocuments($doc1Parsed['rows'], $doc2Parsed['rows']);

        $meta = [
            'doc1_path' => $doc1Path,
            'doc1_header_row' => $doc1Parsed['header_row'],
            'doc1_id_col' => $doc1Parsed['id_col'],
            'doc1_filename' => $request->file('doc1')->getClientOriginalName(),
            'doc2_filename' => $request->file('doc2')->getClientOriginalName(),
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
        $sheet = $spreadsheet->getActiveSheet();

        $headerRow = (int) ($meta['doc1_header_row'] ?? 6);
        $idCol = $meta['doc1_id_col'] ?? 'B';

        // Append audit columns V (MATCH_STATUS) and W (ORIGINAL_DOC1_ID)
        $statusCol = 'V';
        $origIdCol = 'W';

        $sheet->setCellValue($statusCol . $headerRow, 'MATCH_STATUS');
        $sheet->setCellValue($origIdCol . $headerRow, 'ORIGINAL_DOC1_ID');
        $sheet->getStyle($statusCol . $headerRow . ':' . $origIdCol . $headerRow)->getFont()->setBold(true);
        $sheet->getColumnDimension($statusCol)->setWidth(24);
        $sheet->getColumnDimension($origIdCol)->setWidth(22);

        $allEmployeeRows = array_unique(array_merge(
            array_keys($matchesMap),
            array_map('strval', $meta['unmatched_doc1_rows'] ?? [])
        ));

        foreach ($allEmployeeRows as $rowStr) {
            $rowNum = (int) $rowStr;
            $origId = trim((string) $sheet->getCell($idCol . $rowNum)->getValue());
            $sheet->setCellValue($origIdCol . $rowNum, $origId);

            if (isset($matchesMap[$rowStr]) && $matchesMap[$rowStr] !== '') {
                $sheet->setCellValue($idCol . $rowNum, $matchesMap[$rowStr]);
                $sheet->setCellValue($statusCol . $rowNum, 'MATCHED');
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

        $filename = 'twellium_billing_matched_' . now()->format('Ymd_His') . '.xlsx';
        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function parseDoc1(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($path);
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, false, true);

        $headerRowIdx = null;
        $colMap = [];
        foreach ($rows as $rIdx => $row) {
            $normalized = array_map(fn ($v) => strtoupper(trim((string) $v)), $row);
            if (in_array('ID', $normalized, true) && in_array('NAME', $normalized, true)) {
                $headerRowIdx = (int) $rIdx;
                foreach ($normalized as $col => $label) {
                    if ($label !== '') {
                        $colMap[$label] = $col;
                    }
                }
                break;
            }
        }

        if ($headerRowIdx === null) {
            throw new \RuntimeException('Could not find ID and NAME headers in Document 1.');
        }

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

        return [
            'header_row' => $headerRowIdx,
            'id_col' => $idCol,
            'meta' => [
                'sheet_name' => $sheet->getTitle(),
                'title' => implode(' — ', $titleLines),
                'total_rows' => count($parsedRows),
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

    private function compareDocuments(array $doc1Rows, array $doc2Rows): array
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

                $diffs = $this->computeDiffs($r1, $r2);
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
                    'doc2_basic' => $r2['basic'],
                    'doc1_cost' => $r1['cost'],
                    'doc2_cost' => $r2['staff_cost'],
                    'doc1_total' => $r1['total'],
                    'doc2_c2c' => $r2['c2c'],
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
