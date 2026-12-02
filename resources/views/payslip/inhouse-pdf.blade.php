<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Inhouse Payslip - {{ $formattedMonth }}</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            font-size: 12px;
            margin: 20px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            border: 1px solid #ccc;
            padding: 8px;
            text-align: left;
        }
        .header {
            font-weight: bold;
        }
        .total {
            font-weight: bold;
        }
        .net-pay {
            font-weight: bold;
        }
        .logo {
            width: 250px;
            height: 80px;
        }
    </style>
</head>
<body>
@php
    $displayBankName = (!empty(data_get($bank, 'bankname')) && data_get($bank, 'bankname') !== '-') 
        ? data_get($bank, 'bankname') 
        : ($payslip->bank ?? $payslip->bankname ?? '-');
    $displayAccountName = (!empty(data_get($bank, 'name')) && data_get($bank, 'name') !== '-') 
        ? data_get($bank, 'name') 
        : ($payslip->name ?? $payslip->names ?? $payslip->employeename ?? '-');
    $displayAccountNo = (!empty(data_get($bank, 'alcnum')) && data_get($bank, 'alcnum') !== '-') 
        ? data_get($bank, 'alcnum') 
        : ($payslip->accountnumber ?? $payslip->account_number ?? $payslip->alcnum ?? '-');
    $displayBranch = (!empty(data_get($bank, 'branch')) && data_get($bank, 'branch') !== '-') 
        ? data_get($bank, 'branch') 
        : ($payslip->branch ?? '-');

    $logoData = $logoData ?? (file_exists(public_path('images/sbpafricalogo.png')) ? 'data:image/png;base64,' . base64_encode(file_get_contents(public_path('images/sbpafricalogo.png'))) : null);

    // Compute 23rd previous month - 24th current month review/pay period
    try {
        $periodCarbon = \Carbon\Carbon::parse($formattedMonth)->startOfMonth();
        $reviewMonthYm = $periodCarbon->format('Y-m');
        $reviewPeriod = $periodCarbon->copy()->subMonthNoOverflow()->day(23)->format('j F Y')
            . ' - '
            . $periodCarbon->copy()->day(24)->format('j F Y');
    } catch (\Throwable $e) {
        $reviewMonthYm = now()->format('Y-m');
        $reviewPeriod = $formattedMonth;
    }

    // Fetch employee's KPI Scorecard from kpi_scorecards if available
    $kpiScorecard = null;
    try {
        if (\Illuminate\Support\Facades\Schema::hasTable('kpi_scorecards')) {
            $empIdLookup = trim((string) ($payslip->id ?? $payslip->staffid ?? $payslip->staffida ?? $payslip->staff_id ?? $payslip->employ ?? ''));
            $empNameLookup = trim((string) ($payslip->name ?? $payslip->names ?? $payslip->employeename ?? ''));

            $candidates = \App\Models\KpiScorecard::where('review_month', $reviewMonthYm)
                ->where(function ($q) use ($empIdLookup, $empNameLookup) {
                    if ($empIdLookup !== '') {
                        $q->where('staff_id', $empIdLookup);
                    }
                    if ($empNameLookup !== '') {
                        if ($empIdLookup !== '') {
                            $q->orWhereRaw('LOWER(TRIM(employee_name)) = ?', [strtolower($empNameLookup)]);
                        } else {
                            $q->whereRaw('LOWER(TRIM(employee_name)) = ?', [strtolower($empNameLookup)]);
                        }
                    }
                })
                ->get();

            if ($candidates->isNotEmpty()) {
                $statusPriority = ['approved' => 1, 'published' => 2, 'draft' => 3];
                $kpiScorecard = $candidates->sortBy(fn ($c) => $statusPriority[$c->status] ?? 9)->first();
            }
        }
    } catch (\Throwable $e) {
        $kpiScorecard = null;
    }
