<?php
// Inspect exact XML of rows 6-10 and rows 15-16 and row 53 (first blank formula row) in sheet1.xml
$f1 = 'C:/Users/Prince Otoo Essel/.gemini/antigravity/brain/6ce9706a-eb3d-433d-a848-8f67feda5bc6/.user_uploaded/media_1795780805254_ef0976dd.xlsm';
$zip = new ZipArchive();
$zip->open($f1);
$xml = $zip->getFromName('xl/worksheets/sheet1.xml');
$shared = $zip->getFromName('xl/sharedStrings.xml');
$zip->close();

// Extract rows 6, 8, 10, 15, 53
foreach ([6, 8, 10, 15, 53] as $r) {
    if (preg_match('/<row r="' . $r . '"[^>]*>.*?<\/row>/s', $xml, $m)) {
        echo "=== ROW $r ===\n" . substr($m[0], 0, 2500) . "\n\n";
    } else {
        echo "=== ROW $r NOT FOUND ===\n";
    }
}
