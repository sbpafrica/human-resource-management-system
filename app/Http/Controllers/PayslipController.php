<?php

namespace App\Http\Controllers;

use App\Models\Client;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;
use Barryvdh\DomPDF\Facade\Pdf;
use ZipArchive;

class PayslipController extends Controller
{
    public function generalIndex(Request $request)
    {
        $user = $request->user();
        $clients = $user->is_super_admin
            ? Client::where('is_active', 1)->orderBy('display_order')->orderBy('client_name')->get()
            : $user->clients()->where('is_active', 1)->orderBy('display_order')->orderBy('client_name')->get();

        if ($clients->isEmpty()) {
            return redirect()->route('dashboard')->with('error', 'No active clients found.');
        }

        $firstClient = $clients->first();
        $routeSlug = $this->getRouteSlug($firstClient);

        return redirect()->route('payslips.index', ['client' => $routeSlug]);
    }

    private function getRouteSlug(Client $client): string
    {
        $map = [
            'good-ease-technology-gh-ltd'        => 'transsion',
            'unitycorp-technology-limited'       => 'tecno',
            'unitycorp'                          => 'tecno',
            'transsnet-ltd'                      => 'transsnet',
            'melcom'                             => 'melcom',
            'melcom-drivers'                     => 'driver',
            'century'                            => 'century',
            'nyonkopa-cocoa-buying-ltd'          => 'nyonkopa',
            'jay-kay'                            => 'jaykay',
            'pz-cussons-ghana-ltd'               => 'pz',
            'twellium-industrial-company-ghana'  => 'twellium',
            'twellium-industrial-company-accra'  => 'twelliumaccra',
            'shefer-plastics-ltd'                => 'shefer',
            'fon-packaging'                      => 'fon',
            'a2-group-of-companies-a2-feed'      => 'a2feed',
            'a2-soya'                            => 'a2soya',
            'ofi-bean-warehouse'                 => 'ofibwh',
            'ofi-offloads'                       => 'ofioffload',
            'ofi-hygiene-external'               => 'ofiexternal',
            'ofi-hygiene'                        => 'ofihygiene',
            'ofi-tempering'                      => 'ofitemp',
            'honda-manufacturing-gh-ltd'         => 'honda',
            'bunge'                              => 'bunge',
            'inhouse'                            => 'inhouse',
            'xiaomi-ghana'                       => 'xiaomi',
            'olam-food-ingredients'              => 'olamfood',
            'g-money-financial-services-limited' => 'gmoney',
            'avara-rc-limited'                   => 'avara',
            'transsion-bfa'                      => 'transsion-bfa',
            'civ-bunge'                          => 'civ',
            'togo-bunge'                         => 'togobunge',
            'benin-bunge'                        => 'beninbunge',
        ];

        return $map[$client->slug] ?? ($map[$client->client_dbname] ?? $client->slug);
    }

    private function getFormalSlug(string $routeSlug): string
    {
        $map = [
            'transsion'     => 'good-ease-technology-gh-ltd',
            'tecno'         => 'unitycorp-technology-limited',
            'transsiontec'  => 'unitycorp-technology-limited',
            'unitycorp'     => 'unitycorp-technology-limited',
            'transsnet'     => 'transsnet-ltd',
            'melcom'        => 'melcom',
            'driver'        => 'melcom-drivers',
            'drivers'       => 'melcom-drivers',
            'century'       => 'century',
            'nyonkopa'      => 'nyonkopa-cocoa-buying-ltd',
            'jaykay'        => 'jay-kay',
            'jkay'          => 'jay-kay',
            'pz'            => 'pz-cussons-ghana-ltd',
            'twellium'      => 'twellium-industrial-company-ghana',
            'twelliumaccra' => 'twellium-industrial-company-accra',
            'shefer'        => 'shefer-plastics-ltd',
            'fon'           => 'fon-packaging',
            'fonpackage'    => 'fon-packaging',
            'a2feed'        => 'a2-group-of-companies-a2-feed',
            'a2soya'        => 'a2-soya',
            'ofibwh'        => 'ofi-bean-warehouse',
            'ofioffload'    => 'ofi-offloads',
            'ofiexternal'   => 'ofi-hygiene-external',
            'ofihygiene'    => 'ofi-hygiene',
            'ofitemp'       => 'ofi-tempering',
            'honda'         => 'honda-manufacturing-gh-ltd',
            'bunge'         => 'bunge',
            'inhouse'       => 'inhouse',
            'xiaomi'        => 'xiaomi-ghana',
            'olamfood'      => 'olam-food-ingredients',
            'gmoney'        => 'g-money-financial-services-limited',
            'avara'         => 'avara-rc-limited',
            'transburkina'  => 'transsion-bfa',
            'transsionbfa'  => 'transsion-bfa',
            'tbfa'          => 'transsion-bfa',
            'civ'           => 'civ-bunge',
            'togobunge'     => 'togo-bunge',
            'togo'          => 'togo-bunge',
            'beninbunge'    => 'benin-bunge',
            'benin'         => 'benin-bunge',
        ];

        return $map[$routeSlug] ?? $routeSlug;
    }

    private function resolveClient(string $routeSlug)
    {
        $formalSlug = $this->getFormalSlug($routeSlug);

        // Explicit alias check for common DB names
        $aliases = [
            'tecno'        => 'transsiontec',
            'transsiontec' => 'transsiontec',
            'unitycorp'    => 'transsiontec',
            'transsnet'    => 'transsnet',
            'driver'       => 'driverssnit',
            'drivers'      => 'driverssnit',
            'century'      => 'centurypay',
            'jkay'         => 'jkay',
            'jaykay'       => 'jkay',
            'fon'          => 'fonpackage',
            'ofibwh'       => 'olambwh',
            'ofioffload'   => 'offload',
            'ofiexternal'  => 'hygieneexternal',
            'ofihygiene'   => 'olamhygiene',
            'ofitemp'      => 'olamtem',
            'bunge'        => 'bungegh',
            'tbfa'         => 'transburkina',
            'transburkina' => 'transburkina',
            'transsionbfa' => 'transburkina',
            'togo'         => 'togobunge',
            'togobunge'    => 'togobunge',
            'benin'        => 'bungebenin',
            'beninbunge'   => 'bungebenin',
        ];

        $targetDb = $aliases[strtolower($routeSlug)] ?? null;
        if ($targetDb) {
            $client = Client::where('is_active', 1)->where('client_dbname', $targetDb)->first();
            if ($client) {
                return $client;
            }
        }

        $client = Client::where('is_active', 1)
            ->where(function ($q) use ($routeSlug, $formalSlug) {
                $q->where('slug', $formalSlug)
                    ->orWhere('slug', $routeSlug)
                    ->orWhere('client_dbname', $routeSlug)
                    ->orWhere('short_name', $routeSlug)
                    ->orWhere('client_name', $routeSlug);
            })
            ->first();

        if ($client) {
            return $client;
        }

        // Fallback: search by database name match
        $client = Client::where('is_active', 1)
            ->where('client_dbname', 'like', "%{$routeSlug}%")
            ->first();

        if ($client) {
            return $client;
        }

        abort(404, "Client '{$routeSlug}' not found or inactive.");
    }

