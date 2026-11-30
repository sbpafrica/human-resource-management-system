<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Services\Paye\GraPayeService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PayePortalController extends Controller
{
    public function __construct(private GraPayeService $payeService)
    {
    }

    private function authorizeUser(Request $request): void
    {
        $user = $request->user();
        if (!$user) {
            abort(401);
        }

        $roles = $user->getRoleNames()->toArray();
        $hasHrRole = in_array('HR Manager', $roles)
            || in_array('Super Admin', $roles)
            || collect($roles)->contains(fn ($r) => str_contains(strtolower($r), 'hr') || str_contains(strtolower($r), 'payroll'));

        if (!$user->is_super_admin && !$hasHrRole && !$user->can('view gra') && !$user->can('view payroll')) {
            abort(403, 'Unauthorized access to PAYE Portal.');
        }
    }

    public function index(Request $request)
    {
        $this->authorizeUser($request);

        $clients = Client::where('is_active', true)
            ->orderBy('display_order')
            ->orderBy('client_name')
            ->get(['id', 'client_name', 'short_name', 'client_dbname', 'payroll_config']);

        $selectedClientDb = $request->input('client', $clients->first()?->client_dbname ?? 'jkay');
        $client = $clients->firstWhere('client_dbname', $selectedClientDb) ?? $clients->first();

        $availableMonths = $client
            ? $this->payeService->getUploadedMonthsForClient($client->client_dbname)
            : [];

        $selectedMonth = $request->input('month');
        if (!$selectedMonth || !collect($availableMonths)->contains('month', $selectedMonth)) {
            $selectedMonth = $availableMonths[0]['month'] ?? '';
        }

        $mapped = ['table' => null, 'rows' => []];
        if ($client && $selectedMonth !== '') {
            $mapped = $this->payeService->getMappedPayeRows($client->client_dbname, $selectedMonth);
        }

        $config = $client?->payroll_config ?? [];
        $graMeta = [
            'employer_name' => $config['gra_employer_name'] ?? GraPayeService::DEFAULT_EMPLOYER_NAME,
            'employer_tin'  => $config['gra_employer_tin'] ?? GraPayeService::DEFAULT_EMPLOYER_TIN,
            'tax_office'    => $config['gra_tax_office'] ?? GraPayeService::DEFAULT_TAX_OFFICE,
        ];

        return Inertia::render('PayePortal/Index', [
            'clients'         => $clients,
            'selectedClient'  => $client?->client_dbname ?? '',
            'availableMonths' => $availableMonths,
            'selectedMonth'   => $selectedMonth,
            'sourceTable'     => $mapped['table'],
            'rows'            => $mapped['rows'],
            'graMeta'         => $graMeta,
            'staffCategories' => GraPayeService::STAFF_CATEGORIES,
            'flash'           => [
                'success' => session('success'),
                'error'   => session('error'),
            ],
        ]);
    }

    public function saveSettings(Request $request)
    {
        $this->authorizeUser($request);

        $validated = $request->validate([
            'client_dbname' => ['required', 'string', 'max:64'],
            'employer_name' => ['required', 'string', 'max:150'],
            'employer_tin'  => ['required', 'string', 'max:50'],
            'tax_office'    => ['required', 'string', 'max:80'],
        ]);

        $client = Client::where('client_dbname', $validated['client_dbname'])->firstOrFail();
        $config = $client->payroll_config ?? [];
        $config['gra_employer_name'] = trim($validated['employer_name']);
        $config['gra_employer_tin']  = trim($validated['employer_tin']);
        $config['gra_tax_office']    = trim($validated['tax_office']);
        $client->payroll_config = $config;
        $client->save();

        return back()->with('success', "Saved GRA Employer settings for {$client->short_name}.");
    }

    public function exportXlsm(Request $request)
    {
        $this->authorizeUser($request);

        $validated = $request->validate([
            'client_dbname' => ['required', 'string', 'max:64'],
            'month'         => ['required', 'date_format:Y-m'],
            'employer_name' => ['required', 'string', 'max:150'],
            'employer_tin'  => ['required', 'string', 'max:50'],
            'tax_office'    => ['nullable', 'string', 'max:80'],
            'rows'          => ['required', 'array', 'min:1'],
        ]);

        $monthMmYyyy = Carbon::createFromFormat('Y-m', $validated['month'])->format('m/Y');

        $outPath = $this->payeService->generateXlsm([
            'employer_name' => $validated['employer_name'],
            'employer_tin'  => $validated['employer_tin'],
            'tax_office'    => $validated['tax_office'] ?? GraPayeService::DEFAULT_TAX_OFFICE,
            'month_mm_yyyy' => $monthMmYyyy,
        ], $validated['rows']);

        $slug = preg_replace('/[^a-zA-Z0-9_-]/', '_', $validated['client_dbname']);
        $fileName = "GRA_PAYE_{$slug}_{$validated['month']}.xlsm";

        return response()->download($outPath, $fileName, [
            'Content-Type' => 'application/vnd.ms-excel.sheet.macroEnabled.12',
        ])->deleteFileAfterSend(true);
    }

    public function exportCsv(Request $request)
    {
        $this->authorizeUser($request);

        $validated = $request->validate([
            'client_dbname' => ['required', 'string', 'max:64'],
            'month'         => ['required', 'date_format:Y-m'],
            'rows'          => ['required', 'array', 'min:1'],
        ]);

        $csv = $this->payeService->generateCsv($validated['rows']);
        $slug = preg_replace('/[^a-zA-Z0-9_-]/', '_', $validated['client_dbname']);
        $fileName = "GRA_PAYE_{$slug}_{$validated['month']}.csv";

        return response($csv, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
        ]);
    }
}
