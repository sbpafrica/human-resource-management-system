<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

foreach (['newemployeedata', 'ssnit', 'petra', 'inhouseoctober26', 'inhouse'] as $tbl) {
    if (Schema::hasTable($tbl)) {
        echo "Table '$tbl': " . implode(', ', Schema::getColumnListing($tbl)) . "\n\n";
    } else {
        // check latest inhouse table
        if (str_starts_with($tbl, 'inhouse')) {
            $found = DB::select("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'inhouse%' ORDER BY TABLE_NAME DESC LIMIT 3");
            foreach ($found as $f) {
                echo "Table '{$f->TABLE_NAME}': " . implode(', ', Schema::getColumnListing($f->TABLE_NAME)) . "\n\n";
            }
        }
    }
}
