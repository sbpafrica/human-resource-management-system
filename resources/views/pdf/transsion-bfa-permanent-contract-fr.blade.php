<!DOCTYPE html>
<html lang="fr">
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

    $frMonths = [
        1 => 'janvier', 2 => 'février', 3 => 'mars', 4 => 'avril',
        5 => 'mai', 6 => 'juin', 7 => 'juillet', 8 => 'août',
        9 => 'septembre', 10 => 'octobre', 11 => 'novembre', 12 => 'décembre',
    ];
    $formatFrDate = function ($date) use ($frMonths) {
        if (!$date) return 'N/A';
        $c = \Carbon\Carbon::parse($date);
        $day = $c->day === 1 ? '1er' : $c->day;
        return $day . ' ' . $frMonths[$c->month] . ' ' . $c->year;
    };

    $startFr = $formatFrDate($contract->start_date);
    $issueFr = $formatFrDate($contract->issue_date ?: now());
    $issueSlash = $contract->issue_date ? \Carbon\Carbon::parse($contract->issue_date)->format('d/m/Y') : now()->format('d/m/Y');

    $prefixFr = match (trim((string) $contract->gender_prefix)) {
        'Ms.', 'Mrs.', 'Mme' => 'Mme',
        default => 'M.',
    };
    $fmtAmount = fn ($val) => number_format((float) ($val ?? 0), 0, '.', ' ') . ' FCFA';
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

<div class="contract-title">CONTRAT DE TRAVAIL À DURÉE INDÉTERMINÉE</div>

<p>Entre les soussignés :</p>

<p>
    La société <strong>STRATEGIC BUSINESS PROCESS (SBP) SOLUTIONS, SARL, BFA.</strong> 09 BP 687 Ouagadougou 09. Tél : +226 44715435 , constituée selon les lois du Burkina Faso, ci-après dénommée <strong>« l’Employeur »</strong> d’une part
</p>

<p>Et</p>

<p>
    {{ $prefixFr }} <strong>{{ $contract->employee_name }}</strong>, de nationalité {{ $contract->nationality ?: 'burkinabè' }}, demeurant à {{ $contract->residence ?: 'Ouagadougou' }}, ci-après dénommé <strong>« Le salarié »</strong>
</p>

<p><strong>Il a été convenu et arrêté ce qui suit :</strong></p>

<div class="article-title">Article 1 - Engagement, durée et lieu</div>
<p>
    Le salarié est engagé par SBP AFRICA pour être mis à la disposition de <strong>{{ $contract->client_bu ?: 'TECNO BU' }}</strong> afin d’exercer la fonction de <strong>{{ $contract->position ?: 'Channel Supervisor' }}</strong>. Le présent contrat est conclu pour une durée indéterminée pour compter du <strong>{{ $startFr }}</strong>.<br>
    Le lieu de travail est situé à {{ $contract->work_place ?: 'Ouagadougou' }}. Toutefois, l’employé peut être invité à se rendre dans tout autre lieu, dans la ville de {{ $contract->work_place ?: 'Ouagadougou' }} ou en dehors de celle-ci, qui sera recommandé par l’utilisateur ou l’employeur
</p>

<div class="article-title">Article 2 - Convention collective et règlement intérieur</div>
<p>
    Le salarié bénéficiera des dispositions de la convention collective interprofessionnelle et sera soumise au règlement intérieur de l’employeur et à celui de l’utilisateur, conformément au Code du travail et aux textes réglementaires. Il s’engage à respecter les directives et les instructions de travail de l’utilisateur.
</p>

<div class="article-title">Article 3 - Obligations du salarié</div>
<p>
    Le salarié s’efforce de se mettre sous le contrôle et le pouvoir de direction de l’employeur et de l’utilisateur.<br>
    Elle s’engage à garder secret et à ne pas divulguer à des tiers les informations dont elle aurait eu connaissance du fait ou à l’occasion de leur mise à disposition. Ces informations sont réputées confidentielles, pendant la durée du présent contrat et après sa résiliation, sauf obligation légale ou judiciaire ou autorisation contraire donnée par écrit par la partie détentrice ou déposante des informations concernées..
</p>

