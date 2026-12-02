<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>KPI Score Sheet – {{ $scorecard->employee_name }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: Arial, sans-serif;
            font-size: 11px;
            margin: 0;
            padding: 18px 22px;
            color: #111;
        }

        /* ── HEADER ── */
        .header-wrap {
            width: 100%;
            margin-bottom: 10px;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
        }
        .header-table td {
            vertical-align: middle;
            padding: 2px 4px;
            border: none;
        }
        .logo-cell { width: 130px; }
        .logo-cell img { width: 120px; height: auto; }
        .company-cell { text-align: center; }
        .company-name {
            font-size: 14px;
            font-weight: bold;
            letter-spacing: 0.5px;
            margin-bottom: 2px;
        }
        .company-tagline {
            font-size: 9px;
            color: #555;
        }

        /* ── TITLE BAR ── */
        .title-bar {
            width: 100%;
            background-color: #f0f0f0;
            border: 1px solid #bbb;
            text-align: center;
            padding: 5px 0;
            font-size: 13px;
            font-weight: bold;
            letter-spacing: 1px;
            margin-bottom: 10px;
        }

        /* ── INFO GRID ── */
        .info-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
            font-size: 10.5px;
        }
        .info-table td {
            padding: 3px 6px;
            border: 1px solid #ccc;
        }
        .info-label {
            font-weight: bold;
            background-color: #f7f7f7;
            width: 18%;
        }
        .info-value { width: 30%; }

        /* ── MAIN KPI TABLE ── */
        .kpi-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        .kpi-table th {
            background-color: #333;
            color: #fff;
            padding: 6px 8px;
            text-align: left;
            font-size: 10.5px;
            border: 1px solid #222;
        }
        .kpi-table th.center { text-align: center; }
        .kpi-table td {
            border: 1px solid #bbb;
            padding: 5px 7px;
            vertical-align: top;
        }
        .kpi-name {
            font-weight: bold;
            margin-bottom: 2px;
        }
        .kpi-bullets {
            margin: 0;
            padding-left: 14px;
            color: #333;
        }
        .kpi-bullets li { margin-bottom: 1px; }
        .cell-center { text-align: center; vertical-align: middle; }
        .total-row td {
            font-weight: bold;
            background-color: #f0f0f0;
            font-size: 11px;
        }
        .achievement-bar-wrap {
            width: 60px;
            background: #ddd;
            border-radius: 2px;
            height: 7px;
            display: inline-block;
            margin-top: 2px;
        }
        .achievement-bar {
            background: #2a7d4f;
            height: 7px;
            border-radius: 2px;
        }

        /* ── RATING BADGE ── */
        .rating-wrap { margin-top: 8px; text-align: center; }
        .rating-badge {
            display: inline-block;
            padding: 4px 18px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
        }
        .rating-Excellent        { background: #d1fae5; color: #065f46; border: 1px solid #6ee7b7; }
        .rating-VeryGood         { background: #dbeafe; color: #1e40af; border: 1px solid #93c5fd; }
        .rating-Good             { background: #e0e7ff; color: #3730a3; border: 1px solid #a5b4fc; }
        .rating-NeedsImprovement { background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }
        .rating-Unsatisfactory   { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }

        /* ── COMMISSION SECTION ── */
        .section-heading {
            font-size: 11px;
            font-weight: bold;
            background: #e8e8e8;
            padding: 4px 7px;
            border: 1px solid #bbb;
            margin-bottom: 0;
        }
        .comm-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        .comm-table th {
            background: #555;
            color: #fff;
            padding: 4px 6px;
            font-size: 10px;
            border: 1px solid #444;
            text-align: center;
        }
        .comm-table td {
            border: 1px solid #bbb;
            padding: 4px 6px;
            font-size: 10px;
            text-align: center;
            vertical-align: middle;
        }
        .comm-table td:first-child { text-align: left; }
        .comm-total-row td {
            font-weight: bold;
            background: #f0f0f0;
        }
        .yes-pill  { color: #065f46; font-weight: bold; }
        .no-pill   { color: #991b1b; }

        /* ── NOTES & FOOTER ── */
        .notes-box {
            border: 1px solid #bbb;
            padding: 7px 10px;
            font-size: 10.5px;
            margin-bottom: 14px;
            min-height: 36px;
        }
        .footer-sigs {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            font-size: 10px;
        }
        .footer-sigs td {
            width: 33%;
            padding: 6px 10px;
            text-align: center;
            border-top: 1px solid #888;
        }
        .sig-label { font-weight: bold; margin-bottom: 20px; }
        .page-footer {
            text-align: center;
            font-size: 9px;
            color: #888;
            margin-top: 10px;
            border-top: 1px solid #ddd;
            padding-top: 5px;
        }
        .divider { border-top: 2px solid #333; margin: 10px 0 8px; }
    </style>
</head>
<body>
@php
    $logoPath = public_path('images/sbpafricalogo.png');
    $logoData = file_exists($logoPath)
        ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath))
        : null;

    // Rating CSS class (spaces replaced)
    $ratingClass = 'rating-' . str_replace(' ', '', $scorecard->rating);

    $totalPct   = round($scorecard->total_score * 100, 1);
    $weightPct  = round($scorecard->total_weight * 100, 1);

    // Month label & default 23rd-to-24th review period
    try {
        $periodCarbon = \Carbon\Carbon::createFromFormat('Y-m', $scorecard->review_month)->startOfMonth();
        $monthLabel = $periodCarbon->format('F Y');
        $defaultReviewPeriod = $periodCarbon->copy()->subMonthNoOverflow()->day(23)->format('j F Y')
            . ' - '
            . $periodCarbon->copy()->day(24)->format('j F Y');
    } catch (\Exception $e) {
        $monthLabel = $scorecard->review_month;
        $defaultReviewPeriod = $scorecard->review_month;
    }

    $generatedAt = now()->format('d M Y, h:i A');
@endphp

{{-- ═══════════ COMPANY HEADER ═══════════ --}}
<div class="header-wrap">
    <table class="header-table">
        <tr>
            @if($logoData)
            <td class="logo-cell">
                <img src="{{ $logoData }}" alt="SBP Africa Logo">
            </td>
            @endif
            <td class="company-cell">
                <div class="company-name">SBP AFRICA LTD</div>
                <div class="company-tagline">HR &amp; Payroll Outsourcing | Performance Management</div>
            </td>
            <td style="width:120px; text-align:right; font-size:9px; color:#666; vertical-align:top;">
                Generated:<br>{{ $generatedAt }}
            </td>
        </tr>
    </table>
</div>

<div class="divider"></div>

{{-- ═══════════ TITLE ═══════════ --}}
<div class="title-bar">EMPLOYEE MONTHLY KPI SCORE SHEET</div>

{{-- ═══════════ EMPLOYEE INFO ═══════════ --}}
<table class="info-table">
    <tr>
        <td class="info-label">Employee Name</td>
        <td class="info-value">{{ $scorecard->employee_name }}</td>
        <td class="info-label">Review Month</td>
        <td class="info-value">{{ $monthLabel }}</td>
    </tr>
    <tr>
        <td class="info-label">Job Title</td>
        <td class="info-value">{{ $scorecard->job_title ?: '—' }}</td>
        <td class="info-label">Department</td>
        <td class="info-value">{{ $scorecard->department ?: '—' }}</td>
    </tr>
    <tr>
        <td class="info-label">Supervisor</td>
        <td class="info-value">{{ $scorecard->supervisor ?: '—' }}</td>
        <td class="info-label">Review Period</td>
        <td class="info-value">{{ $scorecard->review_date_range ?: $defaultReviewPeriod }}</td>
    </tr>
    <tr>
        <td class="info-label">Status</td>
        <td class="info-value" style="text-transform:capitalize;">{{ $scorecard->status }}</td>
        <td class="info-label">Staff ID</td>
        <td class="info-value">{{ $scorecard->staff_id }}</td>
    </tr>
</table>

{{-- ═══════════ KPI TABLE ═══════════ --}}
<table class="kpi-table">
    <thead>
        <tr>
            <th style="width:62%;">PERFORMANCE INDICATOR</th>
            <th class="center" style="width:13%;">MEASURE (%)</th>
            <th class="center" style="width:13%;">ACTUAL</th>
            <th class="center" style="width:12%;">SCORE (%)</th>
        </tr>
    </thead>
    <tbody>
        @foreach($scorecard->items as $item)
        @php
            $weightPctRow     = round(($item['weight'] ?? 0) * 100, 0);
            $achievementPct   = round(($item['achievement'] ?? 0) * 100, 0);
            $weightedScorePct = round(($item['weighted_score'] ?? 0) * 100, 1);
            $targetType       = $item['target_type'] ?? 'percent';
            $target           = $item['target'] ?? 0;
            $actual           = $item['actual'] ?? null;
            $barWidth         = min(100, $achievementPct);
            $comments         = trim($item['comments'] ?? '');

            // Build bullet points from the KPI name (split by • or new line if multi-line)
            $kpiText = $item['kpi'] ?? '';
            // Try to split on bullet markers or semicolons for display
            $lines = preg_split('/[\n\r]+|(?<=\.)\s+(?=[A-Z•·\-])/', $kpiText);
            $kpiTitle = trim(array_shift($lines));
            $bullets  = array_filter(array_map('trim', $lines));
        @endphp
        <tr>
            <td>
                <div class="kpi-name">{{ $kpiTitle }}</div>
                @if(count($bullets))
                <ul class="kpi-bullets">
                    @foreach($bullets as $bullet)
                    <li>{{ ltrim($bullet, '•·- ') }}</li>
                    @endforeach
                </ul>
                @endif
                @if($comments)
                <div style="margin-top:3px; font-style:italic; color:#555; font-size:9.5px;">
                    <em>Note: {{ $comments }}</em>
                </div>
                @endif
            </td>
            <td class="cell-center">{{ $weightPctRow }}</td>
            <td class="cell-center">
                @if($actual !== null)
                    {{ $targetType === 'percent' ? $achievementPct . '%' : number_format((float)$actual, 1) }}
                @else
                    —
                @endif
            </td>
            <td class="cell-center">{{ $weightedScorePct }}</td>
        </tr>
        @endforeach

        {{-- TOTAL ROW --}}
        <tr class="total-row">
            <td style="text-align:right;">TOTAL SCORE (%)</td>
            <td class="cell-center">{{ $weightPct }}</td>
            <td class="cell-center">—</td>
            <td class="cell-center">{{ $totalPct }}</td>
        </tr>
    </tbody>
</table>

{{-- ═══════════ RATING SUMMARY ═══════════ --}}
<div class="rating-wrap">
    <strong>Overall Rating:</strong>&nbsp;
    <span class="rating-badge {{ $ratingClass }}">{{ $scorecard->rating }} ({{ $totalPct }}%)</span>
</div>

{{-- ═══════════ RATING SCALE ═══════════ --}}
<table style="width:100%; border-collapse:collapse; margin:10px 0 14px; font-size:9.5px;">
    <tr>
        <td style="padding:3px 5px; background:#d1fae5; color:#065f46; border:1px solid #6ee7b7; text-align:center; font-weight:bold;">Excellent<br>90–100%</td>
        <td style="padding:3px 5px; background:#dbeafe; color:#1e40af; border:1px solid #93c5fd; text-align:center; font-weight:bold;">Very Good<br>80–89%</td>
        <td style="padding:3px 5px; background:#e0e7ff; color:#3730a3; border:1px solid #a5b4fc; text-align:center; font-weight:bold;">Good<br>70–79%</td>
        <td style="padding:3px 5px; background:#fef3c7; color:#92400e; border:1px solid #fcd34d; text-align:center; font-weight:bold;">Needs Improvement<br>60–69%</td>
        <td style="padding:3px 5px; background:#fee2e2; color:#991b1b; border:1px solid #fca5a5; text-align:center; font-weight:bold;">Unsatisfactory<br>&lt;60%</td>
    </tr>
</table>

{{-- ═══════════ COMMISSION TRACKER (OPTIONAL) ═══════════ --}}
@if($scorecard->has_commission_tracker && count($scorecard->agreement_register ?? []) > 0)
<div class="section-heading">PAID SERVICES ACQUISITION &amp; NEW-CLIENT COMMISSION TRACKER</div>
<table class="comm-table">
    <thead>
        <tr>
            <th style="text-align:left; width:20%;">Service Type</th>
            <th style="width:20%;">New Client</th>
            <th style="width:9%;">Signed</th>
            <th style="width:9%;">Invoiced</th>
            <th style="width:9%;">Paid</th>
            <th style="width:13%;">Mgmt Fee (GHS)</th>
            <th style="width:10%;">Rate</th>
            <th style="width:10%;">Commission Due</th>
        </tr>
    </thead>
    <tbody>
        @foreach($scorecard->agreement_register as $ag)
        @php $due = (float)($ag['commission_due'] ?? 0); @endphp
        <tr>
            <td>{{ $ag['service_type'] ?? '—' }}</td>
            <td>{{ $ag['new_client'] ?? '—' }}</td>
            <td class="cell-center {{ ($ag['signed'] ?? 'No') === 'Yes' ? 'yes-pill' : 'no-pill' }}">{{ $ag['signed'] ?? 'No' }}</td>
            <td class="cell-center {{ ($ag['invoiced'] ?? 'No') === 'Yes' ? 'yes-pill' : 'no-pill' }}">{{ $ag['invoiced'] ?? 'No' }}</td>
            <td class="cell-center {{ ($ag['paid'] ?? 'No') === 'Yes' ? 'yes-pill' : 'no-pill' }}">{{ $ag['paid'] ?? 'No' }}</td>
            <td class="cell-center">{{ number_format((float)($ag['management_fee'] ?? 0), 2) }}</td>
            <td class="cell-center">{{ round(($ag['commission_rate'] ?? 0) * 100, 0) }}%</td>
            <td class="cell-center">{{ $due > 0 ? number_format($due, 2) : '—' }}</td>
        </tr>
        @endforeach
        <tr class="comm-total-row">
            <td colspan="7" style="text-align:right;">TOTAL COMMISSION DUE (GHS)</td>
            <td class="cell-center">{{ number_format($scorecard->total_commission_due, 2) }}</td>
        </tr>
    </tbody>
</table>
@endif

{{-- ═══════════ NOTES ═══════════ --}}
@if($scorecard->notes)
<div style="font-weight:bold; font-size:10px; margin-bottom:3px;">SUPERVISOR NOTES / COMMENTS</div>
<div class="notes-box">{{ $scorecard->notes }}</div>
@endif

{{-- ═══════════ SIGNATURE FOOTER ═══════════ --}}
<table class="footer-sigs">
    <tr>
        <td>
            <div class="sig-label">Employee</div>
            <div>{{ $scorecard->employee_name }}</div>
        </td>
        <td>
            <div class="sig-label">Supervisor / Reviewer</div>
            <div>{{ $scorecard->supervisor ?: '______________________' }}</div>
        </td>
        <td>
            <div class="sig-label">HR Manager</div>
            <div>______________________</div>
        </td>
    </tr>
    <tr>
        <td style="font-size:9px; color:#888; border-top:none;">Signature &amp; Date</td>
        <td style="font-size:9px; color:#888; border-top:none;">Signature &amp; Date</td>
        <td style="font-size:9px; color:#888; border-top:none;">Signature &amp; Date</td>
    </tr>
</table>

<div class="page-footer">
    SBP Africa Ltd &mdash; Confidential &mdash; Employee KPI Scorecard &mdash; {{ $monthLabel }}<br>
    Generated on {{ $generatedAt }}
</div>
</body>
</html>