    private function getTableName($client, Carbon $date): string
    {
        $dbName = strtolower(trim((string)($client->client_dbname ?? '')));
        $slug = strtolower(trim((string)($client->slug ?? '')));
        $shortName = strtolower(trim((string)($client->short_name ?? '')));

        $baseAliases = match ($dbName) {
            'ofiexternal', 'hygieneexternal' => ['hygieneexternal', 'ofiexternal'],
            'ofibwh', 'olambwh', 'bwh'       => ['olambwh', 'ofibwh'],
            'ofitemp', 'olamtem'             => ['olamtem', 'ofitemp'],
            'nyonkopa'                       => ['nyonkopa'],
            'ofioffload', 'offload'          => ['offload', 'ofioffload'],
            'ofihygiene', 'olamhygiene', 'hygiene' => ['olamhygiene', 'hygiene', 'ofihygiene'],
            'fon', 'fonpackage'              => ['fonpackage', 'fon'],
            'century', 'centurypay'          => ['centurypay', 'century'],
            'tecno', 'transsiontec'          => ['transsiontec', 'tecno', 'unitycorp'],
            'transsion', 'goodease'          => ['transsion', 'goodease'],
            'driver', 'driverssnit', 'drivers' => ['driverssnit', 'driver', 'drivers', 'melcomdriver'],
            'jkay', 'jaykay'                 => ['jkay', 'jaykay'],
            'transburkina', 'transsionbfa'   => ['transburkina', 'transsionbfa', 'transsion-bfa'],
            'pz', 'pzcussons'                => ['pz', 'pzcussons'],
            'shefer', 'sheferplastics'       => ['shefer', 'sheferplastics'],
            'twelliumaccra'                  => ['twelliumaccra', 'twellium_accra', 'twelliumaccrabasic'],
            'civ', 'civbunge'                => ['civ', 'civbunge'],
            default                          => array_values(array_unique(array_filter([
                $dbName,
                str_replace(['-', '_', ' '], '', $dbName),
                $slug,
                str_replace(['-', '_', ' '], '', $slug),
                $shortName,
                str_replace(['-', '_', ' '], '', $shortName),
            ]))),
        };

        if (str_contains($dbName, 'jaykay') || str_contains($slug, 'jaykay') || str_contains($shortName, 'jay kay') || str_contains($dbName, 'jkay')) {
            $baseAliases = array_values(array_unique(array_merge(['jkay', 'jaykay'], $baseAliases)));
        }

        $fy = strtolower($date->format('Fy')); // e.g. september26
        $my = strtolower($date->format('My')); // e.g. sep26
        $fY = strtolower($date->format('FY')); // e.g. september2026
        $mY = strtolower($date->format('MY')); // e.g. sep2026
        $f  = strtolower($date->format('F'));  // e.g. september
        $m  = strtolower($date->format('M'));  // e.g. sep

        foreach ($baseAliases as $base) {
            $candidates = [
                "{$base}{$fy}pay",
                "{$base}{$my}pay",
                "{$base}{$fy}",
                "{$base}{$my}",
                "{$base}{$fY}",
                "{$base}{$mY}",
                "{$base}{$my}payslip",
                "{$base}{$fy}payslip",
                "{$base}{$m}payslip",
                "{$base}{$f}payslip",
                "{$base}_{$fy}",
                "{$base}_{$my}",
                "{$base}",
            ];

            foreach ($candidates as $candidate) {
                if (Schema::hasTable($candidate)) {
                    return $candidate;
                }
            }
        }

        // Dynamic database scan fallback: check all tables matching client base and month tokens
        try {
            $allTables = DB::select("SHOW TABLES");
            if (!empty($allTables)) {
                $firstProp = array_key_first((array)$allTables[0]);
                $tableList = array_map(fn($r) => strtolower((string)$r->$firstProp), $allTables);

                foreach ($baseAliases as $base) {
                    $cleanBase = strtolower(str_replace(['-', '_'], '', $base));
                    foreach ($tableList as $t) {
                        $cleanT = str_replace(['-', '_'], '', $t);
                        if (str_contains($cleanT, $cleanBase) && (str_contains($cleanT, $fy) || str_contains($cleanT, $my) || str_contains($cleanT, $f))) {
                            return $t;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning("[PAYSLIP-TABLE-DISCOVERY] Failed SHOW TABLES dynamic scan: " . $e->getMessage());
        }

        // Default fallback table name
        return $baseAliases[0] . $fy;
    }

    private function detectColumns(string $tableName, $client): array
    {
        if (!Schema::hasTable($tableName)) {
            return ['staffida', 'name'];
        }

        $columns = Schema::getColumnListing($tableName);
        $colMap = [];
        foreach ($columns as $col) {
            $colMap[strtolower($col)] = $col;
        }

        // Detect Staff ID field
        $staffIdCandidates = ['staffida', 'staffid', 'staff_id', 'employ', 'id', 'staff_number', 'employee_id', 'clock_in_id', 'sbpstaffid'];
        $staffIdCol = null;
        foreach ($staffIdCandidates as $candidate) {
            if (isset($colMap[$candidate])) {
                $staffIdCol = $colMap[$candidate];
                break;
            }
        }
        if (!$staffIdCol) {
            $staffIdCol = $columns[0] ?? 'staffida';
        }

        // Detect Name field
        $nameCandidates = ['name', 'names', 'empoyeename', 'employeename', 'employee_name', 'fullname', 'name1', 'full_name'];
        $nameCol = null;
        foreach ($nameCandidates as $candidate) {
            if (isset($colMap[$candidate])) {
                $nameCol = $colMap[$candidate];
                break;
            }
        }
        if (!$nameCol) {
            $nameCol = $staffIdCol;
        }

        return [$staffIdCol, $nameCol];
    }

    private function resolveOvertimeTable(string $tableName): ?string
    {
        if (str_starts_with($tableName, 'twelliumaccrabasic')) {
            $suffix = substr($tableName, strlen('twelliumaccrabasic'));
            foreach (["twelliumaccraovertime{$suffix}", "twelliumaccraover{$suffix}"] as $cand) {
                if (Schema::hasTable($cand)) return $cand;
            }
        }

        if (str_starts_with($tableName, 'twelliumbasic')) {
            $suffix = substr($tableName, strlen('twelliumbasic'));
            foreach (["twelliumovertime{$suffix}", "twelliumover{$suffix}"] as $cand) {
                if (Schema::hasTable($cand)) return $cand;
            }
        }

        if (str_starts_with($tableName, 'twelliumaccra')) {
            $suffix = substr($tableName, strlen('twelliumaccra'));
            if ($suffix !== '') {
                foreach (["twelliumaccraovertime{$suffix}", "twelliumaccraover{$suffix}"] as $cand) {
                    if (Schema::hasTable($cand)) return $cand;
                }
            }
        }

        return null;
    }

    private function getOvertimeJoinPair(string $baseTable, string $otTable, string $fallbackField): ?array
    {
        // 1. Identical column present in both tables
        $candidates = ['clock_in_id', 'ID', 'id', 'employ', 'staff_id', 'staffid', $fallbackField];
        foreach ($candidates as $col) {
            if (!empty($col) && Schema::hasColumn($baseTable, $col) && Schema::hasColumn($otTable, $col)) {
                return [$col, $col];
            }
        }

        // 2. Cross-column matching
        if (Schema::hasColumn($baseTable, 'clock_in_id') && Schema::hasColumn($otTable, 'ID')) {
            return ['clock_in_id', 'ID'];
        }
        if (Schema::hasColumn($baseTable, 'ID') && Schema::hasColumn($otTable, 'clock_in_id')) {
            return ['ID', 'clock_in_id'];
        }
        if (Schema::hasColumn($baseTable, 'employ') && Schema::hasColumn($otTable, 'ID')) {
            return ['employ', 'ID'];
        }
        if (Schema::hasColumn($baseTable, 'ID') && Schema::hasColumn($otTable, 'employ')) {
            return ['ID', 'employ'];
        }
        if (Schema::hasColumn($baseTable, 'employ') && Schema::hasColumn($otTable, 'STAFF')) {
            return ['employ', 'STAFF'];
        }

        return null;
    }

    private function getPayslipQuery(string $tableName, string $staffIdField)
    {
        $otTable = $this->resolveOvertimeTable($tableName);
        $hasOtTable = $otTable && Schema::hasTable($otTable);

        if ($hasOtTable) {
            $joinPair = $this->getOvertimeJoinPair($tableName, $otTable, $staffIdField);
            if ($joinPair !== null) {
                [$baseCol, $otCol] = $joinPair;
                return DB::table("{$tableName} as b")
                    ->leftJoin("{$otTable} as o", "b.{$baseCol}", '=', "o.{$otCol}")
                    ->select('o.*', 'b.*');
            }
        }

        return DB::table("{$tableName} as b")->select('b.*');
    }

    private function resolvePayslipView($client): string
    {
        $dbName    = strtolower((string)($client->client_dbname ?? ''));
        $slug      = strtolower((string)($client->slug ?? ''));
        $shortName = strtolower((string)($client->short_name ?? ''));

        if (str_contains($dbName, 'avara') || str_contains($slug, 'avara') || str_contains($shortName, 'avara')) {
            return 'payslip.avara-pdf';
        }
        if (str_contains($dbName, 'driver') || str_contains($slug, 'driver') || str_contains($shortName, 'driver')) {
            return 'payslip.drivers-pdf';
        }
        if (str_contains($dbName, 'melcom') || str_contains($slug, 'melcom')) {
            return 'payslip.melcom-pdf';
        }
        if (str_contains($dbName, 'honda') || str_contains($slug, 'honda')) {
            return 'payslip.honda-pdf';
        }
        if (str_contains($dbName, 'jkay') || str_contains($dbName, 'jaykay') || str_contains($slug, 'jaykay')) {
            return 'payslip.jaykay-pdf';
        }
        if (str_contains($dbName, 'pz') || str_contains($slug, 'pz')) {
            return 'payslip.pz-pdf';
        }
        if (str_contains($dbName, 'twelliumaccra') || str_contains($slug, 'twelliumaccra')) {
            return 'payslip.twelliumaccra-pdf';
        }
        if (str_contains($dbName, 'twellium') || str_contains($slug, 'twellium')) {
            return 'payslip.twellium-pdf';
        }
        if (str_contains($dbName, 'shefer') || str_contains($slug, 'shefer')) {
            return 'payslip.shefer-pdf';
        }
        if (str_contains($dbName, 'inhouse') || str_contains($slug, 'inhouse')) {
            return 'payslip.inhouse-pdf';
        }
        if (str_contains($dbName, 'civ') || str_contains($slug, 'civ')) {
            return 'payslip.civ-pdf';
        }
        if (str_contains($dbName, 'togo') || str_contains($slug, 'togo')) {
            return 'payslip.togo-pdf';
        }
        if (str_contains($dbName, 'benin') || str_contains($slug, 'benin')) {
            return 'payslip.benin-pdf';
        }
        if (str_contains($dbName, 'ofiexternal') || str_contains($slug, 'ofi-hygiene-external') || str_contains($slug, 'ofiexternal') || str_contains($shortName, 'hygiene external') || str_contains($dbName, 'hygieneexternal')) {
            return 'payslip.ofiexternal-pdf';
        }
        if (str_contains($dbName, 'ofihygiene') || str_contains($slug, 'ofi-hygiene') || str_contains($slug, 'ofihygiene') || str_contains($shortName, 'hygiene') || str_contains($dbName, 'olamhygiene')) {
            return 'payslip.ofihygiene-pdf';
        }
        if (str_contains($dbName, 'ofitemp') || str_contains($slug, 'ofi-tempering') || str_contains($slug, 'ofitemp') || str_contains($dbName, 'olamtem') || str_contains($shortName, 'tempering')) {
            return 'payslip.ofitemp-pdf';
        }
        if (str_contains($dbName, 'ofibwh') || str_contains($slug, 'ofi-bean-warehouse') || str_contains($slug, 'ofibwh') || str_contains($dbName, 'olambwh') || str_contains($shortName, 'bean wh')) {
            return 'payslip.ofibwh-pdf';
        }
        if (str_contains($dbName, 'nyonkopa') || str_contains($slug, 'nyonkopa') || str_contains($shortName, 'nyonkopa')) {
            return 'payslip.nyonkopa-pdf';
        }
        if (str_contains($dbName, 'transburkina') || str_contains($slug, 'transburkina') || str_contains($slug, 'transsion-bfa') || str_contains($dbName, 'transsionbfa') || str_contains($shortName, 'burkina')) {
            return 'payslip.transburkina-pdf';
        }

        return 'payslip.pdf';
    }

    private function resolveBulkPayslipView($client): string
    {
        $dbName    = strtolower((string)($client->client_dbname ?? ''));
        $slug      = strtolower((string)($client->slug ?? ''));
        $shortName = strtolower((string)($client->short_name ?? ''));

        if (str_contains($dbName, 'pz') || str_contains($slug, 'pz')) {
            return 'payslip.pz-bulk-pdf';
        }
        if (str_contains($dbName, 'driver') || str_contains($slug, 'driver') || str_contains($shortName, 'driver')) {
            return 'payslip.drivers-bulk-pdf';
        }
        if (str_contains($dbName, 'melcom') || str_contains($slug, 'melcom')) {
            return 'payslip.melcom-bulk-pdf';
        }
        if (str_contains($dbName, 'nyonkopa') || str_contains($slug, 'nyonkopa') || str_contains($shortName, 'nyonkopa')) {
            return 'payslip.nyonkopa-bulk-pdf';
        }
        if (str_contains($dbName, 'civ') || str_contains($slug, 'civ')) {
            return 'payslip.civ-bulk-pdf';
        }
        if (str_contains($dbName, 'togo') || str_contains($slug, 'togo')) {
            return 'payslip.togo-bulk-pdf';
        }
        if (str_contains($dbName, 'benin') || str_contains($slug, 'benin')) {
            return 'payslip.benin-bulk-pdf';
        }
        if (str_contains($dbName, 'honda') || str_contains($slug, 'honda')) {
            return 'payslip.honda-bulk-pdf';
        }
        if (str_contains($dbName, 'ofibwh') || str_contains($slug, 'ofi-bean-warehouse') || str_contains($slug, 'ofibwh') || str_contains($dbName, 'olambwh') || str_contains($shortName, 'bean wh')) {
            return 'payslip.ofibwh-bulk-pdf';
        }
        if (str_contains($dbName, 'transburkina') || str_contains($slug, 'transburkina') || str_contains($slug, 'transsion-bfa') || str_contains($dbName, 'transsionbfa') || str_contains($shortName, 'burkina')) {
            return 'payslip.transburkina-bulk-pdf';
        }
        if (str_contains($dbName, 'jkay') || str_contains($dbName, 'jaykay') || str_contains($slug, 'jaykay') || str_contains($shortName, 'jay kay')) {
            return 'payslip.jaykay-bulk-pdf';
        }

        return 'payslip.general-bulk-pdf';
    }

    /**
     * Convert CIV Bunge's payroll column names to the common payslip
     * fields expected by resources/views/payslip.pdf.
     */
    private function normalizeCivPayslip($payslip, $client, $ssnit = '-')
    {
        if ($client->client_dbname !== 'civ' || !$payslip) {
            return $payslip;
        }

        $payslip->staffida       = $payslip->id ?? '-';
        $payslip->name           = $payslip->fullname ?? '-';
        $payslip->position       = $payslip->jobtitle ?? '-';
        $payslip->brandname      = $client->short_name ?? 'CIV Bunge';
        $payslip->ssnit          = $ssnit;
        $payslip->department     = $payslip->{'1stlevel'} ?? ($payslip->city ?? '-');
        $payslip->workdays       = $payslip->actualwork ?? 0;
        $payslip->basic          = $payslip->basic ?? ($payslip->actualbasic ?? ($payslip->basicfixed ?? 0));
        $payslip->basic_earned   = $payslip->basic;
        $payslip->coefficient    = $payslip->coefficient ?? 0;
        $payslip->performstand   = $payslip->monthlykpi ?? 0;
        $payslip->allowance      = (float)($payslip->transport ?? 0)
            + (float)($payslip->callallowance ?? 0)
            + (float)($payslip->leaveallowance ?? 0);
        $payslip->otworkingday   = $payslip->overtime ?? 0;
        $payslip->otholiday      = $payslip->overtimeallowance ?? 0;
        $payslip->other          = 0;
        $payslip->commission     = 0;
        $payslip->grosspay       = $payslip->grosssalary ?? ($payslip->grosssalary1 ?? 0);
        $payslip->gross          = $payslip->grosspay;
        $payslip->annaulbonus    = 0;
        $payslip->paye           = $payslip->itsalaries ?? 0;
        $payslip->ssnitee        = $payslip->cnpssalaries ?? 0;
        $payslip->leavedays      = 0;
        $payslip->leavededuction = 0;
        $payslip->otherdeduction = $payslip->otherdeductions ?? 0;
        $payslip->totaldeductions = (float)($payslip->totaldeduction ?? 0);
        if ($payslip->totaldeductions <= 0) {
            $payslip->totaldeductions = (float)$payslip->paye + (float)$payslip->ssnitee + (float)$payslip->otherdeduction;
        }
        $payslip->total_deductions = $payslip->totaldeductions;
        $payslip->loan           = 0;
        $payslip->annaultax      = 0;
        $payslip->netpay         = $payslip->netpay ?? 0;

        return $payslip;
    }

    /**
     * Convert Benin Bunge's payroll column names to common payslip fields.
     */
    private function normalizeBeninBungePayslip($payslip, $client, $ssnit = '-')
    {
        if (!$payslip) {
            return $payslip;
        }

        $staffId = $payslip->staff_id ?? $payslip->staffid ?? $payslip->id ?? '-';
        $payslip->staffida  = $staffId;
        $payslip->staffid   = $staffId;
        $payslip->staff_id  = $staffId;
        $payslip->id        = $staffId;

        $names      = trim((string)($payslip->names ?? ''));
        $firstNames = trim((string)($payslip->first_names ?? ''));
        $fullName   = trim($names . ' ' . $firstNames);
        $payslip->name       = !empty($fullName) ? $fullName : ($names ?: ($firstNames ?: '-'));
        $payslip->position   = $payslip->position ?? '-';
        $payslip->brandname  = $client->short_name ?? 'Benin Bunge';
        $payslip->department = $payslip->department ?? ($payslip->work_place ?? '-');
        $payslip->workdays   = (float)($payslip->work_days ?? ($payslip->legal_work_days ?? 0));

        // Basic salary
        $basic = (float)($payslip->basic_salary ?? 0);
        $payslip->basic        = $basic;
        $payslip->basic_earned = $basic;
        $payslip->raw_basic    = $basic;

        // Allowances & Bonuses
        $payslip->transport         = (float)($payslip->transport_allowance ?? 0);
        $payslip->general_allowance = (float)($payslip->other_special_bonus_subsidy_etc ?? 0)
            + (float)($payslip->communication_allowance ?? 0);
        $payslip->allowance         = $payslip->transport + $payslip->general_allowance;

        // Overtime (Paid Overtime maps to bonuses)
        $payslip->normalovertime = (float)($payslip->bonuses ?? 0);
        $payslip->overtime       = $payslip->normalovertime;

        // Gross
        $gross = (float)($payslip->gross_salaries ?? ($payslip->gross_amount ?? 0));
        if ($gross <= 0 && $basic > 0) {
            $gross = $basic + $payslip->allowance + $payslip->overtime;
        }
        $payslip->grosspay = $gross;
        $payslip->gross    = $gross;

        // Deductions
        $ssnitVal = (float)($payslip->ps_pension_salarie ?? 0);
        $payslip->ssnitee = $ssnitVal;

        $payeVal = (float)($payslip->its ?? ($payslip->its2 ?? 0));
        $payslip->paye = $payeVal;

        $totalDeductions = (float)($payslip->its_deduction_totale ?? ($payslip->deduction ?? 0));
        if ($totalDeductions <= 0 && ($ssnitVal > 0 || $payeVal > 0)) {
            $totalDeductions = $ssnitVal + $payeVal;
        }
        $payslip->totaldeductions  = $totalDeductions;
        $payslip->total_deductions = $totalDeductions;

        // Net Pay
        $net = (float)($payslip->net_a_payer ?? 0);
        if ($net <= 0 && $gross > 0) {
            $net = $gross - $totalDeductions;
        }
        $payslip->netpay   = $net;
        $payslip->takehome = $net;

        // Bank info
        if (!empty($payslip->bank_name)) {
            $payslip->bank     = $payslip->bank_name;
            $payslip->bankname = $payslip->bank_name;
        }
        if (!empty($payslip->bank_account_number)) {
            $payslip->accountnumber = $payslip->bank_account_number;
            $payslip->alcnum        = $payslip->bank_account_number;
        }

        return $payslip;
    }

    /**
     * Convert Togo Bunge's payroll column names to common payslip fields.
     */
    private function normalizeTogoBungePayslip($payslip, $client, $ssnit = '-')
    {
        if (!$payslip) {
            return $payslip;
        }

        $staffId = $payslip->staffid ?? $payslip->staff_id ?? $payslip->id ?? '-';
        $payslip->staffida  = $staffId;
        $payslip->staffid   = $staffId;
        $payslip->staff_id  = $staffId;
        $payslip->id        = $staffId;

        $nom      = trim((string)($payslip->nom ?? ''));
        $prenom   = trim((string)($payslip->prenom ?? ''));
        $fullName = trim($nom . ' ' . $prenom);
        $payslip->name       = !empty($fullName) ? $fullName : ($nom ?: ($prenom ?: '-'));
        $payslip->position   = $payslip->position ?? '-';
        $payslip->brandname  = $client->short_name ?? 'Togo Bunge';
        $payslip->department = $payslip->department ?? ($payslip->travail ?? '-');
        $payslip->workdays   = (float)($payslip->reelle ?? ($payslip->legale ?? 0));

        // Earnings
        $basic = (float)($payslip->salarybase ?? 0);
        $payslip->basic        = $basic;
        $payslip->basic_earned = $basic;
        $payslip->raw_basic    = $basic;

        $payslip->transport         = (float)($payslip->indtransport ?? 0);
        $payslip->general_allowance = (float)($payslip->indcom ?? 0)
            + (float)($payslip->indconges ?? 0)
            + (float)($payslip->autressbonus ?? 0);
        $payslip->allowance    = $payslip->transport + $payslip->general_allowance;
        $payslip->commission   = (float)($payslip->commission ?? 0);
        $payslip->performstand = (float)($payslip->performstand ?? ($payslip->performprimes ?? 0));
        $payslip->coefficient  = (float)($payslip->coefficient ?? 0);

        // Gross
        $gross = (float)($payslip->salairebrut ?? 0);
        if ($gross <= 0 && $basic > 0) {
            $gross = $basic + $payslip->allowance + $payslip->commission + $payslip->performstand;
        }
        $payslip->grosspay = $gross;
        $payslip->gross    = $gross;

        // Deductions
        $cnss = (float)($payslip->cnss ?? 0);
        $payslip->ssnitee = $cnss;

        $irpp = (float)($payslip->irpp ?? 0);
        $payslip->paye = $irpp;

        $otherDeductions = (float)($payslip->deduction ?? 0);
        $payslip->otherdeduction = $otherDeductions;

        $totalDeductions = (float)($payslip->totaldeduction ?? 0);
        if ($totalDeductions <= 0) {
            $totalDeductions = $cnss + $irpp + $otherDeductions;
        }
        $payslip->totaldeductions  = $totalDeductions;
        $payslip->total_deductions = $totalDeductions;

        // Net
        $net = (float)($payslip->netpayer ?? 0);
        if ($net <= 0 && $gross > 0) {
            $net = $gross - $totalDeductions;
        }
        $payslip->netpay   = $net;
        $payslip->takehome = $net;

        // Bank info
        if (!empty($payslip->banques)) {
            $payslip->bank     = $payslip->banques;
            $payslip->bankname = $payslip->banques;
        }
        if (!empty($payslip->numero)) {
            $payslip->accountnumber = $payslip->numero;
            $payslip->alcnum        = $payslip->numero;
        }

        return $payslip;
    }

    private function normalizePayslip($payslip, $client, $ssnit = '-')
    {
        if (!$payslip) {
            return $payslip;
        }

        $clientDb   = strtolower(trim((string)($client->client_dbname ?? '')));
        $clientSlug = strtolower(trim((string)($client->slug ?? '')));

        if ($clientDb === 'civ' || str_contains($clientSlug, 'civ')) {
            $payslip = $this->normalizeCivPayslip($payslip, $client, $ssnit);
        } elseif (str_contains($clientDb, 'benin') || str_contains($clientSlug, 'benin')) {
            $payslip = $this->normalizeBeninBungePayslip($payslip, $client, $ssnit);
        } elseif (str_contains($clientDb, 'togo') || str_contains($clientSlug, 'togo')) {
            $payslip = $this->normalizeTogoBungePayslip($payslip, $client, $ssnit);
        }
    
        // Freeze raw source data so mutated $payslip properties (e.g. weekendOT hours) don't shadow raw DB fields
        $rawDbSource = is_array($payslip) ? $payslip : (array) $payslip;
        $getP = function($key) use ($rawDbSource) {
            // 1. Direct match
            if (isset($rawDbSource[$key])) {
                return $rawDbSource[$key];
            }

            $normalize = function($s) {
                return str_replace([' ', '_', '-', 'ghc', '%', 'percent', '.', '&', 'and'], '', strtolower((string)$s));
            };

            // 2. Case-insensitive / normalized match
            $normalizedSearch = $normalize($key);
            foreach ($rawDbSource as $k => $val) {
                if ($normalize($k) === $normalizedSearch) {
                    return $val;
                }
            }

            return null;
        };

        $toNum = function($val, $default = 0.0) {
            if ($val === null || $val === '' || $val === '-') {
                return $default;
            }
            if (is_numeric($val)) {
                return (float)$val;
            }
            if (is_string($val)) {
                $clean = preg_replace('/[^\d.-]/', '', str_replace(',', '', trim($val)));
                if (is_numeric($clean)) {
                    return (float)$clean;
                }
            }
            return $default;
        };
        $getNum = function($key, $default = 0.0) use ($getP, $toNum) {
            return $toNum($getP($key), $default);
        };

        // ---------- EMPLOYEE DETAILS ----------
        $payslip->name = $getP('name') 
            ?? $getP('names') 
            ?? $getP('employeename') 
            ?? $getP('empoyeename') 
            ?? $getP('fullname') 
            ?? $getP('name1') 
            ?? $getP('employee_name') 
            ?? '-';
    
        $staffId = $getP('staffida') 
            ?? $getP('staffid') 
            ?? $getP('staff_id') 
            ?? $getP('id') 
            ?? $getP('employ') 
            ?? $getP('STAFF_ID') 
            ?? $getP('STAFFID') 
            ?? $getP('staffno') 
            ?? '-';
    
        $payslip->staffida = $staffId;
        $payslip->staffid  = $staffId;
        $payslip->staff_id = $staffId;
        $payslip->employ   = $staffId;
        $payslip->id       = $staffId;
        $payslip->STAFFID  = $staffId;
        $payslip->STAFF_ID = $staffId;
    
        $payslip->position = $getP('position') 
            ?? $getP('position1') 
            ?? $getP('jobtitle') 
            ?? $getP('title') 
            ?? $getP('workarea')
            ?? $getP('dept')
            ?? '-';
    
        $payslip->brandname = $getP('brandname') 
            ?? $getP('company') 
            ?? $getP('brand') 
            ?? $getP('shopname') 
            ?? $client->short_name 
            ?? $client->client_name 
            ?? '-';
    
        $payslip->department = $getP('department') 
            ?? $getP('dept') 
            ?? $getP('work_location')
            ?? $getP('worklocation')
            ?? $getP('location')
            ?? $getP('shop') 
            ?? $getP('shopname') 
            ?? $getP('department1') 
            ?? $getP('workarea') 
            ?? $getP('1stlevel') 
            ?? ($getP('city') ?? '-');

        $payslip->work_location         = $getP('work_location') ?? $getP('worklocation') ?? $getP('location') ?? $payslip->department;
        $payslip->start_date            = $getP('start_date') ?? $getP('startdate') ?? $getP('date_joined') ?? null;
        $payslip->description           = $getP('description') 
            ?? $getP('descriptions') 
            ?? $getP('desc') 
            ?? $getP('remarks') 
            ?? $getP('remark') 
            ?? $getP('notes') 
            ?? $getP('note') 
            ?? null;
        $payslip->deduction_description = $getP('deduction_description') 
            ?? $getP('deduction_desc') 
            ?? $getP('ded_desc') 
            ?? $getP('loan_desc') 
            ?? $getP('loan_description') 
            ?? null;
        $payslip->loan_description      = $getP('loan_description') 
            ?? $getP('loan_desc') 
            ?? $payslip->deduction_description 
            ?? null;
        $payslip->overtime_description  = $getP('overtime_description') 
            ?? $getP('ot_description') 
            ?? $getP('ot_desc') 
            ?? null;
    
        // ---------- BASIC & WORK DAYS ----------
        $daysWorked = $getP('days_worked')
            ?? $getP('daysworked')
            ?? $getP('number_of_days_worked')
            ?? $getP('numberofdaysworked')
            ?? $getP('no_of_days_worked')
            ?? $getP('noofdayspresent')
            ?? $getP('actual_days')
            ?? $getP('actualdays')
            ?? $getP('actualwork')
            ?? $getP('totalwork')
            ?? $getP('total_work')
            ?? $getP('work_days')
            ?? $getP('workdays')
            ?? $getP('total_hours_worked')
            ?? $getP('totalhoursworked')
            ?? $getP('week')
            ?? $getP('noofdays')
            ?? $getP('total1')
            ?? $getP('total_weekdays')
            ?? 0;
        $payslip->days_worked        = is_numeric($daysWorked) ? (float)$daysWorked : $daysWorked;
        $payslip->workdays           = $payslip->days_worked;
        $payslip->actualdays         = $payslip->days_worked;
        $payslip->total_hours_worked = $payslip->days_worked;
        $payslip->no_of_days_worked  = $payslip->days_worked;
        $payslip->week               = $getP('week') ?? $payslip->days_worked;

        $absentDays = $getP('absent_days')
            ?? $getP('absentee_days')
            ?? $getP('absentdays')
            ?? $getP('no_of_absent_days')
            ?? $getP('absent')
            ?? 0;
        $payslip->absent_days     = is_numeric($absentDays) ? (float)$absentDays : $absentDays;
        $payslip->absentee_days   = $payslip->absent_days;

        $absentDeduction = (float)(
            $getP('absent_deduction')
            ?? $getP('absent_deductions')
            ?? $getP('absentamt')
            ?? $getP('absentdeductions')
            ?? $getP('absent_days_deductions')
            ?? $getP('absent_days_deduction')
            ?? $getP('absentwithoutpay')
            ?? $getP('absent_without_pay')
            ?? 0
        );
        $payslip->absent_deduction   = $absentDeduction;
        $payslip->absent_deductions  = $absentDeduction;
        $payslip->absent_without_pay = $absentDeduction;

        $legalWorkDays = $getP('legal_work_days')
            ?? $getP('legalworkdays')
            ?? $getP('legalwork')
            ?? $getP('legal_working_days')
            ?? $getP('legalworkingdays')
            ?? $getP('expected_work_days')
            ?? $getP('expected_days')
            ?? $getP('expecteddays')
            ?? $getP('total_weekdays')
            ?? $getP('totalweekdays')
            ?? $getP('total_working_days')
            ?? $getP('totaldays')
            ?? $getP('total_days')
            ?? $getP('lwork')
            ?? null;

        // Fallback A: if days worked exists, legal/expected work days is days_worked + absent_days (e.g. Shefer 4 worked + 15 absent = 19, or 22 worked + 0 absent = 22)
        if (($legalWorkDays === null || (float)$legalWorkDays == 0) && (float)$payslip->days_worked > 0) {
            $absentCount = (float)($payslip->absent_days ?? 0);
            $legalWorkDays = (float)$payslip->days_worked + $absentCount;
        }

        // Fallback B: If basic_earned == basic and daily rate > 0
        if (($legalWorkDays === null || (float)$legalWorkDays == 0) && (float)($payslip->basic ?? 0) > 0 && (float)($payslip->rate ?? 0) > 0) {
            $calcDays = round((float)$payslip->basic / (float)$payslip->rate);
            if ($calcDays >= 15 && $calcDays <= 31) {
                $legalWorkDays = $calcDays;
            }
        }

        // Fallback C: Default standard monthly work days (22) if basic salary exists
        if (($legalWorkDays === null || (float)$legalWorkDays == 0) && (float)($payslip->basic ?? 0) > 0) {
            $legalWorkDays = 22;
        }

        $payslip->legal_work_days    = is_numeric($legalWorkDays) ? (float)$legalWorkDays : $legalWorkDays;
        $payslip->expected_work_days = $payslip->legal_work_days;

        // If days_worked was not provided/0 but full basic salary was earned and no absences:
        if ((float)$payslip->days_worked == 0 && (float)($payslip->basic_earned ?? 0) > 0 && (float)($payslip->basic_earned ?? 0) >= (float)($payslip->basic ?? 0) && (float)$payslip->absent_days == 0 && (float)$payslip->legal_work_days > 0) {
            $payslip->days_worked        = (float)$payslip->legal_work_days;
            $payslip->workdays           = $payslip->days_worked;
            $payslip->actualdays         = $payslip->days_worked;
            $payslip->total_hours_worked = $payslip->days_worked;
            $payslip->no_of_days_worked  = $payslip->days_worked;
        }

        if (empty($payslip->description) && (float)$payslip->days_worked > 0) {
            $payslip->description = (int)$payslip->days_worked;
        }

        $rate = (float)(
            $getP('daily_rate') 
            ?? $getP('dailyrate') 
            ?? $getP('dailywage')
            ?? $getP('daily_wage')
            ?? $getP('rate') 
            ?? $getP('rate_ghc') 
            ?? $getP('weekdayrate')
            ?? 0
        );
        $payslip->rate = round($rate, 2);
        $payslip->daily_rate = round($rate, 2);
        $payslip->dailywage  = round($rate, 2);

        $basicEarned = $getP('earned_basic_salary')
            ?? $getP('earnedbasicsalary')
            ?? $getP('basicsalaryearned') 
            ?? $getP('basicsalaryearnedghc') 
            ?? $getP('basic_earned') 
            ?? $getP('basic_salary_entitled')
            ?? $getP('basicsalaryentitled')
            ?? $getP('basic_entitled')
            ?? $getP('basicentitled')
            ?? $getP('basicentitlement')
            ?? $getP('total2') 
            ?? null;

        $rawBasic = $getP('base_salary') 
            ?? $getP('basesalary') 
            ?? $getP('basic_salary')
            ?? $getP('basicsalary') 
            ?? $getP('basicsalaryghc') 
            ?? $getP('basic') 
            ?? $getP('actualbasic') 
            ?? null;

        $hasFixedBasic = ($rawBasic !== null && is_numeric($rawBasic) && (float)$rawBasic > 0);
        $payslip->has_basic_salary = $hasFixedBasic;
        $payslip->is_casual        = !$hasFixedBasic;
        $payslip->raw_basic        = $hasFixedBasic ? (float)$rawBasic : 0;

        $basicBase = $hasFixedBasic ? (float)$rawBasic : null;

        // Support for OFI Bean Warehouse (olambwh) workers who are hourly/tonnage based without a fixed base salary
        $amtVal = $getP('amt');
        if (($basicEarned === null || (float)$basicEarned == 0) && ($basicBase === null || (float)$basicBase == 0) && $amtVal !== null && (float)$amtVal > 0) {
            $basicEarned = round((float)$amtVal, 2);
            $basicBase   = $basicEarned;
        }

        // If basic earned is absent but a base salary is already defined, default basic earned to base salary
        if (($basicEarned === null || (float)$basicEarned == 0) && $basicBase !== null && (float)$basicBase > 0) {
            $basicEarned = (float)$basicBase;
        }

        // If basic earned is absent but rate and workdays are present (and no fixed basic), calculate basic earned
        if (($basicEarned === null || (float)$basicEarned == 0) && ($basicBase === null || (float)$basicBase == 0) && $rate > 0 && (float)$payslip->workdays > 0) {
            $basicEarned = round($rate * (float)$payslip->workdays, 2);
        }

        $earnedVal = (float)($basicEarned ?: ($basicBase ?: 0));
        $baseVal   = (float)($basicBase ?: ($basicEarned ?: ($rate ?: 0)));

        $payslip->BASIC_SALARY_GHC        = $hasFixedBasic ? $baseVal : 0;
        $payslip->BASIC_SALARY_EARNED_GHC = $earnedVal;
        $payslip->basic_earned            = $earnedVal;
        $payslip->basic                   = $hasFixedBasic ? $baseVal : $earnedVal;

        // Extra details for OFI BWH & Tempering
        $payslip->amt             = (float)($getP('amt') ?? 0);
        $payslip->amount          = (float)($getP('amount') ?? 0);
        $payslip->weekdayhr       = (float)($getP('weekdayhr') ?? 0);
        $payslip->weekdaytonage   = (float)($getP('weekdaytonage') ?? 0);
        $payslip->weekdayrate                   = round((float)($getP('weekdayrate') ?? $getP('weekday_rate') ?? 0), 2);
        $payslip->weekdayothr                   = (float)($getP('weekdayothr') ?? 0);
        $payslip->weekdayotrate                 = round((float)($getP('weekdayotrate') ?? $getP('weekday_overtime_rate') ?? $getP('weekday_ot_rate') ?? $getP('normal_overtime_rate') ?? 0), 2);
        $payslip->weekdayotamt1                 = round((float)($getP('weekdayotamt1') ?? 0), 2);
        $payslip->weekendhr                     = (float)($getP('weekendhr') ?? 0);
        $payslip->weekendtonage                 = (float)($getP('weekendtonage') ?? 0);
        $payslip->weekendrate                   = round((float)($getP('weekendrate') ?? $getP('weekend_rate') ?? $getP('saturday_rate') ?? $getP('saturdayrate') ?? 0), 2);
        $payslip->weekday_rate                  = $payslip->weekdayrate;
        $payslip->weekday_overtime_rate         = $payslip->weekdayotrate;
        $payslip->saturday_rate                 = $payslip->weekendrate;
        $payslip->offday_holiday_overtime_rate  = round((float)($getP('offday_holiday_overtime_rate') ?? $getP('offdayholidayovertimerate') ?? $payslip->saturday_rate), 2);
        $payslip->special_day_overtime_rate     = round((float)($getP('special_day_overtime_rate') ?? $getP('specialdayovertimerate') ?? $getP('holiday_rate') ?? $getP('holidayrate') ?? 0), 2);
        $payslip->overtime_rate                 = round((float)($getP('overtime_rate') ?? $getP('overtimerate') ?? $payslip->weekday_overtime_rate), 2);
        $payslip->total1          = (float)($getP('total1') ?? 0);
        $payslip->total2          = (float)($getP('total2') ?? 0);
        $payslip->totalamount     = (float)($getP('totalamount') ?? 0);

        // ---------- ALLOWANCES ----------
        $payslip->fuel_and_rent_allowance = (float)(
            $getP('fuel_and_rent_allowance') 
            ?? $getP('fuelandrentallowance') 
            ?? $getP('fuel_and_rent') 
            ?? $getP('f&tamount') 
            ?? $getP('ftamount') 
            ?? 0
        );
        $payslip->ftamount = $payslip->fuel_and_rent_allowance;
        $payslip->f_and_t_amount = $payslip->fuel_and_rent_allowance;
        $payslip->transport = (float)($getP('transport') ?? $getP('transportghc') ?? 0);
        $payslip->nightallowance = (float)($getP('nightallowance') ?? $getP('night_allowance') ?? 0);
        $payslip->night = (float)($getP('night') ?? 0);
        $payslip->medical = (float)($getP('medical') ?? $getP('medical_allowance') ?? 0);
        $payslip->leave1 = (float)($getP('leave1') ?? $getP('leave_allowance') ?? $getP('leavepay') ?? 0);

        // If table has employer total cost column (e.g. costofolam, cost_to_nyonkopa), medical and leave1 are employer costs
        if ($getP('costofolam') !== null || $getP('cost_to_nyonkopa') !== null || $getP('cost_to_company') !== null) {
            $payslip->medical = 0;
            $payslip->leave1  = 0;
        }

        $payslip->general_allowance = (float)($getP('allowance') ?? $getP('total_allowance') ?? 0);

        $payslip->allowance = (float) (
            $payslip->general_allowance 
            ?: ($payslip->fuel_and_rent_allowance 
                ?: ($payslip->transport 
                    ?: ($payslip->fuel_and_rent_allowance + $payslip->transport + $payslip->nightallowance + $payslip->medical + $payslip->leave1)))
        );

        // ---------- OVERTIME HOURS & AMOUNTS MAPPING ----------
        $isTwelliumKumasi = ($clientDb === 'twellium' || str_contains($clientSlug, 'twellium-industrial-company-ghana') || ($clientDb !== 'twelliumaccra' && str_contains($clientSlug, 'twellium') && !str_contains($clientSlug, 'accra')));
        $hasTwelliumKumasiOt = (
            $getP('normalovertime2') !== null 
            || $getP('overtime2') !== null 
            || ($isTwelliumKumasi && $getP('normalovertime') !== null && $getP('overtime') !== null)
        );

        if ($hasTwelliumKumasiOt) {
            $normalOtHrs   = (float)($getP('normalovertime') ?? 0);
            $normalOtAmt   = (float)($getP('overtime') ?? 0);
            $saturdayOtHrs = (float)($getP('normalovertime2') ?? 0);
            $saturdayOtAmt = (float)($getP('overtime2') ?? 0);
            $holidayOtHrs  = (float)($getP('special_day_overtime_hours') ?? 0);
            $holidayOtAmt  = (float)($getP('special_day_overtime_amount') ?? 0);
        } else {
            $normalOtHrs = $getP('weekdaysOT') 
                ?? $getP('weekdays_ot') 
                ?? $getP('TOTO_WORKDAY')
                ?? $getP('totoworkday')
                ?? $getP('weekday_hours')
                ?? $getP('weekdayhours')
                ?? $getP('weekday_overtime_hours')
                ?? $getP('weekdayovertimehours')
                ?? $getP('weekdayOT_hours')
                ?? $getP('normal_weekday_overtime_hours')
                ?? $getP('normalweekdayovertimehours')
                ?? $getP('weekdayovertimehr')
                ?? $getP('weekdayovertimehrs')
                ?? $getP('overtimehr')
                ?? $getP('Normal OT HRS') 
                ?? $getP('normal_ot_hrs') 
                ?? $getP('normalOThrs') 
                ?? $getP('otworkdays') 
                ?? $getP('weekdayothr')
                ?? $getP('normal_ot_days') 
                ?? 0;

            $saturdayOtHrs = $getP('weekendOT') 
                ?? $getP('weekend_ot') 
                ?? $getP('weekend_overtime_hrs')
                ?? $getP('TOT_OFFDAY')
                ?? $getP('totoffday')
                ?? $getP('saturday_hours')
                ?? $getP('saturdayhours')
                ?? $getP('saturday_overtime_hours')
                ?? $getP('saturdayovertimehours')
                ?? $getP('weekendOT_hours')
                ?? $getP('num_saturdays')
                ?? $getP('numsaturdays')
                ?? $getP('weekendovertimehr')
                ?? $getP('weekendovertimehrs')
                ?? $getP('overtimeweekend')
                ?? $getP('Saturday OT HRS') 
                ?? $getP('saturday_ot_hrs') 
                ?? $getP('saturdayOThrs') 
                ?? $getP('weekendOThrs') 
                ?? $getP('weekendhr')
                ?? $getP('weekendtonage')
                ?? $getP('sat')
                ?? 0;

            $holidayOtHrs = $getP('holidayot')
                ?? $getP('holiday_ot')
                ?? $getP('Holiday OT')
                ?? $getP('TOTALSPECIAL')
                ?? $getP('totalspecial')
                ?? $getP('num_sundays_holidays')
                ?? $getP('numsundaysholidays')
                ?? $getP('sundays_holiday_overtime')
                ?? $getP('sundaysholidayovertime')
                ?? $getP('sundays_holidays_overtime_hours')
                ?? $getP('sundaysholidaysovertimehours')
                ?? $getP('sunOT_hours')
                ?? $getP('sunday_hours')
                ?? $getP('sundayhours')
                ?? $getP('offday_holiday_overtime_hours')
                ?? $getP('offdayholidayovertimehours')
                ?? $getP('special_day_overtime_hours')
                ?? $getP('specialdayovertimehours')
                ?? $getP('holidayovertimehr')
                ?? $getP('holidayovertimehrs')
                ?? $getP('Holiday OT HRS') 
                ?? $getP('holiday_ot_hrs') 
                ?? $getP('holidayOThrs') 
                ?? $getP('otweekend') 
                ?? 0;
        }

        $payslip->weekdaysOT       = $normalOtHrs;
        $payslip->weekendOT        = $saturdayOtHrs;
        $payslip->holiday          = $holidayOtHrs;
        $payslip->holidayot        = $holidayOtHrs;
        $payslip->sat              = $saturdayOtHrs;

        if (!$hasTwelliumKumasiOt) {
            // ---------- OVERTIME AMOUNTS MAPPING ----------
            $normalOtAmt = $getP('normalovertime') 
                ?? $getP('Normal Overtime') 
                ?? $getP('normal_overtime') 
                ?? $getP('WORKDAYOT')
                ?? $getP('workdayot')
                ?? $getP('weekday_overtime_amt')
                ?? $getP('weekdayovertimeamt')
                ?? $getP('weekdays_overtime')
                ?? $getP('weekdaysovertime')
                ?? $getP('weekday_overtime_amount')
                ?? $getP('weekdayovertimeamount') 
                ?? $getP('weekdayovertimeamountghc') 
                ?? $getP('weekday_overtime_total')
                ?? $getP('weekdayovertimetotal')
                ?? $getP('weekdayOT_amount')
                ?? $getP('normalot') 
                ?? $getP('normalotamt') 
                ?? $getP('weekdayotamt1')
                ?? $getP('otworkingday')
                ?? 0;

            // Fallback calculation if monetary normal overtime value is absent
            if (($normalOtAmt == 0 || $normalOtAmt === null) && $payslip->weekdaysOT > 0) {
                $basicForCalc = $payslip->basic ?? 0;
                if ($basicForCalc > 0) {
                    $roundedBasic = ceil($basicForCalc * 100) / 100;
                    $normalOtAmt = ($roundedBasic / 216) * $payslip->weekdaysOT * 1.25;
                    $normalOtAmt = round($normalOtAmt, 2);
                }
            }

            $saturdayOtAmt = $getP('saturdayovertime') 
                ?? $getP('Saturday Overtime') 
                ?? $getP('saturday_overtime') 
                ?? $getP('OFFDAY_HOLIDAYOT')
                ?? $getP('offdayholidayot')
                ?? $getP('saturday_overtime_amt')
                ?? $getP('saturdayovertimeamt')
                ?? $getP('saturdays_overtime')
                ?? $getP('saturdaysovertime')
                ?? $getP('saturday_overtime_total')
                ?? $getP('saturdayovertimetotal')
                ?? $getP('weekendOT_amount')
                ?? $getP('weekendovertimetotal')
                ?? $getP('weekendovertimeamount') 
                ?? $getP('weekendovertimeamountghc') 
                ?? $getP('overtimetotal2')
                ?? $getP('satOT')
                ?? $getP('satot')
                ?? ($getP('weekendhr') !== null || $getP('weekendtonage') !== null ? $getP('amount') : null)
                ?? $getP('weekendot') 
                ?? $getP('otholiday')
                ?? 0;

            $holidayOtAmt = $getP('holidayotamt') 
                ?? $getP('Holiday OT Amt') 
                ?? $getP('holiday_ot_amt') 
                ?? $getP('SPECIALDAYOT')
                ?? $getP('specialdayot')
                ?? $getP('sunday_holiday_overtime_amt')
                ?? $getP('sundayholidayovertimeamt')
                ?? $getP('sundays_holidays_overtime')
                ?? $getP('sundaysholidaysovertime')
                ?? $getP('sun_hol_overtime_total')
                ?? $getP('sunholovertimetotal')
                ?? $getP('sunOT_amount')
                ?? $getP('offday_holiday_overtime_total')
                ?? $getP('offdayholidayovertimetotal')
                ?? $getP('special_day_overtime_amount')
                ?? $getP('specialdayovertimeamount')
                ?? $getP('holidayovertimetotal')
                ?? $getP('holidayovertimeamount') 
                ?? $getP('holidayovertimeamountghc') 
                ?? $getP('Holiday Overtime') 
                ?? 0;
        }

        $overtimeRefund = $getP('overtimerefund')
            ?? $getP('overtime_refund')
            ?? 0;

        $explicitTotalOt = $getP('totalovertime')
            ?? $getP('Total Overtime')
            ?? $getP('total_overtime')
            ?? $getP('TOT_OTAMT')
            ?? $getP('tototamt')
            ?? $getP('total_overtime_amt')
            ?? $getP('totalovertimeamt')
            ?? $getP('total_overtime_amount')
            ?? $getP('totalovertimeamount')
            ?? $getP('totalovertimeamountghc')
            ?? $getP('overtime_amount')
            ?? $getP('overtimeamount')
            ?? (!$hasTwelliumKumasiOt ? $getP('overtime') : null)
            ?? $getP('ot_amount')
            ?? null;

        $componentTotal = (float)$normalOtAmt + (float)$saturdayOtAmt + (float)$holidayOtAmt;
        $totalOvertime = ($explicitTotalOt !== null && (float)$explicitTotalOt > 0)
            ? (float)$explicitTotalOt
            : $componentTotal;

        $payslip->normalovertime              = (float)$normalOtAmt;
        $payslip->normal_overtime             = (float)$normalOtAmt;
        $payslip->saturdayovertime            = (float)$saturdayOtAmt;
        $payslip->saturday_overtime           = (float)$saturdayOtAmt;
        $payslip->holidayotamt                = (float)$holidayOtAmt;
        $payslip->holiday_ot_amt              = (float)$holidayOtAmt;
        $payslip->satOT                       = (float)$saturdayOtAmt;
        $payslip->totalovertime               = (float)$totalOvertime;
        $payslip->total_overtime              = (float)$totalOvertime;
        $payslip->total_overtime_amt          = (float)$totalOvertime;
        $payslip->overtime                    = (float)$totalOvertime;

        // Canonical overtime attributes for Twellium Accra & all payslip viewers
        $payslip->weekday_hours               = $normalOtHrs;
        $payslip->weekday_overtime_amt        = (float)$normalOtAmt;
        $payslip->saturday_hours              = $saturdayOtHrs;
        $payslip->saturday_overtime_amt       = (float)$saturdayOtAmt;
        $payslip->num_sundays_holidays        = $holidayOtHrs;
        $payslip->sunday_holiday_overtime_amt = (float)$holidayOtAmt;
        $payslip->overtimerefund              = (float)$overtimeRefund;

        // Kumasi / Ghana alias support
        $payslip->weekday_overtime_hours        = $normalOtHrs;
        $payslip->weekday_overtime_amount       = (float)$normalOtAmt;
        $payslip->offday_holiday_overtime_hours = $saturdayOtHrs;
        $payslip->offday_holiday_overtime_total = (float)$saturdayOtAmt;
        $payslip->special_day_overtime_hours    = $holidayOtHrs;
        $payslip->special_day_overtime_amount   = (float)$holidayOtAmt;
        $payslip->total_overtime_amount         = (float)$totalOvertime;

        // Shefer alias support
        $payslip->weekdayOT_hours               = $normalOtHrs;
        $payslip->weekdayOT_amount              = (float)$normalOtAmt;
        $payslip->weekendOT_hours               = $saturdayOtHrs;
        $payslip->weekendOT_amount              = (float)$saturdayOtAmt;
        $payslip->sunOT_hours                   = $holidayOtHrs;
        $payslip->sunOT_amount                  = (float)$holidayOtAmt;

        // ---------- DEDUCTIONS ----------
        $payslip->paye = (float) (
            $payslip->paye
            ?? $getP('paye') 
            ?? $getP('payeghc') 
            ?? $getP('itsalaries') 
            ?? $getP('its')
            ?? $getP('its2')
            ?? $getP('irpp')
            ?? $getP('totaltaxdeductions') 
            ?? $getP('totaltaxdeduction') 
            ?? $getP('totaltax') 
            ?? $getP('total_taxation') 
            ?? 0
        );

        $rawSsnitDed = $payslip->ssnitee
            ?? $getP('ssnit_ee')
            ?? $getP('ssnitee')
            ?? $getP('ssnit_ee_0_5_percent')
            ?? $getP('ssnitee05percent')
            ?? $getP('ssnit_ee_5_5_percent')
            ?? $getP('ssnit_5_5_percent')
            ?? $getP('ssnit_ee_5_5')
            ?? $getP('ssnitee55')
            ?? $getP('ssnitee55percent')
            ?? $getP('ps_pension_salarie')
            ?? $getP('pspensionsalarie')
            ?? $getP('cnss')
            ?? $getP('ssf_13_percent')
            ?? $getP('ssf')
            ?? $getP('ssfyeed')
            ?? $getP('ssfyee')
            ?? null;
        if ($rawSsnitDed === null) {
            $fallbackSsnit = $getP('ssnit');
            if ($fallbackSsnit !== null && is_numeric($fallbackSsnit)) {
                $rawSsnitDed = $fallbackSsnit;
            }
        }
        $payslip->ssnitee = (float) ($rawSsnitDed ?? 0);
        $payslip->ssfyeed = $payslip->ssnitee;
        $payslip->ssfyee  = $payslip->ssnitee;

        // Petra
        $rawPetraFromDb = $getP('petra') ?? $getP('petra_5_percent') ?? $getP('petrafund') ?? $getP('tier3') ?? $getP('tier2') ?? null;
        if ($rawPetraFromDb === null && $getP('ssnitee') !== null && $getP('ssnit') !== null && is_numeric($getP('ssnit')) && (float)$getP('ssnit') > 0) {
            $rawPetraFromDb = $getP('ssnit');
        }
        if ($rawPetraFromDb !== null) {
            $payslip->petra = round((float)$rawPetraFromDb, 2);
        } else {
            $payslip->petra = 0;
        }
        $payslip->petra_5_percent = $payslip->petra;
        $payslip->PETRA_5         = $payslip->petra;
        $payslip->petrafund       = $payslip->petra;
        $payslip->tier2           = $payslip->petra;

        // Employee Provident Fund (PF)
        $rawPf = $getP('employeepf') 
            ?? $getP('employee_pf') 
            ?? $getP('employeeprovidentfund') 
            ?? $getP('providentfund') 
            ?? $getP('provident_fund') 
            ?? $getP('pf') 
            ?? 0;
        $payslip->employeepf     = round((float)$rawPf, 2);
        $payslip->provident_fund = $payslip->employeepf;

        $payslip->otherdeduction = (float) (
            $getP('deductions')
            ?? $getP('deduction')
            ?? $getP('deductions_surcharge_student_loan_ghc')
            ?? $getP('otherdeduction') 
            ?? $getP('otherdeductions') 
            ?? $getP('student_loan')
            ?? $getP('surcharge') 
            ?? 0
        );
        $payslip->deductions = $payslip->otherdeduction;
        $payslip->deduction  = $payslip->otherdeduction;

        $payslip->overtimetax = (float) (
            $getP('overtime_tax_ghc')
            ?? $getP('overtime_tax')
            ?? $getP('overtimetax')
            ?? $getP('ot_tax')
            ?? $getP('ottax')
            ?? 0
        );
        $payslip->ottax  = $payslip->overtimetax;
        $payslip->ot_tax = $payslip->overtimetax;

        $payslip->advance = (float) (
            $getP('advance')
            ?? $getP('salary_advance')
            ?? $getP('salaryadvance')
            ?? 0
        );

        $totalDeductionsVal = $payslip->totaldeductions
            ?? $getP('total_deductions')
            ?? $getP('totaldeductions')
            ?? $getP('totaldeduction')
            ?? $getP('total_deduction')
            ?? $getP('its_deduction_totale')
            ?? $getP('itsdeductiontotale')
            ?? $getP('deduction_totale')
            ?? $getP('totaldeduct')
            ?? null;

        if ($totalDeductionsVal !== null && (float)$totalDeductionsVal > 0) {
            $payslip->totaldeductions = round((float)$totalDeductionsVal, 2);
        } else {
            $payslip->totaldeductions = round(
                (float)($payslip->ssnitee ?? 0)
                + (float)($payslip->paye ?? 0)
                + (float)($payslip->petra ?? 0)
                + (float)($payslip->employeepf ?? 0)
                + (float)($payslip->otherdeduction ?? 0)
                + (float)($payslip->overtimetax ?? 0)
                + (float)($payslip->advance ?? 0)
                + (float)($getP('loan') ?? 0)
                + (float)($getP('leavededuction') ?? 0)
                + (float)($getP('annaultax') ?? 0)
                + (float)($getP('commissiontax') ?? $getP('commission_tax') ?? 0),
                2
            );
        }

        $payslip->total_deductions = $payslip->totaldeductions;
        $payslip->totaldeduction   = $payslip->totaldeductions;

        // ---------- TOTALS (GROSS & NET) ----------
        $rawNet = $payslip->netpay
            ?? $getP('take_home_pay') 
            ?? $getP('takehomepay') 
            ?? $getP('takehome') 
            ?? $getP('netpay') 
            ?? $getP('net_a_payer')
            ?? $getP('netapayer')
            ?? $getP('netpayer')
            ?? $getP('net_payer')
            ?? $getP('takehomepayghc') 
            ?? $getP('banktransfer') 
            ?? $getP('net_pay') 
            ?? $getP('actualnetpay') 
            ?? $getP('finalnetpay')
            ?? $getP('nap')
            ?? 0;
        $netVal = $toNum($rawNet);

        $rawGross = $payslip->grosspay
            ?? $getP('gross_salary') 
            ?? $getP('grosssalary') 
            ?? $getP('gross_salaries')
            ?? $getP('grosssalaries')
            ?? $getP('salairebrut')
            ?? $getP('salaire_brut')
            ?? $getP('grosssalaryghc') 
            ?? $getP('grosspay') 
            ?? $getP('gross_pay') 
            ?? $getP('totalgrosspay') 
            ?? $getP('grossnew')
            ?? $getP('totalearn')
            ?? $getP('gross')
            ?? $getP('total')
            ?? 0;
        $grossVal = $toNum($rawGross);

        // For OFI BWH (olambwh), true gross is totalamount + f&tamount
        if ($grossVal == 0 && $getP('totalamount') !== null && ($getP('f&tamount') !== null || $getP('ftamount') !== null)) {
            $grossVal = (float)$getP('totalamount') + (float)($getP('f&tamount') ?? $getP('ftamount'));
        }

        // For OFI Tempering (olamtem), true gross is totalamount + transport + nightallowance
        if ($grossVal == 0 && $getP('totalamount') !== null && ($getP('rate') !== null || $getP('total2') !== null)) {
            $grossVal = (float)$getP('totalamount') + (float)($getP('transport') ?? 0) + (float)($getP('nightallowance') ?? 0);
        }

        // For Drivers (driverssnit), gross salary is basic + allowance + saturday overtime
        $payslip->new_basic = (float)($getP('new_basic') ?? $getP('salary') ?? 0);
        $payslip->basic_all = (float)($getP('basic_all') ?? (($payslip->basic ?? 0) + ($payslip->allowance ?? 0)));
        $payslip->taxable   = (float)($getP('taxable') ?? 0);

        if ($getP('satOT') !== null || $getP('sat') !== null || str_contains($client->client_dbname ?? '', 'driver') || str_contains($client->slug ?? '', 'driver')) {
            $driverBasic = (float)($payslip->basic ?? 0);
            if ($payslip->petra == 0 && $driverBasic > 0) {
                $payslip->petra           = round($driverBasic * 0.05, 2);
                $payslip->petra_5_percent = $payslip->petra;
                $payslip->PETRA_5         = $payslip->petra;
                $payslip->petrafund       = $payslip->petra;
                $payslip->tier2           = $payslip->petra;
            }
            if ($driverBasic > 0 && ($payslip->ssnitee == 0 || $payslip->ssnitee == (float)($payslip->ssfyeed ?? 0))) {
                $payslip->ssnitee = round($driverBasic * 0.005, 2);
                $payslip->ssnit   = $payslip->ssnitee;
            }
        }

        if (($grossVal == 0 || $getP('satOT') !== null) && ($getP('week') !== null || $getP('satOT') !== null)) {
            $driverGross = (float)($payslip->basic ?? 0) + (float)($payslip->allowance ?? $payslip->transport ?? 0) + (float)($payslip->saturdayovertime ?? 0);
            if ($driverGross > 0) {
                $grossVal = $driverGross;
            }
        }

        if ($grossVal == 0) {
            $earningsSum = (float)($payslip->basic_earned ?: ($payslip->basic ?? 0))
                + (float)($payslip->fuel_and_rent_allowance ?? 0)
                + (float)($payslip->transport ?? 0)
                + (float)($payslip->nightallowance ?? 0)
                + (float)($payslip->medical ?? 0)
                + (float)($payslip->leave1 ?? 0)
                + (float)($payslip->general_allowance ?? 0)
                + (float)($payslip->overtime ?? 0)
                + (float)($getP('performancebonus') ?? $getP('bonus') ?? 0)
                + (float)($getP('otherincome') ?? 0)
                + (float)($getP('commission') ?? 0);

            if ($earningsSum > 0) {
                $grossVal = $earningsSum;
            } elseif ($netVal > 0 && $payslip->totaldeductions > 0) {
                $grossVal = $netVal + $payslip->totaldeductions;
            } else {
                $grossVal = (float)($getP('totalamount') ?? 0);
            }
        }

        // If totalamount was an intermediate subtotal (e.g. basic + OT) and netVal + deductions is higher:
        if ($netVal > 0 && $payslip->totaldeductions > 0 && $grossVal < $netVal) {
            $grossVal = round($netVal + $payslip->totaldeductions, 2);
        }

        $payslip->grosspay = round($grossVal, 2);

        if ($netVal == 0 && $payslip->grosspay > 0) {
            $netVal = max(0, round($payslip->grosspay - $payslip->totaldeductions, 2));
        }

        $payslip->netpay           = round($netVal, 2);
        $payslip->take_home_pay    = $payslip->netpay;
        $payslip->takehome         = $payslip->netpay;
        $payslip->takehomepay      = $payslip->netpay;
        $payslip->net_pay          = $payslip->netpay;
        $payslip->banktransfer     = $payslip->netpay;
        $payslip->finalnetpay      = $payslip->netpay;
        $payslip->formatted_netpay = number_format($payslip->netpay, 2, '.', ',');
        $payslip->salary           = $payslip->basic ?? 0;
        $payslip->new_basic        = $payslip->basic ?? 0;
        $payslip->gross            = $payslip->grosspay;
        $payslip->gross_salary     = $payslip->grosspay;
        $payslip->grosssalary      = $payslip->grosspay;
        $payslip->totaldeduct      = $payslip->totaldeductions;

        // ---------- BANK & EXTRA INFO ----------
        $payslip->trust         = (float)($getP('trust') ?? 0);
        $payslip->taxable       = (float)($getP('taxableincome') ?? $getP('taxable') ?? 0);
        $payslip->bank          = $payslip->bank ?? $getP('bank') ?? $getP('bankname') ?? $getP('bank_name') ?? $getP('banques') ?? $getP('banque') ?? $getP('bank1') ?? null;
        $payslip->accountnumber = $payslip->accountnumber ?? $getP('accountnumber') ?? $getP('bank_account_number') ?? $getP('numero') ?? $getP('account') ?? $getP('alcnum') ?? $getP('account1') ?? $getP('account2') ?? $getP('account_number') ?? null;
        $payslip->branch        = $payslip->branch ?? $getP('branch') ?? $getP('branch1') ?? null;
        $payslip->bankname      = $payslip->bank;
        $payslip->alcnum        = $payslip->accountnumber;
    
        // Preserve the SSNIT string identity number safely without overwriting data properties
        $rawSsnit = $getP('ssnit') ?? $getP('ssnit12') ?? $getP('ssnit2') ?? $getP('ssnit_number') ?? $getP('ssnitno') ?? $getP('ssnit1a');
        if ((!isset($ssnit) || $ssnit === '-' || empty($ssnit)) && !empty($rawSsnit)) {
            $ssnit = (string) $rawSsnit;
        }
        $payslip->ssnit_number = $ssnit;
        $payslip->SSNIT        = $ssnit;
        $payslip->ghcard       = $getP('ghcard1') ?? $getP('ghcard') ?? $getP('ghana_card') ?? $getP('ghanacard') ?? null;

        // Cross-template compatibility aliases for Jay Kay and custom templates
        $payslip->basic_salary              = (float)($getP('basic_salary') ?? $payslip->BASIC_SALARY_GHC ?? $payslip->basic);
        $payslip->earned_basic_salary       = (float)($getP('earned_basic_salary') ?? $payslip->basic_earned);
        $payslip->days_worked               = $payslip->days_worked ?: ($getP('days_worked') ?? $getP('daysworked') ?? $payslip->workdays);
        $payslip->workdays                  = $payslip->days_worked;
        $payslip->total_hours_worked        = $payslip->days_worked;
        $payslip->gross_salary              = $payslip->grosspay;
        $payslip->take_home_pay             = $payslip->netpay;
        $payslip->ssnit_ee                  = $payslip->ssnitee;
        $payslip->total_deductions          = $payslip->totaldeductions;
        $payslip->overtime_tax              = $payslip->overtimetax;
        $payslip->surcharge_or_student_loan = $payslip->otherdeduction;
        $payslip->absentee_days             = $getP('absentee_days') ?? $getP('absent_days') ?? $getP('absentdays') ?? 0;
        $payslip->absent_deductions         = (float)($getP('absent_deductions') ?? $getP('absentdeductions') ?? $getP('absentee_deductions') ?? 0);
        $payslip->food_allowance            = (float)($getP('food_allowance') ?? $getP('foodallowance') ?? 0);
        $payslip->night_allowance           = (float)($getP('night_allowance') ?? $payslip->nightallowance ?? 0);
        $payslip->refund                    = (float)($getP('refund') ?? 0);

        $totalCash = $getP('total_cash_emolument')
            ?? $getP('totalcashemolument')
            ?? $getP('total_cash')
            ?? $getP('cash_emolument')
            ?? null;

        $totalAssessable = $getP('total_assessable_income')
            ?? $getP('totalassessableincome')
            ?? $getP('assessable_income')
            ?? null;

        $isTwelliumKumasi = ($clientDb === 'twellium' || str_contains($clientSlug, 'twellium-industrial-company-ghana') || str_contains($clientSlug, 'twellium'));
        $isShefer = ($clientDb === 'shefer' || str_contains($clientSlug, 'shefer') || str_contains($clientSlug, 'sheferplastics'));
        $payslip->client_dbname = $clientDb;
        $payslip->client_slug   = $clientSlug;
        $payslip->is_century    = ($clientDb === 'centurypay' || str_contains($clientDb, 'century') || str_contains($clientSlug, 'century'));

        if ($totalCash !== null && is_numeric($totalCash)) {
            $payslip->total_cash_emolument = round((float)$totalCash, 2);
        } elseif ($isTwelliumKumasi) {
            $payslip->total_cash_emolument = round(
                (float)($payslip->basic_earned ?? 0)
                + (float)($payslip->food_allowance ?? 0)
                + (float)($payslip->night_allowance ?? 0)
                + (float)($payslip->refund ?? 0)
                + (float)($payslip->allowance ?? 0),
                2
            );
        } elseif ($isShefer) {
            $totalOtVal = (float)($payslip->total_overtime ?? ($payslip->totalovertime ?? 0));
            $grossValCalc = (float)($payslip->grosspay ?? ($payslip->gross ?? 0));
            $payslip->total_cash_emolument = round(max(0, $grossValCalc - $totalOtVal), 2);
        } else {
            $payslip->total_cash_emolument = null;
        }

        if ($totalAssessable !== null && is_numeric($totalAssessable)) {
            $payslip->total_assessable_income = round((float)$totalAssessable, 2);
        } elseif ($isTwelliumKumasi && $payslip->total_cash_emolument !== null) {
            $payslip->total_assessable_income = round((float)$payslip->total_cash_emolument - (float)($payslip->deduction ?? 0), 2);
        } elseif ($isShefer) {
            $taxableIncome = $getP('taxable_income') ?? $getP('taxableincome') ?? $getP('taxable');
            $payslip->total_assessable_income = ($taxableIncome !== null && is_numeric($taxableIncome))
                ? round((float)$taxableIncome, 2)
                : (float)($payslip->taxable ?? ($payslip->total_cash_emolument ?? 0));
        } else {
            $payslip->total_assessable_income = null;
        }

        // Shefer specific attributes & allowances
        $payslip->no_of_days_worked  = $payslip->days_worked;
        $payslip->absent_without_pay = (float)($payslip->absent_deduction ?? ($payslip->absent_deductions ?? 0));
        $payslip->fixedot            = (float)($getP('fixedot') ?? $getP('fixed_overtime') ?? 0);
        $payslip->food               = (float)($getP('food') ?? $getP('food_allowance') ?? 0);
        $payslip->airtime            = (float)($getP('airtime') ?? $getP('airtime_allowance') ?? 0);
        $payslip->medical            = (float)($getP('medical') ?? $getP('medical_allowance') ?? 0);
        $payslip->responseallo       = (float)($getP('responseallo') ?? $getP('responsibility_allowance') ?? $getP('response_allowance') ?? 0);
        $payslip->salaryloan         = (float)($getP('salaryloan') ?? $getP('salary_loan') ?? $getP('loan') ?? 0);

        // Melcom specific attributes & Saturday OT integer format
        $isMelcom = ($clientDb === 'melcom' || str_contains($clientSlug, 'melcom'));
        if ($isMelcom) {
            $melcomSatOt = $getP('Saturday OT HRS') 
                ?? $getP('Saturday_OT_HRS') 
                ?? $getP('saturday_ot_hrs') 
                ?? $getP('sat_ot_hrs') 
                ?? $getP('weekendOT') 
                ?? $payslip->weekendOT 
                ?? $payslip->saturday_hours;
            $satOtInt = (int)round((float)($melcomSatOt ?? 0));
            $payslip->weekendOT        = $satOtInt;
            $payslip->weekendOT_hours  = $satOtInt;
            $payslip->saturday_hours   = $satOtInt;
            $payslip->saturday_ot_hrs  = $satOtInt;
            $payslip->sat_ot_hrs       = $satOtInt;
        }

        // Melcom specific attributes & Saturday OT integer format
        $isMelcom = ($clientDb === 'melcom' || str_contains($clientSlug, 'melcom'));
        if ($isMelcom) {
            $melcomSatOt = $getP('Saturday OT HRS') 
                ?? $getP('Saturday_OT_HRS') 
                ?? $getP('saturday_ot_hrs') 
                ?? $getP('sat_ot_hrs') 
                ?? $getP('weekendOT') 
                ?? $payslip->weekendOT 
                ?? $payslip->saturday_hours;
            $satOtInt = (int)round((float)($melcomSatOt ?? 0));
            $payslip->weekendOT        = $satOtInt;
            $payslip->weekendOT_hours  = $satOtInt;
            $payslip->saturday_hours   = $satOtInt;
            $payslip->saturday_ot_hrs  = $satOtInt;
            $payslip->sat_ot_hrs       = $satOtInt;
        }

        $payslip->saturdays_worked          = $getP('saturdays_worked') ?? $getP('saturdaysworked') ?? 0;
        $payslip->saturday_amount           = (float)($getP('saturday_amount') ?? $payslip->saturdayovertime ?? 0);
        $payslip->overtime_hours            = $getP('overtime_hours') ?? $getP('overtimehrs') ?? 0;
        $payslip->overtime_amount           = (float)($getP('overtime_amount') ?? $payslip->overtime ?? 0);
        $commEarned = $getP('commission_earned') ?? $getP('commissionearned') ?? $getP('commission') ?? $getP('bonus') ?? 0;
        $commTax    = $getP('commission_tax') ?? $getP('commissiontax') ?? $getP('bonustax') ?? 0;
        $commFinal  = $getP('commission_final') ?? $getP('commissionfinal') ?? $getP('bonusfinal') ?? 0;

        $payslip->commission_earned = (float)$commEarned;
        $payslip->commission        = (float)$commEarned;
        $payslip->bonus             = (float)$commEarned;

        $payslip->commission_tax    = (float)$commTax;
        $payslip->commissiontax     = (float)$commTax;
        $payslip->bonustax          = (float)$commTax;

        $payslip->commission_final  = (float)$commFinal;
        $payslip->bonusfinal        = (float)$commFinal;

        // Transsion BFA / Burkina Faso statutory deductions & payroll items
        $isTransburkina = str_contains($client->client_dbname ?? '', 'transburkina') 
            || str_contains($client->slug ?? '', 'transburkina') 
            || str_contains($client->slug ?? '', 'transsion-bfa') 
            || str_contains($client->client_dbname ?? '', 'transsionbfa') 
            || str_contains($client->short_name ?? '', 'burkina');

        $cnss = (float)(
            $getP('cnsssalaire') 
            ?? $getP('cnss') 
            ?? $getP('cnss_salaire') 
            ?? $getP('cnssexonere') 
            ?? $getP('cnss_exonere')
            ?? $getP('cnss_ee')
            ?? 0
        );
        if ($cnss == 0 && $isTransburkina && ($payslip->basic ?? 0) > 0) {
            $cnss = round((float)$payslip->basic * 0.055, 2);
        }
        $payslip->cnss = $cnss;

        $fsp = (float)(
            $getP('wht') 
            ?? $getP('fsp') 
            ?? $getP('1% fsp') 
            ?? $getP('fonds_de_soutien_patriotique') 
            ?? $getP('soutien_patriotique')
            ?? 0
        );
        if ($fsp == 0 && $isTransburkina) {
            $napBase = (float)($getP('nap') ?? 0);
            $finalNet = (float)($getP('finalnetpay') ?? 0);
            if ($napBase > 0 && $finalNet > 0 && $napBase > $finalNet) {
                $fsp = round($napBase - $finalNet, 2);
            } elseif ($napBase > 0) {
                $fsp = round($napBase * 0.01, 2);
            }
        }
        $payslip->fsp = $fsp;
        $payslip->wht = $fsp;

        $iuts = (float)(
            $getP('iutsnet') 
            ?? $getP('iuts_net') 
            ?? $getP('iutssalaire') 
            ?? $getP('iuts') 
            ?? $getP('iutsimpos') 
            ?? 0
        );
        if ($iuts == 0 && $isTransburkina && $grossVal > 0 && ($getP('nap') !== null || $getP('finalnetpay') !== null)) {
            $napVal = (float)($getP('nap') ?? ((float)$getP('finalnetpay') + $fsp));
            $otherD = (float)($getP('otherdeduct') ?? 0) + (float)($getP('lateness') ?? 0) + (float)($getP('casual') ?? 0);
            $calcIuts = round($grossVal - $cnss - $napVal - $otherD, 2);
            if ($calcIuts > 0) {
                $iuts = $calcIuts;
            }
        }
        $payslip->iuts = $iuts;

        $payslip->lwork       = (float)($getP('lwork') ?? $getP('legalworkdays') ?? $getP('legal_work_days') ?? 0);
        $payslip->acwork      = (float)($getP('acwork') ?? $getP('actualwork') ?? $getP('actual_work_days') ?? 0);
        $payslip->kpiindex    = $getP('kpiindex') ?? $getP('kpi_index') ?? null;
        $payslip->overtimes   = (float)($getP('overtimes') ?? $getP('overtime') ?? 0);
        $payslip->housing     = (float)($getP('housing') ?? 0);
        $payslip->work        = (float)($getP('work') ?? 0);
        $payslip->kpiactual   = (float)($getP('kpiactual') ?? $getP('kpistandard') ?? 0);
        $payslip->progra      = (float)($getP('progra') ?? 0);
        $payslip->salescomm   = (float)($getP('salescomm') ?? 0);
        $payslip->lateness    = (float)($getP('lateness') ?? 0);
        $payslip->casual      = (float)($getP('casual') ?? 0);
        $payslip->otherdeduct = (float)($getP('otherdeduct') ?? 0);
        $payslip->nap         = (float)($getP('nap') ?? 0);
        $payslip->finalnetpay = (float)($getP('finalnetpay') ?? 0);

        $cnssNoVal = $getP('cnssno') ?? $getP('cnss_no') ?? $getP('cnssnum') ?? $ssnit ?? '-';
        if (!empty($cnssNoVal) && $cnssNoVal !== '-') {
            $payslip->cnssno       = (string)$cnssNoVal;
            $payslip->ssnit_number = (string)$cnssNoVal;
            $payslip->SSNIT        = (string)$cnssNoVal;
        } else {
            $payslip->cnssno = '-';
        }

        if ($isTransburkina) {
            $payslip->ssnitee          = $payslip->cnss;
            $payslip->paye             = $payslip->iuts;
            $payslip->totaldeductions  = round($payslip->cnss + $payslip->iuts + $payslip->fsp + $payslip->otherdeduct + $payslip->lateness + $payslip->casual, 2);
            $payslip->total_deductions = $payslip->totaldeductions;
            $payslip->totaldeduction   = $payslip->totaldeductions;
            if ($payslip->finalnetpay > 0) {
                $payslip->netpay        = $payslip->finalnetpay;
                $payslip->take_home_pay = $payslip->finalnetpay;
            } elseif ($payslip->nap > 0) {
                $payslip->netpay        = round($payslip->nap - $payslip->fsp, 2);
                $payslip->take_home_pay = $payslip->netpay;
            }
        }

        return $payslip;
    }

    public function index(Request $request, string $clientSlug)
    {
        $client = $this->resolveClient($clientSlug);

        $month = $request->input('month', Carbon::now()->format('Y-m'));
        $date = Carbon::createFromFormat('Y-m', $month);
        $formattedMonth = $date->format('F Y');
        $tableName = $this->getTableName($client, $date);

        if (!Schema::hasTable($tableName)) {
            return Inertia::render('Payslips/Index', [
                'clientSlug'     => $clientSlug,
                'client'         => $client,
                'month'          => $month,
                'formattedMonth' => $formattedMonth,
                'employees'      => collect(),
                'flash'          => ['error' => "No payslip data available for {$formattedMonth}"],
            ]);
        }

        [$staffIdField, $nameField] = $this->detectColumns($tableName, $client);

        $employees = DB::table($tableName)
            ->select(
                DB::raw("CAST(`{$staffIdField}` AS CHAR) as staff_id"),
                DB::raw("COALESCE(CAST(`{$nameField}` AS CHAR), '-') as name")
            )
            ->orderBy($nameField)
            ->get();

        return Inertia::render('Payslips/Index', [
            'clientSlug'     => $clientSlug,
            'client'         => $client,
            'month'          => $month,
            'formattedMonth' => $formattedMonth,
            'employees'      => $employees,
        ]);
    }

    public function view(Request $request, string $clientSlug, string $month, string $staffId)
    {
        $client = $this->resolveClient($clientSlug);
        $date = Carbon::createFromFormat('Y-m', $month);
        $formattedMonth = $date->format('F Y');
        $tableName = $this->getTableName($client, $date);

        if (!Schema::hasTable($tableName)) {
            return Inertia::render('Payslips/Index', [
                'clientSlug'     => $clientSlug,
                'client'         => $client,
                'month'          => $month,
                'formattedMonth' => $formattedMonth,
                'employees'      => collect(),
                'flash'          => ['error' => "No data for {$formattedMonth}"],
            ]);
        }

        [$staffIdField, $nameField] = $this->detectColumns($tableName, $client);

        $payslip = $this->getPayslipQuery($tableName, $staffIdField)
            ->where("b.{$staffIdField}", $staffId)
            ->first();

        if (!$payslip) {
            $employees = DB::table($tableName)
                ->select(
                    DB::raw("`{$staffIdField}` as staff_id"),
                    DB::raw("`{$nameField}` as name")
                )
                ->orderBy('name')
                ->get();

            return Inertia::render('Payslips/Index', [
                'clientSlug'     => $clientSlug,
                'client'         => $client,
                'month'          => $month,
                'formattedMonth' => $formattedMonth,
                'employees'      => $employees,
                'flash'          => ['error' => "No payslip found for Staff ID: {$staffId}"],
            ]);
        }

        $ssnit = DB::table('ssnit')->where('staffid', $staffId)->value('ssnit1a') ?? '-';
        $payslip = $this->normalizePayslip($payslip, $client, $ssnit);

        $bankRecord = DB::table('bankdetails')->where('employid', $staffId)->first();
        if ($bankRecord) {
            if (empty($payslip->bank) || $payslip->bank === '-') {
                $payslip->bank = (!empty($bankRecord->bank) && $bankRecord->bank !== '-') ? $bankRecord->bank : ($payslip->bank ?? '-');
                $payslip->bankname = $payslip->bank;
            }
            if (empty($payslip->accountnumber) || $payslip->accountnumber === '-') {
                $payslip->accountnumber = (!empty($bankRecord->account) && $bankRecord->account !== '-') ? $bankRecord->account : ($payslip->accountnumber ?? '-');
                $payslip->alcnum = $payslip->accountnumber;
            }
            if (empty($payslip->branch) || $payslip->branch === '-') {
                $payslip->branch = (!empty($bankRecord->branch) && $bankRecord->branch !== '-') ? $bankRecord->branch : ($payslip->branch ?? '-');
            }
        }

        $employees = DB::table($tableName)
            ->select(
                DB::raw("`{$staffIdField}` as staff_id"),
                DB::raw("`{$nameField}` as name")
            )
            ->orderBy('name')
            ->get();

        return Inertia::render('Payslips/Index', [
            'clientSlug'     => $clientSlug,
            'client'         => $client,
            'payslip'        => $payslip,
            'month'          => $month,
            'formattedMonth' => $formattedMonth,
            'employees'      => $employees,
            'customColumns'  => \App\Models\PayrollColumn::getPayslipColumns($client->client_dbname ?? ''),
            'columnLabels'   => \App\Models\PayrollColumn::getColumnLabelsMap($client->client_dbname ?? ''),
        ]);
    }

    public function publicView(Request $request, string $clientSlug, string $month, string $staffId)
    {
        return $this->generatePayslipPdf($request, $clientSlug, $month, $staffId, false);
    }

    public function download(Request $request, string $clientSlug, string $month, string $staffId)
    {
        $isDownload = $request->boolean('download', true) && !$request->has('stream');
        return $this->generatePayslipPdf($request, $clientSlug, $month, $staffId, $isDownload);
    }

    private function generatePayslipPdf(Request $request, string $clientSlug, string $month, string $staffId, bool $isDownload = false)
    {
        try {
            $client = $this->resolveClient($clientSlug);
            $date = Carbon::parse($month);
            $formattedMonth = $date->format('F Y');
            $tableName = $this->getTableName($client, $date);

            if (!Schema::hasTable($tableName)) {
                Log::channel('single')->warning("[PAYSLIP-SINGLE] Table not found: {$tableName} for client {$clientSlug} and month {$month}");
                return response()->json(['error' => "No payroll data available for {$formattedMonth} (table '{$tableName}' not found)"], 404);
            }

            [$staffIdField, $nameField] = $this->detectColumns($tableName, $client);

            $payslip = $this->getPayslipQuery($tableName, $staffIdField)
                ->where("b.{$staffIdField}", $staffId)
                ->first();

            if (!$payslip) {
                // Fallback: search with trimmed / lowercase staff ID
                $payslip = $this->getPayslipQuery($tableName, $staffIdField)
                    ->whereRaw("TRIM(LOWER(b.`{$staffIdField}`)) = ?", [trim(strtolower($staffId))])
                    ->first();
            }

            if (!$payslip) {
                return response()->json(['error' => "Payslip not found for employee '{$staffId}' in {$formattedMonth}"], 404);
            }

            $ssnit = DB::table('ssnit')->where('staffid', $staffId)->value('ssnit1a') ?? '-';
            $payslip = $this->normalizePayslip($payslip, $client, $ssnit);

            $bankRecord = DB::table('bankdetails')->where('employid', $staffId)->first();
            $bankData = [
                'bankname' => (!empty(data_get($bankRecord, 'bank')) && data_get($bankRecord, 'bank') !== '-') ? data_get($bankRecord, 'bank') : ($payslip->bank ?? '-'),
                'name'     => (!empty(data_get($bankRecord, 'name')) && data_get($bankRecord, 'name') !== '-') ? data_get($bankRecord, 'name') : ($payslip->name ?? '-'),
                'alcnum'   => (!empty(data_get($bankRecord, 'account')) && data_get($bankRecord, 'account') !== '-') ? data_get($bankRecord, 'account') : ($payslip->accountnumber ?? '-'),
                'branch'   => (!empty(data_get($bankRecord, 'branch')) && data_get($bankRecord, 'branch') !== '-') ? data_get($bankRecord, 'branch') : ($payslip->branch ?? '-'),
            ];

            $view = $this->resolvePayslipView($client);
            $customColumns = \App\Models\PayrollColumn::getPayslipColumns($client->client_dbname ?? '');
            $columnLabels  = \App\Models\PayrollColumn::getColumnLabelsMap($client->client_dbname ?? '');
            $columnLabels  = \App\Models\PayrollColumn::getColumnLabelsMap($client->client_dbname ?? '');

            $pdf = Pdf::loadView($view, [
                'payslip'        => $payslip,
                'formattedMonth' => $formattedMonth,
                'ssnit'          => $ssnit,
                'bank'           => $bankData,
                'customColumns'  => $customColumns,
                'columnLabels'   => $columnLabels,
            ]);

            $safeStaffId = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $staffId);
            $filename = "{$client->short_name}_Payslip_{$safeStaffId}_{$month}.pdf";

            if ($isDownload || $request->query('download') === '1') {
                return $pdf->download($filename);
            }

            return $pdf->stream($filename);
        } catch (\Throwable $e) {
            Log::channel('single')->error("[PAYSLIP-SINGLE] Failed generating PDF for {$clientSlug}/{$staffId}: " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());
            return response()->json(['error' => 'Failed to generate payslip: ' . $e->getMessage()], 500);
        }
    }

    public function sendEmail(string $clientSlug, Request $request)
    {
        set_time_limit(0);
        ini_set('memory_limit', '512M');

        $diagLog = function (string $msg) {
            Log::channel('single')->error('[PAYSLIP-EMAIL] ' . $msg);
        };

        try {
            $client = $this->resolveClient($clientSlug);

            $month    = $request->input('month');
            $staffIds = $request->input('staff_ids', []);

            if (empty($staffIds)) {
                $diagLog("No staff_ids provided. Payload: " . json_encode($request->all()));
                return response()->json([
                    'success' => false,
                    'sent' => 0,
                    'failed' => 0,
                    'message' => 'No employees selected',
                ], 200);
            }

            $date           = Carbon::createFromFormat('Y-m', $month);
            $formattedMonth = $date->format('F Y');
            $tableName      = $this->getTableName($client, $date);

            if (!Schema::hasTable($tableName)) {
                $diagLog("Table {$tableName} does not exist for client {$clientSlug}, month {$month}");
                return response()->json([
                    'success' => false,
                    'sent' => 0,
                    'failed' => count($staffIds),
                    'message' => "No data for {$formattedMonth}",
                ], 200);
            }

            [$staffIdField, $nameField] = $this->detectColumns($tableName, $client);

            $view = $this->resolvePayslipView($client);
            $customColumns = \App\Models\PayrollColumn::getPayslipColumns($client->client_dbname ?? '');
            $columnLabels  = \App\Models\PayrollColumn::getColumnLabelsMap($client->client_dbname ?? '');

            $payslips = $this->getPayslipQuery($tableName, $staffIdField)
                ->whereIn("b.{$staffIdField}", $staffIds)
                ->get()
                ->keyBy($staffIdField);

            $employees = DB::table('newemployeedata')
                ->whereIn('staffid', $staffIds)
                ->select('staffid', 'employeename', 'email')
                ->get()
                ->keyBy('staffid');

            $ssnits = DB::table('ssnit')
                ->whereIn('staffid', $staffIds)
                ->pluck('ssnit1a', 'staffid');

            $banks = DB::table('bankdetails')
                ->whereIn('employid', $staffIds)
                ->get()
                ->keyBy('employid');

            $sentCount    = 0;
            $failedCount  = 0;
            $noEmailCount = 0;
            $details      = [];

            foreach ($staffIds as $id) {
                $payslip  = $payslips->get($id);
                $employee = $employees->get($id);

                if (!$payslip) {
                    $diagLog("No payslip row for staff ID {$id} in table {$tableName}");
                    $details[] = ['id' => $id, 'status' => 'failed', 'reason' => 'no_payslip'];
                    $failedCount++;
                    continue;
                }

                $email = $employee?->email ?? null;
                if (!$email) {
                    $diagLog("No email on file for staff ID {$id} (employee record " . ($employee ? 'found, email blank' : 'not found in newemployeedata') . ")");
                    $details[] = ['id' => $id, 'status' => 'no_email', 'reason' => $employee ? 'blank_email' : 'no_employee_record'];
                    $noEmailCount++;
                    continue;
                }

                $name       = $employee?->employeename ?? 'Employee';
                $bankRecord = $banks->get($id);

                $bankData = [
                    'bankname' => data_get($bankRecord, 'bank',    '-'),
                    'name'     => data_get($bankRecord, 'name',    '-'),
                    'alcnum'   => data_get($bankRecord, 'account', '-'),
                    'branch'   => data_get($bankRecord, 'branch',  '-'),
                ];

                $payslip = $this->normalizePayslip($payslip, $client, $ssnits->get($id) ?? '-');

                try {
                    $pdf = Pdf::loadView($view, [
                        'payslip'        => $payslip,
                        'formattedMonth' => $formattedMonth,
                        'ssnit'          => $ssnits->get($id) ?? '-',
                        'bank'           => $bankData,
                        'customColumns'  => $customColumns,
                        'columnLabels'   => $columnLabels,
                        'columnLabels'   => $columnLabels,
                    ]);

                    $pdfContent = $pdf->output();

                    $downloadUrl = route('payslips.download', [
                        'client'  => $clientSlug,
                        'month'   => $month,
                        'staffId' => $id,
                    ]);

                    $emailBody = "Dear {$name},\n\nYour {$client->short_name} payslip for {$formattedMonth} is ready.\n\nStaff ID: {$id}\nMonth: {$formattedMonth}\n\nPlease find your PDF payslip attached to this email.\n\nYou can also download your payslip directly:\n{$downloadUrl}\n\nThank you.";

                    Mail::raw(
                        $emailBody,
                        function ($message) use ($email, $name, $client, $formattedMonth, $pdfContent, $id, $date) {
                            $message->to($email)
                                ->subject("[Staff ID: {$id}] {$client->short_name} Payslip - {$formattedMonth}")
                                ->attachData(
                                    $pdfContent,
                                    "{$id}_{$client->short_name}_Payslip_{$date->format('Y-m')}.pdf",
                                    ['mime' => 'application/pdf']
                                );
                        }
                    );

                    $sentCount++;
                    $details[] = ['id' => $id, 'status' => 'sent'];

                    unset($pdf, $pdfContent);
                    gc_collect_cycles();

                } catch (\Throwable $e) {
                    $diagLog("Email FAILED for {$email} (Staff ID {$id}): " . $e->getMessage() . " | " . $e->getFile() . ':' . $e->getLine());
                    $details[] = ['id' => $id, 'status' => 'failed', 'reason' => $e->getMessage()];
                    $failedCount++;
                }
            }

            $diagLog("Batch complete for {$clientSlug} {$month}: sent={$sentCount} noEmail={$noEmailCount} failed={$failedCount} staffIds=" . implode(',', $staffIds));

            return response()->json([
                'success'      => $failedCount === 0,
                'sent'         => $sentCount,
                'no_email'     => $noEmailCount,
                'failed'       => $failedCount,
                'message'      => "Sent {$sentCount}, {$noEmailCount} skipped (no email), {$failedCount} failed.",
                'details'      => $details,
            ], 200);

        } catch (\Throwable $e) {
            Log::channel('single')->error('[PAYSLIP-EMAIL] FATAL: ' . $e->getMessage() . ' | ' . $e->getFile() . ':' . $e->getLine());

            return response()->json([
                'success' => false,
                'sent'    => 0,
                'failed'  => count($request->input('staff_ids', [])),
                'message' => 'Server error: ' . $e->getMessage(),
            ], 200);
        }
    }

    public function sendSms(string $clientSlug, Request $request)
    {
        set_time_limit(0);
        ini_set('memory_limit', '512M');

        try {
            $client = $this->resolveClient($clientSlug);

            $month    = $request->input('month');
            $staffIds = array_values(array_filter((array) $request->input('staff_ids', [])));

            if (empty($staffIds)) {
                return response()->json([
                    'success'  => false,
                    'sent'     => 0,
                    'no_phone' => 0,
                    'failed'   => 0,
                    'message'  => 'No employees selected',
                ], 200);
            }

            $date           = Carbon::createFromFormat('Y-m', $month);
            $formattedMonth = $date->format('F Y');

            $contacts = DB::table('employeecontact')
                ->whereIn('staffid', $staffIds)
                ->pluck('phone', 'staffid');

            $employees = DB::table('newemployeedata')
                ->whereIn('staffid', $staffIds)
                ->get()
                ->keyBy('staffid');

            $apiKey   = (string) config('services.mnotify.api_key', config('services.mnotify.key'));
            $senderId = (string) config('services.mnotify.sender_id', 'SBPAFRICA');

            // For Twellium GH, fetch PIN codes from userstwi table
            $isTwellium = $client->client_dbname === 'twellium';
            $pinCodes   = collect();
            if ($isTwellium) {
                $pinCodes = DB::table('userstwi')
                    ->whereIn('staff_id', $staffIds)
                    ->pluck('password', 'staff_id');
            }

            $sentCount    = 0;
            $failedCount  = 0;
            $noPhoneCount = 0;
            $details      = [];

            foreach ($staffIds as $id) {
                $employee = $employees->get($id);
                $phone = $contacts->get($id)
                    ?? $employee?->phone
                    ?? $employee?->phonenumber
                    ?? $employee?->contact
                    ?? null;

                if (!$phone) {
                    $noPhoneCount++;
                    $details[] = ['id' => $id, 'status' => 'no_phone', 'reason' => 'No phone number on file'];
                    continue;
                }

                $cleanPhone = preg_replace('/\D/', '', (string)$phone);
                if (str_starts_with($cleanPhone, '0') && strlen($cleanPhone) === 10) {
                    $formattedPhone = '+233' . substr($cleanPhone, 1);
                } elseif (str_starts_with($cleanPhone, '233') && strlen($cleanPhone) === 12) {
                    $formattedPhone = '+' . $cleanPhone;
                } else {
                    $formattedPhone = '+' . $cleanPhone;
                }

                $name = $employee?->employeename ?? 'Employee';
                $downloadUrl = route('payslips.download', [
                    'client'  => $clientSlug,
                    'month'   => $month,
                    'staffId' => $id,
                ]);

                $msgText = "Dear {$name}, your {$client->short_name} payslip for {$formattedMonth} is ready.\nStaff ID: {$id}";

                // Append PIN code for Twellium GH employees
                if ($isTwellium && $pinCodes->has($id)) {
                    $msgText .= "\nPIN: {$pinCodes->get($id)}";
                }

                $msgText .= "\nDownload Payslip: {$downloadUrl}";

                try {
                    $response = Http::withoutVerifying()->timeout(15)->withHeaders([
                        'Content-Type' => 'application/json',
                        'Accept'       => 'application/json',
                    ])->post("https://api.mnotify.com/api/sms/quick?key=" . urlencode($apiKey), [
                        'recipient'     => [$formattedPhone],
                        'sender'        => $senderId,
                        'message'       => $msgText,
                        'is_schedule'   => false,
                        'schedule_date' => '',
                    ]);

                    if ($response->successful()) {
                        $data = $response->json();
                        $status = strtolower((string)($data['status'] ?? ''));
                        $code = (string)($data['code'] ?? ($data['response_code'] ?? ''));
                        if ($status === 'success' || $code === '1000' || $code === '200' || $code === '2000') {
                            $sentCount++;
                            $details[] = ['id' => $id, 'status' => 'sent'];
                            continue;
                        }
                    }

                    // Fallback: legacy HTTP endpoint
                    $fallback = Http::withoutVerifying()->timeout(15)->get('http://apps.mnotify.net/smsapi', [
                        'key'       => $apiKey,
                        'to'        => $formattedPhone,
                        'msg'       => $msgText,
                        'sender_id' => $senderId,
                    ]);

                    if ($fallback->successful() || str_contains(strtolower($fallback->body()), '1000') || str_contains(strtolower($fallback->body()), 'success')) {
                        $sentCount++;
                        $details[] = ['id' => $id, 'status' => 'sent'];
                    } else {
                        $failedCount++;
                        $details[] = ['id' => $id, 'status' => 'failed', 'reason' => 'SMS gateway returned error'];
                    }
                } catch (\Throwable $e) {
                    $failedCount++;
                    $details[] = ['id' => $id, 'status' => 'failed', 'reason' => $e->getMessage()];
                }
            }

            return response()->json([
                'success'  => $failedCount === 0,
                'sent'     => $sentCount,
                'no_phone' => $noPhoneCount,
                'failed'   => $failedCount,
                'message'  => "Sent {$sentCount} SMS, {$noPhoneCount} skipped (no phone), {$failedCount} failed.",
                'details'  => $details,
            ], 200);

        } catch (\Throwable $e) {
            Log::channel('single')->error('[PAYSLIP-SMS] FATAL: ' . $e->getMessage());

            return response()->json([
                'success'  => false,
                'sent'     => 0,
                'no_phone' => 0,
                'failed'   => count($request->input('staff_ids', [])),
                'message'  => 'Server error: ' . $e->getMessage(),
            ], 200);
        }
    }

    public function downloadMultiple(string $clientSlug, Request $request)
    {
        @set_time_limit(0);
        @ini_set('max_execution_time', '0');
        @ini_set('memory_limit', '1024M');
        if (function_exists('apache_setenv')) {
            @apache_setenv('no-gzip', '1');
        }
        @ini_set('zlib.output_compression', 'Off');

        try {
            $mode    = $request->input('mode', 'direct');
            $batchId = (string) $request->input('batch_id', '');
            $month   = $request->input('month');

            if (!$month) {
                return response()->json(['error' => 'Month is required'], 400);
            }

            $client    = $this->resolveClient($clientSlug);
            $safeShort = preg_replace('/[^A-Za-z0-9_-]/', '_', $client->short_name);

            // ---------- DIRECT MODE: Generate all PDFs and stream ZIP in 1 request ----------
            if ($mode === 'direct' || empty($batchId)) {
                // Parse staff IDs flexibly from standard array, JSON string, or 'all'
                $rawStaffIds = $request->input('staff_ids');
                if (empty($rawStaffIds) && $request->has('staff_ids_json')) {
                    $rawStaffIds = json_decode((string)$request->input('staff_ids_json'), true);
                }
                if (is_string($rawStaffIds)) {
                    $rawStaffIds = json_decode($rawStaffIds, true) ?: explode(',', $rawStaffIds);
                }
                $staffIds = array_values(array_filter((array) $rawStaffIds));

                $date           = Carbon::parse($month);
                $formattedMonth = $date->format('F Y');
                $tableName      = $this->getTableName($client, $date);

                if (!Schema::hasTable($tableName)) {
                    return response()->json(['error' => "No payroll data found for {$formattedMonth}"], 404);
                }

                [$staffIdField] = $this->detectColumns($tableName, $client);
                $view           = $this->resolvePayslipView($client);
                $customColumns  = \App\Models\PayrollColumn::getPayslipColumns($client->client_dbname ?? '');
                $columnLabels   = \App\Models\PayrollColumn::getColumnLabelsMap($client->client_dbname ?? '');

                if (empty($staffIds) || $request->boolean('all')) {
                    $staffIds = DB::table($tableName)->pluck($staffIdField)->toArray();
                }

                if (empty($staffIds)) {
                    return response()->json(['error' => 'No employees selected'], 400);
                }

                $payslips = $this->getPayslipQuery($tableName, $staffIdField)
                    ->whereIn("b.{$staffIdField}", $staffIds)
                    ->get()
                    ->keyBy($staffIdField);
                $ssnits   = DB::table('ssnit')->whereIn('staffid', $staffIds)->pluck('ssnit1a', 'staffid');
                $banks    = DB::table('bankdetails')->whereIn('employid', $staffIds)->get()->keyBy('employid');

                $logoPath = public_path('images/sbpafricalogo.png');
                $cachedLogoData = file_exists($logoPath) ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath)) : null;

                $format = $request->input('format', 'pdf');

                // 3 payslips per page bulk PDF download
                if ($format !== 'zip') {
                    $preparedData = [];
                    foreach ($staffIds as $id) {
                        $payslip = $payslips->get($id);
                        if (!$payslip) continue;

                        $ssnit   = $ssnits->get($id) ?? '-';
                        $payslip = $this->normalizePayslip($payslip, $client, $ssnit);
                        $bank    = $banks->get($id);

                        $preparedData[] = [
                            'payslip' => $payslip,
                            'bank'    => [
                                'bankname' => (!empty(data_get($bank, 'bank')) && data_get($bank, 'bank') !== '-') ? data_get($bank, 'bank') : ($payslip->bank ?? '-'),
                                'name'     => (!empty(data_get($bank, 'name')) && data_get($bank, 'name') !== '-') ? data_get($bank, 'name') : ($payslip->name ?? '-'),
                                'alcnum'   => (!empty(data_get($bank, 'account')) && data_get($bank, 'account') !== '-') ? data_get($bank, 'account') : ($payslip->accountnumber ?? '-'),
                                'branch'   => (!empty(data_get($bank, 'branch')) && data_get($bank, 'branch') !== '-') ? data_get($bank, 'branch') : ($payslip->branch ?? '-'),
                            ],
                            'ssnit'   => $ssnit,
                        ];
                    }

                    if (empty($preparedData)) {
                        return response()->json(['error' => 'No payslips found for selected employees.'], 404);
                    }

                    $bulkView = $this->resolveBulkPayslipView($client);
                    $payslipsPerPage = in_array($bulkView, [
                        'payslip.civ-bulk-pdf',
                        'payslip.togo-bulk-pdf',
                        'payslip.transburkina-bulk-pdf',
                    ], true) ? 1 : 3;

                    // For up to 90 employees: generate a single bulk PDF directly
                    if (count($preparedData) <= 90) {
                        $chunks = array_chunk($preparedData, $payslipsPerPage);
                        $pdf = Pdf::loadView($bulkView, [
                            'chunks'         => $chunks,
                            'formattedMonth' => $formattedMonth,
                            'logoData'       => $cachedLogoData,
                            'client'         => $client,
                            'customColumns'  => $customColumns,
                        'columnLabels'   => $columnLabels,
                            'columnLabels'   => $columnLabels,
                        ])->setOptions([
                            'isRemoteEnabled' => false,
                            'isFontSubsettingEnabled' => false,
                            'defaultFont' => 'Helvetica',
                        ])->setPaper('a4', 'portrait');

                        $filename = "{$safeShort}_Bulk_Payslips_{$month}.pdf";
                        return $pdf->download($filename);
                    }

                    // For large employee sets (> 90 employees): batch into safe-sized PDFs
                    // and package into a ZIP to guarantee memory safety (< 90MB peak RAM) and 0 timeout crashes on cPanel
                    $tempDir = storage_path('app/tmp/bulk_pdf_' . uniqid());
                    if (!is_dir($tempDir)) {
                        @mkdir($tempDir, 0775, true);
                    }
                    $zipPath = storage_path('app/tmp/bulk_payslips_' . uniqid() . '.zip');
                    $zip     = new ZipArchive();
                    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                        return response()->json(['error' => 'Cannot create temporary ZIP file.'], 500);
                    }

                    $bulkBatches = array_chunk($preparedData, 60);
                    $tempFiles   = [];
                    $batchNum    = 1;

                    try {
                        foreach ($bulkBatches as $batchItems) {
                            $startIdx    = ($batchNum - 1) * 60 + 1;
                            $endIdx      = $startIdx + count($batchItems) - 1;
                            $batchChunks = array_chunk($batchItems, $payslipsPerPage);

                            $pdf = Pdf::loadView($bulkView, [
                                'chunks'         => $batchChunks,
                                'formattedMonth' => $formattedMonth,
                                'logoData'       => $cachedLogoData,
                                'client'         => $client,
                                'customColumns'  => $customColumns,
                        'columnLabels'   => $columnLabels,
                                'columnLabels'   => $columnLabels,
                            ])->setOptions([
                                'isRemoteEnabled' => false,
                                'isFontSubsettingEnabled' => false,
                                'defaultFont' => 'Helvetica',
                            ])->setPaper('a4', 'portrait');

                            $partFileName = "{$safeShort}_Bulk_Payslips_{$month}_Part{$batchNum}_Staff_{$startIdx}_to_{$endIdx}.pdf";
                            $partFilePath = $tempDir . DIRECTORY_SEPARATOR . $partFileName;

                            file_put_contents($partFilePath, $pdf->output());
                            $zip->addFile($partFilePath, $partFileName);
                            $tempFiles[] = $partFilePath;

                            unset($pdf);
                            gc_collect_cycles();
                            $batchNum++;
                        }
                        $zip->close();
                    } finally {
                        foreach ($tempFiles as $f) {
                            if (file_exists($f)) @unlink($f);
                        }
                        if (is_dir($tempDir)) @rmdir($tempDir);
                    }

                    if (!file_exists($zipPath) || filesize($zipPath) === 0) {
                        if (file_exists($zipPath)) @unlink($zipPath);
                        return response()->json(['error' => 'No bulk payslip files could be created.'], 500);
                    }

                    return response()->download($zipPath, "{$safeShort}_Bulk_Payslips_{$month}.zip", [
                        'Content-Type'        => 'application/zip',
                        'Content-Disposition' => "attachment; filename=\"{$safeShort}_Bulk_Payslips_{$month}.zip\"",
                        'Cache-Control'       => 'no-store, no-cache, must-revalidate, max-age=0',
                        'Pragma'              => 'no-cache',
                    ])->deleteFileAfterSend(true);
                }

                $tempDir = storage_path('app/tmp/bulk_' . uniqid());
                if (!is_dir($tempDir)) {
                    @mkdir($tempDir, 0775, true);
                }

                $zipPath = storage_path('app/tmp/payslips_direct_' . uniqid() . '.zip');
                $zip     = new ZipArchive();

                if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                    return response()->json(['error' => 'Cannot create temporary ZIP file.'], 500);
                }

                $generated = 0;
                $tempPdfFiles = [];

                try {
                    foreach ($staffIds as $id) {
                        $payslip = $payslips->get($id);
                        if (!$payslip) continue;

                        $ssnit   = $ssnits->get($id) ?? '-';
                        $payslip = $this->normalizePayslip($payslip, $client, $ssnit);
                        $bank    = $banks->get($id);

                        try {
                            $pdf = Pdf::loadView($view, [
                                'payslip'        => $payslip,
                                'formattedMonth' => $formattedMonth,
                                'ssnit'          => $ssnit,
                                'bank'           => [
                                    'bankname' => (!empty(data_get($bank, 'bank')) && data_get($bank, 'bank') !== '-') ? data_get($bank, 'bank') : ($payslip->bank ?? '-'),
                                    'name'     => (!empty(data_get($bank, 'name')) && data_get($bank, 'name') !== '-') ? data_get($bank, 'name') : ($payslip->name ?? '-'),
                                    'alcnum'   => (!empty(data_get($bank, 'account')) && data_get($bank, 'account') !== '-') ? data_get($bank, 'account') : ($payslip->accountnumber ?? '-'),
                                    'branch'   => (!empty(data_get($bank, 'branch')) && data_get($bank, 'branch') !== '-') ? data_get($bank, 'branch') : ($payslip->branch ?? '-'),
                                ],
                                'logoData'       => $cachedLogoData,
                                'customColumns'  => $customColumns,
                        'columnLabels'   => $columnLabels,
                                'columnLabels'   => $columnLabels,
                            ])->setOptions([
                                'isRemoteEnabled' => false,
                                'isFontSubsettingEnabled' => false,
                                'defaultFont' => 'Helvetica',
                            ])->setPaper('a4', 'portrait');

                            $safeId = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $id);
                            $filename = "{$safeShort}_Payslip_{$safeId}_{$month}.pdf";
                            $pdfFilePath = $tempDir . DIRECTORY_SEPARATOR . $filename;

                            file_put_contents($pdfFilePath, $pdf->output());
                            $zip->addFile($pdfFilePath, $filename);
                            $tempPdfFiles[] = $pdfFilePath;
                            $generated++;

                            unset($pdf);
                            if ($generated % 25 === 0) {
                                gc_collect_cycles();
                            }
                        } catch (\Throwable $e) {
                            Log::channel('single')->error(
                                "[PAYSLIP-BULK-DOWNLOAD] Direct PDF failed for {$id}: " . $e->getMessage() .
                                ' | ' . $e->getFile() . ':' . $e->getLine()
                            );
                        }
                    }

                    $zip->close();
                } finally {
                    foreach ($tempPdfFiles as $file) {
                        if (file_exists($file)) @unlink($file);
                    }
                    if (is_dir($tempDir)) @rmdir($tempDir);
                }

                if ($generated === 0 || !file_exists($zipPath) || filesize($zipPath) === 0) {
                    if (file_exists($zipPath)) @unlink($zipPath);
                    return response()->json(['error' => 'No payslips could be generated for the selected employees.'], 500);
                }

                return response()->download($zipPath, "{$safeShort}_Payslips_{$month}.zip", [
                    'Content-Type'        => 'application/zip',
                    'Content-Disposition' => "attachment; filename=\"{$safeShort}_Payslips_{$month}.zip\"",
                    'Cache-Control'       => 'no-store, no-cache, must-revalidate, max-age=0',
                    'Pragma'              => 'no-cache',
                ])->deleteFileAfterSend(true);
            }

