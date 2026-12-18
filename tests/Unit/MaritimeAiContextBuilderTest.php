<?php

namespace Tests\Unit;

use App\Models\FuelBaseline;
use App\Services\MaritimeAiClient;
use App\Services\MaritimeAiContextBuilder;
use PHPUnit\Framework\TestCase;

class MaritimeAiContextBuilderTest extends TestCase
{
    public function test_builds_operational_context_with_engine_telemetry_and_without_reporting_quality(): void
    {
        $builder = new MaritimeAiContextBuilder;
        $baseline = new FuelBaseline([
            'vessel_id' => 'FIX',
            'me_fuel_type' => 'MFO',
            'ae_fuel_type' => 'HSD',
            'static_bl_me' => 520,
            'static_bl_ae' => 65,
            'bl_l_nm' => 45,
            'speed' => 11,
            'bl_ae_1_reffer' => 20,
            'ae_parallel_2' => 45,
        ]);

        $vessel = [
            'fleet' => 'A',
            'headline' => [
                'passages' => 6,
                'complete_passages' => 5,
                'incomplete' => 1,
                'sea_days' => 24,
                'noted_rows' => 2,
                'sea_nm_known' => 5760.4,
                'speed' => 10.45,
                'rates' => [
                    'coverage' => ['reports' => 24, 'valid' => 22],
                    'per_nm' => ['me' => 46.84],
                    'per_24h' => ['mfo' => 11250.2],
                    'per_day' => ['hsd' => 1450.3, 'parts' => ['ae' => 1100.0, 'boiler' => 250.3, 'genset' => 100.0]],
                ],
            ],
            'fleet_prop_slip' => ['basis' => 'kw_dwt_10pct', 'median' => 11.2, 'diff_pt' => 5.4, 'vessels' => 4, 'peer_ids' => ['MBU', 'RAT', 'RUM'], 'power_kw' => 2500.0, 'dwt' => 8000.0],
            'routes' => [
                [
                    'origin' => 'SURABAYA',
                    'destination' => 'MAKASSAR',
                    'passages' => 4,
                    'distance_median' => 450.2,
                    'me_per_nm' => 47.12,
                    'fuel_mfo_median' => 21000.0,
                    'fuel_hsd_median' => 3000.0,
                ],
            ],
        ];

        $evidence = [
            'me_fuel' => 'mfo',
            'full_days' => 22,
            'patterns' => [
                [
                    'code' => 'per_jam',
                    'share' => 0.636,
                    'value' => 450.0,
                    'matched' => 14,
                    'days' => 22,
                    'speed' => ['low' => 9.1, 'high' => 11.8, 'reports' => 14],
                ],
            ],
            'months' => [
                'me_nm' => [
                    'center' => 46.8,
                    'lower' => 40.0,
                    'upper' => 53.5,
                    'points' => [
                        ['month' => '2026-05', 'value' => 45.2],
                        ['month' => '2026-06', 'value' => 55.1],
                    ],
                    'outside' => ['2026-06' => 'atas'],
                ],
            ],
            'meanings' => [
                'me_nm' => [
                    '2026-06' => ['kind' => 'boros', 'pct' => 17.7, 'text' => 'lebih boros 18%'],
                ],
            ],
            'engine_performance' => [
                'tc_load' => [
                    'tc1' => [
                        'reports' => 10,
                        'tc_rpm_median' => 13500.0,
                        'y_median' => 74.5,
                        'ratio_median' => 0.0055,
                        'ratio_min' => 0.0050,
                        'ratio_max' => 0.0062,
                        'regression' => ['slope' => 0.005, 'intercept' => 5.0, 'r' => 0.872],
                        'points' => [
                            ['date' => '2026-06-01', 'x' => 13500, 'y' => 74.0, 'ratio' => 0.00548],
                            ['date' => '2026-06-02', 'x' => 13000, 'y' => 78.0, 'ratio' => 0.00600],
                        ],
                    ],
                    'tc2' => null,
                ],
                'tc_scav' => [
                    'tc1' => [
                        'reports' => 10,
                        'tc_rpm_median' => 13500.0,
                        'y_median' => 1.85,
                        'ratio_median' => 0.000137,
                        'ratio_min' => 0.000110,
                        'ratio_max' => 0.000150,
                        'regression' => ['slope' => 0.0001, 'intercept' => 0.1, 'r' => 0.910],
                        'points' => [
                            ['date' => '2026-06-01', 'x' => 13500, 'y' => 1.85, 'ratio' => 0.000137, 'scav_air_temp' => 42.0],
                            ['date' => '2026-06-02', 'x' => 13200, 'y' => 1.60, 'ratio' => 0.000121, 'scav_air_temp' => 46.0],
                        ],
                    ],
                    'tc2' => null,
                ],
                'exhaust_temp' => [
                    'reports' => 10,
                    'min_median' => 310.0,
                    'max_median' => 365.0,
                    'spread_median' => 55.0,
                    'spread_max' => 82.0,
                    'overall_min' => 295.0,
                    'overall_max' => 395.0,
                    'has_tc2' => false,
                    'points' => [
                        ['date' => '2026-06-01', 'min' => 310.0, 'max' => 360.0, 'spread' => 50.0],
                        ['date' => '2026-06-02', 'min' => 313.0, 'max' => 395.0, 'spread' => 82.0],
                    ],
                ],
            ],
            'engine_diagnostics' => [
                'periode_pengamatan' => ['mulai' => '2026-06-01', 'sampai' => '2026-06-07', 'jumlah_laporan' => 7],
                'periode_baseline' => ['mulai' => '2026-05-01', 'sampai' => '2026-05-31', 'jumlah_laporan' => 20],
                'indikasi' => ['kode' => 'turbocharger_degradation', 'label' => 'Indikasi Degradasi Performa Turbocharger', 'tingkat' => 'warning'],
                'indikator' => ['air_cooler' => ['status' => 'stabil', 'tingkat' => 'normal']],
            ],
            'prop_slip' => [
                'median' => 16.6,
                'min' => 10.2,
                'max' => 22.4,
                'reports' => 20,
                'points' => [
                    ['month' => '2026-05', 'value' => 14.1, 'reports' => 10],
                    ['month' => '2026-06', 'value' => 18.8, 'reports' => 10],
                ],
            ],
            'speed_share' => [
                ['label' => '10', 'share' => 55.2, 'hours' => 310.0],
                ['label' => '11', 'share' => 30.1, 'hours' => 169.0],
            ],
            'reefer' => [
                'mean' => 1120.4,
                'days' => 20,
                'slope' => 35.4,
                'p' => 0.012,
                'ae' => [
                    ['running' => 1, 'reports' => 15, 'parallel_hours' => null],
                    ['running' => 2, 'reports' => 5, 'parallel_hours' => 21.5],
                ],
            ],
            'ae_reefer' => [
                'single' => ['max' => 24, 'max_date' => '2026-06-05', 'reports' => 15],
                'double' => ['max' => 32, 'max_date' => '2026-06-18', 'reports' => 5],
                'typos' => [['date' => '2026-06-10', 'reefers' => 200]],
                'fuel' => [
                    'extra' => [
                        'limit' => 24,
                        'reports' => 3,
                        'per_day' => 620.0,
                        'pct' => 58.2,
                        'total' => 1860.0,
                    ],
                ],
            ],
            'routes' => ['p' => 0.031, 'spread_pct' => 14.5],
        ];

        $payload = $builder->build(
            'FIX',
            'KM FIXTURE',
            '2026-05-01',
            '2026-06-30',
            $vessel,
            $evidence,
            $baseline,
            ['speed' => 10.5],
            null,
        );

        $this->assertSame('FIX', $payload['kapal']['id']);
        $this->assertSame('KM FIXTURE', $payload['kapal']['nama']);
        $this->assertSame(46.8, $payload['ringkasan_kpi']['laju_bbm']['me_per_nm_l']);
        $this->assertSame(45, $payload['baseline_aktif']['bl_l_per_nm']);
        $this->assertCount(1, $payload['grafik_konsumsi_bulanan_xmr']['me_nm']['di_luar_batas_normal']);

        $engine = $payload['performa_mesin_dan_turbocharger'];
        $this->assertNotNull($engine);
        $this->assertSame(13500.0, $engine['tc_rpm_vs_me_load']['tc_no_1']['tc_rpm_median']);
        $this->assertSame(74.5, $engine['tc_rpm_vs_me_load']['tc_no_1']['me_load_median_persen']);
        $this->assertSame(0.872, $engine['tc_rpm_vs_me_load']['tc_no_1']['korelasi_r']);
        $this->assertSame(1.85, $engine['tc_rpm_vs_scavenge_air']['tc_no_1']['scav_press_median_bar']);
        $this->assertSame(44.0, $engine['tc_rpm_vs_scavenge_air']['tc_no_1']['suhu_udara_bilas_median_c']);
        $this->assertSame(365.0, $engine['suhu_gas_buang_me']['suhu_max_median_c']);
        $this->assertSame(82.0, $engine['suhu_gas_buang_me']['selisih_silinder_maks_c']);
        $this->assertSame('2026-06-02', $engine['suhu_gas_buang_me']['tanggal_suhu_tertinggi']);
        $this->assertSame('turbocharger_degradation', $payload['diagnostik_mesin_terukur']['indikasi']['kode']);
        $this->assertSame('stabil', $payload['diagnostik_mesin_terukur']['indikator']['air_cooler']['status']);

        $this->assertArrayNotHasKey('pola_angka_tetap_kru', $payload);
        $this->assertArrayNotHasKey('resume_anomali_at_sea', $payload);
        $this->assertArrayNotHasKey('laporan_sah_persen', $payload['ringkasan_kpi']);
        $this->assertArrayNotHasKey('laporan_bercatatan', $payload['ringkasan_kpi']);
        $this->assertArrayNotHasKey('jumlah_typo_reefer_dikeluarkan', $payload['ae_dan_reefer']);

        $this->assertSame(16.6, $payload['propeller_slip']['median_persen']);
        $this->assertSame('kW & DWT ±10% (lintas fleet)', $payload['propeller_slip']['pembanding_kapal_serupa']['basis']);
        $this->assertSame(5.4, $payload['propeller_slip']['pembanding_kapal_serupa']['selisih_poin_persen']);
        $this->assertSame(['MBU', 'RAT', 'RUM'], $payload['propeller_slip']['pembanding_kapal_serupa']['kapal_pembanding']);
        $this->assertTrue($payload['ae_dan_reefer']['pengaruh_reefer_signifikan']);
        $this->assertSame('SURABAYA → MAKASSAR', $payload['rute_utama']['daftar_tersering'][0]['rute']);
    }

