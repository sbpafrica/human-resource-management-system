<?php

namespace App\Http\Controllers;

use App\Support\ContractSignature;
use App\Models\MelcomContractRenewal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Barryvdh\DomPDF\Facade\Pdf;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Carbon\Carbon;

class ContractRenewalController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            'auth:web',
        ];
    }

    public function index(Request $request)
    {
        $query = MelcomContractRenewal::query();
        if (Schema::hasColumn('contractmelcomemprenew', 'client')) {
            $query->where(function ($q) {
                $q->whereNull('client')
                    ->orWhere('client', '')
                    ->orWhere('client', 'like', '%Melcom%');
            });
        }

        $totalRecords = (clone $query)->count();

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('id', 'like', "%{$search}%")
                  ->orWhere('employeename', 'like', "%{$search}%")
                  ->orWhere('position1', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $allowedSorts = ['id', 'employeename', 'position1', 'startdate', 'issuedate', 'hremail', 'email'];
        $sort = $request->input('sort', 'employeename');
        if (!in_array($sort, $allowedSorts)) {
            $sort = 'employeename';
        }
        $order = $request->input('order', 'asc');
        if (!in_array($order, ['asc', 'desc'])) {
            $order = 'asc';
        }

        $searchCount = $search ? (clone $query)->count() : null;

        $renewals = $query->orderBy($sort, $order)
            ->paginate(10)
            ->withQueryString()
            ->through(function ($item) {
                // The frontend expects `primary_id` for CRUD operations.
                // Since this table uses `id` (staff ID string) as its PK,
                // we expose it as both `id` and `primary_id`.
                $arr = $item->toArray();
                $arr['primary_id'] = $item->id;
                return $arr;
            });

        return inertia('ContractsRenewal/Index', [
            'renewals'     => $renewals,
            'filters'      => $request->only(['search', 'sort', 'order']),
            'totalRecords' => $totalRecords,
            'searchCount'  => $searchCount,
            'flash'        => session()->only(['success', 'error']),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'id'           => 'required|string|max:20|unique:contractmelcomemprenew,id',
            'employeename' => 'required|string|max:100',
            'position1'    => 'required|string|max:255',
            'startdate'    => 'required|date',
            'location'     => 'nullable|string|max:255',
            'basic'        => 'nullable|string|max:50',
            'issuedate'    => 'required|date',
            'adjusted'     => 'nullable|string|max:50',
            'hremail'      => 'required|email|max:255',
            'email'        => 'nullable|email|max:100',
        ]);

        $createData = [
            'id'           => $validated['id'],
            'employeename' => $validated['employeename'],
            'position1'    => $validated['position1'],
            'startdate'    => $validated['startdate'],
            'enddate'      => $validated['location'] ?? null,
            'issuedate'    => $validated['issuedate'],
            'expireddate'  => $validated['adjusted'] ?? null,
            'employername' => $validated['basic'] ?? '',
            'hremail'      => $validated['hremail'],
            'email'        => $validated['email'] ?? null,
            'activate'     => '1',
        ];
        if (Schema::hasColumn('contractmelcomemprenew', 'client') && $request->filled('client')) {
            $createData['client'] = ContractSignature::normalizeClientName($request->input('client'));
        }

        MelcomContractRenewal::create($createData);

        return redirect()->back()
            ->with('success', 'Contract renewal created successfully.');
    }

    public function show($primary_id)
    {
        $renewal = MelcomContractRenewal::where('id', $primary_id)->firstOrFail();

        $data = $renewal->toArray();
        $data['primary_id'] = $renewal->id;

        return response()->json($data);
    }

    public function update(Request $request, $primary_id)
    {
        $renewal = MelcomContractRenewal::where('id', $primary_id)->firstOrFail();

        $validated = $request->validate([
            'id'           => 'required|string|max:20',
            'employeename' => 'required|string|max:100',
            'position1'    => 'required|string|max:255',
            'startdate'    => 'required|date',
            'location'     => 'nullable|string|max:255',
            'basic'        => 'nullable|string|max:50',
            'issuedate'    => 'required|date',
            'adjusted'     => 'nullable|string|max:50',
            'hremail'      => 'required|email|max:255',
            'email'        => 'nullable|email|max:100',
        ]);

        $renewal->update([
            'employeename' => $validated['employeename'],
            'position1'    => $validated['position1'],
            'startdate'    => $validated['startdate'],
            'enddate'      => $validated['location'] ?? $renewal->enddate,
            'issuedate'    => $validated['issuedate'],
            'expireddate'  => $validated['adjusted'] ?? $renewal->expireddate,
            'employername' => $validated['basic'] ?? $renewal->employername,
            'hremail'      => $validated['hremail'],
            'email'        => $validated['email'] ?? null,
        ]);

        return redirect()->back()
            ->with('success', 'Contract renewal updated successfully.');
    }

    public function destroy($primary_id)
    {
        $renewal = MelcomContractRenewal::where('id', $primary_id)->firstOrFail();
        $renewal->delete();

        return redirect()->back()
            ->with('success', 'Contract renewal deleted successfully.');
    }

    public function download($primary_id, Request $request)
    {
        $renewal = MelcomContractRenewal::where('id', $primary_id)->firstOrFail();

        $firstname = ucfirst(strtolower(explode(' ', trim($renewal->employeename))[0]));

        $clientName = ContractSignature::normalizeClientName($renewal->client ?? '');
        $isNonMelcom = $clientName !== '' && stripos($clientName, 'melcom') === false;

        $isPreview = (bool) $request->input('no_signature');
        $signatureFile = $renewal->signature;
        $signedAt = ($renewal->signature && $renewal->activate === '1') ? ($renewal->updated_at ?? null) : null;
        if (empty($signatureFile)) {
            $portal = ContractSignature::portalSignature((string) $renewal->id, $renewal->created_at ?? $renewal->issuedate);
            $signatureFile = $portal['signature'];
            $signedAt = $portal['signed_at'];
        }
        $signatureSrc = $isPreview ? null : ContractSignature::dataUri($signatureFile, ['melcomcon', 'olamfoodcon/signatures']);

        $data = [
            'employeename' => $renewal->employeename,
            'firstname'    => $firstname,
            'position'     => $renewal->position1,
            'clientName'   => $clientName ?: 'SBP Africa Ltd.',
            'hremail'      => $renewal->hremail ?? 'hr.sbpafrica@gmail.com',
            'startdate'    => $renewal->startdate ? Carbon::parse($renewal->startdate)->format('F d, Y') : 'N/A',
            'enddate'      => $renewal->enddate ? Carbon::parse($renewal->enddate)->format('F d, Y') : 'N/A',
            'issuedate'    => $renewal->issuedate ? Carbon::parse($renewal->issuedate)->format('F d, Y') : 'N/A',
            'expireddate'  => $renewal->expireddate ? Carbon::parse($renewal->expireddate)->format('F d, Y') : 'N/A',
            'location'     => $renewal->enddate ?? 'N/A',
            'adjusted'     => $renewal->expireddate ?? 'N/A',
            'basic'        => $renewal->employername ?? 'N/A',
            'datecreated'  => $signedAt
                ? Carbon::parse($signedAt)->format('F d, Y')
                : ($renewal->created_at ? Carbon::parse($renewal->created_at)->format('F d, Y') : ($renewal->issuedate ? Carbon::parse($renewal->issuedate)->format('F d, Y') : 'N/A')),
            'signature'    => $signatureSrc,
        ];

        $view = $isNonMelcom ? 'pdf.olamfood-contract-renewal' : 'pdf.contract_renewal';
        $pdf = Pdf::loadView($view, $data)
            ->setPaper('a4', 'portrait');

        $filename = "contract_renewal_{$primary_id}.pdf";

        if ($request->input('no_signature')) {
            return $pdf->stream($filename);
        }

        // Bundle CV with renewal document if CV exists for employee
        $cvPath = $this->findEmployeeCv($renewal->id, $renewal->employeename);

        if ($cvPath && file_exists($cvPath) && !$request->has('pdf_only')) {
            $zipPath = storage_path('app/temp/renewal_package_melcom_' . $renewal->id . '.zip');
            $zipDir = dirname($zipPath);
            if (!is_dir($zipDir)) {
                mkdir($zipDir, 0755, true);
            }

            $zip = new \ZipArchive();
            if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
                $zip->addFromString($filename, $pdf->output());
                $cvExt = pathinfo($cvPath, PATHINFO_EXTENSION) ?: 'pdf';
                $cvFilename = "cv_{$renewal->employeename}_{$renewal->id}.{$cvExt}";
                $zip->addFile($cvPath, $cvFilename);
                $zip->close();

                return response()->download($zipPath, "renewal_package_{$renewal->employeename}_{$renewal->id}.zip")->deleteFileAfterSend(true);
            }
        }

        return $pdf->download($filename);
    }

    private function findEmployeeCv($staffId, $employeeName)
    {
        $resumeFilename = null;

        // 1. Check recruit table
        $recruit = DB::table('recruit')
            ->where('id', $staffId)
            ->orWhere('fullname', 'like', "%{$employeeName}%")
            ->first();
        if ($recruit && !empty($recruit->resume)) {
            $resumeFilename = $recruit->resume;
        }

        // 2. Check sbpltd table
        if (!$resumeFilename) {
            $sbpltd = DB::table('sbpltd')
                ->where('employnum', $staffId)
                ->orWhere('fullname', 'like', "%{$employeeName}%")
                ->first();
            if ($sbpltd && !empty($sbpltd->resume)) {
                $resumeFilename = $sbpltd->resume;
            }
        }

        $candidatePaths = [];

        if ($resumeFilename) {
            $cleanName = basename($resumeFilename);
            $candidatePaths = array_merge($candidatePaths, [
                public_path('resumes/' . $cleanName),
                public_path('resumes/' . $resumeFilename),
                public_path('storage/resumes/' . $cleanName),
                storage_path('app/public/resumes/' . $cleanName),
                storage_path('app/resumes/' . $cleanName),
                storage_path('app/public/' . $cleanName),
                public_path('uploads/cv/' . $cleanName),
                storage_path('app/public/cv/' . $cleanName),
                '/home/u1710176/hrs.sbpafrica.group/public/resumes/' . $cleanName,
                '/home/u1710176/hrs.sbpafrica.group/storage/app/public/resumes/' . $cleanName,
            ]);
        }

        $candidatePaths = array_merge($candidatePaths, [
            public_path('resumes/' . $staffId . '.pdf'),
            public_path('resumes/' . $staffId . '.docx'),
            storage_path('app/public/resumes/' . $staffId . '.pdf'),
            storage_path('app/public/resumes/' . $staffId . '.docx'),
            storage_path('app/public/cv/' . $staffId . '.pdf'),
        ]);

        foreach ($candidatePaths as $path) {
            if (!empty($path) && file_exists($path) && is_readable($path)) {
                return $path;
            }
        }

        return null;
    }

    public function downloadTemplate()
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $headers = ['id', 'employeename', 'position1', 'startdate', 'enddate', 'issuedate', 'expireddate', 'hremail', 'email'];
        foreach ($headers as $i => $header) {
            $sheet->setCellValue(chr(65 + $i) . '1', $header);
        }

        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
        $tempFile = tempnam(sys_get_temp_dir(), 'renewal_template_');
        $writer->save($tempFile);

        return response()->download($tempFile, 'contract_renewals_template.xlsx')
            ->deleteFileAfterSend(true);
    }

    public function bulkUpload(Request $request)
    {
        $request->validate([
            'file' => 'required|file|extensions:xlsx,xls,csv,ods|max:10240',
        ]);

        try {
            $spreadsheet = IOFactory::load($request->file('file')->getPathname());
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray(null, true, true, true);

            $rawHeaders = array_shift($rows) ?? [];
            $aliasMap = [
                'id'           => ['id', 'staffid', 'staff id', 'staff_id', 'employee id', 'employee_id'],
                'employeename' => ['employeename', 'employee name', 'employee_name', 'name', 'fullname', 'full name'],
                'position1'    => ['position1', 'position', 'role', 'job title', 'job_title', 'designation'],
                'startdate'    => ['startdate', 'start date', 'start_date'],
                'enddate'      => ['enddate', 'end date', 'end_date'],
                'issuedate'    => ['issuedate', 'issue date', 'issue_date'],
                'expireddate'  => ['expireddate', 'expired date', 'expired_date', 'expiry date', 'expiry_date'],
                'employername' => ['employername', 'employer name', 'basic', 'basic salary', 'salary'],
                'hremail'      => ['hremail', 'hr email', 'hr_email'],
                'email'        => ['email', 'employee email', 'employee_email'],
            ];

            $colToField = [];
            foreach ($rawHeaders as $colKey => $rawHeader) {
                $norm = strtolower(preg_replace('/\s+/', ' ', trim((string) $rawHeader)));
                if ($norm === '') {
                    continue;
                }
                foreach ($aliasMap as $field => $aliases) {
                    if (in_array($norm, $aliases, true)) {
                        $colToField[$colKey] = $field;
                        break;
                    }
                }
            }

            $created = 0;
            $updated = 0;
            $skipped = 0;

            $hasClientCol = Schema::hasColumn('contractmelcomemprenew', 'client');
            $clientName = ContractSignature::normalizeClientName($request->input('client', ''));

            foreach ($rows as $row) {
                $hasContent = false;
                foreach ($row as $cell) {
                    if ($cell !== null && trim((string) $cell) !== '') {
                        $hasContent = true;
                        break;
                    }
                }
                if (!$hasContent) {
                    continue;
                }

                $data = [];
                foreach ($colToField as $colKey => $field) {
                    $data[$field] = isset($row[$colKey]) ? trim((string) $row[$colKey]) : null;
                }

                if (empty($data['id']) || empty($data['employeename'])) {
                    $skipped++;
                    continue;
                }

                $payload = [
                    'employeename' => $data['employeename'] ?? '',
                    'position1'    => $data['position1'] ?? '',
                    'startdate'    => $this->parseDate($data['startdate'] ?? null),
                    'enddate'      => $this->parseDate($data['enddate'] ?? null),
                    'issuedate'    => $this->parseDate($data['issuedate'] ?? null),
                    'expireddate'  => $this->parseDate($data['expireddate'] ?? null),
                    'employername' => $data['employername'] ?? '',
                    'hremail'      => $data['hremail'] ?? '',
                    'email'        => !empty($data['email']) ? $data['email'] : null,
                    'activate'     => '1',
                ];
                if ($hasClientCol && $clientName !== '') {
                    $payload['client'] = $clientName;
                }

                $existing = MelcomContractRenewal::where('id', $data['id'])->first();
                if ($existing) {
                    $existing->update($payload);
                    $updated++;
                } else {
                    MelcomContractRenewal::create(array_merge(['id' => $data['id']], $payload));
                    $created++;
                }
            }

            return redirect()->back()
                ->with('success', "Bulk upload complete: {$created} created, {$updated} updated, {$skipped} skipped.");

        } catch (\Exception $e) {
            Log::error('Bulk upload failed: ' . $e->getMessage());

            return redirect()->back()
                ->with('error', 'Bulk upload failed: ' . $e->getMessage());
        }
    }

    private function parseDate($value)
    {
        if (empty($value)) {
            return null;
        }

        if (is_numeric($value)) {
            return ExcelDate::excelToDateTimeObject((int) $value)->format('Y-m-d');
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Exception $e) {
            return null;
        }
    }
}