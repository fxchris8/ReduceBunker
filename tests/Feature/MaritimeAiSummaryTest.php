<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MaritimeAiSummaryService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\SeedsMaritimeFixture;
use Tests\TestCase;

class MaritimeAiSummaryTest extends TestCase
{
    use DatabaseTransactions, SeedsMaritimeFixture;

    private const PERIOD_QUERY = 'start_date=2026-06-01&end_date=2026-06-30';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::store(MaritimeAiSummaryService::STORE)->flush();
        $this->clearMaritimeFixtures();
    }

    public function test_ai_panel_is_hidden_when_feature_is_disabled_or_key_missing(): void
    {
        $this->seedVesselWithReports('FIA', 'KM FIXTURE A');

        config()->set('services.maritime_ai.enabled', false);
        config()->set('services.maritime_ai.api_key', 'gsk_test_key');

        $this->actingAs($this->user())
            ->get('/report-analysis?vessel_id=FIA&'.self::PERIOD_QUERY)
            ->assertOk()
            ->assertDontSee('data-ai-summary', false);

        config()->set('services.maritime_ai.enabled', true);
        config()->set('services.maritime_ai.api_key', '');

        $this->actingAs($this->user())
            ->get('/report-analysis?vessel_id=FIA&'.self::PERIOD_QUERY)
            ->assertOk()
            ->assertDontSee('data-ai-summary', false);
    }

    public function test_ai_panel_renders_above_consumption_charts_and_uses_smart_autoload_lifecycle(): void
    {
        $this->enableAi();
        $this->seedVesselWithReports('FIA', 'KM FIXTURE A');
        $this->seedVesselWithReports('FIB', 'KM FIXTURE B');

        $html = $this->actingAs($this->user())
            ->get('/report-analysis?vessel_id=FIA&'.self::PERIOD_QUERY)
            ->assertOk()
            ->assertSee('data-ai-summary', false)
            ->assertSee('data-ai-state="missing"', false)
            ->assertSee('data-ai-autoload="true"', false)
            ->getContent();

        $summaryHeaderPos = strpos($html, 'data-vessel-header');
        $aiPanelPos = strpos($html, 'data-ai-summary');
        $consumptionPos = strpos($html, 'BBM M/E per NM');

        $this->assertNotFalse($summaryHeaderPos);
        $this->assertNotFalse($aiPanelPos);
        $this->assertNotFalse($consumptionPos);
        $this->assertGreaterThan($summaryHeaderPos, $aiPanelPos);
        $this->assertLessThan($consumptionPos, $aiPanelPos);

        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response(
                $this->fakeGroqResponse('Konsumsi MFO kapal KM FIXTURE A stabil di kisaran normal.'),
                200,
            ),
        ]);

        $response = $this->actingAs($this->user())
            ->postJson('/report-analysis/ai-summary', [
                'vessel_id' => 'FIA',
                'start_date' => '2026-06-01',
                'end_date' => '2026-06-30',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('cached', false)
            ->assertJsonMissingPath('model')
            ->assertJsonPath('data.judul_indikasi', 'Indikasi Degradasi Performa Turbocharger')
            ->assertJsonPath('data.status_keseluruhan', 'warning')
            ->assertJsonPath('data.periode_pengamatan', '1–7 Juni 2026')
            ->assertJsonPath('data.analisis', 'Konsumsi MFO kapal KM FIXTURE A stabil di kisaran normal.')
            ->assertJsonPath('data.catatan_keterbatasan', 'Nilai BBM M/E per NM belum tersedia untuk rute tertentu.');

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        Http::assertSent(function (HttpClientRequest $request): bool {
            $body = $request->data();
            $props = $body['response_format']['json_schema']['schema']['properties'] ?? [];
            $statuses = $props['status_keseluruhan']['enum'] ?? [];

            return $request->url() === 'https://api.groq.com/openai/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer gsk_test_secret')
                && ($body['model'] ?? null) === 'openai/gpt-oss-120b'
                && ($body['reasoning_effort'] ?? null) === 'low'
                && ($body['reasoning_format'] ?? null) === 'hidden'
                && ($body['response_format']['type'] ?? null) === 'json_schema'
                && ($body['response_format']['json_schema']['strict'] ?? null) === true
                && $statuses === ['normal', 'warning', 'critical']
                && isset($props['judul_indikasi'], $props['periode_pengamatan'], $props['temuan_utama'], $props['analisis'], $props['rekomendasi_tindakan']);
        });

        $this->actingAs($this->user())
            ->postJson('/report-analysis/ai-summary', [
                'vessel_id' => 'FIA',
                'start_date' => '2026-06-01',
                'end_date' => '2026-06-30',
            ])
            ->assertOk()
            ->assertJsonPath('cached', true);

        Http::assertSentCount(1);

        $freshHtml = $this->actingAs($this->user())
            ->get('/report-analysis?vessel_id=FIA&sim_speed=12&'.self::PERIOD_QUERY)
            ->assertOk()
            ->assertSee('data-ai-state="fresh"', false)
            ->assertSee('data-ai-autoload="false"', false)
            ->assertSee('Indikasi Degradasi Performa Turbocharger')
            ->assertSee('Periode pengamatan: 1–7 Juni 2026')
            ->assertSee('Warning')
            ->assertSee('Temuan utama')
            ->assertSee('Analisis')
            ->assertSee('Rekomendasi tindakan')
            ->assertSee('Konsumsi MFO kapal KM FIXTURE A stabil di kisaran normal.')
            ->assertSee('Nilai BBM M/E per NM belum tersedia untuk rute tertentu.')
            ->assertDontSee('openai/gpt-oss-120b')
            ->assertDontSee('me_per_nm_l')
            ->assertDontSee('propeller_slip')
            ->getContent();

        $this->assertMatchesRegularExpression('/data-ai-refresh[^>]*class="[^"]*\bhidden\b/', $freshHtml);
        $this->assertMatchesRegularExpression('/data-ai-error[^>]*class="[^"]*\bhidden\b/', $freshHtml);

        $this->fixtureDaily(['vessel_id' => 'FIB', 'report_date' => '2026-06-20', 'me_mfo' => 700]);

        $this->actingAs($this->user())
            ->get('/report-analysis?vessel_id=FIA&'.self::PERIOD_QUERY)
            ->assertOk()
            ->assertSee('data-ai-state="fresh"', false)
            ->assertSee('data-ai-autoload="false"', false);

        $this->fixtureDaily(['vessel_id' => 'FIA', 'report_date' => '2026-06-21', 'me_mfo' => 950]);

        $this->actingAs($this->user())
            ->get('/report-analysis?vessel_id=FIA&'.self::PERIOD_QUERY)
            ->assertOk()
            ->assertSee('data-ai-state="stale"', false)
            ->assertSee('data-ai-autoload="false"', false)
            ->assertSee('Data diperbarui sejak analisis terakhir');

        $this->actingAs($this->user())
            ->postJson('/report-analysis/ai-summary', [
                'vessel_id' => 'FIA',
                'start_date' => '2026-06-01',
                'end_date' => '2026-06-30',
                'force' => true,
            ])
            ->assertOk()
            ->assertJsonPath('cached', false);

        Http::assertSentCount(2);
    }

    public function test_observation_window_label_explicitly_mentions_last_seven_reports_when_engine_diagnostics_available(): void
    {
        $this->enableAi();
        $this->fixtureVessel('FIX', 'KM ENGINE');
        for ($day = 1; $day <= 12; $day++) {
            $this->fixtureDaily([
                'vessel_id' => 'FIX',
                'report_date' => sprintf('2026-06-%02d', $day),
                'me_mfo' => 600,
                'ae_hsd' => 120,
                'steam_time' => 24,
                'steam_dist' => 240,
                'ship_speed' => 10,
                'load_me_ind' => 75,
                'me_tc_rpm' => 13500,
                'scav_air_press' => 1.9,
                'scav_air_temp' => 42,
            ]);
        }

        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response(
                $this->fakeGroqResponse('Performa mesin relatif stabil.'),
                200,
            ),
        ]);

        $this->actingAs($this->user())
            ->postJson('/report-analysis/ai-summary', [
                'vessel_id' => 'FIX',
                'start_date' => '2026-06-01',
                'end_date' => '2026-06-30',
            ])
            ->assertOk()
            ->assertJsonPath('observation_window', '6 Jun 2026 – 12 Jun 2026 (7 laporan terakhir dibanding baseline periode sebelumnya)');

        $this->actingAs($this->user())
            ->get('/report-analysis?vessel_id=FIX&'.self::PERIOD_QUERY)
            ->assertOk()
            ->assertSee('Periode pengamatan: 6 Jun 2026 – 12 Jun 2026 (7 laporan terakhir dibanding baseline periode sebelumnya)');
    }

    public function test_rate_limit_activates_cooldown_and_does_not_cache_errors(): void
    {
        $this->enableAi();
        $this->seedVesselWithReports('FIA', 'KM FIXTURE A');

        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response(
                ['error' => ['message' => 'Rate limit reached']],
                429,
                ['Retry-After' => '30'],
            ),
        ]);

        $this->actingAs($this->user())
            ->postJson('/report-analysis/ai-summary', [
                'vessel_id' => 'FIA',
                'start_date' => '2026-06-01',
                'end_date' => '2026-06-30',
            ])
            ->assertStatus(429)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('code', 'rate_limited')
            ->assertJsonPath('retry_after', 30);

        $this->actingAs($this->user())
            ->postJson('/report-analysis/ai-summary', [
                'vessel_id' => 'FIA',
                'start_date' => '2026-06-01',
                'end_date' => '2026-06-30',
            ])
            ->assertStatus(429)
            ->assertJsonPath('code', 'rate_limited');

        Http::assertSentCount(1);

        $this->actingAs($this->user())
            ->get('/report-analysis?vessel_id=FIA&'.self::PERIOD_QUERY)
            ->assertOk()
            ->assertSee('data-ai-state="missing"', false);

        config()->set('services.maritime_ai.base_url', 'https://api.orcarouter.ai/v1');
        config()->set('services.maritime_ai.model', 'deepseek/deepseek-v4.1-flash-free');

        Http::fake([
            'https://api.orcarouter.ai/v1/chat/completions' => Http::response(
                $this->fakeGroqResponse('Provider lain tidak terblokir cooldown provider sebelumnya.'),
                200,
            ),
        ]);

        $this->actingAs($this->user())
            ->postJson('/report-analysis/ai-summary', [
                'vessel_id' => 'FIA',
                'start_date' => '2026-06-01',
                'end_date' => '2026-06-30',
            ])
            ->assertOk()
            ->assertJsonPath('data.analisis', 'Provider lain tidak terblokir cooldown provider sebelumnya.');
    }

    public function test_daily_call_limit_blocks_excess_groq_requests(): void
    {
        $this->enableAi();
        config()->set('services.maritime_ai.max_daily_calls', 1);
        $this->seedVesselWithReports('FIA', 'KM FIXTURE A');
        $this->seedVesselWithReports('FIB', 'KM FIXTURE B');

        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response(
                $this->fakeGroqResponse('Ringkasan kapal pertama.'),
                200,
            ),
        ]);

        $this->actingAs($this->user())
            ->postJson('/report-analysis/ai-summary', [
                'vessel_id' => 'FIA',
                'start_date' => '2026-06-01',
                'end_date' => '2026-06-30',
            ])
            ->assertOk();

        $this->actingAs($this->user())
            ->postJson('/report-analysis/ai-summary', [
                'vessel_id' => 'FIB',
                'start_date' => '2026-06-01',
                'end_date' => '2026-06-30',
            ])
            ->assertStatus(429)
            ->assertJsonPath('code', 'daily_limit_reached');

        Http::assertSentCount(1);
    }

    public function test_vessel_without_sea_reports_in_period_does_not_call_groq(): void
    {
        $this->enableAi();
        $this->seedVesselWithReports('FIA', 'KM FIXTURE A', '2026-04-01');

        Http::fake();

        $this->actingAs($this->user())
            ->postJson('/report-analysis/ai-summary', [
                'vessel_id' => 'FIA',
                'start_date' => '2026-06-01',
                'end_date' => '2026-06-30',
            ])
            ->assertOk()
            ->assertJsonPath('insufficient_data', true)
            ->assertJsonPath('data', null);

        Http::assertNothingSent();
    }

    public function test_validation_rejects_unknown_vessel_and_invalid_dates(): void
    {
        $this->enableAi();
        Http::fake();

        $this->actingAs($this->user())
            ->postJson('/report-analysis/ai-summary', [
                'vessel_id' => 'UNKNOWN',
                'start_date' => '2026-06-30',
                'end_date' => '2026-06-01',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['vessel_id', 'end_date']);

        Http::assertNothingSent();
    }

    public function test_prune_removes_only_ai_cache_files_older_than_ttl_plus_one_day(): void
    {
        $dir = sys_get_temp_dir().'/maritime-ai-cache-'.bin2hex(random_bytes(4));
        mkdir($dir.'/ab/cd', 0777, true);
        $previousStore = config('cache.stores.maritime_ai');

        try {
            config()->set('cache.stores.maritime_ai', ['driver' => 'file', 'path' => $dir]);
            config()->set('services.maritime_ai.cache_ttl_days', 30);

            $now = \Carbon\Carbon::parse('2026-12-10 10:00:00');
            file_put_contents($expired = $dir.'/ab/cd/expired', 'old');
            file_put_contents($fresh = $dir.'/ab/cd/fresh', 'new');
            touch($expired, $now->copy()->subDays(32)->getTimestamp());
            touch($fresh, $now->copy()->subDays(10)->getTimestamp());

            $this->assertSame(1, MaritimeAiSummaryService::prune($now));
            $this->assertFileDoesNotExist($expired);
            $this->assertFileExists($fresh);
        } finally {
            config()->set('cache.stores.maritime_ai', $previousStore);
            if (is_file($dir.'/ab/cd/fresh')) {
                unlink($dir.'/ab/cd/fresh');
            }
            if (is_file($dir.'/ab/cd/expired')) {
                unlink($dir.'/ab/cd/expired');
            }
            @rmdir($dir.'/ab/cd');
            @rmdir($dir.'/ab');
            @rmdir($dir);
        }
    }

    private function enableAi(): void
    {
        config()->set('services.maritime_ai.enabled', true);
        config()->set('services.maritime_ai.api_key', 'gsk_test_secret');
        config()->set('services.maritime_ai.base_url', 'https://api.groq.com/openai/v1');
        config()->set('services.maritime_ai.model', 'openai/gpt-oss-120b');
        config()->set('services.maritime_ai.reasoning_effort', 'low');
        config()->set('services.maritime_ai.max_daily_calls', 50);
    }

    private function seedVesselWithReports(string $vesselId, string $name, string $firstDate = '2026-06-05'): void
    {
        $this->fixtureVessel($vesselId, $name);
        $this->fixtureDaily([
            'vessel_id' => $vesselId,
            'report_date' => $firstDate,
            'me_mfo' => 600,
            'ae_hsd' => 120,
            'steam_time' => 24,
            'steam_dist' => 240,
            'ship_speed' => 10,
            'departure' => 'SURABAYA',
            'destination' => 'MAKASSAR',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function fakeGroqResponse(string $analysisText): array
    {
        return [
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => json_encode([
                            'judul_indikasi' => 'Indikasi Degradasi Performa Turbocharger',
                            'status_keseluruhan' => 'warning',
                            'periode_pengamatan' => '1–7 Juni 2026',
                            'temuan_utama' => [
                                'T/C RPM mengalami penurunan terhadap baseline pada M/E Load yang sebanding.',
                                'Scavenge Air Pressure menunjukkan tren penurunan.',
                                'Air Cooler Performance relatif stabil.',
                            ],
                            'analisis' => $analysisText,
                            'rekomendasi_tindakan' => [
                                'Inspeksi compressor dan turbine side Turbocharger.',
                                'Verifikasi hasil pengukuran T/C RPM dan Scavenge Pressure.',
                            ],
                            'catatan_keterbatasan' => 'Nilai me_per_nm_l belum tersedia untuk rute tertentu.',
                        ], JSON_UNESCAPED_UNICODE),
                    ],
                ],
            ],
        ];
    }

    private function user(): User
    {
        $user = new User(['name' => 'Admin Bunker', 'username' => 'adminBunker', 'role' => 'admin']);
        $user->id = 1;

        return $user;
    }
}
