<?php

namespace App\Services;

use App\Exceptions\MaritimeAiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * HTTP client OpenAI-compatible (default Groq: openai/gpt-oss-120b) dengan strict JSON Schema
 * berformat Diagnostic Brief (Judul Indikasi, Periode Pengamatan, Temuan Utama, Analisis, Rekomendasi Tindakan).
 */
class MaritimeAiClient
{
    public const PROMPT_VERSION = 'v3';

    /**
     * Peta nama field JSON internal ke istilah bahasa Indonesia yang ramah pengguna
     * agar tidak pernah bocor sebagai nama variabel mentah di teks kesimpulan AI.
     *
     * @var array<string, string>
     */
    private const VARIABLE_LABELS = [
        'performa_mesin_dan_turbocharger' => 'performa mesin dan turbocharger',
        'grafik_konsumsi_bulanan_xmr' => 'grafik konsumsi bulanan',
        'diagnostik_mesin_terukur' => 'diagnostik mesin terukur',
        'tc_rpm_vs_scavenge_air' => 'T/C RPM terhadap tekanan udara bilas',
        'tc_rpm_vs_me_load' => 'T/C RPM terhadap beban M/E',
        'tc_rpm_vs_load' => 'T/C RPM terhadap beban M/E',
        'tc2_rpm_vs_load' => 'T/C No. 2 RPM terhadap beban M/E',
        'scavenge_pressure' => 'Scavenge Air Pressure',
        'suhu_gas_buang_me' => 'M/E Exhaust Temperature',
        'exhaust_temp' => 'M/E Exhaust Temperature',
        'air_cooler' => 'Air Cooler Performance',
        'suhu_udara_bilas_median_c' => 'suhu udara bilas median',
        'suhu_udara_bilas_terbaru_c' => 'suhu udara bilas terbaru',
        'selisih_silinder_median_c' => 'selisih suhu antar silinder median',
        'selisih_silinder_maks_c' => 'selisih suhu antar silinder maksimum',
        'scav_press_median_bar' => 'Scavenge Air Pressure median',
        'scav_air_press' => 'Scavenge Air Pressure',
        'scav_air_temp' => 'suhu udara bilas',
        'me_load_median_persen' => 'M/E Load median',
        'load_me_ind' => 'M/E Load',
        'tc_rpm_median' => 'T/C RPM median',
        'me_tc_rpm' => 'T/C RPM',
        'distribusi_kecepatan' => 'distribusi kecepatan',
        'ae_dan_reefer' => 'A/E dan reefer',
        'propeller_slip' => 'Propeller Slip',
        'baseline_aktif' => 'baseline aktif',
        'rute_utama' => 'rute utama',
        'me_per_nm_l' => 'BBM M/E per NM',
        'mfo_per_24h_l' => 'MFO per 24 jam',
        'hsd_per_hari_l' => 'HSD per hari',
        'kecepatan_median_knot' => 'kecepatan median',
        'kecepatan_normal_knot' => 'kecepatan normal',
        'static_bl_me_l_per_jam' => 'baseline M/E per jam',
        'static_bl_ae_l_per_jam' => 'baseline A/E per jam',
        'bl_l_per_nm' => 'baseline BBM per NM',
        'mfo_24h' => 'MFO per 24 jam',
        'hsd_day' => 'HSD per hari',
        'me_nm' => 'BBM M/E per NM',
        'tc_no_1' => 'T/C No. 1',
        'tc_no_2' => 'T/C No. 2',
    ];

