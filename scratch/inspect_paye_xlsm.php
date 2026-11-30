<?php
require __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

$files = [
    'C:/Users/Prince Otoo Essel/.gemini/antigravity/brain/6ce9706a-eb3d-433d-a848-8f67feda5bc6/.user_uploaded/media_1795780805254_ef0976dd.xlsm',
    'C:/Users/Prince Otoo Essel/.gemini/antigravity/brain/6ce9706a-eb3d-433d-a848-8f67feda5bc6/.user_uploaded/media_1795781287465_99879df0.xlsm',
];

foreach ($files as $idx => $path) {
    echo "==========================================================\n";
    echo "FILE " . ($idx + 1) . ": $path\n";
    echo "Exists: " . (file_exists($path) ? 'YES (' . filesize($path) . ' bytes)' : 'NO') . "\n";
    if (!file_exists($path)) continue;

    try {
        $spreadsheet = IOFactory::load($path);
        echo "Has Macros: " . ($spreadsheet->hasMacros() ? 'YES' : 'NO') . "\n";
        echo "Sheet Count: " . $spreadsheet->getSheetCount() . "\n";
        foreach ($spreadsheet->getSheetNames() as $sIdx => $sheetName) {
            $sheet = $spreadsheet->getSheet($sIdx);
            $highestRow = $sheet->getHighestRow();
            $highestCol = $sheet->getHighestColumn();
            echo "\n--- Sheet [$sIdx]: '$sheetName' (Rows: $highestRow, Cols: $highestCol) ---\n";
            $maxPrintRows = min($highestRow, 25);
            for ($r = 1; $r <= $maxPrintRows; $r++) {
                $rowVals = [];
                $hasData = false;
                $colIter = $sheet->getRowIterator($r, $r)->current()->getCellIterator();
                $colIter->setIterateOnlyExistingCells(true);
                foreach ($colIter as $cell) {
                    $val = $cell->getValue();
                    if ($val !== null && $val !== '') {
                        $hasData = true;
                        $coord = $cell->getCoordinate();
                        $strVal = is_string($val) ? str_replace(["\r", "\n"], ' ', $val) : (string)$val;
                        if (strlen($strVal) > 80) $strVal = substr($strVal, 0, 77) . '...';
                        $rowVals[] = "$coord: $strVal";
                    }
                }
                if ($hasData) {
                    echo "Row $r: " . implode(' | ', $rowVals) . "\n";
                }
            }
        }
    } catch (\Throwable $e) {
        echo "ERROR: " . $e->getMessage() . "\n";
    }
    echo "\n";
}
