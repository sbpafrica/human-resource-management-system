<?php

namespace App\Http\Controllers;

use App\Models\TranssionBfaContract;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class TranssionBfaContractController extends Controller
{
    private function authorizeBfa(Request $request): void
    {
        $user = $request->user();
        if (!$user || $user->is_super_admin || $user->can('view transsion bfa')) {
            return;
        }
        $hasBfaClient = DB::table('user_client')
            ->join('client', 'client.id', '=', 'user_client.client_id')
            ->where('user_client.user_id', $user->id)
            ->where(function ($q) {
                $q->where('client.client_name', 'like', '%Transsion BFA%')
                    ->orWhere('client.client_name', 'like', '%Transburkina%')
                    ->orWhere('client.short_name', 'like', '%TBFA%')
                    ->orWhere('client.slug', 'like', '%transsion-bfa%');
            })
            ->exists();
        abort_unless($hasBfaClient, 403);
    }

    public function index(Request $request)
    {
        $this->authorizeBfa($request);

        $search = trim((string) $request->input('search', ''));
        $contractType = trim((string) $request->input('contract_type', ''));
        $sort = $request->input('sort', 'created_at');
        $order = $request->input('order', 'desc') === 'asc' ? 'asc' : 'desc';

        if (!Schema::hasTable('transsion_bfa_contracts')) {
            return Inertia::render('TranssionBfa/Contracts/Index', [
                'contracts' => [
                    'data' => [],
                    'links' => [],
                    'total' => 0,
                ],
                'contractTypes' => TranssionBfaContract::CONTRACT_TYPES,
                'filters' => [
                    'search' => $search,
                    'contract_type' => $contractType,
                    'sort' => $sort,
                    'order' => $order,
                ],
                'totalRecords' => 0,
                'searchCount' => null,
                'flash' => [
                    'error' => 'The transsion_bfa_contracts table is not migrated yet. Please run php artisan migrate.',
                ],
            ]);
        }

        $query = TranssionBfaContract::query();
        if ($contractType !== '') {
            $query->where('contract_type', $contractType);
        }

        $totalRecords = (clone $query)->count();
        $searchCount = null;

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('staff_id', 'like', "%{$search}%")
                    ->orWhere('employee_name', 'like', "%{$search}%")
                    ->orWhere('client_bu', 'like', "%{$search}%")
                    ->orWhere('position', 'like', "%{$search}%")
                    ->orWhere('work_place', 'like', "%{$search}%");
            });
            $searchCount = (clone $query)->count();
        }

        $allowedSorts = ['staff_id', 'employee_name', 'contract_type', 'client_bu', 'position', 'start_date', 'end_date', 'created_at'];
        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'created_at';
        }

        $contracts = $query->orderBy($sort, $order)->paginate(10)->withQueryString();

        return Inertia::render('TranssionBfa/Contracts/Index', [
            'contracts' => $contracts,
            'contractTypes' => TranssionBfaContract::CONTRACT_TYPES,
            'filters' => [
                'search' => $search,
                'contract_type' => $contractType,
                'sort' => $sort,
                'order' => $order,
            ],
            'totalRecords' => $totalRecords,
            'searchCount' => $searchCount,
            'flash' => session()->only(['success', 'error']),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeBfa($request);
        $validated = $this->validatePayload($request);
        TranssionBfaContract::create($validated);

        return redirect()->route('transsion-bfa.contracts.index')
            ->with('success', 'Contract created successfully.');
    }

    public function update(Request $request, int $id)
    {
        $this->authorizeBfa($request);
        $contract = TranssionBfaContract::findOrFail($id);
        $validated = $this->validatePayload($request);
        $contract->update($validated);

        return redirect()->route('transsion-bfa.contracts.index')
            ->with('success', 'Contract updated successfully.');
    }

    public function destroy(Request $request, int $id)
    {
        $this->authorizeBfa($request);
        $contract = TranssionBfaContract::findOrFail($id);
        $contract->delete();

        return redirect()->route('transsion-bfa.contracts.index')
            ->with('success', 'Contract deleted successfully.');
    }

    public function download(Request $request, int $id)
    {
        $this->authorizeBfa($request);
        $contract = TranssionBfaContract::findOrFail($id);
        $lang = strtolower((string) $request->input('lang', $contract->language ?: 'en'));
        if (!in_array($lang, ['en', 'fr'], true)) {
            $lang = 'en';
        }

        $view = match ($contract->contract_type) {
            'permanent' => $lang === 'fr'
                ? 'pdf.transsion-bfa-permanent-contract-fr'
                : 'pdf.transsion-bfa-permanent-contract-en',
            default => 'pdf.transsion-bfa-fixed-term-contract',
        };

        $pdf = Pdf::loadView($view, ['contract' => $contract])
            ->setPaper('a4', 'portrait');

        $safeName = preg_replace('/[^A-Za-z0-9_\-]/', '_', $contract->staff_id ?: $contract->employee_name);
        $langSuffix = $contract->contract_type === 'permanent' ? '_' . strtoupper($lang) : '';
        return $pdf->download("Transsion_BFA_Contract_{$safeName}{$langSuffix}.pdf");
    }

    public function downloadTemplate(Request $request)
    {
        $this->authorizeBfa($request);
        $contractType = $request->input('contract_type', 'fixed_term');
        if (!array_key_exists($contractType, TranssionBfaContract::CONTRACT_TYPES)) {
            $contractType = 'fixed_term';
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        if ($contractType === 'permanent') {
            $headers = [
                'A1' => 'Staff ID',
                'B1' => 'Contract Type',
                'C1' => 'Language (en/fr)',
                'D1' => 'Title (Mr./Ms.)',
                'E1' => 'Employee Name',
                'F1' => 'Nationality',
                'G1' => 'Residence',
                'H1' => 'Client / BU',
                'I1' => 'Position',
                'J1' => 'Place of Work',
                'K1' => 'Start Date',
                'L1' => 'Working Hours',
                'M1' => 'Basic Monthly Salary (FCFA)',
                'N1' => 'KPI (FCFA)',
                'O1' => 'Work Allowance (FCFA)',
                'P1' => 'Transport Allowance (FCFA)',
                'Q1' => 'Housing Allowance (FCFA)',
                'R1' => 'Done At',
                'S1' => 'Issue Date',
            ];
            $sample = [
                'A2' => 'TBFA002',
                'B2' => 'permanent',
                'C2' => 'en',
                'D2' => 'Mr.',
                'E2' => 'Cedric Wendimi SOME',
                'F2' => 'Burkinabe',
                'G2' => 'Ouagadougou',
                'H2' => 'TECNO BU',
                'I2' => 'Senior Channel Specialist',
                'J2' => 'Ouagadougou',
                'K2' => '2026-12-01',
                'L2' => '09:00 - 17:40',
                'M2' => 90000,
                'N2' => 165000,
                'O2' => 20000,
                'P2' => 20000,
                'Q2' => 50000,
                'R2' => 'Ouagadougou',
                'S2' => '2026-11-30',
            ];
            $fileName = 'transsion_bfa_permanent_contract_template.xlsx';
        } else {
            $headers = [
                'A1' => 'Staff ID',
                'B1' => 'Contract Type',
                'C1' => 'Title (Mr./Ms.)',
                'D1' => 'Employee Name',
                'E1' => 'Nationality',
                'F1' => 'Residence',
                'G1' => 'Client / BU',
                'H1' => 'Position',
                'I1' => 'Place of Work',
                'J1' => 'Start Date',
                'K1' => 'End Date',
                'L1' => 'Probationary Period',
                'M1' => 'Basic Monthly Salary (FCFA)',
                'N1' => 'KPI (FCFA)',
                'O1' => 'Transport (FCFA)',
                'P1' => 'Communication (FCFA)',
                'Q1' => 'Done At',
                'R1' => 'Issue Date',
            ];
            $sample = [
                'A2' => 'TBFA001',
                'B2' => 'fixed_term',
                'C2' => 'Mr.',
                'D2' => "CONVOLBO Placide François D'Assise",
                'E2' => 'Burkinabé',
                'F2' => 'Ouagadougou',
                'G2' => 'ITEL ACCESSOIRES BU',
                'H2' => 'Sales Representative',
                'I2' => 'Ouagadougou',
                'J2' => '2026-12-09',
                'K2' => '2027-12-08',
                'L2' => 'three (03) months',
                'M2' => 60000,
                'N2' => 40000,
                'O2' => 10000,
                'P2' => 5000,
                'Q2' => 'Ouagadougou',
                'R2' => '2026-12-09',
            ];
            $fileName = 'transsion_bfa_fixed_term_contract_template.xlsx';
        }

        foreach ($headers as $cell => $label) {
            $sheet->setCellValue($cell, $label);
        }
        foreach ($sample as $cell => $val) {
            $sheet->setCellValue($cell, $val);
        }

        $writer = new Xlsx($spreadsheet);
        $tempFile = tempnam(sys_get_temp_dir(), 'tbfa_contract_tpl_');
        $writer->save($tempFile);

        return response()->download($tempFile, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function bulkUpload(Request $request)
    {
        $this->authorizeBfa($request);
        $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx,xls,csv,ods', 'max:10240'],
        ]);

        try {
            $spreadsheet = IOFactory::load($request->file('file')->getRealPath());
            $rows = $spreadsheet->getActiveSheet()->toArray();
            $headerRow = array_shift($rows) ?? [];
            $normalizedHeaders = array_map(fn ($h) => strtolower(trim((string) $h)), $headerRow);
            $isPermanentTemplate = collect($normalizedHeaders)->contains(
                fn ($h) => str_contains($h, 'work allowance') || str_contains($h, 'housing allowance') || str_contains($h, 'working hours')
            );

            $records = [];
            $errors = [];

            foreach ($rows as $index => $row) {
                $rowNum = $index + 2;
                $hasContent = collect($row)->contains(fn ($c) => $c !== null && trim((string) $c) !== '');
                if (!$hasContent) {
                    continue;
                }

                $staffId = trim((string) ($row[0] ?? ''));
                $contractType = strtolower(trim((string) ($row[1] ?? ''))) ?: ($isPermanentTemplate ? 'permanent' : 'fixed_term');
                $rowIsPermanent = $isPermanentTemplate || $contractType === 'permanent';

                if ($rowIsPermanent) {
                    $language = strtolower(trim((string) ($row[2] ?? ''))) === 'fr' ? 'fr' : 'en';
                    $genderPrefix = trim((string) ($row[3] ?? '')) ?: 'Mr.';
                    $employeeName = trim((string) ($row[4] ?? ''));
                    if ($employeeName === '') {
                        $errors[] = "Row {$rowNum}: Employee Name is required.";
                        continue;
                    }
                    $records[] = [
                        'staff_id' => $staffId !== '' ? $staffId : null,
                        'contract_type' => 'permanent',
                        'language' => $language,
                        'gender_prefix' => $genderPrefix,
                        'employee_name' => $employeeName,
                        'nationality' => $this->nullableString($row[5] ?? null),
                        'residence' => $this->nullableString($row[6] ?? null),
                        'client_bu' => $this->nullableString($row[7] ?? null),
                        'position' => $this->nullableString($row[8] ?? null),
                        'work_place' => $this->nullableString($row[9] ?? null),
                        'start_date' => $this->parseDate($row[10] ?? null),
                        'end_date' => null,
                        'probation_period' => null,
                        'working_hours' => $this->nullableString($row[11] ?? null) ?? '09:00 - 17:40',
                        'basic_salary' => $this->parseAmount($row[12] ?? null),
                        'kpi_bonus' => $this->parseAmount($row[13] ?? null),
                        'work_allowance' => $this->parseAmount($row[14] ?? null),
                        'transport_allowance' => $this->parseAmount($row[15] ?? null),
                        'housing_allowance' => $this->parseAmount($row[16] ?? null),
                        'communication_allowance' => null,
                        'done_at' => $this->nullableString($row[17] ?? null) ?? 'Ouagadougou',
                        'issue_date' => $this->parseDate($row[18] ?? null),
                        'signatory_name' => 'AKUGIRI ATONI LAMISI',
                        'signatory_title' => 'Group Head- SBP Africa.',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                } else {
                    $genderPrefix = trim((string) ($row[2] ?? '')) ?: 'Mr.';
                    $employeeName = trim((string) ($row[3] ?? ''));
                    if ($employeeName === '') {
                        $errors[] = "Row {$rowNum}: Employee Name is required.";
                        continue;
                    }
                    $records[] = [
                        'staff_id' => $staffId !== '' ? $staffId : null,
                        'contract_type' => 'fixed_term',
                        'language' => 'en',
                        'gender_prefix' => $genderPrefix,
                        'employee_name' => $employeeName,
                        'nationality' => $this->nullableString($row[4] ?? null),
                        'residence' => $this->nullableString($row[5] ?? null),
                        'client_bu' => $this->nullableString($row[6] ?? null),
                        'position' => $this->nullableString($row[7] ?? null),
                        'work_place' => $this->nullableString($row[8] ?? null),
                        'start_date' => $this->parseDate($row[9] ?? null),
                        'end_date' => $this->parseDate($row[10] ?? null),
                        'probation_period' => $this->nullableString($row[11] ?? null) ?? 'three (03) months',
                        'working_hours' => null,
                        'basic_salary' => $this->parseAmount($row[12] ?? null),
                        'kpi_bonus' => $this->parseAmount($row[13] ?? null),
                        'work_allowance' => null,
                        'transport_allowance' => $this->parseAmount($row[14] ?? null),
                        'housing_allowance' => null,
                        'communication_allowance' => $this->parseAmount($row[15] ?? null),
                        'done_at' => $this->nullableString($row[16] ?? null) ?? 'Ouagadougou',
                        'issue_date' => $this->parseDate($row[17] ?? null),
                        'signatory_name' => 'AKUGIRI ATONI LAMISI',
                        'signatory_title' => 'Group Head- SBP Africa.',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }

            if (!empty($errors)) {
                return redirect()->route('transsion-bfa.contracts.index')
                    ->with('error', implode(' | ', array_slice($errors, 0, 10)));
            }

            if (empty($records)) {
                return redirect()->route('transsion-bfa.contracts.index')
                    ->with('error', 'No valid contract records found in the uploaded file.');
            }

            DB::transaction(function () use ($records) {
                foreach (array_chunk($records, 200) as $chunk) {
                    TranssionBfaContract::insert($chunk);
                }
            });

            return redirect()->route('transsion-bfa.contracts.index')
                ->with('success', 'Successfully uploaded ' . count($records) . ' contract(s).');
        } catch (\Throwable $e) {
            Log::error('Transsion BFA contract bulk upload failed', ['error' => $e->getMessage()]);
            return redirect()->route('transsion-bfa.contracts.index')
                ->with('error', 'Failed to process uploaded file: ' . $e->getMessage());
        }
    }

    private function validatePayload(Request $request): array
    {
        return $request->validate([
            'contract_type' => ['required', 'string', 'in:' . implode(',', array_keys(TranssionBfaContract::CONTRACT_TYPES))],
            'language' => ['nullable', 'string', 'in:en,fr'],
            'staff_id' => ['nullable', 'string', 'max:50'],
            'employee_name' => ['required', 'string', 'max:200'],
            'gender_prefix' => ['nullable', 'string', 'max:20'],
            'nationality' => ['nullable', 'string', 'max:100'],
            'residence' => ['nullable', 'string', 'max:150'],
            'client_bu' => ['nullable', 'string', 'max:150'],
            'position' => ['nullable', 'string', 'max:150'],
            'work_place' => ['nullable', 'string', 'max:150'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'probation_period' => ['nullable', 'string', 'max:100'],
            'working_hours' => ['nullable', 'string', 'max:150'],
            'basic_salary' => ['nullable', 'numeric', 'min:0'],
            'kpi_bonus' => ['nullable', 'numeric', 'min:0'],
            'work_allowance' => ['nullable', 'numeric', 'min:0'],
            'transport_allowance' => ['nullable', 'numeric', 'min:0'],
            'housing_allowance' => ['nullable', 'numeric', 'min:0'],
            'communication_allowance' => ['nullable', 'numeric', 'min:0'],
            'done_at' => ['nullable', 'string', 'max:150'],
            'issue_date' => ['nullable', 'date'],
        ]);
    }

    private function nullableString($value): ?string
    {
        $str = trim((string) ($value ?? ''));
        return $str === '' ? null : $str;
    }

    private function parseAmount($value): ?float
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        $clean = preg_replace('/[^0-9.\-]/', '', str_replace(',', '', (string) $value));
        return is_numeric($clean) ? (float) $clean : null;
    }

    private function parseDate($value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        if (is_numeric($value)) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
            } catch (\Throwable $e) {
                return null;
            }
        }
        $trimmed = trim((string) $value);
        try {
            return Carbon::parse($trimmed)->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }
}