@endphp
<table>
    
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
        <td colspan="2">
            @if($logoData)
                <img src="{{ $logoData }}" class="logo" alt="Company Logo">
            @else
                <h3 style="color: #0359c9; margin: 0;">SBP AFRICA</h3>
            @endif
        </td>
        <td colspan="1" style="text-align: center; color:#bc4904"><h2>SALARY SLIP</h2></td>
        <td colspan="2" style="text-align: center; color:rgb(3, 89, 201)"><h2>CONFIDENTIAL</h2></td>
    </tr>
    <tr>
        <td colspan="2"></td>
        <td style="text-align: center; font-weight: bold;">
            {{ $formattedMonth }}
            <div style="font-size: 10px; font-weight: normal; color: #444; margin-top: 2px;">
                Review Period: {{ $kpiScorecard?->review_date_range ?: $reviewPeriod }}
            </div>
        </td>
        <td colspan="2"></td>
    </tr>
    <tr>
        <td class="header">Name</td>
        <td>{{ $payslip->name ?? $payslip->names ?? $payslip->employeename ?? '-' }}</td>
        <td></td>
        <td class="header">Title</td>
        <td>{{ $payslip->position ?? '-' }}</td>
    </tr>
    <tr>
        <td class="header">Employee ID</td>
        <td>{{ $payslip->id ?? $payslip->staffid ?? $payslip->staffida ?? $payslip->staff_id ?? $payslip->employ ?? '-' }}</td>
        <td></td>
        <td class="header">Client Company</td>
        <td>SBP AFRICA LTD</td>
    </tr>
    <tr>
        <td class="header">SSNIT #</td>
        <td>{{ $payslip->ssnit ?? '-' }}</td>
        <td></td>
        <td class="header">Department</td>
        <td>-</td>
    </tr>
    <tr>
        <th colspan="2" class="header" style="text-align: center;">Item</th>
        <th class="header" style="text-align: center;">Description/Days</th>
        <th class="header" style="text-align: center;">Earnings</th>
        <th class="header" style="text-align: center;">Deductions</th>
    </tr>

    <!-- Earnings -->
    <tr>
        <td colspan="2">Basic Salary</td>
        <td style="text-align: right;">{{ $payslip->actualwork ?? 0 }}</td>
        <td style="text-align: center;">{{ number_format((float)($payslip->actualbasic ?? 0), 2) }}</td>
        <td></td>
    </tr>
    <tr>
        <td colspan="2">Monthly KPI</td>
        <td style="text-align: right;">
            @if($kpiScorecard)
                {{ round($kpiScorecard->total_score * 100, 1) }}% ({{ $kpiScorecard->rating }})
            @else
                {{ $payslip->coefficient ?? 0 }}
            @endif
        </td>
        <td style="text-align: center;">{{ number_format((float)($payslip->monthlykpi ?? 0), 2) }}</td>
        <td></td>
    </tr>
    <tr>
        <td colspan="2">Overtime</td>
        <td></td>
        <td style="text-align: center;">{{ number_format((float)($payslip->overtime ?? 0), 2) }}</td>
        <td></td>
    </tr>
    <tr>
        <td colspan="2">Transport Subsidy</td>
        <td></td>
        <td style="text-align: center;">{{ number_format((float)($payslip->transport ?? 0), 2) }}</td>
        <td></td>
    </tr>

    <!-- Gross Salary -->
    <tr>
        <td colspan="2" class="total">Gross Salary</td>
        <td></td>
        <td style="text-align: center;" class="total">
            {{ number_format((float)($payslip->actualbasic ?? 0) + (float)($payslip->monthlykpi ?? 0) + (float)($payslip->overtime ?? 0) + (float)($payslip->transport ?? 0), 2) }}
        </td>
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


    <!-- Deductions -->
    <tr>
        <td colspan="2">SSNIT (0.5%)</td>
        <td></td>
        <td></td>
        <td style="text-align: center;">{{ number_format((float)($payslip->ssnitpay ?? 0), 2) }}</td>
    </tr>

    @if((float)($payslip->petra ?? $payslip->petra_5_percent ?? 0) > 0)
    <tr>
        <td colspan="2">Petra (5%)</td>
        <td></td>
        <td></td>
        <td style="text-align: center;">{{ number_format((float)($payslip->petra ?? $payslip->petra_5_percent ?? 0), 2) }}</td>
    </tr>
    @endif

    <tr>
        <td colspan="2">PAYE</td>
        <td></td>
        <td></td>
        <td style="text-align: center;">{{ number_format((float)($payslip->totaltax ?? 0), 2) }}</td>
    </tr>
    
    <!-- Annual Bonus (Earnings) -->
    <tr>
        <td colspan="2">Annual Bonus</td>
        <td></td>
        <td style="text-align: center;">{{ number_format((float)($payslip->endyearmonth ?? 0), 2) }}</td>
        <td></td>
    </tr>
    <tr>
        <td colspan="2">Annual Tax</td>
        <td></td>
        <td></td>
        <td style="text-align: center;">{{ number_format((float)($payslip->endyeartax ?? 0), 2) }}</td>
    </tr>

    <tr>
        <td colspan="2">Salary Loan</td>
        <td></td>
        <td></td>
        <td style="text-align: center;">{{ number_format((float)($payslip->loans ?? 0), 2) }}</td>
    </tr>

    <tr>
        <td colspan="2">Commission Earned</td>
        <td></td>
        <td style="text-align: center;">{{ number_format((float)($payslip->commission_earned ?? $payslip->commission ?? $payslip->bonus ?? 0), 2) }}</td>
        <td></td>
    </tr>

    <tr>
        <td colspan="2">Commission Tax</td>
        <td></td>
        <td></td>
        <td style="text-align: center;">{{ number_format((float)($payslip->commission_tax ?? $payslip->commissiontax ?? $payslip->bonustax ?? 0), 2) }}</td>
    </tr>

    <!-- Total -->
    <tr>
        <td colspan="3" class="total">Total</td>
        <td style="text-align: center;" class="total">
            {{ number_format((float)($payslip->actualbasic ?? 0) + (float)($payslip->monthlykpi ?? 0) + (float)($payslip->overtime ?? 0) + (float)($payslip->transport ?? 0) + (float)($payslip->commission_earned ?? $payslip->commission ?? $payslip->bonus ?? 0) + (float)($payslip->endyearmonth ?? 0), 2) }}
        </td>
        <td style="text-align: center;" class="total">
            {{ number_format((float)($payslip->totaldeduction ?? 0), 2) }}
        </td>
    </tr>

    <!-- Bank & Net Pay -->
    <tr>
        <td>Bank Name</td>
        <td>{{ $displayBankName }}</td>
        <td></td>
        <td colspan="2" class="net-pay" style="text-align: center;">NET PAY</td>
    </tr>
    <tr>
        <td>Bank Account Name</td>
        <td>{{ $displayAccountName }}</td>
        <td></td>
        <td colspan="2" style="text-align: center;" class="net-pay">
            {{ number_format((float)($payslip->netpay ?? 0), 2) }}
        </td>
    </tr>
    <tr>
        <td>Bank Account #</td>
        <td>{{ $displayAccountNo }}</td>
        <td colspan="3"></td>
    </tr>
    <tr>
        <td>Bank Branch</td>
        <td>{{ $displayBranch }}</td>
        <td colspan="3"></td>
    </tr>
