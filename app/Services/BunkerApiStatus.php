<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

class BunkerApiStatus
{
    /**
     * Periksa cepat keterjangkauan API SPIL (pola pingSyncApi OCR-RPK).
     * online=true bila host menjawab HTTP apa pun (termasuk 4xx/5xx —
     * yang penting jalur jaringan hidup); false bila koneksi gagal/timeout.
     *
     * @return array{online: bool, latency_ms: ?int, message: string, checked_at: string}
     */
    public function ping(): array
    {
        $checkedAt = Carbon::now('Asia/Jakarta')->toDateTimeString();
        $url = rtrim((string) config('services.bunker_api.base_url'), '/').'/get-bunker-analysis';
        $start = microtime(true);
        try {
            $response = Http::connectTimeout(5)->timeout(10)->acceptJson()
                ->withBody(json_encode([
                    'tanggal' => Carbon::today('Asia/Jakarta')->format('d/m/Y'),
                    'report_id' => (string) config('services.bunker_api.sea_report_id', 16),
                ], JSON_THROW_ON_ERROR), 'application/json')
                ->get($url);
            $latency = (int) round((microtime(true) - $start) * 1000);

            return ['online' => true, 'latency_ms' => $latency,
                'message' => "Terhubung ke API SPIL ({$response->status()}, {$latency} ms). Data siap disinkronkan.",
                'checked_at' => $checkedAt];
        } catch (ConnectionException) {
            // Offline adalah kondisi normal (bukan error): cukup tampilkan di UI.
            return ['online' => false, 'latency_ms' => null,
                'message' => 'API SPIL tidak terjangkau. Periksa wifi/VPN perusahaan.',
                'checked_at' => $checkedAt];
        } catch (Throwable $exception) {
            report($exception);

            return ['online' => false, 'latency_ms' => null,
                'message' => 'Cek status API gagal: '.mb_substr($exception->getMessage(), 0, 120),
                'checked_at' => $checkedAt];
        }
    }
}
