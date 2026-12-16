<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <style>
        @page {
            margin: 28mm 18mm 24mm 18mm;
        }
        body {
            font-family: "Times New Roman", Times, serif;
            font-size: 10.5pt;
            line-height: 1.38;
            color: #111111;
            margin: 0;
            padding: 0;
        }
        header {
            position: fixed;
            top: -22mm;
            left: 0;
            right: 0;
            height: 20mm;
        }
        footer {
            position: fixed;
            bottom: -18mm;
            left: 0;
            right: 0;
            height: 15mm;
            border-top: 1.5px solid #1e73be;
            padding-top: 5px;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 8pt;
            color: #111111;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
        }
        .brand-title {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 15pt;
            font-weight: bold;
            color: #1b5e91;
            margin: 0;
        }
        .brand-sub {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 9pt;
            color: #1b5e91;
            margin-top: 4px;
            border-top: 1.5px solid #1b5e91;
            display: inline-block;
            padding-top: 3px;
        }
        .contract-title {
            text-align: center;
            font-size: 12.5pt;
            font-weight: bold;
            text-decoration: underline;
            margin: 8px 0 14px 0;
        }
        .article-title {
            font-weight: bold;
            text-decoration: underline;
            margin: 10px 0 3px 0;
        }
        p {
            margin: 0 0 7px 0;
            text-align: justify;
        }
        .salary-table {
            width: 65%;
            border-collapse: collapse;
            margin: 6px 0 10px 0;
        }
        .salary-table td {
            padding: 2px 6px 2px 0;
            font-weight: bold;
            font-size: 10.5pt;
        }
        .salary-table td.amount {
            text-align: right;
            white-space: nowrap;
        }
        .signature-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 14px;
        }
        .signature-table td {
            width: 50%;
            vertical-align: top;
        }
        .signatory-block {
            margin-top: 52px;
        }
        .footer-table {
            width: 100%;
            border-collapse: collapse;
        }
        .footer-table td {
            vertical-align: middle;
            font-size: 8pt;
        }
        .page-break {
            page-break-before: always;
        }
    </style>
</head>
<body>
@php
    $logoPath = public_path('sbpafricalogo.png');
    $logoSrc = file_exists($logoPath) ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath)) : '';

    $startFormatted = $contract->start_date ? \Carbon\Carbon::parse($contract->start_date)->format('d F Y') : 'N/A';
    $endFormatted = $contract->end_date ? \Carbon\Carbon::parse($contract->end_date)->format('d F Y') : 'N/A';
    $issueLong = $contract->issue_date ? \Carbon\Carbon::parse($contract->issue_date)->format('d F Y') : now()->format('d F Y');
    $issueSlash = $contract->issue_date ? \Carbon\Carbon::parse($contract->issue_date)->format('d/m/Y') : now()->format('d/m/Y');

    $fmtAmount = fn ($val) => number_format((float) ($val ?? 0), 0, '.', ' ') . ' FCFA';
@endphp

<header>
    <table class="header-table">
        <tr>
            <td style="vertical-align: bottom;">
                <div class="brand-title">SBP SOLUTIONS SARL</div>
                <div class="brand-sub">HR DEVELOPMENT CENTER</div>
            </td>
            <td style="text-align: right; vertical-align: top;">
                @if($logoSrc)
                    <img src="{{ $logoSrc }}" alt="SBP Africa" style="height: 46px;">
                @endif
            </td>
        </tr>
    </table>
</header>

<footer>
    <table class="footer-table">
        <tr>
            <td style="width: 28%;">
                (+226) 76 27 55 13<br>
                (+233) 204 52 58 85
            </td>
            <td style="width: 20%;">
                {{ $contract->work_place ?: 'Ouagadougou' }}
            </td>
            <td style="width: 32%;">
                enquiry@sbpafrica.group<br>
                www.sbpafrica.group
            </td>
            <td style="width: 20%; text-align: right;">
                09 BP 687, Ouagadougou
            </td>
        </tr>
    </table>
</footer>

<div class="contract-title">FIXED-TERM EMPLOYMENT CONTRACT</div>

<p>Between the undersigned:</p>

<p>
    The company <strong>STRATEGIC BUSINESS PROCESS (SBP) SOLUTIONS, SARL, BFA.</strong> 09 BP 687 Ouagadougou 09. Tel: +226 44715435, duly established under the laws of the Republic of Burkina Faso, hereinafter referred to as “The Employer”, of the one part,
</p>

<p>And</p>

<p>
    {{ $contract->gender_prefix ?: 'Mr.' }} <strong>{{ $contract->employee_name }}</strong> of <strong>{{ $contract->nationality ?: 'Burkinabé' }}</strong> nationality, residing in <strong>{{ $contract->residence ?: 'Ouagadougou' }}</strong>, hereinafter referred to as<br>
    “the Employee”
</p>

<p><strong>It has been agreed and decided as follows:</strong></p>

