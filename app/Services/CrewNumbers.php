<?php

namespace App\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Bahan panel "BBM M/E dengan angka tetap" di Pemeriksaan data: kapal yang BBM mesin utamanya mengikuti angka tetap
 * (VesselEvidence::patterns, aturan yang sama dengan halaman kapal), dari laporan At Sea mana, dan kapan datanya diambil.
 * Untuk satu kapal, setiap laporan yang dicek ikut beserta hasil rumus kru, supaya bisa dicocokkan dengan kalkulator.
 */
final class CrewNumbers
{
    /** Batas revisi laporan harian SPIL (README): laporan yang diambil sebelum jam ini pada tanggalnya mungkin masih berubah. */
    public const REVISION_DEADLINE = '15:00:00';

    /**
     * @param  array  $assessment  AtSeaAssessment::forPeriod() untuk periode halaman (rows_by_id dan findings)
     * @param  ?\Closure(string): bool  $inFleet  saringan fleet bila tidak ada kapal yang dipilih
     * @return array{vessels: list<array>, checkable: int, short: int, synced: ?string} vessels: tanpa $vesselId hanya kapal yang punya pola,
     *     urut kode; dengan $vesselId satu kapal (pola boleh null) beserta reports. short: kapal yang laporan dicek-nya kurang dari MIN_FULL_DAYS
     */
    public function scan(array $assessment, Carbon $start, Carbon $end, ?string $vesselId = null, ?\Closure $inFleet = null): array
    {
        $byVessel = [];
        foreach ($assessment['rows_by_id'] as $row) {
            if (! MaritimeNames::isExcludedVessel($row['vessel_id']) && $row['in_period']
                && ($vesselId !== null ? $row['vessel_id'] === $vesselId : $inFleet === null || $inFleet($row['vessel_id']))) {
                $byVessel[$row['vessel_id']][] = $row;
            }
        }
        ksort($byVessel);
        // Angka yang tertulis di laporan sebelum dibaca liter (m³ atau titik ribuan, temuan bbm_satuan).
        $written = [];
        foreach ($assessment['findings'] as $finding) {
            if ($finding['code'] === 'bbm_satuan') {
                $written[$finding['related_row_ids'][0]][$finding['evidence']['field']] = $finding['evidence']['written'];
            }
        }
        $synced = $this->synced($start, $end, $vesselId);
        $names = DB::table('vessels')->pluck('vessel_name', 'vessel_id')->all();
        [$vessels, $checkable, $short] = [[], 0, 0];
        foreach ($byVessel as $id => $rows) {
            usort($rows, fn ($a, $b) => strcmp($a['date'], $b['date']));
            $fuel = FuelRates::meFuel(FuelRates::of($rows));
            $checked = VesselEvidence::checkedRows($rows, $fuel);
            $checkable += count($checked) >= VesselEvidence::MIN_FULL_DAYS ? 1 : 0;
            $short += count($checked) < VesselEvidence::MIN_FULL_DAYS ? 1 : 0;
            $pattern = VesselEvidence::patterns($rows, $fuel)[0] ?? null;
            if ($pattern === null && $vesselId === null) {
                continue;
            }
            // Dicek = laporan tempat pola diuji (per NM hanya yang jaraknya sah); sisanya dihitung per alasan.
            $entry = ['id' => $id, 'name' => $names[$id] ?? $id, 'fuel' => $fuel, 'pattern' => $pattern, 'checked' => $pattern['days'] ?? count($checked),
                'skipped' => ['hours' => 0, 'fuel' => 0, 'distance' => 0], 'months' => [], 'first' => null, 'last' => null, 'majority' => null]
                + ($synced[$id] ?? ['synced' => null, 'latest_report' => null, 'latest_synced' => null, 'stale' => false]);
            foreach ($rows as $row) {
                $reason = match (true) {
                    ! VesselEvidence::fullDay($row) => 'hours',
                    ! FuelRates::mainly($row, $fuel) => 'fuel',
                    ($pattern['code'] ?? null) === 'per_nm' && ! ($row['distance_ok'] && $row['nm'] > 0) => 'distance',
                    default => null,
                };
                if ($reason !== null) {
                    $entry['skipped'][$reason]++;
                }
            }
            if ($pattern !== null) {
                $entry = $this->matches($entry, $checked, $pattern, $fuel, $written, $vesselId !== null);
            }
            $vessels[] = $entry;
        }

        return ['vessels' => $vessels, 'checkable' => $checkable, 'short' => $short, 'synced' => max(array_column($synced, 'synced') ?: [null])];
    }

