<?php
// Inspect internal ZIP structure of paye_template.xlsm to verify how DATA ENTRY sheet & upload_data table are stored
$f1 = 'C:/Users/Prince Otoo Essel/.gemini/antigravity/brain/6ce9706a-eb3d-433d-a848-8f67feda5bc6/.user_uploaded/media_1795780805254_ef0976dd.xlsm';
$zip = new ZipArchive();
if ($zip->open($f1) === true) {
    echo "ZIP entries:\n";
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        echo sprintf("  %-45s (%d bytes)\n", $stat['name'], $stat['size']);
    }
    $zip->close();
}
