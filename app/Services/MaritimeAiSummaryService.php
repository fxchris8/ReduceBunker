<?php

namespace App\Services;

use App\Exceptions\MaritimeAiException;
use App\Models\FuelBaseline;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\Cache;

/**
 * Orkestrasi Ringkasan AI pada Detail Kapal dengan penyimpanan file cache terpisah ('maritime_ai'),
 * kunci SHA-256 konteks per kapal, Smart Auto-Load, deduplikasi lock, dan batas aman kuota harian.
 */
class MaritimeAiSummaryService
{
    public const STORE = 'maritime_ai';

    private const LOCK_SECONDS = 60;

    private const DEFAULT_COOLDOWN_SECONDS = 45;

    private const PRUNE_CHANCE = 25;

    public function __construct(
        private MaritimeAiContextBuilder $contextBuilder,
        private MaritimeAiClient $client,
        private VesselPassages $passages,
        private SpeedFuelSimulation $simulation,
    ) {}

    public function isEnabled(): bool
    {
        return (bool) config('services.maritime_ai.enabled', false)
            && trim((string) config('services.maritime_ai.api_key', '')) !== '';
    }

    /**
     * Memeriksa state awal cache untuk render HTML halaman Detail Kapal tanpa memanggil API eksternal.
     *
     * @param  array<string, mixed>  $vessel
     * @param  array<string, mixed>  $evidence
     * @param  ?array<string, mixed>  $simNormal
     * @param  ?list<string>  $hsdSources
     * @return array{
     *     state: 'fresh'|'stale'|'missing'|'insufficient_data',
     *     summary: ?array<string, mixed>,
     *     context_hash: ?string
     * }
     */
    public function resolveInitialState(
        string $vesselId,
        string $vesselName,
        Carbon $start,
        Carbon $end,
        array $vessel,
        array $evidence,
        ?FuelBaseline $currentBaseline = null,
        ?array $simNormal = null,
        ?array $hsdSources = null,
    ): array {
        if ((int) ($vessel['headline']['sea_days'] ?? 0) === 0) {
            return ['state' => 'insufficient_data', 'summary' => null, 'context_hash' => null];
        }

        $payload = $this->contextBuilder->build(
            $vesselId,
            $vesselName,
            $start->toDateString(),
            $end->toDateString(),
            $vessel,
            $evidence,
            $currentBaseline,
            $simNormal,
            $hsdSources,
        );
        $model = (string) config('services.maritime_ai.model', 'openai/gpt-oss-120b');
        $hash = $this->contextBuilder->hash($payload, $model, MaritimeAiClient::PROMPT_VERSION);

        $store = $this->store();
        $windowLabel = $this->observationWindowLabel($evidence['engine_diagnostics'] ?? null);
        $exact = $store->get($this->hashKey($hash));
        if (is_array($exact)) {
            return ['state' => 'fresh', 'summary' => $this->sanitizeEntry($exact), 'context_hash' => $hash, 'observation_window' => $windowLabel];
        }

        $latest = $store->get($this->latestKey($vesselId, $start, $end, $hsdSources));
        if (is_array($latest)) {
            return ['state' => 'stale', 'summary' => $this->sanitizeEntry($latest), 'context_hash' => $hash, 'observation_window' => $windowLabel];
        }

        return ['state' => 'missing', 'summary' => null, 'context_hash' => $hash, 'observation_window' => $windowLabel];
    }

