<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Bulletins de Paie TOGO - {{ $formattedMonth }}</title>
    <style>
        @page {
            size: a4 portrait;
            margin: 12mm 12mm 12mm 12mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: Arial, sans-serif;
            font-size: 10.5px;
            color: #000;
            margin: 0;
            padding: 0;
        }
        .page-break {
            page-break-after: always;
        }
        .bulk-page {
            width: 100%;
        }
        .payslip-wrapper {
            margin: 0;
            padding: 0;
        }
        table.payslip-table {
            width: 100%;
            border-collapse: collapse;
        }
        table.payslip-table td, table.payslip-table th {
            border: 1px solid #777;
            padding: 5.5px 8px;
            font-size: 10.5px;
            line-height: 1.3;
        }
        .header-title {
            background-color: #fff;
            color: #000;
            font-weight: 900;
            font-size: 14px;
            text-align: center;
        }
        .bold  { font-weight: bold; }
        .bold2 { font-weight: bold; background-color: #f9fafb; }
        .bold3 { font-weight: bold; background-color: #e5e7eb; text-align: center; }
        .bold4 { background-color: #e5e7eb; height: 4px; }
        .logo  { width: 120px; height: auto; }
        .cut-guide {
            border-bottom: 1px dashed #888;
            margin: 5px 0 5px 0;
            height: 1px;
        }
    </style>
</head>
<body>
@php
    $frMonths = [
        'January' => 'Janvier', 'February' => 'Février', 'March' => 'Mars',
        'April' => 'Avril', 'May' => 'Mai', 'June' => 'Juin',
        'July' => 'Juillet', 'August' => 'Août', 'September' => 'Septembre',
        'October' => 'Octobre', 'November' => 'Novembre', 'December' => 'Décembre'
    ];
    $displayMonth = $formattedMonth;
    foreach ($frMonths as $en => $fr) {
        if (stripos($displayMonth, $en) !== false) {
            $displayMonth = str_ireplace($en, $fr, $displayMonth);
            break;
        }
    }
    $num = function($val) {
        if ($val === null || $val === '' || $val === '-') return 0.0;
        $clean = str_replace([',', ' ', "\xc2\xa0"], '', trim((string)$val));
        return is_numeric($clean) ? (float)$clean : 0.0;
    };
@endphp
@foreach($chunks as $chunkIndex => $chunk)
    <div class="bulk-page {{ !$loop->last ? 'page-break' : '' }}">
        @foreach($chunk as $itemIndex => $item)
            @php
                $payslip = $item['payslip'] ?? $item;
                $bank    = $item['bank'] ?? [];
                $logoSrc = !empty($logoData) ? $logoData : public_path('images/sbpafricalogo.png');

                $nom = trim((string)data_get($payslip, 'nom', ''));
                $prenom = trim((string)data_get($payslip, 'prenom', ''));
                $displayName = trim($nom . ' ' . $prenom);
                if (empty($displayName)) {
                    $displayName = data_get($payslip, 'name', '-');
                }

                $staffId = data_get($payslip, 'staffid') ?: data_get($payslip, 'id', '-');

                $displayBankName = (!empty(data_get($bank, 'bank')) && data_get($bank, 'bank') !== '-') 
                    ? data_get($bank, 'bank') 
                    : ((!empty(data_get($bank, 'bankname')) && data_get($bank, 'bankname') !== '-') 
                        ? data_get($bank, 'bankname') 
                        : (data_get($payslip, 'banques') ?: data_get($payslip, 'bank', '-')));
                $displayAccountName = (!empty(data_get($bank, 'name')) && data_get($bank, 'name') !== '-') 
                    ? data_get($bank, 'name') 
                    : $displayName;
                $displayAccountNo = (!empty(data_get($bank, 'account')) && data_get($bank, 'account') !== '-') 
                    ? data_get($bank, 'account') 
                    : ((!empty(data_get($bank, 'alcnum')) && data_get($bank, 'alcnum') !== '-') 
                        ? data_get($bank, 'alcnum') 
                        : (data_get($payslip, 'numero') ?: data_get($payslip, 'accountnumber', '-')));

                $basicSalary = $num(data_get($payslip, 'salarybase') ?: data_get($payslip, 'basic', 0));
                $transport = $num(data_get($payslip, 'indtransport') ?: data_get($payslip, 'transport', 0));
                $communication = $num(data_get($payslip, 'indcom', 0));
                $lunch = $num(data_get($payslip, 'indconges', 0));
                $sursalaire = $num(data_get($payslip, 'sursalaire', 0));
                $performPrimes = $num(data_get($payslip, 'performprimes') ?: data_get($payslip, 'performstand', 0));
                $commission = $num(data_get($payslip, 'commission', 0));
                $otherBonus = $num(data_get($payslip, 'autressbonus', 0));

                $gross = $num(data_get($payslip, 'salairebrut') ?: (data_get($payslip, 'brutglobal') ?: data_get($payslip, 'gross', 0)));
                if ($gross <= 0 && $basicSalary > 0) {
                    $gross = $basicSalary + $transport + $communication + $lunch + $sursalaire + $performPrimes + $commission + $otherBonus;
                }

                $cnss = $num(data_get($payslip, 'cnss', 0));
                $amu = $num(data_get($payslip, 'amu', 0));
                $irpp = $num(data_get($payslip, 'irpp', 0));
                $otherDeduction = $num(data_get($payslip, 'deduction') ?: data_get($payslip, 'otherdeduction', 0));

                $totalDeductions = $num(data_get($payslip, 'totaldeduction') ?: data_get($payslip, 'totaldeductions', 0));
                if ($totalDeductions <= 0 && ($cnss > 0 || $amu > 0 || $irpp > 0 || $otherDeduction > 0)) {
                    $totalDeductions = $cnss + $amu + $irpp + $otherDeduction;
                }

                $netPay = $num(data_get($payslip, 'netpayer') ?: data_get($payslip, 'netpay', 0));
                if ($netPay <= 0 && $gross > 0) {
                    $netPay = max(0, $gross - $totalDeductions);
                }
            @endphp
            <div class="payslip-wrapper">
                <table class="payslip-table">
                    
    <!-- Dynamic Custom Earnings -->
    @if(isset($customColumns))
        @foreach($customColumns->where('payslip_section', 'earnings') as $cc)
            @php $val = data_get($payslip, $cc->column_name, 0); @endphp
            @if((float)$val != 0 || (!is_numeric($val) && !empty($val)))
            
    <!-- Dynamic Custom Deductions -->
    @if(isset($customColumns))
        @foreach($customColumns->where('payslip_section', 'deductions') as $cc)
            @php $val = data_get($payslip, $cc->column_name, 0); @endphp
            @if((float)$val != 0 || (!is_numeric($val) && !empty($val)))
            <tr>
                <td colspan="2">{{ $cc->display_label }}</td>
                <td></td>
                <td></td>
                <td style="text-align: center;">{{ is_numeric($val) ? number_format((float)$val, 2) : $val }}</td>
            </tr>
            @endif
        @endforeach
    @endif

<tr>
                <td colspan="2">{{ $cc->display_label }}</td>
                <td></td>
                <td style="text-align: center;">{{ is_numeric($val) ? number_format((float)$val, 2) : $val }}</td>
                <td></td>
            </tr>
            @endif
        @endforeach
    @endif

<tr>
                        <td colspan="2" style="text-align:center;">
                            <img src="{{ $logoSrc }}" class="logo" alt="SBP Africa Logo">
                        </td>
                        <td width="25%" class="header-title">BULLETIN DE PAIE</td>
                        <td width="35%" colspan="2" class="header-title">CONFIDENTIEL</td>
                    </tr>
                    <tr>
                        <td></td>
                        <td></td>
                        <td style="text-align:center; font-weight:bold;">{{ $displayMonth }}</td>
                        <td colspan="2"></td>
                    </tr>
                    <tr>
                        <td class="bold">Nom & Prénoms</td>
                        <td class="bold">{{ $displayName }}</td>
                        <td></td>
                        <td class="bold">Fonction</td>
                        <td class="bold">{{ data_get($payslip, 'position', '-') }}</td>
                    </tr>
                    <tr>
                        <td class="bold">Matricule</td>
                        <td class="bold">{{ $staffId }}</td>
                        <td></td>
                        <td class="bold">Entreprise</td>
                        <td class="bold">{{ data_get($payslip, 'client', 'BUNGE TOGO') }}</td>
                    </tr>
                    <tr>
                        <td class="bold">N° CNSS</td>
                        <td>{{ data_get($payslip, 'ssnitno') ?: (data_get($payslip, 'ssnit') ?: ($item['ssnit'] ?? '-')) }}</td>
                        <td></td>
                        <td class="bold">Département</td>
                        <td>{{ data_get($payslip, 'department', 'BUNGE') }}</td>
                    </tr>
                    <tr>
                        <th colspan="2" class="bold2" style="text-align:center;">Rubriques</th>
                        <th class="bold2" style="text-align:center;">Base / Jours</th>
                        <th class="bold2" style="text-align:center;">Gains (XOF)</th>
                        <th class="bold2" style="text-align:center;">Retenues (XOF)</th>
                    </tr>
                    <tr>
                        <td colspan="2">Salaire de Base</td>
                        <td style="text-align:right;">{{ data_get($payslip, 'reelle', data_get($payslip, 'legale', 22)) }} jrs</td>
                        <td style="text-align:right;">{{ number_format($basicSalary, 2) }}</td>
                        <td></td>
                    </tr>
                    @if($transport > 0)
                    <tr>
                        <td colspan="2">Indemnité de Transport</td>
                        <td></td>
                        <td style="text-align:right;">{{ number_format($transport, 2) }}</td>
                        <td></td>
                    </tr>
                    @endif
                    @if($lunch > 0)
                    <tr>
                        <td colspan="2">Subvention Repas / Déjeuner</td>
                        <td></td>
                        <td style="text-align:right;">{{ number_format($lunch, 2) }}</td>
                        <td></td>
                    </tr>
                    @endif
                    @if($communication > 0)
                    <tr>
                        <td colspan="2">Indemnité de Communication</td>
                        <td></td>
                        <td style="text-align:right;">{{ number_format($communication, 2) }}</td>
                        <td></td>
                    </tr>
                    @endif
                    @if($performPrimes > 0)
                    <tr>
                        <td colspan="2">Prime de Performance (KPI)</td>
                        <td style="text-align:right;">{{ data_get($payslip, 'coefficient', '0.00') }}</td>
                        <td style="text-align:right;">{{ number_format($performPrimes, 2) }}</td>
                        <td></td>
                    </tr>
                    @endif
                    @if($sursalaire > 0)
                    <tr>
                        <td colspan="2">Rappel de Salaire / Sursalaire</td>
                        <td></td>
                        <td style="text-align:right;">{{ number_format($sursalaire, 2) }}</td>
                        <td></td>
                    </tr>
                    @endif
                    @if($commission > 0)
                    <tr>
                        <td colspan="2">Commission / Heures Supplémentaires</td>
                        <td></td>
                        <td style="text-align:right;">{{ number_format($commission, 2) }}</td>
                        <td></td>
                    </tr>
                    @endif
                    @if($cnss > 0)
                    <tr>
                        <td colspan="2">Cotisation CNSS (Part Salariale)</td>
                        <td></td>
                        <td></td>
                        <td style="text-align:right;">{{ number_format($cnss, 2) }}</td>
                    </tr>
                    @endif
                    @if($amu > 0)
                    <tr>
                        <td colspan="2">AMU - Assurance Maladie Universelle (5%)</td>
                        <td></td>
                        <td></td>
                        <td style="text-align:right;">{{ number_format($amu, 2) }}</td>
                    </tr>
                    @endif
                    @if($irpp > 0)
                    <tr>
                        <td colspan="2">IRPP</td>
                        <td></td>
                        <td></td>
                        <td style="text-align:right;">{{ number_format($irpp, 2) }}</td>
                    </tr>
                    @endif
                    @if($otherDeduction > 0)
                    <tr>
                        <td colspan="2">Autres Déductions</td>
                        <td></td>
                        <td></td>
                        <td style="text-align:right;">{{ number_format($otherDeduction, 2) }}</td>
                    </tr>
                    @endif
                    <tr class="bold2">
                        <td colspan="2">SALAIRE BRUT</td>
                        <td></td>
                        <td style="text-align:right;">{{ number_format($gross, 2) }}</td>
                        <td></td>
                    </tr>

    <!-- Dynamic Custom Tax Reference / Info -->
    @if(isset($customColumns))
        @foreach($customColumns->whereIn('payslip_section', ['tax_reference', 'info']) as $cc)
            @php $val = data_get($payslip, $cc->column_name, 0); @endphp
            @if((float)$val != 0 || (!is_numeric($val) && !empty($val)))
            <tr style="font-style: italic;">
                <td colspan="2">{{ $cc->display_label }}</td>
                <td style="text-align: center; font-size: 10px;">(Reference)</td>
                <td style="text-align: center;">{{ is_numeric($val) ? number_format((float)$val, 2) : $val }}</td>
                <td></td>
            </tr>
            @endif
        @endforeach
    @endif

                    <tr class="bold2">
                        <td colspan="2">TOTAL DES DÉDUCTIONS</td>
                        <td></td>
                        <td></td>
                        <td style="text-align:right;">{{ number_format($totalDeductions, 2) }}</td>
                    </tr>
                    <tr>
                        <td class="bold">Banque: {{ $displayBankName }}</td>
                        <td class="bold">Compte: {{ $displayAccountNo }}</td>
                        <td></td>
                        <td colspan="2" class="bold3" style="font-size:10px;">NET À PAYER: {{ number_format($netPay, 2) }} XOF</td>
                    </tr>
                </table>
            </div>
            @if(!$loop->last)
                <div class="cut-guide"></div>
            @endif
        @endforeach
    </div>
@endforeach
</body>
</html>
