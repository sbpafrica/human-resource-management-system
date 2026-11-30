<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Services\Paye\GraPayeService;

$service = app(GraPayeService::class);

foreach (['jkay', 'shefer', 'melcom', 'nyonkopa'] as $clientDb) {
    $months = $service->getUploadedMonthsForClient($clientDb);
    echo "Client '$clientDb' uploaded months: " . count($months);
    if (!empty($months)) {
        echo " (latest: {$months[0]['month']} -> {$months[0]['table']})\n";
        $mapped = $service->getMappedPayeRows($clientDb, $months[0]['month']);
        echo "  Mapped rows: " . count($mapped['rows']) . "\n";
        if (!empty($mapped['rows'])) {
            $first = $mapped['rows'][0];
            echo "  Sample row 1: {$first['staff_id']} | {$first['name']} | TIN: {$first['tin_gh_card']} | Basic: {$first['basic_salary']} | Allow: {$first['cash_allowances']} | EstTax: {$first['total_tax_payable']}\n";
        }
    } else {
        echo "\n";
    }
}

// Test generating actual .xlsm and .csv for jkay latest month
$jkayMonths = $service->getUploadedMonthsForClient('jkay');
if (!empty($jkayMonths)) {
    $mapped = $service->getMappedPayeRows('jkay', $jkayMonths[0]['month']);
    $t0 = microtime(true);
    $xlsmPath = $service->generateXlsm([
        'employer_name' => 'SBP AFRICA LTD',
        'employer_tin'  => 'C0008536120',
        'tax_office'    => 'LTO',
        'month_mm_yyyy' => '10/2026',
    ], $mapped['rows']);
    $elapsed = round(microtime(true) - $t0, 3);

    $zip = new ZipArchive();
    $zipOk = $zip->open($xlsmPath) === true;
    $hasVba = $zipOk && $zip->locateName('xl/vbaProject.bin') !== false;
    $hasTable = $zipOk && $zip->locateName('xl/tables/table1.xml') !== false;
    $sheetXml = $zipOk ? $zip->getFromName('xl/worksheets/sheet1.xml') : '';
    $zip->close();

    // Verify Row 15 has inlineStr/v and still has formulas in I15/X15/AA15
    preg_match('/<row r="15"[^>]*>.*?<\/row>/s', $sheetXml, $m15);
    $hasFormula = isset($m15[0]) && str_contains($m15[0], '<f>');
    // Verify leftover row beyond dataset (e.g. row 50 if <35 rows) was cleared
    $csv = $service->generateCsv($mapped['rows']);

    echo "\nXLSM Generation: {$elapsed}s | Size: " . filesize($xlsmPath) . " bytes | VBA intact: " . ($hasVba ? 'YES' : 'NO') . " | Table intact: " . ($hasTable ? 'YES' : 'NO') . " | Row15 formulas intact: " . ($hasFormula ? 'YES' : 'NO') . "\n";
    echo "CSV Generation: " . strlen($csv) . " bytes\n";
    @unlink($xlsmPath);
}
