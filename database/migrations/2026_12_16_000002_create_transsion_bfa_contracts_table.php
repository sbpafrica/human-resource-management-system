<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('transsion_bfa_contracts')) {
            Schema::create('transsion_bfa_contracts', function (Blueprint $table) {
                $table->id();
                $table->string('contract_type', 100)->default('fixed_term')->index();
                $table->string('staff_id', 50)->nullable()->index();
                $table->string('employee_name', 200);
                $table->string('gender_prefix', 20)->default('Mr.');
                $table->string('nationality', 100)->nullable();
                $table->string('residence', 150)->nullable();
                $table->string('client_bu', 150)->nullable();
                $table->string('position', 150)->nullable();
                $table->string('work_place', 150)->nullable();
                $table->date('start_date')->nullable();
                $table->date('end_date')->nullable();
                $table->string('probation_period', 100)->nullable();
                $table->decimal('basic_salary', 12, 2)->nullable();
                $table->decimal('kpi_bonus', 12, 2)->nullable();
                $table->decimal('transport_allowance', 12, 2)->nullable();
                $table->decimal('communication_allowance', 12, 2)->nullable();
                $table->string('done_at', 150)->nullable();
                $table->date('issue_date')->nullable();
                $table->string('signatory_name', 150)->default('AKUGIRI ATONI LAMISI');
                $table->string('signatory_title', 150)->default('Group Head- SBP Africa.');
                $table->string('email', 150)->nullable();
                $table->string('activate', 10)->default('0');
                $table->string('signature', 255)->nullable();
                $table->timestamp('signed_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('transsion_bfa_contracts');
    }
};
