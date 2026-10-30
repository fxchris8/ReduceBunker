<?php

namespace Database\Seeders;

use App\Models\VesselSisterType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class VesselSisterSeeder extends Seeder
{
    /**
     * Daftar awal Tipe Kapal (Sistership) dan Non Sister Ship
     * berdasarkan dokumen Tipe Kapal (Sistership).md.
     */
    private const INITIAL_VESSELS = [
        'AKA' => 'AKASHIA',
        'DER' => 'DERAJAT',
        'FOR' => 'FORTUNE',
        'MAG' => 'MAGELLAN',
        'ASG' => 'ARMADA SEGARA',
        'ASN' => 'ARMADA SENADA',
        'ASR' => 'ARMADA SERASI',
        'BAU' => 'BALI AYU',
        'BGI' => 'BALI GIANYAR',
        'BSA' => 'BALI SANUR',
        'HAN' => 'SPIL HANA',
        'HAP' => 'SPIL HAPSRI',
        'HAS' => 'SPIL HASYA',
        'HAY' => 'SPIL HAYU',
        'MAA' => 'MANALAGI ASTA',
        'MIA' => 'MANALAGI ASTI',
        'MBU' => 'MINAS BARU',
        'SBR' => 'SELILI BARU',
        'MHI' => 'MANALAGI HITA',
        'MSM' => 'MANALAGI SAMBA',
        'OEM' => 'ORIENTAL EMERALD',
        'OSI' => 'ORIENTAL SILVER',
        'OJA' => 'ORIENTAL JADE',
        'ORU' => 'ORIENTAL RUBY',
        'OPA' => 'ORIENTAL PACIFIC',
        'OSA' => 'ORIENTAL SAMUDERA',
        'PHK' => 'PULAU HOKI',
        'PLA' => 'PULAU LAYANG',
        'PWE' => 'PULAU WETAR',
        'RAH' => 'SPIL RAHAYU',
        'REN' => 'SPIL RENATA',
        'RET' => 'SPIL RETNO',
        'RAT' => 'SPIL RATNA',
        'RUM' => 'SPIL RUMI',
        'TBE' => 'TELUK BERAU',
        'TBI' => 'TELUK BINTUNI',
        'TFL' => 'TELUK FLAMINGGO',
        'TIT' => 'TITANIUM',
        'VER' => 'VERTIKAL',
        'ODI' => 'ORIENTAL DIAMOND',
        'PRI' => 'PEKAN RIAU',
        'KAA' => 'KAPPA',
        'LUZ' => 'LUZON',
        'OGA' => 'ORIENTAL GALAXY',
        'OGO' => 'ORIENTAL GOLD',
    ];

    private const SISTER_TYPES = [
        'Tipe 1' => ['AKA', 'DER', 'FOR', 'MAG'],
        'Tipe 2' => ['ASG', 'ASN', 'ASR'],
        'Tipe 3' => ['BAU', 'BGI', 'BSA'],
        'Tipe 4' => ['HAN', 'HAP', 'HAS', 'HAY'],
        'Tipe 5' => ['MAA', 'MIA'],
        'Tipe 6' => ['MBU', 'SBR'],
        'Tipe 7' => ['MHI', 'MSM'],
        'Tipe 8' => ['OEM', 'OSI'],
        'Tipe 9' => ['OJA', 'ORU'],
        'Tipe 10' => ['OPA', 'OSA'],
        'Tipe 11' => ['PHK', 'PLA', 'PWE'],
        'Tipe 12' => ['RAH', 'REN', 'RET'],
        'Tipe 13' => ['RAT', 'RUM'],
        'Tipe 14' => ['TBE', 'TBI', 'TFL'],
        'Tipe 15' => ['TIT', 'VER'],
        'Non Sister Ship' => ['ODI', 'PRI', 'KAA', 'LUZ', 'OGA', 'OGO'],
    ];

    public function run(): void
    {
        $now = now();

        $vesselRows = [];
        foreach (self::INITIAL_VESSELS as $vesselId => $vesselName) {
            $vesselRows[] = [
                'vessel_id' => $vesselId,
                'vessel_name' => $vesselName,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('vessels')->insertOrIgnore($vesselRows);

        $order = 1;
        foreach (self::SISTER_TYPES as $typeName => $vesselIds) {
            $isNonSister = $typeName === 'Non Sister Ship';
            $sisterType = VesselSisterType::updateOrCreate(
                ['name' => $typeName],
                [
                    'description' => $isNonSister ? 'Kapal yang tidak termasuk kelompok sistership' : null,
                    'is_non_sister' => $isNonSister,
                    'sort_order' => $isNonSister ? 999 : $order++,
                ]
            );

            DB::table('vessels')
                ->whereIn('vessel_id', $vesselIds)
                ->update([
                    'sister_type_id' => $sisterType->id,
                    'updated_at' => $now,
                ]);
        }
    }
}
