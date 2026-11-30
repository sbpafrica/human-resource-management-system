<?php

namespace App\Services\Paye;

use App\Models\Client;
use App\Models\PayrollColumn;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ZipArchive;

class GraPayeService
{
    public const DEFAULT_EMPLOYER_NAME = 'SBP AFRICA LTD';
    public const DEFAULT_EMPLOYER_TIN  = 'C0008536120';
    public const DEFAULT_TAX_OFFICE    = 'LTO';
    public const DEFAULT_CATEGORY      = 'Juniors';

    public const STAFF_CATEGORIES = [
        'Juniors',
        'Seniors',
        'Management',
        'Expatriate',
        'Casual Staff',
        'Part-time Employee',
        'Others',
    ];

    /**
     * Find all uploaded monthly payroll tables for a client.
     * Returns [['month' => '2026-10', 'label' => 'October 2026', 'table' => 'jkayoctober26'], ...]
     */
    public function getUploadedMonthsForClient(string $clientDb): array
    {
        $prefixes = PayrollColumn::getTablePrefixesForClient($clientDb);
        $whereParts = [];
        $bindings = [];
        foreach ($prefixes as $p) {
            $whereParts[] = 'TABLE_NAME LIKE ?';
            $bindings[] = "{$p}%";
        }

        $tables = DB::select("
            SELECT TABLE_NAME, TABLE_ROWS
            FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE()
              AND (" . implode(' OR ', $whereParts) . ")
              AND TABLE_NAME NOT LIKE '%_sign'
              AND TABLE_NAME NOT LIKE '%_contracts%'
              AND TABLE_NAME NOT LIKE '%contract%'
              AND TABLE_NAME NOT LIKE '%attendance%'
              AND TABLE_NAME NOT LIKE '%sms%'
              AND TABLE_NAME NOT LIKE '%data'
              AND TABLE_NAME NOT LIKE '%con'
              AND TABLE_NAME NOT LIKE '%ssnit%'
              AND TABLE_NAME NOT LIKE '%petra%'
              AND TABLE_NAME NOT LIKE '%mail'
              AND TABLE_NAME NOT LIKE '%try%'
            ORDER BY TABLE_NAME DESC
        ", $bindings);

        $monthsRegex = '(january|february|march|april|may|june|july|august|september|october|november|december)(\d{2,4})$';
        $found = [];

        foreach ($tables as $t) {
            $tbl = $t->TABLE_NAME;
            if (!preg_match('/' . $monthsRegex . '/i', $tbl, $m)) {
                continue;
            }

            // Skip empty placeholder tables when another populated table exists
            if ((int) ($t->TABLE_ROWS ?? 0) === 0 && !DB::table($tbl)->exists()) {
                continue;
            }

            $monthName = ucfirst(strtolower($m[1]));
            $yearPart = $m[2];
            $year = strlen($yearPart) === 2 ? (int) ('20' . $yearPart) : (int) $yearPart;

            try {
                $date = Carbon::createFromFormat('F Y', "{$monthName} {$year}");
            } catch (\Throwable $e) {
                continue;
            }

            $ym = $date->format('Y-m');
            // Prefer primary client table if multiple match same month (e.g. melcomsupoctober25 vs melcomoctober25)
            if (!isset($found[$ym]) || str_starts_with(strtolower($tbl), strtolower($clientDb . strtolower($monthName)))) {
                $found[$ym] = [
                    'month' => $ym,
                    'label' => $date->format('F Y'),
                    'table' => $tbl,
                ];
            }
        }

        krsort($found);
        return array_values($found);
    }

    /**
     * Resolve the exact table name for a client + YYYY-MM month.
     */
    public function resolvePayrollTable(string $clientDb, string $monthYm): ?string
    {
        $months = $this->getUploadedMonthsForClient($clientDb);
        foreach ($months as $m) {
            if ($m['month'] === $monthYm) {
                return $m['table'];
            }
        }
        return null;
    }

    /**
     * Load and map a client's uploaded monthly payroll into GRA PAYE rows.
     */
    public function getMappedPayeRows(string $clientDb, string $monthYm): array
    {
        $tableName = $this->resolvePayrollTable($clientDb, $monthYm);
        if (!$tableName || !Schema::hasTable($tableName)) {
            return ['table' => null, 'rows' => []];
        }

        $rawRows = DB::table($tableName)->get();
        if ($rawRows->isEmpty()) {
            return ['table' => $tableName, 'rows' => []];
        }

        // Collect all possible staff IDs for batch enrichment
        $staffIds = [];
        foreach ($rawRows as $r) {
            $sid = $this->extractFirst($r, [
                'staff_id', 'staffid', 'staffida', 'employ', 'employid', 'id',
                'STAFFID', 'STAFF_ID', 'StaffID',
            ]);
            if ($sid !== null && $sid !== '') {
                $staffIds[] = trim((string) $sid);
            }
        }
        $staffIds = array_values(array_unique($staffIds));

        $empDataMap = Schema::hasTable('newemployeedata') && !empty($staffIds)
            ? DB::table('newemployeedata')->whereIn('staffid', $staffIds)->get()->keyBy('staffid')
            : collect();

        $ssnitMap = Schema::hasTable('ssnit') && !empty($staffIds)
            ? DB::table('ssnit')->whereIn('staffid', $staffIds)->get()->keyBy('staffid')
            : collect();

        $petraMap = Schema::hasTable('petra') && !empty($staffIds)
            ? DB::table('petra')->whereIn('staffid', $staffIds)->get()->keyBy('staffid')
            : collect();

        $mapped = [];
        $ser = 1;

        foreach ($rawRows as $r) {
            $staffId = trim((string) ($this->extractFirst($r, [
                'staff_id', 'staffid', 'staffida', 'employ', 'employid', 'id',
                'STAFFID', 'STAFF_ID', 'StaffID',
            ]) ?? ''));

            $emp = $staffId !== '' ? $empDataMap->get($staffId) : null;
            $ssnitRec = $staffId !== '' ? $ssnitMap->get($staffId) : null;
            $petraRec = $staffId !== '' ? $petraMap->get($staffId) : null;

            $rawName = (string) ($this->extractFirst($r, [
                'name', 'employeename', 'employee_name', 'empoyeename', 'name1', 'names', 'fullname', 'NAME',
            ]) ?? ($emp->employeename ?? ''));
            // GRA rule: Exclude commas from employee names
            $cleanName = trim(preg_replace('/\s+/', ' ', str_replace(',', ' ', $rawName)));

            $tinOrGhCard = trim((string) ($this->extractFirst($r, [
                'gh_card', 'ghcard', 'gh_card_number', 'ghcardnumber', 'ghcard1', 'ghanacard', 'tin', 'COL 12', 'col12',
            ]) ?? ($emp->ghcard ?? $ssnitRec->national ?? $petraRec->ghcard ?? '')));

            // Skip completely blank trailing/summary rows
            if ($staffId === '' && $cleanName === '' && $tinOrGhCard === '') {
                continue;
            }

            $basicSalary = $this->toFloat($this->extractFirst($r, [
                'earned_basic_salary', 'basic_earned', 'basic_salary_earned', 'basicsalaryearned_ghc',
                'basicsalaryearned', 'basicentitlement', 'basicentitled', 'basic_salary',
                'BASE_SALARY_GHC', 'base_salary_ghc', 'base_salary', 'BASICSALARY_GHC', 'basicsalary', 'basic',
            ]));

            $overtimeIncome = $this->toFloat($this->extractFirst($r, [
                'totalovertime', 'total_overtime', 'total_overtime_amount', 'total_overtime_amt',
                'overtime_amount', 'OVERTIME_GHC', 'overtime',
            ]));

            $bonusTotal = $this->toFloat($this->extractFirst($r, [
                'bonus', 'performbonus', 'performancebonus', 'performance_final',
                '13month', 'thirteenth_month_bonus', 'annaulbonus', 'BONUS_EARNINGS_ALLOWANCE',
            ]));

            $accommodation = $this->toFloat($this->extractFirst($r, ['accommodation']));

            // Cash allowances: prefer explicit total_allowance, else sum individual allowances
            $explicitAllowance = $this->extractFirst($r, ['total_allowance']);
            if ($explicitAllowance !== null && $explicitAllowance !== '') {
                $cashAllowances = $this->toFloat($explicitAllowance);
            } else {
                $cashAllowances = 0.0;
                $allowanceCols = [
                    'transport', 'transport_allowance', 'TRANSPORTALLOWANCE', 'TRANSPORT_ALLOWANCE_GHC',
                    'transport_earned', 'food', 'food_allowance', 'foodallowance', 'airtime',
                    'nightallo', 'night_allowance', 'night_duty_allowance', 'nightallowance',
                    'responseallo', 'medical', 'fuel_and_rent_allowance', 'allowance',
                    'ADDITIONAL_ALLOWANCE_GHC', 'call_allowance', 'house_allowance',
                    'traffic_allowance', 'risk_allowance', 'rent_allowance', 'commission',
                    'incentive', 'arrears', 'backpay', 'refunds', 'refund', 'leavepay', 'other_income',
                ];
                foreach ($allowanceCols as $ac) {
                    $val = $this->extractExact($r, $ac);
                    if ($val !== null) {
                        $cashAllowances += $this->toFloat($val);
                    }
                }

                // Fallback: if no explicit allowance columns summed up, derive from gross - basic - overtime - bonus
                if ($cashAllowances == 0.0) {
                    $gross = $this->toFloat($this->extractFirst($r, [
                        'gross_salary', 'gross', 'grosspay', 'GROSSSALARY_GHC', 'GROSS_SALARY_GHC', 'totalearn', 'total_cash_emolument',
                    ]));
                    if ($gross > $basicSalary) {
                        $derived = $gross - $basicSalary - $overtimeIncome - $bonusTotal;
                        if ($derived > 0.01) {
                            $cashAllowances = round($derived, 2);
                        }
                    }
                }
            }

            $ssnitEe = $this->toFloat($this->extractFirst($r, [
                'ssnit_ee', 'ssnit_5_5_percent', 'SSNIT_5_5_PERCENT', 'ssnit_ee_5_5',
                'ssnit_ee_05', 'SSNITEE_0_5', 'ssnitee', 'ssnitamt', 'ssfyee', 'ssnit',
            ]));

            $paidSsnit = $ssnitEe > 0 ? 'Yes' : 'No';

            $position = (string) ($this->extractFirst($r, ['position', 'designation', 'desig', 'jobtitle', 'grade', 'categories', 'staff_category']) ?? ($emp->position ?? ''));
            $category = $this->inferCategory($position);

            $nationality = strtolower(trim((string) ($emp->nationality ?? '')));
            $nonResident = ($category === 'Expatriate' || ($nationality !== '' && !str_contains($nationality, 'ghana'))) ? 'Yes' : 'No';
            if ($nationality === '') {
                $nonResident = 'No';
            }

            $systemPaye = $this->toFloat($this->extractFirst($r, [
                'paye', 'PAYE_GHC', 'ee_paye', 'totaltax', 'total_tax', 'totaltaxdeduct', 'totaltaxdeduction', 'totaltaxdeductions',
            ]));

            $row = [
                'ser_no'               => $ser++,
                'staff_id'             => $staffId,
                'tin_gh_card'          => $tinOrGhCard,
                'name'                 => $cleanName,
                'category'             => $category,
                'non_resident'         => $nonResident,
                'secondary_employment' => 'No',
                'paid_ssnit'           => $paidSsnit,
                'basic_salary'         => round($basicSalary, 2),
                'third_tier'           => 0.0,
                'cash_allowances'      => round($cashAllowances, 2),
                'bonus_income'         => round($bonusTotal, 2),
                'excess_bonus'         => 0.0,
                'accommodation'        => round($accommodation, 2),
                'vehicle'              => 0.0,
                'non_cash_benefit'     => 0.0,
                'mortgage_relief'      => 0.0,
                'deductible_reliefs'   => 0.0,
                'overtime_income'      => round($overtimeIncome, 2),
                'redundancy_pay'       => 0.0,
                'remarks'              => '',
                'system_paye'          => round($systemPaye, 2),
            ];

            $mapped[] = array_merge($row, $this->computeGraCalculations($row));
        }

        return [
            'table' => $tableName,
            'rows'  => $mapped,
        ];
    }

    /**
     * Mirror the exact Excel formulas in paye_template.xlsm for UI preview & CSV export.
     */
    public function computeGraCalculations(array $row): array
    {
        $basic = (float) ($row['basic_salary'] ?? 0);
        $paidSsnit = ($row['paid_ssnit'] ?? 'No') === 'Yes';
        $ssf = $paidSsnit ? round(0.055 * $basic, 2) : 0.0;

        $thirdTier = (float) ($row['third_tier'] ?? 0);
        $cashAllowances = (float) ($row['cash_allowances'] ?? 0);
        $bonus = (float) ($row['bonus_income'] ?? 0);
        $bonusTax = round(0.05 * $bonus, 2);
        $excessBonus = (float) ($row['excess_bonus'] ?? 0);

        $totalCashEmolument = round($basic + $cashAllowances + $excessBonus, 2);

        $accom = (float) ($row['accommodation'] ?? 0);
        $vehicle = (float) ($row['vehicle'] ?? 0);
        $nonCash = (float) ($row['non_cash_benefit'] ?? 0);
        $totalAssessable = round($totalCashEmolument + $accom + $vehicle + $nonCash, 2);

        $mortgage = (float) ($row['mortgage_relief'] ?? 0);
        $deductible = (float) ($row['deductible_reliefs'] ?? 0);
        $totalReliefs = round($ssf + $thirdTier + $mortgage + $deductible, 2);

        $chargeable = max(0.0, round($totalAssessable - $totalReliefs, 2));

        $category = $row['category'] ?? self::DEFAULT_CATEGORY;
        $nonRes = ($row['non_resident'] ?? 'No') === 'Yes';

        $taxDeductible = 0.0;
        if ($nonRes) {
            $taxDeductible = round(0.25 * $chargeable, 2);
        } elseif ($category === 'Part-time Employee') {
            $taxDeductible = round(0.10 * $chargeable, 2);
        } elseif ($category === 'Casual Staff') {
            $taxDeductible = round(0.05 * $chargeable, 2);
        } else {
            // GRA graduated scale from paye_template.xlsm: {588,668,768,3668,19668,50000} & {0.05,0.05,0.075,0.075,0.05,0.05}
            $thresholds = [588, 668, 768, 3668, 19668, 50000];
            $rates      = [0.05, 0.05, 0.075, 0.075, 0.05, 0.05];
            foreach ($thresholds as $i => $t) {
                if ($chargeable > $t) {
                    $taxDeductible += ($chargeable - $t) * $rates[$i];
                }
            }
            $taxDeductible = round($taxDeductible, 2);
        }

        $overtime = (float) ($row['overtime_income'] ?? 0);
        $halfBasic = 0.5 * $basic;
        if ($overtime <= $halfBasic) {
            $overtimeTax = round(0.05 * $overtime, 2);
        } else {
            $overtimeTax = round(($halfBasic * 0.05) + (($overtime - $halfBasic) * 0.10), 2);
        }

        $totalTaxPayable = round($bonusTax + $taxDeductible + $overtimeTax, 2);

        return [
            'ssf'                  => $ssf,
            'bonus_tax'            => $bonusTax,
            'total_cash_emolument' => $totalCashEmolument,
            'total_assessable'     => $totalAssessable,
            'total_reliefs'        => $totalReliefs,
            'chargeable_income'    => $chargeable,
            'tax_deductible'       => $taxDeductible,
            'overtime_tax'         => $overtimeTax,
            'total_tax_payable'    => $totalTaxPayable,
        ];
    }

    /**
     * Populate the official GRA paye_template.xlsm directly via ZipArchive XML patching.
     * Preserves 100% of VBA macros, upload_data Excel Table, dropdowns, and formulas.
     */
    public function generateXlsm(array $meta, array $rows): string
    {
        $masterPath = storage_path('app/templates/paye_template.xlsm');
        if (!file_exists($masterPath)) {
            throw new \RuntimeException('Master paye_template.xlsm not found in storage/app/templates.');
        }

        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0775, true);
        }

