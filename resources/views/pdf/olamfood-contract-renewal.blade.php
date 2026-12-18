<!DOCTYPE html>
<html>
<head>
    <style>
        @page {
            margin: 20mm 15mm 20mm 15mm;
        }

        body {
            font-family: "Times New Roman", Times, serif;
            margin: 0;
            padding: 0;
            font-size: 12pt;
        }

        h3 {
            font-family: "Times New Roman", Times, serif;
            font-size: 13pt;
            margin: 10px 0 14px 0;
        }

        p {
            font-family: "Times New Roman", Times, serif;
            margin: 0 0 10px 0;
            line-height: 1.45;
            text-align: justify;
        }

        table {
            font-family: "Times New Roman", Times, serif;
            width: 100%;
            border-collapse: collapse;
        }

        .letter-meta {
            width: 100%;
            border-collapse: collapse;
            margin: 0 0 14px 0;
        }

        .letter-meta td {
            padding: 4px 0;
            vertical-align: top;
            text-align: left;
            font-weight: bold;
        }

        .letter-meta td:first-child {
            width: 130px;
        }

        .footer {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            height: auto;
            margin: 0;
            padding: 0;
            text-align: center;
            z-index: 1000;
            display: block !important;
        }

        .content {
            margin-bottom: 24mm;
        }

        .sig-table td {
            padding: 4px 6px;
            vertical-align: middle;
        }
    </style>
</head>

<body>
@php
    $headerPath = public_path('images/sbphead.png');
    $footerPath = public_path('images/footer.png');
    $employerSignaturePath = public_path('images/Annsign.png');

    $employeeSignatureSrc = null;
    if (!empty($signature)) {
        if (str_starts_with($signature, 'data:image')) {
            $employeeSignatureSrc = $signature;
        } else {
            $sigClean = basename($signature);
            $sigPathClean = ltrim($signature, '/');
            $candidatePaths = [
                public_path('images/signatures/' . $sigClean),
                public_path('images/signatures/' . $signature),
                public_path($sigPathClean),
                public_path($signature),
                public_path('storage/images/signatures/' . $sigClean),
                public_path('storage/signatures/' . $sigClean),
                public_path('storage/' . $sigPathClean),
                storage_path('app/public/images/signatures/' . $sigClean),
                storage_path('app/public/signatures/' . $sigClean),
                storage_path('app/public/' . $sigPathClean),
                storage_path('app/signatures/' . $sigClean),
                '/home/u1710176/hrs.sbpafrica.group/public/images/signatures/' . $sigClean,
                '/home/u1710176/hrs.sbpafrica.group/public/storage/images/signatures/' . $sigClean,
            ];
            foreach ($candidatePaths as $path) {
                if (file_exists($path) && is_readable($path)) {
                    $employeeSignatureSrc = 'file://' . realpath($path);
                    break;
                }
            }
        }
    }
@endphp

<div class="content">
    @if(file_exists($headerPath))
        <img src="file://{{ $headerPath }}" style="margin-top: -50px; margin-bottom: 10px; width: 100%;">
    @endif

    <h3 style="text-align: center;">ADDENDUM</h3>

    <table class="letter-meta">
        <tr>
            <td>DATE:</td>
            <td>{{ strtoupper($issuedate) }}</td>
        </tr>
        <tr>
            <td>TO:</td>
            <td>{{ strtoupper($employeename) }}</td>
        </tr>
        <tr>
            <td>FROM:</td>
            <td>SBP AFRICA LTD.</td>
        </tr>
        <tr>
            <td>SUBJECT:</td>
            <td>FIXED TERM CONTRACT RENEWAL</td>
        </tr>
    </table>

    <p style="margin-top: 8px;">Dear {{ $firstname }},</p>

    <p>
        Your current Fixed Term Contract with <strong>SBP Africa Ltd.</strong> assigned to
        <strong>{{ $clientName }}</strong> as <strong>{{ strtoupper($position) }}</strong> expired on
        <strong>{{ $expireddate }}</strong>.
    </p>

    <p>
        However, after careful assessment of your work, management has decided to renew your
        contract effective <strong>{{ $startdate }}</strong> and it expires on <strong>{{ $enddate }}</strong>.
    </p>

    <p>
        However, all other terms of your Fixed-Term Contract remain unchanged.
    </p>

    <p>
        If you accept this contract renewal, kindly sign and return a copy of this letter to the HR
        department within three (3) working days of receipt by mail –
        <span style="color: #1155cc; text-decoration: underline;">{{ $hremail ?: 'hr.sbpafrica@gmail.com' }}</span>
    </p>

    <p>
        Please note that the content of this letter cannot be implemented until the acceptance is received.
    </p>

    <br><br>

    <p style="margin-bottom: 12px;"><strong>EMPLOYER: SBP AFRICA LTD</strong></p>

    <table class="sig-table" style="width: 100%; margin-bottom: 24px;">
        <tr>
            <td style="width: 42%;">
                Antoinette Awuku<br>
                <em><strong>(Human Resource Manager)</strong></em>
            </td>
            <td style="width: 28%; text-align: center;">
                {{ strtoupper($issuedate) }}<br>
                <em>Date</em>
            </td>
            <td style="width: 30%; text-align: center;">
                @if(file_exists($employerSignaturePath))
                    <img src="file://{{ $employerSignaturePath }}" width="90px" style="display:block; margin: 0 auto 2px auto;">
                @endif
                <em>Signature</em>
            </td>
        </tr>
    </table>

    <p style="margin-bottom: 28px;">EMPLOYEE:</p>

    <table class="sig-table" style="width: 100%;">
        <tr>
            <td style="width: 42%;">
                @if($employeeSignatureSrc)
                    <div style="margin-bottom: 2px;">{{ strtoupper($employeename) }}</div>
                @endif
                <em>Full name</em>
            </td>
            <td style="width: 28%; text-align: center;">
                @if($employeeSignatureSrc)
                    <div style="margin-bottom: 2px;">{{ $datecreated ?? $issuedate ?? '' }}</div>
                @endif
                <em>Date</em>
            </td>
            <td style="width: 30%; text-align: center;">
                @if($employeeSignatureSrc)
                    <img src="{{ $employeeSignatureSrc }}" width="120px" style="display:block; margin: 0 auto 2px auto;">
                @endif
                <em>Signature</em>
            </td>
        </tr>
    </table>
</div>

@if(file_exists($footerPath))
    <div class="footer">
        <img src="file://{{ $footerPath }}" style="width: 100%; height: auto; margin: 0; padding: 0;">
    </div>
@endif

</body>
</html>
