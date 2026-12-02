<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('twellium_overtimes')) {
            Schema::create('twellium_overtimes', function (Blueprint $table) {
                $table->id();
                $table->string('month', 7)->index(); // e.g. 2026-11
                $table->string('staff_id', 64)->index(); // e.g. SBPTWLM2214
                $table->string('staff_name', 150)->nullable();
                $table->string('clock_id', 64)->nullable();
                $table->decimal('basic_salary', 12, 2)->default(0);
                $table->decimal('rate', 12, 4)->default(0);
                $table->string('designation', 150)->nullable();
                $table->decimal('workday_ot_hours', 10, 2)->default(0);
                $table->decimal('workday_ot_amount', 12, 2)->default(0);
                $table->decimal('offday_holiday_ot_hours', 10, 2)->default(0);
                $table->decimal('offday_holiday_ot_amount', 12, 2)->default(0);
                $table->decimal('special_day_ot_hours', 10, 2)->default(0);
                $table->decimal('special_day_ot_amount', 12, 2)->default(0);
                $table->decimal('total_ot_hours', 10, 2)->default(0);
                $table->decimal('total_ot_amount', 12, 2)->default(0);
                $table->unsignedBigInteger('uploaded_by')->nullable();
                $table->timestamps();

                $table->unique(['month', 'staff_id'], 'twellium_ot_month_staff_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('twellium_overtimes');
    }
};
