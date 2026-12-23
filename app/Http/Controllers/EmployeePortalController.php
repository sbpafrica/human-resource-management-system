<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\BankDetail;
use App\Models\Petra;
use App\Models\Ssnit;
use App\Models\ArchivedEmployee;
use App\Models\Client;
use App\Services\EmployeeImageService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EmployeePortalController extends Controller
{
    private function isBfaCompany(?string $company): bool
    {
        $normalized = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $company));
        return str_contains($normalized, 'transsionbfa')
            || str_contains($normalized, 'transburkina')
            || str_contains($normalized, 'transsion')
            || str_contains($normalized, 'burkina')
            || $normalized === 'tbfa'
            || $normalized === 'bfa'
            || in_array($normalized, ['tecno', 'infinix', 'itel', 'carlcare'], true);
    }

    private function assertEmployeeClientAccess($user, ?string $company): void
    {
        if (!$user || $user->is_super_admin) return;
        if ($this->isBfaOnlyUser($user)) {
            abort_unless($this->isBfaCompany($company), 403);
            return;
        }
        if ($this->isBfaCompany($company) && $user->can('view transsion bfa')) {
            return;
        }
        if ($user->clients()->exists()) {
            $allowed = $user->clients()->where('is_active', 1)->get()->contains(function ($client) use ($company) {
                return collect([$client->client_name, $client->short_name, $client->client_dbname, $client->slug])
                    ->filter()->contains(fn ($name) => strcasecmp((string) $name, trim((string) $company)) === 0);
            });
            abort_unless($allowed, 403);
        }
    }

    private function scopedCompanyNames($user): ?array
    {
        if (!$user || $user->is_super_admin) return null;
        if ($this->isBfaOnlyUser($user)) {
            return ['Transsion BFA', 'Transburkina', 'transburkina', 'transsion-bfa', 'tbfa'];
        }
        if (!$user->clients()->exists()) return null;
        $names = $user->clients()->where('is_active', 1)->get()
            ->flatMap(fn ($client) => [$client->client_name, $client->short_name, $client->client_dbname, $client->slug])
            ->filter()->unique()->values()->all();
        if ($user->can('view transsion bfa')) {
            $names = array_values(array_unique(array_merge($names, ['Transsion BFA', 'Transburkina', 'transburkina', 'transsion-bfa', 'tbfa'])));
        }
        return $names;
    }

    private function scopeEmployeesToUser($query, $user)
    {
        $names = $this->scopedCompanyNames($user);
        if ($names === null) return $query;
        if (empty($names)) return $query->whereRaw('1 = 0');
        return $query->where(function ($q) use ($names) {
            foreach ($names as $name) {
                $q->orWhere('company', $name)->orWhere('shop', $name)
                    ->orWhere('company', 'like', "%{$name}%")
                    ->orWhere('shop', 'like', "%{$name}%");
            }
        });
    }

    public function index(Request $request)
{
    $user = $request->user();
    $requestedClient = trim((string) $request->input('client', ''));
    $clientFilter = in_array(strtolower($requestedClient), ['transsion bfa', 'transburkina'], true)
        ? 'Transsion BFA'
        : '';
    if ($this->isBfaOnlyUser($user)) {
        $clientFilter = 'Transsion BFA';
    }

    $clientsQuery = ($user->is_super_admin || !$user->clients()->exists())
        ? Client::where('is_active', 1)
        : $user->clients()->where('is_active', 1);

    $clientNames = $clientsQuery->pluck('client_name')->toArray();
    $shortNames  = $clientsQuery->pluck('short_name')->toArray();
    $dbNames      = $clientsQuery->pluck('client_dbname')->toArray();
    $allowedClientNames = array_values(array_unique(array_filter(array_merge($clientNames, $shortNames, $dbNames))));
    $hasBfaAssignment = collect($allowedClientNames)->contains(function ($name) {
        $normalized = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $name));
        return str_contains($normalized, 'transsionbfa') || str_contains($normalized, 'transburkina') || $normalized === 'tbfa';
    });
    if ($hasBfaAssignment) {
        $allowedClientNames = array_values(array_unique(array_merge($allowedClientNames, ['Transsion BFA', 'Transburkina', 'transburkina', 'transsion-bfa', 'tbfa'])));
    }
    if (!$user->is_super_admin && $user->can('view transsion bfa')) {
        $allowedClientNames = array_values(array_unique(array_merge($allowedClientNames, ['Transsion BFA', 'Transburkina', 'transburkina', 'transsion-bfa', 'tbfa'])));
    }

    if ($clientFilter !== '' && !$user->is_super_admin && $user->clients()->exists()) {
        $hasBfaAccess = collect($allowedClientNames)->contains(
            fn ($name) => str_contains(strtolower((string) $name), 'transsion bfa')
                || str_contains(strtolower((string) $name), 'transburkina')
                || strtolower((string) $name) === 'tbfa'
        );
        abort_unless($hasBfaAccess, 403);
    }

    // Build the query
    $query = Employee::query();

    if (!$user->is_super_admin && $user->clients()->exists()) {
        if (!empty($allowedClientNames)) {
            $query->where(function ($q) use ($allowedClientNames) {
                $q->whereIn('company', $allowedClientNames)
                    ->orWhereIn('shop', $allowedClientNames);
                foreach ($allowedClientNames as $cn) {
                    $q->orWhere('company', 'like', "%{$cn}%")
                        ->orWhere('shop', 'like', "%{$cn}%");
                }
            });
        }
    }

    // The Transsion BFA menu opens this shared employee workflow scoped to BFA.
    // Accept known legacy labels because payroll data uses the Transburkina name.
    if ($clientFilter !== '') {
        $clientAliases = str_contains(strtolower($clientFilter), 'transsion bfa')
            ? ['Transsion BFA', 'Transburkina', 'transburkina', 'transsion-bfa', 'Transburkina BFA', 'TBFA']
            : [$clientFilter];
        $query->where(function ($bfa) use ($clientAliases) {
            foreach ($clientAliases as $alias) {
                $like = '%' . strtolower($alias) . '%';
                $bfa->orWhereRaw('LOWER(company) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(shop) LIKE ?', [$like]);
            }
        });
    }

    $totalRecords = $query->count();
    $searchCount = null;

    // Search filter
    if ($search = $request->input('search')) {
        $query->where(function ($q) use ($search) {
            $q->where('staffid', 'like', "%{$search}%")
              ->orWhere('employeename', 'like', "%{$search}%")
              ->orWhere('company', 'like', "%{$search}%")
              ->orWhere('shop', 'like', "%{$search}%")
              ->orWhere('position', 'like', "%{$search}%")
              ->orWhere('phone1', 'like', "%{$search}%")
              ->orWhere('phone2', 'like', "%{$search}%")
              ->orWhere('ssnit', 'like', "%{$search}%")
              ->orWhere('ghcard', 'like', "%{$search}%")
              ->orWhere('email', 'like', "%{$search}%");
        });
        $searchCount = $query->count();
    }

    // Sorting
    $sort = $request->input('sort', 'employeename');
    $order = $request->input('order', 'asc');
    $query->orderBy($sort, $order);

    // Clients for dropdown
    $clients = Client::where('is_active', 1)->orderBy('client_name')->pluck('client_name')->toArray();
    if (str_contains(strtolower($clientFilter), 'transsion bfa') && !in_array('Transsion BFA', $clients, true)) {
        $clients[] = 'Transsion BFA';
    }

    // Paginate
    $employees = $query->paginate(10)->withQueryString();

    if ($clientFilter === 'Transsion BFA' && Schema::hasTable('bfabank')) {
        $staffIds = $employees->getCollection()->pluck('staffid')->filter()->values()->all();
        $bankMap = !empty($staffIds)
            ? DB::table('bfabank')->whereIn('staffida', $staffIds)->get()->keyBy('staffida')
            : collect();
        $employees->getCollection()->transform(function ($emp) use ($bankMap) {
            $bank = $bankMap->get($emp->staffid);
            $emp->bankname = $bank->bankname ?? null;
            $emp->rib = $bank->accountnum ?? null;
            return $emp;
        });
    }

    return Inertia::render('EmployeePortal/Index', [
        'employees'     => $employees,
        'filters'       => [
            'search' => $search ?? '',
            'sort'   => $sort,
            'order'  => $order,
            'client' => $clientFilter,
        ],
        'onboardingClient' => $clientFilter,
        'totalRecords'  => $totalRecords,
        'searchCount'   => $searchCount,
        'clients'       => $clients, // Only allowed clients in dropdown
        'flash'         => [
            'success' => $request->session()->get('success'),
            'error'   => $request->session()->get('error'),
        ],
    ]);
}
    public function show(Request $request, $staffid)
    {
        Log::info('Show called', ['staffid' => $staffid]);

        $employee = Employee::with(['bankDetail', 'petra', 'ssnit'])
            ->where('staffid', $staffid)
            ->firstOrFail();
        $this->assertEmployeeClientAccess($request->user(), $employee->company);

        // Attach resolved image URLs
        $employee->profilepic_url = !empty($employee->profilepic) && $employee->profilepic !== '0'
            ? route('employeeportal.image', ['staffid' => $employee->staffid, 'type' => 'profilepic'])
            : null;

        $employee->signature_url = !empty($employee->signature) && $employee->signature !== '0'
            ? route('employeeportal.image', ['staffid' => $employee->staffid, 'type' => 'signature'])
            : null;

        $employee->ghanafront_url = !empty($employee->ghanafront) && $employee->ghanafront !== '0'
            ? route('employeeportal.image', ['staffid' => $employee->staffid, 'type' => 'ghanafront'])
            : null;

        $employee->ghanaback_url = !empty($employee->ghanaback) && $employee->ghanaback !== '0'
            ? route('employeeportal.image', ['staffid' => $employee->staffid, 'type' => 'ghanaback'])
            : null;

        return Inertia::render('EmployeePortal/Profile', [
            'employee' => $employee,
            'bankDetail' => $employee->bankDetail,
            'petra' => $employee->petra,
            'ssnit' => $employee->ssnit,
            'flash' => [
                'success' => session('success'),
                'error' => session('error'),
            ],
        ]);
    }

    /**
     * Stream/serve employee image with caching for the browser.
     */
    public function serveImage(Request $request, $staffid, $type)
    {
        $allowed = ['profilepic', 'signature', 'ghanafront', 'ghanaback'];
        if (!in_array($type, $allowed)) {
            abort(404, 'Invalid image type');
        }

        $employee = Employee::where('staffid', $staffid)->firstOrFail();
        $this->assertEmployeeClientAccess($request->user(), $employee->company);
        $filename = $employee->$type;

        if (empty($filename) || $filename === '0' || $filename === 'N/A') {
            abort(404, 'Image not set for employee');
        }

        $path = EmployeeImageService::getLocalPathOrFetch($filename, $type);
        if (!$path || !file_exists($path) || filesize($path) === 0) {
            abort(404, 'Image file could not be retrieved');
        }

        $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };

        return response()->file($path, [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=604800',
        ]);
    }

    /**
     * Download card or signature as an attachment.
     */
    public function downloadImage(Request $request, $staffid, $type)
    {
        $allowed = ['profilepic', 'signature', 'ghanafront', 'ghanaback'];
        if (!in_array($type, $allowed)) {
            abort(404, 'Invalid image type');
        }

        $employee = Employee::where('staffid', $staffid)->firstOrFail();
        $this->assertEmployeeClientAccess($request->user(), $employee->company);
        $filename = $employee->$type;

        if (empty($filename) || $filename === '0' || $filename === 'N/A') {
            return redirect()->back()->with('error', 'No file available to download.');
        }

        $path = EmployeeImageService::getLocalPathOrFetch($filename, $type);
        if (!$path || !file_exists($path)) {
            return redirect()->back()->with('error', 'Failed to retrieve image for download.');
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'jpg';
        $labels = [
            'profilepic' => 'Profile_Photo',
            'signature'  => 'Signature',
            'ghanafront' => 'Ghana_Card_Front',
            'ghanaback'  => 'Ghana_Card_Back',
        ];
        $label = $labels[$type] ?? $type;
        $cleanStaff = preg_replace('/[^A-Za-z0-9_-]/', '', $staffid);
        $downloadName = "{$cleanStaff}_{$label}.{$ext}";

        return response()->download($path, $downloadName);
    }

    /**
     * Generate and download the complete Onboarding Form PDF.
     */
    public function downloadOnboardingForm(Request $request, $staffid)
    {
        $employee = Employee::with(['bankDetail', 'petra', 'ssnit'])
            ->where('staffid', $staffid)
            ->firstOrFail();
        $this->assertEmployeeClientAccess($request->user(), $employee->company);

        // Convert images to base64 for embedding in DomPDF
        $profilePicBase64 = EmployeeImageService::getBase64Image($employee->profilepic, 'profilepic');
        $signatureBase64 = EmployeeImageService::getBase64Image($employee->signature, 'signature');
        $ghanaFrontBase64 = EmployeeImageService::getBase64Image($employee->ghanafront, 'ghanafront');
        $ghanaBackBase64 = EmployeeImageService::getBase64Image($employee->ghanaback, 'ghanaback');

        // Logo
        $logoPath = public_path('images/sbpafricalogo.png');
        $logoBase64 = null;
        if (file_exists($logoPath)) {
            $logoBase64 = 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath));
        }

        $pdf = Pdf::loadView('pdf.onboarding', [
            'employee'         => $employee,
            'bankDetail'       => $employee->bankDetail,
            'petra'            => $employee->petra,
            'ssnit'            => $employee->ssnit,
            'profilePicBase64' => $profilePicBase64,
            'signatureBase64'  => $signatureBase64,
            'ghanaFrontBase64' => $ghanaFrontBase64,
            'ghanaBackBase64'  => $ghanaBackBase64,
            'logoBase64'       => $logoBase64,
        ])->setPaper('a4', 'portrait');

        $cleanStaff = preg_replace('/[^A-Za-z0-9_-]/', '', $staffid);
        return $pdf->download("Employee_Onboarding_Form_{$cleanStaff}.pdf");
    }

    public function store(Request $request)
    {
        $rules = [
            'staffid' => [
                'required',
                'string',
                'max:20',
                'unique:newemployeedata,staffid',
                'no_french_accents',
            ],
            'employeename' => ['required', 'string', 'max:150', 'no_french_accents'],
            'company' => ['required', 'string', 'max:150', 'no_french_accents'],
            'shop' => ['nullable', 'string', 'max:150', 'no_french_accents'],
            'position' => ['nullable', 'string', 'max:150', 'no_french_accents'],
            'qualification' => ['nullable', 'string', 'max:150', 'no_french_accents'],
            'startdate' => ['nullable', 'date'],
            'dateofbirth' => ['nullable', 'date'],
            'ghcard' => ['nullable', 'string', 'max:255', 'no_french_accents'],
            'phone1' => ['nullable', 'string', 'max:20', 'no_french_accents'],
            'phone2' => ['nullable', 'string', 'max:20', 'no_french_accents'],
            'gender' => ['nullable', 'string', 'max:50', 'no_french_accents'],
            'nationality' => ['nullable', 'string', 'max:100', 'no_french_accents'],
            'email' => ['nullable', 'email', 'max:255', 'no_french_accents'],
            'nextofkin' => ['nullable', 'string', 'max:150', 'no_french_accents'],
            'relation' => ['nullable', 'string', 'max:100', 'no_french_accents'],
            'contact' => ['nullable', 'string', 'max:20', 'no_french_accents'],
            'dependants' => ['nullable', 'integer', 'min:0'],
            'bankname' => ['nullable', 'string', 'max:255'],
            'rib' => ['nullable', 'string', 'max:255'],
            'guarantor' => ['nullable', 'string', 'max:150', 'no_french_accents'],
            'contactgua' => ['nullable', 'string', 'max:20', 'no_french_accents'],
            'profilepic' => ['nullable', 'string', 'max:255'],
            'ghanafront' => ['nullable', 'string', 'max:255'],
            'ghanaback' => ['nullable', 'string', 'max:255'],
            'gpsaddress' => ['nullable', 'string', 'max:255', 'no_french_accents'],
        ];

        $messages = [
            'staffid.unique' => 'The Staff ID already exists in the database.',
        ];

        if (in_array(strtolower(trim((string) $request->input('company'))), ['transsion bfa', 'transburkina'], true)) {
            foreach ($rules as &$fieldRules) {
                $fieldRules = array_values(array_filter($fieldRules, fn ($rule) => $rule !== 'no_french_accents'));
            }
            unset($fieldRules);
        }

        $validator = Validator::make($request->all(), $rules, $messages);

        if ($validator->fails()) {
            Log::error('Store validation failed', ['errors' => $validator->errors()]);
            return redirect()->back()->withErrors($validator)->withInput()->with('error', 'Failed to create employee: ' . implode(' | ', $validator->errors()->all()));
        }

        $this->assertEmployeeClientAccess($request->user(), $request->input('company'));
        $payload = $request->except(['bankname', 'rib']);
        if (!Schema::hasColumn('newemployeedata', 'dependants')) {
            unset($payload['dependants']);
        }
        $isBfa = $this->isBfaCompany($request->input('company'));
        DB::transaction(function () use ($payload, $request, $isBfa) {
            Employee::create($payload);
            if ($isBfa) {
                $this->syncBfaBankAndNationalId(
                    (string) $request->input('staffid'),
                    (string) $request->input('employeename'),
                    $request->input('bankname'),
                    $request->input('rib'),
                    $request->input('ghcard')
                );
            }
        });
        return redirect()->route('employeeportal.index', $isBfa ? ['client' => 'Transsion BFA'] : [])
            ->with('success', 'Employee created successfully.');
    }

    public function update(Request $request, $staffid)
    {
        Log::info('Update called', ['staffid' => $staffid]);
        $employee = Employee::where('staffid', $staffid)->firstOrFail();
        $this->assertEmployeeClientAccess($request->user(), $employee->company);
        Log::info('Record found', ['employee' => $employee->toArray()]);

        $rules = [
            'staffid' => [
                'required',
                'string',
                'max:20',
                Rule::unique('newemployeedata')->ignore($employee->staffid, 'staffid'),
                'no_french_accents',
            ],
            'employeename' => ['required', 'string', 'max:150', 'no_french_accents'],
            'company' => ['required', 'string', 'max:150', 'no_french_accents'],
            'shop' => ['nullable', 'string', 'max:150', 'no_french_accents'],
            'position' => ['nullable', 'string', 'max:150', 'no_french_accents'],
            'qualification' => ['nullable', 'string', 'max:150', 'no_french_accents'],
            'startdate' => ['nullable', 'date'],
            'dateofbirth' => ['nullable', 'date'],
            'ghcard' => ['nullable', 'string', 'max:255', 'no_french_accents'],
            'phone1' => ['nullable', 'string', 'max:20', 'no_french_accents'],
            'phone2' => ['nullable', 'string', 'max:20', 'no_french_accents'],
            'gender' => ['nullable', 'string', 'max:50', 'no_french_accents'],
            'nationality' => ['nullable', 'string', 'max:100', 'no_french_accents'],
            'email' => ['nullable', 'email', 'max:255', 'no_french_accents'],
            'nextofkin' => ['nullable', 'string', 'max:150', 'no_french_accents'],
            'relation' => ['nullable', 'string', 'max:100', 'no_french_accents'],
            'contact' => ['nullable', 'string', 'max:20', 'no_french_accents'],
            'dependants' => ['nullable', 'integer', 'min:0'],
            'bankname' => ['nullable', 'string', 'max:255'],
            'rib' => ['nullable', 'string', 'max:255'],
            'guarantor' => ['nullable', 'string', 'max:150', 'no_french_accents'],
            'contactgua' => ['nullable', 'string', 'max:20', 'no_french_accents'],
            'profilepic' => ['nullable', 'string', 'max:255'],
            'ghanafront' => ['nullable', 'string', 'max:255'],
            'ghanaback' => ['nullable', 'string', 'max:255'],
            'gpsaddress' => ['nullable', 'string', 'max:255', 'no_french_accents'],
        ];

        $messages = [
            'staffid.unique' => 'The Staff ID already exists in the database.',
        ];

        if (in_array(strtolower(trim((string) $request->input('company'))), ['transsion bfa', 'transburkina'], true)) {
            foreach ($rules as &$fieldRules) {
                $fieldRules = array_values(array_filter($fieldRules, fn ($rule) => $rule !== 'no_french_accents'));
            }
            unset($fieldRules);
        }

        $validator = Validator::make($request->all(), $rules, $messages);

        if ($validator->fails()) {
            Log::error('Update validation failed', ['errors' => $validator->errors()]);
            return redirect()->back()->withErrors($validator)->withInput()->with('error', 'Failed to update employee: ' . implode(' | ', $validator->errors()->all()));
        }

        $this->assertEmployeeClientAccess($request->user(), $request->input('company'));
        $payload = $request->except(['bankname', 'rib']);
        if (!Schema::hasColumn('newemployeedata', 'dependants')) {
            unset($payload['dependants']);
        }
        $isBfa = $this->isBfaCompany($request->input('company'));
        DB::transaction(function () use ($employee, $payload, $request, $isBfa) {
            $employee->update($payload);
            if ($isBfa) {
                $this->syncBfaBankAndNationalId(
                    (string) $request->input('staffid'),
                    (string) $request->input('employeename'),
                    $request->input('bankname'),
                    $request->input('rib'),
                    $request->input('ghcard')
                );
            }
        });
        return redirect()->route('employeeportal.index', $isBfa ? ['client' => 'Transsion BFA'] : [])
            ->with('success', 'Employee updated successfully.');
    }

    public function destroy(Request $request, $staffid)
    {
        Log::info('Destroy called', ['staffid' => $staffid]);
        $employee = Employee::where('staffid', $staffid)->firstOrFail();
        $this->assertEmployeeClientAccess($request->user(), $employee->company);
        $employee->delete();
        return redirect()->route('employeeportal.index')->with('success', 'Employee deleted successfully.');
    }

    public function bulkDestroy(Request $request)
    {
        $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'string', 'exists:newemployeedata,staffid'],
        ]);

        $ids = $request->input('ids');
        Log::info('Bulk destroy called', ['ids' => $ids]);

        $employees = Employee::whereIn('staffid', $ids)->get();
        foreach ($employees as $employee) {
            $this->assertEmployeeClientAccess($request->user(), $employee->company);
        }
        $deletedCount = Employee::whereIn('staffid', $employees->pluck('staffid'))->delete();

        if ($deletedCount > 0) {
            return redirect()->route('employeeportal.index')->with('success', "Successfully deleted $deletedCount employee(s).");
        }

        return redirect()->route('employeeportal.index')->with('error', 'No employees were deleted.');
    }

  public function export(Request $request)
    {
        try {
            Log::info('Export method called', [
                'search' => $request->input('search'),
                'sort' => $request->input('sort', 'employeename'),
                'order' => $request->input('order', 'asc'),
            ]);

            // Build query with search and sorting
            $search = $request->input('search');
            $sort = $request->input('sort', 'employeename');
            $order = $request->input('order', 'asc');

            $query = $this->scopeEmployeesToUser(Employee::query(), $request->user());
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('staffid', 'like', "%{$search}%")
                      ->orWhere('employeename', 'like', "%{$search}%")
                      ->orWhere('company', 'like', "%{$search}%");
                });
            }
            $query->orderBy($sort, $order);
            $employees = $query->get();

            $user = $request->user();
            $isBfa = $this->isBfaOnlyUser($user)
                || $this->isBfaCompany($request->input('client'));

            // Create spreadsheet
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setCellValue('A1', 'Staff ID');
            $sheet->setCellValue('B1', 'Employee Name');
            $sheet->setCellValue('C1', 'Company');
            $sheet->setCellValue('D1', 'Shop');
            $sheet->setCellValue('E1', 'Position');
            $sheet->setCellValue('F1', 'Qualification');
            $sheet->setCellValue('G1', $isBfa ? 'Employment Start Date' : 'Start Date');
            $sheet->setCellValue('H1', 'Date of Birth');
            $sheet->setCellValue('I1', $isBfa ? 'National ID' : 'Ghana Card');
            $sheet->setCellValue('J1', $isBfa ? 'Phone 1 (call)' : 'Phone 1');
            $sheet->setCellValue('K1', $isBfa ? 'Phone 2 (WhatsApp)' : 'Phone 2');
            $sheet->setCellValue('L1', 'Gender');
            $sheet->setCellValue('M1', 'Nationality');
            $sheet->setCellValue('N1', 'Email');
            $sheet->setCellValue('O1', 'Next of Kin');
            $sheet->setCellValue('P1', 'Relation');
            $sheet->setCellValue('Q1', 'Contact');
            $sheet->setCellValue('R1', $isBfa ? 'Dependants' : 'Guarantor');
            $sheet->setCellValue('S1', 'Guarantor Contact');
            $sheet->setCellValue('T1', 'GPS Address');

            // Populate data
            $row = 2;
            foreach ($employees as $employee) {
                $sheet->setCellValue('A' . $row, $employee->staffid ?? 'N/A');
                $sheet->setCellValue('B' . $row, $employee->employeename ?? 'N/A');
                $sheet->setCellValue('C' . $row, $employee->company ?? 'N/A');
                $sheet->setCellValue('D' . $row, $employee->shop ?? 'N/A');
                $sheet->setCellValue('E' . $row, $employee->position ?? 'N/A');
                $sheet->setCellValue('F' . $row, $employee->qualification ?? 'N/A');
                $sheet->setCellValue('G' . $row, $employee->startdate ?? 'N/A');
                $sheet->setCellValue('H' . $row, $employee->dateofbirth ?? 'N/A');
                $sheet->setCellValue('I' . $row, $employee->ghcard ?? 'N/A');
                $sheet->setCellValue('J' . $row, $employee->phone1 ?? 'N/A');
                $sheet->setCellValue('K' . $row, $employee->phone2 ?? 'N/A');
                $sheet->setCellValue('L' . $row, $employee->gender ?? 'N/A');
                $sheet->setCellValue('M' . $row, $employee->nationality ?? 'N/A');
                $sheet->setCellValue('N' . $row, $employee->email ?? 'N/A');
                $sheet->setCellValue('O' . $row, $employee->nextofkin ?? 'N/A');
                $sheet->setCellValue('P' . $row, $employee->relation ?? 'N/A');
                $sheet->setCellValue('Q' . $row, $employee->contact ?? 'N/A');
                $sheet->setCellValue('R' . $row, $isBfa ? ($employee->dependants ?? 'N/A') : ($employee->guarantor ?? 'N/A'));
                $sheet->setCellValue('S' . $row, $employee->contactgua ?? 'N/A');
                $sheet->setCellValue('T' . $row, $employee->gpsaddress ?? 'N/A');
                $row++;
            }

            // Save spreadsheet to temporary file
            $writer = new Xlsx($spreadsheet);
            $fileName = 'employees.xlsx';
            $tempFile = tempnam(sys_get_temp_dir(), $fileName);
            if ($tempFile === false) {
                Log::error('Failed to create temporary file for export');
                return response()->json(['error' => 'Failed to create temporary file'], 500);
            }
            $writer->save($tempFile);

            // Verify file exists and is readable
            if (!file_exists($tempFile) || !is_readable($tempFile)) {
                Log::error('Temporary file not found or not readable', ['file' => $tempFile]);
                return response()->json(['error' => 'Temporary file not found or not readable'], 500);
            }

            // Set response headers
            $headers = [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
                'Content-Length' => filesize($tempFile),
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
                'Pragma' => 'no-cache',
                'Expires' => '0',
            ];

            Log::info('Export file prepared', ['file' => $tempFile, 'size' => filesize($tempFile)]);

            // Return download response
            return response()->download($tempFile, $fileName, $headers)->deleteFileAfterSend(true);
        } catch (\Exception $e) {
            Log::error('Export failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json(['error' => 'Failed to generate export file: ' . $e->getMessage()], 500);
        }
    }

