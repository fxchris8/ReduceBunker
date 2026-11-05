<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

class BunkerApiStatus
{
    private const PING_TIMEOUT_SECONDS = 3;

    /**
     * Dua pemeriksaan terpisah supaya jaringan tidak tertukar dengan API lambat:
     * 1. TCP bisa.connect? → reachable (hijau/abu, bukan merah)
     * 2. API menjawab cepat & sukses? → ready (hijau solid)
     *
     * @return array{state: string, reachable: bool, ready: bool, latency_ms: ?int, message: string, checked_at: string}
     */
    public function ping(): array
    {
        $checkedAt = Carbon::now('Asia/Jakarta')->toDateTimeString();
        $baseUrl = rtrim((string) config('services.bunker_api.base_url'), '/');
        $host = parse_url($baseUrl, PHP_URL_HOST) ?: '';
        $port = (int) (parse_url($baseUrl, PHP_URL_PORT) ?: (str_starts_with($baseUrl, 'https') ? 443 : 80));

        if ($host === '' || ! $this->tcpReachable($host, $port)) {
            return $this->result('offline', false, false, null,
                'Tidak ada koneksi ke server SPIL. Periksa wifi atau VPN perusahaan.', $checkedAt);
        }

        $start = microtime(true);
        try {
            $response = Http::connectTimeout(3)->timeout(3)->acceptJson()
                ->withBody(json_encode([
                    'tanggal' => Carbon::today('Asia/Jakarta')->format('d/m/Y'),
                    'report_id' => (string) config('services.bunker_api.sea_report_id', 16),
                ], JSON_THROW_ON_ERROR), 'application/json')
                ->get($baseUrl.'/get-bunker-analysis');
            $latency = (int) round((microtime(true) - $start) * 1000);
            $data = $response->json('data');
            if ($response->successful() && is_array($data) && array_is_list($data)) {
                return $this->result('ok', true, true, $latency,
                    'Terhubung dan siap mengambil data SPIL.', $checkedAt);
            }

            return $this->result('degraded', true, false, $latency,
                $response->successful()
                    ? 'Server SPIL terhubung, tetapi respons belum berupa array laporan yang valid.'
                    : 'Server SPIL menjawab tetapi sedang bermasalah (kode '.$response->status().').', $checkedAt);
        } catch (Throwable) {
            // Jaringan sudah terbukti hidup di atas; jadi ini API lambat/busy, bukan offline.
            return $this->result('slow', true, false, null,
                'Jaringan ke SPIL tersambung, tetapi server belum merespons. Coba beberapa saat lagi.', $checkedAt);
        }
    }

    protected function tcpReachable(string $host, int $port): bool
    {
        $errno = 0;
        $errstr = '';
        $socket = @fsockopen($host, $port, $errno, $errstr, self::PING_TIMEOUT_SECONDS);
        if ($socket === false) {
            return false;
        }
        fclose($socket);

        return true;
    }

    /**
     * @return array{state: string, reachable: bool, ready: bool, latency_ms: ?int, message: string, checked_at: string}
     */
    private function result(string $state, bool $reachable, bool $ready, ?int $latency, string $message, string $checkedAt): array
    {
        return [
            'state' => $state,
            'reachable' => $reachable,
            'ready' => $ready,
            'latency_ms' => $latency,
            'message' => $message,
            'checked_at' => $checkedAt,
        ];
    }
}
