<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vessel_consumption_daily', function (Blueprint $table) {
            $table->string('exh_me_temp_unit_min_max', 64)->nullable();
            $table->decimal('load_me_ind', 10, 2)->nullable();
            $table->decimal('me_tc_rpm', 12, 2)->nullable();
            $table->decimal('me_tc_no1_temp_in', 10, 2)->nullable();
            $table->decimal('me_tc_no1_temp_out', 10, 2)->nullable();
            $table->decimal('me_tc_no2_rpm', 12, 2)->nullable();
            $table->decimal('me_tc_no2_temp_in', 10, 2)->nullable();
            $table->decimal('me_tc_no2_temp_out', 10, 2)->nullable();
            $table->decimal('scav_air_press', 10, 3)->nullable();
            $table->decimal('scav_air_temp', 10, 2)->nullable();
            $table->string('sea_state', 100)->nullable();
            $table->string('wind_direction', 100)->nullable();
            $table->string('force_wind_direction', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('vessel_consumption_daily', function (Blueprint $table) {
            $table->dropColumn([
                'exh_me_temp_unit_min_max',
                'load_me_ind',
                'me_tc_rpm',
                'me_tc_no1_temp_in',
                'me_tc_no1_temp_out',
                'me_tc_no2_rpm',
                'me_tc_no2_temp_in',
                'me_tc_no2_temp_out',
                'scav_air_press',
                'scav_air_temp',
                'sea_state',
                'wind_direction',
                'force_wind_direction',
            ]);
        });
    }
};
