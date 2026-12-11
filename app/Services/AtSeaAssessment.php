<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Shared assessment of reported values; comparisons never replace source measurements. */
class AtSeaAssessment
{
    private const EPSILON = 1e-6;

    /** Urutan ini juga urutan tampil di resume dan Excel. Batas angka adalah kebijakan pemeriksaan sementara. */
    private const RULES = [
        'steam_time' => ['label' => 'Kapal berlayar lebih dari 25 jam dalam satu laporan', 'short' => '>25 jam', 'threshold' => 25, 'unit' => 'jam',
            'group' => 'tidak_dipakai', 'effect' => 'jam, jarak, dan speed laporan itu tidak dipakai',
            'meaning' => 'Satu laporan At Sea seharusnya mencakup paling lama 24 jam, atau 25 jam kalau melewati pergantian zona waktu.',
            'treatment' => 'Tetap dihitung 1 hari, tetapi jam, jarak, dan speed laporan itu tidak dipakai. Laporan yang ternyata bagian dari rangkaian kumulatif sudah dihitung per hari, jadi tidak muncul di sini.'],
        'dugaan_kumulatif' => ['label' => 'Jam dan jarak ditulis sebagai total sejak berangkat', 'short' => 'Kumulatif', 'threshold' => [22, 26], 'unit' => 'jam',
            'group' => 'dibetulkan', 'effect' => 'jam dan jarak dihitung per hari',
            'meaning' => 'Dari satu laporan ke laporan berikutnya, jam naik sekitar 24 (22–26) dan jaraknya ikut naik. Polanya seperti total sejak berangkat, bukan angka per hari.',
            'treatment' => 'Jam dan jarak diambil selisihnya dengan laporan sebelumnya, lalu dipakai. Laporan pertama dipakai apa adanya kalau tidak lebih dari 25 jam. Speed tetap dipakai, dan angka tertulis tidak diubah.'],
        'speed_nol_berjarak' => ['label' => 'Kapal bergerak, tetapi speed ditulis 0', 'short' => 'Speed 0', 'threshold' => null, 'unit' => null,
            'group' => 'speed', 'effect' => 'speed tidak dipakai, tetapi BBM, jam, dan jarak tetap dipakai',
            'meaning' => 'Kolom speed berisi 0, padahal jarak dan jam terisi, jadi kapal sebenarnya bergerak.',
            'treatment' => 'Tetap dihitung 1 hari. Speed tidak dipakai. Jarak ÷ jam hanya ditampilkan sebagai pembanding, tidak menggantikan speed.'],
        'kecepatan_tidak_konsisten' => ['label' => 'Speed yang ditulis tidak sesuai dengan jarak dan jam layar', 'short' => 'Speed ≠ jarak ÷ jam', 'threshold' => .5, 'unit' => 'knot',
            'group' => 'speed', 'effect' => 'speed tidak dipakai, tetapi BBM, jam, dan jarak tetap dipakai',
            'meaning' => 'Speed tertulis berbeda lebih dari 0,5 knot dari jarak ÷ jam di laporan yang sama.',
            'treatment' => 'Tetap dihitung 1 hari. Speed tidak dipakai karena belum jelas angka mana yang benar.'],
        'durasi_pendek' => ['label' => 'Kapal berlayar kurang dari 1 jam dalam satu laporan', 'short' => '<1 jam', 'threshold' => 1, 'unit' => 'jam',
            'group' => 'speed', 'effect' => 'speed tidak dipakai, tetapi BBM, jam, dan jarak tetap dipakai',
            'meaning' => 'Laporan hanya mencakup kurang dari satu jam berlayar, biasanya sesaat setelah berangkat.',
            'treatment' => 'Tetap dihitung 1 hari. Speed tidak dipakai supaya rata-rata tidak terseret.'],
        'jeda_laporan' => ['label' => 'Tidak ada laporan pada tanggal di tengah pelayaran', 'short' => 'Tanggal kosong', 'threshold' => null, 'unit' => null,
            'group' => 'tidak_dipakai', 'effect' => 'pelayaran itu tidak ikut nilai tengah per pelayaran',
            'meaning' => 'Di antara dua laporan At Sea ada tanggal yang tidak punya laporan apa pun: At Sea, In Port, tiba, maupun berangkat.',
            'treatment' => 'Tanggal kosong tidak dihitung sebagai hari. Kalau rutenya sama dan sisa jarak ke tujuan terus mengecil, laporan sebelum dan sesudahnya tetap satu pelayaran. Pelayaran itu ditandai terpotong dan tidak ikut nilai tengah hari, jarak, dan BBM per pelayaran, tetapi kecepatannya tetap dipakai.'],
        'laporan_telat' => ['label' => 'Laporan hari sebelumnya baru dikirim keesokan harinya', 'short' => 'Laporan telat', 'threshold' => [20, .2], 'unit' => 'NM',
            'group' => 'dibetulkan', 'effect' => 'dikembalikan ke tanggalnya',
            'meaning' => 'Pada satu tanggal ada dua versi laporan At Sea yang isinya berbeda, sedangkan tanggal sebelumnya kosong. Sisa jarak ke tujuan versi pertama dikurangi versi kedua sama dengan jarak versi kedua (selisih paling banyak 20 NM atau 20%). Jadi versi pertama adalah laporan hari sebelumnya yang baru dikirim keesokan harinya.',
            'treatment' => 'Versi pertama dipindah ke tanggal sebelumnya dan dihitung sebagai laporan hari itu, sedangkan versi kedua tetap di tanggalnya. Data sumber tidak diubah.'],
        'rute_berubah_sementara' => ['label' => 'Rute berganti selama sehari, lalu kembali ke rute semula', 'short' => 'Rute berubah', 'threshold' => null, 'unit' => null,
            'group' => 'catatan', 'effect' => 'tetap dihitung',
            'meaning' => 'Rute tertulis berbeda selama satu hari, lalu kembali ke rute semula keesokan harinya.',
            'treatment' => 'Laporan itu tetap dihitung di pelayaran yang sedang berjalan, jadi tidak muncul sebagai rute tersendiri. Rute tertulisnya tidak diubah.'],
        'nama_rute_berubah' => ['label' => 'Pelabuhan asal atau tujuan ditulis dengan nama lain di tengah pelayaran', 'short' => 'Nama rute berubah', 'threshold' => [20, .2], 'unit' => 'NM',
            'group' => 'catatan', 'effect' => 'tetap dihitung',
            'meaning' => 'Pada tanggal berurutan, asal atau tujuan ditulis dengan nama lain (ejaan, kode, terminal, atau posisi). Ujung rute yang lain sama, dan sisa jarak ke tujuan turun sebesar jarak hari itu (selisih paling banyak 20 NM atau 20%).',
            'treatment' => 'Tetap satu pelayaran, karena sisa jaraknya menunjukkan kapal masih menuju tempat yang sama. Nama tertulis tidak diubah.'],
        'sisa_jarak_naik' => ['label' => 'Sisa jarak ke tujuan bertambah, padahal kapal terus berlayar', 'short' => 'Sisa jarak naik', 'threshold' => 20, 'unit' => 'NM',
            'group' => 'tidak_dipakai', 'effect' => 'pelayaran itu tidak ikut nilai tengah per pelayaran',
            'meaning' => 'Di dua laporan berurutan dalam satu pelayaran, sisa jarak ke tujuan naik 20 NM atau lebih, padahal kapal terus berlayar.',
            'treatment' => 'Tetap dihitung 1 hari dan pelayarannya tidak dipisah. Kedua laporan ditandai, karena salah ketiknya bisa ada di salah satu laporan, atau kapal memulai pelayaran baru dengan nama rute yang sama.'],
        'laporan_tersalin' => ['label' => 'Isi laporan sama persis dengan hari sebelumnya', 'short' => 'Isian tersalin', 'threshold' => null, 'unit' => null,
            'group' => 'catatan', 'effect' => 'tetap dihitung',
            'meaning' => 'Jam, jarak, speed, dan sisa jarak ke tujuan sama persis dengan laporan hari sebelumnya di pelayaran yang sama, padahal kapal berlayar.',
            'treatment' => 'Tetap dihitung 1 hari dan angkanya tidak diubah. Yang ditandai adalah laporan yang lebih baru.'],
        'nama_pelabuhan_tidak_wajar' => ['label' => 'Kolom pelabuhan diisi jam, angka, atau posisi', 'short' => 'Nama pelabuhan', 'threshold' => null, 'unit' => null,
            'group' => 'catatan', 'effect' => 'tetap dihitung',
            'meaning' => 'Pelabuhan asal atau tujuan diisi jam, tanggal, angka, koordinat, atau posisi berjarak (misalnya "00.30", "06/2026", "16 NM BARAT DAYA ..."), bukan nama pelabuhan.',
            'treatment' => 'Tetap dihitung 1 hari. Rute tertulis tidak diubah dan tidak ditebak.'],
        'rute_tiba_berbeda' => ['label' => 'Laporan tiba mencatat rute yang tidak ada di laporan At Sea', 'short' => 'Rute tiba beda', 'threshold' => [1, 25], 'unit' => 'knot',
            'group' => 'catatan', 'effect' => 'tetap dihitung',
            'meaning' => 'Laporan tiba (pasangan berangkatnya terverifikasi, jamnya tercatat, kecepatan berangkat sampai tiba 1–25 knot) mencatat rute yang tidak muncul di satu pun laporan At Sea antara waktu berangkat dan tiba. Laporan At Sea dianggap dibuat pukul 12.00.',
            'treatment' => 'Laporan At Sea tetap dihitung seperti biasa. Laporan tiba itu tidak dijadikan pelayaran tersendiri, supaya perjalanan yang sama tidak terhitung dua kali.'],
        'bbm_satuan' => ['label' => 'BBM mesin utama ditulis dalam m³ atau dengan titik ribuan', 'short' => 'BBM m³', 'threshold' => [5, .5, 2], 'unit' => 'L/jam',
            'group' => 'dibetulkan', 'effect' => 'dibaca liter (×1.000)',
            'meaning' => 'BBM mesin utama per jam berlayar di bawah 5, padahal setelah dikali 1.000 hasilnya 0,5–2 kali kebiasaan kapal itu sendiri (nilai tengah laporan 12–25 jam, sedikitnya 10 laporan). Artinya angka ditulis dalam m³ (22,5 untuk 22.500 L) atau dengan titik ribuan.',
            'treatment' => 'Dikali 1.000, dibaca dalam liter, lalu dipakai seperti biasa. Angka tertulis di sumber tidak diubah.'],
        'bbm_me_nol_berlayar' => ['label' => 'Kapal berlayar, tetapi BBM mesin utama ditulis 0', 'short' => 'BBM M/E 0', 'threshold' => null, 'unit' => 'L',
            'group' => 'tidak_dipakai', 'effect' => 'BBM laporan itu tidak dipakai',
            'meaning' => 'BBM mesin utama (M/E MFO dan HSD) tertulis 0, padahal laporan berisi jarak dan sedikitnya 1 jam berlayar.',
            'treatment' => 'Tetap dihitung 1 hari. BBM tertulis tidak diganti angka perkiraan, tetapi tidak dipakai untuk BBM per NM, per 24 jam, per hari, dan simulasi kecepatan.'],
        'bbm_me_tidak_biasa' => ['label' => 'Mesin utama memakai BBM per jam 3 kali lebih banyak dari biasanya', 'short' => 'BBM M/E tinggi', 'threshold' => 3, 'unit' => 'kali',
            'group' => 'tidak_dipakai', 'effect' => 'BBM laporan itu tidak dipakai',
            'meaning' => 'BBM mesin utama per jam berlayar 3 kali atau lebih dari nilai tengah kapal itu sendiri pada periode yang dipilih (dari laporan 12–25 jam, perlu sedikitnya 10 laporan). Biasanya karena salah ketik digit atau satuan berbeda. Pembandingnya periode yang dipilih, jadi laporan yang sama bisa ditandai di satu periode dan tidak di periode lain.',
            'treatment' => 'Tetap dihitung 1 hari. BBM tertulis tidak diganti angka perkiraan, tetapi tidak dipakai untuk BBM per NM, per 24 jam, per hari, dan simulasi kecepatan.'],
        'bbm_me_sangat_rendah' => ['label' => 'BBM mesin utama per jam terlalu kecil untuk kecepatan kapal', 'short' => 'BBM M/E rendah', 'threshold' => 8, 'unit' => 'kali',
            'group' => 'tidak_dipakai', 'effect' => 'BBM laporan itu tidak dipakai',
            'meaning' => 'BBM mesin utama per jam berlayar kurang dari 1/8 nilai tengah kapal itu sendiri pada periode yang dipilih, padahal speed-nya (atau jarak ÷ jam kalau speed tidak dipakai) sedikitnya separuh speed biasa kapal itu. Pada separuh speed pun mesin masih butuh sekitar 1/8 BBM biasa (hukum baling-baling), jadi angka serendah ini bukan karena kapal berlayar lambat. Biasanya salah ketik digit atau satuan berbeda, misalnya m³ ditulis sebagai liter. Nilai tengahnya dari laporan 12–25 jam (perlu sedikitnya 10 laporan), dan yang diperiksa semua laporan dengan jam layar sah sedikitnya 1 jam.',
            'treatment' => 'Tetap dihitung 1 hari. BBM tertulis tidak diganti angka perkiraan, tetapi tidak dipakai untuk BBM per NM, per 24 jam, per hari, dan simulasi kecepatan.'],
        'hsd_tidak_biasa' => ['label' => 'Mesin bantu memakai HSD jauh lebih banyak dari biasanya', 'short' => 'HSD tinggi', 'threshold' => 3, 'unit' => 'kali',
            'group' => 'tidak_dipakai', 'effect' => 'HSD laporan itu tidak dipakai',
            'meaning' => 'HSD di luar mesin utama (mesin bantu, boiler, genset) pada satu laporan lebih dari 3 kali batas yang tidak dilewati 95% laporan kapal itu sendiri pada periode yang dipilih (perlu sedikitnya 20 laporan). Biasanya salah ketik digit, misalnya 24.011 untuk 2.401.',
            'treatment' => 'Tetap dihitung 1 hari. HSD laporan itu tidak dipakai untuk HSD per hari, grafik HSD, reefer, dan total HSD, tetapi MFO, jam, dan jaraknya tetap dipakai.'],
        'hsd_ae_kecil' => ['label' => 'A/E hampir tidak memakai HSD, padahal biasanya memakai banyak', 'short' => 'HSD A/E kecil', 'threshold' => 5, 'unit' => 'L',
            'group' => 'tidak_dipakai', 'effect' => 'HSD laporan itu tidak dipakai',
            'meaning' => 'HSD A/E pada satu laporan di atas 0 tetapi di bawah 5 L, dan MFO A/E-nya juga di bawah 5 L. Padahal A/E kapal ini biasanya memakai sedikitnya 20 L HSD per jam (nilai tengah laporan berlayar 20–25 jam yang A/E-nya memakai HSD pada periode yang dipilih, perlu sedikitnya 10 laporan). Biasanya salah ketik, misalnya m³ ditulis sebagai liter. HSD A/E 0 tidak ditandai, karena A/E bisa mati saat genset yang jalan.',
            'treatment' => 'Tetap dihitung 1 hari. HSD laporan itu tidak dipakai untuk HSD per hari, grafik HSD, reefer, dan total HSD, tetapi MFO, jam, dan jaraknya tetap dipakai.'],
        'reefer_tidak_biasa' => ['label' => 'Jumlah reefer melonjak di satu laporan saja', 'short' => 'Reefer janggal', 'threshold' => 2, 'unit' => 'kali',
            'group' => 'tidak_dipakai', 'effect' => 'jumlah reefer laporan itu tidak dipakai',
            'meaning' => 'Jumlah reefer pada satu laporan lebih dari 2 kali jumlah terbanyak di semua laporan lain kapal itu pada periode yang dipilih, dan selisihnya sedikitnya 15 (perlu sedikitnya 20 laporan). Reefer yang memang dimuat tetap muncul di laporan berikutnya selama pelayaran, jadi angka yang muncul sekali saja biasanya salah ketik, misalnya 166 untuk 6.',
            'treatment' => 'Tetap dihitung 1 hari dengan BBM, jam, dan jaraknya. Jumlah reefer laporan itu tidak dipakai di bagian A/E dan reefer.'],
        'kecepatan_di_luar_rentang' => ['label' => 'Speed ditulis di bawah 1 knot atau di atas 25 knot', 'short' => 'Speed di luar batas', 'threshold' => [1, 25], 'unit' => 'knot',
            'group' => 'speed', 'effect' => 'speed tidak dipakai, tetapi BBM, jam, dan jarak tetap dipakai',
            'meaning' => 'Speed tertulis di bawah 1 knot atau di atas 25 knot. Kapal yang memang berhenti (speed 0 dan jarak 0) tidak ditandai.',
            'treatment' => 'Tetap dihitung 1 hari. Speed tidak dipakai.'],
        'data_tidak_lengkap' => ['label' => 'Ada isian yang tidak diisi', 'short' => 'Isian kosong', 'threshold' => null, 'unit' => null,
            'group' => 'tidak_dipakai', 'effect' => 'angka yang kosong tidak dipakai, tidak dianggap nol',
            'meaning' => 'Jam, jarak, speed, pelabuhan asal, atau tujuan tidak diisi, atau jaraknya ada tetapi jam layarnya nol.',
            'treatment' => 'Tetap dihitung 1 hari. Angka yang kosong tidak dipakai dan tidak dianggap nol.'],
        'nilai_negatif' => ['label' => 'Ada angka bertanda minus', 'short' => 'Negatif', 'threshold' => 0, 'unit' => null,
            'group' => 'tidak_dipakai', 'effect' => 'angka negatif tidak dipakai',
            'meaning' => 'Ada isian jam, jarak, speed, atau BBM yang bertanda minus.',
            'treatment' => 'Tetap dihitung 1 hari. Jam, jarak, atau speed yang negatif tidak dipakai. BBM tetap seperti tertulis.'],
    ];