<div class="article-title">Article 1 - Engagement, duration and place of work</div>
<p>
    The employee is recruited by SBP Africa to be placed at the disposal of <strong>{{ $contract->client_bu ?: 'ITEL ACCESSOIRES BU' }}</strong> to perform the position of <strong>{{ $contract->position ?: 'Sales Representative' }}</strong>. This contract is concluded for a fixed term from <strong>{{ $startFormatted }}</strong> to <strong>{{ $endFormatted }}</strong> with a probationary period of <strong>{{ $contract->probation_period ?: 'three (03) months' }}</strong>. The contract ends upon expiry of its term and may be renewed only by an amendment signed by both parties.<br>
    At the end of the contract, it is understood that the employer has no obligation to renew it.<br>
    The place of work is <strong>{{ $contract->work_place ?: 'Ouagadougou' }}</strong>. However, the employee may be asked to travel to any other location, within the city of {{ $contract->work_place ?: 'Ouagadougou' }} or outside it, as recommended by <strong>{{ $contract->client_bu ?: 'ITEL ACCESSOIRES BU' }}</strong> or the employer.
</p>

<div class="article-title">Article 2 - Collective agreement and internal regulations</div>
<p>
    The employee shall benefit from the provisions of the inter-professional collective agreement and shall be subject to the internal regulations of the employer and those of SBP Solutions, in accordance with the Labor Code and applicable regulatory texts. He undertakes to comply with the instructions and work instructions of the user employer.
</p>

<div class="article-title">Article 3 - Obligations of the employee</div>
<p>
    The employee shall endeavor to place himself under the control and managerial authority of the user employer.<br>
    He undertakes to keep secret and not to disclose to third parties any information of which he may have become aware as a result of or in connection with his placement. This information is deemed confidential during the term of this contract and after its termination, except where required by law or by a court, or unless otherwise authorized in writing by the party holding or depositing the information concerned.
</p>

<div class="article-title">Article 4 - Leave and absences</div>
<p>
    The employee is entitled to paid leave of 2.5 days per month of actual service, i.e. 30 days per year, in coordination with the client to which he is assigned. Any absence must be subject to prior authorization from the human resources manager of SBP Solutions. If the absence is due to force majeure, the employee must immediately notify the company and send it, within a maximum of seventy-two (72) hours, the precise justification for his absence. After an absence due to illness or lasting more than twenty-four (24) hours, the justification shall take the form of a medical certificate issued by a medical doctor indicating the probable duration of rest, the same formality being required in the event of an extension of the initial sick leave. Any unauthorized or unjustified absence of the employee shall be deducted from his salary.
</p>

<div class="article-title">Article 5 - Working hours and remuneration</div>
<p>
    The employee is subject to the working hours in force, in compliance with legal rules.<br>
    The employee shall be registered with the National Social Security Fund (CNSS) and with all other legal requirements.
</p>

<p>He will receive a gross monthly salary broken down as follows:</p>

<table class="salary-table">
    <tr>
        <td>Basic monthly salary:</td>
        <td class="amount">{{ $fmtAmount($contract->basic_salary) }}</td>
    </tr>
    <tr>
        <td>KPI (performance-based):</td>
        <td class="amount">{{ $fmtAmount($contract->kpi_bonus) }}</td>
    </tr>
    <tr>
        <td>Transport:</td>
        <td class="amount">{{ $fmtAmount($contract->transport_allowance) }}</td>
    </tr>
    <tr>
        <td>Communication:</td>
        <td class="amount">{{ $fmtAmount($contract->communication_allowance) }}</td>
    </tr>
</table>

<p>The employee will receive a payslip showing the various components of the remuneration</p>

<div class="article-title">Article 6 - Non-competition</div>
<p>
    The employee declares that he is free of any commitment and is not bound by any non-competition clause with a previous employer. He owes the whole of his professional activity to the employer. He is prohibited from carrying out, even outside working hours, any professional activity likely to compete with or hinder the provision of services of the user employer.
</p>

<div class="article-title">Article 7 - Termination procedure</div>
<p>
    Except in the case of renewal, this contract ends upon expiry of the agreed date specified in Article 1 hereof. However, before its expiry, it may be terminated in the cases set out in the Labor Code.
</p>

<div class="article-title">Article 8 - Disciplinary measures</div>
<p>
    Any violation of discipline or safety rules shall be sanctioned in accordance with the provisions of the internal regulations.<br>
    In the event of serious negligence on the part of the employee established by the user employer, the employer shall decide to dismiss him without notice.
</p>

<div class="article-title">Article 9 - Jurisdiction clause</div>
<p>
    For any dispute arising from the interpretation and performance of this agreement, the parties undertake to seek an amicable settlement.<br>
    Should the disagreement persist, the more diligent party may bring the matter before the labor court of Burkina Faso.
</p>

<p style="margin-top: 10px;">
    Done at <strong>{{ $contract->done_at ?: 'Ouagadougou' }}</strong>, on <strong>{{ $issueLong }}</strong>.
</p>

<table class="signature-table">
    <tr>
        <td>Employer's signature</td>
        <td>
            Employee's signature<br>
            Preceded by the handwritten words<br>
            “Read and approved”
        </td>
    </tr>
</table>

<div class="signatory-block">
    <strong>{{ $contract->signatory_name ?: 'AKUGIRI ATONI LAMISI' }}</strong><br>
    {{ $contract->signatory_title ?: 'Group Head- SBP Africa.' }}<br>
    Date: {{ $issueSlash }}
</div>

</body>
</html>
