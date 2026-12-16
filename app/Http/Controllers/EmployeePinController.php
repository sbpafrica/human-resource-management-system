<?php

namespace App\Http\Controllers;

use App\Models\EmployeePin;
use App\Models\Client;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;

class EmployeePinController extends Controller
{
    private function isBfaOnlyRequest(Request $request): bool
    {
        $bfaOnly = $request->routeIs('transsion-bfa.pins.*');
        if ($bfaOnly) {
            $user = $request->user();
            abort_unless($user && ($user->is_super_admin || $user->can('view transsion bfa')), 403);
        }
        return $bfaOnly;
    }

    private function allowedClientNames($user, bool $bfaOnly = false): ?array
    {
        if ($bfaOnly) {
            abort_unless($user && ($user->is_super_admin || $user->can('view transsion bfa')), 403);
            return ['Transsion BFA', 'Transburkina', 'transburkina', 'transsion-bfa', 'tbfa'];
        }

        if ($user->is_super_admin) {
            return null;
        }

        if ($user->can('view transsion bfa')) {
            return ['Transsion BFA', 'Transburkina', 'transburkina', 'transsion-bfa', 'tbfa'];
        }

        if (!$user->clients()->exists()) {
            return null;
        }

        $names = $user->clients()->where('is_active', 1)->get()
            ->flatMap(fn ($client) => [$client->client_name, $client->short_name, $client->client_dbname])
            ->filter()->unique()->values()->all();
        $hasBfaClient = collect($names)->contains(function ($name) {
            $normalized = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $name));
            return str_contains($normalized, 'transsionbfa') || str_contains($normalized, 'transburkina') || $normalized === 'tbfa';
        });
        return $hasBfaClient ? array_values(array_unique(array_merge($names, ['Transsion BFA', 'Transburkina', 'transburkina', 'transsion-bfa', 'tbfa']))) : $names;
    }

    private function scopePinsToUser($query, $user, bool $bfaOnly = false)
    {
        $names = $this->allowedClientNames($user, $bfaOnly);
        if ($names === null) {
            return $query;
        }
        if (empty($names)) {
            return $query->whereRaw('1 = 0');
        }
        return $query->where(function ($q) use ($names) {
            foreach ($names as $name) {
                $q->orWhere('client', $name)->orWhere('client', 'like', "%{$name}%");
            }
        });
    }

    private function assertAllowedClient($user, string $client, bool $bfaOnly = false): void
    {
        $names = $this->allowedClientNames($user, $bfaOnly);
        if ($names !== null) {
            abort_unless(collect($names)->contains(fn ($name) => strcasecmp((string) $name, $client) === 0), 403);
        }
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $bfaOnly = $this->isBfaOnlyRequest($request);

        $clientsQuery = ($user->is_super_admin || !$user->clients()->exists())
            ? Client::where('is_active', 1)
            : $user->clients()->where('is_active', 1);

        $query = $this->scopePinsToUser(EmployeePin::query(), $user, $bfaOnly);

        $totalRecords = $query->count();
        $searchCount = null;

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('id', 'like', "%{$search}%")
                  ->orWhere('staff_id', 'like', "%{$search}%")
                  ->orWhere('client', 'like', "%{$search}%")
                  ->orWhere('pincode', 'like', "%{$search}%");
            });
            $searchCount = $query->count();
        }

        $sort = $request->input('sort', 'id');
        $order = $request->input('order', 'asc');
        $query->orderBy($sort, $order);

        $pins = $query->paginate(15)->withQueryString();

        $dropdownClients = $clientsQuery->whereNotNull('short_name')->orderBy('short_name')->pluck('short_name')->toArray();
        $allowedNames = $this->allowedClientNames($user, $bfaOnly);
        if ($bfaOnly) {
            $dropdownClients = ['Transsion BFA'];
        } elseif ($allowedNames !== null) {
            $dropdownClients = array_values(array_filter($dropdownClients, fn ($client) =>
                collect($allowedNames)->contains(fn ($name) => strcasecmp((string) $name, (string) $client) === 0)
            ));
            if (empty($dropdownClients) && $user->can('view transsion bfa')) {
                $dropdownClients = ['Transsion BFA'];
            }
        }

        return Inertia::render('EmployeePin/Index', [
            'pins'         => $pins,
            'filters'      => [
                'search' => $search ?? '',
                'sort'   => $sort,
                'order'  => $order,
            ],
            'totalRecords' => $totalRecords,
            'searchCount'  => $searchCount,
            'clients'      => $dropdownClients,
            'clientScope'  => $bfaOnly ? 'bfa' : 'all',
            'flash'        => [
                'success' => $request->session()->get('success'),
                'error'   => $request->session()->get('error'),
            ],
        ]);
    }

    private function isInhouseStaff(string $staffId, ?string $client = null): bool
    {
        $c = strtolower(trim((string) $client));
        $s = strtoupper(trim($staffId));
        return str_contains($c, 'inhouse')
            || str_contains($c, 'sbp africa')
            || str_starts_with($s, 'SBP/HQ')
            || str_starts_with($s, 'SBP/CHQ')
            || str_starts_with($s, 'SBPHQ')
            || str_starts_with($s, 'INHOUSE');
    }

    private function buildPinSmsMessage(string $staffId, string $pincode, ?string $client = null): string
    {
        $url = $this->isInhouseStaff($staffId, $client)
            ? 'https://staff.sbpafrica.group/login'
            : 'https://employee.sbpafrica.group';

        return "Click on the link below to check your Pay slip\nStaffID: {$staffId}\nPinCode: {$pincode}\nDetails: {$url}";
    }

    public function store(Request $request)
    {
        $rules = [
            'staffid' => ['required', 'string', 'max:100', 'unique:employeepin,id'],
            'shop'    => ['required', 'string', 'max:255'],
        ];

        $messages = [
            'staffid.unique' => 'The Staff ID already exists in the PIN database.',
            'staffid.required' => 'Staff ID is required.',
            'shop.required'    => 'Shop / Client is required.',
        ];

        $validator = Validator::make($request->all(), $rules, $messages);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput()
                ->with('error', 'Failed to generate PIN: ' . implode(' | ', $validator->errors()->all()));
        }

        $staffId = trim($request->input('staffid'));
        $bfaOnly = $this->isBfaOnlyRequest($request);
        $shop    = $bfaOnly ? 'Transsion BFA' : trim($request->input('shop'));
        $this->assertAllowedClient($request->user(), $shop, $bfaOnly);
        $pincode = EmployeePin::generateUniquePincode();

        if (strcasecmp($shop, 'Xiaomi') === 0 || strcasecmp($shop, 'XIAOMI GHANA') === 0) {
            $shop = 'XIAOMI GHANA';
        }

        EmployeePin::create([
            'id'       => $staffId,
            'staff_id' => $staffId,
            'client'   => $shop,
            'pincode'  => $pincode,
        ]);

        $msg = "Employee {$staffId} added successfully with PIN: {$pincode}.";

        // Automatically dispatch SMS if phone number is found
        $phone = $this->resolveEmployeePhone($staffId);
        if ($phone) {
            $msgText = $this->buildPinSmsMessage($staffId, $pincode, $shop);
            $smsResult = $this->sendSingleSMS($phone, $msgText);
            if ($smsResult['success']) {
                $msg .= " SMS sent automatically to {$phone}.";
            } else {
                $msg .= " (Could not send SMS: {$smsResult['error']})";
            }
        } else {
            $msg .= " (No phone number found in contact records to send SMS).";
        }

        return redirect()->back()->with('success', $msg);
    }

    public function sendSms(Request $request)
    {
        $request->validate([
            'staffid' => ['required', 'string'],
            'phone'   => ['required', 'string'],
        ]);

        $staffId = trim($request->input('staffid'));
        $phone   = trim($request->input('phone'));

        $pinRecord = $this->scopePinsToUser(EmployeePin::query(), $request->user(), $this->isBfaOnlyRequest($request))
            ->where(function ($query) use ($staffId) {
                $query->where('id', $staffId)->orWhere('staff_id', $staffId);
            })->first();

        if (!$pinRecord) {
            return redirect()->back()->with('error', "Employee with Staff ID '{$staffId}' not found.");
        }

        $pincode = $pinRecord->pincode;
        $msgText = $this->buildPinSmsMessage($staffId, $pincode, $pinRecord->client);

        $res = $this->sendSingleSMS($phone, $msgText);
        if ($res['success']) {
            return redirect()->back()->with('success', "SMS sent successfully to {$phone}.");
        }

        return redirect()->back()->with('error', "Failed to send SMS to {$phone}: " . ($res['error'] ?? 'Unknown error'));
    }

    private function isValidPhoneNumber(string $phone)
    {
        $phone = preg_replace('/\s+/', '', $phone);
        $phone = preg_replace('/[^\d+]/', '', $phone);

        if (preg_match('/^0\d{9}$/', $phone)) {
            return '+233' . substr($phone, 1);
        }
        if (preg_match('/^\+\d{10,15}$/', $phone)) {
            return $phone;
        }
        if (preg_match('/^233\d{9}$/', $phone)) {
            return '+' . $phone;
        }
        return false;
    }

    private function sendSingleSMS(string $phoneNumber, string $message): array
    {
        $validatedPhone = $this->isValidPhoneNumber($phoneNumber);
        if ($validatedPhone === false) {
            return ['success' => false, 'error' => "Invalid phone number format: {$phoneNumber}"];
        }

        $apiKey   = (string) config('services.mnotify.api_key', config('services.mnotify.key'));
        $senderId = (string) config('services.mnotify.sender_id', 'SBPAFRICA');

        try {
            // Primary: mNotify v2 JSON API
            $response = Http::withoutVerifying()->timeout(20)->withHeaders([
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
            ])->post("https://api.mnotify.com/api/sms/quick?key=" . urlencode($apiKey), [
                'recipient'     => [$validatedPhone],
                'sender'        => $senderId,
                'message'       => $message,
                'is_schedule'   => false,
                'schedule_date' => '',
            ]);

            if ($response->successful()) {
                $data = $response->json();
                $status = strtolower((string)($data['status'] ?? ''));
                $code = (string)($data['code'] ?? ($data['response_code'] ?? ''));
                if ($status === 'success' || $code === '1000' || $code === '200' || $code === '2000') {
                    return ['success' => true, 'error' => null];
                }
            }

            // Fallback: legacy HTTP endpoint
            $fallback = Http::withoutVerifying()->timeout(20)->get('http://apps.mnotify.net/smsapi', [
                'key'       => $apiKey,
                'to'        => $validatedPhone,
                'msg'       => $message,
                'sender_id' => $senderId,
            ]);

            if ($fallback->successful() || str_contains(strtolower($fallback->body()), '1000') || str_contains(strtolower($fallback->body()), 'success')) {
                return ['success' => true, 'error' => null];
            }

            return ['success' => false, 'error' => 'mNotify response error: ' . ($response->body() ?: $fallback->body())];
        } catch (\Exception $e) {
            Log::error('mNotify Exception: ' . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    private function resolveEmployeePhone(string $staffId): ?string
    {
        $phone = DB::table('employeecontact')->where('staffid', $staffId)->value('phone');
        if (empty($phone)) {
            $emp = DB::table('newemployeedata')->where('staffid', $staffId)->select('phone1', 'phone2')->first();
            $phone = $emp?->phone1 ?: $emp?->phone2;
        }
        return !empty($phone) ? trim((string)$phone) : null;
    }

    public function resendInhouse(Request $request)
    {
        $allowedNames = $this->allowedClientNames($request->user());
        if ($allowedNames !== null) {
            abort_unless(collect($allowedNames)->contains(fn ($name) => str_contains(strtolower((string) $name), 'inhouse')), 403);
        }

        @set_time_limit(0);

        $inhousePins = EmployeePin::query()
            ->where(function ($q) {
                $q->whereRaw('LOWER(client) LIKE ?', ['%inhouse%'])
                  ->orWhereRaw('LOWER(client) LIKE ?', ['%sbp africa%'])
                  ->orWhere('staff_id', 'like', 'SBP/HQ%')
                  ->orWhere('staff_id', 'like', 'SBP/CHQ%')
                  ->orWhere('staff_id', 'like', 'SBPHQ%')
                  ->orWhere('staff_id', 'like', 'INHOUSE%');
            })
            ->get();

        if ($inhousePins->isEmpty()) {
            return redirect()->back()->with('error', 'No inhouse staff PIN records found.');
        }

        $sentCount    = 0;
        $failedCount  = 0;
        $noPhoneCount = 0;

        foreach ($inhousePins as $pinRecord) {
            $staffId = trim((string) ($pinRecord->staff_id ?: $pinRecord->id));
            $phone   = $this->resolveEmployeePhone($staffId);

            if (!$phone) {
                $noPhoneCount++;
                continue;
            }

            $msgText = $this->buildPinSmsMessage($staffId, (string) $pinRecord->pincode, $pinRecord->client);
            $res     = $this->sendSingleSMS($phone, $msgText);

            if ($res['success']) {
                $sentCount++;
            } else {
                $failedCount++;
            }
        }

        $msg = "Resent inhouse PIN SMS to {$sentCount} staff member(s).";
        if ($noPhoneCount > 0) {
            $msg .= " {$noPhoneCount} skipped (no phone number found).";
        }
        if ($failedCount > 0) {
            $msg .= " {$failedCount} failed to send.";
        }

        return redirect()->back()->with($sentCount > 0 ? 'success' : 'error', $msg);
    }

    public function destroy(Request $request, $staffid)
    {
        $deleted = $this->scopePinsToUser(EmployeePin::query(), $request->user(), $this->isBfaOnlyRequest($request))
            ->where(function ($query) use ($staffid) {
                $query->where('id', $staffid)->orWhere('staff_id', $staffid);
            })->delete();

        if ($deleted) {
            return redirect()->back()->with('success', 'Employee PIN deleted successfully!');
        }

        return redirect()->back()->with('error', 'Could not delete employee PIN or record not found.');
    }

    public function bulkDestroy(Request $request)
    {
        $ids = $request->input('ids', []);

        if (empty($ids)) {
            return redirect()->back()->with('error', 'No records selected for deletion.');
        }

        $this->scopePinsToUser(EmployeePin::query(), $request->user(), $this->isBfaOnlyRequest($request))
            ->where(function ($query) use ($ids) {
                $query->whereIn('id', $ids)->orWhereIn('staff_id', $ids);
            })->delete();

        return redirect()->back()->with('success', count($ids) . ' PIN record(s) deleted successfully.');
    }

    public function bulkUpload(Request $request)
    {
        $bfaOnly = $this->isBfaOnlyRequest($request);
        $validator = Validator::make($request->all(), [
            'file' => ['required', 'file', 'extensions:xlsx,xls,csv,ods', 'max:10240'],
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)
                ->with('error', 'File validation failed: ' . implode(' | ', $validator->errors()->all()));
        }

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());

        try {
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getRealPath());
            $worksheet = $spreadsheet->getActiveSheet();
            $rows = $worksheet->toArray();

            if (empty($rows)) {
                return redirect()->back()->with('error', 'Uploaded spreadsheet is empty.');
            }

            // Detect header row
            $header = array_map(fn($item) => strtolower(trim((string)$item)), $rows[0]);
            $startIndex = 1;
            if (!in_array('staffid', $header) && !in_array('staff_id', $header) && !in_array('staff id', $header)) {
                $startIndex = 0; // No header row
            }

            $duplicateEntries = [];
            $allStaffIDs = [];
            $validRows = [];

            for ($i = $startIndex; $i < count($rows); $i++) {
                $row = $rows[$i];
                $staffid = trim((string)($row[0] ?? ''));
                $shop    = trim((string)($row[1] ?? ''));

                if (empty($staffid)) continue;

                if (in_array($staffid, $allStaffIDs)) {
                    $duplicateEntries[] = $staffid;
                    continue;
                }

                $allStaffIDs[] = $staffid;
                $validRows[$staffid] = [
                    'staffid' => $staffid,
                    'shop'    => $shop,
                ];
            }

            // Check existing DB records
            $existingDbIds = EmployeePin::whereIn('id', $allStaffIDs)
                ->orWhereIn('staff_id', $allStaffIDs)
                ->pluck('id')
                ->toArray();

            foreach ($existingDbIds as $existingId) {
                $duplicateEntries[] = $existingId;
            }

            if (!empty($duplicateEntries)) {
                $uniqueDups = array_unique($duplicateEntries);
                return redirect()->back()->with('error', 'Duplicate Staff IDs detected: ' . implode(', ', array_slice($uniqueDups, 0, 15)) . (count($uniqueDups) > 15 ? '...' : ''));
            }

            $successCount = 0;
            $errorCount = 0;
            $smsSuccessCount = 0;
            $smsFailedCount = 0;

            foreach ($validRows as $r) {
                $staffid = $r['staffid'];
                $shop    = $r['shop'];
                $user = $request->user();
                $allowedNames = $this->allowedClientNames($user, $bfaOnly);
                if ($bfaOnly) {
                    $shop = 'Transsion BFA';
                }

                if (empty($shop)) {
                    $errorCount++;
                    continue;
                }

                if (!$bfaOnly && $allowedNames !== null && !collect($allowedNames)->contains(fn ($name) => strcasecmp((string) $name, $shop) === 0)) {
                    $errorCount++;
                    continue;
                }

                $pincode = EmployeePin::generateUniquePincode();

                if (strcasecmp($shop, 'Xiaomi') === 0 || strcasecmp($shop, 'XIAOMI GHANA') === 0) {
                    $shop = 'XIAOMI GHANA';
                }

                EmployeePin::create([
                    'id'       => $staffid,
                    'staff_id' => $staffid,
                    'client'   => $shop,
                    'pincode'  => $pincode,
                ]);

                $successCount++;

                // Automatically send SMS if phone contact is found
                $phone = $this->resolveEmployeePhone($staffid);
                if ($phone) {
                    $msgText = $this->buildPinSmsMessage($staffid, $pincode, $shop);
                    $smsRes = $this->sendSingleSMS($phone, $msgText);
                    if ($smsRes['success']) {
                        $smsSuccessCount++;
                    } else {
                        $smsFailedCount++;
                    }
                }
            }

            $msg = "Bulk upload completed! Imported: {$successCount} employee PIN(s).";
            if ($smsSuccessCount > 0) {
                $msg .= " Sent {$smsSuccessCount} SMS automatically.";
            }
            if ($smsFailedCount > 0) {
                $msg .= " Failed to send {$smsFailedCount} SMS.";
            }
            if ($errorCount) {
                $msg .= " Errors: {$errorCount}.";
            }

            return redirect()->back()->with('success', $msg);

        } catch (\Exception $e) {
            Log::error('Employee PIN Bulk Upload Exception: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Error processing spreadsheet file: ' . $e->getMessage());
        }
    }

    public function export(Request $request)
    {
        $user = $request->user();
        $query = $this->scopePinsToUser(EmployeePin::query(), $user, $this->isBfaOnlyRequest($request));

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('id', 'like', "%{$search}%")
                  ->orWhere('staff_id', 'like', "%{$search}%")
                  ->orWhere('client', 'like', "%{$search}%")
                  ->orWhere('pincode', 'like', "%{$search}%");
            });
        }

        $records = $query->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Employee PINs');

        $sheet->setCellValue('A1', 'Staff ID');
        $sheet->setCellValue('B1', 'Shop / Client');
        $sheet->setCellValue('C1', 'Pincode');

        $rowNum = 2;
        foreach ($records as $item) {
            $sheet->setCellValue('A' . $rowNum, $item->id);
            $sheet->setCellValue('B' . $rowNum, $item->client);
            $sheet->setCellValue('C' . $rowNum, $item->pincode);
            $rowNum++;
        }

        $writer = new Xlsx($spreadsheet);
        $fileName = 'Employee_PINs_' . date('Y_m_d_H_i_s') . '.xlsx';

        return response()->streamDownload(function() use ($writer) {
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function downloadTemplate(Request $request)
    {
        $bfaOnly = $this->isBfaOnlyRequest($request);
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('PIN Template');

        $sheet->setCellValue('A1', 'StaffID');
        $sheet->setCellValue('B1', 'Shop Name');

        $sheet->setCellValue('A2', $bfaOnly ? 'TBFA001' : 'SBP001');
        $sheet->setCellValue('B2', $bfaOnly ? 'Transsion BFA' : 'Melcom Limited');

        if (!$bfaOnly) {
            $sheet->setCellValue('A3', 'SBP002');
            $sheet->setCellValue('B3', 'Tecno Mobile Ltd');
        }

        $writer = new Xlsx($spreadsheet);
        $fileName = 'Employee_PIN_Upload_Template.xlsx';

        return response()->streamDownload(function() use ($writer) {
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
