<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vessel_sister_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('description', 255)->nullable();
            $table->boolean('is_non_sister')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('vessels', function (Blueprint $table) {
            $table->foreignId('sister_type_id')
                ->nullable()
                ->after('vc_main_power')
                ->constrained('vessel_sister_types')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('vessels', function (Blueprint $table) {
            $table->dropForeign(['sister_type_id']);
            $table->dropColumn('sister_type_id');
        });

        Schema::dropIfExists('vessel_sister_types');
    }
};