    /**
     * Mengambil dari cache atau menghasilkan ringkasan AI baru melalui Groq API.
     *
     * @param  ?list<string>  $hsdSources
     * @return array<string, mixed>
     *
     * @throws MaritimeAiException
     */
    public function generate(
        string $vesselId,
        Carbon $start,
        Carbon $end,
        ?array $hsdSources = null,
        bool $force = false,
    ): array {
        if (! $this->isEnabled()) {
            throw MaritimeAiException::notConfigured();
        }

        $vessels = $this->passages->vessels();
        $vesselName = $vessels[$vesselId] ?? $vesselId;
        $periodKey = $start->toDateString().'|'.$end->toDateString().'|'.$this->passages->dataVersion();

        $vessel = MaritimeCache::remember(
            'maritime.vessel:'.$vesselId.'|'.$periodKey,
            fn (): array => $this->passages->forVessel($vesselId, $start, $end),
        );

        if ((int) ($vessel['headline']['sea_days'] ?? 0) === 0) {
            return [
                'ok' => true,
                'cached' => false,
                'stale' => false,
                'insufficient_data' => true,
                'message' => 'Belum ada laporan At Sea pada periode ini untuk dianalisis.',
                'data' => null,
            ];
        }

        $evidence = VesselEvidence::of($vessel, $hsdSources);
        $simNormal = $this->simulation->normal($vessel['sea_rows']);
        $currentBaseline = FuelBaseline::where('vessel_id', $vesselId)->first();

        $payload = $this->contextBuilder->build(
            $vesselId,
            $vesselName,
            $start->toDateString(),
            $end->toDateString(),
            $vessel,
            $evidence,
            $currentBaseline,
            $simNormal,
            $hsdSources,
        );

        $model = (string) config('services.maritime_ai.model', 'openai/gpt-oss-120b');
        $hash = $this->contextBuilder->hash($payload, $model, MaritimeAiClient::PROMPT_VERSION);
        $hashKey = $this->hashKey($hash);
        $latestKey = $this->latestKey($vesselId, $start, $end, $hsdSources);
        $windowLabel = $this->observationWindowLabel($evidence['engine_diagnostics'] ?? null);
        $store = $this->store();

        if (! $force && is_array($existing = $store->get($hashKey))) {
            return $this->formatApiResponse($existing, true, $windowLabel);
        }

        return $this->withHashLock($hash, function () use ($store, $hashKey, $latestKey, $hash, $payload, $model, $force, $windowLabel): array {
            if (! $force && is_array($existing = $store->get($hashKey))) {
                return $this->formatApiResponse($existing, true, $windowLabel);
            }

            $this->assertNotInCooldown();
            $this->assertWithinDailyLimit();

            try {
                $result = $this->client->summarize($payload);
            } catch (MaritimeAiException $exception) {
                if ($exception->errorCode === 'rate_limited') {
                    $this->activateCooldown($exception->retryAfter ?? self::DEFAULT_COOLDOWN_SECONDS);
                }

                throw $exception;
            }

            $this->incrementDailyCalls();

            $entry = [
                'context_hash' => $hash,
                'model' => $model,
                'prompt_version' => MaritimeAiClient::PROMPT_VERSION,
                'generated_at' => Carbon::now('Asia/Jakarta')->toIso8601String(),
                'data' => $result,
            ];

            $ttl = now()->addDays(max(1, (int) config('services.maritime_ai.cache_ttl_days', 30)));
            $store->put($hashKey, $entry, $ttl);
            $store->put($latestKey, $entry, $ttl);

            if (random_int(1, self::PRUNE_CHANCE) === 1) {
                self::prune();
            }

            return $this->formatApiResponse($entry, false, $windowLabel);
        });
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function formatApiResponse(array $entry, bool $cached, ?string $observationWindow = null): array
    {
        $clean = $this->sanitizeEntry($entry);

        return [
            'ok' => true,
            'cached' => $cached,
            'stale' => false,
            'insufficient_data' => false,
            'generated_at' => $clean['generated_at'],
            'observation_window' => $observationWindow,
            'data' => $clean['data'],
        ];
    }

    /**
     * Format label periode pengamatan diagnostik mesin (mis. "28 Nov 2026 – 8 Des 2026 (7 laporan terakhir dibanding baseline periode sebelumnya)").
     *
     * @param  ?array<string, mixed>  $diagnostics
     */
    private function observationWindowLabel(?array $diagnostics): ?string
    {
        $window = $diagnostics['periode_pengamatan'] ?? null;
        if (! is_array($window) || empty($window['mulai']) || empty($window['sampai'])) {
            return null;
        }

        $start = Carbon::parse((string) $window['mulai'])->locale('id')->translatedFormat('j M Y');
        $end = Carbon::parse((string) $window['sampai'])->locale('id')->translatedFormat('j M Y');
        $count = (int) ($window['jumlah_laporan'] ?? EngineHealthDiagnostics::RECENT_WINDOW);

        return ($start === $end ? $start : "{$start} – {$end}")." ({$count} laporan terakhir dibanding baseline periode sebelumnya)";
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function sanitizeEntry(array $entry): array
    {
        if (is_array($entry['data'] ?? null)) {
            $entry['data'] = MaritimeAiClient::sanitizeSummary($entry['data']);
        }

        return $entry;
    }

    /**
     * @param  \Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    private function withHashLock(string $hash, \Closure $callback): array
    {
        $lock = Cache::store(self::STORE)->lock('lock:'.$hash, self::LOCK_SECONDS);

        try {
            return $lock->block(15, $callback);
        } catch (LockTimeoutException $exception) {
            throw MaritimeAiException::timeout($exception);
        }
    }

    /**
     * @throws MaritimeAiException
     */
    private function assertNotInCooldown(): void
    {
        $until = $this->store()->get($this->cooldownKey());
        if (! is_numeric($until)) {
            return;
        }
        $remaining = (int) ceil((float) $until - now()->getTimestamp());
        if ($remaining > 0) {
            throw MaritimeAiException::rateLimited($remaining);
        }
    }

    private function activateCooldown(int $seconds): void
    {
        $wait = max(5, min($seconds, 300));
        $this->store()->put($this->cooldownKey(), now()->getTimestamp() + $wait, now()->addSeconds($wait));
    }

    /**
     * @throws MaritimeAiException
     */
    private function assertWithinDailyLimit(): void
    {
        $maxCalls = (int) config('services.maritime_ai.max_daily_calls', 50);
        if ($maxCalls <= 0) {
            return;
        }

        $used = (int) $this->store()->get($this->dailyCallsKey(), 0);
        if ($used >= $maxCalls) {
            throw MaritimeAiException::dailyLimitReached($maxCalls);
        }
    }

    private function incrementDailyCalls(): void
    {
        $key = $this->dailyCallsKey();
        $store = $this->store();
        $used = (int) $store->get($key, 0);
        $store->put($key, $used + 1, Carbon::now('Asia/Jakarta')->endOfDay()->addHour());
    }

    /**
     * Hapus file cache AI yang lebih tua dari TTL + 1 hari. Hanya folder store 'maritime_ai'
     * dan hanya dijalankan bila drivernya file.
     */
    public static function prune(?Carbon $now = null): int
    {
        $config = config('cache.stores.'.self::STORE);
        if (($config['driver'] ?? null) !== 'file' || empty($config['path']) || ! is_dir($config['path'])) {
            return 0;
        }

        $ttlDays = max(1, (int) config('services.maritime_ai.cache_ttl_days', 30));
        $limit = ($now ?? Carbon::now())->copy()->subDays($ttlDays + 1)->getTimestamp();
        $removed = 0;

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($config['path'], \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && $file->getMTime() < $limit && @unlink($file->getPathname())) {
                $removed++;
            }
        }

        return $removed;
    }

    private function store(): CacheRepository
    {
        return Cache::store(self::STORE);
    }

    private function hashKey(string $hash): string
    {
        return 'summary:hash:'.$hash;
    }

    /**
     * @param  ?list<string>  $hsdSources
     */
    private function latestKey(string $vesselId, Carbon $start, Carbon $end, ?array $hsdSources): string
    {
        $hsdKey = $hsdSources === null ? 'all' : ($hsdSources === [] ? 'none' : implode(',', $hsdSources));

        return 'summary:latest:'.$vesselId.'|'.$start->toDateString().'|'.$end->toDateString().'|'.$hsdKey;
    }

    private function cooldownKey(): string
    {
        $baseUrl = rtrim((string) config('services.maritime_ai.base_url', 'https://api.groq.com/openai/v1'), '/');
        $model = (string) config('services.maritime_ai.model', 'openai/gpt-oss-120b');

        return 'guard:cooldown_until:'.md5($baseUrl.'|'.$model);
    }

    private function dailyCallsKey(): string
    {
        return 'guard:daily_calls:'.Carbon::now('Asia/Jakarta')->toDateString();
    }
}
