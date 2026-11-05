<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('voyages', function (Blueprint $table) {
            $table->decimal('at_sea_hours', 10, 2)->nullable()->after('duration_hours');
            $table->decimal('mfo_at_sea', 14, 2)->nullable();
            $table->decimal('mfo_at_manoeuvring', 14, 2)->nullable();
            $table->decimal('hsd_at_sea', 14, 2)->nullable();
            $table->decimal('hsd_at_manoeuvring', 14, 2)->nullable();
            $table->decimal('ae_mfo_at_sea', 14, 2)->nullable();
            $table->decimal('ae_mfo_at_manoeuvring', 14, 2)->nullable();
            $table->decimal('ae_hsd_at_sea', 14, 2)->nullable();
            $table->decimal('ae_hsd_at_manoeuvring', 14, 2)->nullable();
            $table->decimal('boiler_mfo_at_sea', 14, 2)->nullable();
            $table->decimal('boiler_mfo_at_manoeuvring', 14, 2)->nullable();
            $table->decimal('boiler_hsd_at_sea', 14, 2)->nullable();
            $table->decimal('boiler_hsd_at_manoeuvring', 14, 2)->nullable();
            $table->decimal('total_wbt', 14, 2)->nullable();
            $table->decimal('fresh_water', 14, 2)->nullable();
            $table->decimal('me_sump_cm', 10, 2)->nullable();
            $table->decimal('me_sump_liter', 14, 2)->nullable();
            $table->decimal('rob_ae_lo', 14, 2)->nullable();
            $table->decimal('rob_me_lo', 14, 2)->nullable();
            $table->decimal('rob_cyl_oil', 14, 2)->nullable();
            $table->decimal('rob_hydraulic_lo', 14, 2)->nullable();
            $table->string('voyage_no', 32)->nullable();
            $table->text('remarks')->nullable();
            $table->text('remarks_duration')->nullable();
            $table->unsignedBigInteger('trip_id')->nullable()->index();
        });

        Schema::table('vessel_consumption_daily', function (Blueprint $table) {
            $table->decimal('selisih', 14, 2)->nullable();
            $table->decimal('excess_ae_hsd', 14, 2)->nullable();
            $table->decimal('excess_ae_mfo', 14, 2)->nullable();
            $table->decimal('excess_mefo', 14, 2)->nullable();
            $table->decimal('me_rpm', 10, 2)->nullable();
            $table->decimal('prop_slip', 10, 2)->nullable();
            $table->decimal('daya_me_kw', 14, 2)->nullable();
            $table->decimal('daya_ae_1_kw', 14, 2)->nullable();
            $table->decimal('load_ae_1', 14, 2)->nullable();
            $table->decimal('load_ae_2', 14, 2)->nullable();
            $table->decimal('load_ae_3', 14, 2)->nullable();
            $table->decimal('load_ae_4', 14, 2)->nullable();
            $table->decimal('ae_count', 10, 2)->nullable();
            $table->decimal('reefer20', 10, 2)->nullable();
            $table->decimal('reefer40', 10, 2)->nullable();
            $table->decimal('total_rf', 10, 2)->nullable();
            $table->decimal('l_ae_rf', 14, 2)->nullable();
            $table->decimal('l_ae_rf_h', 14, 2)->nullable();
            $table->decimal('jml_crane', 10, 2)->nullable();
            $table->decimal('crane_duration', 14, 2)->nullable();
            $table->decimal('total_crane', 14, 2)->nullable();
            $table->decimal('me_manuev_consum', 14, 2)->nullable();
            $table->decimal('bl_ae', 14, 2)->nullable();
            $table->decimal('bl_me_hsd', 14, 2)->nullable();
            $table->decimal('emg', 14, 2)->nullable();
            $table->string('departure', 255)->nullable();
            $table->string('destination', 255)->nullable();
            $table->decimal('distance_to_go', 14, 2)->nullable();
        });

        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->string('vessel_id', 20)->index();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->index('started_at');
            $table->unsignedSmallInteger('leg_count')->default(1);
            $table->string('route_chain', 512)->nullable();
            $table->decimal('total_nm', 14, 2)->nullable();
            $table->decimal('total_mfo', 14, 2)->nullable();
            $table->decimal('total_hsd', 14, 2)->nullable();
            $table->decimal('at_sea_hours', 12, 2)->nullable();
            $table->decimal('calendar_hours', 12, 2)->nullable();
            $table->decimal('total_wbt', 14, 2)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trips');

        Schema::table('vessel_consumption_daily', function (Blueprint $table) {
            $table->dropColumn([
                'selisih', 'excess_ae_hsd', 'excess_ae_mfo', 'excess_mefo', 'me_rpm', 'prop_slip',
                'daya_me_kw', 'daya_ae_1_kw', 'load_ae_1', 'load_ae_2', 'load_ae_3', 'load_ae_4',
                'ae_count', 'reefer20', 'reefer40', 'total_rf', 'l_ae_rf', 'l_ae_rf_h',
                'jml_crane', 'crane_duration', 'total_crane', 'me_manuev_consum', 'bl_ae', 'bl_me_hsd',
                'emg', 'departure', 'destination', 'distance_to_go',
            ]);
        });

        Schema::table('voyages', function (Blueprint $table) {
            $table->dropIndex(['trip_id']);
            $table->dropColumn([
                'at_sea_hours', 'mfo_at_sea', 'mfo_at_manoeuvring', 'hsd_at_sea', 'hsd_at_manoeuvring',
                'ae_mfo_at_sea', 'ae_mfo_at_manoeuvring', 'ae_hsd_at_sea', 'ae_hsd_at_manoeuvring',
                'boiler_mfo_at_sea', 'boiler_mfo_at_manoeuvring', 'boiler_hsd_at_sea',
                'boiler_hsd_at_manoeuvring', 'total_wbt', 'fresh_water', 'me_sump_cm', 'me_sump_liter',
                'rob_ae_lo', 'rob_me_lo', 'rob_cyl_oil', 'rob_hydraulic_lo', 'voyage_no',
                'remarks', 'remarks_duration', 'trip_id',
            ]);
        });
    }
};
