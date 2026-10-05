<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maritime_sync_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // One import at a time prevents concurrent pairing/rebuilds.
            $table->string('active_key')->nullable()->unique();
            $table->date('from_date');
            $table->date('to_date');
            $table->string('status')->default('queued');
            $table->unsignedInteger('completed_days')->default(0);
            $table->unsignedInteger('processed_documents')->default(0);
            $table->json('result')->nullable();
            $table->string('message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maritime_sync_runs');
    }
};