public function archive(Request $request, $staffid)
{
    Log::info('Archive called', ['staffid' => $staffid]);

    $employee = Employee::where('staffid', $staffid)->firstOrFail();
    $this->assertEmployeeClientAccess($request->user(), $employee->company);

    // Guard: only insert into archive if not already there
    $alreadyArchived = ArchivedEmployee::where('staffid', $staffid)->exists();

    if (!$alreadyArchived) {
        ArchivedEmployee::create([
            'staffid'      => $employee->staffid,
            'employeename' => $employee->employeename,
            'company'      => $employee->company,
            'shop'         => $employee->shop,
            'position'     => $employee->position,
            'qualification'=> $employee->qualification,
            'startdate'    => $employee->startdate,
            'dateofbirth'  => $employee->dateofbirth,
            'ghcard'       => $employee->ghcard,
            'phone1'       => $employee->phone1,
            'phone2'       => $employee->phone2,
            'gender'       => $employee->gender,
            'nationality'  => $employee->nationality,
            'email'        => $employee->email,
            'nextofkin'    => $employee->nextofkin,
            'relation'     => $employee->relation,
            'contact'      => $employee->contact,
            'guarantor'    => $employee->guarantor,
            'contactgua'   => $employee->contactgua,
            'profilepic'   => $employee->profilepic,
            'ghanafront'   => $employee->ghanafront,
            'ghanaback'    => $employee->ghanaback,
            'gpsaddress'   => $employee->gpsaddress,
            'archived_at'  => now(),
        ]);
    }

    // Always remove from active table
    $employee->delete();

    Log::info('Employee archived successfully', ['staffid' => $staffid]);

    return redirect()->route('employeeportal.index')
        ->with('success', 'Employee archived successfully.');
}