            // batch_id validation for chunked batching mode
            if (!preg_match('/^[A-Za-z0-9\-]{8,64}$/', $batchId)) {
                return response()->json(['error' => 'Invalid batch id'], 400);
            }

            $root     = storage_path('app/payslip_batches');
            $batchDir = $root . DIRECTORY_SEPARATOR . $request->user()->id . '_' . $batchId;

            // ---------- FINALIZE: zip everything generated so far ----------
            if ($mode === 'finalize') {
                $files = is_dir($batchDir) ? glob($batchDir . DIRECTORY_SEPARATOR . '*.pdf') : [];

                if (empty($files)) {
                    return response()->json(['error' => 'No generated payslips found for this batch'], 404);
                }

                $tempDir = storage_path('app/tmp');
                if (!is_dir($tempDir)) {
                    @mkdir($tempDir, 0775, true);
                }
                $zipPath = $tempDir . DIRECTORY_SEPARATOR . 'payslips_' . uniqid() . '.zip';
                $zip     = new ZipArchive();

                if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                    return response()->json(['error' => 'Cannot create temporary ZIP file.'], 500);
                }

                foreach ($files as $file) {
                    $zip->addFile($file, basename($file));
                }
                $zip->close();

                foreach ($files as $file) {
                    @unlink($file);
                }
                @rmdir($batchDir);

