<?php
require __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

$f1 = 'C:/Users/Prince Otoo Essel/.gemini/antigravity/brain/6ce9706a-eb3d-433d-a848-8f67feda5bc6/.user_uploaded/media_1795780805254_ef0976dd.xlsm';
$spreadsheet = IOFactory::load($f1);

$notes = $spreadsheet->getSheetByName('Completion Notes');
echo "=== COMPLETION NOTES (Rows 8 to 37) ===\n";
for ($r = 8; $r <= $notes->getHighestRow(); $r++) {
    $a = $notes->getCell("A$r")->getValue();
    $b = $notes->getCell("B$r")->getValue();
    $c = $notes->getCell("C$r")->getValue();
    if ($a || $b || $c) {
        echo "Row $r: $a | $b | $c\n";
    }
}

$data = $spreadsheet->getSheetByName('DATA ENTRY');
echo "\n=== DATA ENTRY ROW 14 & ROW 15 EXACT FORMULAS ===\n";
foreach (range('A', 'Z') as $col) {
    $h = $data->getCell("{$col}14")->getValue();
    $v15 = $data->getCell("{$col}15")->getValue();
    $dv = $data->getCell("{$col}15")->hasDataValidation() ? $data->getCell("{$col}15")->getDataValidation()->getFormula1() : '';
    echo "{$col}14: {$h}\n   Row15: " . (is_string($v15) ? $v15 : (string)$v15) . ($dv ? " [Validation: $dv]" : "") . "\n";
}
foreach (['AA', 'AB', 'AC'] as $col) {
    $h = $data->getCell("{$col}14")->getValue();
    $v15 = $data->getCell("{$col}15")->getValue();
    echo "{$col}14: {$h}\n   Row15: " . (is_string($v15) ? $v15 : (string)$v15) . "\n";
}

// Count populated rows (where B is not empty)
$populated = 0;
for ($r = 15; $r <= 10015; $r++) {
    $b = $data->getCell("B$r")->getValue();
    if ($b !== null && $b !== '') $populated++;
}
echo "\nPopulated employee rows in DATA ENTRY: $populated\n";
