<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('contracttranssionemprenew') && !Schema::hasColumn('contracttranssionemprenew', 'client')) {
            Schema::table('contracttranssionemprenew', function (Blueprint $table) {
                $table->string('client', 100)->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('contracttranssionemprenew') && Schema::hasColumn('contracttranssionemprenew', 'client')) {
            Schema::table('contracttranssionemprenew', function (Blueprint $table) {
                $table->dropIndex(['client']);
                $table->dropColumn('client');
            });
        }
    }
};
