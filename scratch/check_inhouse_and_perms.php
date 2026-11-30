<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 1. Check inhouse employees in newemployeedata
if (Schema::hasTable('newemployeedata')) {
    $companies = DB::table('newemployeedata')
        ->select('company', DB::raw('COUNT(*) as cnt'))
        ->where('company', 'like', '%sbp%')
        ->orWhere('company', 'like', '%inhouse%')
        ->groupBy('company')
        ->get();
    echo "Inhouse in newemployeedata:\n";
    foreach ($companies as $c) {
        echo "  {$c->company}: {$c->cnt}\n";
    }
}

// 2. Check latest inhouse payroll table
$tables = DB::select("SHOW TABLES LIKE 'inhouse%'");
echo "\nInhouse tables:\n";
foreach ($tables as $t) {
    $tbl = array_values((array)$t)[0];
    echo "  $tbl\n";
}

// 3. Check existing permissions in DB
if (Schema::hasTable('permissions')) {
    $perms = DB::table('permissions')->pluck('name')->toArray();
    echo "\nExisting permissions (" . count($perms) . "):\n  " . implode(', ', $perms) . "\n";
}
