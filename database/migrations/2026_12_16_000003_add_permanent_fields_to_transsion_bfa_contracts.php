<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('transsion_bfa_contracts')) {
            Schema::table('transsion_bfa_contracts', function (Blueprint $table) {
                if (!Schema::hasColumn('transsion_bfa_contracts', 'language')) {
                    $table->string('language', 10)->default('en')->after('contract_type');
                }
                if (!Schema::hasColumn('transsion_bfa_contracts', 'working_hours')) {
                    $table->string('working_hours', 150)->nullable()->after('probation_period');
                }
                if (!Schema::hasColumn('transsion_bfa_contracts', 'work_allowance')) {
                    $table->decimal('work_allowance', 12, 2)->nullable()->after('kpi_bonus');
                }
                if (!Schema::hasColumn('transsion_bfa_contracts', 'housing_allowance')) {
                    $table->decimal('housing_allowance', 12, 2)->nullable()->after('transport_allowance');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('transsion_bfa_contracts')) {
            Schema::table('transsion_bfa_contracts', function (Blueprint $table) {
                foreach (['language', 'working_hours', 'work_allowance', 'housing_allowance'] as $col) {
                    if (Schema::hasColumn('transsion_bfa_contracts', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
