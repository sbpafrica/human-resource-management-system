<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class TranssionBfaHrAuditController extends Controller
{
    private const COMPANY_ALIASES = ['Transsion BFA', 'Transburkina', 'transburkina', 'transsion-bfa', 'tbfa'];

    private function authorizeBfa(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && ($user->is_super_admin || $user->can('view transsion bfa')), 403);
    }

    public function index(Request $request)
    {
        $this->authorizeBfa($request);
        $search = trim((string) $request->input('search', ''));
        $missingOnly = $request->boolean('missing_only');

        // Audit the newest imported BFA payroll month, whose table name is
        // transburkina{month}{yy}. Table and column names come from schema
        // metadata, so they are validated before being used in a query.
        $payrollTable = collect(Schema::getTableListing())
            ->filter(fn ($table) => preg_match('/^transburkina[a-z]+\d{2}$/i', $table))
            ->sortByDesc(function ($table) {
                preg_match('/^transburkina([a-z]+)(\d{2})$/i', $table, $matches);
                $month = array_search(strtolower(substr($matches[1], 0, 3)), ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'], true);
                return sprintf('%04d-%02d', 2000 + (int) $matches[2], $month === false ? 0 : $month + 1);
            })->first();
        $payrollStaffColumn = null;
        if ($payrollTable) {
            $payrollColumns = Schema::getColumnListing($payrollTable);
            foreach (['staffid', 'staffida', 'staff_id', 'employ', 'id'] as $candidate) {
                if (in_array($candidate, $payrollColumns, true)) {
                    $payrollStaffColumn = $candidate;
                    break;
                }
            }
        }

        $query = DB::table('newemployeedata as e')
            ->where(function ($company) {
                $company->whereIn('e.company', self::COMPANY_ALIASES)
                    ->orWhere('e.company', 'like', '%Transsion BFA%')
                    ->orWhere('e.company', 'like', '%Transburkina%')
                    ->orWhere('e.shop', 'like', '%Transsion BFA%')
                    ->orWhere('e.shop', 'like', '%Transburkina%');
            })
            ->select([
                'e.staffid as staff_id',
                'e.employeename as name',
                'e.company',
                'e.shop',
                'e.position',
                'e.startdate',
                'e.email',
                'e.phone1',
                'e.phone2',
            ]);

        if (Schema::hasTable('employeecontact')) {
            $query->selectSub(DB::table('employeecontact as ec')
                ->select('ec.phone')->whereColumn('ec.staffid', 'e.staffid')->limit(1), 'contact_phone');
        }
        if (Schema::hasTable('employeepin')) {
            $query->selectSub(DB::table('employeepin as ep')
                ->select('ep.pincode')->where(function ($pin) {
                    $pin->whereColumn('ep.staff_id', 'e.staffid')->orWhereColumn('ep.id', 'e.staffid');
                })->where(function ($client) {
                    $client->whereIn('ep.client', self::COMPANY_ALIASES)
                        ->orWhere('ep.client', 'like', '%Transsion BFA%')
                        ->orWhere('ep.client', 'like', '%Transburkina%');
                })->limit(1), 'pincode');
        }
        if (Schema::hasTable('transsion_bfa_national_ids')) {
            $query->selectSub(DB::table('transsion_bfa_national_ids as nid')
                ->select('nid.national_id')->whereColumn('nid.staffid', 'e.staffid')->limit(1), 'national_id');
        }
        if (Schema::hasTable('contractmelcomemp')) {
            $query->selectSub(DB::table('contractmelcomemp as ct')
                ->select('ct.enddate')->whereColumn('ct.id', 'e.staffid')
                ->where(function ($client) {
                    $client->where('ct.client', 'like', '%Transsion BFA%')
                        ->orWhere('ct.client', 'like', '%Transburkina%')
                        ->orWhere('ct.client', 'like', '%TBFA%');
                })->limit(1), 'contract_end_date');
        }
        if ($payrollTable && $payrollStaffColumn) {
            $query->selectSub(DB::table($payrollTable)
                ->select($payrollStaffColumn)
                ->whereColumn($payrollStaffColumn, 'e.staffid')
                ->limit(1), 'payroll_staff_id');
        }

        if ($search !== '') {
            $query->where(function ($filter) use ($search) {
                $filter->where('e.staffid', 'like', "%{$search}%")
                    ->orWhere('e.employeename', 'like', "%{$search}%")
                    ->orWhere('e.shop', 'like', "%{$search}%");
            });
        }

        if ($missingOnly) {
            $query->where(function ($missing) {
                $missing->whereNull('e.startdate')->orWhere('e.startdate', '')
                    ->orWhereNull('e.email')->orWhere('e.email', '')
                    ->orWhereNull('e.phone1')->orWhere('e.phone1', '')
                    ->orWhereNull('e.phone2')->orWhere('e.phone2', '');
                if (Schema::hasTable('employeecontact')) {
                    $missing->orWhereNotExists(function ($contact) {
                        $contact->selectRaw('1')->from('employeecontact as ec')
                            ->whereColumn('ec.staffid', 'e.staffid')
                            ->whereNotNull('ec.phone')->where('ec.phone', '!=', '');
                    });
                }
                if (Schema::hasTable('employeepin')) {
                    $missing->orWhereNotExists(function ($pin) {
                        $pin->selectRaw('1')->from('employeepin as ep')
                            ->where(function ($staff) {
                                $staff->whereColumn('ep.staff_id', 'e.staffid')->orWhereColumn('ep.id', 'e.staffid');
                            })
                            ->where(function ($client) {
                                $client->whereIn('ep.client', self::COMPANY_ALIASES)
                                    ->orWhere('ep.client', 'like', '%Transsion BFA%')
                                    ->orWhere('ep.client', 'like', '%Transburkina%');
                            });
                    });
                }
                if (Schema::hasTable('transsion_bfa_national_ids')) {
                    $missing->orWhereNotExists(function ($nationalId) {
                        $nationalId->selectRaw('1')->from('transsion_bfa_national_ids as nid')
                            ->whereColumn('nid.staffid', 'e.staffid')
                            ->whereNotNull('nid.national_id')->where('nid.national_id', '!=', '');
                    });
                }
                if (Schema::hasTable('contractmelcomemp')) {
                    $missing->orWhereNotExists(function ($contract) {
                        $contract->selectRaw('1')->from('contractmelcomemp as ct')
                            ->whereColumn('ct.id', 'e.staffid')
                            ->where(function ($client) {
                                $client->where('ct.client', 'like', '%Transsion BFA%')
                                    ->orWhere('ct.client', 'like', '%Transburkina%')
                                    ->orWhere('ct.client', 'like', '%TBFA%');
                            });
                    });
                }
                if ($payrollTable && $payrollStaffColumn) {
                    $missing->orWhereNotExists(function ($payroll) use ($payrollTable, $payrollStaffColumn) {
                        $payroll->selectRaw('1')->from($payrollTable)
                            ->whereColumn($payrollStaffColumn, 'e.staffid');
                    });
                }
            });
        }

        $records = $query->orderBy('e.employeename')->paginate(25)->withQueryString();
        $records->getCollection()->transform(function ($record) {
            $record->has_contact = !empty($record->contact_phone) || !empty($record->phone1) || !empty($record->phone2);
            $record->has_pin = !empty($record->pincode);
            $record->has_national_id = !empty($record->national_id);
            $record->has_contract = !empty($record->contract_end_date);
            $record->has_payroll = !empty($record->payroll_staff_id);
            return $record;
        });

        return Inertia::render('TranssionBfa/HrAudit/Index', [
            'records' => $records,
            'filters' => ['search' => $search, 'missing_only' => $missingOnly],
            'payrollMonth' => $payrollTable ? substr($payrollTable, strlen('transburkina')) : null,
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
        ]);
    }
}
