<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_progress', function (Blueprint $table) {
            $table->id();
            $table->string('sync_type', 20);
            $table->date('target_date');
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('done')->default(0);
            $table->string('status', 20)->default('running');
            $table->string('message', 500)->nullable();
            $table->timestamps();
            $table->unique(['sync_type', 'target_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_progress');
    }
};