    private const OVER_LONG = 'Jam layar lebih dari 25 jam.';

    private const IMPOSSIBLE_PACE = 'Jarak ÷ jam di atas 25 knot, jadi jam atau jaraknya keliru.';

    /** Komponen BBM laporan siang per jenis; jumlah semuanya = BBM laporan. */
    private const FUEL_PARTS = ['mfo' => ['me_mfo', 'ae_mfo', 'boiler_mfo'], 'hsd' => ['me_hsd', 'ae_hsd', 'boiler_hsd', 'genset_consum_hsd']];

    /** Jam layar ditulis per 0,1 jam; selisih pembulatannya paling banyak setengahnya. */
    private const HOURS_ROUNDING = 0.05;

    private const PAYLOAD_KEYS = ['id', 'steam_time', 'steam_dist', 'ship_speed', 'distance_to_go', 'departure', 'destination', 'me_mfo', 'me_hsd',
        'ae', 'ae_pararel_duration', 'prop_slip', 'propeller_slip',
        'exh_me_temp_unit_min_max', 'load_me_ind', 'me_tc_rpm', 'me_tc_no1_temp_in', 'me_tc_no1_temp_out',
        'me_tc_no2_rpm', 'me_tc_no2_temp_in', 'me_tc_no2_temp_out',
        'scav_air_press', 'scav_air_temp', 'sea_state', 'wind_direction', 'force_wind_direction'];

    /** BBM M/E per jam dibandingkan hanya pada laporan sepanjang ini, dan hanya bila kapal punya cukup laporan. */
    private const FUEL_RATE_HOURS = [12, 25];

    private const FUEL_RATE_SAMPLE = 10;

    /** HSD mesin bantu dibanding persentil 95 kapal itu sendiri hanya bila kapal punya sedikitnya sekian laporan. */
    private const HSD_SAMPLE = 20;

    private const FIELD_NAMES = ['steam_time' => 'jam', 'steam_dist' => 'jarak', 'ship_speed' => 'speed',
        'departure' => 'pelabuhan asal', 'destination' => 'tujuan'];

