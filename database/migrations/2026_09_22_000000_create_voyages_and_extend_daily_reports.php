<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voyages', function (Blueprint $table) {
            $table->id();
            $table->char('source_key', 64)->unique();
            $table->string('vessel_id', 20)->index();
            $table->string('departure_port')->index();
            $table->string('destination')->index();
            $table->dateTime('departure_at')->nullable();
            $table->dateTime('arrival_at')->nullable()->index();
            $table->decimal('duration_hours', 10, 2)->nullable();
            $table->decimal('distance_nm', 12, 2)->nullable();
            $table->decimal('average_speed_knots', 10, 2)->nullable();
            $table->decimal('total_mfo', 14, 2)->default(0);
            $table->decimal('total_hsd', 14, 2)->default(0);
            $table->decimal('rob_mfo', 14, 2)->nullable();
            $table->decimal('rob_hsd', 14, 2)->nullable();
            $table->string('source', 20)->default('excel');
            $table->json('arrival_payload');
            $table->json('departure_payload')->nullable();
            $table->timestamps();

            $table->index(['vessel_id', 'departure_port', 'destination'], 'voyages_vessel_route_index');
        });

        Schema::table('vessel_consumption_daily', function (Blueprint $table) {
            $table->decimal('ship_speed', 10, 2)->nullable()->after('steam_dist');
            $table->string('position')->nullable()->after('ship_speed');
            $table->json('raw_payload')->nullable()->after('remarks');
        });
    }

    public function down(): void
    {
        Schema::table('vessel_consumption_daily', function (Blueprint $table) {
            $table->dropColumn(['ship_speed', 'position', 'raw_payload']);
        });

        Schema::dropIfExists('voyages');
    }
};
