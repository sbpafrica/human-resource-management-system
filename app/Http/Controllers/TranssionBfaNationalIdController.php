<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class TranssionBfaNationalIdController extends Controller
{
    private const COMPANY_ALIASES = ['Transsion BFA', 'Transburkina', 'transburkina', 'transsion-bfa'];

    private function authorizeBfa(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && ($user->is_super_admin || $user->can('view transsion bfa')), 403);

        if (!$user->is_super_admin && DB::table('user_client')->where('user_id', $user->id)->exists()) {
            $hasBfaClient = DB::table('client')
                ->join('user_client', 'client.id', '=', 'user_client.client_id')
                ->where('user_client.user_id', $user->id)
                ->where('client.is_active', 1)
                ->where(function ($query) {
                    $query->where('client.client_name', 'like', '%Transsion BFA%')
                        ->orWhere('client.client_name', 'like', '%Transburkina%')
                        ->orWhere('client.client_dbname', 'like', '%transburkina%')
                        ->orWhere('client.short_name', 'like', '%TBFA%');
                })
                ->exists();
            abort_unless($hasBfaClient, 403);
        }
    }

    public function index(Request $request)
    {
        $this->authorizeBfa($request);
        $search = trim((string) $request->input('search', ''));

        $query = DB::table('newemployeedata as e')
            ->leftJoin('transsion_bfa_national_ids as n', 'n.staffid', '=', 'e.staffid')
            ->whereIn('e.company', self::COMPANY_ALIASES)
            ->select('e.staffid as staff_id', 'e.employeename as name', 'e.company', 'e.shop', 'n.national_id');

        if ($search !== '') {
            $query->where(function ($filter) use ($search) {
                $filter->where('e.staffid', 'like', "%{$search}%")
                    ->orWhere('e.employeename', 'like', "%{$search}%")
                    ->orWhere('n.national_id', 'like', "%{$search}%");
            });
        }

        $records = $query->orderBy('e.employeename')->paginate(25)->withQueryString();

        return Inertia::render('TranssionBfa/NationalId/Index', [
            'records' => $records,
            'search' => $search,
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
        ]);
    }

    public function update(Request $request)
    {
        $this->authorizeBfa($request);
        $data = $request->validate([
            'staff_id' => ['required', 'string', 'max:50'],
            'national_id' => ['nullable', 'string', 'max:100'],
        ]);

        $employee = DB::table('newemployeedata')
            ->where('staffid', $data['staff_id'])
            ->whereIn('company', self::COMPANY_ALIASES)
            ->first();
        abort_unless($employee, 404);

        $nationalId = trim((string) ($data['national_id'] ?? '')) ?: null;
        $existing = DB::table('transsion_bfa_national_ids')->where('staffid', $data['staff_id'])->exists();
        if ($existing) {
            DB::table('transsion_bfa_national_ids')->where('staffid', $data['staff_id'])->update([
                'national_id' => $nationalId,
                'updated_at' => now(),
            ]);
        } else {
            DB::table('transsion_bfa_national_ids')->insert([
                'staffid' => $data['staff_id'],
                'national_id' => $nationalId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return back()->with('success', 'National ID saved for ' . $data['staff_id'] . '.');
    }
}
