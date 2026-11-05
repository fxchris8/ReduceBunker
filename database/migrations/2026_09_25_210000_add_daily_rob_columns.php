<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vessel_consumption_daily', function (Blueprint $table) {
            $table->decimal('rob_mfo', 14, 2)->nullable()->after('genset_consum_hsd');
            $table->decimal('rob_hsd', 14, 2)->nullable()->after('rob_mfo');
        });
    }

    public function down(): void
    {
        Schema::table('vessel_consumption_daily', function (Blueprint $table) {
            $table->dropColumn(['rob_mfo', 'rob_hsd']);
        });
    }
};