</table>

@if($kpiScorecard && !empty($kpiScorecard->items))
<div style="margin-top: 14px;">
    <div style="background-color: #f0f0f0; border: 1px solid #ccc; border-bottom: none; padding: 5px 8px; font-weight: bold; font-size: 11px;">
        MONTHLY KPI SCORE SHEET &mdash; {{ $kpiScorecard->review_date_range ?: $reviewPeriod }}
        <span style="float: right;">Overall: {{ round($kpiScorecard->total_score * 100, 1) }}% ({{ $kpiScorecard->rating }})</span>
    </div>
    <table style="width: 100%; border-collapse: collapse; font-size: 10px;">
        <thead>
            <tr style="background-color: #333; color: #fff;">
                <th style="width: 58%; border: 1px solid #ccc; padding: 5px;">Performance Indicator</th>
                <th style="width: 14%; border: 1px solid #ccc; padding: 5px; text-align: center;">Measure (%)</th>
                <th style="width: 14%; border: 1px solid #ccc; padding: 5px; text-align: center;">Actual</th>
                <th style="width: 14%; border: 1px solid #ccc; padding: 5px; text-align: center;">Score (%)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($kpiScorecard->items as $kItem)
            @php
                $wPct = round(($kItem['weight'] ?? 0) * 100, 0);
                $achPct = round(($kItem['achievement'] ?? 0) * 100, 0);
                $sPct = round(($kItem['weighted_score'] ?? 0) * 100, 1);
                $tType = $kItem['target_type'] ?? 'percent';
                $actVal = $kItem['actual'] ?? null;
            @endphp
            <tr>
                <td style="border: 1px solid #ccc; padding: 4px 6px;">{{ $kItem['kpi'] ?? '' }}</td>
                <td style="border: 1px solid #ccc; padding: 4px 6px; text-align: center;">{{ $wPct }}</td>
                <td style="border: 1px solid #ccc; padding: 4px 6px; text-align: center;">
                    @if($actVal !== null)
                        {{ $tType === 'percent' ? $achPct . '%' : number_format((float)$actVal, 1) }}
                    @else
                        —
                    @endif
                </td>
                <td style="border: 1px solid #ccc; padding: 4px 6px; text-align: center;">{{ $sPct }}</td>
            </tr>
            @endforeach
            <tr style="background-color: #f0f0f0; font-weight: bold;">
                <td style="border: 1px solid #ccc; padding: 5px 6px; text-align: right;">TOTAL SCORE (%)</td>
                <td style="border: 1px solid #ccc; padding: 5px 6px; text-align: center;">{{ round($kpiScorecard->total_weight * 100, 1) }}</td>
                <td style="border: 1px solid #ccc; padding: 5px 6px; text-align: center;">—</td>
                <td style="border: 1px solid #ccc; padding: 5px 6px; text-align: center;">{{ round($kpiScorecard->total_score * 100, 1) }}</td>
            </tr>
        </tbody>
    </table>
</div>
@endif

</body>
</html>