<div class="article-title">Article 4 - Congés et absences</div>
<p>
    Le salarié a droit à un congé payé de 2.5 jours par mois de service effectif, soit 30 jours par an en collaboration avec le client auquel il est affecté. Toute absence doit être soumise à l’autorisation préalable du responsable des ressources humaines de SBP Solutions. Si l’absence est due à un cas de force majeure, le salarié doit immédiatement en aviser l’entreprise et lui transmettre dans un délai maximum de soixante-douze (72) heures la justification précise de son absence. Après une absence pour cause de maladie ou pour une durée supérieure à vingt-quatre (24) heures, la justification prendra la forme d’un certificat médical établi par un docteur en médecine indiquant la durée probable du repos, la même formalité étant exigée en cas de prolongation de l’arrêt initial. Toute absence non autorisée ou injustifiée du salarié sera déduite du salaire.
</p>

<div class="article-title">Article 5 - Horaires de travail et rémunération</div>
<p>
    Le salarié est soumis aux horaires de travail en vigueur, conformément aux exigences légales :<br>
    Du lundi au vendredi : de {{ $contract->working_hours ?: '09h00 à 17h40' }}<br>
    Le salarié sera immatriculé à la Caisse Nationale de Sécurité Sociale (CNSS), conformément à toutes les autres exigences légales applicables.<br>
    Le salarié percevra un salaire mensuel brut réparti comme suit :
</p>

<table class="salary-table">
    <tr>
        <td>Salaire mensuel de base :</td>
        <td class="amount">{{ $fmtAmount($contract->basic_salary) }}</td>
    </tr>
    <tr>
        <td>KPI (lié à la performance) :</td>
        <td class="amount">{{ $fmtAmount($contract->kpi_bonus) }}</td>
    </tr>
    <tr>
        <td>Indemnité de fonction :</td>
        <td class="amount">{{ $fmtAmount($contract->work_allowance) }}</td>
    </tr>
    <tr>
        <td>Indemnité de transport :</td>
        <td class="amount">{{ $fmtAmount($contract->transport_allowance) }}</td>
    </tr>
    <tr>
        <td>Indemnité de logement :</td>
        <td class="amount">{{ $fmtAmount($contract->housing_allowance) }}</td>
    </tr>
</table>

<p>Le salarié recevra un bulletin de paie détaillant les différents éléments de la rémunération.</p>

<div class="article-title">Article 6 -concurrence</div>
<p>
    Le salarié déclare qu’il est libre de tout engagement et n’est liée par aucune clause de non-concurrence avec un employeur précédent. Elle doit l’ensemble de son activité professionnelle à l’employeur. Il lui est interdit d’exercer même en dehors des heures du travail une activité à caractère professionnel susceptible de concurrencer ou d’entraver la prestation des services de l’employeur utilisateur.
</p>

<div class="article-title">Article 7 - résiliation</div>
<p>
    Le présent contrat est conclu pour une durée indéterminée. Il peut être rompu à l’initiative de l’une ou l’autre des parties, conformément aux dispositions du Code du travail applicable.<br>
    Toute rupture du présent contrat doit être notifiée par écrit à l’autre partie et respecter les délais de préavis et les conditions prévus par la législation du travail.<br>
    La partie qui prend l’initiative de la rupture doit en indiquer le motif dans la notification écrite, conformément aux dispositions légales applicables.
</p>

<div class="article-title">Article 8 - Sanctions disciplinaires</div>
<p>
    Toute violation des règles de discipline ou de sécurité sera sanctionnée conformément aux dispositions du règlement intérieur.<br>
    En cas de négligence grave de la part de la salariée établie par l’employeur utilisateur, l’employeur décidera de la licencier sans préavis.
</p>

<div class="article-title">Article 9 - Clause attributive de juridiction</div>
<p>
    Pour tout litige relatif à l’interprétation ou à l’exécution du présent contrat, les parties s’engagent à rechercher un règlement amiable. En cas de persistance du désaccord, la partie la plus diligente pourra saisir le Tribunal du travail du Burkina Faso.
</p>

<p style="margin-top: 10px;">
    Fait à {{ $contract->done_at ?: 'Ouagadougou' }}, le {{ $issueFr }}.
</p>

<table class="signature-table">
    <tr>
        <td><strong>Signature de l’Employeur</strong></td>
        <td>
            <strong>Signature du Salarié</strong><br>
            Précédé de la mention manuscrite<br>
            « Lu et approuvé »
        </td>
    </tr>
</table>

<div class="signatory-block">
    <strong>{{ $contract->signatory_name ?: 'AKUGIRI ATONI LAMISI' }}</strong><br>
    Responsable du Groupe SBP AFRICA<br>
    Date: {{ $issueSlash }}
</div>

</body>
</html>