public function bulkArchive(Request $request)
{
    $request->validate([
        'ids' => ['required', 'array', 'min:1'],
        'ids.*' => ['required', 'string', 'exists:newemployeedata,staffid'],
    ]);

    $ids = $request->input('ids');
    Log::info('Bulk archive called', ['ids' => $ids]);

    $employees = Employee::whereIn('staffid', $ids)->get();
    foreach ($employees as $employee) {
        $this->assertEmployeeClientAccess($request->user(), $employee->company);
    }
    $archivedCount = 0;

    foreach ($employees as $employee) {
        $alreadyArchived = ArchivedEmployee::where('staffid', $employee->staffid)->exists();
        if (!$alreadyArchived) {
            ArchivedEmployee::create([
                'staffid'      => $employee->staffid,
                'employeename' => $employee->employeename,
                'company'      => $employee->company,
                'shop'         => $employee->shop,
                'position'     => $employee->position,
                'qualification'=> $employee->qualification,
                'startdate'    => $employee->startdate,
                'dateofbirth'  => $employee->dateofbirth,
                'ghcard'       => $employee->ghcard,
                'phone1'       => $employee->phone1,
                'phone2'       => $employee->phone2,
                'gender'       => $employee->gender,
                'nationality'  => $employee->nationality,
                'email'        => $employee->email,
                'nextofkin'    => $employee->nextofkin,
                'relation'     => $employee->relation,
                'contact'      => $employee->contact,
                'guarantor'    => $employee->guarantor,
                'contactgua'   => $employee->contactgua,
                'profilepic'   => $employee->profilepic,
                'ghanafront'   => $employee->ghanafront,
                'ghanaback'    => $employee->ghanaback,
                'gpsaddress'   => $employee->gpsaddress,
                'archived_at'  => now(),
            ]);
        }
        $employee->delete();
        $archivedCount++;
    }

    if ($archivedCount > 0) {
        return redirect()->route('employeeportal.index')->with('success', "Successfully archived $archivedCount employee(s).");
    }

    return redirect()->route('employeeportal.index')->with('error', 'No employees were archived.');
}


 public function downloadTemplate(Request $request)
    {
        try {
            Log::info('DownloadTemplate method called');
            $user = $request->user();
            $isBfa = $this->isBfaOnlyUser($user)
                || $this->isBfaCompany($request->input('client'));

            // Create template spreadsheet
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setCellValue('A1', 'Staff ID');
            $sheet->setCellValue('B1', 'Employee Name');
            $sheet->setCellValue('C1', 'Company');
            $sheet->setCellValue('D1', 'Shop');
            $sheet->setCellValue('E1', 'Position');
            $sheet->setCellValue('F1', 'Qualification');
            $sheet->setCellValue('G1', $isBfa ? 'Employment Start Date' : 'Start Date');
            $sheet->setCellValue('H1', 'Date of Birth');
            $sheet->setCellValue('I1', $isBfa ? 'National ID' : 'Ghana Card');
            $sheet->setCellValue('J1', $isBfa ? 'Phone 1 (call)' : 'Phone 1');
            $sheet->setCellValue('K1', $isBfa ? 'Phone 2 (WhatsApp)' : 'Phone 2');
            $sheet->setCellValue('L1', 'Gender');
            $sheet->setCellValue('M1', 'Nationality');
            $sheet->setCellValue('N1', 'Email');
            $sheet->setCellValue('O1', 'Next of Kin');
            $sheet->setCellValue('P1', 'Relation');
            $sheet->setCellValue('Q1', 'Contact');
            $sheet->setCellValue('R1', $isBfa ? 'Dependants' : 'Guarantor');
            $sheet->setCellValue('S1', $isBfa ? 'Bank Name' : 'Guarantor Contact');
            $sheet->setCellValue('T1', $isBfa ? 'RIB' : 'GPS Address');

            // Add example row
            $sheet->setCellValue('A2', 'STF123');
            $sheet->setCellValue('B2', 'John Doe');
            $sheet->setCellValue('C2', $isBfa ? 'Transsion BFA' : 'Company A');
            $sheet->setCellValue('D2', 'Main Branch');
            $sheet->setCellValue('E2', 'Manager');
            $sheet->setCellValue('F2', 'Bachelor’s Degree');
            $sheet->setCellValue('G2', '2023-01-01');
            $sheet->setCellValue('H2', '1990-05-15');
            $sheet->setCellValue('I2', 'GHA123456');
            $sheet->setCellValue('J2', '1234567890');
            $sheet->setCellValue('K2', '');
            $sheet->setCellValue('L2', 'Male');
            $sheet->setCellValue('M2', 'Ghanaian');
            $sheet->setCellValue('N2', 'john.doe@example.com');
            $sheet->setCellValue('O2', 'Jane Doe');
            $sheet->setCellValue('P2', 'Sister');
            $sheet->setCellValue('Q2', '0987654321');
            $sheet->setCellValue('R2', $isBfa ? 1 : 'James Smith');
            $sheet->setCellValue('S2', $isBfa ? 'Coris Bank' : '1122334455');
            $sheet->setCellValue('T2', $isBfa ? 'BF1234567890098765432123' : 'GA-123-4567');

            if ($isBfa) {
                $highlightStyle = [
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FFFFFF00'],
                    ],
                ];
                foreach (['G1', 'I1', 'J1:J2', 'K1', 'L1:L2', 'M1:M2', 'R1:R2', 'S1:S2', 'T1:T2'] as $range) {
                    $sheet->getStyle($range)->applyFromArray($highlightStyle);
                }
            }

            // Save spreadsheet to temporary file
            $writer = new Xlsx($spreadsheet);
            $fileName = $isBfa ? 'transsion_bfa_employees_template.xlsx' : 'employees_template.xlsx';
            $tempFile = tempnam(sys_get_temp_dir(), $fileName);
            if ($tempFile === false) {
                Log::error('Failed to create temporary file for template');
                return response()->json(['error' => 'Failed to create temporary file'], 500);
            }
            $writer->save($tempFile);

            // Verify file exists and is readable
            if (!file_exists($tempFile) || !is_readable($tempFile)) {
                Log::error('Temporary file not found or not readable', ['file' => $tempFile]);
                return response()->json(['error' => 'Temporary file not found or not readable'], 500);
            }

            // Set response headers
            $headers = [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
                'Content-Length' => filesize($tempFile),
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
                'Pragma' => 'no-cache',
                'Expires' => '0',
            ];

            Log::info('Template file prepared', ['file' => $tempFile, 'size' => filesize($tempFile)]);

            // Return download response
            return response()->download($tempFile, $fileName, $headers)->deleteFileAfterSend(true);
        } catch (\Exception $e) {
            Log::error('DownloadTemplate failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json(['error' => 'Failed to generate template file: ' . $e->getMessage()], 500);
        }
    }


    public function bulkUpload(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx,xls,csv,ods', 'max:10240'],
        ]);

        set_time_limit(300);

        try {
            $user = $request->user();
            $isBfaContext = $this->isBfaOnlyUser($user)
                || $this->isBfaCompany($request->input('client'));
            $redirectParams = $isBfaContext ? ['client' => 'Transsion BFA'] : [];

            $hasClientsAssigned = !$user->is_super_admin && $user->clients()->exists();
            $allowedClientNames = $user->is_super_admin
                ? Client::where('is_active', 1)->pluck('client_name')->toArray()
                : $user->clients()->where('is_active', 1)->pluck('client_name')->toArray();

            $file = $request->file('file');
            $reader = new XlsxReader();
            $spreadsheet = $reader->load($file->getRealPath());
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();
            $headerRow = array_shift($rows) ?? []; // Remove header row
            $normalizedHeaders = array_map(fn($h) => strtolower(trim((string)$h)), $headerRow);
            $isBfaTemplate = $isBfaContext
                || in_array('dependants', $normalizedHeaders, true)
                || in_array('bank name', $normalizedHeaders, true)
                || in_array('rib', $normalizedHeaders, true);
            $hasDependantsColumn = Schema::hasColumn('newemployeedata', 'dependants');

            // Pre-load all existing staff IDs from database into a hash map for O(1) lookups
            $existingStaffIds = array_flip(
                Employee::pluck('staffid')
                    ->map(fn($id) => trim((string)$id))
                    ->filter()
                    ->toArray()
            );

            $seenStaffIdsInFile = [];
            $errors = [];
            $validRecords = [];
            $bankRecords = [];
            $nationalIdRecords = [];
            $autoBfaCounter = 1;

            $cleanCell = function ($val): ?string {
                $str = trim((string) ($val ?? ''));
                if ($str === '' || strtoupper($str) === '#N/A' || strtoupper($str) === 'N/A') {
                    return null;
                }
                return $str;
            };

            foreach ($rows as $index => $row) {
                $rowNum = $index + 2;

                // Skip completely empty rows
                $hasContent = false;
                foreach ($row as $cell) {
                    if ($cell !== null && trim((string)$cell) !== '') {
                        $hasContent = true;
                        break;
                    }
                }
                if (!$hasContent) {
                    continue;
                }

                $staffid = $cleanCell($row[0] ?? null) ?? '';
                $employeename = $cleanCell($row[1] ?? null) ?? '';
                $rawCompany = $cleanCell($row[2] ?? null) ?? '';
                $company = $rawCompany;
                $shop = $cleanCell($row[3] ?? null);
                $position = $cleanCell($row[4] ?? null);
                $qualification = $cleanCell($row[5] ?? null);
                $startdate = $this->normalizeDate($row[6] ?? null);
                $dateofbirth = $this->normalizeDate($row[7] ?? null);
                $ghcard = $cleanCell($row[8] ?? null);
                $phone1 = $cleanCell($row[9] ?? null);
                $phone2 = $cleanCell($row[10] ?? null);
                $gender = $cleanCell($row[11] ?? null);
                $nationality = $cleanCell($row[12] ?? null);
                $email = $cleanCell($row[13] ?? null);
                $nextofkin = $cleanCell($row[14] ?? null);
                $relation = $cleanCell($row[15] ?? null);
                $contact = $cleanCell($row[16] ?? null);

                // Split dual phone numbers like "+226 64202623 / +226 52489892" and cap to VARCHAR(20)
                if ($phone1 !== null && str_contains($phone1, '/')) {
                    $parts = array_values(array_filter(array_map('trim', explode('/', $phone1))));
                    $phone1 = $parts[0] ?? $phone1;
                    if ($phone2 === null && isset($parts[1])) {
                        $phone2 = $parts[1];
                    }
                }
                if ($phone1 !== null && mb_strlen($phone1) > 20) {
                    $phone1 = mb_substr($phone1, 0, 20);
                }
                if ($phone2 !== null && mb_strlen($phone2) > 20) {
                    $phone2 = mb_substr($phone2, 0, 20);
                }
                if ($contact !== null && str_contains($contact, '/')) {
                    $parts = array_values(array_filter(array_map('trim', explode('/', $contact))));
                    $contact = $parts[0] ?? $contact;
                }
                if ($contact !== null && mb_strlen($contact) > 20) {
                    $contact = mb_substr($contact, 0, 20);
                }

                $dependants = null;
                $bankName = null;
                $rib = null;
                $guarantor = null;
                $contactgua = null;
                $gpsaddress = null;

                if ($isBfaTemplate) {
                    $rawDependants = trim((string)($row[17] ?? ''));
                    if ($rawDependants !== '') {
                        if (!is_numeric($rawDependants) || (int)$rawDependants < 0) {
                            $errors[] = "Row {$rowNum}: Dependants must be a non-negative number.";
                            continue;
                        }
                        $dependants = (int)$rawDependants;
                    }
                    $bankName = !empty(trim((string)($row[18] ?? ''))) ? trim((string)$row[18]) : null;
                    $rib = !empty(trim((string)($row[19] ?? ''))) ? trim((string)$row[19]) : null;
                } else {
                    $guarantor = !empty(trim((string)($row[17] ?? ''))) ? trim((string)$row[17]) : null;
                    $contactgua = !empty(trim((string)($row[18] ?? ''))) ? trim((string)$row[18]) : null;
                    $gpsaddress = !empty(trim((string)($row[19] ?? ''))) ? trim((string)$row[19]) : null;
                }

                // 1. Staff ID Required & Duplication Checks (auto-generate for blank BFA rows)
                if (empty($staffid)) {
                    if ($isBfaTemplate && !empty($employeename)) {
                        do {
                            $candidate = 'BFA-' . str_pad((string) $autoBfaCounter++, 4, '0', STR_PAD_LEFT);
                        } while (isset($existingStaffIds[$candidate]) || isset($seenStaffIdsInFile[$candidate]));
                        $staffid = $candidate;
                    } else {
                        $errors[] = "Row {$rowNum}: Staff ID is required.";
                        continue;
                    }
                }

                if (isset($existingStaffIds[$staffid])) {
                    $errors[] = "Row {$rowNum}: Staff ID '{$staffid}' already exists in the database.";
                    continue;
                }

                if (isset($seenStaffIdsInFile[$staffid])) {
                    $errors[] = "Row {$rowNum}: Duplicate Staff ID '{$staffid}' found in the uploaded file (first seen on Row {$seenStaffIdsInFile[$staffid]}).";
                    continue;
                }
                $seenStaffIdsInFile[$staffid] = $rowNum;

                // 2. Required fields
                if (empty($employeename)) {
                    $errors[] = "Row {$rowNum}: Employee Name is required.";
                    continue;
                }

                $bfaOnlyUser = $this->isBfaOnlyUser($user);

                // In Transsion BFA context (or for BFA-only users), scope/normalize company to 'Transsion BFA'
                // while preserving the original Business Unit / Dept (e.g. TECNO BU, Syinix) in shop if shop is empty.
                if ($bfaOnlyUser || $isBfaContext) {
                    if ($shop === null && $rawCompany !== '') {
                        $shop = $rawCompany;
                    }
                    $company = 'Transsion BFA';
                } elseif (empty($company)) {
                    $errors[] = "Row {$rowNum}: Company is required.";
                    continue;
                }

                // 3. Client permission check
                $isAllowedBfa = $this->isBfaCompany($company) && $user->can('view transsion bfa');
                if (!$bfaOnlyUser && !$user->is_super_admin && $hasClientsAssigned && !$isAllowedBfa && !in_array($company, $allowedClientNames)) {
                    $errors[] = "Row {$rowNum}: You do not have permission to upload employees for client '{$company}'.";
                    continue;
                }

                // 4. French accent check
                $fieldsToCheck = [
                    'staffid' => $staffid,
                    'employeename' => $employeename,
                    'company' => $company,
                    'shop' => $shop,
                    'position' => $position,
                    'qualification' => $qualification,
                    'phone1' => $phone1,
                    'phone2' => $phone2,
                    'gender' => $gender,
                    'nationality' => $nationality,
                    'email' => $email,
                    'nextofkin' => $nextofkin,
                    'relation' => $relation,
                    'contact' => $contact,
                    'guarantor' => $guarantor,
                    'contactgua' => $contactgua,
                    'gpsaddress' => $gpsaddress,
                ];

                $skipFrenchCheck = $bfaOnlyUser || $this->isBfaCompany($company);
                $hasAccentError = false;
                foreach ($fieldsToCheck as $fieldName => $fieldVal) {
                    if (!$skipFrenchCheck && $fieldVal && preg_match('/[ÂÊÎÔÛâêîôû]/u', $fieldVal)) {
                        $errors[] = "Row {$rowNum}: French accented characters (Â, Ê, Î, Ô, Û, â, ê, î, ô, û) are not allowed in {$fieldName}.";
                        $hasAccentError = true;
                        break;
                    }
                }
                if ($hasAccentError) {
                    continue;
                }

                // Staff details (Ghana Card, Email, Phone, etc.) are allowed to already exist in the system
                $record = [
                    'staffid' => $staffid,
                    'employeename' => $employeename,
                    'company' => $company,
                    'shop' => $shop,
                    'position' => $position,
                    'qualification' => $qualification,
                    'startdate' => $startdate,
                    'dateofbirth' => $dateofbirth,
                    'ghcard' => $ghcard,
                    'phone1' => $phone1,
                    'phone2' => $phone2,
                    'gender' => $gender,
                    'nationality' => $nationality,
                    'email' => $email,
                    'nextofkin' => $nextofkin,
                    'relation' => $relation,
                    'contact' => $contact,
                    'guarantor' => $guarantor,
                    'contactgua' => $contactgua,
                    'gpsaddress' => $gpsaddress,
                ];
                if ($hasDependantsColumn) {
                    $record['dependants'] = $dependants;
                }
                $validRecords[] = $record;

                if ($isBfaTemplate && ($bankName !== null || $rib !== null)) {
                    $bankRecords[] = [
                        'staffida' => $staffid,
                        'employname' => $employeename,
                        'bankname' => $bankName ?? '',
                        'accountnum' => $rib ?? '',
                    ];
                }
                if ($isBfaTemplate && $ghcard !== null) {
                    $nationalIdRecords[] = [
                        'staffid' => $staffid,
                        'national_id' => $ghcard,
                    ];
                }
            }

            if (!empty($errors)) {
                Log::error('Bulk upload validation failed', ['errors' => $errors]);
                $errorMsg = count($errors) > 10
                    ? implode(' | ', array_slice($errors, 0, 10)) . ' ...and ' . (count($errors) - 10) . ' more error(s).'
                    : implode(' | ', $errors);
                return redirect()->route('employeeportal.index', $redirectParams)->with('error', $errorMsg);
            }

            if (empty($validRecords)) {
                return redirect()->route('employeeportal.index', $redirectParams)->with('error', 'The uploaded file does not contain any valid employee records.');
            }

            DB::transaction(function () use ($validRecords, $bankRecords, $nationalIdRecords) {
                foreach (array_chunk($validRecords, 200) as $chunk) {
                    Employee::insert($chunk);
                }

                if (!empty($bankRecords) && Schema::hasTable('bfabank')) {
                    foreach ($bankRecords as $bank) {
                        DB::table('bfabank')->updateOrInsert(
                            ['staffida' => $bank['staffida']],
                            [
                                'employname' => $bank['employname'],
                                'bankname' => $bank['bankname'],
                                'accountnum' => $bank['accountnum'],
                            ]
                        );
                    }
                }

                if (!empty($nationalIdRecords) && Schema::hasTable('transsion_bfa_national_ids')) {
                    $now = now();
                    foreach ($nationalIdRecords as $nid) {
                        $exists = DB::table('transsion_bfa_national_ids')
                            ->where('staffid', $nid['staffid'])
                            ->exists();
                        if ($exists) {
                            DB::table('transsion_bfa_national_ids')
                                ->where('staffid', $nid['staffid'])
                                ->update(['national_id' => $nid['national_id'], 'updated_at' => $now]);
                        } else {
                            DB::table('transsion_bfa_national_ids')->insert([
                                'staffid' => $nid['staffid'],
                                'national_id' => $nid['national_id'],
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]);
                        }
                    }
                }
            });

            return redirect()->route('employeeportal.index', $redirectParams)->with('success', 'Successfully uploaded ' . count($validRecords) . ' employee(s).');
        } catch (\Exception $e) {
            Log::error('Bulk upload failed', ['error' => $e->getMessage()]);
            return redirect()->route('employeeportal.index', $redirectParams ?? [])->with('error', 'Failed to process the uploaded file: ' . $e->getMessage());
        }
    }

    private function syncBfaBankAndNationalId(
        string $staffid,
        string $employeename,
        ?string $bankname,
        ?string $rib,
        ?string $nationalId
    ): void {
        $bankname = trim((string) $bankname);
        $rib = trim((string) $rib);
        if (($bankname !== '' || $rib !== '') && Schema::hasTable('bfabank')) {
            DB::table('bfabank')->updateOrInsert(
                ['staffida' => $staffid],
                [
                    'employname' => $employeename,
                    'bankname' => $bankname,
                    'accountnum' => $rib,
                ]
            );
        }

        $nationalId = trim((string) $nationalId);
        if ($nationalId !== '' && Schema::hasTable('transsion_bfa_national_ids')) {
            $now = now();
            $exists = DB::table('transsion_bfa_national_ids')->where('staffid', $staffid)->exists();
            if ($exists) {
                DB::table('transsion_bfa_national_ids')
                    ->where('staffid', $staffid)
                    ->update(['national_id' => $nationalId, 'updated_at' => $now]);
            } else {
                DB::table('transsion_bfa_national_ids')->insert([
                    'staffid' => $staffid,
                    'national_id' => $nationalId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    private function normalizeDate($value)
    {
        if (empty($value)) {
            return null;
        }
        if (is_numeric($value)) {
            try {
                return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$value)->format('Y-m-d');
            } catch (\Exception $e) {
                return null;
            }
        }
        $trimmed = trim((string)$value);
        if ($trimmed === '' || strtolower($trimmed) === 'n/a' || strtolower($trimmed) === 'null') {
            return null;
        }
        $timestamp = strtotime($trimmed);
        if ($timestamp !== false) {
            return date('Y-m-d', $timestamp);
        }
        $formats = ['d/m/Y', 'd-m-Y', 'Y-m-d', 'Y/m/d', 'm/d/Y', 'm-d-Y'];
        foreach ($formats as $fmt) {
            $d = \DateTime::createFromFormat($fmt, $trimmed);
            if ($d && $d->format($fmt) === $trimmed) {
                return $d->format('Y-m-d');
            }
        }
        return $trimmed;
    }
}