    public function forPeriod(Carbon $start, Carbon $end, ?string $vesselId = null): array
    {
        $from = $start->copy()->subDays(14)->toDateString();
        $to = min($end->copy()->addDays(4)->toDateString(), Carbon::now('Asia/Jakarta')->toDateString());
        $vesselId = $vesselId === null ? null : MaritimeNames::vessel($vesselId);
        $daily = DB::table('vessel_consumption_daily')
            ->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)
            ->when($vesselId !== null, fn ($query) => $query->where('vessel_id', $vesselId))
            ->whereBetween('report_date', [$from, $to])->orderBy('vessel_id')->orderBy('report_date')
            ->select(['id', 'vessel_id', 'report_date', 'session_type', 'departure', 'destination', 'steam_time', 'steam_dist',
                'ship_speed', 'distance_to_go', 'me_mfo', 'me_hsd', 'ae_mfo', 'ae_hsd', 'boiler_mfo', 'boiler_hsd', 'genset_consum_hsd', 'total_rf', 'prop_slip',
                'exh_me_temp_unit_min_max', 'load_me_ind', 'me_tc_rpm', 'me_tc_no1_temp_in', 'me_tc_no1_temp_out',
                'me_tc_no2_rpm', 'me_tc_no2_temp_in', 'me_tc_no2_temp_out',
                'scav_air_press', 'scav_air_temp', 'sea_state', 'wind_direction', 'force_wind_direction'])
            // Laporan mentah utuh setahun armada memakai ratusan MB; yang dibutuhkan hanya tujuh isian ini.
            // Payload kosong ('{}', data lama) tetap NULL supaya nilai kolom yang dipakai.
            ->selectRaw("CASE WHEN session_type = 'sea' AND JSON_LENGTH(raw_payload) > 0 THEN JSON_OBJECT("
                .implode(', ', array_map(fn ($key) => "'$key', JSON_EXTRACT(raw_payload, '$.$key')", self::PAYLOAD_KEYS))
                .') END AS raw_payload')
            ->get();
        // Versi laporan yang tidak terpilih saat sinkron; bisa berisi laporan hari sebelumnya yang dikirim telat.
        $versions = DB::table('vessel_consumption_daily')->where('session_type', 'sea')
            ->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)
            ->when($vesselId !== null, fn ($query) => $query->where('vessel_id', $vesselId))
            ->whereBetween('report_date', [$from, $to])->whereRaw("JSON_CONTAINS_PATH(raw_payload, 'one', '$._source_reports')")
            ->selectRaw("id, JSON_EXTRACT(raw_payload, '$._source_reports') AS versions")->pluck('versions', 'id')
            ->map(fn ($json) => json_decode((string) $json, true) ?: [])->all();
        $sea = [];
        $events = [];
        foreach ($daily as $row) {
            if ($row->session_type === 'sea') {
                $sea[] = (array) $row;
            } elseif ($row->session_type === 'port') {
                $events[] = ['id' => 'port-'.$row->id, 'vessel_id' => $row->vessel_id,
                    'date' => substr((string) $row->report_date, 0, 10), 'type' => 'port', 'at' => null];
            }
        }
        $measured = fn (string $payload) => "COALESCE(JSON_UNQUOTE(JSON_EXTRACT($payload, '$._event_time_unmeasured')), 'false') <> 'true'";
        $voyages = DB::table('voyages')
            ->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)
            ->when($vesselId !== null, fn ($query) => $query->where('vessel_id', $vesselId))
            ->where(function ($query) use ($from, $to) {
                $query->whereBetween('arrival_at', [$from.' 00:00:00', $to.' 23:59:59'])
                    ->orWhereBetween('departure_at', [$from.' 00:00:00', $to.' 23:59:59']);
            })->select(['id', 'vessel_id', 'departure_port', 'destination', 'departure_at', 'arrival_at', 'distance_nm', 'pairing_status'])
            ->selectRaw('('.$measured('arrival_payload').' AND '.$measured('departure_payload').') AS times_measured')->get();
        $arrivals = [];
        foreach ($voyages as $voyage) {
            if ($voyage->arrival_at !== null) {
                $arrivals[] = ['id' => (int) $voyage->id, 'vessel_id' => $voyage->vessel_id, 'departure_port' => (string) $voyage->departure_port,
                    'destination' => (string) $voyage->destination, 'departure_at' => $voyage->departure_at, 'arrival_at' => $voyage->arrival_at,
                    'distance_nm' => $voyage->distance_nm === null ? null : (float) $voyage->distance_nm,
                    'pairing_status' => $voyage->pairing_status, 'times_measured' => (bool) $voyage->times_measured];
            }
            foreach (['arrival' => $voyage->arrival_at, 'departure' => $voyage->departure_at] as $type => $at) {
                $date = substr((string) $at, 0, 10);
                if ($at !== null && $date >= $from && $date <= $to) {
                    $events[$type.'|'.$voyage->vessel_id.'|'.$at] = ['id' => $type.'-voyage-'.$voyage->id,
                        'vessel_id' => $voyage->vessel_id, 'date' => $date, 'type' => $type, 'at' => (string) $at];
                }
            }
        }
        $departures = DB::table('voyage_departure_reports')
            ->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)
            ->when($vesselId !== null, fn ($query) => $query->where('vessel_id', $vesselId))
            ->whereBetween('departed_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->get(['id', 'vessel_id', 'departed_at']);
        foreach ($departures as $departure) {
            $events['departure|'.$departure->vessel_id.'|'.$departure->departed_at] = ['id' => 'departure-report-'.$departure->id,
                'vessel_id' => $departure->vessel_id, 'date' => substr((string) $departure->departed_at, 0, 10),
                'type' => 'departure', 'at' => (string) $departure->departed_at];
        }

        return $this->assess(self::lateReports($sea, $versions), array_values($events), $start, $end, $arrivals);
    }

    /**
     * Laporan hari sebelumnya yang dikirim telat tersimpan sebagai versi lama di tanggal berikutnya. Bila tanggal sebelumnya kosong dan
     * sisa jarak versi a dikurangi versi b sama dengan jarak b (satu ujung rute sama), a dikembalikan ke tanggal sebelumnya (id negatif)
     * dan b menjadi laporan tanggal itu.
     *
     * @param  array<int, array>  $versionsByRowId  id baris => versi mentah dari raw_payload._source_reports
     */
    public static function lateReports(array $seaRows, array $versionsByRowId): array
    {
        [$tolerance, $share] = self::RULES['laporan_telat']['threshold'];
        $value = fn (array $version, string $field) => self::measurement([], $version, $field);
        $dates = [];
        foreach ($seaRows as $row) {
            $dates[MaritimeNames::vessel($row['vessel_id'])][substr((string) $row['report_date'], 0, 10)] = true;
        }
        foreach ($seaRows as $index => $row) {
            $date = substr((string) $row['report_date'], 0, 10);
            $previous = Carbon::parse($date)->subDay()->toDateString();
            $versions = array_values(array_unique($versionsByRowId[$row['id']] ?? [], SORT_REGULAR));
            if (count($versions) < 2 || isset($dates[MaritimeNames::vessel($row['vessel_id'])][$previous])) {
                continue;
            }
            foreach ($versions as $a) {
                foreach ($versions as $b) {
                    [$left, $right, $distance] = [$value($a, 'distance_to_go'), $value($b, 'distance_to_go'), $value($b, 'steam_dist')];
                    $sameEnd = MaritimeNames::port($a['departure'] ?? '') === MaritimeNames::port($b['departure'] ?? '')
                        || MaritimeNames::port($a['destination'] ?? '') === MaritimeNames::port($b['destination'] ?? '');
                    if ($a === $b || ! $sameEnd || ! ($left > 0 && $right >= 0 && $distance > 0)
                        || $left - $right <= 0 || abs($left - $right - $distance) > max($tolerance, $share * $distance)) {
                        continue;
                    }
                    $late = ['stored_date' => $date, 'sent' => $a['tanggal'] ?? null, 'pair' => [-$row['id'], $row['id']],
                        'drop' => $left - $right, 'distance' => $distance];
                    $seaRows[$index] = self::fromVersion($row, $b, $date, $row['id']) + ['late_report' => $late];
                    $seaRows[] = self::fromVersion($row, $a, $previous, -$row['id']) + ['late_report' => $late];
                    $dates[MaritimeNames::vessel($row['vessel_id'])][$previous] = true;

                    continue 3;
                }
            }
        }

        return $seaRows;
    }

    /** Baris laporan di laut dari satu versi mentah; kolom lain (kapal, jenis laporan) dari baris yang tersimpan. */
    private static function fromVersion(array $row, array $version, string $date, int $id): array
    {
        $fields = ['departure', 'destination', 'steam_time', 'steam_dist', 'ship_speed', 'distance_to_go', 'me_mfo', 'me_hsd',
            'ae_mfo', 'ae_hsd', 'boiler_mfo', 'boiler_hsd', 'genset_consum_hsd', 'total_rf', 'prop_slip',
            'exh_me_temp_unit_min_max', 'load_me_ind', 'me_tc_rpm', 'me_tc_no1_temp_in', 'me_tc_no1_temp_out',
            'me_tc_no2_rpm', 'me_tc_no2_temp_in', 'me_tc_no2_temp_out',
            'scav_air_press', 'scav_air_temp', 'sea_state', 'wind_direction', 'force_wind_direction'];

        return ['id' => $id, 'report_date' => $date, 'raw_payload' => json_encode(array_intersect_key($version, array_flip(self::PAYLOAD_KEYS)))]
            + array_intersect_key($version, array_flip($fields)) + $row;
    }

    public function assess(array $seaRows, array $events, Carbon $start, Carbon $end, array $arrivals = []): array
    {
        $rows = [];
        $findings = [];
        foreach ($seaRows as $source) {
            $source = (array) $source;
            $row = $this->normalize($source, $start, $end);
            $rows[$row['id']] = $row;
            $id = $row['id'];
            $mark = count($findings);
            $missing = array_keys(array_filter(['steam_time' => $row['hours'] === null,
                'steam_dist' => $row['nm'] === null, 'ship_speed' => $row['speed'] === null,
                'departure' => $row['departure'] === '', 'destination' => $row['destination'] === '']));
            if ($missing) {
                $this->finding($findings, $rows, 'data_tidak_lengkap', [$id], ['missing_fields' => $missing],
                    'Belum diisi: '.implode(', ', array_map(fn ($field) => self::FIELD_NAMES[$field], $missing)).'.');
            } elseif ($row['hours'] === 0.0 && $row['nm'] > 0) {
                $this->finding($findings, $rows, 'data_tidak_lengkap', [$id],
                    ['invalid_fields' => ['steam_time', 'steam_dist'], 'hours' => $row['hours'], 'nm' => $row['nm']],
                    'Ada jarak '.$this->num($row['nm']).' NM, tetapi jam layarnya 0.');
            }
            $negative = array_keys(array_filter(['steam_time' => $row['hours'] !== null && $row['hours'] < 0,
                'steam_dist' => $row['nm'] !== null && $row['nm'] < 0,
                'ship_speed' => $row['speed'] !== null && $row['speed'] < 0]));
            foreach (['me_mfo', 'me_hsd', 'ae_mfo', 'ae_hsd', 'boiler_mfo', 'boiler_hsd', 'genset_consum_hsd'] as $field) {
                if (isset($source[$field]) && is_numeric($source[$field]) && (float) $source[$field] < 0) {
                    $negative[] = $field;
                }
            }
            if ($negative) {
                $values = array_intersect_key($source, array_flip($negative));
                $this->finding($findings, $rows, 'nilai_negatif', [$id], ['fields' => $negative, 'values' => $values],
                    'Angka negatif pada kolom '.implode(', ', $negative).'.');
            }
            if ($row['hours'] !== null && $row['hours'] > 25) {
                $this->finding($findings, $rows, 'steam_time', [$id], ['hours' => $row['hours'], 'threshold' => 25],
                    'Jam layar '.$this->num($row['hours']).' jam pada satu laporan, lebih dari batas 25 jam.');
            }
            if ($row['speed'] === 0.0 && $row['nm'] > 0 && $row['hours'] > 0) {
                $this->finding($findings, $rows, 'speed_nol_berjarak', [$id],
                    ['speed' => $row['speed'], 'derived_speed' => $row['derived_speed'], 'nm' => $row['nm'], 'hours' => $row['hours']],
                    'Speed tertulis 0, padahal jarak '.$this->num($row['nm']).' NM dalam '.$this->num($row['hours'])
                    .' jam (jarak ÷ jam = '.$this->num($row['derived_speed'], 2).' knot).');
            } elseif ($row['speed'] !== null && $row['speed'] > 0 && $row['derived_speed'] !== null
                && $this->speedMismatch($row['speed'], $row['derived_speed'])) {
                $this->finding($findings, $rows, 'kecepatan_tidak_konsisten', [$id],
                    ['speed' => $row['speed'], 'derived_speed' => $row['derived_speed'], 'difference' => abs($row['speed'] - $row['derived_speed']), 'threshold' => .5],
                    'Speed tertulis '.$this->num($row['speed'], 2).' knot, sedangkan jarak ÷ jam = '.$this->num($row['derived_speed'], 2)
                    .' knot (selisih '.$this->num(abs($row['speed'] - $row['derived_speed']), 2).' knot, batas 0,5).');
            }
            if ($row['hours'] > 0 && $row['hours'] < 1) {
                $this->finding($findings, $rows, 'durasi_pendek', [$id], ['hours' => $row['hours'], 'threshold' => 1],
                    'Laporan hanya mencakup '.$this->num($row['hours']).' jam berlayar.');
            }
            if ($row['speed'] !== null && ($row['speed'] < 1 || $row['speed'] > 25)
                && ! ($row['speed'] === 0.0 && ($row['nm'] === 0.0 || $row['nm'] > 0))) {
                $this->finding($findings, $rows, 'kecepatan_di_luar_rentang', [$id], ['speed' => $row['speed'], 'min' => 1, 'max' => 25],
                    'Speed tertulis '.$this->num($row['speed'], 2).' knot, di luar 1–25 knot.');
            }
            $odd = array_filter(['departure' => $row['departure'], 'destination' => $row['destination']], fn ($name) => $this->oddPortName($name));
            if ($odd) {
                $this->finding($findings, $rows, 'nama_pelabuhan_tidak_wajar', [$id], ['fields' => $odd],
                    implode(' ', array_map(fn ($field, $name) => ucfirst(self::FIELD_NAMES[$field]).' tertulis "'.$name.'".', array_keys($odd), $odd))
                    .' Isian ini tidak tampak seperti nama pelabuhan.');
            }
            if ($row['me_fuel'] === 0.0 && $row['nm'] > 0 && $row['hours'] >= 1) {
                $this->finding($findings, $rows, 'bbm_me_nol_berlayar', [$id], ['me_fuel' => 0.0, 'nm' => $row['nm'], 'hours' => $row['hours']],
                    'BBM mesin utama (M/E MFO dan HSD) tertulis 0 L, padahal laporan mencatat '.$this->num($row['nm']).' NM dalam '
                    .$this->num($row['hours']).' jam.');
            }
            // Keterangan ditempel pada temuan pertama laporan ini; tidak menjadi temuan tersendiri.
            $hint = $this->hint($row);
            if ($hint !== '' && isset($findings[$mark])) {
                $findings[$mark]['message'] .= ' '.$hint;
                $findings[$mark]['evidence']['hint'] = $hint;
            }
        }

        foreach ($rows as $row) {
            $late = $row['late_report'];
            if ($late !== null && $row['id'] < 0 && isset($rows[-$row['id']])) {
                $sent = $late['sent'] === null ? '' : ' (dikirim '.Carbon::parse($late['sent'])->setTimezone('Asia/Jakarta')->format('j-n H.i').' WIB)';
                $this->finding($findings, $rows, 'laporan_telat', $late['pair'], $late,
                    'Laporan '.$row['date'].$sent.' tersimpan sebagai versi lama laporan '.$late['stored_date'].'. Laporan ini dikembalikan ke '.$row['date']
                    .' karena sisa jarak turun '.$this->num($late['drop']).' NM, sama dengan jarak '.$late['stored_date'].' ('.$this->num($late['distance']).' NM).');
            }
        }

        uasort($rows, fn ($a, $b) => [$a['vessel_id'], $a['date'], $a['id']] <=> [$b['vessel_id'], $b['date'], $b['id']]);
        $byVessel = [];
        foreach ($rows as $row) {
            $byVessel[$row['vessel_id']][] = $row['id'];
        }
        $eventsByVessel = [];
        foreach ($events as $event) {
            $event = (array) $event;
            $event['vessel_id'] = MaritimeNames::vessel($event['vessel_id']);
            $event['date'] = substr((string) ($event['date'] ?? $event['at']), 0, 10);
            $event['at'] ??= null;
            if (in_array($event['type'], ['port', 'arrival', 'departure'], true)) {
                $eventsByVessel[$event['vessel_id']][] = $event;
            }
        }
        // Urut tanggal sekali per kapal, supaya intervalEvents cukup mencari rentang tanggalnya (bukan menyisir semua kejadian tiap laporan).
        foreach ($eventsByVessel as &$vesselEvents) {
            usort($vesselEvents, fn ($a, $b) => $a['date'] <=> $b['date']);
        }
        unset($vesselEvents);
        $incompleteSegments = [];
        foreach ($byVessel as $vesselId => $ids) {
            $vesselEvents = $eventsByVessel[$vesselId] ?? [];
            $chain = [];
            $route = null; // rute pelayaran yang sedang berjalan: rute laporan pertamanya, atau nama terbarunya bila berganti nama
            foreach ($ids as $index => $id) {
                $previous = $index ? $rows[$ids[$index - 1]] : null;
                $next = isset($ids[$index + 1]) ? $rows[$ids[$index + 1]] : null;
                $row = $rows[$id];
                $rows[$id]['context_events'] = $this->intervalEvents($vesselEvents, $row['date'], $row['date']);
                $between = $previous ? $this->intervalEvents($vesselEvents, $previous['date'], $row['date']) : [];
                $gap = $previous ? self::dayGap($previous['date'], $row['date']) : 0;
                // Hanya kejadian di antara kedua tanggal yang menjelaskan jeda; yang bertanggal sama tidak bisa diurutkan.
                $unexplainedGap = $gap > 1 && array_filter($between, fn ($event) => ! $event['ordering_ambiguous']) === [];
                $onRoute = $previous && $previous['route_key'] === $route;
                // Satu hari rute tertulis berbeda, diapit rute pelayaran pada hari sebelum dan sesudahnya:
                // kapal tidak mungkin menuntaskan rute lain di antara dua laporan siang, jadi masih pelayaran yang sama.
                $detour = $onRoute && $gap === 1 && $row['route_key'] !== $route && $previous['departure'] !== '' && $previous['destination'] !== ''
                    && $next && $next['route_key'] === $route && Carbon::parse($row['date'])->addDay()->toDateString() === $next['date'];
                // Tanggal kosong di tengah rute yang sama: lanjut hanya bila sisa jarak ke tujuan terus mengecil.
                $continuation = $unexplainedGap && $onRoute && $row['route_key'] === $route && $gap <= 4
                    && $previous['distance_to_go'] > 0 && $row['distance_to_go'] > 0 && $row['distance_to_go'] < $previous['distance_to_go'];
                // Satu ujung rute ditulis dengan nama lain: lanjut hanya bila sisa jarak turun sebesar jarak hari itu.
                $renamed = ! $detour && $previous && $gap === 1 && $row['route_key'] !== $route ? $this->renamedLeg($previous, $row) : null;
                // Asal baru sesudah keberangkatan tercatat di antara dua laporan siang = singgah di pelabuhan, bukan salah tulis nama.
                if ($renamed && $previous['departure'] !== $row['departure'] && $this->departedBetween($vesselEvents, $previous['date'], $row['date'])) {
                    $renamed = null;
                }
                // Laporan tiba/berangkat/pelabuhan bertanggal sama hanya konteks, bukan pemisah pelayaran.
                if ($previous && (($gap === 1 && ($row['route_key'] === $route || $detour)) || $continuation || $renamed)) {
                    $rows[$id]['segment_id'] = $previous['segment_id'];
                    if ($renamed) {
                        $route = $row['route_key'];
                    }
                } else {
                    $rows[$id]['segment_id'] = $vesselId.':'.$id;
                    $route = $row['route_key'];
                }
                $row = $rows[$id];
                if ($previous) {
                    foreach ([$previous['id'], $id] as $rowId) {
                        $rows[$rowId]['context_events'] = array_values(array_column(
                            array_merge($rows[$rowId]['context_events'], $between), null, 'id'));
                    }
                }
                if ($unexplainedGap) {
                    $missing = [];
                    for ($day = Carbon::parse($previous['date'])->addDay(); $day->toDateString() < $row['date']; $day->addDay()) {
                        $missing[] = $day->toDateString();
                    }
                    $this->finding($findings, $rows, 'jeda_laporan', [$previous['id'], $id],
                        ['missing_dates' => $missing, 'before_row_id' => $previous['id'], 'after_row_id' => $id,
                            'possible_continuation' => $continuation, 'operational_events' => $between,
                            'ordering_ambiguous' => $between !== []],
                        'Tidak ada laporan tersimpan pada '.implode(', ', $missing).'.'
                        .($continuation ? ' Rute sama dan sisa jarak ke tujuan terus mengecil, jadi dihitung sebagai satu pelayaran.'
                            : ($between ? ' Ada laporan In Port, tiba, atau berangkat tepat di tanggal sebelum atau sesudahnya, jadi urutannya belum pasti.' : '')));
                    $incompleteSegments[$previous['segment_id']] = true;
                    $incompleteSegments[$row['segment_id']] = true;
                }
                if ($detour) {
                    $around = $this->intervalEvents($vesselEvents, $previous['date'], $next['date']);
                    // Yang ditandai hanya laporan yang rutenya berbeda; laporan sebelum dan sesudahnya menjadi bukti.
                    $this->finding($findings, $rows, 'rute_berubah_sementara', [$id],
                        ['routes' => [$previous['route_key'], $row['route_key'], $next['route_key']], 'before_row_id' => $previous['id'],
                            'after_row_id' => $next['id'], 'operational_events' => $around],
                        'Rute tertulis '.str_replace('|', ' → ', $row['route_key']).' selama satu hari, di antara dua laporan '
                        .str_replace('|', ' → ', $route).'. Laporan itu tetap dihitung di pelayaran '.str_replace('|', ' → ', $route).'.');
                }
                if ($renamed) {
                    $this->finding($findings, $rows, 'nama_rute_berubah', [$id],
                        ['before_row_id' => $previous['id'], 'routes' => [$previous['route_key'], $row['route_key']],
                            'distance_to_go' => [$previous['distance_to_go'], $row['distance_to_go']]] + $renamed,
                        'Rute tertulis berubah dari '.str_replace('|', ' → ', $previous['route_key']).' menjadi '
                        .str_replace('|', ' → ', $row['route_key']).'. Sisa jarak ke tujuan turun '.$this->num($renamed['drop'])
                        .' NM, sesuai jarak hari itu ('.$this->num($renamed['distance']).' NM), jadi tetap satu pelayaran.');
                }
                if ($previous && $gap === 1 && $row['segment_id'] === $previous['segment_id']) {
                    $this->pairFindings($previous, $row, $rows, $findings);
                }
                if ($previous && $row['segment_id'] === $previous['segment_id'] && $this->cumulativeStep($previous, $row)) {
                    if ($chain === []) {
                        $chain[] = $previous['id'];
                    }
                    $chain[] = $id;
                } else {
                    $this->cumulativeFinding($chain, $rows, $findings);
                    $chain = [];
                }
            }
            $this->cumulativeFinding($chain, $rows, $findings);
        }
        // Sesudah rangkaian kumulatif ditandai, supaya jam kumulatif tidak dipakai sebagai pembagi.
        $this->cubicMetres($rows, $findings);
        $this->unusualFuel($rows, $findings);
        $this->unusualHsd($rows, $findings);
        $this->lowAuxiliaryHsd($rows, $findings);
        $this->unusualReefers($rows, $findings);
        $this->arrivalRoutes($arrivals, $byVessel, $rows, $findings);
        foreach ($rows as $row) {
            if (! $row['in_period']) {
                $incompleteSegments[$row['segment_id']] = true;
            }
        }
        $codeOf = array_column($findings, 'code', 'id');
        foreach ($rows as &$row) {
            $row['incomplete'] = isset($incompleteSegments[$row['segment_id']]);
            // BBM sah untuk laju BBM: BBM mesin utama 0 saat berlayar atau jauh di atas kebiasaan kapal tidak dipakai.
            $row['fuel_ok'] = $row['fuel_ok'] && ! array_filter($row['finding_ids'],
                fn ($id) => in_array($codeOf[$id] ?? null, ['bbm_me_nol_berlayar', 'bbm_me_tidak_biasa', 'bbm_me_sangat_rendah'], true));
            // HSD sah: hanya HSD laporan yang salah ketik yang tidak dipakai; MFO, jam, dan jaraknya tetap.
            $row['hsd_ok'] = $row['fuel_ok'] && ! array_filter($row['finding_ids'], fn ($id) => in_array($codeOf[$id] ?? null, ['hsd_tidak_biasa', 'hsd_ae_kecil'], true));
            $row['reefer_ok'] = ! array_filter($row['finding_ids'], fn ($id) => ($codeOf[$id] ?? null) === 'reefer_tidak_biasa');
            $held = array_keys(array_filter(['speed' => $row['speed_used'] === null, 'jam' => ! $row['hours_ok'], 'jarak' => ! $row['distance_ok'],
                'BBM' => ! $row['fuel_ok'], 'HSD' => $row['fuel_ok'] && ! $row['hsd_ok'], 'jumlah reefer' => ! $row['reefer_ok']]));
            $row['usage'] = $held ? 'Tidak dipakai: '.implode(', ', $held).'.' : '';
        }
        unset($row);

        return $this->result($rows, $findings);
    }

    /** Selisih hari kalender dua tanggal Y-m-d (zona waktu tanpa pergantian jam musim panas, jadi satu hari = 86.400 detik). */
    private static function dayGap(string $before, string $after): int
    {
        return intdiv(strtotime($after) - strtotime($before), 86400);
    }

    /** Kejadian bertanggal $before sampai $after; $events urut tanggal. */
    private function intervalEvents(array $events, string $before, string $after): array
    {
        [$low, $high] = [0, count($events)];
        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            if ($events[$middle]['date'] < $before) {
                $low = $middle + 1;
            } else {
                $high = $middle;
            }
        }
        $found = [];
        for ($i = $low, $count = count($events); $i < $count && $events[$i]['date'] <= $after; $i++) {
            $event = $events[$i];
            // Laporan harian hanya bertanggal, jadi urutan kejadian pada tanggal yang sama tidak bisa dipastikan.
            $event['ordering_ambiguous'] = $event['date'] === $before || $event['date'] === $after;
            $found[] = $event;
        }
        usort($found, fn ($a, $b) => [$a['date'], $a['at'] ?? '', $a['id']] <=> [$b['date'], $b['at'] ?? '', $b['id']]);

        return $found;
    }

    /** Ada laporan berangkat yang jamnya di antara laporan siang dua tanggal ini. */
    private function departedBetween(array $events, string $before, string $after): bool
    {
        [$from, $to] = [strtotime($before.' 12:00:00'), strtotime($after.' 12:00:00')];
        foreach ($events as $event) {
            if ($event['type'] === 'departure' && $event['at'] !== null && strtotime($event['at']) > $from && strtotime($event['at']) < $to) {
                return true;
            }
        }

        return false;
    }

    /** Laporan siang (dianggap pukul 12.00 pada tanggal laporan) jatuh di antara dua waktu kejadian, tanpa batas inklusif. */
    public static function noonInside(string $date, ?string $from, ?string $to): bool
    {
        if ($from === null || $to === null) {
            return false;
        }
        $noon = strtotime(substr($date, 0, 10).' 12:00:00');

        return $noon > strtotime($from) && $noon < strtotime($to);
    }

    /** Laporan tiba yang selangnya berisi laporan di laut, tetapi tidak satu pun laporan itu menulis rute yang sama. */
    private function arrivalRoutes(array $arrivals, array $byVessel, array &$rows, array &$findings): void
    {
        [$minSpeed, $maxSpeed] = self::RULES['rute_tiba_berbeda']['threshold'];
        $byDay = [];
        foreach ($byVessel as $vesselId => $ids) {
            foreach ($ids as $id) {
                $byDay[$vesselId][$rows[$id]['date']][] = $id;
            }
        }
        foreach ($arrivals as $arrival) {
            [$from, $to] = [$arrival['departure_at'] ?? null, $arrival['arrival_at'] ?? null];
            $hours = $from !== null && $to !== null ? (strtotime($to) - strtotime($from)) / 3600 : 0;
            $speed = $hours > 0 && ($arrival['distance_nm'] ?? null) !== null ? $arrival['distance_nm'] / $hours : null;
            // Selang yang tidak bisa dipercaya (pasangan belum pasti, jam tidak terukur atau tepat 00.00 yang biasanya hanya tanggal,
            // kecepatan mustahil) tidak dipakai sebagai bukti.
            if (($arrival['pairing_status'] ?? null) !== IntervalVoyageMatcher::PAIRED || ! ($arrival['times_measured'] ?? false)
                || str_ends_with((string) $from, '00:00:00') || str_ends_with((string) $to, '00:00:00')
                || $speed === null || $speed < $minSpeed || $speed > $maxSpeed) {
                continue;
            }
            $key = MaritimeNames::port($arrival['departure_port']).'|'.MaritimeNames::port($arrival['destination']);
            $days = $byDay[MaritimeNames::vessel($arrival['vessel_id'])] ?? [];
            $inside = [];
            for ($day = substr($from, 0, 10); $day <= substr($to, 0, 10); $day = date('Y-m-d', strtotime($day.' +1 day'))) {
                if (isset($days[$day]) && self::noonInside($day, $from, $to)) {
                    array_push($inside, ...$days[$day]);
                }
            }
            if ($inside === [] || array_filter($inside, fn ($id) => $rows[$id]['route_key'] === $key) !== []) {
                continue;
            }
            $routes = array_values(array_unique(array_map(fn ($id) => $rows[$id]['route_key'], $inside)));
            $this->finding($findings, $rows, 'rute_tiba_berbeda', $inside,
                ['arrival_id' => $arrival['id'], 'arrival_route' => $key, 'source_route' => $arrival['departure_port'].' → '.$arrival['destination'],
                    'departure_at' => $from, 'arrival_at' => $to, 'at_sea_routes' => $routes],
                'Laporan tiba mencatat '.$arrival['departure_port'].' → '.$arrival['destination'].' (berangkat '.substr($from, 0, 16)
                .', tiba '.substr($to, 0, 16).'), tetapi laporan At Sea di antara keduanya menulis '
                .implode(', lalu ', array_map(fn ($route) => str_replace('|', ' → ', $route), $routes)).'.');
        }
    }

    /** Dua laporan berurutan pada pelayaran yang sama: sisa jarak yang naik, atau isian yang tersalin persis. */
    private function pairFindings(array $before, array $after, array &$rows, array &$findings): void
    {
        $increase = $after['distance_to_go'] - $before['distance_to_go'];
        if ($before['distance_to_go'] > 0 && $after['distance_to_go'] > 0 && $increase >= self::RULES['sisa_jarak_naik']['threshold']) {
            $this->finding($findings, $rows, 'sisa_jarak_naik', [$before['id'], $after['id']],
                ['distance_to_go' => [$before['distance_to_go'], $after['distance_to_go']], 'increase' => $increase],
                'Sisa jarak ke tujuan naik dari '.$this->num($before['distance_to_go']).' NM ('.$before['date'].') menjadi '
                .$this->num($after['distance_to_go']).' NM ('.$after['date'].') pada pelayaran yang sama.');
        }
        $values = fn (array $row) => [$row['hours'], $row['nm'], $row['speed'], $row['distance_to_go']];
        if ($after['nm'] > 0 && ! in_array(null, $values($after), true) && $values($after) === $values($before)) {
            $this->finding($findings, $rows, 'laporan_tersalin', [$after['id']], ['before_row_id' => $before['id']],
                'Jam, jarak, speed, dan sisa jarak sama persis dengan laporan '.$before['date'].' ('.$this->num($after['hours']).' jam, '
                .$this->num($after['nm']).' NM, '.$this->num($after['speed'], 2).' knot, sisa '.$this->num($after['distance_to_go']).' NM).');
        }
    }

    /** Isian asal/tujuan yang berupa jam, tanggal, angka, koordinat, atau posisi berjarak, bukan nama tempat. */
    private function oddPortName(string $name): bool
    {
        return $name !== '' && (! preg_match('/\pL/u', $name) || preg_match('/\d\s*[NS]\b.*\d\s*[EW]\b/', $name) === 1
            || preg_match('/\d\s*NM\b/', $name) === 1);
    }

    /** Penjelasan tambahan bila jam dan jarak tampak tersalin atau tertukar. */
    private function hint(array $row): string
    {
        [$hours, $nm] = [$row['hours'], $row['nm']];
        if ($hours > 1 && $nm > 1 && abs($hours - $nm) < .01) {
            return 'Jam sama persis dengan jarak, jadi kemungkinan salah ketik.';
        }
        if ($hours > 25 && $nm > 0 && $nm <= 25 && $hours / $nm >= 1 && $hours / $nm <= 25) {
            return 'Kalau jam dan jarak tertukar, kecepatannya '.$this->num($hours / $nm, 2).' knot.';
        }

        return '';
    }

    /** BBM M/E yang ditulis dalam m³ atau dengan titik ribuan (22,5 untuk 22.500 L) dibaca liter bila hasilnya sesuai kebiasaan kapal. */
    private function cubicMetres(array &$rows, array &$findings): void
    {
        [$minHours, $maxHours] = self::FUEL_RATE_HOURS;
        [$ceiling, $low, $high] = self::RULES['bbm_satuan']['threshold'];
        foreach (['mfo', 'hsd'] as $fuel) {
            $field = 'fuel_me_'.$fuel;
            $rates = [];
            foreach ($rows as $id => $row) {
                if ($row['in_period'] && $row['hours_ok'] && $row['hours'] >= 1 && $row[$field] > 0) {
                    $rates[$row['vessel_id']][$id] = $row[$field] / $row['hours'];
                }
            }
            foreach ($rates as $vesselRates) {
                // Nilai tengah pada skala liter, supaya kapal yang hampir selalu menulis m³ (MEN) tetap punya patokan.
                $litres = [];
                foreach ($vesselRates as $id => $rate) {
                    if ($rows[$id]['hours'] >= $minHours && $rows[$id]['hours'] <= $maxHours) {
                        $litres[] = $rate < $ceiling ? $rate * 1000 : $rate;
                    }
                }
                if (count($litres) < self::FUEL_RATE_SAMPLE) {
                    continue;
                }
                $median = $this->median($litres);
                foreach ($vesselRates as $id => $rate) {
                    if ($rate >= $ceiling || $rate * 1000 < $low * $median || $rate * 1000 > $high * $median) {
                        continue;
                    }
                    $written = $rows[$id][$field];
                    foreach ([$field, 'fuel_'.$fuel, 'fuel', 'me_fuel'] as $key) {
                        $rows[$id][$key] = $rows[$id][$key] === null ? null : $rows[$id][$key] + $written * 999;
                    }
                    $this->finding($findings, $rows, 'bbm_satuan', [$id],
                        ['field' => 'me_'.$fuel, 'written' => $written, 'litres' => $written * 1000, 'median' => round($median, 1)],
                        'BBM mesin utama '.strtoupper($fuel).' tertulis '.rtrim(rtrim($this->num($written, 3), '0'), ',').', jadi dibaca '
                        .$this->num($written * 1000, 0).' L (m³ atau titik ribuan), sesuai kebiasaan kapal ini '.$this->num($median, 0).' L/jam.');
                }
            }
        }
    }

    private function median(array $values): float
    {
        $values = array_values($values);
        sort($values);
        $count = count($values);

        return $count % 2 ? $values[intdiv($count, 2)] : ($values[$count / 2 - 1] + $values[$count / 2]) / 2;
    }

    /** BBM M/E per jam dibanding nilai tengah kapal itu sendiri pada periode: jauh di atas, atau jauh di bawah padahal lajunya biasa. */
    private function unusualFuel(array &$rows, array &$findings): void
    {
        [$minHours, $maxHours] = self::FUEL_RATE_HOURS;
        $rates = [];
        $checked = [];
        foreach ($rows as $row) {
            if ($row['in_period'] && $row['hours_ok'] && $row['hours'] >= 1 && $row['me_fuel'] > 0) {
                $checked[$row['vessel_id']][$row['id']] = $row['me_fuel'] / $row['hours'];
                if ($row['hours'] >= $minHours && $row['hours'] <= $maxHours) {
                    $rates[$row['vessel_id']][$row['id']] = $row['me_fuel'] / $row['hours'];
                }
            }
        }
        foreach ($rates as $vesselId => $vesselRates) {
            $sample = count($vesselRates);
            if ($sample < self::FUEL_RATE_SAMPLE) {
                continue;
            }
            $median = $this->median($vesselRates);
            $speeds = array_filter(array_map(fn ($id) => $rows[$id]['speed_used'], array_keys($vesselRates)), fn ($speed) => $speed !== null);
            $usualSpeed = $speeds === [] ? null : $this->median($speeds);
            // Sisi rendah memeriksa semua laporan berjam sah >= 1 jam: laporan pendek yang wajar memakai BBM per jam sama atau lebih tinggi.
            foreach ($checked[$vesselId] as $id => $rate) {
                $row = $rows[$id];
                $pace = $row['speed_used'] ?? $row['derived_speed'];
                // Separuh speed biasa pun masih butuh ±1/8 BBM (hukum baling-baling), jadi BBM di bawah itu pada laju biasa bukan karena lambat.
                if ($rate * self::RULES['bbm_me_sangat_rendah']['threshold'] >= $median || $usualSpeed === null || $pace === null || $pace < $usualSpeed / 2) {
                    continue;
                }
                $this->finding($findings, $rows, 'bbm_me_sangat_rendah', [$id],
                    ['me_fuel' => $row['me_fuel'], 'hours' => $row['hours'], 'rate' => round($rate, 1), 'median' => round($median, 1),
                        'speed' => round($pace, 2), 'usual_speed' => round($usualSpeed, 2), 'sample' => $sample],
                    'BBM mesin utama '.$this->num($row['me_fuel'], $row['me_fuel'] < 100 ? 2 : 0).' L dalam '.$this->num($row['hours']).' jam ('
                    .$this->num($rate, $rate < 10 ? 1 : 0).' L/jam), '.$this->num($median / $rate, $median / $rate < 10 ? 1 : 0)
                    .' kali lebih kecil dari nilai tengah kapal ini pada periode ini ('.$this->num($median, $median < 10 ? 1 : 0).' L/jam dari '
                    .$sample.' laporan), padahal lajunya '.$this->num($pace).' knot (biasanya '.$this->num($usualSpeed).' knot). '
                    .'Bisa salah ketik digit atau satuan berbeda, misalnya m³ ditulis sebagai liter.');
            }
            foreach ($vesselRates as $id => $rate) {
                if ($rate < self::RULES['bbm_me_tidak_biasa']['threshold'] * $median) {
                    continue;
                }
                $row = $rows[$id];
                $this->finding($findings, $rows, 'bbm_me_tidak_biasa', [$id],
                    ['me_fuel' => $row['me_fuel'], 'hours' => $row['hours'], 'rate' => round($rate, 1), 'median' => round($median, 1),
                        'ratio' => round($rate / $median, 1), 'sample' => $sample],
                    'BBM mesin utama '.$this->num($row['me_fuel'], 0).' L dalam '.$this->num($row['hours']).' jam ('.$this->num($rate, $rate < 10 ? 1 : 0)
                    .' L/jam), '.$this->num($rate / $median).' kali nilai tengah kapal ini pada periode ini ('.$this->num($median, $median < 10 ? 1 : 0)
                    .' L/jam dari '.$sample.' laporan). Bisa salah ketik digit atau satuan berbeda.');
            }
        }
    }

    /**
     * HSD di luar mesin utama per laporan dibanding persentil 95 kapal itu sendiri. Persentil, bukan nilai tengah, karena HSD mesin bantu
     * banyak kapal memang besar di hari berangkat dan nol di hari berlayar penuh.
     */
    private function unusualHsd(array &$rows, array &$findings): void
    {
        $byVessel = [];
        foreach ($rows as $id => $row) {
            if ($row['in_period'] && $row['fuel_ok']) {
                $byVessel[$row['vessel_id']][$id] = $row['fuel_hsd'] - $row['fuel_me_hsd'];
            }
        }
        foreach ($byVessel as $hsd) {
            if (count($hsd) < self::HSD_SAMPLE) {
                continue;
            }
            $sorted = array_values($hsd);
            sort($sorted);
            $position = (count($sorted) - 1) * 0.95;
            $lower = (int) floor($position);
            $p95 = $sorted[$lower] + ($position - $lower) * (($sorted[$lower + 1] ?? $sorted[$lower]) - $sorted[$lower]);
            foreach ($hsd as $id => $value) {
                if ($p95 <= 0 || $value <= self::RULES['hsd_tidak_biasa']['threshold'] * $p95) {
                    continue;
                }
                $this->finding($findings, $rows, 'hsd_tidak_biasa', [$id],
                    ['hsd' => $value, 'p95' => round($p95, 1), 'ratio' => round($value / $p95, 1), 'sample' => count($hsd)],
                    'HSD di luar mesin utama '.$this->num($value, 0).' L, '.$this->num($value / $p95).' kali batas yang tidak dilewati 95% laporan kapal ini '
                    .'pada periode ini ('.$this->num($p95, 0).' L dari '.count($hsd).' laporan). Bisa salah ketik digit.');
            }
        }
    }

    /**
     * Jumlah reefer satu laporan dibanding jumlah terbanyak di semua laporan lain kapal itu dalam periode. Muatan nyata muncul di beberapa
     * laporan berurutan, jadi angka yang hanya sekali dan jauh di atas yang lain (pola PAH 166, laporan lain paling banyak 4) dianggap salah ketik.
     */
    private function unusualReefers(array &$rows, array &$findings): void
    {
        $byVessel = [];
        foreach ($rows as $id => $row) {
            if ($row['in_period']) {
                $byVessel[$row['vessel_id']][$id] = $row['reefers'];
            }
        }
        foreach ($byVessel as $reefers) {
            if (count($reefers) < self::HSD_SAMPLE) {
                continue;
            }
            arsort($reefers);
            [$topId, $second] = [array_key_first($reefers), array_values($reefers)[1]];
            $top = $reefers[$topId];
            if ($top <= self::RULES['reefer_tidak_biasa']['threshold'] * $second || $top - $second < 15) {
                continue;
            }
            $this->finding($findings, $rows, 'reefer_tidak_biasa', [$topId], ['reefers' => $top, 'others_max' => $second, 'sample' => count($reefers)],
                'Jumlah reefer '.$top.', padahal '.(count($reefers) - 1).' laporan lain kapal ini pada periode ini paling banyak '.$second.' reefer. Bisa salah ketik.');
        }
    }

    /**
     * HSD A/E yang tertulis sangat kecil (lebih dari 0, di bawah 5 L) tanpa MFO A/E, pada kapal yang A/E-nya biasa memakai sedikitnya 20 L HSD
     * per jam: hampir pasti salah ketik (misalnya m³). Patokannya nilai tengah HSD A/E per jam pada laporan berlayar 20–25 jam dalam periode.
     */
    private function lowAuxiliaryHsd(array &$rows, array &$findings): void
    {
        [$ceiling, $usualMin, $sample] = [self::RULES['hsd_ae_kecil']['threshold'], 20, 10];
        $usual = [];
        foreach ($rows as $row) {
            // Patokan dari hari A/E memakai HSD: laporan berlayar 20–25 jam ber-HSD A/E, tanpa MFO A/E.
            if ($row['in_period'] && $row['fuel_ok'] && $row['hours_ok'] && $row['hours'] >= 20 && $row['hours'] <= 25 && $row['fuel_ae_hsd'] > 0
                && $row['fuel_ae_mfo'] < $ceiling) {
                $usual[$row['vessel_id']][] = $row['fuel_ae_hsd'] / $row['hours'];
            }
        }
        foreach ($rows as $id => $row) {
            $rates = $usual[$row['vessel_id']] ?? [];
            if (count($rates) < $sample || ! $row['in_period'] || ! $row['fuel_ok'] || ! $row['hours_ok'] || $row['hours'] < 1
                || $row['fuel_ae_hsd'] <= 0 || $row['fuel_ae_hsd'] >= $ceiling || $row['fuel_ae_mfo'] >= $ceiling) {
                continue;
            }
            $perHour = $this->median($rates);
            if ($perHour < $usualMin) {
                continue;
            }
            $this->finding($findings, $rows, 'hsd_ae_kecil', [$id],
                ['ae_hsd' => $row['fuel_ae_hsd'], 'hours' => $row['hours'], 'usual_per_hour' => round($perHour, 1), 'sample' => count($rates)],
                'HSD A/E tertulis '.$this->num($row['fuel_ae_hsd'], 2).' L dalam '.$this->num($row['hours']).' jam tanpa MFO A/E, padahal A/E kapal ini biasanya '
                .'memakai '.$this->num($perHour, 0).' L HSD per jam (nilai tengah '.count($rates).' laporan berlayar 20–25 jam tanpa MFO A/E). Kemungkinan salah ketik, misalnya m³.');
        }
    }

    /**
     * Satu ujung rute berganti nama, tetapi sisa jarak turun sebesar jarak hari itu (harian, atau selisih jarak bila kumulatif).
     *
     * @return array{drop: float, distance: float}|null
     */
    private function renamedLeg(array $before, array $after): ?array
    {
        if (in_array('', [$before['departure'], $before['destination'], $after['departure'], $after['destination']], true)
            || ($before['departure'] === $after['departure']) === ($before['destination'] === $after['destination'])
            || ! ($before['distance_to_go'] > 0 && $after['distance_to_go'] > 0) || $after['nm'] === null) {
            return null;
        }
        $drop = $before['distance_to_go'] - $after['distance_to_go'];
        [$tolerance, $share] = self::RULES['nama_rute_berubah']['threshold'];
        foreach ([$after['nm'], $before['nm'] === null ? null : $after['nm'] - $before['nm']] as $distance) {
            if ($drop > 0 && $distance > 0 && abs($drop - $distance) <= max($tolerance, $share * $distance) + self::EPSILON) {
                return ['drop' => $drop, 'distance' => $distance];
            }
        }

        return null;
    }

    /** Dua laporan berurutan dalam satu pelayaran berpola kumulatif bila jamnya naik sekitar sehari dan jaraknya ikut naik. */
    private function cumulativeStep(array $before, array $after): bool
    {
        if ($before['departure'] === '' || $before['destination'] === ''
            || Carbon::parse($before['date'])->addDay()->toDateString() !== $after['date']
            || $before['hours'] === null || $after['hours'] === null || $before['nm'] === null || $after['nm'] === null) {
            return false;
        }
        $hours = $after['hours'] - $before['hours'];
        $nm = $after['nm'] - $before['nm'];
        $speed = $hours > 0 ? $nm / $hours : 0;
        [$min, $max] = self::RULES['dugaan_kumulatif']['threshold'];

        return $before['hours'] >= 0 && $before['nm'] >= 0 && $hours >= $min - self::EPSILON
            && $hours <= $max + self::EPSILON && $nm > 0 && $speed >= 1 - self::EPSILON && $speed <= 25 + self::EPSILON;
    }

    private function cumulativeFinding(array $ids, array &$rows, array &$findings): void
    {
        if (count($ids) < 2 || max(array_map(fn ($id) => $rows[$id]['hours'], $ids)) <= 25) {
            return;
        }
        $deltas = [];
        foreach (array_slice($ids, 1, null, true) as $index => $id) {
            $before = $rows[$ids[$index - 1]];
            $hours = $rows[$id]['hours'] - $before['hours'];
            $nm = $rows[$id]['nm'] - $before['nm'];
            $deltas[] = ['from_row_id' => $before['id'], 'to_row_id' => $id,
                'hours' => $hours, 'nm' => $nm, 'derived_speed' => $nm / $hours];
        }
        foreach ($ids as $id) {
            // Jarak kumulatif ÷ jam kumulatif tetap kecepatan rata-rata sejak berangkat, jadi speed tidak ikut ditahan.
            $speedReasons = array_values(array_diff($rows[$id]['metric_reasons']['speed'], [self::OVER_LONG]));
            $rows[$id]['metric_reasons']['speed'] = $speedReasons;
            $rows[$id]['speed_used'] = $speedReasons === [] ? $rows[$id]['speed'] : null;
        }
        // Laporan berikutnya dibaca per hari (selisih); laporan pertama tetap angkanya sendiri, sah bila tidak lebih dari 25 jam.
        $converted = array_column($deltas, 'to_row_id');
        foreach ($deltas as $delta) {
            $id = $delta['to_row_id'];
            $rows[$id] = ['hours_written' => $rows[$id]['hours'], 'nm_written' => $rows[$id]['nm'], 'hours' => $delta['hours'], 'nm' => $delta['nm'],
                'derived_speed' => $delta['derived_speed'], 'hours_ok' => true, 'distance_ok' => true] + $rows[$id];
            $rows[$id]['metric_reasons']['hours'] = $rows[$id]['metric_reasons']['distance'] = [];
        }
        // Jam lebih dari 25 pada laporan yang sudah dibaca per hari bukan temuan tersendiri.
        foreach ($findings as $key => $finding) {
            if ($finding['code'] === 'steam_time' && in_array($finding['related_row_ids'][0], $converted, true)) {
                $rows[$finding['related_row_ids'][0]]['finding_ids'] = array_values(array_diff($rows[$finding['related_row_ids'][0]]['finding_ids'], [$finding['id']]));
                unset($findings[$key]);
            }
        }
        $findings = array_values($findings);
        $limited = count($ids) === 2;
        $this->finding($findings, $rows, 'dugaan_kumulatif', $ids,
            ['support' => $limited ? 'bukti_terbatas' : 'pola_berulang', 'deltas' => $deltas],
            'Jam dan jarak terus bertambah di '.count($ids).' laporan berurutan ('
            .($limited ? 'baru dua laporan, bukti terbatas' : 'pola berulang').').');
    }

    private function normalize(array $source, Carbon $start, Carbon $end): array
    {
        $payload = is_array($source['raw_payload'] ?? null) ? $source['raw_payload']
            : (json_decode((string) ($source['raw_payload'] ?? '{}'), true) ?: []);
        $hours = $this->measurement($source, $payload, 'steam_time');
        $nm = $this->measurement($source, $payload, 'steam_dist');
        $speed = $this->measurement($source, $payload, 'ship_speed');
        $meMfo = $this->measurement($source, $payload, 'me_mfo');
        $meHsd = $this->measurement($source, $payload, 'me_hsd');
        $date = substr((string) ($source['report_date'] ?? $source['date']), 0, 10);
        $departure = MaritimeNames::port($source['departure'] ?? '');
        $destination = MaritimeNames::port($source['destination'] ?? '');
        $derived = $hours > 0 && $nm !== null && $nm >= 0 ? $nm / $hours : null;
        $hoursIssue = match (true) {
            $hours === null => 'Jam kosong.',
            $hours < 0 => 'Jam negatif.',
            $hours > 25 => self::OVER_LONG,
            default => null,
        };
        // Jarak ÷ jam yang mustahil berarti salah satu dari keduanya keliru, jadi keduanya tidak dijumlahkan.
        // Jam diberi kelonggaran pembulatan supaya laporan sangat pendek (0,1 jam) tidak salah tangkap.
        $impossible = $derived !== null && $nm / ($hours + self::HOURS_ROUNDING) > self::RULES['kecepatan_di_luar_rentang']['threshold'][1]
            ? self::IMPOSSIBLE_PACE : null;
        $hoursReasons = array_filter([$hoursIssue, $impossible]);
        $distanceReasons = array_filter([$hoursIssue, $impossible, match (true) {
            $nm === null => 'Jarak kosong.',
            $nm < 0 => 'Jarak negatif.',
            $hours === 0.0 && $nm > 0 => 'Ada jarak tetapi jam layarnya 0.',
            default => null,
        }]);
        $speedReasons = array_filter([
            $hoursIssue ?? ($hours <= 0 ? 'Jam layar 0.' : ($hours < 1 ? 'Laporan kurang dari 1 jam.' : null)),
            match (true) {
                $speed === null => 'Speed kosong.',
                $speed === 0.0 && $nm === 0.0 => 'Kapal tidak bergerak (speed dan jarak 0).',
                $speed === 0.0 && $derived !== null => 'Speed tertulis 0, padahal ada jarak dan jam.',
                $speed < 1 || $speed > 25 => 'Speed di luar 1–25 knot.',
                $derived !== null && $this->speedMismatch($speed, $derived) => 'Speed tertulis tidak cocok dengan jarak ÷ jam.',
                default => null,
            },
            $nm === null || $nm < 0 ? 'Jarak kosong atau negatif, jadi tidak ada pembanding.' : null,
        ]);
        $hoursReasons = array_values($hoursReasons);
        $distanceReasons = array_values($distanceReasons);
        $speedReasons = array_values($speedReasons);
        $fuel = isset($source['fuel']) ? (float) $source['fuel'] : $this->fuel($source);
        $fuelParts = array_map(fn ($fields) => array_sum(array_map(fn ($field) => (float) ($source[$field] ?? 0), $fields)), self::FUEL_PARTS);
        $negativeFuel = array_filter(array_merge(...array_values(self::FUEL_PARTS)), fn ($field) => (float) ($source[$field] ?? 0) < 0) !== [];
        $exhRaw = self::telemetryText($source, $payload, 'exh_me_temp_unit_min_max');
        [$exhMin, $exhMax] = self::parseMinMax($exhRaw);

        return ['id' => $source['id'], 'vessel_id' => MaritimeNames::vessel($source['vessel_id']), 'date' => $date,
            'departure' => $departure, 'destination' => $destination,
            'source_departure' => $payload['departure'] ?? $source['departure'] ?? '',
            'source_destination' => $payload['destination'] ?? $source['destination'] ?? '',
            'route_key' => $departure.'|'.$destination, 'hours' => $hours, 'nm' => $nm, 'speed' => $speed,
            'derived_speed' => $derived, 'fuel' => $fuel, 'fuel_mfo' => $fuelParts['mfo'], 'fuel_hsd' => $fuelParts['hsd'],
            // Bagian mesin utama per jenis, dari kolom yang sama dengan rincian di atas, untuk simulasi kecepatan.
            'fuel_me_mfo' => (float) ($source['me_mfo'] ?? 0), 'fuel_me_hsd' => (float) ($source['me_hsd'] ?? 0),
            // Bagian mesin lain per jenis, untuk rincian MFO per 24 jam dan HSD per hari.
            'fuel_ae_mfo' => (float) ($source['ae_mfo'] ?? 0), 'fuel_boiler_mfo' => (float) ($source['boiler_mfo'] ?? 0),
            'fuel_ae_hsd' => (float) ($source['ae_hsd'] ?? 0), 'fuel_boiler_hsd' => (float) ($source['boiler_hsd'] ?? 0),
            'fuel_genset_hsd' => (float) ($source['genset_consum_hsd'] ?? 0),
            // Jumlah reefer di kapal: penggerak HSD mesin bantu, untuk analisis HSD per hari.
            'reefers' => (int) ($source['total_rf'] ?? 0),
            // Jumlah A/E yang jalan dan jam paralelnya, dari payload laporan; laporan lama tanpa payload = null.
            'ae_running' => is_numeric($payload['ae'] ?? null) ? (int) $payload['ae'] : null,
            'ae_parallel_hours' => is_numeric($payload['ae_pararel_duration'] ?? null) ? (float) $payload['ae_pararel_duration'] : null,
            // Propeller slip (%) laporan At Sea; isian non-angka seperti "NaN" atau "-¿" diabaikan (null).
            'prop_slip' => self::propSlip($source, $payload),
            // Telemetri mesin utama & turbocharger (API Ramiris report_id 16).
            'load_me_ind' => self::telemetryNumber($source, $payload, 'load_me_ind'),
            'me_tc_rpm' => self::telemetryNumber($source, $payload, 'me_tc_rpm'),
            'me_tc_no1_temp_in' => self::telemetryNumber($source, $payload, 'me_tc_no1_temp_in'),
            'me_tc_no1_temp_out' => self::telemetryNumber($source, $payload, 'me_tc_no1_temp_out'),
            'me_tc_no2_rpm' => self::telemetryNumber($source, $payload, 'me_tc_no2_rpm'),
            'me_tc_no2_temp_in' => self::telemetryNumber($source, $payload, 'me_tc_no2_temp_in'),
            'me_tc_no2_temp_out' => self::telemetryNumber($source, $payload, 'me_tc_no2_temp_out'),
            'scav_air_press' => self::telemetryNumber($source, $payload, 'scav_air_press'),
            'scav_air_temp' => self::telemetryNumber($source, $payload, 'scav_air_temp'),
            'exh_me_temp_raw' => $exhRaw,
            'exh_me_temp_min' => $exhMin,
            'exh_me_temp_max' => $exhMax,
            'sea_state' => self::telemetryText($source, $payload, 'sea_state'),
            'wind_direction' => self::telemetryText($source, $payload, 'wind_direction'),
            'force_wind_direction' => self::telemetryText($source, $payload, 'force_wind_direction'),
            'fuel_ok' => $fuel > 0 && ! $negativeFuel,
            'me_fuel' => $meMfo === null || $meHsd === null ? null : $meMfo + $meHsd,
            'distance_to_go' => $this->measurement($source, $payload, 'distance_to_go'),
            'source_id' => $payload['id'] ?? $source['source_id'] ?? null,
            'in_period' => $date >= $start->toDateString() && $date <= $end->toDateString(),
            'segment_id' => $source['id'], 'speed_used' => $speedReasons ? null : $speed,
            'hours_ok' => $hoursReasons === [], 'distance_ok' => $distanceReasons === [],
            'metric_reasons' => ['speed' => $speedReasons, 'hours' => $hoursReasons, 'distance' => $distanceReasons],
            'finding_ids' => [], 'incomplete' => false, 'usage' => '', 'context_events' => [], 'late_report' => $source['late_report'] ?? null];
    }

    private function speedMismatch(float $source, float $derived): bool
    {
        // Absorb representation error (e.g. 1.1 - 0.6), not a policy tolerance above 0.5 knot.
        return abs($source - $derived) > .5 + PHP_FLOAT_EPSILON * max(1, abs($source), abs($derived)) * 2;
    }

    /**
     * Propeller slip (%) dari laporan At Sea. Sumber API mengirim propeller_slip ("NaN"/"-¿" saat gagal hitung)
     * sambil mengisi prop_slip dengan "0"; bila propeller_slip terisi, nilainya yang dipakai agar dummy 0 tidak ikut.
     */
    private static function propSlip(array $source, array $payload): ?float
    {
        if ($payload === []) {
            return self::measurement($source, [], 'prop_slip');
        }
        $rawPropeller = $payload['propeller_slip'] ?? null;
        if ($rawPropeller !== null && trim((string) $rawPropeller) !== '') {
            return self::measurement([], $payload, 'propeller_slip');
        }
        $rawSlip = $payload['prop_slip'] ?? null;
        if ($rawSlip !== null && trim((string) $rawSlip) !== '') {
            return self::measurement([], $payload, 'prop_slip');
        }
        $column = self::measurement($source, [], 'prop_slip');

        return $column !== null && $column != 0.0 ? $column : null;
    }

    private static function measurement(array $source, array $payload, string $field): ?float
    {
        // A real source payload distinguishes an omitted field from DB defaults; legacy '{}' has no provenance.
        $value = $payload !== [] ? ($payload[$field] ?? null) : ($source[$field] ?? null);

        return self::parseNumericValue($value);
    }

    private static function telemetryNumber(array $source, array $payload, string $field): ?float
    {
        $fromPayload = $payload[$field] ?? null;
        if ($fromPayload !== null && trim((string) $fromPayload) !== '') {
            return self::parseNumericValue($fromPayload);
        }

        return self::parseNumericValue($source[$field] ?? null);
    }

    private static function telemetryText(array $source, array $payload, string $field): ?string
    {
        foreach ([$payload[$field] ?? null, $source[$field] ?? null] as $candidate) {
            if ($candidate !== null && trim((string) $candidate) !== '') {
                return trim((string) $candidate);
            }
        }

        return null;
    }

    /**
     * Parse rentang suhu gas buang M/E (format Ramiris "390/420", mendukung pemisah "/" atau "-", atau angka tunggal).
     *
     * @return array{0: ?float, 1: ?float} [min, max] dalam °C, atau [null, null] bila tidak sah
     */
    public static function parseMinMax(mixed $raw): array
    {
        if ($raw === null) {
            return [null, null];
        }
        $text = trim((string) $raw);
        if ($text === '') {
            return [null, null];
        }
        if (preg_match('/^\s*([+-]?\d+(?:[.,]\d+)?)\s*[\/\-]\s*([+-]?\d+(?:[.,]\d+)?)\s*$/', $text, $match)) {
            $first = self::parseNumericValue($match[1]);
            $second = self::parseNumericValue($match[2]);
            if ($first !== null && $second !== null && $first > 0 && $second > 0 && $first <= 1000 && $second <= 1000) {
                return [min($first, $second), max($first, $second)];
            }

            return [null, null];
        }
        $single = self::parseNumericValue($text);
        if ($single !== null && $single > 0 && $single <= 1000) {
            return [$single, $single];
        }

        return [null, null];
    }

    private static function parseNumericValue(mixed $value): ?float
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        if (! is_numeric($value)) {
            $value = trim((string) $value);
            $comma = strrpos($value, ',');
            $dot = strrpos($value, '.');
            $value = $comma !== false && ($dot === false || $comma > $dot)
                ? str_replace(',', '.', str_replace('.', '', $value)) : str_replace(',', '', $value);
        }

        return is_numeric($value) && is_finite((float) $value) ? (float) $value : null;
    }

    private function fuel(array $source): float
    {
        return array_sum(array_map(fn ($field) => (float) ($source[$field] ?? 0), array_merge(...array_values(self::FUEL_PARTS))));
    }

    private function finding(array &$findings, array &$rows, string $code, array $ids, array $evidence, string $message): void
    {
        if (! array_filter($ids, fn ($id) => $rows[$id]['in_period'])) {
            return;
        }
        $first = $rows[$ids[0]];
        $id = $code.'-'.substr(sha1(implode('|', $ids)), 0, 16);
        $findings[] = ['id' => $id, 'code' => $code, 'vessel_id' => $first['vessel_id'], 'date' => $first['date'],
            'session' => 'sea', 'related_row_ids' => $ids, 'evidence' => $evidence,
            'message' => $message, 'severity' => 'perlu_konfirmasi'];
        foreach ($ids as $rowId) {
            $rows[$rowId]['finding_ids'][] = $id;
        }
    }

    private function result(array $rows, array $findings): array
    {
        return ['rows_by_id' => $rows, 'findings' => $findings, 'summary' => $this->summarize($rows, $findings),
            'rules' => self::RULES];
    }

    private function num(float $value, int $decimals = 1): string
    {
        return number_format($value, $decimals, ',', '.');
    }

    public function summarize(array $rows, array $findings): array
    {
        $period = array_filter($rows, fn ($row) => $row['in_period']);
        $hours = array_filter($period, fn ($row) => $row['hours_ok']);
        $distance = array_filter($period, fn ($row) => $row['distance_ok']);
        $speed = array_filter($period, fn ($row) => $row['speed_used'] !== null);
        $related = array_fill_keys(array_merge([], ...array_column($findings, 'related_row_ids')), true);
        $affected = array_filter($period, fn ($row) => isset($related[$row['id']]));
        $knownHours = array_sum(array_column($hours, 'hours'));
        $knownDistance = array_sum(array_column($distance, 'nm'));
        $found = [];
        foreach ($findings as $finding) {
            $found[$finding['code']]['findings'] = ($found[$finding['code']]['findings'] ?? 0) + 1;
            foreach ($finding['related_row_ids'] as $id) {
                if (isset($period[$id])) {
                    $found[$finding['code']]['rows'][$id] = $period[$id]['vessel_id'];
                }
            }
        }
        $byCode = [];
        $vesselCodes = [];
        foreach (array_keys(self::RULES) as $code) {
            if (isset($found[$code])) {
                $vessels = array_count_values($found[$code]['rows'] ?? []);
                arsort($vessels);
                $byCode[$code] = ['findings' => $found[$code]['findings'], 'reports' => array_sum($vessels), 'vessels' => $vessels];
                foreach ($vessels as $vessel => $count) {
                    $vesselCodes[$vessel][$code] = $count;
                }
            }
        }
        $scanned = array_count_values(array_column($period, 'vessel_id'));
        $flagged = array_count_values(array_column($affected, 'vessel_id'));
        arsort($flagged);
        $byVessel = [];
        foreach ($flagged as $vessel => $count) {
            $byVessel[$vessel] = ['reports' => $scanned[$vessel], 'flagged' => $count, 'codes' => $vesselCodes[$vessel] ?? []];
        }

        return ['rows_scanned' => count($period), 'rows_with_finding' => count($affected),
            'total_findings' => count($findings), 'vessels_affected' => count(array_unique(array_column($affected, 'vessel_id'))),
            'speed_used' => count($speed), 'speed_held' => count($period) - count($speed),
            'counts' => array_count_values(array_column($findings, 'code')),
            'by_code' => $byCode, 'by_vessel' => $byVessel,
            'hours_known' => (float) $knownHours, 'hours_total' => count($period) && count($hours) === count($period) ? (float) $knownHours : null,
            'hours_used_rows' => count($hours), 'distance_known' => (float) $knownDistance,
            'distance_total' => count($period) && count($distance) === count($period) ? (float) $knownDistance : null,
            'distance_used_rows' => count($distance)];
    }
}