                return response()->download($zipPath, "{$safeShort}_Payslips_{$month}.zip", [
                    'Content-Type' => 'application/zip',
                ])->deleteFileAfterSend(true);
            }

            // ---------- BATCH: generate PDFs and save them, return JSON ----------
            $staffIds = array_values(array_filter((array) $request->input('staff_ids', [])));
            if (empty($staffIds)) {
                return response()->json(['error' => 'No employees selected'], 400);
            }

            $date           = Carbon::parse($month);
            $formattedMonth = $date->format('F Y');
            $tableName      = $this->getTableName($client, $date);

            if (!Schema::hasTable($tableName)) {
                return response()->json(['error' => "No payroll data found for {$formattedMonth}"], 404);
            }

            [$staffIdField] = $this->detectColumns($tableName, $client);
            $view           = $this->resolvePayslipView($client);
            $customColumns  = \App\Models\PayrollColumn::getPayslipColumns($client->client_dbname ?? '');
            $columnLabels   = \App\Models\PayrollColumn::getColumnLabelsMap($client->client_dbname ?? '');

            $payslips = $this->getPayslipQuery($tableName, $staffIdField)
                ->whereIn("b.{$staffIdField}", $staffIds)
                ->get()
                ->keyBy($staffIdField);
            $ssnits   = DB::table('ssnit')->whereIn('staffid', $staffIds)->pluck('ssnit1a', 'staffid');
            $banks    = DB::table('bankdetails')->whereIn('employid', $staffIds)->get()->keyBy('employid');

            if (!is_dir($batchDir) && !@mkdir($batchDir, 0775, true) && !is_dir($batchDir)) {
                return response()->json(['error' => 'Cannot create temp folder. Check server permissions.'], 500);
            }

            // Clean up abandoned batch folders older than 2 hours
            foreach (glob($root . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [] as $dir) {
                if (filemtime($dir) < time() - 7200) {
                    array_map('unlink', glob($dir . DIRECTORY_SEPARATOR . '*') ?: []);
                    @rmdir($dir);
                }
            }

            $generated = 0;
            $failed    = [];

            foreach ($staffIds as $id) {
                $payslip = $payslips->get($id);
                if (!$payslip) {
                    $failed[] = $id;
                    continue;
                }

                $ssnit   = $ssnits->get($id) ?? '-';
                $payslip = $this->normalizePayslip($payslip, $client, $ssnit);
                $bank    = $banks->get($id);

                try {
                    $pdf = Pdf::loadView($view, [
                        'payslip'        => $payslip,
                        'formattedMonth' => $formattedMonth,
                        'ssnit'          => $ssnit,
                        'bank'           => [
                            'bankname' => (!empty(data_get($bank, 'bank')) && data_get($bank, 'bank') !== '-') ? data_get($bank, 'bank') : ($payslip->bank ?? '-'),
                            'name'     => (!empty(data_get($bank, 'name')) && data_get($bank, 'name') !== '-') ? data_get($bank, 'name') : ($payslip->name ?? '-'),
                            'alcnum'   => (!empty(data_get($bank, 'account')) && data_get($bank, 'account') !== '-') ? data_get($bank, 'account') : ($payslip->accountnumber ?? '-'),
                            'branch'   => (!empty(data_get($bank, 'branch')) && data_get($bank, 'branch') !== '-') ? data_get($bank, 'branch') : ($payslip->branch ?? '-'),
                        ],
                        'customColumns'  => $customColumns,
                        'columnLabels'   => $columnLabels,
                    ]);

                    $safeId = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $id);
                    file_put_contents(
                        $batchDir . DIRECTORY_SEPARATOR . "{$safeShort}_Payslip_{$safeId}_{$month}.pdf",
                        $pdf->output()
                    );
                    $generated++;

                    unset($pdf);
                    gc_collect_cycles();
                } catch (\Throwable $e) {
                    Log::channel('single')->error(
                        "[PAYSLIP-BULK-DOWNLOAD] PDF failed for {$id}: " . $e->getMessage() .
                        ' | ' . $e->getFile() . ':' . $e->getLine()
                    );
                    $failed[] = $id;
                }
            }

            return response()->json(['generated' => $generated, 'failed' => $failed]);

        } catch (\Throwable $e) {
            Log::channel('single')->error(
                '[PAYSLIP-BULK-DOWNLOAD] FATAL: ' . $e->getMessage() . ' | ' . $e->getFile() . ':' . $e->getLine()
            );
            return response()->json(['error' => 'Bulk download failed: ' . $e->getMessage()], 500);
        }
    }
}
