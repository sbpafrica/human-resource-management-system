<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

$clients = \Illuminate\Support\Facades\DB::table('client')
    ->select('id', 'client_name', 'client_dbname', 'short_name', 'country', 'currency', 'is_active', 'payroll_config')
    ->orderBy('display_order')
    ->get();

foreach ($clients as $c) {
    echo sprintf("%-3d | %-22s | %-15s | %-6s | %-5s | active=%s\n",
        $c->id,
        substr($c->short_name ?? $c->client_name, 0, 22),
        $c->client_dbname,
        $c->country ?? 'NULL',
        $c->currency ?? 'NULL',
        $c->is_active ?? 'NULL'
    );
}
