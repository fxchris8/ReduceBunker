<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voyage_departure_reports', function (Blueprint $table) {
            $table->id();
            $table->char('source_key', 64)->unique();
            $table->string('vessel_id', 20);
            $table->string('destination');
            $table->dateTime('departed_at');
            $table->json('payload');
            $table->timestamps();
            $table->index(['vessel_id', 'destination', 'departed_at'], 'departure_match_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voyage_departure_reports');
    }
};
