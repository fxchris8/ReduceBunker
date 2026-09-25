<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vessel_consumption_daily', function (Blueprint $table) {
            $table->unsignedSmallInteger('fields_reported')->nullable()->after('raw_payload');
        });
    }

    public function down(): void
    {
        Schema::table('vessel_consumption_daily', function (Blueprint $table) {
            $table->dropColumn('fields_reported');
        });
    }
};
