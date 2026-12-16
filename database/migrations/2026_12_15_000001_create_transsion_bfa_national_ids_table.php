<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('transsion_bfa_national_ids')) {
            return;
        }

        Schema::create('transsion_bfa_national_ids', function (Blueprint $table) {
            $table->string('staffid', 50)->primary();
            $table->string('national_id', 100)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transsion_bfa_national_ids');
    }
};