    /** Tiap laporan yang dicek dibanding rumus kru: bulan, tanggal pertama dan terakhir cocok, dan (untuk satu kapal) rincian laporan. */
    private function matches(array $entry, array $checked, array $pattern, string $fuel, array $written, bool $withReports): array
    {
        $key = 'fuel_me_'.$fuel;
        $value = $pattern['value'];
        if ($pattern['code'] === 'per_nm') {
            $checked = array_values(array_filter($checked, fn ($row) => $row['distance_ok'] && $row['nm'] > 0));
        }
        $reports = [];
        foreach ($checked as $row) {
            $match = VesselEvidence::patternMatches($row, $pattern, $fuel);
            $month = substr($row['date'], 0, 7);
            $entry['months'][$month] = [($entry['months'][$month][0] ?? 0) + ($match ? 1 : 0), ($entry['months'][$month][1] ?? 0) + 1];
            if ($match) {
                $entry['first'] ??= $row['date'];
                $entry['last'] = $row['date'];
            }
            if ($withReports) {
                $expected = match ($pattern['code']) { 'per_jam' => $value * $row['hours'], 'per_hari' => $value, default => $value * $row['nm'] };
                $reports[] = ['id' => $row['id'], 'date' => $row['date'], 'hours' => $row['hours'], 'hours_written' => $row['hours_written'] ?? null,
                    'nm' => $row['nm'], 'nm_written' => $row['nm_written'] ?? null, 'fuel' => $row[$key], 'fuel_written' => $written[$row['id']]['me_'.$fuel] ?? null,
                    'per' => VesselEvidence::perUnit($row, $pattern['code'], $fuel),
                    'expected' => $expected, 'diff' => $row[$key] - $expected, 'match' => $match];
            }
        }
        ksort($entry['months']);
        $entry['majority'] = self::majority($entry['months']);

        return $withReports ? $entry + ['reports' => $reports] : $entry;
    }

    /**
     * Jam terakhir laporan At Sea tiap kapal diambil dari API (synced_at, jam Jakarta), dan apakah laporan terakhirnya diambil sebelum
     * batas revisi pada tanggalnya.
     *
     * @return array<string, array{synced: ?string, latest_report: ?string, latest_synced: ?string, stale: bool}>
     */
    private function synced(Carbon $start, Carbon $end, ?string $vesselId): array
    {
        $result = [];
        foreach (DB::table('vessel_consumption_daily')->where('session_type', 'sea')
            ->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)
            ->whereBetween('report_date', [$start->toDateString(), $end->toDateString()])
            ->when($vesselId, fn ($query) => $query->where('vessel_id', $vesselId))
            ->orderBy('report_date')->get(['vessel_id', 'report_date', 'synced_at']) as $report) {
            $id = MaritimeNames::vessel($report->vessel_id);
            $date = substr((string) $report->report_date, 0, 10);
            $syncedAt = $report->synced_at === null ? null : (string) $report->synced_at;
            $result[$id] = ['synced' => max($result[$id]['synced'] ?? null, $syncedAt), 'latest_report' => $date, 'latest_synced' => $syncedAt,
                'stale' => $syncedAt !== null && $syncedAt < $date.' '.self::REVISION_DEADLINE];
        }

        return $result;
    }

    /**
     * Deret bulan terakhir yang sedikitnya separuh laporannya cocok. Bulan tanpa laporan yang dicek tidak memutus deret.
     *
     * @param  array<string, array{0: int, 1: int}>  $months  'YYYY-MM' => [cocok, dicek], urut waktu
     * @return ?array{from: string, to: string, to_end: bool} to_end: deret sampai bulan terakhir yang punya laporan
     */
    public static function majority(array $months): ?array
    {
        [$run, $inside] = [null, false];
        foreach ($months as $month => [$matched, $checked]) {
            if ($checked > 0 && $matched / $checked >= VesselEvidence::FIXED_SHARE) {
                $run = $inside ? [$run[0], $month] : [$month, $month];
                $inside = true;
            } else {
                $inside = false;
            }
        }

        return $run === null ? null : ['from' => $run[0], 'to' => $run[1], 'to_end' => $inside];
    }

    /**
     * Jam pengambilan data (WIB) dan berapa lama yang lalu. Null bila kosong atau tidak terbaca; ago null bila jamnya di masa depan.
     *
     * @return ?array{at: Carbon, ago: ?string}
     */
    public static function age(?string $syncedAt, Carbon $now): ?array
    {
        // Kolom timestamp MySQL: "Y-m-d H:i:s" jam Jakarta (zona aplikasi). Bentuk lain dianggap tidak terbaca.
        if ($syncedAt === null || ! preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $syncedAt)) {
            return null;
        }
        $at = Carbon::createFromFormat('Y-m-d H:i:s', $syncedAt, 'Asia/Jakarta');
        if ($at === false || $at->year < 2000) {
            return null;
        }

        $ago = $at->greaterThan($now) ? null : $at->locale('id')->diffForHumans($now,
            ['parts' => 2, 'syntax' => CarbonInterface::DIFF_RELATIVE_TO_NOW, 'options' => CarbonInterface::JUST_NOW, 'minimumUnit' => 'minute']);

        return ['at' => $at, 'ago' => $ago === 'sekarang' ? 'baru saja' : $ago];
    }
}
