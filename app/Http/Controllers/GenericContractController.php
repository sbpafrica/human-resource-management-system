<?php

namespace App\Http\Controllers;

use App\Support\ContractSignature;
use App\Models\Contract;
use App\Models\MelcomContractRenewal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Illuminate\Routing\Controllers\HasMiddleware;

class GenericContractController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            'auth:web',
        ];
    }

    private function getClientName(string $slug): string
    {
        $dbClient = \App\Models\Client::where('client_dbname', $slug)
            ->orWhere('slug', $slug)
            ->first();

        if ($dbClient) {
            return ContractSignature::normalizeClientName($dbClient->short_name ?: $dbClient->client_name);
        }

        $map = [
            'nyonkopa'      => 'Nyonkopa Cocoa Buying Ltd',
            'jaykay'        => 'Jay Kay',
            'pz'            => 'PZ Cussons Ghana Ltd',
            'twellium'      => 'Twellium Industrial Co.',
            'twelliumaccra' => 'Twellium Industrial Co. Accra',
            'shefer'        => 'Shefer Plastics Ltd',
            'fon'           => 'Fon Packaging',
            'a2feed'        => 'A2 Group (A2 Feed)',
            'ofibwh'        => 'OFI Bean Warehouse',
            'ofioffload'    => 'OFI Offloads',
            'ofiexternal'   => 'OFI Hygiene External',
            'ofihygiene'    => 'OFI Hygiene',
            'ofitemp'       => 'OFI Tempering',
            'honda'         => 'Honda Manufacturing GH Ltd',
            'bunge'         => 'Bunge West Africa',
            'inhouse'       => 'Inhouse',
            'a2soya'        => 'A2 Soya',
            'xiaomi'        => 'Xiaomi Ghana',
            'olamfood'      => 'Olam Food Ingredients',
            'gmoney'        => 'G-Money Financial Services',
            'avara'         => 'Avara RC Limited',
            'transsion-bfa' => 'Transsion BFA',
            'transsion'     => 'Transsion Technology',
            'melcom'        => 'Melcom Ghana Limited',
            'compugh'       => 'CompuGH',
        ];

        return $map[strtolower($slug)] ?? ucwords(str_replace(['-', '_'], ' ', $slug));
    }

    public function contracts(Request $request, string $client)
    {
        $clientName = $this->getClientName($client);

        $user = $request->user();
        if ($this->isBfaOnlyUser($user)) {
            abort_unless($this->isBfaClientLabel($client), 403);
        }
        if ($user && !$user->is_super_admin && !$this->isBfaOnlyUser($user) && $user->clients()->exists()) {
            $allowedClient = $user->clients()->where('is_active', 1)->get()->contains(function ($assigned) use ($client, $clientName) {
                $labels = [$assigned->client_name, $assigned->short_name, $assigned->client_dbname, $assigned->slug];
                $assignedBfa = collect($labels)->filter()->contains(fn ($label) => $this->isBfaClientLabel((string) $label));
                if ($assignedBfa && ($this->isBfaClientLabel($client) || $this->isBfaClientLabel($clientName))) {
                    return true;
                }
                return collect($labels)->filter()->contains(fn ($label) =>
                    strcasecmp((string) $label, $client) === 0 || strcasecmp((string) $label, $clientName) === 0
                );
            });
            abort_unless($allowedClient, 403);
        }

        $query = Contract::query();
        if ($this->isBfaClientLabel($client) || $this->isBfaClientLabel($clientName)) {
            $query->where(function ($q) {
                $q->where('client', 'like', '%Transsion BFA%')
                    ->orWhere('client', 'like', '%Transburkina%')
                    ->orWhere('client', 'like', '%TBFA%');
            });
        } else {
            $query->where(function ($q) use ($clientName, $client) {
                $q->where('client', 'like', "%{$clientName}%")
                    ->orWhere('client', 'like', "%{$client}%");
            });
        }

        $totalRecords = (clone $query)->count();
        $searchCount = null;

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('id', 'like', "%{$search}%")
                  ->orWhere('employeename', 'like', "%{$search}%")
                  ->orWhere('position1', 'like', "%{$search}%")
                  ->orWhere('location', 'like', "%{$search}%");
            });
            $searchCount = (clone $query)->count();
        }

        $sort = $request->input('sort', 'employeename');
        $order = $request->input('order', 'asc');
        $allowedSorts = ['id', 'employeename', 'client', 'location', 'position1', 'startdate', 'enddate'];
        if (!in_array($sort, $allowedSorts)) {
            $sort = 'employeename';
        }
        $query->orderBy($sort, $order);

        $contracts = $query->paginate(10)->withQueryString();

        return Inertia::render('Contracts/Index', [
            'contracts'    => $contracts,
            'filters'      => [
                'search' => $search ?? '',
                'sort'   => $sort,
                'order'  => $order,
            ],
            'totalRecords' => $totalRecords,
            'searchCount'  => $searchCount,
            'clientName'   => $clientName,
            'flash'        => [
                'success' => session('success'),
                'error'   => session('error'),
            ],
        ]);
    }

    private function isBfaClientLabel(string $label): bool
    {
        $normalized = strtolower(preg_replace('/[^a-z0-9]/i', '', $label));
        return str_contains($normalized, 'transsionbfa') || str_contains($normalized, 'transburkina') || $normalized === 'tbfa';
    }

    public function renewals(Request $request, string $client)
    {
        $clientName = $this->getClientName($client);

        $query = MelcomContractRenewal::query();
        $isMelcom = stripos($client, 'melcom') !== false || stripos($clientName, 'melcom') !== false;
        if (Schema::hasColumn('contractmelcomemprenew', 'client')) {
            if ($isMelcom) {
                $query->where(function ($q) {
                    $q->whereNull('client')
                        ->orWhere('client', '')
                        ->orWhere('client', 'like', '%Melcom%');
                });
            } elseif (ContractSignature::isOlam($client) || ContractSignature::isOlam($clientName)) {
                $query->where('client', 'like', '%Olam%');
            } else {
                $query->where(function ($q) use ($clientName, $client) {
                    $q->where('client', $clientName)
                        ->orWhere('client', $client)
                        ->orWhere('client', 'like', "%{$clientName}%");
                });
            }
        } elseif (!$isMelcom) {
            $query->whereRaw('1 = 0'); // Empty set until client column migration is run
        }

        $totalRecords = (clone $query)->count();
        $searchCount = null;

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('id', 'like', "%{$search}%")
                  ->orWhere('employeename', 'like', "%{$search}%")
                  ->orWhere('position1', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
            $searchCount = (clone $query)->count();
        }

        $sort = $request->input('sort', 'employeename');
        $order = $request->input('order', 'asc');
        $allowedSorts = ['id', 'employeename', 'position1', 'startdate', 'issuedate', 'hremail', 'email'];
        if (!in_array($sort, $allowedSorts)) {
            $sort = 'employeename';
        }
        $query->orderBy($sort, $order);

        $renewals = $query->paginate(10)
            ->withQueryString()
            ->through(function ($item) {
                $arr = $item->toArray();
                $arr['primary_id'] = $item->id;
                return $arr;
            });

        return Inertia::render('ContractsRenewal/Index', [
            'renewals'     => $renewals,
            'filters'      => [
                'search' => $search ?? '',
                'sort'   => $sort,
                'order'  => $order,
            ],
            'totalRecords' => $totalRecords,
            'searchCount'  => $searchCount,
            'clientName'   => $clientName,
            'flash'        => [
                'success' => session('success'),
                'error'   => session('error'),
            ],
        ]);
    }

    public function petrapay(string $client)
    {
        $clientName = $this->getClientName($client);

        return Inertia::render('Contracts/EmptyState', [
            'clientName' => $clientName,
            'clientSlug' => $client,
            'type'       => 'petra',
        ]);
    }

    public function stat(string $client)
    {
        $clientName = $this->getClientName($client);

        return Inertia::render('Contracts/EmptyState', [
            'clientName' => $clientName,
            'clientSlug' => $client,
            'type'       => 'stat',
        ]);
    }
}
