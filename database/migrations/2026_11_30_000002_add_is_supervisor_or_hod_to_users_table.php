<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && !Schema::hasColumn('users', 'is_supervisor_or_hod')) {
            Schema::table('users', function (Blueprint $table) {
                $afterCol = Schema::hasColumn('users', 'is_super_admin') ? 'is_super_admin' : 'email';
                $table->boolean('is_supervisor_or_hod')->default(false)->after($afterCol);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'is_supervisor_or_hod')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('is_supervisor_or_hod');
            });
        }
    }
};
