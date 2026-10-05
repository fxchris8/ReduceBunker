<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BusinessInsights;
use App\Services\MaritimeNames;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MaritimeMetricTest extends TestCase
{
    use DatabaseTransactions;

    private function user(string $role = 'admin'): User
    {
        $user = new User(['name' => 'Metrics', 'username' => 'metrics', 'role' => $role]);
        $user->id = 1;

        return $user;
    }

    private function voyage(int $index, string $vessel = 'STAT', int $month = 8, float $nm = 300, float $lnm = 10): int
    {
        $departure = Carbon::create(2026, $month, 1, 8, 0, 0, 'Asia/Jakarta')->addDays($index);

        return DB::table('voyages')->insertGetId(['source_key' => "stat-{$vessel}-{$month}-{$index}",
            'vessel_id' => $vessel, 'departure_port' => 'SURABAYA', 'destination' => 'MAKASSAR',
            'departure_at' => $departure, 'arrival_at' => $departure->copy()->addHours($nm / 10),
            'distance_nm' => $nm, 'total_mfo' => $nm * $lnm, 'total_hsd' => 0,
            'at_sea_hours' => $nm / 10, 'arrival_payload' => '{}', 'departure_payload' => '{}',
            'source' => 'api', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_distribution_and_average_distance_use_unrounded_same_cohort(): void
    {
        foreach ([100, 200, 300, 400, 500] as $i => $nm) $this->voyage($i, nm: $nm);
        $this->voyage(6, 'OTHER', nm: 900);
        $detail = app(BusinessInsights::class)->metricDetail('average_distance', Carbon::parse('2026-08-01'),
            Carbon::parse('2026-08-31')->endOfDay(), 'STAT', null);
        $this->assertSame(300.0, $detail['headline']['avg_distance_nm']);
        $distance = $detail['advanced']['distributions'][0];
        $this->assertSame(5, $distance['n']);
        $this->assertSame(300.0, $distance['median']);
        $this->assertEqualsWithDelta(140.0, $distance['p10'], 1e-9);
        $this->assertEqualsWithDelta(460.0, $distance['p90'], 1e-9);
        $this->assertSame(200.0, $distance['iqr']);
        $this->assertEqualsWithDelta(sqrt(25000), $distance['sd'], 1e-8);
        $this->assertSame(5, array_sum($detail['histogram']['counts']));
        $this->assertSame('2026-07-01', $detail['previous_start']);
        $this->assertSame('2026-07-31', $detail['previous_end']);
    }

    public function test_adjusted_comparison_removes_fleet_mix_change_but_does_not_claim_causality(): void
    {
        foreach ([['MIXA', 3, 9, 10], ['MIXB', 9, 3, 100]] as [$vessel, $prior, $current, $lnm]) {
            for ($i = 0; $i < $prior; $i++) $this->voyage($i, $vessel, 7, 200, $lnm);
            for ($i = 0; $i < $current; $i++) $this->voyage($i, $vessel, 8, 200, $lnm);
        }
        $insights = app(BusinessInsights::class)->fleet(Carbon::parse('2026-08-01'), Carbon::parse('2026-08-31'));
        $this->assertLessThan(-50, $insights['trend']['change_pct']);
        $this->assertSame(0.0, $insights['advanced']['matched']['change_pct']);
        $this->assertSame(100.0, $insights['advanced']['matched']['coverage_nm_pct']);
        $this->assertSame(2, $insights['advanced']['matched']['group_count']);
    }

    public function test_route_and_overall_show_each_ships_average_journey_near_distance_cards(): void
    {
        $this->voyage(0, nm: 100);
        $this->voyage(2, nm: 200);
        $this->voyage(0, 'OTHER', nm: 600);
        $otherRoute = $this->voyage(0, 'SIDE', nm: 1000);
        DB::table('voyages')->where('id', $otherRoute)->update(['departure_port' => 'BIAK']);
        $params = ['scope' => 'route', 'route_key' => 'SURABAYA|MAKASSAR',
            'start_date' => '2026-08-01', 'end_date' => '2026-08-31'];
        $page = $this->actingAs($this->user('user'))->get(route('report.analysis', $params));
        $page->assertOk()->assertSee('id="average-distance-by-vessel"', false)
            ->assertSee('Rata-rata jarak perjalanan tiap kapal di rute ini');
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$page->getContent());
        $xpath = new \DOMXPath($dom);
        $this->assertStringContainsString('150,0 NM/perjalanan', $xpath->query('//tr[@data-vessel-distance-row="STAT"]')->item(0)->textContent);
        $this->assertStringContainsString('600,0 NM/perjalanan', $xpath->query('//tr[@data-vessel-distance-row="OTHER"]')->item(0)->textContent);
        $this->assertSame(0, $xpath->query('//tr[@data-vessel-distance-row="SIDE"]')->length);
        $ships = collect($page->viewData('analysis')['by_vessel']);
        $this->assertSame(150.0, $ships->firstWhere('id', 'STAT')['avg_distance_nm']);
        $this->assertSame(600.0, $ships->firstWhere('id', 'OTHER')['avg_distance_nm']);
        $detail = $this->get(route('report.analysis.metric', $params + ['metric' => 'distance']));
        $detail->assertOk()->assertDontSee('Rata-rata total jarak per kapal');
        $this->assertSame(300.0, $detail->viewData('detail')['headline']['avg_distance_nm']);

        $overall = $this->get(route('report.analysis', ['scope' => 'overall', 'start_date' => '2026-08-01', 'end_date' => '2026-08-31']));
        $overall->assertOk()->assertSee('Rata-rata jarak perjalanan tiap kapal di semua rute');
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$overall->getContent());
        $this->assertStringContainsString('1.000,0 NM/perjalanan', (new \DOMXPath($dom))->query('//tr[@data-vessel-distance-row="SIDE"]')->item(0)->textContent);
    }

    public function test_all_metrics_are_accessible_and_paginate_more_than_latest_50(): void
    {
        for ($i = 0; $i < 60; $i++) $this->voyage($i, month: 6);
        $params = ['scope' => 'vessel', 'vessel_id' => 'STAT', 'start_date' => '2026-06-01', 'end_date' => '2026-09-29'];
        foreach (['journeys', 'distance', 'average_distance', 'speed', 'fuel', 'consumption', 'time', 'fuel_split', 'trend'] as $metric) {
            $response = $this->actingAs($this->user('user'))->get(route('report.analysis.metric', $params + ['metric' => $metric]));
            $response->assertOk()->assertSee('Semua baris penyusun');
            if ($metric !== 'fuel_split') $response->assertSee('SD sampel')->assertSee('CV (%)');
        }
        $response = $this->get(route('report.analysis.metric', $params + ['metric' => 'average_distance', 'page' => 3]));
        $response->assertOk()->assertSee('Halaman 3 / 3');
        $this->assertCount(10, $response->viewData('detail')['rows']->items());
        $this->assertSame(60, $response->viewData('detail')['rows']->total());
    }

    public function test_ajax_details_are_fragments_not_full_pages_and_bad_metric_is_rejected(): void
    {
        $this->voyage(0);
        $params = ['scope' => 'vessel', 'vessel_id' => 'STAT', 'start_date' => '2026-08-01', 'end_date' => '2026-08-31'];
        $this->actingAs($this->user())->get(route('report.analysis.metric', $params + ['metric' => 'speed']), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertDontSee('<html', false)->assertSee('Jam yang dipakai untuk menghitung kecepatan')->assertSee('DURATION AT SEA');
        $this->get(route('report.analysis.metric', $params + ['metric' => 'invalid']))->assertSessionHasErrors('metric');
    }

    public function test_statistics_explain_actual_values_and_keep_cv_optional_without_borrowing_other_ships(): void
    {
        foreach ([10, 20, 30, 40, 50] as $i => $rate) $this->voyage($i, lnm: $rate);
        $this->voyage(8, 'OTHER', lnm: 999);
        $response = $this->actingAs($this->user())->get(route('report.analysis.metric', [
            'scope' => 'vessel', 'vessel_id' => 'STAT', 'start_date' => '2026-08-01',
            'end_date' => '2026-08-31', 'metric' => 'consumption',
        ]));
        $response->assertOk()->assertSee('3.000 liter untuk setiap 100 mil laut')
            ->assertSee('30,0 liter per mil laut')->assertSee('14,0–46,0 liter per mil laut')
            ->assertSee('5 perjalanan')->assertSee('bukan rentang ramalan')
            ->assertDontSee('999,0 liter per mil laut')->assertDontSee('Apa arti rata-rata, median, IQR, SD, dan CV?');
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//details[@data-technical-statistics]')->length);
        $this->assertSame(0, $xpath->query('//details[@data-technical-statistics]/@open')->length);
        $this->assertSame(5, $xpath->query('//*[@data-distribution-reading]')->length);
        $this->assertSame(1, $xpath->query('//*[@data-distribution-reading][not(ancestor::details[not(@open)])]')->length);
    }

    public function test_empty_single_small_and_identical_samples_do_not_promise_a_stable_pattern(): void
    {
        $render = fn (array $overrides) => strip_tags(view('pages.partials.maritime_distribution', ['distribution' => array_merge([
            'label' => 'Intensitas per perjalanan (L/NM)', 'n' => 0, 'median' => null,
            'min' => null, 'max' => null, 'p10' => null, 'p90' => null,
        ], $overrides)])->render());
        $this->assertStringContainsString('Belum ada perjalanan', $render([]));
        $one = $render(['n' => 1, 'median' => 20, 'min' => 20, 'max' => 20]);
        $this->assertStringContainsString('satu perjalanan: 20,0 liter', $one);
        $this->assertStringNotContainsString('80%', $one);
        $small = $render(['n' => 3, 'median' => 20, 'min' => 10, 'max' => 30]);
        $this->assertStringContainsString('Datanya masih sedikit', $small);
        $this->assertStringNotContainsString('80%', $small);
        $same = $render(['n' => 9, 'median' => 20, 'min' => 20, 'max' => 20]);
        $this->assertStringContainsString('Semua angka yang tercatat sama', $same);
        $this->assertStringContainsString('belum menjamin', $same);
        $this->assertStringNotContainsString('stabil', $same);
    }

    public function test_matched_reading_uses_actual_equivalent_liters_and_states_unmatched_coverage(): void
    {
        $matched = ['change_pct' => 25, 'current_lnm' => 20, 'reference_lnm' => 16,
            'group_count' => 3, 'coverage_nm_pct' => 60];
        $text = strip_tags(view('pages.partials.maritime_matched', compact('matched'))->render());
        $this->assertStringContainsString('2.000,0 liter', $text);
        $this->assertStringContainsString('1.600,0 liter', $text);
        $this->assertStringContainsString('25,0% lebih banyak', $text);
        $this->assertStringContainsString('60,0% jarak pilihan', $text);
        $this->assertStringContainsString('belum membuktikan', $text);
        $matched['change_pct'] = null;
        $text = strip_tags(view('pages.partials.maritime_matched', compact('matched'))->render());
        $this->assertStringContainsString('Belum cukup perjalanan', $text);
        $this->assertStringNotContainsString('2.000,0 liter', $text);
    }

    public function test_numeric_or_date_only_ports_are_retained_but_not_invented_as_routes(): void
    {
        $id = $this->voyage(0);
        DB::table('voyages')->where('id', $id)->update(['departure_port' => '25/03/2026', 'destination' => '4.20']);
        $row = DB::table('voyages')->where('id', $id)->first();
        $validity = app(\App\Services\VoyageValidity::class);
        $this->assertSame('pelabuhan_belum_terbaca', $validity->reason($row)['code']);
        $this->assertSame(0, DB::table('voyages as v')->where('v.id', $id)->whereRaw($validity->sql(), $validity->bindings())->count());
        $this->assertTrue(DB::table('voyages')->where('id', $id)->exists());
        $this->assertSame('', MaritimeNames::port(0));
    }

    public function test_future_typo_is_suggested_without_automatic_merge_and_can_be_confirmed(): void
    {
        $this->assertSame('MAKXASSAR', MaritimeNames::port('MAKXASSAR'));
        $this->assertContains('MAKASSAR', MaritimeNames::suggestions('MAKXASSAR', MaritimeNames::knownPorts()));
        $id = $this->voyage(0);
        DB::table('voyages')->where('id', $id)->update(['destination' => 'MAKXASSAR', 'arrival_payload' => '{"DESTINATION":"MAKXASSAR"}']);
        $this->actingAs($this->user())->post(route('report.analysis.names.confirm'), ['alias' => 'MAKXASSAR', 'canonical' => 'MAKASSAR'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $row = DB::table('voyages')->where('id', $id)->first();
        $this->assertSame('MAKASSAR', $row->destination);
        $this->assertSame(['DESTINATION' => 'MAKXASSAR'], json_decode($row->arrival_payload, true));
        $this->assertSame('MAKASSAR', MaritimeNames::port('MAKXASSAR'));
        $this->actingAs($this->user())->get(route('report.analysis.names'))->assertOk()->assertSee('MAKXASSAR');
        MaritimeNames::forgetAliases();
    }

    public function test_alias_identity_collision_rolls_back_every_change(): void
    {
        $first = $this->voyage(0);
        $second = $this->voyage(1);
        $row = DB::table('voyages')->where('id', $first)->first();
        DB::table('voyages')->where('id', $second)->update(['arrival_at' => $row->arrival_at, 'destination' => 'MAKXASSAR']);
        $this->actingAs($this->user())->post(route('report.analysis.names.confirm'), ['alias' => 'MAKXASSAR', 'canonical' => 'MAKASSAR'])
            ->assertSessionHasErrors('alias');
        $this->assertFalse(DB::table('maritime_port_aliases')->where('alias', 'MAKXASSAR')->exists());
        $this->assertSame('MAKXASSAR', DB::table('voyages')->where('id', $second)->value('destination'));
        MaritimeNames::forgetAliases();
    }
}
