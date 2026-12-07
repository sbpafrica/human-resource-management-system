<?php

namespace App\Http\Controllers;

use App\Models\KpiScorecard;
use App\Models\KpiTemplate;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class InhouseKpiController extends Controller
{
    public const KPI_PERMISSIONS = [
        'view kpi',
        'draft kpi',
        'approve kpi',
        'manage kpi permissions',
    ];

    private function canManageAll($user): bool
    {
        if (!$user) {
            return false;
        }
        $roles = $user->getRoleNames()->toArray();
        $isHr = in_array('HR Manager', $roles)
            || in_array('Super Admin', $roles)
            || collect($roles)->contains(fn ($r) => str_contains(strtolower($r), 'hr'));

        return (bool) (
            $user->is_super_admin
            || $user->is_supervisor_or_hod
            || $isHr
            || $user->can('draft kpi')
            || $user->can('approve kpi')
            || $user->can('manage kpi permissions')
        );
    }

    private function authorizeView(Request $request): void
    {
        $user = $request->user();
        if (!$user) {
            abort(401);
        }
        if (!$this->canManageAll($user) && !$user->can('view kpi')) {
            abort(403, 'Unauthorized access to In-House KPI Panel.');
        }
    }

    private function authorizeDraft(Request $request): void
    {
        $user = $request->user();
        if (!$user) {
            abort(401);
        }
        if (!$user->is_super_admin && !$user->can('draft kpi') && !$this->canManageAll($user)) {
            abort(403, 'You do not have permission to draft or edit KPIs.');
        }
    }

    private function authorizeApprove(Request $request): void
    {
        $user = $request->user();
        if (!$user) {
            abort(401);
        }
        if (!$user->is_super_admin && !$user->can('approve kpi') && !$user->hasRole('HR Manager')) {
            abort(403, 'You do not have permission to approve KPI scorecards.');
        }
    }

    private function authorizePermissions(Request $request): void
    {
        $user = $request->user();
        if (!$user) {
            abort(401);
        }
        if (!$user->is_super_admin && !$user->can('manage kpi permissions') && !$user->can('manage users')) {
            abort(403, 'You do not have permission to manage KPI role permissions.');
        }
    }

    public function index(Request $request)
    {
        $user = $request->user();

        if (!$user) {
            $scorecardsQuery = KpiScorecard::orderByDesc('review_month')
                ->orderBy('employee_name');

            if ($staffId = trim((string) $request->input('staff_id', ''))) {
                $scorecardsQuery->whereRaw('TRIM(LOWER(staff_id)) = ?', [strtolower($staffId)]);
            }
            if ($month = trim((string) ($request->input('month') ?: $request->input('review_month') ?: ''))) {
                $scorecardsQuery->where('review_month', $month);
            }

            $scorecards = $scorecardsQuery->get();

            $wantsJson = !$request->header('X-Inertia') && (
                $request->wantsJson()
                || $request->query('format') === 'json'
                || !$request->acceptsHtml()
            );

            if ($wantsJson) {
                return response()->json([
                    'scorecards' => $scorecards->map(fn ($sc) => array_merge($sc->toArray(), [
                        'pdf_url'    => url("/inhouse-kpi/scorecards/{$sc->id}/pdf"),
                        'export_url' => url("/inhouse-kpi/scorecards/{$sc->id}/export"),
                    ])),
                ]);
            }

            return Inertia::render('InhouseKpi/Index', [
                'inhouseStaff'   => [],
                'templates'      => [],
                'scorecards'     => $scorecards,
                'rolesMatrix'    => [],
                'kpiPermissions' => self::KPI_PERMISSIONS,
                'capabilities'   => [
                    'canDraft'             => false,
                    'canApprove'           => false,
                    'canManagePermissions' => false,
                ],
                'flash'          => [
                    'success' => session('success'),
                    'error'   => session('error'),
                ],
            ]);
        }

        $this->authorizeView($request);
        $canManageAll = $this->canManageAll($user);

        // Fetch SBP Africa in-house employees
        $inhouseStaff = Schema::hasTable('newemployeedata')
            ? DB::table('newemployeedata')
                ->select('staffid as staff_id', 'employeename as name', 'position', 'shop as department', 'email')
                ->where(function ($q) {
                    $q->where('company', 'like', '%SBP AFRICA%')
                      ->orWhere('company', 'like', '%inhouse%');
                })
                ->orderBy('employeename')
                ->get()
            : collect();

        $templates = KpiTemplate::orderBy('name')->get();

        $scorecardsQuery = KpiScorecard::orderByDesc('review_month')->orderBy('employee_name');
        if (!$canManageAll) {
            // Staff with view-only permission see their own published/approved scorecards
            $staffMatch = $inhouseStaff->first(fn ($s) => $s->email && strtolower($s->email) === strtolower((string) $user->email));
            $scorecardsQuery->where(function ($q) use ($user, $staffMatch) {
                if ($staffMatch) {
                    $q->where('staff_id', $staffMatch->staff_id);
                } else {
                    $q->where('employee_name', $user->name);
                }
            })->whereIn('status', ['published', 'approved']);
        }
        $scorecards = $scorecardsQuery->get();

        // Roles & KPI permissions matrix
        $canManagePerms = (bool) ($user->is_super_admin || $user->can('manage kpi permissions') || $user->can('manage users'));
        $rolesMatrix = [];
        if ($canManagePerms) {
            $roles = Role::with('permissions')->orderBy('name')->get();
            foreach ($roles as $role) {
                $rolePerms = $role->permissions->pluck('name')->toArray();
                $rolesMatrix[] = [
                    'id'          => $role->id,
                    'name'        => $role->name,
                    'permissions' => array_values(array_intersect(self::KPI_PERMISSIONS, $rolePerms)),
                ];
            }
        }

        return Inertia::render('InhouseKpi/Index', [
            'inhouseStaff'   => $inhouseStaff,
            'templates'      => $templates,
            'scorecards'     => $scorecards,
            'rolesMatrix'    => $rolesMatrix,
            'kpiPermissions' => self::KPI_PERMISSIONS,
            'capabilities'   => [
                'canDraft'             => $canManageAll,
                'canApprove'           => (bool) ($user->is_super_admin || $user->can('approve kpi') || $user->hasRole('HR Manager')),
                'canManagePermissions' => $canManagePerms,
            ],
            'flash'          => [
                'success' => session('success'),
                'error'   => session('error'),
            ],
        ]);
    }

    public function storeTemplate(Request $request)
    {
        $this->authorizeDraft($request);
        $data = $this->validateTemplate($request);
        $data['created_by'] = $request->user()->id;

        KpiTemplate::create($data);
        return back()->with('success', "KPI Template '{$data['name']}' created.");
    }

    public function updateTemplate(Request $request, KpiTemplate $template)
    {
        $this->authorizeDraft($request);
        $data = $this->validateTemplate($request);

        $template->update($data);
        return back()->with('success', "KPI Template '{$template->name}' updated.");
    }

    public function destroyTemplate(Request $request, KpiTemplate $template)
    {
        $this->authorizeDraft($request);
        $name = $template->name;
        $template->delete();
        return back()->with('success', "KPI Template '{$name}' deleted.");
    }

    public function storeScorecard(Request $request)
    {
        $this->authorizeDraft($request);
        $payload = $this->validateAndComputeScorecard($request);
        $payload['created_by'] = $request->user()->id;

        KpiScorecard::create($payload);
        return back()->with('success', "KPI Scorecard for '{$payload['employee_name']}' ({$payload['review_month']}) saved.");
    }

    public function updateScorecard(Request $request, KpiScorecard $scorecard)
    {
        $this->authorizeDraft($request);
        $payload = $this->validateAndComputeScorecard($request);

        if ($payload['status'] === 'approved' && $scorecard->status !== 'approved') {
            $this->authorizeApprove($request);
            $payload['approved_by'] = $request->user()->id;
            $payload['approved_at'] = now();
        }

        $scorecard->update($payload);
        return back()->with('success', "KPI Scorecard for '{$scorecard->employee_name}' updated.");
    }

    public function updateStatus(Request $request, KpiScorecard $scorecard)
    {
        $validated = $request->validate([
            'status' => ['required', 'in:draft,published,approved'],
        ]);

        if ($validated['status'] === 'approved') {
            $this->authorizeApprove($request);
            $scorecard->approved_by = $request->user()->id;
            $scorecard->approved_at = now();
        } else {
            $this->authorizeDraft($request);
        }

        $scorecard->status = $validated['status'];
        $scorecard->save();

        return back()->with('success', "Scorecard status updated to '{$scorecard->status}'.");
    }

    public function destroyScorecard(Request $request, KpiScorecard $scorecard)
    {
        $this->authorizeDraft($request);
        $name = $scorecard->employee_name;
        $scorecard->delete();
        return back()->with('success', "Scorecard for '{$name}' deleted.");
    }

    public function updatePermissions(Request $request)
    {
        $this->authorizePermissions($request);

        $validated = $request->validate([
            'roles'               => ['required', 'array'],
            'roles.*.id'          => ['required', 'integer', 'exists:roles,id'],
            'roles.*.permissions' => ['present', 'array'],
        ]);

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        foreach (self::KPI_PERMISSIONS as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        foreach ($validated['roles'] as $roleData) {
            $role = Role::find($roleData['id']);
            if (!$role) {
                continue;
            }
            $requested = array_values(array_intersect(self::KPI_PERMISSIONS, $roleData['permissions']));
            // Sync only KPI permissions while preserving all other module permissions
            $otherPerms = $role->permissions
                ->pluck('name')
                ->reject(fn ($p) => in_array($p, self::KPI_PERMISSIONS, true))
                ->toArray();
            $role->syncPermissions(array_unique(array_merge($otherPerms, $requested)));
        }

        return back()->with('success', 'KPI role permissions updated successfully.');
    }

    public function exportExcel(Request $request, KpiScorecard $scorecard)
    {
        $user = $request->user();
        if ($user) {
            $this->authorizeView($request);
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('KPI Scorecard');

        // Title
        $title = strtoupper(($scorecard->job_title ?: 'IN-HOUSE') . ' – KPI SCORECARD');
        $sheet->mergeCells('A1:H1');
        $sheet->setCellValue('A1', $title);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        // Header Metadata
        $sheet->setCellValue('A3', 'Employee Name');
        $sheet->setCellValue('B3', $scorecard->employee_name);
        $sheet->setCellValue('E3', 'Job Title');
        $sheet->setCellValue('F3', $scorecard->job_title ?? '');

        $sheet->setCellValue('A4', 'Department');
        $sheet->setCellValue('B4', $scorecard->department ?? '');
        $sheet->setCellValue('E4', 'Review Month');
        $sheet->setCellValue('F4', $scorecard->review_month);

        $sheet->setCellValue('A5', 'Supervisor');
        $sheet->setCellValue('B5', $scorecard->supervisor ?? '');
        $sheet->setCellValue('E5', 'Review Date');
        $sheet->setCellValue('F5', $scorecard->review_date_range ?? '');

        $sheet->getStyle('A3:A5')->getFont()->setBold(true);
        $sheet->getStyle('E3:E5')->getFont()->setBold(true);

        // KPI Table Headers (Row 7)
        $row = 7;
        $headers = ['No.', 'Key Performance Indicator', 'Weight', 'Monthly Target', 'Actual Result', 'Achievement', 'Weighted Score', 'Evidence / Comments'];
        $sheet->fromArray($headers, null, "A{$row}");
        $sheet->getStyle("A{$row}:H{$row}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E3A8A']],
        ]);
        $row++;

        foreach ($scorecard->items as $idx => $item) {
            $sheet->fromArray([
                $idx + 1,
                $item['kpi'] ?? '',
                (float) ($item['weight'] ?? 0),
                (float) ($item['target'] ?? 0),
                $item['actual'] === null || $item['actual'] === '' ? '' : (float) $item['actual'],
                (float) ($item['achievement'] ?? 0),
                (float) ($item['weighted_score'] ?? 0),
                $item['comments'] ?? '',
            ], null, "A{$row}");
            $sheet->getStyle("C{$row}")->getNumberFormat()->setFormatCode('0%');
            $sheet->getStyle("F{$row}:G{$row}")->getNumberFormat()->setFormatCode('0.0%');
            if (($item['target_type'] ?? 'percent') === 'percent') {
                $sheet->getStyle("D{$row}:E{$row}")->getNumberFormat()->setFormatCode('0%');
            }
            $row++;
        }

        // Totals & Rating
        $sheet->setCellValue("B{$row}", 'TOTAL');
        $sheet->setCellValue("C{$row}", (float) $scorecard->total_weight);
        $sheet->setCellValue("G{$row}", (float) $scorecard->total_score);
        $sheet->getStyle("B{$row}:G{$row}")->getFont()->setBold(true);
        $sheet->getStyle("C{$row}")->getNumberFormat()->setFormatCode('0%');
        $sheet->getStyle("G{$row}")->getNumberFormat()->setFormatCode('0.0%');
        $row += 2;

        $sheet->setCellValue("B{$row}", 'Overall Performance Rating');
        $sheet->setCellValue("C{$row}", $scorecard->rating);
        $sheet->getStyle("B{$row}:C{$row}")->getFont()->setBold(true);
        $row += 2;

        // Optional Dynamic Commission Tracker & Agreement Register
        if ($scorecard->has_commission_tracker) {
            $sheet->mergeCells("A{$row}:H{$row}");
            $sheet->setCellValue("A{$row}", 'PAID SERVICES ACQUISITION & NEW-CLIENT COMMISSION TRACKER (SEPARATE FROM KPI WEIGHTED SCORE)');
            $sheet->getStyle("A{$row}")->getFont()->setBold(true);
            $row++;

            $commHeaders = ['Service Type', 'Monthly Agreement Target', 'Actual Signed Agreements', 'Achievement', 'Commission Rate', 'Signed + Invoiced + Paid', 'Commissionable Management Fee (GHS)', 'Commission Due (GHS)'];
            $sheet->fromArray($commHeaders, null, "A{$row}");
            $sheet->getStyle("A{$row}:H{$row}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '065F46']],
            ]);
            $row++;

            $agreements = $scorecard->agreement_register ?? [];
            foreach ($scorecard->commission_targets ?? [] as $ct) {
                $svc = $ct['service_type'] ?? '';
                $target = (float) ($ct['monthly_target'] ?? 0);
                $rate = (float) ($ct['commission_rate'] ?? 0.25);

                $signedCnt = 0;
                $qualifiedCnt = 0;
                $qualifiedFee = 0.0;
                $commDue = 0.0;

                foreach ($agreements as $ag) {
                    if (strcasecmp((string) ($ag['service_type'] ?? ''), $svc) === 0) {
                        if (($ag['signed'] ?? 'No') === 'Yes') {
                            $signedCnt++;
                        }
                        if (($ag['signed'] ?? 'No') === 'Yes' && ($ag['invoiced'] ?? 'No') === 'Yes' && ($ag['paid'] ?? 'No') === 'Yes') {
                            $qualifiedCnt++;
                            $fee = (float) ($ag['management_fee'] ?? 0);
                            $qualifiedFee += $fee;
                            $commDue += $fee * (float) ($ag['commission_rate'] ?? $rate);
                        }
                    }
                }

                $ach = $target > 0 ? min(1, $signedCnt / $target) : 0;
                $sheet->fromArray([$svc, $target, $signedCnt, $ach, $rate, $qualifiedCnt, $qualifiedFee, $commDue], null, "A{$row}");
                $sheet->getStyle("D{$row}:E{$row}")->getNumberFormat()->setFormatCode('0%');
                $sheet->getStyle("G{$row}:H{$row}")->getNumberFormat()->setFormatCode('#,##0.00');
                $row++;
            }

            $row++;
            $sheet->mergeCells("A{$row}:H{$row}");
            $sheet->setCellValue("A{$row}", 'AGREEMENT-LEVEL REGISTER');
            $sheet->getStyle("A{$row}")->getFont()->setBold(true);
            $row++;

            $regHeaders = ['Service Type', 'New Client', 'Agreement Signed?', 'Invoiced?', 'Payment Received?', 'Management Fee (GHS)', 'Commission Rate', 'Commission Due (GHS)'];
            $sheet->fromArray($regHeaders, null, "A{$row}");
            $sheet->getStyle("A{$row}:H{$row}")->getFont()->setBold(true);
            $row++;

            foreach ($agreements as $ag) {
                $sheet->fromArray([
                    $ag['service_type'] ?? '',
                    $ag['new_client'] ?? '',
                    $ag['signed'] ?? 'No',
                    $ag['invoiced'] ?? 'No',
                    $ag['paid'] ?? 'No',
                    (float) ($ag['management_fee'] ?? 0),
                    (float) ($ag['commission_rate'] ?? 0.25),
                    (float) ($ag['commission_due'] ?? 0),
                ], null, "A{$row}");
                $sheet->getStyle("G{$row}")->getNumberFormat()->setFormatCode('0%');
                $sheet->getStyle("F{$row}")->getNumberFormat()->setFormatCode('#,##0.00');
                $sheet->getStyle("H{$row}")->getNumberFormat()->setFormatCode('#,##0.00');
                $row++;
            }

            $sheet->setCellValue("G{$row}", 'TOTAL COMMISSION DUE');
            $sheet->setCellValue("H{$row}", (float) $scorecard->total_commission_due);
            $sheet->getStyle("G{$row}:H{$row}")->getFont()->setBold(true);
            $sheet->getStyle("H{$row}")->getNumberFormat()->setFormatCode('#,##0.00');
        }

        // Auto-size columns & wrap text
        $sheet->getColumnDimension('A')->setWidth(20);
        $sheet->getColumnDimension('B')->setWidth(46);
        $sheet->getColumnDimension('C')->setWidth(18);
        $sheet->getColumnDimension('D')->setWidth(18);
        $sheet->getColumnDimension('E')->setWidth(18);
        $sheet->getColumnDimension('F')->setWidth(20);
        $sheet->getColumnDimension('G')->setWidth(22);
        $sheet->getColumnDimension('H')->setWidth(48);
        $sheet->getStyle("A1:H{$row}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle("A7:H" . (7 + count($scorecard->items) + 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        $slug = preg_replace('/[^a-zA-Z0-9_-]/', '_', $scorecard->employee_name);
        $fileName = "KPI_Scorecard_{$slug}_{$scorecard->review_month}.xlsx";
        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function exportPdf(Request $request, KpiScorecard $scorecard)
    {
        $user = $request->user();

        if ($user) {
            $this->authorizeView($request);

            if (!$this->canManageAll($user)) {
                $staffMatch = Schema::hasTable('newemployeedata')
                    ? DB::table('newemployeedata')
                        ->select('staffid')
                        ->where('email', $user->email)
                        ->first()
                    : null;

                $isOwner = $staffMatch
                    ? $scorecard->staff_id === $staffMatch->staffid
                    : strcasecmp($scorecard->employee_name, (string) $user->name) === 0;

                if (!$isOwner || !in_array($scorecard->status, ['published', 'approved'], true)) {
                    abort(403, 'You are not authorized to view this KPI scorecard.');
                }
            }
        }

        $pdf = Pdf::loadView('kpi.scorecard-pdf', [
            'scorecard' => $scorecard,
        ])->setPaper('a4', 'portrait');

        $slug = preg_replace('/[^a-zA-Z0-9_-]/', '_', $scorecard->employee_name);
        $fileName = "KPI_Score_Sheet_{$slug}_{$scorecard->review_month}.pdf";

        if ($request->boolean('download')) {
            return $pdf->download($fileName);
        }

        return $pdf->stream($fileName);
    }

    private function validateTemplate(Request $request): array
    {
        $validated = $request->validate([
            'name'                            => ['required', 'string', 'max:150'],
            'job_title'                       => ['nullable', 'string', 'max:150'],
            'department'                      => ['nullable', 'string', 'max:120'],
            'description'                     => ['nullable', 'string', 'max:1000'],
            'items'                           => ['required', 'array', 'min:1'],
            'items.*.kpi'                     => ['required', 'string', 'max:500'],
            'items.*.weight'                  => ['required', 'numeric', 'min:0', 'max:1'],
            'items.*.target'                  => ['required', 'numeric', 'min:0'],
            'items.*.target_type'             => ['nullable', 'in:percent,number'],
            'items.*.comments'                => ['nullable', 'string', 'max:1000'],
            'has_commission_tracker'          => ['boolean'],
            'commission_targets'              => ['nullable', 'array'],
            'commission_targets.*.service_type'    => ['required_with:commission_targets', 'string', 'max:120'],
            'commission_targets.*.monthly_target'  => ['required_with:commission_targets', 'numeric', 'min:0'],
            'commission_targets.*.commission_rate' => ['required_with:commission_targets', 'numeric', 'min:0', 'max:1'],
            'instructions'                    => ['nullable', 'array'],
            'is_active'                       => ['boolean'],
        ]);

        return $validated;
    }

    private function validateAndComputeScorecard(Request $request): array
    {
        $validated = $request->validate([
            'kpi_template_id'                 => ['nullable', 'integer'],
            'staff_id'                        => ['required', 'string', 'max:64'],
            'employee_name'                   => ['required', 'string', 'max:150'],
            'job_title'                       => ['nullable', 'string', 'max:150'],
            'department'                      => ['nullable', 'string', 'max:120'],
            'supervisor'                      => ['nullable', 'string', 'max:150'],
            'review_month'                    => ['required', 'string', 'max:20'],
            'review_date_range'               => ['nullable', 'string', 'max:120'],
            'status'                          => ['required', 'in:draft,published,approved'],
            'items'                           => ['required', 'array', 'min:1'],
            'items.*.kpi'                     => ['required', 'string', 'max:500'],
            'items.*.weight'                  => ['required', 'numeric', 'min:0', 'max:1'],
            'items.*.target'                  => ['required', 'numeric', 'min:0'],
            'items.*.target_type'             => ['nullable', 'in:percent,number'],
            'items.*.actual'                  => ['nullable', 'numeric', 'min:0'],
            'items.*.comments'                => ['nullable', 'string', 'max:1000'],
            'has_commission_tracker'          => ['boolean'],
            'commission_targets'              => ['nullable', 'array'],
            'agreement_register'              => ['nullable', 'array'],
            'notes'                           => ['nullable', 'string', 'max:2000'],
        ]);

        $computedItems = [];
        $totalWeight = 0.0;
        $totalScore = 0.0;

        foreach ($validated['items'] as $item) {
            $weight = (float) $item['weight'];
            $target = (float) $item['target'];
            $hasActual = isset($item['actual']) && $item['actual'] !== '' && $item['actual'] !== null;
            $actual = $hasActual ? (float) $item['actual'] : null;

            $achievement = ($hasActual && $target > 0) ? min(1.0, $actual / $target) : 0.0;
            $weightedScore = $achievement * $weight;

            $totalWeight += $weight;
            $totalScore += $weightedScore;

            $computedItems[] = [
                'kpi'            => $item['kpi'],
                'weight'         => round($weight, 4),
                'target'         => round($target, 4),
                'target_type'    => $item['target_type'] ?? 'percent',
                'actual'         => $actual,
                'achievement'    => round($achievement, 4),
                'weighted_score' => round($weightedScore, 4),
                'comments'       => $item['comments'] ?? '',
            ];
        }

        $hasComm = (bool) ($validated['has_commission_tracker'] ?? false);
        $computedAgreements = [];
        $totalCommDue = 0.0;

        if ($hasComm) {
            foreach ($validated['agreement_register'] ?? [] as $ag) {
                $signed = ($ag['signed'] ?? 'No') === 'Yes' ? 'Yes' : 'No';
                $invoiced = ($ag['invoiced'] ?? 'No') === 'Yes' ? 'Yes' : 'No';
                $paid = ($ag['paid'] ?? 'No') === 'Yes' ? 'Yes' : 'No';
                $fee = (float) ($ag['management_fee'] ?? 0);
                $rate = (float) ($ag['commission_rate'] ?? 0.25);

                $due = ($signed === 'Yes' && $invoiced === 'Yes' && $paid === 'Yes')
                    ? round($fee * $rate, 2)
                    : 0.0;

                $totalCommDue += $due;
                $computedAgreements[] = [
                    'service_type'    => $ag['service_type'] ?? '',
                    'new_client'      => $ag['new_client'] ?? '',
                    'signed'          => $signed,
                    'invoiced'        => $invoiced,
                    'paid'            => $paid,
                    'management_fee'  => round($fee, 2),
                    'commission_rate' => round($rate, 4),
                    'commission_due'  => $due,
                ];
            }
        }

        return [
            'kpi_template_id'        => $validated['kpi_template_id'] ?? null,
            'staff_id'               => $validated['staff_id'],
            'employee_name'          => $validated['employee_name'],
            'job_title'              => $validated['job_title'] ?? '',
            'department'             => $validated['department'] ?? '',
            'supervisor'             => $validated['supervisor'] ?? '',
            'review_month'           => $validated['review_month'],
            'review_date_range'      => $validated['review_date_range'] ?? '',
            'status'                 => $validated['status'],
            'items'                  => $computedItems,
            'total_weight'           => round($totalWeight, 4),
            'total_score'            => round($totalScore, 4),
            'rating'                 => KpiScorecard::ratingForScore($totalScore),
            'has_commission_tracker' => $hasComm,
            'commission_targets'     => $hasComm ? ($validated['commission_targets'] ?? []) : [],
            'agreement_register'     => $computedAgreements,
            'total_commission_due'   => round($totalCommDue, 2),
            'notes'                  => $validated['notes'] ?? '',
        ];
    }
}
