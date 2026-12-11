<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\HtmlString;

class MaritimeViewHelper
{
    public const INFO_BTN_SUMMARY_CLASS = 'inline-flex h-7 w-7 cursor-pointer list-none items-center justify-center rounded-full border border-gray-200 bg-white text-slate-500 hover:border-brand-300 hover:bg-brand-50 hover:text-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 transition-colors [&::-webkit-details-marker]:hidden';

    public const POPOVER_PANEL_CLASS = 'absolute right-0 z-30 mt-1.5 w-[min(32rem,88vw)] rounded-lg border border-gray-200 bg-white p-4 text-xs font-normal leading-relaxed text-gray-700 shadow-xl';

    public const SECTION_SUMMARY_CLASS = 'flex cursor-pointer list-none flex-wrap items-baseline gap-x-3 gap-y-1 px-5 py-3.5 bg-gray-50/70 rounded-t-lg [&::-webkit-details-marker]:hidden';

    public static function fmt(float|int|string|null $value, int $decimals = 1): string
    {
        if ($value === null) {
            return '—';
        }

        return number_format((float) $value, $decimals, ',', '.');
    }

    public static function int(float|int|string|null $value): string
    {
        return number_format((float) $value, 0, ',', '.');
    }

    public static function whole(float|int|string|null $value): string
    {
        if ($value === null) {
            return '—';
        }

        $float = (float) $value;

        return self::fmt($float, $float == floor($float) ? 0 : 1);
    }

    public static function day(string $date): string
    {
        return Carbon::parse($date)->locale('id')->translatedFormat('j M Y');
    }

    public static function monthName(string $month): string
    {
        return Carbon::parse($month.'-01')->locale('id')->translatedFormat('M Y');
    }

    /**
     * @param  array{from: string, to: string, days: int}  $run
     */
    public static function dateRange(array $run): string
    {
        $from = Carbon::parse($run['from'])->locale('id');
        $to = Carbon::parse($run['to'])->locale('id');

        return match (true) {
            $run['days'] === 1 => $from->translatedFormat('j M Y'),
            $from->format('Y-m') === $to->format('Y-m') => $from->format('j').'–'.$to->translatedFormat('j M Y'),
            $from->year === $to->year => $from->translatedFormat('j M').' – '.$to->translatedFormat('j M Y'),
            default => $from->translatedFormat('j M Y').' – '.$to->translatedFormat('j M Y'),
        };
    }

    public static function rateNum(?float $value, string $key, int $decimals = 0): HtmlString
    {
        if ($value === null) {
            return new HtmlString('<span class="text-gray-400">—</span>');
        }

        return new HtmlString(
            '<span class="font-semibold" data-rate="'.e($key).'">'.e(self::fmt($value, $decimals)).'</span>'
        );
    }

    /**
     * @param  array<string, mixed>  $rates
     */
    public static function meNm(array $rates): HtmlString
    {
        return self::rateNum($rates['per_nm']['me'] ?? null, 'me-nm', 1);
    }

    /**
     * @param  array<string, mixed>  $block
     */
    public static function meSplit(array $block, bool $hsdOnly = false): string
    {
        if (($block['me_mfo'] ?? null) === null) {
            return '';
        }

        if ($hsdOnly) {
            return 'semua HSD';
        }

        $mfo = $block['me_mfo'] > 0 ? self::fmt($block['me_mfo'], 2) : '0';
        $hsd = $block['me_hsd'] > 0 ? self::fmt($block['me_hsd'], 2) : '0';

        return 'MFO '.$mfo.' + HSD '.$hsd;
    }

    /**
     * @param  array<string, mixed>  $rates
     */
    public static function isHsdOnly(array $rates): bool
    {
        return ($rates['total']['reports'] ?? 0) > 0
            && ($rates['total']['mfo_l'] ?? 0) < 1
            && ($rates['total']['hsd_l'] ?? 0) > 0;
    }

    public static function noMfoCell(): HtmlString
    {
        return new HtmlString('<span class="text-gray-400" title="Kapal HSD: tidak memakai MFO">—</span>');
    }

    /**
     * @param  array<string, float|int|null>  $litres
     */
    public static function engineParts(array $litres): string
    {
        $shown = array_filter($litres, static fn ($value): bool => $value !== null && round((float) $value) > 0);
        $names = ['me' => 'M/E', 'ae' => 'A/E', 'boiler' => 'boiler', 'genset' => 'genset'];

        return match (count($shown)) {
            0 => '',
            1 => 'semua '.$names[array_key_first($shown)],
            default => implode(' + ', array_map(
                static fn (string $key): string => $names[$key].' '.self::fmt($shown[$key], 0),
                array_keys($shown)
            )),
        };
    }

    public static function infoIcon(): HtmlString
    {
        return new HtmlString(
            '<svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"/></svg>'
        );
    }

    public static function chevron(): HtmlString
    {
        return new HtmlString(
            '<svg aria-hidden="true" viewBox="0 0 12 12" class="route-chevron h-3 w-3 shrink-0 self-center text-gray-500 transition-transform" fill="currentColor"><path d="M4 2.5 8 6l-4 3.5z"/></svg>'
        );
    }

    public static function info(string $label, string $text): HtmlString
    {
        return new HtmlString(
            view('components.report-analysis.info', compact('label', 'text'))->render()
        );
    }

    /**
     * @return array<string, string>
     */
    public static function syncStateLabels(): array
    {
        return [
            'queued' => 'Menunggu giliran',
            'running' => 'Sedang mengambil data',
            'done' => 'Selesai',
            'partial' => 'Selesai, sebagian belum berhasil',
            'failed' => 'Berhenti, lihat keterangan',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function fuelColors(): array
    {
        return ['mfo' => '#0284c7', 'hsd' => '#f59e0b'];
    }

    /**
     * @return array<string, string>
     */
    public static function fuelWashes(): array
    {
        return ['mfo' => 'rgba(2,132,199,0.09)', 'hsd' => 'rgba(245,158,11,0.12)'];
    }

    public static function speedValue(float $speed): string
    {
        return rtrim(rtrim(sprintf('%.2F', $speed), '0'), '.');
    }

    /**
     * @param  array<string, mixed>  $route
     */
    public static function routeName(array $route): string
    {
        return ($route['origin'] ?: 'asal tidak tertulis').' → '.($route['destination'] ?: 'tujuan tidak tertulis');
    }

    /**
     * @param  array<string, mixed>  $route
     */
    public static function routeKey(array $route): string
    {
        return $route['origin'].'|'.$route['destination'];
    }

    /**
     * @param  array<int, array<string, mixed>>  $months
     * @return array<int, string>
     */
    public static function emptyMonths(string $start, string $end, array $months): array
    {
        return collect(\Carbon\CarbonPeriod::create(Carbon::parse($start)->startOfMonth(), '1 month', Carbon::parse($end)->startOfMonth()))
            ->map(static fn ($date): string => $date->format('Y-m'))
            ->diff(array_column($months, 'month'))
            ->map(static fn (string $month): string => self::monthName($month))
            ->values()
            ->all();
    }
}
