<?php

namespace App\Http\Controllers;

use App\Services\Export\SpreadsheetExporter;

use App\Models\MonthlySalary;
use App\Models\Client;
use App\Models\ClientTemplateColumn;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\IOFactory;

class SalaryPaymentController extends Controller
{
    private function authorizeBfaClient(Request $request, string $clientIdentifier): void
    {
        if (preg_match('/transsion[\s_-]*bfa|transburkina|tbfa/i', $clientIdentifier)) {
            $user = $request->user();
            abort_unless($user && ($user->is_super_admin || $user->can('view transsion bfa')), 403);
        }
    }

    public function index(Request $request, $client_dbname)
    {
        $this->authorizeBfaClient($request, (string) $client_dbname);
        $client = Client::where('client_dbname', $client_dbname)
            ->orWhere('slug', $client_dbname)
            ->firstOrFail();
        $client_dbname = $client->client_dbname;

        $month = $request->input('month', now()->format('Y-m'));
        $date = Carbon::createFromFormat('Y-m', $month);
        $formattedMonth = $date->format('F Y');
        $tableName = MonthlySalary::generateTableName($client_dbname, $month);

        if (!DB::getSchemaBuilder()->hasTable($tableName)) {
            return Inertia::render('Payroll/SalaryPayment/Index', [
                'client' => $client,
                'records' => new \Illuminate\Pagination\LengthAwarePaginator([], 0, 10),
                'selectedMonth' => $month,
                'formattedMonth' => $formattedMonth,
                'totalRecords' => 0,
                'searchCount' => null,
                'flash' => ['error' => "No data available for {$formattedMonth}. Please upload using the correct template."],
            ]);
        }

        $query = DB::table("{$tableName} as ms")
            ->leftJoin('bankdetails as bd', 'ms.staffida', '=', 'bd.employid')
            ->select(
                'ms.staffida',
                'ms.name',
                'bd.shop',
                'bd.bank',
                'bd.account',
                'bd.code',
                'bd.branch',
                'ms.netpay'
            );

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('ms.staffida', 'like', "%{$search}%")
                  ->orWhere('ms.name', 'like', "%{$search}%")
                  ->orWhere('bd.bank', 'like', "%{$search}%");
            });
        }

        $sort = $request->input('sort', 'staffida');
        $order = $request->input('order', 'asc');
        $sortColumn = match ($sort) {
            'shop', 'department' => 'bd.shop',
            'bank', 'bankname'   => 'bd.bank',
            'account', 'alcnum'  => 'bd.account',
            'code'               => 'bd.code',
            'branch'             => 'bd.branch',
            default              => "ms.{$sort}",
        };
        $query->orderBy($sortColumn, $order);

        $perPage = 10;
        $records = $query->paginate($perPage)->appends($request->query());

        $totalRecords = DB::table($tableName)->count();
        $searchCount = $search ? $query->count() : null;

        return Inertia::render('Payroll/SalaryPayment/Index', [
            'client' => $client,
            'records' => $records,
            'selectedMonth' => $month,
            'formattedMonth' => $formattedMonth,
            'totalRecords' => $totalRecords,
            'searchCount' => $searchCount,
            'flash' => session()->has('success') ? ['success' => session('success')] :
                     (session()->has('error') ? ['error' => session('error')] : null),
        ]);
    }

    public function export(Request $request, $client_dbname)
    {
        $this->authorizeBfaClient($request, (string) $client_dbname);
        try {
            $client = Client::where('client_dbname', $client_dbname)
                ->orWhere('slug', $client_dbname)
                ->firstOrFail();
            $client_dbname = $client->client_dbname;

            $month = $request->input('month');
            $date = Carbon::createFromFormat('Y-m', $month);
            $tableName = MonthlySalary::generateTableName($client_dbname, $month);

            if (!DB::getSchemaBuilder()->hasTable($tableName)) {
                return response()->json(['error' => "No data for {$date->format('F Y')}"], 404);
            }

            $query = DB::table("{$tableName} as ms")
                ->leftJoin('bankdetails as bd', 'ms.staffida', '=', 'bd.employid')
                ->select('ms.staffida', 'ms.name', 'bd.shop', 'bd.bank', 'bd.account', 'bd.code', 'bd.branch', 'ms.netpay');

            if ($search = $request->input('search')) {
                $query->where(function ($q) use ($search) {
                    $q->where('ms.staffida', 'like', "%{$search}%")
                      ->orWhere('ms.name', 'like', "%{$search}%")
                      ->orWhere('bd.bank', 'like', "%{$search}%");
                });
            }

            $sort = $request->input('sort', 'staffida');
            $order = $request->input('order', 'asc');
            $sortColumn = match ($sort) {
                'shop', 'department' => 'bd.shop',
                'bank', 'bankname'   => 'bd.bank',
                default              => "ms.{$sort}",
            };
            $query->orderBy($sortColumn, $order);

            $records = $query->get()->map(fn($r) => [
                'staffida' => $r->staffida,
                'name'     => $r->name,
                'shop'     => $r->shop,
                'bank'     => $r->bank,
                'account'  => $r->account,
                'code'     => $r->code,
                'branch'   => $r->branch,
                'netpay'   => $r->netpay ? (float)$r->netpay : null,
            ]);

            // Return JSON if requested via API/Fetch or download Excel binary stream
            if ($request->wantsJson() && !$request->has('download')) {
                return response()->json($records);
            }

            $filename = "SalaryPayment_" . ($month ?? 'export') . ".xlsx";
            return SpreadsheetExporter::exportSalaryPayment($records, $filename);
        } catch (\Exception $e) {
            Log::error("Export failed", ['error' => $e->getMessage()]);
            return response()->json(['error' => 'Export failed'], 500);
        }
    }

    // FULLY DYNAMIC UPLOAD — EXPECTS EXACT TEMPLATE HEADERS
    public function upload(Request $request, $client_dbname)
    {
        $this->authorizeBfaClient($request, (string) $client_dbname);
        $request->validate([
            'file'  => ['required', 'file', 'extensions:xlsx,xls,csv,ods', 'max:10240'],
            'month' => ['required', 'date_format:Y-m'],
        ]);

        try {
            $client = Client::where('client_dbname', $client_dbname)
                ->orWhere('slug', $client_dbname)
                ->firstOrFail();
            $client_dbname = $client->client_dbname;

            $selectedMonth = $request->input('month');
           $tableName = MonthlySalary::generateTableName($client_dbname, $selectedMonth);
MonthlySalary::forClient($client_dbname, $selectedMonth);



            $file = $request->file('file');
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getRealPath());
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();

            // Detect header row dynamically within first 10 rows
            $headerRowIndex = 0;
            $uploadedHeaders = [];
            foreach (array_slice($rows, 0, 10, true) as $rIdx => $candidateRow) {
                $nonEmpty = array_filter($candidateRow, fn($c) => trim((string)$c) !== '');
                if (count($nonEmpty) >= 3) {
                    $rowStr = strtolower(implode(' ', $candidateRow));
                    if (str_contains($rowStr, 'staff') || str_contains($rowStr, 'name') || str_contains($rowStr, 'basic') || str_contains($rowStr, 'net') || str_contains($rowStr, 'gross') || str_contains($rowStr, 'salary')) {
                        $headerRowIndex = $rIdx;
                        $uploadedHeaders = $candidateRow;
                        break;
                    }
                }
            }
            if (empty($uploadedHeaders) && !empty($rows)) {
                $uploadedHeaders = $rows[0];
                $headerRowIndex = 0;
            }
            $rows = array_slice($rows, $headerRowIndex + 1);
            $uploadedHeaders = array_map('trim', $uploadedHeaders);

            // CLIENT-SPECIFIC HEADER MAPPING (EXACT FROM TEMPLATE)
            $headerMaps = [
                'transsion' => $this->getTranssionHeaders(),
                'transsiontec' => $this->getTranssionHeaders(),
                'melcom' => $this->getMelcomHeaders(),
                'nyonkopa' => $this->getNyonkopaHeaders(),
                'honda' => $this->getHondaHeaders(),
                'transsnet' => $this->getTranssnetHeaders(),
                'jkay' => $this->getJkayHeaders(),
                'pz' => $this->getPzHeaders(),
                'twelliumaccra' => $this->getTwelliumAccraHeaders(),
                'shefer' => $this->getSheferHeaders(),
                'fonpackage' => $this->getFonpackageHeaders(),
                'driverssnit' => $this->getDriverssnitHeaders(),
                'centurypay' => $this->getCenturypayHeaders(),
                'a2feed' => $this->getA2feedHeaders(),
                'a2poultry' => $this->getA2poultryHeaders(),
                'olambwh' => $this->getOlambwhHeaders(),
                'offload' => $this->getOffloadHeaders(),
                'hygieneexternal' => $this->getHygieneexternalHeaders(),
                'olamhygiene' => $this->getOlamhygieneHeaders(),
                'olamtem' => $this->getOlamtemHeaders(),
                'bungegh' => $this->getBungeghHeaders(),
                'twellium' => $this->getTwelliumHeaders(),
            ];

            // Check if this client is using dynamic template columns (new clients or customized templates)
            $dynamicColumns = ClientTemplateColumn::getActiveColumnsForTemplate($client_dbname, 'payroll');
            $isLegacyExactMatch = isset($headerMaps[$client_dbname]) && empty(array_diff($headerMaps[$client_dbname], $uploadedHeaders));

            if ($dynamicColumns->isNotEmpty() && !$isLegacyExactMatch) {
                // DYNAMIC MODE: Build mapping from ClientTemplateColumn
                $headerToDb = [];
                $requiredDbCols = [
                    'staffida' => 'Staff ID',
                    'name'     => 'Employee Name',
                    'netpay'   => 'Net Pay',
                ];

                foreach ($dynamicColumns as $col) {
                    $dbCol = match ($col->column_key) {
                        'staff_id'                                  => 'staffida',
                        'name', 'employee_name', 'full_name'        => 'name',
                        'net_pay', 'take_home', 'take_home_pay'     => 'netpay',
                        'basic_salary', 'basic'                     => 'basic',
                        'days_worked', 'workdays'                   => 'workdays',
                        'gross_salary', 'gross_pay', 'gross'        => 'grosspay',
                        'employer_ssnit', 'ssnit_er', 'ssnitamt'    => 'ssnitamt',
                        'employee_ssnit', 'ssnit_ee', 'ssnit'       => 'ssnit',
                        'petra', 'tier_2', 'tier2'                  => 'petra',
                        'taxable_income'                            => 'taxbase',
                        'paye', 'income_tax'                        => 'paye',
                        'total_deductions', 'deductions'            => 'otherdeduction',
                        'salary_loan', 'loan'                       => 'loan',
                        'department'                                => 'department',
                        'position'                                  => 'position',
                        'shop', 'location', 'workplace'             => 'workplace',
                        'bank_name', 'bank'                         => 'bankname',
                        'account_number', 'account'                 => 'alcnum',
                        'branch'                                    => 'branch',
                        'start_date'                                => 'constart',
                        'end_date'                                  => 'conend',
                        'total_overtime', 'overtime'                => 'otworkingday',
                        'total_allowance', 'allowance'              => 'allowance',
                        default => preg_replace('/[^a-zA-Z0-9_]/', '', strtolower($col->column_key)),
                    };

                    $headerToDb[strtolower(trim($col->display_label))] = $dbCol;
                    if (!empty($col->header_aliases)) {
                        foreach (explode(',', $col->header_aliases) as $alias) {
                            $cleanAlias = strtolower(trim($alias));
                            if (!empty($cleanAlias)) {
                                $headerToDb[$cleanAlias] = $dbCol;
                            }
                        }
                    }
                }

                // Add robust aliases for core fields
                $fallbackAliases = [
                    'staff id' => 'staffida', 'staffid' => 'staffida', 'staff_id' => 'staffida', 'id' => 'staffida', 'emp id' => 'staffida',
                    'employee name' => 'name', 'name' => 'name', 'full name' => 'name', 'staff name' => 'name', 'names' => 'name',
                    'net pay' => 'netpay', 'netpay' => 'netpay', 'net_pay' => 'netpay', 'take home' => 'netpay', 'take home pay' => 'netpay',
                    'basic salary' => 'basic', 'basic' => 'basic', 'basicsalary' => 'basic',
                    'gross salary' => 'grosspay', 'gross' => 'grosspay', 'gross pay' => 'grosspay',
                    'total deductions' => 'otherdeduction', 'deductions' => 'otherdeduction', 'total deduction' => 'otherdeduction',
                    'employer ssnit' => 'ssnitamt', 'employer ssnit (13%)' => 'ssnitamt', 'ssnit 13%' => 'ssnitamt', 'ssnit er' => 'ssnitamt',
                    'employee ssnit' => 'ssnit', 'employee ssnit (5.5%)' => 'ssnit', 'ssnit 5.5%' => 'ssnit', 'ssnit ee' => 'ssnit',
                    'tier 2' => 'petra', 'tier 2 (petra 5%)' => 'petra', 'petra' => 'petra',
                    'paye' => 'paye', 'paye tax' => 'paye', 'income tax' => 'paye', 'tax' => 'paye',
                    'taxable income' => 'taxbase',
                    'days worked' => 'workdays', 'days' => 'workdays',
                    'department' => 'department', 'position' => 'position',
                ];
                foreach ($fallbackAliases as $fa => $dbC) {
                    if (!isset($headerToDb[$fa])) {
                        $headerToDb[$fa] = $dbC;
                    }
                }

                // Map uploaded column indices to database columns
                $uploadedColToDb = [];
                foreach ($uploadedHeaders as $idx => $rawHeader) {
                    $clean = strtolower(trim((string)$rawHeader));
                    if (isset($headerToDb[$clean])) {
                        $uploadedColToDb[$idx] = $headerToDb[$clean];
                        continue;
                    }
                    $stripped = preg_replace('/[^a-z0-9]/', '', $clean);
                    foreach ($headerToDb as $hKey => $tDb) {
                        if (preg_replace('/[^a-z0-9]/', '', $hKey) === $stripped) {
                            $uploadedColToDb[$idx] = $tDb;
                            break;
                        }
                    }
                }

                // Validate required columns
                $mappedCols = array_values($uploadedColToDb);
                $missingRequired = [];
                foreach ($requiredDbCols as $reqDb => $reqLabel) {
                    if (!in_array($reqDb, $mappedCols, true)) {
                        $missingRequired[] = $reqLabel;
                    }
                }
                if (!empty($missingRequired)) {
                    return redirect()->back()->with('error', 'Invalid template. Missing required column(s): ' . implode(', ', array_unique($missingRequired)));
                }

                $existingStaffIds = DB::table($tableName)->pluck('staffida')->toArray();
                $duplicateStaffIds = [];
                $validRecords = [];
                $errors = [];

                foreach ($rows as $index => $row) {
                    $rowNumber = $index + 2;

                    // Skip empty rows
                    $nonEmpty = array_filter($row, fn($c) => trim((string)$c) !== '');
                    if (empty($nonEmpty)) continue;

                    $record = [];
                    $staffId = null;
                    $name = null;
                    $netpay = null;

                    foreach ($uploadedColToDb as $idx => $dbCol) {
                        $val = trim((string)($row[$idx] ?? ''));

                        if (in_array($dbCol, ['netpay', 'basic', 'grosspay', 'ssnitamt', 'ssnit', 'petra', 'taxbase', 'paye', 'otherdeduction', 'loan', 'allowance', 'otworkingday', 'workdays'], true)) {
                            $cleanNum = preg_replace('/[^0-9.-]/', '', str_replace(',', '', $val));
                            $numVal = (is_numeric($cleanNum) && $cleanNum !== '') ? (float)$cleanNum : 0.0;
                            if ($dbCol === 'netpay') $netpay = $numVal;
                            $record[$dbCol] = $numVal;
                        } else {
                            if ($dbCol === 'staffida') $staffId = $val;
                            if ($dbCol === 'name') $name = $val;
                            $record[$dbCol] = $val;
                        }
                    }

                    // Skip sample placeholder row from template builder (e.g. STF001 / John Doe)
                    if (strcasecmp($staffId, 'STF001') === 0 || (str_ends_with(strtoupper($staffId), '001') && strcasecmp($name, 'John Doe') === 0) || strcasecmp($name, 'John Doe') === 0) {
                        continue;
                    }

                    // Skip repeated header row
                    if (in_array(strtolower($staffId), ['staff id', 'staffid', 'staff_id', 'id', 'staff no'], true)) {
                        continue;
                    }

                    // Auto-calculate total deductions if gross and net are present and deductions was not uploaded
                    if (!isset($record['otherdeduction']) && isset($record['grosspay']) && isset($record['netpay'])) {
                        $diff = (float)$record['grosspay'] - (float)$record['netpay'];
                        $record['otherdeduction'] = $diff > 0 ? round($diff, 2) : 0.0;
                    }

                    if (empty($staffId)) {
                        $errors[] = "Row {$rowNumber}: Staff ID missing";
                        continue;
                    }
                    if (empty($name)) {
                        $errors[] = "Row {$rowNumber}: Name missing";
                        continue;
                    }
                    if (is_null($netpay)) {
                        $errors[] = "Row {$rowNumber}: Invalid Net Pay";
                        continue;
                    }

                    if (in_array($staffId, $existingStaffIds) || in_array($staffId, array_column($validRecords, 'staffida'))) {
                        $duplicateStaffIds[] = $staffId;
                        continue;
                    }

                    $validRecords[] = $record;
                }

                if (!empty($errors)) {
                    $msg = count($errors) > 5 ? implode(' | ', array_slice($errors, 0, 5)) . ' | ...' : implode(' | ', $errors);
                    return redirect()->back()->with('error', $msg);
                }

                if (!empty($duplicateStaffIds)) {
                    return redirect()->back()->with('error', 'Duplicates: ' . implode(', ', array_unique($duplicateStaffIds)));
                }

                if (!empty($validRecords)) {
                    // Ensure table has all necessary columns dynamically
                    $tableColumns = Schema::getColumnListing($tableName);
                    $firstRecordKeys = array_keys($validRecords[0]);
                    $missingColumns = array_diff($firstRecordKeys, $tableColumns);

                    if (!empty($missingColumns)) {
                        Schema::table($tableName, function ($table) use ($missingColumns) {
                            foreach ($missingColumns as $mCol) {
                                $table->string($mCol, 150)->nullable();
                            }
                        });
                        $tableColumns = Schema::getColumnListing($tableName);
                    }

                    $safeRecords = array_map(function ($rec) use ($tableColumns) {
                        return array_intersect_key($rec, array_flip($tableColumns));
                    }, $validRecords);

                    DB::table($tableName)->insert($safeRecords);

                    // Auto-sync baseline staff into master ssnit table if not already present
                    $clientLabel = $client->short_name ?? $client->client_name ?? $client_dbname;
                    $this->syncStaffToSsnitTable($validRecords, $clientLabel);
                }

                return redirect()->back()->with('success', 'Uploaded ' . count($validRecords) . ' records successfully!');
            }

            // LEGACY MODE: For clients using older hardcoded static templates
            $expectedHeaders = $headerMaps[$client_dbname] ?? $this->getTranssionHeaders();
            $headerToDb = $this->getHeaderToDbMap($client_dbname);

            // VALIDATE HEADERS
            $missing = array_diff($expectedHeaders, $uploadedHeaders);
            if (!empty($missing)) {
                return redirect()->back()->with('error', 'Invalid template. Missing columns: ' . implode(', ', array_slice($missing, 0, 5)));
            }

            $existingStaffIds = DB::table($tableName)->pluck('staffida')->toArray();
            $duplicateStaffIds = [];
            $validRecords = [];
            $errors = [];

            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2;
                $record = [];

                $staffId = null;
                $name = null;
                $netpay = null;

                foreach ($expectedHeaders as $idx => $header) {
                    $value = trim($row[$idx] ?? '');

                    if (isset($headerToDb[$header])) {
                        $dbCol = $headerToDb[$header];

                        if ($dbCol === 'netpay') {
                            $clean = preg_replace('/[^0-9.]/', '', $value);
                            $value = is_numeric($clean) ? (float)$clean : null;
                            $netpay = $value;
                        }

                        if ($dbCol === 'staffida') $staffId = $value;
                        if ($dbCol === 'name') $name = $value;

                        $record[$dbCol] = $value;
                    }
                }

                // Merge any custom columns present in uploaded row
                $customVals = \App\Models\PayrollColumn::extractCustomColumnValues($row, $uploadedHeaders, $client_dbname);
                if (!empty($customVals)) {
                    $record = array_merge($record, $customVals);
                }

                // Dynamically map any standard columns that used changed header names or aliases
                $allMapped = \App\Models\PayrollColumn::mapRowHeadersToDb($row, $uploadedHeaders, $client_dbname);
                foreach ($allMapped as $dbCol => $val) {
                    if ($dbCol !== 'staffida' && $dbCol !== 'name' && $val !== null) {
                        $record[$dbCol] = $val;
                    }
                }

                // Skip dummy sample row if present
                if (strcasecmp($staffId, 'STF001') === 0 || strcasecmp($name, 'John Doe') === 0) {
                    continue;
                }

                if (empty($staffId)) {
                    $errors[] = "Row {$rowNumber}: Staff ID missing";
                    continue;
                }
                if (empty($name)) {
                    $errors[] = "Row {$rowNumber}: Name missing";
                    continue;
                }
                if (is_null($netpay)) {
                    $errors[] = "Row {$rowNumber}: Invalid Net Pay";
                    continue;
                }
                if (in_array($staffId, $existingStaffIds) || in_array($staffId, array_column($validRecords, 'staffida'))) {
                    $duplicateStaffIds[] = $staffId;
                    continue;
                }

                $validRecords[] = $record;
            }

            if (!empty($errors)) {
                $msg = count($errors) > 5 ? implode(' | ', array_slice($errors, 0, 5)) . ' | ...' : implode(' | ', $errors);
                return redirect()->back()->with('error', $msg);
            }

            if (!empty($duplicateStaffIds)) {
                return redirect()->back()->with('error', 'Duplicates: ' . implode(', ', array_unique($duplicateStaffIds)));
            }

            if (!empty($validRecords)) {
                $tableCols = Schema::getColumnListing($tableName);
                $safeRecords = !empty($tableCols)
                    ? array_map(fn($r) => array_intersect_key($r, array_flip($tableCols)), $validRecords)
                    : $validRecords;

                DB::table($tableName)->insert($safeRecords);

                // Auto-sync baseline staff into master ssnit table if not already present
                $clientLabel = $client->short_name ?? $client->client_name ?? $client_dbname;
                $this->syncStaffToSsnitTable($validRecords, $clientLabel);
            }

            return redirect()->back()->with('success', 'Uploaded ' . count($validRecords) . ' records successfully!');

        } catch (\Exception $e) {
            Log::error('Upload failed', ['client' => $client_dbname, 'error' => $e->getMessage()]);
            return redirect()->back()->with('error', 'Upload failed: ' . $e->getMessage());
        }
    }

    public function delete(Request $request, $client_dbname)
    {
        $this->authorizeBfaClient($request, (string) $client_dbname);
        $client = Client::where('client_dbname', $client_dbname)
            ->orWhere('slug', $client_dbname)
            ->firstOrFail();
        $client_dbname = $client->client_dbname;

        $month = $request->input('month', now()->format('Y-m'));
        $tableName = MonthlySalary::generateTableName($client_dbname, $month);

        if (DB::getSchemaBuilder()->hasTable($tableName)) {
            DB::table($tableName)->truncate();
            return redirect()->back()->with('success', 'Records deleted.');
        }

        return redirect()->back()->with('error', 'No records found.');
    }

    public function downloadTemplate(Request $request, $client_dbname)
    {
        $this->authorizeBfaClient($request, (string) $client_dbname);
        $client = Client::where('client_dbname', $client_dbname)
            ->orWhere('slug', $client_dbname)
            ->firstOrFail();
        $client_dbname = $client->client_dbname;

        // If client has customized template columns, use the dynamic TemplateBuilderService
        if (\App\Models\ClientTemplateColumn::where('client_dbname', $client_dbname)->where('module', 'payroll')->exists()) {
            return (new \App\Services\Payroll\TemplateBuilderService())->downloadResponse($client_dbname, 'payroll');
        }

        $headerMaps = [
            'transsion'       => $this->getTranssionHeaders(),
            'transsiontec'    => $this->getTranssionHeaders(),
            'melcom'          => $this->getMelcomHeaders(),
            'nyonkopa'        => $this->getNyonkopaHeaders(),
            'honda'           => $this->getHondaHeaders(),
            'transsnet'       => $this->getTranssnetHeaders(),
            'jkay'            => $this->getJkayHeaders(),
            'pz'              => $this->getPzHeaders(),
            'twelliumaccra'   => $this->getTwelliumAccraHeaders(),
            'shefer'          => $this->getSheferHeaders(),
            'fonpackage'      => $this->getFonpackageHeaders(),
            'driverssnit'     => $this->getDriverssnitHeaders(),
            'centurypay'      => $this->getCenturypayHeaders(),
            'a2feed'          => $this->getA2feedHeaders(),
            'a2poultry'       => $this->getA2poultryHeaders(),
            'olambwh'         => $this->getOlambwhHeaders(),
            'offload'         => $this->getOffloadHeaders(),
            'hygieneexternal' => $this->getHygieneexternalHeaders(),
            'olamhygiene'     => $this->getOlamhygieneHeaders(),
            'olamtem'         => $this->getOlamtemHeaders(),
            'bungegh'         => $this->getBungeghHeaders(),
            'twellium'        => $this->getTwelliumHeaders(),
        ];

        $headers = $headerMaps[$client_dbname] ?? $this->getTranssionHeaders();

        $exampleRow = array_fill(0, count($headers), '');
        $exampleRow[0] = strtoupper(substr($client_dbname, 0, 3)) . '001';
        $exampleRow[1] = 'John Doe';
        $exampleRow[array_key_last($exampleRow)] = '5000.00';

        // Augment with dynamic custom columns!
        \App\Models\PayrollColumn::augmentTemplate($headers, $exampleRow, $client_dbname);

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($headers, null, 'A1');
        $sheet->fromArray([$exampleRow], null, 'A2');

        // Styling
        $styleArray = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '1e40af']],
        ];
        $sheet->getStyle('A1:' . $sheet->getHighestColumn() . '1')->applyFromArray($styleArray);
        foreach (range('A', $sheet->getHighestColumn()) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $sheet->freezePane('A2');

        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
        $fileName = "{$client->short_name}_Payroll_Template_" . now()->format('M_Y') . ".xlsx";
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);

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
    // ==================== ALL HEADER FUNCTIONS (IN CORRECT ORDER) ====================

    private function getTranssionHeaders() {
        return ['Staff ID', 'Name', 'Department', 'Hire Date', 'Contract Start', 'Contract End', 'Position', 'Grade',
            'Categories', 'Workplace', 'Bank Name', 'Account Number', 'Branch', 'SSNIT', 'COL 12', 'Work Days',
            'Leave Days', 'OT Work Days', 'OT Weekend', 'Basic', 'Performance Bonus', 'Coefficient', 'Performance Standard',
            'Allowance', 'Commission', 'OT Working Day', 'OT Holiday', 'Other', 'Annual Bonus', 'Leave Deduction',
            'Other Deduction', 'Loan', 'Gross Pay', 'Excess', 'Total Emoluments', 'Accommodation', 'Charge Income',
            'Petra', 'SSNIT Amount', 'NSSF', 'Tax Base', 'PAYE', 'Annual Tax', 'Net Pay', 'HR Cost', 'Brand Name'];
    }

    private function getMelcomHeaders() {
        return ['employ', 'empoyeename', 'outsourcename', 'designation', 'joindate', 'shopname', 'category',
            'saturdayot', 'actualdays', 'night', 'halfdays', 'satoffdays', 'sunoffdays', 'leavededuct',
            'absentdays', 'absenthrs', 'holiday', 'weekdaysOT', 'weekendOT', 'holidayot', 'basic',
            'absentwithoutpay', 'basicentitlement', 'transport', 'normalovertime', 'saturdayovertime',
            'holidayotamt', 'gross', 'total_cash_emolument', 'total_assessable_income', 'ssnit', 'taxable', 'paye', 'totalovertime', 'overtimetax',
            'totaltax', 'trust', 'totaldeduction', 'banktransfer'];
    }

    private function getNyonkopaHeaders() {
        return ['staff_id', 'employee_name', 'start_date', 'position', 'work_location', 'base_salary',
            'fuel_and_rent_allowance', 'gross_salary', 'management_fee_8', 'getfund_2_5', 'nhil_2_5',
            'covid_19_1', 'vat_15', 'medical_insurance', 'employer_provident_fund_5', 'thirteenth_month_bonus',
            'ssnit_er_13', 'cost_to_nyonkopa', 'ssnit_ee_5_5', 'taxable_income', 'paye', 'thirteenth_month_tax',
            'total_taxation', 'total_deductions', 'take_home_pay'];
    }

    private function getHondaHeaders() {
        return ['STAFFID', 'NAME', 'DATEOFEMPLOYMENT', 'POSITION', 'BASICSALARY_GHC', 'LEGALWORKDAYS',
            'NUMBEROFDAYSWORKED', 'LEAVEDAYS', 'LEAVEAMOUNT', 'BASICSALARYEARNED_GHC', 'PERFORMANCEBONUSSTANDARD',
            'COEFFICIENT', 'PERFORMANCEBONUS', 'TRANSPORTALLOWANCE', 'foodallowance', 'medicalinsurance',
            'GROSSSALARY_GHC', 'MANAGEMENTFEE_8', 'GETFUND_2_5', 'NHIL_2_5', 'COVID_19_1', 'VAT_15',
            'SSF_13', 'COSTTOHONDA_GHC', 'SSNITEE_0_5', 'PETRA_5', 'TAXABLEINCOME_GHC', 'PAYE_GHC',
            'TOTALDEDUCTIONS_GHC', 'TAKEHOMEPAY_GHC', 'BANK', 'ACCOUNTNUMBER', 'BRANCH', 'SSNITNUMBER', 'GHCARDNUMBER'];
    }

    private function getTranssnetHeaders() {
        return ['staffid', 'name', 'business_line', 'department', 'position', 'hired_date', 'last_date', 'work_place', 'staff_category', 'expiration_date', 'contracting_entity', 'bank_name', 'account_name', 'bank_account_no', 'branch_code', 'basic', 'performance_basis', 'coefficient', 'performance_final', 'call_allowance', 'house_allowance', 'traffic_allowance', 'commission', 'severance_pay', 'other_income', 'work_days', 'absent_days', 'absent_days_deduction', 'other_deduction', 'gross_salary', 'petra_ee_5', 'ssnit_ee_05', 'base_for_paye', 'ee_paye', 'ssnit_er_13', 'outsourced_service', 'getfund', 'nhiil', 'covid_19', 'vat_for_music_ghana', 'total_cost_of_outsource_service', 'ee_cost', 'er_cost', 'after_tax_deductions', 'netpay', 'total_hr_cost'];
    }

    private function getJkayHeaders() {
        return ['staff_id', 'name', 'position', 'join_date', 'basic_salary', 'legalworkdays', 'daily_rate', 'days_worked', 'absentee_days', 'absent_deductions', 'earned_basic_salary', 'saturdays_worked', 'saturday_rate', 'saturday_amount', 'total_days_amount', 'overtime_hours', 'overtime_rate', 'overtime_amount', 'night_allowance', 'totalovertime', 'gross_salary', 'management_fee', 'getfund', 'nhil', 'covid19', 'vat', 'ssf', 'cost_to_jkay', 'ssnit_ee', 'taxable_income', 'paye', 'overtime_tax', 'surcharge_or_student_loan', 'total_deductions', 'take_home_pay'];
    }

    private function getPzHeaders() {
        return ['staffid', 'name', 'dept', 'basic', 'overtime', 'incentive', 'bonus', 'other', '13month', 'totalearn', 'ssnitee', 'overtimetaxt', 'pf', 'taxable', 'ssniter', '13tax', 'totaltaxdeduct', 'totaldeduct', 'netpay', 'bank1', 'account1', 'branch1', 'ssnit1', 'ghcard'];
    }

    private function getTwelliumAccraHeaders() {
        return ['staff_id', 'name', 'position', 'start_date', 'basic_salary', 'legal_work_days', 'days_worked', 'absent_days', 'absent_deduction', 'basic_earned', 'weekday_hours', 'weekday_overtime_amt', 'saturday_hours', 'saturday_overtime_amt', 'num_sundays_holidays', 'sunday_holiday_overtime_amt', 'overtimerefund', 'total_overtime_amt', 'gross_salary', 'management_fee', 'getfund', 'nhil', 'covid_19', 'vat_15', 'ssf_13', 'medical_insurance', 'end_of_year', 'ppe', 'workmen_compensation', 'cost_to_twellium', 'ssnit_ee', 'taxable_income', 'paye', 'deductions', 'total_deductions', 'net_salary', 'refund', 'take_home_pay'];
    }

    private function getSheferHeaders() {
        return ['staff_id', 'name1', 'position', 'department', 'startdate', 'basic', 'total_weekdays', 'no_of_days_worked', 'leavepay', 'absent_days', 'basic_earned', 'nightdays', 'weekdayOT_hours', 'weekdayOT_rate', 'weekdayOT_amount', 'weekendOT_hours', 'weekendOT_rate', 'weekendOT_amount', 'sunOT_hours', 'sunOT_rate', 'sunOT_amount', 'fixedotbasic', 'fixedot', 'total_overtime', 'foodbasic', 'food', 'airtimebasic', 'airtime', 'nightallo', 'responsebasic', 'responseallo', 'transbasic', 'transport', 'medicalbasic', 'medical', 'total_allowance', 'gross', 'emp_ssnit_13_percent', 'ssnit_5_5_percent', 'taxable_income', 'paye', 'ot_tax', 'total_tax', 'absent_without_pay', 'salaryloan', 'total_deductions', 'refunds', 'net_pay'];
    }

    private function getFonpackageHeaders() {
        return ['staff_id', 'name', 'position', 'date_of_employment', 'basic_salary', 'legal_work_days', 'number_of_days_worked', 'no_of_absent_days', 'absent_days_deduction', 'basic_salary_earned', 'number_of_days_on_night_duty', 'normal_weekday_overtime_hours', 'normal_weekday_overtime_rate', 'weekday_overtime_total', 'saturday_overtime_hours', 'saturday_overtime_rate', 'saturday_overtime_total', 'sunday_holiday_overtime_hours', 'sunday_holiday_overtime_rate', 'sunday_holiday_overtime_total', 'total_overtime_amount', 'night_duty_allowance', 'gross_salary', 'ssf_13', 'medical_insurance', 'ppe', 'workmen_compensation', 'management_fee_10', 'getfund_2_5', 'nhil_2_5', 'covid_19_1', 'vat_15', 'cost_to_fon_packaging', 'gross_salary_repeat', 'ssnit_ee_5_5', 'taxable_income', 'paye', 'overtime_tax', 'total_taxation', 'total_deductions', 'take_home_pay'];
    }

    private function getDriverssnitHeaders() {
        return ['employ', 'name', 'report', 'dept', 'dob', 'joindate', 'ssnitnum', 'age', 'remarks', 'salary', 'week', 'basic', 'allowance', 'sat', 'satOT', 'ssfyee', 'ssfy er', 'paye', 'ottax', 'advance', 'totaldeduct', 'netpay', 'servicecharge'];
    }

    private function getCenturypayHeaders() {
        return ['employ', 'empoyeename', 'outsourced', 'desig', 'joindate', 'shopname', 'actualdays', 'night', 'halfdays', 'satoffdays', 'sunoffdays', 'leavedays', 'absentdays', 'holiday', 'weekdaysOT', 'weekendOT', 'basic', 'absentwithoutpay', 'basicentitlement', 'transport', 'nightallowance', 'normalovertime', 'saturdayovertime', 'gross', 'ssnit', 'taxable', 'paye', 'totalovertime', 'overtimetax', 'totaltax', 'advance', 'totaldeduction', 'netpay'];
    }

    private function getA2feedHeaders() {
        return ['staff_id', 'name', 'position', 'join_date', 'basic_salary', 'days_worked', 'absenteeism_days', 'absent_days_deductions', 'basic_salary_earned', 'risk_allowance', 'rent_allowance', 'transport_standard', 'transport_earned', 'weekday_overtime_hours', 'weekday_overtime_rate', 'weekday_overtime_amount', 'sunday_overtime_hours', 'sunday_overtime_rate', 'sunday_overtime_amount', 'total_overtime_amount', 'gross_salary', 'management_fee_8', 'getfund_2_5', 'nhil_2_5', 'covid_1', 'vat_15', 'ssf_13', 'medical_insurance', 'workmens_compensation', 'cost_to_a2_agro', 'gross_salary_repeat', 'ssnit_ee_5_5', 'taxable_income', 'paye', 'overtime_tax', 'other_deductions', 'total_deductions', 'take_home_pay', 'ssnit_number', 'gh_card', 'bank', 'account_number', 'branch'];
    }

    private function getA2poultryHeaders() {
        return ['staff_id', 'name', 'position', 'join_date', 'basic_salary', 'legalwork', 'days_worked', 'absenteeism_days', 'absent_days_deductions', 'basic_salary_earned', 'transport_standard', 'transport_earned', 'fixed_sunday_overtime', 'sundays_worked', 'sunday_overtime_amount', 'gross_salary', 'management_fee_8', 'getfund_2_5', 'nhil_2_5', 'covid_1', 'vat_15', 'ssf_13', 'medical_insurance', 'workmens_compensation', 'cost_to_a2_agro', 'gross_salary_repeat', 'ssnit_ee_5_5', 'taxable_income', 'paye', 'overtime_tax', 'other_deductions', 'total_deductions', 'take_home_pay', 'ssnit_number', 'gh_card', 'bank', 'account_number', 'branch'];
    }

    private function getOlambwhHeaders() {
        return ['id', 'name', 'basic', 'workdays', 'f&trate', 'weekdayhr', 'weekdaytonage', 'weekdayrate', 'amt', 'weekdayothr', 'weekdayottonage', 'weekdayotrate', 'weekdayotamt1', 'weekendhr', 'weekendtonage', 'weekendrate', 'amount', 'leavedays', 'totalamount', 'phonecredit', 'ssnit13', 'f&tamount', 'servicecharge', 'getfund', 'nhil', 'covid', 'vat', 'costtoolam', 'ssnitee', 'taxincome', 'totaltax', 'totaldeduction', 'netpay', 'bank1', 'account2', 'branch', 'ssnit2', 'ghcard1'];
    }

    private function getOffloadHeaders() {
        return ['StaffID', 'employeename', 'workarea', 'basicsalary', 'arrears', 'gross', 'servicecharge', 'getfund', 'nhil', 'covid', 'vat', 'ssf', 'costtoolam', 'ssnitee', 'taxableincome', 'totaltaxdeductions', 'totaldeductions', 'takehomepay', 'bankaa', 'accountnumberaa', 'branchaa', 'ssnitaa'];
    }

    private function getHygieneexternalHeaders() {
        return ['staffid', 'employeename', 'workarea', 'startdate', 'basicsalary', 'legalworkdays', 'noofdayspresent', 'basicsalaryearned', 'weekdayovertimehr', 'weekdayovertimetotal', 'weekendovertimehr', 'weekendovertimetotal', 'totalamount', 'transport', 'servicecharge', 'getfund', 'nhil', 'covid', 'vat', 'ssf', 'costtoolam', 'ssnitee', 'taxableincome', 'totaltaxdeductions', 'totaldeductions', 'takehomepay', 'bank', 'accountnumber', 'branch', 'ssnit', 'ghcard'];
    }

    private function getOlamhygieneHeaders() {
        return ['id', 'names', 'dept', 'noofdays', 'extraldays', 'total1', 'rate', 'total2', 'overtimehr', 'overtimetotal', 'overtimeweekend', 'overtimetotal2', 'totalamount', 'transport', 'servicecharge', 'getfund', 'nhil', 'covid19', 'vat', 'ssf', 'leave1', 'night', 'nightallowance', 'medical', 'costofolam', 'ssnitee', 'taxableincome', 'totaltaxdeduction', 'totaldeduction', 'takehome', 'bank1', 'account1', 'branch1', 'ssnit12', 'ghcard1'];
    }

    private function getOlamtemHeaders() {
        return ['id', 'names', 'dept', 'noofdays', 'extraldays', 'total1', 'rate', 'total2', 'overtimehr', 'overtimetotal', 'overtimeweekend', 'overtimetotal2', 'totalamount', 'transport', 'servicecharge', 'getfund', 'nhil', 'covid19', 'vat', 'ssf', 'leave1', 'night', 'nightallowance', 'crane', 'medical', 'costofolam', 'ssnitee', 'taxableincome', 'totaltaxdeduction', 'totaldeduction', 'takehome', 'bank1', 'account1', 'branch1', 'ssnit12', 'ghcard1'];
    }

    private function getBungeghHeaders() {
        return ['STAFF_ID', 'NAME', 'POSITION', 'BASE_SALARY_GHC', 'TRANSPORT_ALLOWANCE_GHC', 'ADDITIONAL_ALLOWANCE_GHC', 'OVERTIME_GHC', 'BONUS_EARNINGS_ALLOWANCE', 'GROSS_SALARY_GHC', 'MANAGEMENT_FEE_5_PERCENT', 'SSNIT_ER_13_PERCENT', 'GETFUND_2_5_PERCENT', 'NHIL_2_5_PERCENT', 'COVID_19_1_PERCENT', 'VAT_15_PERCENT', 'COST_TO_BUNGE_GHC', 'gross2', 'SSNIT_5_5_PERCENT', 'TAXABLE_INCOME_GHC', 'PAYE_GHC', 'BONUS_TAX', 'TOTAL_TAXATION_GHC', 'TAKE_HOME_PAY_GHC', 'BANK', 'ACCOUNT_NUMBER', 'BRANCH', 'SSNIT', 'GH_CARD_NUMBER'];
    }

    private function getTwelliumHeaders() {
        return ['employ', 'name', 'department', 'dateemploy', 'expected_work_days', 'total_hours_worked', 'basic', 'basic_earned', 'food_allowance', 'night_allowance', 'refund', 'allowance', 'deduction', 'ssnit_ee', 'taxable_income', 'paye', 'ssf', 'welfare', 'medical_insurance', 'workmens_compensation', 'risk_allowance', 'end_of_year', 'ppe', 'staff_cost', 'mgt_fee', 'gfl', 'nhil', 'covid', 'vat', 'c2c', 'weekday_overtime_hours', 'weekday_overtime_rate', 'weekday_overtime_amount', 'offday_holiday_overtime_hours', 'offday_holiday_overtime_rate', 'offday_holiday_overtime_total', 'special_day_overtime_hours', 'special_day_overtime_rate', 'special_day_overtime_amount', 'total_overtime_amount', 'overtime_tax', 'total_taxation', 'total_deductions', 'netpay'];
    }

    // ==================== DB MAPPING ====================

    private function getHeaderToDbMap($client_dbname) {
        $maps = [
            'transsion' => array_combine($this->getTranssionHeaders(), [
                'staffida','name','department','hiredate','constart','conend','position','grade',
                'categories','workplace','bankname','alcnum','branch','ssnit','col12','workdays',
                'leavedays','otworkdays','otweekend','basic','performbonus','coefficient','performstand',
                'allowance','commission','otworkingday','otholiday','other','annaulbonus','leavededuction',
                'otherdeduction','loan','grosspay','excess','totalemolu','accommodation','chargeincome',
                'petra','ssnitamt','nssf','taxbase','paye','annaultax','netpay','hrcost','brandname'
            ]),
            'melcom' => ['employ'=>'staffida', 'empoyeename'=>'name', 'banktransfer'=>'netpay'],
            'nyonkopa' => ['staff_id'=>'staffida', 'employee_name'=>'name', 'take_home_pay'=>'netpay'],
            'honda' => ['STAFFID'=>'staffida', 'NAME'=>'name', 'TAKEHOMEPAY_GHC'=>'netpay'],
            'transsnet' => ['staffid'=>'staffida', 'name'=>'name', 'netpay'=>'netpay'],
            'jkay' => ['staff_id'=>'staffida', 'name'=>'name', 'take_home_pay'=>'netpay'],
            'pz' => ['staffid'=>'staffida', 'name'=>'name', 'netpay'=>'netpay'],
            'twelliumaccra' => ['staff_id'=>'staffida', 'name'=>'name', 'take_home_pay'=>'netpay'],
            'shefer' => ['staff_id'=>'staffida', 'name1'=>'name', 'net_pay'=>'netpay'],
            'fonpackage' => ['staff_id'=>'staffida', 'name'=>'name', 'take_home_pay'=>'netpay'],
            'driverssnit' => ['employ'=>'staffida', 'name'=>'name', 'netpay'=>'netpay'],
            'centurypay' => ['employ'=>'staffida', 'empoyeename'=>'name', 'netpay'=>'netpay'],
            'a2feed' => ['staff_id'=>'staffida', 'name'=>'name', 'take_home_pay'=>'netpay'],
            'a2poultry' => ['staff_id'=>'staffida', 'name'=>'name', 'take_home_pay'=>'netpay'],
            'olambwh' => ['id'=>'staffida', 'name'=>'name', 'netpay'=>'netpay'],
            'offload' => ['StaffID'=>'staffida', 'employeename'=>'name', 'takehomepay'=>'netpay'],
            'hygieneexternal' => ['staffid'=>'staffida', 'employeename'=>'name', 'takehomepay'=>'netpay'],
            'olamhygiene' => ['id'=>'staffida', 'names'=>'name', 'takehome'=>'netpay'],
            'olamtem' => ['id'=>'staffida', 'names'=>'name', 'takehome'=>'netpay'],
            'bungegh' => ['STAFF_ID'=>'staffida', 'NAME'=>'name', 'TAKE_HOME_PAY_GHC'=>'netpay'],
            'twellium' => ['employ'=>'staffida', 'name'=>'name', 'netpay'=>'netpay'],
        ];

        return $maps[$client_dbname] ?? $maps['transsion'];
    }

    /**
     * Auto-sync baseline employee records into master ssnit table if missing.
     */
    private function syncStaffToSsnitTable(array $records, string $clientName): void
    {
        try {
            if (!Schema::hasTable('ssnit')) {
                return;
            }

            $staffIds = array_filter(array_column($records, 'staffida'));
            if (empty($staffIds)) {
                return;
            }

            $existingSsnit = DB::table('ssnit')
                ->whereIn('staffid', $staffIds)
                ->pluck('staffid')
                ->toArray();

            $newEntries = [];
            $now = now();

            foreach ($records as $rec) {
                $staffId = trim((string)($rec['staffida'] ?? ''));
                $name = trim((string)($rec['name'] ?? ''));

                if ($staffId === '' || $name === '' || in_array($staffId, $existingSsnit, true)) {
                    continue;
                }

                $parts = preg_split('/\s+/', $name);
                $lastName = '';
                $firstName = '';
                $otherName = '';

                if (count($parts) === 1) {
                    $firstName = $parts[0];
                    $lastName = $parts[0];
                } elseif (count($parts) === 2) {
                    $lastName = $parts[0];
                    $firstName = $parts[1];
                } else {
                    $lastName = array_shift($parts);
                    $firstName = array_shift($parts);
                    $otherName = implode(' ', $parts);
                }

                $newEntries[] = [
                    'staffid'    => $staffId,
                    'shop'       => $clientName,
                    'lastname'   => $lastName,
                    'firstname'  => $firstName,
                    'othername'  => $otherName,
                    'ssnit1a'    => null,
                    'national'   => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $existingSsnit[] = $staffId;
            }

            if (!empty($newEntries)) {
                DB::table('ssnit')->insert($newEntries);
            }
        } catch (\Exception $e) {
            Log::warning('Auto-sync staff to ssnit failed: ' . $e->getMessage());
        }
    }
}
