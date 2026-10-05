<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maritime_port_aliases', function (Blueprint $table) {
            $table->string('alias')->primary();
            $table->string('canonical');
            $table->unsignedBigInteger('confirmed_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maritime_port_aliases');
    }
};
