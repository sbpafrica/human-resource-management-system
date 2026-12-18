<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('contractmelcomemprenew') && !Schema::hasColumn('contractmelcomemprenew', 'client')) {
            DB::statement("SET SESSION sql_mode = ''");
            Schema::table('contractmelcomemprenew', function (Blueprint $table) {
                $table->string('client', 100)->nullable()->index()->after('id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('contractmelcomemprenew') && Schema::hasColumn('contractmelcomemprenew', 'client')) {
            DB::statement("SET SESSION sql_mode = ''");
            Schema::table('contractmelcomemprenew', function (Blueprint $table) {
                $table->dropColumn('client');
            });
        }
    }
};
