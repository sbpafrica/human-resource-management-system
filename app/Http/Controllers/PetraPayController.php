<?php
namespace App\Http\Controllers;

use App\Services\Export\SpreadsheetExporter;

use App\Models\PayrollColumn;
use App\Models\Petra;
use App\Models\TranssionPay;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class PetraPayController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'month' => ['nullable', 'date_format:Y-m', 'after_or_equal:2020-01'],
        ]);

        $month = $request->input('month', now()->format('Y-m'));
        Log::info("PetraPay Index: Received month: {$month}");

        $date = Carbon::createFromFormat('Y-m', $month);
        $tableName = 'transsion' . strtolower($date->format('F')) . $date->format('y');
        Log::info("PetraPay Index: Generated table name: {$tableName}");

        if (!DB::getSchemaBuilder()->hasTable($tableName)) {
            Log::warning("PetraPay Index: Table {$tableName} does not exist");
            return Inertia::render('PetraPay/Index', [
                'records' => new \Illuminate\Pagination\LengthAwarePaginator([], 0, 10),
                'selectedMonth' => $month,
                'formattedMonth' => $date->format('F Y'),
                'totalRecords' => 0,
                'searchCount' => null,
                'flash' => [
                    'error' => "No data available for {$date->format('F Y')}.",
                ],
            ]);
        }

        $query = DB::table($tableName . ' as tp')
            ->leftJoin('petraorg as p', 'tp.staffida', '=', 'p.staffid')
            ->select(
                'tp.staffida as staff_id',
                DB::raw('COALESCE(p.shop, "TRANSSION") as shop'),
                DB::raw('COALESCE(p.lastname, tp.name) as lastname'),
                DB::raw('COALESCE(p.firstname, "") as firstname'),
                DB::raw('COALESCE(p.othername, "") as othername'),
                DB::raw('COALESCE(p.ssnit1a, "") as petra_id'),
                DB::raw('COALESCE(p.national, "") as ghana_card'),
                'tp.basic',
                DB::raw('ROUND(tp.basic * 0.05, 2) as petra_amount')
            );

        // Apply search
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('tp.staffida', 'like', "%{$search}%")
                  ->orWhere('p.lastname', 'like', "%{$search}%")
                  ->orWhere('p.firstname', 'like', "%{$search}%")
                  ->orWhere('p.othername', 'like', "%{$search}%")
                  ->orWhere('p.ssnit1a', 'like', "%{$search}%")
                  ->orWhere('p.national', 'like', "%{$search}%");
            });
        }

        // Apply sorting
        $sort = $request->input('sort', 'staff_id');
        $order = $request->input('order', 'asc');
        Log::info("PetraPay Index: Sorting by {$sort} {$order}");
        $sortColumn = match($sort) {
            'staff_id' => 'tp.staffida',
            'shop' => 'p.shop',
            'lastname' => 'p.lastname',
            'firstname' => 'p.firstname',
            'othername' => 'p.othername',
            'petra_id' => 'p.ssnit1a',
            'ghana_card' => 'p.national',
            'basic' => 'tp.basic',
            'petra_amount' => 'petra_amount',
            default => 'tp.staffida',
        };

        // Use ISNULL to push NULLs to the end for MariaDB compatibility
        $query->orderByRaw("ISNULL({$sortColumn}), {$sortColumn} {$order}");

        // Paginate results
        $perPage = 10;
        $records = $query->paginate($perPage)->appends([
            'month' => $month,
            'search' => $search,
            'sort' => $sort,
            'order' => $order,
        ]);

        // Get total records and search count
        $totalRecords = DB::table($tableName)->count();
        $searchCount = $search ? $query->count() : null;

        Log::info("PetraPay Index: Retrieved records", ['count' => $records->total(), 'sample' => $records->items()[0] ?? null]);

        return Inertia::render('PetraPay/Index', [
            'records' => $records,
            'selectedMonth' => $month,
            'formattedMonth' => $date->format('F Y'),
            'totalRecords' => $totalRecords,
            'searchCount' => $searchCount,
            'flash' => [
                'success' => session('success'),
                'error' => session('error'),
            ],
        ]);
    }

    public function export(Request $request)
    {
        try {
            $request->validate([
                'month' => ['required', 'date_format:Y-m', 'after_or_equal:2020-01'],
            ]);

            $month = $request->input('month');
            $date = Carbon::createFromFormat('Y-m', $month);
            $tableName = 'transsion' . strtolower($date->format('F')) . $date->format('y');
            Log::info("PetraPay Export: Generated table name: {$tableName}");

            if (!DB::getSchemaBuilder()->hasTable($tableName)) {
                Log::warning("PetraPay Export: Table {$tableName} does not exist");
                return response()->json(['error' => "No data available for {$date->format('F Y')}"], 404);
            }

            $query = DB::table($tableName . ' as tp')
                ->leftJoin('petraorg as p', 'tp.staffida', '=', 'p.staffid')
                ->select(
                    'tp.staffida as staff_id',
                    DB::raw('COALESCE(p.shop, "TRANSSION") as shop'),
                    DB::raw('COALESCE(p.lastname, tp.name) as lastname'),
                    DB::raw('COALESCE(p.firstname, "") as firstname'),
                    DB::raw('COALESCE(p.othername, "") as othername'),
                    DB::raw('COALESCE(p.ssnit1a, "") as petra_id'),
                    DB::raw('COALESCE(p.national, "") as ghana_card'),
                    'tp.basic',
                    DB::raw('ROUND(tp.basic * 0.05, 2) as petra_amount')
                );

            // Apply search
            if ($search = $request->input('search')) {
                $query->where(function ($q) use ($search) {
                    $q->where('tp.staffida', 'like', "%{$search}%")
                      ->orWhere('p.lastname', 'like', "%{$search}%")
                      ->orWhere('p.firstname', 'like', "%{$search}%")
                      ->orWhere('p.othername', 'like', "%{$search}%")
                      ->orWhere('p.ssnit1a', 'like', "%{$search}%")
                      ->orWhere('p.national', 'like', "%{$search}%");
                });
            }

            // Apply sorting
            $sort = $request->input('sort', 'staff_id');
            $order = $request->input('order', 'asc');
            Log::info("PetraPay Export: Sorting by {$sort} {$order}");
            $sortColumn = match($sort) {
                'staff_id' => 'tp.staffida',
                'shop' => 'p.shop',
                'lastname' => 'p.lastname',
                'firstname' => 'p.firstname',
                'othername' => 'p.othername',
                'petra_id' => 'p.ssnit1a',
                'ghana_card' => 'p.national',
                'basic' => 'tp.basic',
                'petra_amount' => 'petra_amount',
                default => 'tp.staffida',
            };

            // Use ISNULL to push NULLs to the end for MariaDB compatibility
            $query->orderByRaw("ISNULL({$sortColumn}), {$sortColumn} {$order}");

            $records = $query->get()->map(function ($record) {
                return [
                    'staff_id' => $record->staff_id,
                    'shop' => $record->shop,
                    'lastname' => $record->lastname,
                    'firstname' => $record->firstname,
                    'othername' => $record->othername,
                    'petra_id' => $record->petra_id,
                    'ghana_card' => $record->ghana_card,
                    'basic' => $record->basic !== null ? (float) $record->basic : null,
                    'petra_amount' => $record->petra_amount !== null ? (float) $record->petra_amount : null,
                ];
            });

            Log::info("PetraPay Export: Retrieved records", ['count' => count($records), 'sample' => $records->first()]);

            $filename = "PetraPay_" . ($month ?? 'export') . ".xlsx";
            return SpreadsheetExporter::exportPetra($records, $filename);
        } catch (\Exception $e) {
            Log::error("PetraPay Export failed", ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            return response()->json(['error' => 'Failed to export data: ' . $e->getMessage()], 500);
        }
    }

    private function resolveClientTable(string $clientDbname, string $month): ?string
    {
        $date = Carbon::createFromFormat('Y-m', $month);
        $fullMonth = strtolower($date->format('F'));
        $shortMonth = strtolower($date->format('M'));
        $yy = $date->format('y');

        $prefixes = PayrollColumn::getTablePrefixesForClient($clientDbname);
        $clean = preg_replace('/[^a-z0-9]/', '', strtolower($clientDbname));
        if ($clean !== '' && !in_array($clean, $prefixes, true)) {
            $prefixes[] = $clean;
        }

        foreach ($prefixes as $pfx) {
            foreach ([
                "{$pfx}{$fullMonth}{$yy}",
                "{$pfx}{$fullMonth}{$yy}pay",
                "{$pfx}_{$fullMonth}{$yy}",
                "{$pfx}_{$fullMonth}{$yy}pay",
                "{$pfx}{$shortMonth}{$yy}",
                "{$pfx}{$shortMonth}{$yy}pay",
                "{$pfx}sept{$yy}",
                "{$pfx}sept{$yy}pay",
            ] as $cand) {
                if (Schema::hasTable($cand)) {
                    return $cand;
                }
            }
        }

        return null;
    }

    private function detectColumn(string $tableName, array $candidates, ?string $default = null): ?string
    {
        $cols = Schema::getColumnListing($tableName);
        $lowerMap = [];
        foreach ($cols as $col) {
            $lowerMap[strtolower($col)] = $col;
        }
        foreach ($candidates as $cand) {
            $k = strtolower($cand);
            if (isset($lowerMap[$k])) {
                return $lowerMap[$k];
            }
        }
        return $default;
    }

    private function buildDynamicPetraQuery(Request $request, object $client, string $tableName): array
    {
        $staffIdCol = $this->detectColumn($tableName, ['staffida', 'staffid', 'staff_id', 'employ', 'employid', 'emp_id', 'employee_id', 'id'], 'staffida');
        $nameCol    = $this->detectColumn($tableName, ['name', 'empoyeename', 'employeename', 'fullname', 'full_name', 'employee_name', 'name1', 'names'], 'name');
        $basicCol   = $this->detectColumn($tableName, ['basic_salary_earned', 'basicentitlement', 'basic_earned', 'basicsalary_ghc', 'basic_salary', 'basic', 'base_salary', 'salary']);
        $petraCol   = $this->detectColumn($tableName, ['petra', 'petra_5_percent', 'petra_5', 'petrafund', 'tier2', 'tier_2']);
        $shopCol    = $this->detectColumn($tableName, ['shop', 'shopname', 'department', 'workplace', 'location', 'dept']);
        $ghCardCol  = $this->detectColumn($tableName, ['gh_card', 'ghcard', 'ghana_card', 'gh_card_number']);

        $clientLabel = $client->short_name ?? $client->client_name ?? 'Client';
        $escapedLabel = str_replace("'", "''", $clientLabel);

        $shopExpr   = $shopCol ? "COALESCE(NULLIF(TRIM(p.shop), ''), NULLIF(TRIM(tp.`{$shopCol}`), ''), '{$escapedLabel}')" : "COALESCE(NULLIF(TRIM(p.shop), ''), '{$escapedLabel}')";
        $nameExpr   = $nameCol ? "COALESCE(NULLIF(TRIM(p.lastname), ''), tp.`{$nameCol}`)" : "COALESCE(p.lastname, '')";
        $ghCardExpr = $ghCardCol ? "COALESCE(NULLIF(TRIM(p.national), ''), tp.`{$ghCardCol}`, '')" : "COALESCE(p.national, '')";
        $basicExpr  = $basicCol ? "COALESCE(tp.`{$basicCol}`, 0)" : "0";
        $petraExpr  = $petraCol
            ? "CASE WHEN COALESCE(tp.`{$petraCol}`, 0) > 0 THEN ROUND(tp.`{$petraCol}`, 2) ELSE ROUND({$basicExpr} * 0.05, 2) END"
            : "ROUND({$basicExpr} * 0.05, 2)";

        $query = DB::table("{$tableName} as tp")
            ->leftJoin('petraorg as p', "tp.{$staffIdCol}", '=', 'p.staffid')
            ->select(
                "tp.{$staffIdCol} as staff_id",
                DB::raw("{$shopExpr} as shop"),
                DB::raw("{$nameExpr} as lastname"),
                DB::raw('COALESCE(p.firstname, "") as firstname'),
                DB::raw('COALESCE(p.othername, "") as othername'),
                DB::raw('COALESCE(p.ssnit1a, "") as petra_id'),
                DB::raw("{$ghCardExpr} as ghana_card"),
                DB::raw("{$basicExpr} as basic"),
                DB::raw("{$petraExpr} as petra_amount")
            );

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search, $staffIdCol, $nameCol) {
                $q->where("tp.{$staffIdCol}", 'like', "%{$search}%")
                  ->orWhere('p.lastname', 'like', "%{$search}%")
                  ->orWhere('p.firstname', 'like', "%{$search}%")
                  ->orWhere('p.othername', 'like', "%{$search}%")
                  ->orWhere('p.ssnit1a', 'like', "%{$search}%")
                  ->orWhere('p.national', 'like', "%{$search}%");
                if ($nameCol) {
                    $q->orWhere("tp.{$nameCol}", 'like', "%{$search}%");
                }
            });
        }

        $sort = $request->input('sort', 'staff_id');
        $order = strtolower($request->input('order', 'asc')) === 'desc' ? 'desc' : 'asc';
        $sortColumn = match ($sort) {
            'staff_id'     => "tp.`{$staffIdCol}`",
            'shop'         => $shopExpr,
            'lastname'     => $nameExpr,
            'firstname'    => 'p.firstname',
            'othername'    => 'p.othername',
            'petra_id'     => 'p.ssnit1a',
            'ghana_card'   => $ghCardExpr,
            'basic'        => $basicExpr,
            'petra_amount' => $petraExpr,
            default        => "tp.`{$staffIdCol}`",
        };

        $query->orderByRaw("ISNULL({$sortColumn}), {$sortColumn} {$order}");

        return [$query, $staffIdCol];
    }

    private function findDynamicClient(string $client_dbname): object
    {
        $hyphenSlug = str_replace('_', '-', $client_dbname);
        return DB::table('client')
            ->where('client_dbname', $client_dbname)
            ->orWhere('slug', $client_dbname)
            ->orWhere('slug', $hyphenSlug)
            ->firstOrFail();
    }

    public function showClient(Request $request, string $client_dbname)
    {
        $request->validate([
            'month' => ['nullable', 'date_format:Y-m', 'after_or_equal:2020-01'],
        ]);

        $client = $this->findDynamicClient($client_dbname);

        $month = $request->input('month', now()->format('Y-m'));
        $date = Carbon::createFromFormat('Y-m', $month);
        $formattedMonth = $date->format('F Y');
        $tableName = $this->resolveClientTable($client->client_dbname, $month);

        if (!$tableName) {
            return Inertia::render('PetraPay/Client', [
                'client'         => $client,
                'routeSlug'      => $client_dbname,
                'records'        => new \Illuminate\Pagination\LengthAwarePaginator([], 0, 15),
                'selectedMonth'  => $month,
                'formattedMonth' => $formattedMonth,
                'totalRecords'   => 0,
                'searchCount'    => null,
                'flash'          => ['error' => "No data available for {$formattedMonth}."],
            ]);
        }

        [$query] = $this->buildDynamicPetraQuery($request, $client, $tableName);

        $records = $query->paginate(15)->appends($request->query());
        $totalRecords = DB::table($tableName)->count();
        $searchCount = $request->filled('search') ? $records->total() : null;

        return Inertia::render('PetraPay/Client', [
            'client'         => $client,
            'routeSlug'      => $client_dbname,
            'records'        => $records,
            'selectedMonth'  => $month,
            'formattedMonth' => $formattedMonth,
            'totalRecords'   => $totalRecords,
            'searchCount'    => $searchCount,
            'flash'          => [
                'success' => session('success'),
                'error'   => session('error'),
            ],
        ]);
    }

    public function exportClient(Request $request, string $client_dbname)
    {
        try {
            $request->validate([
                'month' => ['required', 'date_format:Y-m', 'after_or_equal:2020-01'],
            ]);

            $client = $this->findDynamicClient($client_dbname);

            $month = $request->input('month');
            $date = Carbon::createFromFormat('Y-m', $month);
            $tableName = $this->resolveClientTable($client->client_dbname, $month);

            if (!$tableName) {
                return response()->json(['error' => "No data available for {$date->format('F Y')}"], 404);
            }

            [$query] = $this->buildDynamicPetraQuery($request, $client, $tableName);

            $records = $query->get()->map(function ($record) {
                return [
                    'staff_id'     => $record->staff_id,
                    'shop'         => $record->shop,
                    'lastname'     => $record->lastname,
                    'firstname'    => $record->firstname,
                    'othername'    => $record->othername,
                    'petra_id'     => $record->petra_id,
                    'ghana_card'   => $record->ghana_card,
                    'basic'        => $record->basic !== null ? (float) $record->basic : null,
                    'petra_amount' => $record->petra_amount !== null ? (float) $record->petra_amount : null,
                ];
            });

            $safeName = preg_replace('/[^A-Za-z0-9_-]/', '_', $client->short_name ?? $client->client_dbname);
            $filename = "{$safeName}_PETRA_{$month}.xlsx";
            return SpreadsheetExporter::exportPetra($records, $filename);
        } catch (\Exception $e) {
            Log::error("Dynamic PetraPay Export failed", ['client' => $client_dbname, 'error' => $e->getMessage()]);
            return response()->json(['error' => 'Failed to export data: ' . $e->getMessage()], 500);
        }
    }
}
