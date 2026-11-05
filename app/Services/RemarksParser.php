<?php

namespace App\Services;

use Carbon\Carbon;

/**
 * Mengurai kolom REMARKS.
 *
 * Isian REMARKS ternyata beragam dan bukan satu format. Contoh nyata:
 *   "17/22.54Lt : Ohn17/23.48Lt : SBE18/00.05Lt : Ob. Tg. Priok18/00.22Lt : Stby Jangkar..."
 *   "ARRIVAL ANCHORAGE AT SAMARINDA02.12 OHN02.54 SBE03.48 FWE"
 *   "REVISI ROB HSD TANGGAL 31 JULI 2026 = 27458"
 *   "Main Bearing Temperature:No.1 72No.2 76No.3 77"
 *
 * Karena kode event ditulis manusia dan sebagian artinya tidak baku, hanya
 * event yang maknanya sudah pasti yang diklasifikasikan. Kode lainnya tetap
 * diekstrak sebagai apa adanya dan dikembalikan bersama, supaya bisa
 * dikonfirmasi ke pemilik data alih-alih ditebak di sini.
 */
class RemarksParser
{
    /**
     * Klasifikasi yang aman. Semuanya bisa dibaca langsung dari teksnya dan
     * tidak bergantung asumsi lokal yang belum dikonfirmasi.
     *
     * @var array<string, array{label: string, phase: string}>
     */
    private const EVENTS = [
        'STBY JANGKAR' => ['label' => 'Menunggu jangkar', 'phase' => 'menunggu_jangkar'],
        'STANDBY JANGKAR' => ['label' => 'Menunggu jangkar', 'phase' => 'menunggu_jangkar'],
        'LETTO JANGKAR' => ['label' => 'Melepas jangkar', 'phase' => 'melepas_jangkar'],
        'LETGO JANGKAR' => ['label' => 'Melepas jangkar', 'phase' => 'melepas_jangkar'],
        'LEGO JANGKAR' => ['label' => 'Melepas jangkar', 'phase' => 'melepas_jangkar'],
        'TUG ON' => ['label' => 'Tug datang', 'phase' => 'tug'],
        'TUG OFF' => ['label' => 'Tug pergi', 'phase' => 'tug'],
        'FIRST LINE' => ['label' => 'Tali pertama ke daratan', 'phase' => 'berlabuh'],
        'INPOSS' => ['label' => 'Kapal dikuasai tambatan', 'phase' => 'berlabuh'],
        'IN POSS' => ['label' => 'Kapal dikuasai tambatan', 'phase' => 'berlabuh'],
        'P. OFF' => ['label' => 'Pilot turun', 'phase' => 'pilot'],
        'POB' => ['label' => 'Pilot naik', 'phase' => 'pilot'],
        'FWE' => ['label' => 'Selesai penggunaan mesin untuk manuver', 'phase' => 'selesai'],
    ];

    /**
     * @return array{
     *   events: array<int, array{time: ?string, code: string, label: ?string, phase: ?string, known: bool}>,
     *   phases: array<string, array{label: string, count: int, first: ?string, last: ?string}>,
     *   unknown_codes: array<int, array{code: string, count: int}>,
     *   rob_revisions: array<int, array{fuel: string, date: ?string, value: float}>,
     *   bearing_temperatures: array<int, float>,
     *   oil_topups_l: float,
     *   source: string
     * }
     */
    public function parse(?string $remarks, ?string $durationRemarks = null, ?Carbon $contextDate = null): array
    {
        $text = trim((string) $remarks);
        $extra = trim((string) $durationRemarks);
        // Kedua kolom bisa sama-sama berisi event. Contoh nyata: remarks berisi
        // "ETB 18/12.00 LT" sedangkan remarks_duration berisi log jam sailing.
        $combined = trim($text.' '.$extra);
        $source = match (true) {
            $text !== '' && $extra !== '' => 'keduanya',
            $text !== '' => 'remarks',
            $extra !== '' => 'remarks_duration',
            default => 'kosong',
        };

        $events = $this->events($combined, $contextDate);
        $known = [];
        $unknown = [];
        foreach ($events as $event) {
            if ($event['known']) {
                $known[] = $event;
            } elseif (preg_match('/^[A-Z][A-Z0-9.\/-]{1,11}$/i', $event['code'])) {
                $unknown[$event['code']] = ($unknown[$event['code']] ?? 0) + 1;
            }
        }

        $unknownList = [];
        foreach ($unknown as $code => $n) {
            $unknownList[] = ['code' => $code, 'count' => $n];
        }
        usort($unknownList, fn ($a, $b) => $b['count'] <=> $a['count']);

        return [
            'events' => $events,
            'phases' => $this->phases($known),
            'unknown_codes' => $unknownList,
            'rob_revisions' => $this->robRevisions($combined),
            'bearing_temperatures' => $this->bearingTemperatures($combined),
            'oil_topups_l' => $this->oilTopups($combined),
            'source' => $source,
        ];
    }

