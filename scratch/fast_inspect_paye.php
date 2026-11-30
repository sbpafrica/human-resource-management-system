<?php
require __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

$f1 = 'C:/Users/Prince Otoo Essel/.gemini/antigravity/brain/6ce9706a-eb3d-433d-a848-8f67feda5bc6/.user_uploaded/media_1795780805254_ef0976dd.xlsm';
$f2 = 'C:/Users/Prince Otoo Essel/.gemini/antigravity/brain/6ce9706a-eb3d-433d-a848-8f67feda5bc6/.user_uploaded/media_1795781287465_99879df0.xlsm';

echo "MD5 File 1: " . md5_file($f1) . "\n";
echo "MD5 File 2: " . md5_file($f2) . "\n";
echo "Identical: " . (md5_file($f1) === md5_file($f2) ? 'YES' : 'NO') . "\n\n";

$reader = IOFactory::createReaderForFile($f1);
$reader->setReadDataOnly(true);
$spreadsheet = $reader->load($f1);

echo "Sheet Count: " . $spreadsheet->getSheetCount() . "\n";
foreach ($spreadsheet->getSheetNames() as $sIdx => $sheetName) {
    $sheet = $spreadsheet->getSheet($sIdx);
    $highestRow = $sheet->getHighestRow();
    $highestCol = $sheet->getHighestColumn();
    echo "\n==========================================================\n";
    echo "Sheet [$sIdx]: '$sheetName' (Rows: $highestRow, Cols: $highestCol)\n";
    echo "==========================================================\n";

    $maxRows = ($sheetName === 'Notes' || stripos($sheetName, 'instruction') !== false || stripos($sheetName, 'guide') !== false) ? 60 : 15;
    // Also if it's the main data sheet, check first 15 rows + see if there are formulas in row 2-10
    for ($r = 1; $r <= min($highestRow, $maxRows); $r++) {
        $rowVals = [];
        $colIter = $sheet->getRowIterator($r, $r)->current()->getCellIterator();
        $colIter->setIterateOnlyExistingCells(true);
        foreach ($colIter as $cell) {
            $val = $cell->getValue();
            if ($val !== null && $val !== '') {
                $coord = $cell->getCoordinate();
                $strVal = is_string($val) ? str_replace(["\r", "\n"], ' ', $val) : (string)$val;
                if (strlen($strVal) > 100) $strVal = substr($strVal, 0, 97) . '...';
                $rowVals[] = "$coord: $strVal";
            }
        }
        if (!empty($rowVals)) {
            echo "Row $r: " . implode(' | ', $rowVals) . "\n";
        }
    }
}