        $outPath = $tempDir . '/paye_export_' . uniqid() . '.xlsm';
        copy($masterPath, $outPath);

        $zip = new ZipArchive();
        if ($zip->open($outPath) !== true) {
            throw new \RuntimeException('Unable to open paye_template.xlsm archive.');
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        if ($sheetXml === false) {
            $zip->close();
            throw new \RuntimeException('sheet1.xml not found inside paye_template.xlsm.');
        }

        // 1. Update Employer Header Metadata (Rows 6, 8, 10)
        $employerName = (string) ($meta['employer_name'] ?? self::DEFAULT_EMPLOYER_NAME);
        $employerTin  = (string) ($meta['employer_tin'] ?? self::DEFAULT_EMPLOYER_TIN);
        $monthMmYyyy  = (string) ($meta['month_mm_yyyy'] ?? date('m/Y'));
        $taxOffice    = (string) ($meta['tax_office'] ?? self::DEFAULT_TAX_OFFICE);

        $sheetXml = $this->setInlineStringCell($sheetXml, 'D8', $employerName);
        $sheetXml = $this->setInlineStringCell($sheetXml, 'U8', $monthMmYyyy);
        $sheetXml = $this->setInlineStringCell($sheetXml, 'D10', $employerTin);
        if ($taxOffice !== '' && !in_array($taxOffice, ['LTO', 'TSC'], true)) {
            $sheetXml = $this->setInlineStringCell($sheetXml, 'G7', $taxOffice);
        }

        // 2. Clear any sample rows (15..60) in the master template first, then populate our rows
        $maxClearRow = max(60, 15 + count($rows));
        $rowCount = count($rows);

        // Input column letters in DATA ENTRY (leaving formula columns I, M, O, S, V, W, X, Z, AA untouched!)
        $inputCols = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'J', 'K', 'L', 'N', 'P', 'Q', 'R', 'T', 'U', 'Y', 'AB', 'AC'];

