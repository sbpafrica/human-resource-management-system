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
    </style>
</head>
<body>
@php
    $logoPath = public_path('sbpafricalogo.png');
    $logoSrc = file_exists($logoPath) ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath)) : '';

    $startFormatted = $contract->start_date ? \Carbon\Carbon::parse($contract->start_date)->format('F d, Y') : 'N/A';
    $issueLong = $contract->issue_date ? \Carbon\Carbon::parse($contract->issue_date)->format('F d, Y') : now()->format('F d, Y');
    $issueSlash = $contract->issue_date ? \Carbon\Carbon::parse($contract->issue_date)->format('m/d/Y') : now()->format('m/d/Y');

    $fmtAmount = fn ($val) => number_format((float) ($val ?? 0), 0, '.', ',') . ' FCFA';
@endphp

<header>
    <table class="header-table">
        <tr>
            <td style="vertical-align: bottom;">
                <div class="brand-title">SBP SOLUTIONS SARL</div>
                <div class="brand-sub">CENTRE DE DEVELOPMENT RH</div>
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

<div class="contract-title">PERMANENT EMPLOYMENT CONTRACT</div>

<p>Between the undersigned:</p>

<p>
    The company <strong>STRATEGIC BUSINESS PROCESS (SBP) SOLUTIONS, SARL, BFA.</strong> 09 BP 687 Ouagadougou 09. Tel: +226 57542172, incorporated under the laws of Burkina Faso, hereinafter referred to as <strong>“the Employer”</strong> on the one hand
</p>

<p>And</p>

<p>
    {{ $contract->gender_prefix ?: 'Mr.' }} <strong>{{ $contract->employee_name }}</strong>, {{ $contract->nationality ?: 'Burkinabe' }} nationality, residing in {{ $contract->residence ?: 'Ouagadougou' }}, hereinafter referred to as <strong>the “Employee”</strong>
</p>

<p><strong>The following has been agreed and decided:</strong></p>

<div class="article-title">Article 1 - Engagement and Place of Work</div>
<p>
    The employee is hired by SBP Africa to be placed at the disposal of <strong>{{ $contract->client_bu ?: 'TECNO BU' }}</strong> to perform the role of <strong>{{ $contract->position ?: 'Senior Channel Specialist' }}</strong>. This contract is concluded for an indefinite period commencing on <strong>{{ $startFormatted }}</strong>.<br>
    The place of work is in {{ $contract->work_place ?: 'Ouagadougou' }}. However, the employee may be required to travel to any other location, within or outside {{ $contract->work_place ?: 'Ouagadougou' }}, as recommended by {{ $contract->client_bu ?: 'Tecno BU' }} or the Employer.
</p>

<div class="article-title">Article 2 - Collective Agreement and Internal Regulations</div>
<p>
    The employee shall benefit from the provisions of the inter-professional collective agreement and shall be subject to the internal regulations of both the Employer and Syinix, in accordance with the Labour Code and applicable regulatory texts. The employee undertakes to comply with the directives and work instructions of the user employer.
</p>

<div class="article-title">Article 3- Employee Obligations</div>
<p>
    The employee shall place himself under the control and direction of the user and employer.<br>
    The employee undertakes to keep confidential and not to disclose to third parties any information obtained in the course of or in connection with their placement. Such information shall be deemed confidential during the term of this contract and after its termination, unless required by law or judicial obligation, or unless written authorization is given by the party holding the relevant information.
</p>

<div class="article-title">Article 4- Leave and Absences</div>
<p>
    The employee is entitled to paid leave of 2.5 days per month of effective service, i.e. 30 days per year, in coordination with the client to whom they are assigned. Any absence must be submitted for prior authorization to the Human Resources Manager of SBP AFRICA.<br>
    If the absence is due to force majeure, the employee must immediately notify the company and provide precise justification within a maximum period of seventy-two (72) hours. Following an absence due to illness lasting more than twenty-four (24) hours, justification shall take the form of a medical certificate issued by a doctor indicating the probable duration of rest. Any unauthorized or unjustified absence will be deducted from the salary.
</p>

<div class="article-title">Article 5- Working Hours and Remuneration</div>
<p>
    The employee is subject to the working hours in force, in compliance with legal requirements:<br>
    Monday to Friday: {{ $contract->working_hours ?: '09:00 17:40' }}<br>
    The employee will be registered with the National Social Security Fund (CNSS) and all other applicable legal requirements.<br>
    The employee shall receive a monthly gross salary broken down as follows:
</p>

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
        <td>Work allowance:</td>
        <td class="amount">{{ $fmtAmount($contract->work_allowance) }}</td>
    </tr>
    <tr>
        <td>Transport allowance:</td>
        <td class="amount">{{ $fmtAmount($contract->transport_allowance) }}</td>
    </tr>
    <tr>
        <td>Housing allowance:</td>
        <td class="amount">{{ $fmtAmount($contract->housing_allowance) }}</td>
    </tr>
</table>

<p>The employee will receive a payslip detailing the various components of the remuneration.</p>

<div class="article-title">Article 6 - Non-Competition</div>
<p>
    The employee declares that they are free from any prior commitment and are not bound by any non-competition clause with a previous employer. The employee dedicates their entire professional activity to the Employer. The employee is prohibited from engaging, even outside working hours, in any professional activity that could compete with or hinder the delivery of services by the user employer.
</p>

<div class="article-title">Article 7 -Termination Procedure</div>
<p>
    This contract is concluded for an indefinite period. It may be terminated at the initiative of either party, in accordance with the provisions of the applicable Labour Code.<br>
    Any termination of this contract shall be notified in writing to the other party and shall comply with the notice periods and conditions provided for by labour legislation.<br>
    The party initiating the termination shall state the reason for such termination in the written notice, in accordance with the applicable legal provisions.
</p>

<div class="article-title">Article 8- Disciplinary Sanctions</div>
<p>
    Any breach of disciplinary or safety rules shall be sanctioned in accordance with the provisions of the internal regulations. In the event of serious misconduct by the employee as established by the user employer, the Employer reserves the right to proceed with dismissal without notice.
</p>

<div class="article-title">Article 9 - Jurisdiction Clause</div>
<p>
    For any dispute arising from the interpretation or execution of this contract, the parties undertake to seek an amicable settlement. Should the disagreement persist, the most diligent party may bring the matter before the Labour Tribunal of Burkina Faso.
</p>

<p style="margin-top: 10px;">
    Done at {{ $contract->done_at ?: 'Ouagadougou' }}, on {{ $issueLong }}.
</p>

<table class="signature-table">
    <tr>
        <td><strong>Signature of the Employer</strong></td>
        <td>
            <strong>Signature of the Employee</strong><br>
            Preceded by the handwritten note<br>
            "Read and approved"
        </td>
    </tr>
</table>

<div class="signatory-block">
    <strong>{{ $contract->signatory_name ?: 'AKUGIRI ATONI LAMISI' }}</strong><br>
    Group Head – SBP Africa<br>
    Date: {{ $issueSlash }}
</div>

</body>
</html>