    /**
     * @param  array<string, mixed>  $contextPayload
     * @return array{
     *     judul_indikasi: string,
     *     status_keseluruhan: string,
     *     periode_pengamatan: string,
     *     temuan_utama: list<string>,
     *     analisis: string,
     *     rekomendasi_tindakan: list<string>,
     *     catatan_keterbatasan: string
     * }
     *
     * @throws MaritimeAiException
     */
    public function summarize(array $contextPayload): array
    {
        $apiKey = (string) config('services.maritime_ai.api_key', '');
        $baseUrl = rtrim((string) config('services.maritime_ai.base_url', 'https://api.groq.com/openai/v1'), '/');
        $model = (string) config('services.maritime_ai.model', 'openai/gpt-oss-120b');
        $timeout = max(5, (int) config('services.maritime_ai.timeout', 45));

        if ($apiKey === '' || $baseUrl === '' || $model === '') {
            throw MaritimeAiException::notConfigured();
        }

        $body = [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $this->systemPrompt()],
                ['role' => 'user', 'content' => $this->userPrompt($contextPayload)],
            ],
            'temperature' => 0.2,
            'max_completion_tokens' => 2000,
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => [
                    'name' => 'maritime_vessel_diagnostic_brief',
                    'strict' => true,
                    'schema' => $this->responseSchema(),
                ],
            ],
        ];

        if ($this->isReasoningModel($model)) {
            $effort = (string) config('services.maritime_ai.reasoning_effort', 'low');
            if (! in_array($effort, ['low', 'medium', 'high'], true)) {
                $effort = 'low';
            }
            $body['reasoning_effort'] = $effort;
            $body['reasoning_format'] = 'hidden';
        }

        try {
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->asJson()
                ->timeout($timeout)
                ->post($baseUrl.'/chat/completions', $body);
        } catch (ConnectionException $exception) {
            throw MaritimeAiException::timeout($exception);
        } catch (\Throwable $exception) {
            throw MaritimeAiException::providerError(
                'Gagal terhubung ke layanan AI. Silakan coba muat ulang.',
                $exception,
            );
        }

        if ($response->status() === 429) {
            $retryAfterHeader = $response->header('Retry-After');
            $retryAfter = is_numeric($retryAfterHeader) ? max(1, (int) ceil((float) $retryAfterHeader)) : null;

            throw MaritimeAiException::rateLimited($retryAfter);
        }

        if ($response->status() === 401 || $response->status() === 403) {
            throw MaritimeAiException::notConfigured();
        }

        if (! $response->successful()) {
            throw MaritimeAiException::providerError();
        }

        $content = $response->json('choices.0.message.content');
        if (! is_string($content) || trim($content) === '') {
            throw MaritimeAiException::invalidResponse();
        }

        $decoded = json_decode($content, true);
        if (! is_array($decoded)) {
            throw MaritimeAiException::invalidResponse();
        }

        return $this->normalizeAndValidate($decoded);
    }

    /**
     * Membersihkan nama variabel JSON mentah dan menormalisasi struktur cache lama (v1/v2)
     * agar selalu tampil bersih dalam format Diagnostic Brief v3.
     *
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    public static function sanitizeSummary(array $summary): array
    {
        $statusMap = [
            'normal' => 'normal',
            'warning' => 'warning',
            'critical' => 'critical',
            'perlu_perhatian' => 'warning',
            'kritis' => 'critical',
        ];
        $status = $statusMap[(string) ($summary['status_keseluruhan'] ?? '')] ?? 'warning';

        // Kompatibilitas mundur untuk cache v1/v2 yang belum diperbarui user.
        if (! isset($summary['temuan_utama']) && isset($summary['ringkasan_eksekutif'])) {
            $legacyFindings = [];
            foreach (($summary['temuan_korelasi'] ?? []) as $item) {
                if (! is_array($item) || ($item['kategori'] ?? null) === 'kualitas_pelaporan') {
                    continue;
                }
                $title = is_string($item['judul'] ?? null) ? trim($item['judul']) : '';
                $desc = is_string($item['penjelasan'] ?? null) ? trim($item['penjelasan']) : '';
                if ($title !== '' && $desc !== '') {
                    $legacyFindings[] = self::sanitizeText($title.': '.$desc);
                } elseif ($desc !== '') {
                    $legacyFindings[] = self::sanitizeText($desc);
                }
            }

            $legacyRecs = array_values(array_filter(
                array_map(
                    static fn (mixed $rec): string => is_string($rec) ? self::sanitizeText(trim($rec)) : '',
                    is_array($summary['rekomendasi'] ?? null) ? $summary['rekomendasi'] : [],
                ),
                static fn (string $rec): bool => $rec !== '',
            ));

            return [
                'judul_indikasi' => $status === 'normal' ? 'Performa Kapal Relatif Stabil' : 'Ringkasan Indikasi Performa Kapal',
                'status_keseluruhan' => $status,
                'periode_pengamatan' => '',
                'temuan_utama' => array_slice($legacyFindings, 0, 6),
                'analisis' => self::sanitizeText(trim((string) $summary['ringkasan_eksekutif'])),
                'rekomendasi_tindakan' => array_slice($legacyRecs, 0, 6),
                'catatan_keterbatasan' => self::sanitizeText(trim((string) ($summary['catatan_keterbatasan'] ?? ''))),
            ];
        }

        $temuan = array_values(array_filter(
            array_map(
                static fn (mixed $item): string => is_string($item) ? self::sanitizeText(trim($item)) : '',
                is_array($summary['temuan_utama'] ?? null) ? $summary['temuan_utama'] : [],
            ),
            static fn (string $item): bool => $item !== '',
        ));

        $rekomendasi = array_values(array_filter(
            array_map(
                static fn (mixed $item): string => is_string($item) ? self::sanitizeText(trim($item)) : '',
                is_array($summary['rekomendasi_tindakan'] ?? null) ? $summary['rekomendasi_tindakan'] : [],
            ),
            static fn (string $item): bool => $item !== '',
        ));

        return [
            'judul_indikasi' => self::sanitizeText(trim((string) ($summary['judul_indikasi'] ?? 'Kesimpulan Performa Kapal'))),
            'status_keseluruhan' => $status,
            'periode_pengamatan' => self::sanitizeText(trim((string) ($summary['periode_pengamatan'] ?? ''))),
            'temuan_utama' => array_slice($temuan, 0, 6),
            'analisis' => self::sanitizeText(trim((string) ($summary['analisis'] ?? ''))),
            'rekomendasi_tindakan' => array_slice($rekomendasi, 0, 6),
            'catatan_keterbatasan' => self::sanitizeText(trim((string) ($summary['catatan_keterbatasan'] ?? ''))),
        ];
    }

    private function isReasoningModel(string $model): bool
    {
        $lower = strtolower($model);

        return str_contains($lower, 'gpt-oss') || str_contains($lower, 'qwen3') || str_contains($lower, 'deepseek-r');
    }

    private function systemPrompt(): string
    {
        return implode("\n", [
            'Anda adalah analis performa teknis kapal dan efisiensi bunker (maritime superintendent / chief engineer) berbahasa Indonesia.',
            'Tugas Anda menyusun Diagnostic Brief yang ringkas, lugas, dan langsung dapat ditindaklanjuti berdasarkan seluruh data terhitung kapal dalam JSON: efisiensi & konsumsi BBM (M/E per NM, MFO/24 jam, HSD/hari, baseline, rute), performa mesin utama & turbocharger (T/C RPM vs M/E Load, Scavenge Air Pressure, M/E Exhaust Temperature, Air Cooler / Scavenge Temp, suhu T/C in/out), Propeller Slip & kecepatan, serta A/E & Reefer.',
            'Aturan ketat:',
            '1. HANYA kutip angka, tanggal, bulan, dan temuan yang benar-benar ada di JSON input. Dilarang menghitung ulang angka baru atau mengarang penyebab tanpa bukti data.',
            '2. Penentuan status_keseluruhan (3 tingkat):',
            '   - "normal": parameter mesin, propeller slip, dan konsumsi BBM stabil dalam kisaran normal.',
            '   - "warning": ada indikasi awal/sedang penurunan performa (mis. deviasi T/C atau Scavenge >= 5%, Exhaust Temp naik >= 15°C atau spread >= 50°C, Air Cooler suhu udara bilas naik >= 5°C, Propeller Slip > 15%, BBM XmR di atas batas normal, atau pemborosan paralel 2 A/E).',
            '   - "critical": penurunan tajam atau multi-sinyal berat bersamaan (mis. deviasi T/C atau Scavenge >= 10% disertai Exhaust Temp naik >= 30°C / spread >= 70°C, atau degradasi mesin bersamaan lonjakan BBM / Propeller Slip >= 20%).',
            '3. Format isi Diagnostic Brief:',
            '   - judul_indikasi: judul singkat & spesifik mencerminkan isu utama kapal (mis. "Indikasi Degradasi Performa Turbocharger", "Indikasi Hull Fouling & Kenaikan Konsumsi MFO", "Indikasi Degradasi Turbocharger & Kenaikan Konsumsi BBM", atau "Performa Mesin & Konsumsi BBM Relatif Stabil").',
            '   - periode_pengamatan: sebutkan rentang tanggal pengamatan utama dalam format tanggal Indonesia (mis. "28 Nov – 8 Des 2026 (7 laporan terakhir)" bila diagnostik_mesin_terukur tersedia, atau rentang periode halaman).',
            '   - temuan_utama: 3 sampai 6 poin bullet ringkas per parameter penting (sertakan angka terukur; bila data Air Cooler tersedia dan stabil, sebutkan secara eksplisit bahwa Air Cooler relatif stabil; sertakan juga temuan signifikan dari konsumsi BBM, Propeller Slip, dan A/E & Reefer bila ada).',
            '   - analisis: 1 paragraf padat yang menyintesis hubungan lintas-grafik dan menjelaskan kemungkinan penyebab teknis/operasionalnya.',
            '   - rekomendasi_tindakan: 3 sampai 5 langkah tindakan teknis/operasional konkret yang terurut (mulai dari inspeksi komponen/operasional, verifikasi pengukuran, hingga evaluasi ulang setelah perawatan).',
            '4. DILARANG menganalisis, membahas, atau mengomentari kualitas pelaporan, kedisiplinan input kru, pola angka tetap, atau kelengkapan entri kru.',
            '5. DILARANG menuliskan nama field/variabel JSON atau kode dengan garis bawah (seperti me_per_nm_l, mfo_24h, propeller_slip, scav_air_press, tc_no_1). Selalu gunakan istilah teknis maritim yang wajar.',
            '6. Isi catatan_keterbatasan dengan string kosong "" kecuali ada parameter teknis yang datanya memang belum tersedia pada periode ini (mis. data T/C atau exhaust temp belum tersedia).',
        ]);
    }

    /**
     * @param  array<string, mixed>  $contextPayload
     */
    private function userPrompt(array $contextPayload): string
    {
        $json = json_encode($contextPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return "Analisis data operasional dan teknis kapal berikut, lalu kembalikan Diagnostic Brief dalam format JSON sesuai skema:\n".$json;
    }

    /**
     * @return array<string, mixed>
     */
    private function responseSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'judul_indikasi' => ['type' => 'string'],
                'status_keseluruhan' => [
                    'type' => 'string',
                    'enum' => ['normal', 'warning', 'critical'],
                ],
                'periode_pengamatan' => ['type' => 'string'],
                'temuan_utama' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                ],
                'analisis' => ['type' => 'string'],
                'rekomendasi_tindakan' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                ],
                'catatan_keterbatasan' => ['type' => 'string'],
            ],
            'required' => [
                'judul_indikasi',
                'status_keseluruhan',
                'periode_pengamatan',
                'temuan_utama',
                'analisis',
                'rekomendasi_tindakan',
                'catatan_keterbatasan',
            ],
            'additionalProperties' => false,
        ];
    }

    private static function sanitizeText(string $text): string
    {
        $clean = $text;
        foreach (self::VARIABLE_LABELS as $variable => $label) {
            $clean = preg_replace('/\b'.preg_quote($variable, '/').'\b/i', $label, $clean) ?? $clean;
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $decoded
     * @return array{
     *     judul_indikasi: string,
     *     status_keseluruhan: string,
     *     periode_pengamatan: string,
     *     temuan_utama: list<string>,
     *     analisis: string,
     *     rekomendasi_tindakan: list<string>,
     *     catatan_keterbatasan: string
     * }
     *
     * @throws MaritimeAiException
     */
    private function normalizeAndValidate(array $decoded): array
    {
        $title = $decoded['judul_indikasi'] ?? null;
        $status = $decoded['status_keseluruhan'] ?? null;
        $window = $decoded['periode_pengamatan'] ?? '';
        $findings = $decoded['temuan_utama'] ?? null;
        $analysis = $decoded['analisis'] ?? null;
        $actions = $decoded['rekomendasi_tindakan'] ?? null;
        $limitation = $decoded['catatan_keterbatasan'] ?? '';

        if (
            ! is_string($title)
            || trim($title) === ''
            || ! in_array($status, ['normal', 'warning', 'critical'], true)
            || ! is_string($window)
            || ! is_array($findings)
            || ! is_string($analysis)
            || trim($analysis) === ''
            || ! is_array($actions)
            || ! is_string($limitation)
        ) {
            throw MaritimeAiException::invalidResponse();
        }

        return self::sanitizeSummary([
            'judul_indikasi' => $title,
            'status_keseluruhan' => $status,
            'periode_pengamatan' => $window,
            'temuan_utama' => $findings,
            'analisis' => $analysis,
            'rekomendasi_tindakan' => $actions,
            'catatan_keterbatasan' => $limitation,
        ]);
    }
}