        $sheetXml = preg_replace_callback(
            '/<row r="(\d+)"[^>]*>.*?<\/row>/s',
            function ($match) use ($rows, $rowCount, $maxClearRow, $inputCols) {
                $rNum = (int) $match[1];
                if ($rNum < 15 || $rNum > $maxClearRow) {
                    return $match[0];
                }

                $rowXml = $match[0];
                $idx = $rNum - 15;

                if ($idx < $rowCount) {
                    $data = $rows[$idx];
                    $cellMap = [
                        'A'  => ['type' => 'num', 'val' => $idx + 1],
                        'B'  => ['type' => 'str', 'val' => (string) ($data['tin_gh_card'] ?? '')],
                        'C'  => ['type' => 'str', 'val' => str_replace(',', ' ', (string) ($data['name'] ?? ''))],
                        'D'  => ['type' => 'str', 'val' => (string) ($data['category'] ?? self::DEFAULT_CATEGORY)],
                        'E'  => ['type' => 'str', 'val' => (string) ($data['non_resident'] ?? 'No')],
                        'F'  => ['type' => 'str', 'val' => (string) ($data['secondary_employment'] ?? 'No')],
                        'G'  => ['type' => 'str', 'val' => (string) ($data['paid_ssnit'] ?? 'Yes')],
                        'H'  => ['type' => 'num', 'val' => (float) ($data['basic_salary'] ?? 0)],
                        'J'  => ['type' => 'numOrEmpty', 'val' => (float) ($data['third_tier'] ?? 0)],
                        'K'  => ['type' => 'numOrEmpty', 'val' => (float) ($data['cash_allowances'] ?? 0)],
                        'L'  => ['type' => 'numOrEmpty', 'val' => (float) ($data['bonus_income'] ?? 0)],
                        'N'  => ['type' => 'numOrEmpty', 'val' => (float) ($data['excess_bonus'] ?? 0)],
                        'P'  => ['type' => 'numOrEmpty', 'val' => (float) ($data['accommodation'] ?? 0)],
                        'Q'  => ['type' => 'numOrEmpty', 'val' => (float) ($data['vehicle'] ?? 0)],
                        'R'  => ['type' => 'numOrEmpty', 'val' => (float) ($data['non_cash_benefit'] ?? 0)],
                        'T'  => ['type' => 'numOrEmpty', 'val' => (float) ($data['mortgage_relief'] ?? 0)],
                        'U'  => ['type' => 'numOrEmpty', 'val' => (float) ($data['deductible_reliefs'] ?? 0)],
                        'Y'  => ['type' => 'numOrEmpty', 'val' => (float) ($data['overtime_income'] ?? 0)],
                        'AB' => ['type' => 'numOrEmpty', 'val' => (float) ($data['redundancy_pay'] ?? 0)],
                        'AC' => ['type' => 'str', 'val' => (string) ($data['remarks'] ?? '')],
                    ];

                    foreach ($cellMap as $col => $spec) {
                        $coord = $col . $rNum;
                        $rowXml = $this->replaceCellInRow($rowXml, $coord, $spec['type'], $spec['val']);
                    }
                } else {
                    // Clear any leftover sample data in rows beyond our dataset
                    foreach ($inputCols as $col) {
                        if ($col === 'A') {
                            continue; // Keep serial number
                        }
                        $rowXml = $this->replaceCellInRow($rowXml, $col . $rNum, 'empty', '');
                    }
                }

                return $rowXml;
            },
            $sheetXml
        );

        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);

        // 3. Ensure Excel recalculates all formulas automatically on open
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        if ($workbookXml !== false && !str_contains($workbookXml, 'fullCalcOnLoad="1"')) {
            $workbookXml = preg_replace('/<calcPr\b([^>]*?)\/?>/', '<calcPr$1 fullCalcOnLoad="1"/>', $workbookXml, 1);
            $zip->addFromString('xl/workbook.xml', $workbookXml);
        }

        $zip->close();

        return $outPath;
    }

    /**
     * Generate a direct GRA-compatible CSV export.
     */
    public function generateCsv(array $rows): string
    {
        $headers = [
            'Ser. No',
            'TIN / Ghana Card Number',
            'Name of Employee',
            'Category of Staff',
            'Non-Resident',
            'Secondary Employment',
            'Paid SSNIT',
            'Basic Salary',
            'Social Security Fund',
            'Third Tier Pension',
            'Cash Allowances',
            'Bonus Income (up to 15% of Annual Basic salary)',
            'Final Tax on Bonus Income',
            'Excess Bonus',
            'Total Cash Emolument',
            'Accommodation Element',
            'Vehicle Element',
            'Non Cash Benefit',
            'Total Assessible Income',
            'Mortgage Interest Relief',
            'Deductible Reliefs',
            'Total Reliefs',
            'Chargeable Income',
            'Tax Deductible',
            'Overtime Income',
            'Overtime Tax',
            'Total Tax Payable to GRA',
            'Redundancy Pay',
            'Remarks',
        ];

        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, $headers);

        foreach ($rows as $i => $row) {
            $calc = $this->computeGraCalculations($row);
            fputcsv($handle, [
                $i + 1,
                $row['tin_gh_card'] ?? '',
                str_replace(',', ' ', (string) ($row['name'] ?? '')),
                $row['category'] ?? self::DEFAULT_CATEGORY,
                $row['non_resident'] ?? 'No',
                $row['secondary_employment'] ?? 'No',
                $row['paid_ssnit'] ?? 'Yes',
                number_format((float) ($row['basic_salary'] ?? 0), 2, '.', ''),
                number_format($calc['ssf'], 2, '.', ''),
                number_format((float) ($row['third_tier'] ?? 0), 2, '.', ''),
                number_format((float) ($row['cash_allowances'] ?? 0), 2, '.', ''),
                number_format((float) ($row['bonus_income'] ?? 0), 2, '.', ''),
                number_format($calc['bonus_tax'], 2, '.', ''),
                number_format((float) ($row['excess_bonus'] ?? 0), 2, '.', ''),
                number_format($calc['total_cash_emolument'], 2, '.', ''),
                number_format((float) ($row['accommodation'] ?? 0), 2, '.', ''),
                number_format((float) ($row['vehicle'] ?? 0), 2, '.', ''),
                number_format((float) ($row['non_cash_benefit'] ?? 0), 2, '.', ''),
                number_format($calc['total_assessable'], 2, '.', ''),
                number_format((float) ($row['mortgage_relief'] ?? 0), 2, '.', ''),
                number_format((float) ($row['deductible_reliefs'] ?? 0), 2, '.', ''),
                number_format($calc['total_reliefs'], 2, '.', ''),
                number_format($calc['chargeable_income'], 2, '.', ''),
                number_format($calc['tax_deductible'], 2, '.', ''),
                number_format((float) ($row['overtime_income'] ?? 0), 2, '.', ''),
                number_format($calc['overtime_tax'], 2, '.', ''),
                number_format($calc['total_tax_payable'], 2, '.', ''),
                number_format((float) ($row['redundancy_pay'] ?? 0), 2, '.', ''),
                $row['remarks'] ?? '',
            ]);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    private function setInlineStringCell(string $xml, string $coord, string $value): string
    {
        return $this->replaceCellInRow($xml, $coord, 'str', $value);
    }

    private function replaceCellInRow(string $rowXml, string $coord, string $type, mixed $value): string
    {
        $pattern = '/<c r="' . preg_quote($coord, '/') . '"([^>]*?)(?:\/>|>.*?<\/c>)/s';

        return preg_replace_callback($pattern, function ($m) use ($coord, $type, $value) {
            // Preserve style attribute s="..." and strip any old t="..."
            $attrs = $m[1];
            $styleAttr = '';
            if (preg_match('/\bs="(\d+)"/', $attrs, $sm)) {
                $styleAttr = ' s="' . $sm[1] . '"';
            }

            if ($type === 'empty' || ($type === 'numOrEmpty' && (float) $value == 0.0) || ($type === 'str' && $value === '')) {
                return '<c r="' . $coord . '"' . $styleAttr . '/>';
            }

            if ($type === 'num' || $type === 'numOrEmpty') {
                return '<c r="' . $coord . '"' . $styleAttr . '><v>' . ((float) $value) . '</v></c>';
            }

            $escaped = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            return '<c r="' . $coord . '"' . $styleAttr . ' t="inlineStr"><is><t>' . $escaped . '</t></is></c>';
        }, $rowXml, 1);
    }

    private function inferCategory(string $text): string
    {
        $lower = strtolower($text);
        if (str_contains($lower, 'expatriate') || str_contains($lower, 'expat')) {
            return 'Expatriate';
        }
        if (str_contains($lower, 'director') || str_contains($lower, 'manager') || str_contains($lower, 'head of') || str_contains($lower, 'ceo') || str_contains($lower, 'cfo')) {
            return 'Management';
        }
        if (str_contains($lower, 'senior') || str_contains($lower, 'supervisor') || str_contains($lower, 'lead') || str_contains($lower, 'officer')) {
            return 'Seniors';
        }
        if (str_contains($lower, 'casual')) {
            return 'Casual Staff';
        }
        if (str_contains($lower, 'part-time') || str_contains($lower, 'part time')) {
            return 'Part-time Employee';
        }
        return self::DEFAULT_CATEGORY;
    }

    private function extractFirst(object $row, array $candidates): mixed
    {
        $arr = (array) $row;
        // Build lowercase lookup once per row
        $lowerMap = [];
        foreach ($arr as $k => $v) {
            $lowerMap[strtolower($k)] = $v;
        }
        foreach ($candidates as $col) {
            if (array_key_exists($col, $arr) && $arr[$col] !== null && $arr[$col] !== '') {
                return $arr[$col];
            }
            $lc = strtolower($col);
            if (array_key_exists($lc, $lowerMap) && $lowerMap[$lc] !== null && $lowerMap[$lc] !== '') {
                return $lowerMap[$lc];
            }
        }
        return null;
    }

    private function extractExact(object $row, string $col): mixed
    {
        $arr = (array) $row;
        if (array_key_exists($col, $arr)) {
            return $arr[$col];
        }
        $lc = strtolower($col);
        foreach ($arr as $k => $v) {
            if (strtolower($k) === $lc) {
                return $v;
            }
        }
        return null;
    }

    private function toFloat(mixed $val): float
    {
        if ($val === null || $val === '') {
            return 0.0;
        }
        if (is_numeric($val)) {
            return (float) $val;
        }
        $clean = preg_replace('/[^0-9.\-]/', '', (string) $val);
        return is_numeric($clean) ? (float) $clean : 0.0;
    }
}
