<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('vessel_consumption_daily', function (Blueprint $table) {
            $table->decimal('steam_dist', 14, 2)->nullable()->after('steam_time');
            $table->decimal('duration_manuev', 14, 2)->nullable()->after('steam_dist');
            $table->decimal('ae_paralel_duration', 14, 2)->nullable()->after('duration_manuev');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vessel_consumption_daily', function (Blueprint $table) {
            $table->dropColumn(['steam_dist', 'duration_manuev', 'ae_paralel_duration']);
        });
    }
};
