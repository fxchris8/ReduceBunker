<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('voyages', function (Blueprint $table) {
            $table->unsignedSmallInteger('voyage_seq')->nullable()->after('voyage_no');
            $table->smallInteger('voyage_year')->nullable()->after('voyage_seq');
            $table->string('pairing_status', 32)->default('belum_dipasangkan')->after('trip_id');
            $table->text('pairing_note')->nullable()->after('pairing_status');
            $table->index(['vessel_id', 'voyage_year', 'voyage_seq'], 'voyages_seq_lookup');
        });
    }

    public function down(): void
    {
        Schema::table('voyages', function (Blueprint $table) {
            $table->dropIndex('voyages_seq_lookup');
            $table->dropColumn(['voyage_seq', 'voyage_year', 'pairing_status', 'pairing_note']);
        });
    }
};
