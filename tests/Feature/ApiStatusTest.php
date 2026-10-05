<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BunkerApiStatus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ApiStatusTest extends TestCase
{
    /** Override probe TCP: test tidak bergantung DNS/jaringan nyata. */
    private function fakeStatus(bool $tcpUp): BunkerApiStatus
    {
        return new class($tcpUp) extends BunkerApiStatus
        {
            public function __construct(private bool $tcpUp) {}

            protected function tcpReachable(string $host, int $port): bool
            {
                return $this->tcpUp;
            }
        };
    }

    private function user(): User
    {
        $user = new User(['name' => 'Tes', 'username' => 'tes', 'role' => 'user']);
        $user->id = 2;

        return $user;
    }

    public function test_reachable_but_slow_api_is_not_reported_as_offline(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake(['http://bunker.test/*' => function () {
            // API lambat: koneksi TCP hidup tapi respons lewat timeout.
            throw new \Illuminate\Http\Client\ConnectionException('cURL error 28: Operation timed out');
        }]);

        $result = $this->fakeStatus(true)->ping();

        $this->assertTrue($result['reachable'], 'Jaringan hidup harus terdeteksi walau API lambat');
        $this->assertFalse($result['ready'], 'API lambat berarti belum siap sync');
        $this->assertSame('slow', $result['state']);
    }

    public function test_fast_ok_api_is_reachable_and_ready(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake(['http://bunker.test/*' => Http::response(['data' => []])]);

        $result = $this->fakeStatus(true)->ping();

        $this->assertTrue($result['reachable']);
        $this->assertTrue($result['ready']);
        $this->assertSame('ok', $result['state']);
    }

    public function test_http_error_still_counts_as_reachable(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake(['http://bunker.test/*' => Http::response([], 500)]);

        $result = $this->fakeStatus(true)->ping();

        $this->assertTrue($result['reachable'], 'Server menjawab 500 = jaringan hidup');
        $this->assertFalse($result['ready'], '500 berarti belum siap sync');
        $this->assertSame('degraded', $result['state']);
    }

    public function test_http_200_without_a_report_list_is_reachable_but_not_ready(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake(['http://bunker.test/*' => Http::response(['message' => 'invalid request'])]);

        $result = $this->fakeStatus(true)->ping();

        $this->assertTrue($result['reachable']);
        $this->assertFalse($result['ready']);
        $this->assertSame('degraded', $result['state']);
    }

    public function test_unreachable_host_is_offline(): void
    {
        config(['services.bunker_api.base_url' => 'http://127.0.0.1:9']);

        $result = $this->fakeStatus(false)->ping();

        $this->assertFalse($result['reachable']);
        $this->assertFalse($result['ready']);
        $this->assertSame('offline', $result['state']);
    }

    public function test_status_endpoint_is_available_to_regular_user(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake(['http://bunker.test/*' => Http::response(['data' => []])]);

        $this->actingAs($this->user())->getJson(route('report.analysis.api-status'))
            ->assertOk()->assertJsonStructure(['state', 'reachable', 'ready', 'latency_ms', 'message', 'checked_at']);
    }
}