    /**
     * @return array<int, array{time: ?string, code: string, label: ?string, phase: ?string, known: bool}>
     */
    private function events(string $text, ?Carbon $contextDate): array
    {
        if ($text === '') {
            return [];
        }

        // Toleransi format: "17/22.54Lt : Ohn", "02.12 OHN", "16.10lt:OHN".
        $clock = '(?<![\d.,])(?:\d{1,2}/)?(?:[01]?\d|2[0-3])[.:\-][0-5]\d(?!\d)';
        $pattern = '~('.$clock.')\s*(?:LT)?\s*[:\-]?\s*(.*?)(?='.$clock.'|$)~si';
        if (! preg_match_all($pattern, $text, $matches, PREG_SET_ORDER)) {
            return [];
        }

        $out = [];
        foreach ($matches as $match) {
            $rawTime = trim($match[1]);
            $code = trim(preg_replace('/\s+/', ' ', $match[2] ?? ''));
            if ($code === '') {
                continue;
            }
            // Decimal measurements may look like HH.MM, but are not clock events.
            if (preg_match('/^(?:liter|ltr|l\b|jam|hours?\b|h\b|nm\b|knots?\b|kw\b|rpm\b|c\b|cst\b|°|%)/i', $code)) {
                continue;
            }
            $key = strtoupper(rtrim($code, " \t\n\r\0\x0B.,;:-"));
            $known = self::EVENTS[$key] ?? null;

            $out[] = [
                'time' => $this->time($rawTime, $contextDate),
                'code' => $code,
                'label' => $known['label'] ?? null,
                'phase' => $known['phase'] ?? null,
                'known' => $known !== null,
            ];
        }

        return $out;
    }

    private function time(string $raw, ?Carbon $contextDate): ?string
    {
        if (preg_match('#^(\d{1,2})/(\d{1,2})[.\-](\d{1,2})$#', $raw, $m)) {
            $day = (int) $m[1];
            $hour = min((int) $m[2], 23);
            $minute = min((int) $m[3], 59);
            $base = $contextDate ? $contextDate->copy() : Carbon::now();
            $date = $base->copy()->setTime($hour, $minute);
            if ($day > 0 && $day <= 31) {
                $date->day = $day;
            }

            return $date->format('Y-m-d H:i');
        }
        if (preg_match('/^(\d{1,2})[.:](\d{1,2})$/', $raw, $m)) {
            $base = $contextDate ? $contextDate->copy() : Carbon::now();

            return $base->setTime(min((int) $m[1], 23), min((int) $m[2], 59))->format('Y-m-d H:i');
        }

        return null;
    }

    /**
     * @param  array<int, array<string, mixed>>  $known
     * @return array<string, array{label: string, count: int, first: ?string, last: ?string}>
     */
    private function phases(array $known): array
    {
        $phases = [];
        foreach ($known as $event) {
            $phase = $event['phase'];
            if (! isset($phases[$phase])) {
                $phases[$phase] = ['label' => $event['label'], 'count' => 0, 'first' => null, 'last' => null];
            }
            $phases[$phase]['count']++;
            if ($event['time'] !== null) {
                $phases[$phase]['first'] = $phases[$phase]['first'] === null
                    ? $event['time']
                    : min($phases[$phase]['first'], $event['time']);
                $phases[$phase]['last'] = $phases[$phase]['last'] === null
                    ? $event['time']
                    : max($phases[$phase]['last'], $event['time']);
            }
        }

        return $phases;
    }

    /**
     * @return array<int, array{fuel: string, date: ?string, value: float}>
     */
    private function robRevisions(string $text): array
    {
        $out = [];
        // "REVISI ROB HSD TANGGAL 31 JULI 2026 = 27458"
        if (preg_match_all(
            '/REVISI\s+ROB\s+(MFO|HSD)(?:\s*TANGGAL\s+(\d{1,2}\s+\w+\s+\d{4}))?\s*=\s*([\d.,]+)/i',
            $text,
            $matches,
            PREG_SET_ORDER
        )) {
            foreach ($matches as $match) {
                $out[] = [
                    'fuel' => strtoupper($match[1]),
                    'date' => $this->writtenDate($match[2] ?? ''),
                    'value' => (float) str_replace(['.', ','], ['', '.'], $match[3]),
                ];
            }
        }

        return $out;
    }

    /**
     * @return array<int, float>
     */
    private function bearingTemperatures(string $text): array
    {
        if (! preg_match('/main\s+bearing\s+temperature/i', $text)) {
            return [];
        }
        preg_match_all('/No\.?\s*(\d{1,2})\s*(\d{2,3})(?=\D|$)/i', $text, $matches, PREG_SET_ORDER);
        $out = [];
        foreach ($matches as $match) {
            $value = (int) $match[2];
            if ($value >= 40 && $value <= 150) {
                $out[] = (float) $value;
            }
        }

        return $out;
    }

    private function oilTopups(string $text): float
    {
        $total = 0.0;
        if (preg_match_all('/tambah\s+lo[^:]*:\s*([\d.,]+)\s*liter/i', $text, $matches)) {
            foreach ($matches[1] as $value) {
                $total += (float) str_replace(['.', ','], ['', '.'], $value);
            }
        }

        return round($total, 2);
    }

    private function writtenDate(string $text): ?string
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }
        $parts = preg_split('/\s+/', strtoupper($text));
        if (count($parts) !== 3) {
            return null;
        }
        // Bulan ditulis orang dengan beberapa ejaan: "JULI", "Jul", atau
        // "AGT" untuk Agustus. Yang dicocokkan hanya tiga huruf awal.
        $month = array_search(substr($parts[1], 0, 3), [
            'JAN', 'FEB', 'MAR', 'APR', 'MEI', 'JUN', 'JUL', 'AGU', 'SEP', 'OKT', 'NOV', 'DES',
        ], true);

        return $month === false ? null : sprintf('%s-%02d-%02d', $parts[2], $month + 1, (int) $parts[0]);
    }
}
