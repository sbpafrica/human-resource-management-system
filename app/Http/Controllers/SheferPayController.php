<?php

namespace App\Http\Controllers;

use App\Models\Sheferpay;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

class SheferPayController extends Controller
{
    private const SORT_MAP = [
        'staff_id'      => 'tp.staff_id',
        'name'          => 'COALESCE(NULLIF(TRIM(bd.name), ""), tp.name1)',
        'shop'          => 'COALESCE(NULLIF(TRIM(bd.shop), ""), tp.department)',
        'bank'          => 'bd.bank',
        'account'       => 'bd.account',
        'code'          => 'bd.code',
        'branch'        => 'bd.branch',
        'take_home_pay' => 'tp.net_pay',
    ];

    // ─────────────────────────────────────────────────────────────────────
    //  INDEX  (unchanged)
    // ─────────────────────────────────────────────────────────────────────
    public function index(Request $request)
    {
        $request->validate([
            'month' => ['nullable', 'date_format:Y-m', 'after_or_equal:2020-01'],
        ]);

        $month = $request->input('month', now()->format('Y-m'));
        $date  = Carbon::createFromFormat('Y-m', $month);
        $tableName = 'shefer' . strtolower($date->format('F')) . $date->format('y');

        if (!Schema::hasTable($tableName)) {
            return Inertia::render('Sheferpay/Index', [
                'records'        => new \Illuminate\Pagination\LengthAwarePaginator([], 0, 30),
                'selectedMonth'  => $month,
                'formattedMonth' => $date->format('F Y'),
                'totalRecords'   => 0,
                'searchCount'    => null,
                'flash'          => ['error' => "No data available for {$date->format('F Y')}. Please upload data."],
            ]);
        }

        // 1. Ensure table schema has expected columns and any registered custom columns
        Sheferpay::createTableIfNotExists($tableName);

        $nameExpr = 'COALESCE(NULLIF(TRIM(bd.name), ""), tp.name1)';
        $shopExpr = 'COALESCE(NULLIF(TRIM(bd.shop), ""), tp.department)';

        // 2. Safe check for columns so no query ever throws 1054 Unknown column
        $hasEmolument  = Schema::hasColumn($tableName, 'total_cash_emolument');
        $hasAssessable = Schema::hasColumn($tableName, 'total_assessable_income');

        $selectFields = [
            'tp.staff_id',
            DB::raw("{$nameExpr} as name"),
            DB::raw("{$shopExpr} as shop"),
            'bd.bank', 'bd.account', 'bd.code', 'bd.branch',
            'tp.net_pay',
            $hasEmolument ? 'tp.total_cash_emolument' : DB::raw('NULL as total_cash_emolument'),
            $hasAssessable ? 'tp.total_assessable_income' : DB::raw('NULL as total_assessable_income'),
        ];

        // 3. Include any registered custom payroll columns that exist in this table
        if (class_exists(\App\Models\PayrollColumn::class)) {
            $customCols = \App\Models\PayrollColumn::getColumnsForClient('shefer');
            $tableCols  = Schema::getColumnListing($tableName);
            foreach ($customCols as $cc) {
                if (in_array($cc->column_name, $tableCols) && !in_array($cc->column_name, ['total_cash_emolument', 'total_assessable_income', 'staff_id', 'net_pay'])) {
                    $selectFields[] = "tp.{$cc->column_name}";
                }
            }
        }

        $query = DB::table($tableName . ' as tp')
            ->leftJoin('bankdetails as bd', 'tp.staff_id', '=', 'bd.employid')
            ->select($selectFields);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search, $nameExpr, $shopExpr) {
                $q->where('tp.staff_id', 'like', "%{$search}%")
                  ->orWhereRaw("{$nameExpr} LIKE ?", ["%{$search}%"])
                  ->orWhereRaw("{$shopExpr} LIKE ?", ["%{$search}%"])
                  ->orWhere('bd.bank', 'like', "%{$search}%");
            });
        }

        $sort  = $request->input('sort', 'staff_id');
        $order = strtolower((string) $request->input('order', 'asc')) === 'desc' ? 'desc' : 'asc';
        $sortColumn = self::SORT_MAP[$sort] ?? 'tp.staff_id';

        $query->orderByRaw("({$sortColumn}) IS NULL, {$sortColumn} {$order}");
        $query->orderBy('tp.staff_id', 'asc');

        $records = $query->paginate(30)->appends($request->query());

        $totalRecords = DB::table($tableName)->count();
        $searchCount  = $search ? $records->total() : null;

        return Inertia::render('Sheferpay/Index', [
            'records'        => $records,
            'selectedMonth'  => $month,
            'formattedMonth' => $date->format('F Y'),
            'totalRecords'   => $totalRecords,
            'searchCount'    => $searchCount,
            'flash'          => ['success' => session('success'), 'error' => session('error')],
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  EXPORT  (unchanged)
    // ─────────────────────────────────────────────────────────────────────
    public function export(Request $request)
    {
        try {
            $request->validate([
                'month' => ['required', 'date_format:Y-m', 'after_or_equal:2020-01'],
            ]);

            $month = $request->input('month');
            $date  = Carbon::createFromFormat('Y-m', $month);
            $tableName = 'shefer' . strtolower($date->format('F')) . $date->format('y');

            if (!Schema::hasTable($tableName)) {
                return response()->json(['error' => "No data available for {$date->format('F Y')}"], 404);
            }

            $nameExpr = 'COALESCE(NULLIF(TRIM(bd.name), ""), tp.name1)';
            $shopExpr = 'COALESCE(NULLIF(TRIM(bd.shop), ""), tp.department)';

            $query = DB::table($tableName . ' as tp')
                ->leftJoin('bankdetails as bd', 'tp.staff_id', '=', 'bd.employid')
                ->select(
                    'tp.staff_id',
                    DB::raw("{$nameExpr} as name"),
                    DB::raw("{$shopExpr} as shop"),
                    'bd.bank', 'bd.account', 'bd.code', 'bd.branch',
                    'tp.net_pay as take_home_pay'
                );

            if ($search = $request->input('search')) {
                $query->where(function ($q) use ($search, $nameExpr, $shopExpr) {
                    $q->where('tp.staff_id', 'like', "%{$search}%")
                      ->orWhereRaw("{$nameExpr} LIKE ?", ["%{$search}%"])
                      ->orWhereRaw("{$shopExpr} LIKE ?", ["%{$search}%"])
                      ->orWhere('bd.bank', 'like', "%{$search}%");
                });
            }

            $sort  = $request->input('sort', 'staff_id');
            $order = strtolower((string) $request->input('order', 'asc')) === 'desc' ? 'desc' : 'asc';
            $sortColumn = self::SORT_MAP[$sort] ?? 'tp.staff_id';
            $query->orderByRaw("({$sortColumn}) IS NULL, {$sortColumn} {$order}");
            $query->orderBy('tp.staff_id', 'asc');

            $records = $query->get();

            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();

            $headers = ['Staff ID', 'Name', 'Department', 'Bank Name', 'Account No.', 'Branch Code', 'Branch', 'Take Home Pay'];
            $sheet->fromArray($headers, null, 'A1');

            $row = 2;
            foreach ($records as $r) {
                $sheet->setCellValue("A{$row}", $r->staff_id);
                $sheet->setCellValue("B{$row}", $r->name);
                $sheet->setCellValue("C{$row}", $r->shop ?? '');
                $sheet->setCellValue("D{$row}", $r->bank ?? '');
                $sheet->setCellValueExplicit("E{$row}", (string) ($r->account ?? ''), DataType::TYPE_STRING);
                $sheet->setCellValueExplicit("F{$row}", (string) ($r->code ?? ''), DataType::TYPE_STRING);
                $sheet->setCellValue("G{$row}", $r->branch ?? '');
                $sheet->setCellValue("H{$row}", $r->take_home_pay ? number_format((float) $r->take_home_pay, 2, '.', '') : '');
                $row++;
            }

            $sheet->getParent()->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);
            $sheet->getStyle('A1:H1')->getFont()->setBold(true);
            $sheet->getStyle('A1:H1')->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setARGB('BBDEFE');

            foreach (range('A', 'H') as $col) {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }

            $writer = new Xlsx($spreadsheet);
            $filename = "shefer_pay_{$month}.xlsx";

            return response()->streamDownload(function () use ($writer) {
                $writer->save('php://output');
            }, $filename, [
                'Content-Type'  => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'no-store, no-cache',
            ]);

        } catch (\Exception $e) {
            Log::error("SheferPay export failed: " . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return response()->json(['error' => 'Export failed. Please try again.'], 500);
        }
    }

    // ─────────────────────────────────────────────────────────────────────
    //  UPLOAD — supports 4 formats with dynamic Standard Columns mapping:
    //    • 53-col NEW SHEFER official file (A→BA, default)
    //    • 58-col previous SHEFER official file (A→BF)
    //    • 51-col previous template (with 2 new cols)
    //    • 49-col legacy template
    // ─────────────────────────────────────────────────────────────────────
    public function upload(Request $request)
    {
        $request->validate([
            'file'  => ['required', 'file', 'extensions:xlsx,xls,csv,ods', 'max:4096'],
            'month' => ['required', 'date_format:Y-m'],
        ]);

        $selectedMonth = $request->input('month');
        session(['selected_month' => $selectedMonth]);

        try {
            $date = Carbon::createFromFormat('Y-m', $selectedMonth);
            $tableName = 'shefer' . strtolower($date->format('F')) . $date->format('y');

            // Creates table + auto-ALTERs existing tables to add new columns
            Sheferpay::createTableIfNotExists($tableName);

            $file   = $request->file('file');
            $reader = IOFactory::createReaderForFile($file->getRealPath());
            $reader->setReadDataOnly(false);
            $spreadsheet = $reader->load($file->getRealPath());
            $sheet = $spreadsheet->getActiveSheet();

            // formatData = false → raw floats instead of "1,234.56"
            $rows = $sheet->toArray(null, true, false, false);

            if (empty($rows)) {
                return redirect()->route('sheferpay.index', ['month' => $selectedMonth])
                    ->with('error', 'Uploaded file is empty.');
            }

            // ── Detect format from the header row (before shifting) ─────
            $headerRow = array_shift($rows);   // drop header row from $rows

            // Normalize headers (lowercase, collapse whitespace)
            $normalizedHeaders = array_map(
                fn ($h) => strtolower(preg_replace('/\s+/', ' ', trim((string) $h))),
                $headerRow
            );

            $hasClockInId = in_array('clock in id', $normalizedHeaders, true);
            $hasPublicHolidays = in_array('public holidays', $normalizedHeaders, true)
                || in_array('public holiday', $normalizedHeaders, true);
            $hasNightAllowBasic = in_array('night allow. basic', $normalizedHeaders, true)
                || in_array('night allow basic', $normalizedHeaders, true)
                || in_array('night allowance basic', $normalizedHeaders, true);
            $hasNew53Headers = $hasPublicHolidays
                || $hasNightAllowBasic
                || in_array('total weekdays present', $normalizedHeaders, true)
                || in_array('weekdays ot hours', $normalizedHeaders, true)
                || in_array('saturdays ot hours', $normalizedHeaders, true)
                || in_array('arrears / refund', $normalizedHeaders, true)
                || in_array('ssnit 0.5%', $normalizedHeaders, true);

            $hasTotalAssessable = \App\Models\PayrollColumn::findHeaderIndex('total_assessable_income', $headerRow, 'shefer') !== null
                || in_array('total assessable income', $normalizedHeaders, true)
                || in_array('assessable income', $normalizedHeaders, true);

            $hasTotalCashEmolument = \App\Models\PayrollColumn::findHeaderIndex('total_cash_emolument', $headerRow, 'shefer') !== null
                || in_array('total cash emolument', $normalizedHeaders, true)
                || in_array('total cash emoluments', $normalizedHeaders, true)
                || in_array('cash emoluments', $normalizedHeaders, true)
                || in_array('cash emolument', $normalizedHeaders, true);

            // Trim trailing empty header cells for the fallback count check
            $columnCount = count($headerRow);
            while ($columnCount > 0 &&
                   ($headerRow[$columnCount - 1] === null || trim((string) $headerRow[$columnCount - 1]) === '')) {
                $columnCount--;
            }

            // Primary = header content; fallback = column count
            if ($hasClockInId || ($columnCount >= 56 && in_array('full name', $normalizedHeaders))) {
                $format = '58col';                     // previous 58-col SHEFER official file
            } elseif ($hasNew53Headers || $columnCount >= 52) {
                $format = '53col';                     // NEW 53-col SHEFER official file (A→BA)
            } elseif ($hasTotalCashEmolument || $hasTotalAssessable || $columnCount >= 51) {
                $format = '51col';                     // previous 51-col template
            } elseif ($columnCount >= 45) {
                $format = '49col';                     // legacy 49-col template
            } else {
                return redirect()->route('sheferpay.index', ['month' => $selectedMonth])
                    ->with('error', "Unrecognized file format: {$columnCount} columns detected. Expected at least 49 columns.");
            }

            $headerIndexMap = $this->buildSheferHeaderMap($headerRow, $format);

            $existingStaffIds = DB::table($tableName)->pluck('staff_id')->toArray();
            $errors = [];
            $validRecords = [];
            $seenInFile = [];

            foreach ($rows as $index => $row) {
                if (empty(array_filter($row, fn ($v) => $v !== null && $v !== ''))) {
                    continue;   // skip fully-empty rows
                }

                $record = $this->mapSheferRowByHeaderMap($row, $headerIndexMap);

                // Dynamically merge any registered custom columns from the uploaded header row
                $customVals = \App\Models\PayrollColumn::extractCustomColumnValues($row, $headerRow, 'shefer');
                if (!empty($customVals)) {
                    $record = array_merge($record, $customVals);
                }

                if (empty($record['staff_id'])) {
                    $errors[] = "Row " . ($index + 2) . ": Staff ID is required.";
                    continue;
                }
                if (empty($record['name1'])) {
                    $errors[] = "Row " . ($index + 2) . ": Name is required.";
                    continue;
                }
                if (is_null($record['basic']) || is_null($record['gross'])) {
                    $errors[] = "Row " . ($index + 2) . ": Basic Salary and Gross Salary are required.";
                    continue;
                }
                if (is_null($record['net_pay'])) {
                    $errors[] = "Row " . ($index + 2) . ": Net Pay must be a valid number.";
                    continue;
                }
                if (in_array($record['staff_id'], $existingStaffIds, true)) {
                    $errors[] = "Row " . ($index + 2) . ": Duplicate Staff ID: {$record['staff_id']}";
                    continue;
                }
                if (in_array($record['staff_id'], $seenInFile, true)) {
                    $errors[] = "Row " . ($index + 2) . ": Staff ID appears twice in this file: {$record['staff_id']}";
                    continue;
                }

                $validRecords[] = $record;
                $seenInFile[]   = $record['staff_id'];
            }

            if (!empty($errors)) {
                Log::error('SheferPay upload errors: ' . implode(' | ', $errors));
                $message = count($errors) > 3
                    ? implode(' | ', array_slice($errors, 0, 3)) . ' | ... and ' . (count($errors) - 3) . ' more errors.'
                    : implode(' | ', $errors);

                return redirect()->route('sheferpay.index', ['month' => $selectedMonth])
                    ->with('error', $message);
            }

            if (empty($validRecords)) {
                return redirect()->route('sheferpay.index', ['month' => $selectedMonth])
                    ->with('error', 'No valid records found in the uploaded file.');
            }

            DB::transaction(function () use ($tableName, $validRecords) {
                // Defensive: filter records against actual table schema to prevent column mismatch errors
                $tableCols = Schema::getColumnListing($tableName);
                $sanitized = !empty($tableCols)
                    ? array_map(fn($r) => array_intersect_key($r, array_flip($tableCols)), $validRecords)
                    : $validRecords;

                foreach (array_chunk($sanitized, 200) as $chunk) {
                    DB::table($tableName)->insert($chunk);
                }
            });

            Log::info("SheferPay upload: inserted " . count($validRecords) . " records into {$tableName}");

            return redirect()->route('sheferpay.index', ['month' => $selectedMonth])
                ->with('success', 'Successfully uploaded ' . count($validRecords) . ' record(s).');

        } catch (\Exception $e) {
            Log::error('SheferPay upload failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return redirect()->route('sheferpay.index', ['month' => $selectedMonth])
                ->with('error', 'Failed to process the uploaded file: ' . $e->getMessage());
        }
    }

    // ─────────────────────────────────────────────────────────────────────
    //  DYNAMIC HEADER MAPPER — resolves from Admin -> Payroll Columns ->
    //  Standard Columns (plus positional defaults for 53/58/51/49-col files)
    //  and handles duplicate RATE / AMOUNT headers across the 3 OT groups.
    // ─────────────────────────────────────────────────────────────────────
    private function buildSheferHeaderMap(array $headerRow, string $format = '53col'): array
    {
        $defaults53 = [
            'staff_id'                => 0,   // A: STAFF ID
            'name1'                   => 1,   // B: NAME
            'position'                => 2,   // C: POSITION
            'department'              => 3,   // D: DEPARTMENT
            'startdate'               => 4,   // E: START DATE (mm/dd/yyy)
            'basic'                   => 5,   // F: BASIC
            'total_weekdays'          => 6,   // G: LEGAL WEEKDAYS
            'no_of_days_worked'       => 7,   // H: TOTAL WEEKDAYS PRESENT
            'public_holidays'         => 8,   // I: PUBLIC HOLIDAYS
            'leavepay'                => 9,   // J: LEAVE DAYS TAKEN
            'absent_days'             => 10,  // K: ABSENT DAYS
            'basic_earned'            => 11,  // L: BASIC EARNED
            'nightdays'               => 12,  // M: TOTAL NIGHT DAYS PRESENT
            'weekdayOT_hours'         => 13,  // N: WEEKDAYS OT HOURS
            'weekdayOT_rate'          => 14,  // O: RATE
            'weekdayOT_amount'        => 15,  // P: AMOUNT
            'weekendOT_hours'         => 16,  // Q: SATURDAYS OT HOURS
            'weekendOT_rate'          => 17,  // R: RATE
            'weekendOT_amount'        => 18,  // S: AMOUNT
            'sunOT_hours'             => 19,  // T: SUNDAY OT HOURS
            'sunOT_rate'              => 20,  // U: RATE
            'sunOT_amount'            => 21,  // V: AMOUNT
            'fixedotbasic'            => 22,  // W: FIXED OT BASIC
            'fixedot'                 => 23,  // X: FIXED OT
            'total_overtime'          => 24,  // Y: TOTAL OVERTIME
            'foodbasic'               => 25,  // Z: FOOD BASIC
            'food'                    => 26,  // AA: FOOD
            'airtimebasic'            => 27,  // AB: AIRTIME BASIC
            'airtime'                 => 28,  // AC: AIRTIME
            'nightallobasic'          => 29,  // AD: NIGHT ALLOW. BASIC
            'nightallo'               => 30,  // AE: NIGHT ALLOWANCE
            'responsebasic'           => 31,  // AF: RESPONSIBILITY ALLOW. BASIC
            'responseallo'            => 32,  // AG: RESPONSIBILITY ALLOWANCE
            'transbasic'              => 33,  // AH: TRANSPORT BASIC
            'transport'               => 34,  // AI: TRANSPORT
            'medicalbasic'            => 35,  // AJ: MEDICAL BASIC
            'medical'                 => 36,  // AK: MEDICAL
            'total_allowance'         => 37,  // AL: TOTAL ALLOWANCE
            'gross'                   => 38,  // AM: GROSS
            'total_cash_emolument'    => 39,  // AN: total cash emolument
            'total_assessable_income' => 40,  // AO: TOTAL ASSESSABLE INCOME
            'emp_ssnit_13_percent'    => 41,  // AP: EMP SSNIT 13%
            'ssnit_5_5_percent'       => 42,  // AQ: SSNIT 0.5%
            'petra'                   => 43,  // AR: PETRA
            'taxable_income'          => 44,  // AS: TAXABLE INCOME
            'paye'                    => 45,  // AT: PAYE
            'ot_tax'                  => 46,  // AU: OT TAX
            'total_tax'               => 47,  // AV: TOTAL TAX
            'absent_without_pay'      => 48,  // AW: ABSENT WITHOUT PAY
            'salaryloan'              => 49,  // AX: SALARY ADVANCE/LOAN
            'total_deductions'        => 50,  // AY: TOTAL DEDUCTIONS
            'refunds'                 => 51,  // AZ: ARREARS / REFUND
            'net_pay'                 => 52,  // BA: NET PAY
        ];

        $defaults58 = [
            'staff_id'                => 2,
            'name1'                   => 3,
            'position'                => 4,
            'department'              => 5,
            'startdate'               => 6,
            'basic'                   => 7,
            'total_weekdays'          => 8,
            'no_of_days_worked'       => null,
            'public_holidays'         => null,
            'leavepay'                => null,
            'absent_days'             => 11,
            'basic_earned'            => 12,
            'nightdays'               => 13,
            'weekdayOT_hours'         => 14,
            'weekdayOT_rate'          => 15,
            'weekdayOT_amount'        => 16,
            'weekendOT_hours'         => 17,
            'weekendOT_rate'          => 18,
            'weekendOT_amount'        => 19,
            'sunOT_hours'             => 20,
            'sunOT_rate'              => 21,
            'sunOT_amount'            => 22,
            'fixedotbasic'            => 23,
            'fixedot'                 => 24,
            'total_overtime'          => 25,
            'foodbasic'               => 26,
            'food'                    => 27,
            'airtimebasic'            => 28,
            'airtime'                 => 29,
            'nightallobasic'          => null,
            'nightallo'               => 30,
            'responsebasic'           => 31,
            'responseallo'            => 32,
            'transbasic'              => 33,
            'transport'               => 34,
            'medicalbasic'            => 35,
            'medical'                 => 36,
            'total_allowance'         => 37,
            'gross'                   => 38,
            'total_cash_emolument'    => 39,
            'total_assessable_income' => 40,
            'emp_ssnit_13_percent'    => 41,
            'ssnit_5_5_percent'       => 42,
            'petra'                   => 43,
            'taxable_income'          => 44,
            'paye'                    => 45,
            'ot_tax'                  => 46,
            'total_tax'               => 47,
            'absent_without_pay'      => 48,
            'salaryloan'              => 49,
            'total_deductions'        => 50,
            'refunds'                 => 51,
            'net_pay'                 => 52,
        ];

        $defaults51 = [
            'staff_id'                => 0,
            'name1'                   => 1,
            'position'                => 2,
            'department'              => 3,
            'startdate'               => 4,
            'basic'                   => 5,
            'total_weekdays'          => 6,
            'no_of_days_worked'       => 7,
            'public_holidays'         => null,
            'leavepay'                => 8,
            'absent_days'             => 9,
            'basic_earned'            => 10,
            'nightdays'               => 11,
            'weekdayOT_hours'         => 12,
            'weekdayOT_rate'          => 13,
            'weekdayOT_amount'        => 14,
            'weekendOT_hours'         => 15,
            'weekendOT_rate'          => 16,
            'weekendOT_amount'        => 17,
            'sunOT_hours'             => 18,
            'sunOT_rate'              => 19,
            'sunOT_amount'            => 20,
            'fixedotbasic'            => 21,
            'fixedot'                 => 22,
            'total_overtime'          => 23,
            'foodbasic'               => 24,
            'food'                    => 25,
            'airtimebasic'            => 26,
            'airtime'                 => 27,
            'nightallobasic'          => null,
            'nightallo'               => 28,
            'responsebasic'           => 29,
            'responseallo'            => 30,
            'transbasic'              => 31,
            'transport'               => 32,
            'medicalbasic'            => 33,
            'medical'                 => 34,
            'total_allowance'         => 35,
            'gross'                   => 36,
            'total_cash_emolument'    => 37,
            'total_assessable_income' => 38,
            'emp_ssnit_13_percent'    => 39,
            'ssnit_5_5_percent'       => 40,
            'petra'                   => 41,
            'taxable_income'          => 42,
            'paye'                    => 43,
            'ot_tax'                  => 44,
            'total_tax'               => 45,
            'absent_without_pay'      => 46,
            'salaryloan'              => 47,
            'total_deductions'        => 48,
            'refunds'                 => 49,
            'net_pay'                 => 50,
        ];

        $defaults49 = array_merge($defaults51, [
            'total_cash_emolument'    => null,
            'total_assessable_income' => null,
            'emp_ssnit_13_percent'    => 37,
            'ssnit_5_5_percent'       => 38,
            'petra'                   => 39,
            'taxable_income'          => 40,
            'paye'                    => 41,
            'ot_tax'                  => 42,
            'total_tax'               => 43,
            'absent_without_pay'      => 44,
            'salaryloan'              => 45,
            'total_deductions'        => 46,
            'refunds'                 => 47,
            'net_pay'                 => 48,
        ]);

        $defaults = match ($format) {
            '58col' => $defaults58,
            '51col' => $defaults51,
            '49col' => $defaults49,
            default => $defaults53,
        };

        // Explicit aliases (exact match after PayrollColumn::normalizeHeader)
        $fieldAliases = [
            'staff_id'                => ['Staff ID', 'StaffID', 'Employee ID', 'Staff No'],
            'name1'                   => ['Name', 'Name1', 'Full Name', 'Employee Name', 'Staff Name'],
            'position'                => ['Position', 'Role', 'Job Title', 'Designation'],
            'department'              => ['Department', 'Dept', 'Shop'],
            'startdate'               => ['Start Date (mm/dd/yyy)', 'Start Date (mm/dd/yyyy)', 'Start Date', 'Startdate', 'Date Joined'],
            'basic'                   => ['Basic', 'Basic Salary', 'Base Salary'],
            'total_weekdays'          => ['Legal Weekdays', 'Total Weekdays', 'Legal Workdays', 'Legal Work Days'],
            'no_of_days_worked'       => ['Total Weekdays Present', 'Days Worked', 'No of Days Worked', 'Weekdays Present'],
            'public_holidays'         => ['Public Holidays', 'Public Holiday', 'Holidays'],
            'leavepay'                => ['Leave Days Taken', 'Leave Pay', 'Leave Days'],
            'absent_days'             => ['Absent Days', 'Days Absent'],
            'basic_earned'            => ['Basic Earned', 'Earned Basic', 'Basic Pay Earned'],
            'nightdays'               => ['Total Night Days Present', 'Night Days', 'Nightdays', 'Night Days Present'],
            'weekdayOT_hours'         => ['Weekdays OT Hours', 'Weekday OT Hours', 'Weekdayot Hours'],
            'weekdayOT_rate'          => ['Weekday OT Rate', 'Weekdays OT Rate', 'Weekdayot Rate'],
            'weekdayOT_amount'        => ['Weekday OT Amount', 'Weekdays OT Amount', 'Weekday Overtime'],
            'weekendOT_hours'         => ['Saturdays OT Hours', 'Saturday OT Hours', 'Weekend OT Hours', 'Weekendot Hours'],
            'weekendOT_rate'          => ['Saturday OT Rate', 'Saturdays OT Rate', 'Weekend OT Rate', 'Weekendot Rate'],
            'weekendOT_amount'        => ['Saturday OT Amount', 'Saturdays OT Amount', 'Weekend OT Amount', 'Weekend Overtime'],
            'sunOT_hours'             => ['Sunday OT Hours', 'Sun OT Hours', 'Sunot Hours'],
            'sunOT_rate'              => ['Sunday OT Rate', 'Sun OT Rate', 'Sunot Rate'],
            'sunOT_amount'            => ['Sunday OT Amount', 'Sun OT Amount', 'Sunot Amount', 'Sunday Overtime'],
            'fixedotbasic'            => ['Fixed OT Basic', 'Fixedotbasic'],
            'fixedot'                 => ['Fixed OT', 'Fixed Overtime'],
            'total_overtime'          => ['Total Overtime', 'Total OT'],
            'foodbasic'               => ['Food Basic', 'Foodbasic'],
            'food'                    => ['Food', 'Food Allowance'],
            'airtimebasic'            => ['Airtime Basic', 'Airtimebasic'],
            'airtime'                 => ['Airtime', 'Airtime Allowance'],
            'nightallobasic'          => ['Night Allow. Basic', 'Night Allow Basic', 'Night Allowance Basic', 'Nightallobasic'],
            'nightallo'               => ['Night Allowance', 'Nightallo', 'Night Allow'],
            'responsebasic'           => ['Responsibility Allow. Basic', 'Responsibility Allowance Basic', 'Response Basic', 'Responsebasic'],
            'responseallo'            => ['Responsibility Allowance', 'Responsibility Allow.', 'Response Allowance', 'Responseallo'],
            'transbasic'              => ['Transport Basic', 'Transbasic'],
            'transport'               => ['Transport', 'Transport Allowance'],
            'medicalbasic'            => ['Medical Basic', 'Medicalbasic'],
            'medical'                 => ['Medical', 'Medical Allowance'],
            'total_allowance'         => ['Total Allowance', 'Total Allowances'],
            'gross'                   => ['Gross', 'Gross Salary', 'Total Gross'],
            'total_cash_emolument'    => ['total cash emolument', 'Total Cash Emoluments', 'Cash Emolument'],
            'total_assessable_income' => ['TOTAL ASSESSABLE INCOME', 'Assessable Income'],
            'emp_ssnit_13_percent'    => ['EMP SSNIT 13%', 'Employer SSNIT (13%)', 'Employer SSNIT', 'SSNIT 13%'],
            'ssnit_5_5_percent'       => ['SSNIT 0.5%', 'Employee SSNIT (0.5%)', 'Employee SSNIT (5.5%)', 'SSNIT 5.5%', 'Employee SSNIT'],
            'petra'                   => ['PETRA', 'Petra 5%', 'Tier 2'],
            'taxable_income'          => ['TAXABLE INCOME', 'Taxable Base'],
            'paye'                    => ['PAYE', 'PAYE Tax', 'Income Tax'],
            'ot_tax'                  => ['OT TAX', 'Overtime Tax'],
            'total_tax'               => ['TOTAL TAX', 'Tax Total'],
            'absent_without_pay'      => ['ABSENT WITHOUT PAY', 'AWOP', 'Absent Deduction'],
            'salaryloan'              => ['SALARY ADVANCE/LOAN', 'Salary Advance / Loan', 'Salary Loan', 'Salary Advance'],
            'total_deductions'        => ['TOTAL DEDUCTIONS', 'Total Deduction'],
            'refunds'                 => ['ARREARS / REFUND', 'Arrears/Refund', 'Refunds', 'Refund'],
            'net_pay'                 => ['NET PAY', 'Netpay', 'Take Home Pay'],
        ];

        // Merge live labels & aliases configured in Admin -> Payroll Columns -> Standard Columns
        try {
            $stdCols = \App\Models\PayrollColumn::getStandardColumnsWithOverrides('shefer', true);
            $canonicalKeyToDbKey = [
                'name'            => 'name1',
                'weekdayot_hours' => 'weekdayOT_hours',
                'weekdayot_rate'  => 'weekdayOT_rate',
                'weekendot_hours' => 'weekendOT_hours',
                'weekendot_rate'  => 'weekendOT_rate',
                'sunot_hours'     => 'sunOT_hours',
                'sunot_rate'      => 'sunOT_rate',
            ];

            foreach ($stdCols as $sc) {
                if (!($sc['is_active'] ?? true)) {
                    continue;
                }
                $rawKey = (string) ($sc['column_name'] ?? '');
                $targetKey = $canonicalKeyToDbKey[strtolower($rawKey)] ?? $rawKey;
                if (!array_key_exists($targetKey, $fieldAliases)) {
                    continue;
                }

                $customAliases = [];
                if (!empty($sc['display_label'])) {
                    $customAliases[] = trim((string) $sc['display_label']);
                }
                if (!empty($sc['header_aliases'])) {
                    foreach (preg_split('/[,;|\n\r]+/', (string) $sc['header_aliases']) as $alias) {
                        $trimmed = trim($alias);
                        if ($trimmed !== '' && !in_array(strtolower($trimmed), ['rate', 'amount'], true)) {
                            $customAliases[] = $trimmed;
                        }
                    }
                }
                // User-configured label & aliases take priority before hardcoded defaults
                $fieldAliases[$targetKey] = array_values(array_unique(array_merge($customAliases, $fieldAliases[$targetKey])));
            }
        } catch (\Throwable $e) {
            Log::warning('SheferPay: could not load PayrollColumn overrides: ' . $e->getMessage());
        }

        // Prevent generic "basic" from accidentally matching "Basic Earned" or "Rate" from colliding
        $normalizedHeaders = [];
        foreach ($headerRow as $idx => $rawHeader) {
            $norm = \App\Models\PayrollColumn::normalizeHeader((string) $rawHeader);
            if ($norm !== '') {
                $normalizedHeaders[$idx] = $norm;
            }
        }

        $map = [];
        $usedIndexes = [];

        foreach ($fieldAliases as $field => $aliases) {
            foreach ($aliases as $alias) {
                $normAlias = \App\Models\PayrollColumn::normalizeHeader($alias);
                if ($normAlias === '' || in_array($normAlias, ['rate', 'amount'], true)) {
                    continue;
                }
                foreach ($normalizedHeaders as $idx => $normHeader) {
                    if (isset($usedIndexes[$idx])) {
                        continue;
                    }
                    if ($normHeader === $normAlias) {
                        $map[$field] = $idx;
                        $usedIndexes[$idx] = true;
                        break 2;
                    }
                }
            }
        }

        // Resolve duplicate OT RATE / AMOUNT columns relative to each OT hours column
        $otGroups = [
            ['weekdayOT_hours', 'weekdayOT_rate', 'weekdayOT_amount'],
            ['weekendOT_hours', 'weekendOT_rate', 'weekendOT_amount'],
            ['sunOT_hours', 'sunOT_rate', 'sunOT_amount'],
        ];
        foreach ($otGroups as [$hoursKey, $rateKey, $amountKey]) {
            if (!isset($map[$hoursKey])) {
                continue;
            }
            $hIdx = $map[$hoursKey];
            if (!isset($map[$rateKey]) && isset($normalizedHeaders[$hIdx + 1]) && $normalizedHeaders[$hIdx + 1] === 'rate') {
                $map[$rateKey] = $hIdx + 1;
            }
            if (!isset($map[$amountKey]) && isset($normalizedHeaders[$hIdx + 2]) && $normalizedHeaders[$hIdx + 2] === 'amount') {
                $map[$amountKey] = $hIdx + 2;
            }
        }

        // Fill any remaining fields from format positional defaults (only if that format provides them)
        foreach ($defaults as $field => $defIdx) {
            if (!isset($map[$field])) {
                $map[$field] = $defIdx;
            }
        }

        return $map;
    }

    private function mapSheferRowByHeaderMap(array $row, array $map): array
    {
        $str = fn (string $k) => (isset($map[$k]) && $map[$k] !== null)
            ? (trim((string) ($row[$map[$k]] ?? '')) ?: null)
            : null;
        $num = fn (string $k) => (isset($map[$k]) && $map[$k] !== null)
            ? $this->num($row[$map[$k]] ?? null)
            : null;

        return [
            'staff_id'                => $str('staff_id'),
            'name1'                   => $str('name1'),
            'position'                => $str('position'),
            'department'              => $str('department'),
            'startdate'               => $str('startdate'),
            'basic'                   => $num('basic'),
            'total_weekdays'          => $num('total_weekdays'),
            'no_of_days_worked'       => $num('no_of_days_worked'),
            'public_holidays'         => $num('public_holidays'),
            'leavepay'                => $num('leavepay'),
            'absent_days'             => $num('absent_days'),
            'basic_earned'            => $num('basic_earned'),
            'nightdays'               => $num('nightdays'),
            'weekdayOT_hours'         => $num('weekdayOT_hours'),
            'weekdayOT_rate'          => $num('weekdayOT_rate'),
            'weekdayOT_amount'        => $num('weekdayOT_amount'),
            'weekendOT_hours'         => $num('weekendOT_hours'),
            'weekendOT_rate'          => $num('weekendOT_rate'),
            'weekendOT_amount'        => $num('weekendOT_amount'),
            'sunOT_hours'             => $num('sunOT_hours'),
            'sunOT_rate'              => $num('sunOT_rate'),
            'sunOT_amount'            => $num('sunOT_amount'),
            'fixedotbasic'            => $num('fixedotbasic'),
            'fixedot'                 => $num('fixedot'),
            'total_overtime'          => $num('total_overtime'),
            'foodbasic'               => $num('foodbasic'),
            'food'                    => $num('food'),
            'airtimebasic'            => $num('airtimebasic'),
            'airtime'                 => $num('airtime'),
            'nightallobasic'          => $num('nightallobasic'),
            'nightallo'               => $num('nightallo'),
            'responsebasic'           => $num('responsebasic'),
            'responseallo'            => $num('responseallo'),
            'transbasic'              => $num('transbasic'),
            'transport'               => $num('transport'),
            'medicalbasic'            => $num('medicalbasic'),
            'medical'                 => $num('medical'),
            'total_allowance'         => $num('total_allowance'),
            'gross'                   => $num('gross'),
            'total_cash_emolument'    => $num('total_cash_emolument'),
            'total_assessable_income' => $num('total_assessable_income'),
            'emp_ssnit_13_percent'    => $num('emp_ssnit_13_percent'),
            'ssnit_5_5_percent'       => $num('ssnit_5_5_percent'),
            'petra'                   => $num('petra'),
            'taxable_income'          => $num('taxable_income'),
            'paye'                    => $num('paye'),
            'ot_tax'                  => $num('ot_tax'),
            'total_tax'               => $num('total_tax'),
            'absent_without_pay'      => $num('absent_without_pay'),
            'salaryloan'              => $num('salaryloan'),
            'total_deductions'        => $num('total_deductions'),
            'refunds'                 => $num('refunds'),
            'net_pay'                 => $num('net_pay'),
        ];
    }

    // ─────────────────────────────────────────────────────────────────────
    //  MAPPER: SHEFER official 58-col file (A→BF)
    // ─────────────────────────────────────────────────────────────────────
    private function mapShefer58ColumnRow(array $row): array
    {
        return [
            'staff_id'                => trim((string) ($row[2]  ?? '')) ?: null,   // C
            'name1'                   => trim((string) ($row[3]  ?? '')) ?: null,   // D
            'position'                => trim((string) ($row[4]  ?? '')) ?: null,   // E
            'department'              => trim((string) ($row[5]  ?? '')) ?: null,   // F
            'startdate'               => trim((string) ($row[6]  ?? '')) ?: null,   // G
            'basic'                   => $this->num($row[7]  ?? null),              // H
            'total_weekdays'          => $this->num($row[8]  ?? null),              // I
            'no_of_days_worked'       => null,
            'leavepay'                => null,
            'absent_days'             => $this->num($row[11] ?? null),              // L
            'basic_earned'            => $this->num($row[12] ?? null),              // M
            'nightdays'               => $this->num($row[13] ?? null),              // N
            'weekdayOT_hours'         => $this->num($row[14] ?? null),              // O
            'weekdayOT_rate'          => $this->num($row[15] ?? null),              // P
            'weekdayOT_amount'        => $this->num($row[16] ?? null),              // Q
            'weekendOT_hours'         => $this->num($row[17] ?? null),              // R
            'weekendOT_rate'          => $this->num($row[18] ?? null),              // S
            'weekendOT_amount'        => $this->num($row[19] ?? null),              // T
            'sunOT_hours'             => $this->num($row[20] ?? null),              // U
            'sunOT_rate'              => $this->num($row[21] ?? null),              // V
            'sunOT_amount'            => $this->num($row[22] ?? null),              // W
            'fixedotbasic'            => $this->num($row[23] ?? null),              // X
            'fixedot'                 => $this->num($row[24] ?? null),              // Y
            'total_overtime'          => $this->num($row[25] ?? null),              // Z
            'foodbasic'               => $this->num($row[26] ?? null),              // AA
            'food'                    => $this->num($row[27] ?? null),              // AB
            'airtimebasic'            => $this->num($row[28] ?? null),              // AC
            'airtime'                 => $this->num($row[29] ?? null),              // AD
            'nightallo'               => $this->num($row[30] ?? null),              // AE
            'responsebasic'           => $this->num($row[31] ?? null),              // AF
            'responseallo'            => $this->num($row[32] ?? null),              // AG
            'transbasic'              => $this->num($row[33] ?? null),              // AH
            'transport'               => $this->num($row[34] ?? null),              // AI
            'medicalbasic'            => $this->num($row[35] ?? null),              // AJ
            'medical'                 => $this->num($row[36] ?? null),              // AK
            'total_allowance'         => $this->num($row[37] ?? null),              // AL
            'gross'                   => $this->num($row[38] ?? null),              // AM
            'total_cash_emolument'    => $this->num($row[39] ?? null),              // AN  ★
            'total_assessable_income' => $this->num($row[40] ?? null),              // AO  ★
            'emp_ssnit_13_percent'    => $this->num($row[41] ?? null),              // AP
            'ssnit_5_5_percent'       => $this->num($row[42] ?? null),              // AQ
            'petra'                   => $this->num($row[43] ?? null),              // AR
            'taxable_income'          => $this->num($row[44] ?? null),              // AS
            'paye'                    => $this->num($row[45] ?? null),              // AT
            'ot_tax'                  => $this->num($row[46] ?? null),              // AU
            'total_tax'               => $this->num($row[47] ?? null),              // AV
            'absent_without_pay'      => $this->num($row[48] ?? null),              // AW
            'salaryloan'              => $this->num($row[49] ?? null),              // AX
            'total_deductions'        => $this->num($row[50] ?? null),              // AY
            'refunds'                 => $this->num($row[51] ?? null),              // AZ
            'net_pay'                 => $this->num($row[52] ?? null),              // BA
        ];
    }

    // ─────────────────────────────────────────────────────────────────────
    //  MAPPER: NEW 51-col template (legacy 49 + 2 new cols inserted after Gross)
    // ─────────────────────────────────────────────────────────────────────
    private function mapTemplate51ColumnRow(array $row): array
    {
        return [
            'staff_id'                => trim((string) ($row[0]  ?? '')) ?: null,   // A
            'name1'                   => trim((string) ($row[1]  ?? '')) ?: null,   // B
            'position'                => trim((string) ($row[2]  ?? '')) ?: null,   // C
            'department'              => trim((string) ($row[3]  ?? '')) ?: null,   // D
            'startdate'               => trim((string) ($row[4]  ?? '')) ?: null,   // E
            'basic'                   => $this->num($row[5]  ?? null),              // F
            'total_weekdays'          => $this->num($row[6]  ?? null),              // G
            'no_of_days_worked'       => $this->num($row[7]  ?? null),              // H
            'leavepay'                => $this->num($row[8]  ?? null),              // I
            'absent_days'             => $this->num($row[9]  ?? null),              // J
            'basic_earned'            => $this->num($row[10] ?? null),              // K
            'nightdays'               => $this->num($row[11] ?? null),              // L
            'weekdayOT_hours'         => $this->num($row[12] ?? null),              // M
            'weekdayOT_rate'          => $this->num($row[13] ?? null),              // N
            'weekdayOT_amount'        => $this->num($row[14] ?? null),              // O
            'weekendOT_hours'         => $this->num($row[15] ?? null),              // P
            'weekendOT_rate'          => $this->num($row[16] ?? null),              // Q
            'weekendOT_amount'        => $this->num($row[17] ?? null),              // R
            'sunOT_hours'             => $this->num($row[18] ?? null),              // S
            'sunOT_rate'              => $this->num($row[19] ?? null),              // T
            'sunOT_amount'            => $this->num($row[20] ?? null),              // U
            'fixedotbasic'            => $this->num($row[21] ?? null),              // V
            'fixedot'                 => $this->num($row[22] ?? null),              // W
            'total_overtime'          => $this->num($row[23] ?? null),              // X
            'foodbasic'               => $this->num($row[24] ?? null),              // Y
            'food'                    => $this->num($row[25] ?? null),              // Z
            'airtimebasic'            => $this->num($row[26] ?? null),              // AA
            'airtime'                 => $this->num($row[27] ?? null),              // AB
            'nightallo'               => $this->num($row[28] ?? null),              // AC
            'responsebasic'           => $this->num($row[29] ?? null),              // AD
            'responseallo'            => $this->num($row[30] ?? null),              // AE
            'transbasic'              => $this->num($row[31] ?? null),              // AF
            'transport'               => $this->num($row[32] ?? null),              // AG
            'medicalbasic'            => $this->num($row[33] ?? null),              // AH
            'medical'                 => $this->num($row[34] ?? null),              // AI
            'total_allowance'         => $this->num($row[35] ?? null),              // AJ
            'gross'                   => $this->num($row[36] ?? null),              // AK
            'total_cash_emolument'    => $this->num($row[37] ?? null),              // AL  ★
            'total_assessable_income' => $this->num($row[38] ?? null),              // AM  ★
            'emp_ssnit_13_percent'    => $this->num($row[39] ?? null),              // AN
            'ssnit_5_5_percent'       => $this->num($row[40] ?? null),              // AO
            'petra'                   => $this->num($row[41] ?? null),              // AP
            'taxable_income'          => $this->num($row[42] ?? null),              // AQ
            'paye'                    => $this->num($row[43] ?? null),              // AR
            'ot_tax'                  => $this->num($row[44] ?? null),              // AS
            'total_tax'               => $this->num($row[45] ?? null),              // AT
            'absent_without_pay'      => $this->num($row[46] ?? null),              // AU
            'salaryloan'              => $this->num($row[47] ?? null),              // AV
            'total_deductions'        => $this->num($row[48] ?? null),              // AW
            'refunds'                 => $this->num($row[49] ?? null),              // AX
            'net_pay'                 => $this->num($row[50] ?? null),              // AY
        ];
    }

    // ─────────────────────────────────────────────────────────────────────
    //  MAPPER: legacy 49-col file (A→AW)
    // ─────────────────────────────────────────────────────────────────────
    private function mapLegacy49ColumnRow(array $row): array
    {
        return [
            'staff_id'                => trim((string) ($row[0]  ?? '')) ?: null,
            'name1'                   => trim((string) ($row[1]  ?? '')) ?: null,
            'position'                => trim((string) ($row[2]  ?? '')) ?: null,
            'department'              => trim((string) ($row[3]  ?? '')) ?: null,
            'startdate'               => trim((string) ($row[4]  ?? '')) ?: null,
            'basic'                   => $this->num($row[5]  ?? null),
            'total_weekdays'          => $this->num($row[6]  ?? null),
            'no_of_days_worked'       => $this->num($row[7]  ?? null),
            'leavepay'                => $this->num($row[8]  ?? null),
            'absent_days'             => $this->num($row[9]  ?? null),
            'basic_earned'            => $this->num($row[10] ?? null),
            'nightdays'               => $this->num($row[11] ?? null),
            'weekdayOT_hours'         => $this->num($row[12] ?? null),
            'weekdayOT_rate'          => $this->num($row[13] ?? null),
            'weekdayOT_amount'        => $this->num($row[14] ?? null),
            'weekendOT_hours'         => $this->num($row[15] ?? null),
            'weekendOT_rate'          => $this->num($row[16] ?? null),
            'weekendOT_amount'        => $this->num($row[17] ?? null),
            'sunOT_hours'             => $this->num($row[18] ?? null),
            'sunOT_rate'              => $this->num($row[19] ?? null),
            'sunOT_amount'            => $this->num($row[20] ?? null),
            'fixedotbasic'            => $this->num($row[21] ?? null),
            'fixedot'                 => $this->num($row[22] ?? null),
            'total_overtime'          => $this->num($row[23] ?? null),
            'foodbasic'               => $this->num($row[24] ?? null),
            'food'                    => $this->num($row[25] ?? null),
            'airtimebasic'            => $this->num($row[26] ?? null),
            'airtime'                 => $this->num($row[27] ?? null),
            'nightallo'               => $this->num($row[28] ?? null),
            'responsebasic'           => $this->num($row[29] ?? null),
            'responseallo'            => $this->num($row[30] ?? null),
            'transbasic'              => $this->num($row[31] ?? null),
            'transport'               => $this->num($row[32] ?? null),
            'medicalbasic'            => $this->num($row[33] ?? null),
            'medical'                 => $this->num($row[34] ?? null),
            'total_allowance'         => $this->num($row[35] ?? null),
            'gross'                   => $this->num($row[36] ?? null),
            'total_cash_emolument'    => null,
            'total_assessable_income' => null,
            'emp_ssnit_13_percent'    => $this->num($row[37] ?? null),
            'ssnit_5_5_percent'       => $this->num($row[38] ?? null),
            'petra'                   => $this->num($row[39] ?? null),
            'taxable_income'          => $this->num($row[40] ?? null),
            'paye'                    => $this->num($row[41] ?? null),
            'ot_tax'                  => $this->num($row[42] ?? null),
            'total_tax'               => $this->num($row[43] ?? null),
            'absent_without_pay'      => $this->num($row[44] ?? null),
            'salaryloan'              => $this->num($row[45] ?? null),
            'total_deductions'        => $this->num($row[46] ?? null),
            'refunds'                 => $this->num($row[47] ?? null),
            'net_pay'                 => $this->num($row[48] ?? null),
        ];
    }

    /** Coerce a cell to float or null. */
    private function num($value): ?float
    {
        if ($value === null || $value === '') return null;
        $cleaned = str_replace([',', ' ', "\u{00A0}", 'GHS', 'GH₵', '₵'], '', (string) $value);
        return is_numeric($cleaned) ? (float) $cleaned : null;
    }

    // ─────────────────────────────────────────────────────────────────────
    //  DELETE  (unchanged)
    // ─────────────────────────────────────────────────────────────────────
    public function delete(Request $request)
    {
        $selectedMonth = $request->input('month', session('selected_month', now()->format('Y-m')));
        $date = Carbon::createFromFormat('Y-m', $selectedMonth);
        $tableName = 'shefer' . strtolower($date->format('F')) . $date->format('y');

        try {
            if (Schema::hasTable($tableName)) {
                DB::table($tableName)->truncate();
                Log::info("SheferPay delete: truncated {$tableName}");
                return redirect()->route('sheferpay.index', ['month' => $selectedMonth])
                    ->with('success', 'Records deleted successfully.');
            }
            return redirect()->route('sheferpay.index', ['month' => $selectedMonth])
                ->with('error', 'No records found for the selected month.');
        } catch (\Exception $e) {
            Log::error('SheferPay delete failed', ['error' => $e->getMessage()]);
            return redirect()->route('sheferpay.index', ['month' => $selectedMonth])
                ->with('error', 'Failed to delete records: ' . $e->getMessage());
        }
    }

    // ─────────────────────────────────────────────────────────────────────
    //  TEMPLATE — 53 COLUMNS matching updated Shefer Excel (A→BA)
    // ─────────────────────────────────────────────────────────────────────
    public function downloadTemplate()
    {
        if (\App\Models\ClientTemplateColumn::where('client_dbname', 'shefer')->where('module', 'payroll')->exists()) {
            return (new \App\Services\Payroll\TemplateBuilderService())->downloadResponse('shefer', 'payroll');
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $headers = [
            'STAFF ID', 'NAME', 'POSITION', 'DEPARTMENT', 'START DATE (mm/dd/yyy)',
            'BASIC', 'LEGAL WEEKDAYS', 'TOTAL WEEKDAYS PRESENT', 'PUBLIC HOLIDAYS',
            'LEAVE DAYS TAKEN', 'ABSENT DAYS', 'BASIC EARNED', 'TOTAL NIGHT DAYS PRESENT',
            'WEEKDAYS OT HOURS', 'RATE', 'AMOUNT',
            'SATURDAYS OT HOURS', 'RATE', 'AMOUNT',
            'SUNDAY OT HOURS', 'RATE', 'AMOUNT',
            'FIXED OT BASIC', 'FIXED OT', 'TOTAL OVERTIME',
            'FOOD BASIC', 'FOOD',
            'AIRTIME BASIC', 'AIRTIME',
            'NIGHT ALLOW. BASIC', 'NIGHT ALLOWANCE',
            'RESPONSIBILITY ALLOW. BASIC', 'RESPONSIBILITY ALLOWANCE',
            'TRANSPORT BASIC', 'TRANSPORT',
            'MEDICAL BASIC', 'MEDICAL',
            'TOTAL ALLOWANCE',
            'GROSS',
            'total cash emolument',
            'TOTAL ASSESSABLE INCOME',
            'EMP SSNIT 13%',
            'SSNIT 0.5%',
            'PETRA',
            'TAXABLE INCOME', 'PAYE', 'OT TAX', 'TOTAL TAX',
            'ABSENT WITHOUT PAY', 'SALARY ADVANCE/LOAN',
            'TOTAL DEDUCTIONS', 'ARREARS / REFUND', 'NET PAY',
        ];

        // Example row
        $exampleRow = [
            'SBPSHF001', 'John Doe', 'Machine Operator', 'Production', '2023-01-15',
            3500.00, 19, 19, 1, 0, 0, 3500.00, 0,
            0, 1.5, 0.00,
            0, 2, 0.00,
            0, 3, 0.00,
            0.00, 0.00, 0.00,
            0.00, 0.00,
            0.00, 0.00,
            0.00, 0.00,
            0.00, 0.00,
            0.00, 0.00,
            0.00, 0.00,
            0.00,
            3500.00,
            3500.00,
            3500.00,
            455.00,
            17.50,
            175.00,
            3307.50, 420.00, 0.00, 420.00,
            0.00, 0.00,
            612.50, 0.00, 2887.50,
        ];

        // Inject custom columns dynamically into headers & example data!
        \App\Models\PayrollColumn::augmentTemplate($headers, $exampleRow, 'shefer');

        $sheet->fromArray($headers, null, 'A1');
        $sheet->fromArray([$exampleRow], null, 'A2');

        $totalCols = count($headers);
        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($totalCols);
        $sheet->getStyle("A1:{$lastCol}1")->getFont()->setBold(true);
        $sheet->getStyle("A1:{$lastCol}1")->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('BBDDE6');

        // Autosize all columns
        for ($i = 1; $i <= $totalCols; $i++) {
            $sheet->getColumnDimension(
                \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i)
            )->setAutoSize(true);
        }

        // Instruction note
        $sheet->setCellValue(
            'A4',
            'INSTRUCTIONS: Fill only the required fields. All amounts in GHS. '
            . 'Do NOT add commas, GH¢ or currency symbols to number columns. '
            . 'Dates: DD/MM/YYYY or MM/DD/YYYY. Do NOT edit the header row.'
        );

        $writer   = new Xlsx($spreadsheet);
        $fileName = 'Shefer_Payroll_Template_' . date('M-Y') . '.xlsx';

        return response()->streamDownload(function () use ($writer) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
            'Cache-Control'       => 'max-age=0, no-cache, no-store, must-revalidate',
            'Pragma'              => 'public',
        ]);
    }
}