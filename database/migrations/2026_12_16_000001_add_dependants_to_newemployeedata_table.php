<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('newemployeedata') && !Schema::hasColumn('newemployeedata', 'dependants')) {
            Schema::table('newemployeedata', function (Blueprint $table) {
                $table->integer('dependants')->nullable()->after('contact');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('newemployeedata') && Schema::hasColumn('newemployeedata', 'dependants')) {
            Schema::table('newemployeedata', function (Blueprint $table) {
                $table->dropColumn('dependants');
            });
        }
    }
};
