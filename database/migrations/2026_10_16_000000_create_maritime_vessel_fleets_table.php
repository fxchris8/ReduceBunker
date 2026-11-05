<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Fleet Division PIC per 1 Mei 2026: PT Salam Pacific Indonesia Lines dan PT Pelayaran Mana Lagi. */
    private const FLEETS = [
        'A' => 'HSJ ODI OJA ORU OSA VEI',
        'B' => 'HSA MBU OGO SBR TIT VER',
        'C' => 'HAN HAP HAS HAY HJE PSM',
        'D' => 'AKA DER FOR KAA MAG RAT RUM',
        'E' => 'ASG ASN ASR MAN OEM OSI',
        'F' => 'ALP GST TOY ALA BAA BAY BRA BRY EPS GLA GMA GSA KIN M05 M03 SBA YYU SRA SRY TEN YBA TRA ZET MRA BET DDU SIG',
        'G' => 'APE LUZ OGA PBE PBI PFA PRI',
        'H' => 'HSG PHK PLA PWE TBE TBI TFL',
        'J1' => 'KLE SLA RAH RET REN',
        'J2' => 'OPA PRA PNN THT PGL',
        'K' => 'BAU BGI BKU BSA PAH PST',
        'M1' => 'MHI MSM MPR MEN',
        'M2' => 'MTI MAR MVI MDA',
        'M3' => 'MWA MYA MAA MIA XSA',
    ];

    public function up(): void
    {
        Schema::create('maritime_vessel_fleets', function (Blueprint $table) {
            $table->string('vessel_id', 10)->primary();
            $table->string('fleet', 10);
            $table->timestamps();
        });
        $now = now();
        $rows = [];
        foreach (self::FLEETS as $fleet => $vessels) {
            foreach (explode(' ', $vessels) as $vessel) {
                $rows[] = ['vessel_id' => $vessel, 'fleet' => $fleet, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        DB::table('maritime_vessel_fleets')->insert($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('maritime_vessel_fleets');
    }
};