    public function test_sanitize_summary_converts_legacy_entries_and_filters_reporting_quality(): void
    {
        $cleanLegacy = MaritimeAiClient::sanitizeSummary([
            'status_keseluruhan' => 'perlu_perhatian',
            'ringkasan_eksekutif' => 'Kondisi tc_no_1 normal dengan me_per_nm_l stabil.',
            'temuan_korelasi' => [
                ['judul' => 'Pola angka tetap', 'kategori' => 'kualitas_pelaporan', 'tingkat' => 'sedang', 'penjelasan' => 'Kru mengisi angka sama.'],
                ['judul' => 'Suhu gas buang naik', 'kategori' => 'performa_mesin_tc', 'tingkat' => 'tinggi', 'penjelasan' => 'Periksa suhu_gas_buang_me.'],
            ],
            'rekomendasi' => ['Cek tc_no_1 dan scav_press_median_bar.'],
            'catatan_keterbatasan' => '',
        ]);

        $this->assertSame('warning', $cleanLegacy['status_keseluruhan']);
        $this->assertSame('Kondisi T/C No. 1 normal dengan BBM M/E per NM stabil.', $cleanLegacy['analisis']);
        $this->assertCount(1, $cleanLegacy['temuan_utama']);
        $this->assertSame('Suhu gas buang naik: Periksa M/E Exhaust Temperature.', $cleanLegacy['temuan_utama'][0]);
        $this->assertSame('Cek T/C No. 1 dan Scavenge Air Pressure median.', $cleanLegacy['rekomendasi_tindakan'][0]);

        $cleanV3 = MaritimeAiClient::sanitizeSummary([
            'judul_indikasi' => 'Indikasi Degradasi Performa Turbocharger',
            'status_keseluruhan' => 'critical',
            'periode_pengamatan' => '1–7 Desember 2026',
            'temuan_utama' => ['Nilai scav_air_press turun dan air_cooler stabil.'],
            'analisis' => 'Periksa tc_no_1 dan me_per_nm_l.',
            'rekomendasi_tindakan' => ['Inspeksi compressor dan turbine side Turbocharger.'],
            'catatan_keterbatasan' => '',
        ]);

        $this->assertSame('critical', $cleanV3['status_keseluruhan']);
        $this->assertSame('Nilai Scavenge Air Pressure turun dan Air Cooler Performance stabil.', $cleanV3['temuan_utama'][0]);
        $this->assertSame('Periksa T/C No. 1 dan BBM M/E per NM.', $cleanV3['analisis']);
    }

    public function test_hash_is_deterministic_and_changes_when_vessel_metrics_or_model_change(): void
    {
        $builder = new MaritimeAiContextBuilder;
        $base = ['kapal' => ['id' => 'FIX'], 'ringkasan_kpi' => ['sea_days' => 10]];

        $h1 = $builder->hash($base, 'openai/gpt-oss-120b', 'v2');
        $h2 = $builder->hash($base, 'openai/gpt-oss-120b', 'v2');
        $hChangedMetric = $builder->hash(['kapal' => ['id' => 'FIX'], 'ringkasan_kpi' => ['sea_days' => 11]], 'openai/gpt-oss-120b', 'v2');
        $hChangedModel = $builder->hash($base, 'qwen/qwen3.8-27b', 'v2');

        $this->assertSame($h1, $h2);
        $this->assertNotSame($h1, $hChangedMetric);
        $this->assertNotSame($h1, $hChangedModel);
    }
}
