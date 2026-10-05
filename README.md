# Bunker Optimization & Reduction

Laravel dashboard untuk analisis konsumsi kapal, normalisasi histori voyage, forecast durasi/konsumsi, dan rekomendasi pembelian bahan bakar.

## Menjalankan lokal

1. Salin `.env.example` menjadi `.env`, lalu isi kredensial SSO lokal.
2. Jalankan `docker compose up -d --build`.
3. Jalankan migrasi: `docker compose exec app php artisan migrate`.
4. Untuk bootstrap dari export API lokal, letakkan keempat file JSON pada root project lalu jalankan:

   ```bash
   docker compose exec app php artisan bunker:import-json
   ```

   Default: `noon12.json` (Departure), `noon13.json` (Arrival), `bunker16.json` (At Sea), `bunker14.json` (In Port).
   Bisa ditimpa satu per satu, misal `bunker:import-json --arrival=export_arrival.json`.

   Untuk export histori JSON terbaru di root:

   ```bash
   docker compose exec app php artisan bunker:import-json --noon="noon12 (1).json" --arrival="noon13 (1).json" --sea="bunker_sea (1).json" --port="bunker_port (1).json"
   docker compose exec app php artisan bunker:rebuild-pairing
   ```

   JSON, `.env`, dan `AGENT.md` sengaja tidak dilacak Git. Impor Excel sudah dihapus: format tanggal pada file Excel
   berubah (ada sel serial numerik dan sel teks dalam satu kolom) dan tidak cocok dengan format API.

5. Migrasi. Database aplikasi dan database pengujian terpisah, jadi keduanya harus dimigrasikan:

   ```bash
   docker compose exec app php artisan migrate
   docker compose exec -e DB_DATABASE=bunker_test app php artisan migrate
   ```

   Database pengujian `bunker_test` dibuat sekali dengan hak akses dari akun root MySQL.

6. Jalankan pengujian (semua di dalam container, tidak menyentuh database aplikasi):

   ```bash
   docker compose exec app php artisan test
   ```

   Setelah menambah migrasi baru, migrasikan `bunker_test` lebih dulu. Kalau tidak, pengujian gagal
   dengan pesan "Unknown column" yang menyesatkan.

7. Latih model:

   ```bash
   docker compose exec forecast python -c "import urllib.request; urllib.request.urlopen(urllib.request.Request('http://localhost:8000/train', method='POST')).read()"
   ```

Aplikasi tersedia di `http://localhost:8080`. MySQL (`reducebunker_db`) dan CatBoost (`reducebunker_forecast`) berada dalam stack Docker Bunker yang sama. Data dan model disimpan di named volume.

## Alur data

- Arrival (`report_id=13`) dan Departure (`report_id=12`) dipasangkan secara kronologis per kapal terhadap seluruh histori tersimpan. Satu Departure tidak boleh dipakai dua Arrival, termasuk ketika diambil dalam batch berbeda. Selang waktu hanya kandidat, bukan bukti voyage sama; laporan yang hilang/rute berbeda masih perlu ditinjau. Departure terlambat/revisi memperbarui payload, konsumsi, dan speed voyage tanpa harus mengambil ulang Arrival.
- Snapshot harian hanya satu per kapal/tanggal/sesi. Record ganda **tidak dijumlahkan**, termasuk RPM/load/jam/BBM. Untuk versi berbeda dipakai submit terbaru sementara, semua versi batch dipertahankan di payload, dan konflik ditandai pada analisis. Asumsi dan pertanyaan mentor tercatat di `MARITIME_FORECAST_AUDIT.md`.
- Parser JSON mempertahankan offset waktu lalu menyimpan jam lokal Jakarta. Tanggal tanpa jam stabil pada tengah malam **secara teknis**, tetapi ditandai bukan waktu kejadian terukur dan tidak dipakai membuat speed/durasi perjalanan. Tanggal kalender mustahil dihitung sebagai skipped, bukan digeser diam-diam. Respons error tanpa `data` array bukan sinkron kosong yang sukses.
- File harian mengutamakan `report_date`/`reportdate` jika ada. Bila hanya ada `tanggal` submit, tanggal Jakarta adalah asumsi sementara, bukan tanggal periode yang sudah dikonfirmasi. Jangan impor ulang histori lama secara massal sebelum memeriksa perubahan hari UTC/LT; audit `--dates` menunjukkan dampaknya. Jalur API menggunakan tanggal periode yang diminta endpoint.
- In Port (`report_id=14`) dan At Sea (`report_id=16`) disinkronkan setiap hari pukul 15:10 WIB, setelah batas revisi 15:00.
- Tampilan memakai istilah **perjalanan antarpelabuhan**, bukan `leg`: Surabaya → Makassar → Timika berisi dua perjalanan. Rangkaian yang pelabuhannya tersambung dengan jeda ≤72 jam digabung sebagai **rangkaian perjalanan (perkiraan)**; ini belum tentu sama dengan nomor voyage resmi. Nama teknis internal dipertahankan agar integrasi tidak berubah.
- Ringkasan memilih perjalanan berdasarkan tanggal Arrival dan menghitung seluruh perjalanan, walaupun Departure sebelum awal filter. Ini konsumsi perjalanan yang selesai pada periode, bukan konsumsi yang dialokasikan per hari kalender. Ketiga ringkasan memakai kebijakan kelayakan dan dasar kecepatan yang sama.
- Indeks daya memakai `vc_main_power`, dengan asumsi kW: L/(NM·MW), bukan ukuran efisiensi yang telah mengontrol rute, muatan, dan cuaca. L/NM mentah dan indeks ini tetap perlu konteks kapal sebelum dibandingkan.
- Panel "Keyakinan data" melaporkan berapa persen laporan yang dipakai dan alasannya. Setiap baris dihitung satu alasan, sehingga jumlah alasan selalu sama dengan jumlah baris.
- Dokumen harian 14 dan 16 diperiksa terpisah. Konflik versi disajikan untuk verifikasi; batas jam laporan dan selisih speed hanya indikasi dengan asumsi periode yang dinyatakan. Speed nol, MFO nol, slip negatif, dan catatan kru biasa tidak otomatis menjadi anomali.
- Rekonsiliasi hanya memberi nilai "selaras" bila cakupan laporan harian voyage itu penuh. Cakupan sebagian menghasilkan "data harian tidak lengkap", bukan "selaras".
- `fields_reported` pada `vessel_consumption_daily` menghitung berapa field numerik yang benar-benar dikirim API, sehingga kelengkapan total dapat diperiksa tanpa mengubah nilai yang sudah dipakai fitur lain.
- Speed ringkasan memakai jam layar dilaporkan jika memenuhi batas tinjauan sementara; selain itu memakai durasi kalender dengan label fallback. `ship_speed` harian tetap merupakan field sumber, bukan hasil hitung. Laporan yang tidak memenuhi aturan ringkasan tetap disimpan jika identitasnya terbaca.
- Payload sumber disimpan sebagai JSON agar field EAV yang belum dipetakan tidak hilang.
- Forecast perjalanan memakai median durasi per NM kapal-rute dan CatBoost MAE untuk MFO/HSD; rentang P10/P90 dikalibrasi dari residual historis. Forecast At Sea memakai CatBoost terpisah untuk MFO/HSD. Pembagian waktu sekitar 60% belajar / 20% kalibrasi / 20% validasi berdasarkan tanggal, bukan pengacakan row.
- Artefak model telah dilatih ulang dari database JSON pada 28 September 2026. Error BBM per perjalanan masih tinggi; hasil adalah estimasi eksplorasi, **belum layak untuk keputusan pembelian otomatis**. `purchase_ready` tetap tunduk pada batas akurasi, coverage, sampel, dan ROB; P90 bukan jaminan kebutuhan maksimum. Nilai nol ikut dilaporkan pada metrik harian seluruh sampel.

Pemeriksaan yang dapat diulang:

```bash
docker compose exec -T app php scripts/audit_maritime_json.php --dates
docker compose exec -T app php scripts/audit_maritime_json.php --coverage
docker compose exec -T app php scripts/audit_maritime_runtime.php --profile
docker compose exec -T forecast python audit_runtime.py --baseline --predict
docker compose exec -T forecast python -m unittest test_voyage test_daily
```

`BUNKER_API_BASE_URL` mengatur host API laporan dan `FORECAST_URL` mengatur alamat service model. API internal hanya dapat disinkronkan ketika host menjalankan Docker di jaringan perusahaan.

## Pembaruan analisis maritim — 29 September 2026

Pengambilan manual lewat web sekarang memakai antrean database khusus `maritime`. POST kembali segera; progres/hitung hasil tersimpan dan dapat dibuka lagi. Admin memilih periode, lalu satu tombol **Perbarui Semua Data** (maksimal 30 hari inklusif). Worker wajib berjalan; API tetap membutuhkan Wi-Fi perusahaan. Fitur ini tidak mengubah SSO atau antrean fitur lain.

```bash
docker compose build app scheduler maritime-worker
docker compose exec -T app php artisan migrate --force
docker compose up -d app scheduler maritime-worker nginx forecast
docker compose logs --tail 30 maritime-worker
```

Ringkasan menambahkan rata-rata jarak per perjalanan. Tekan kartu untuk membuka dialog statistik/sumber lengkap: histogram, mean/median, P10–P90, IQR, SD, CV, dan pembanding kapal-rute yang sama dengan cakupan sampel. Semua baris tersedia lewat pagination; tabel 50 terbaru yang redundan sudah diganti dialog ini. Statistik bersifat deskriptif, bukan diagnosis atau jaminan pembelian.

Alias salah eja disatukan secara eksplisit; payload JSON asli dipertahankan. **Periksa nama pelabuhan** menyediakan saran typo baru untuk dikonfirmasi admin, bukan merge fuzzy otomatis. Benturan identitas membatalkan perubahan. Setelah alias tambahan diterapkan, latih ulang model pada Forecast. Nama kapal tetap berdasarkan ID master; kapal/anchorage/terminal berbeda tidak digabung dari kemiripan nama saja.

Rumus, asumsi, pembatasan, hasil pengukuran terbaru, dan pertanyaan mentor dicatat di [MARITIME_FORECAST_AUDIT.md](MARITIME_FORECAST_AUDIT.md). Artefak forecast dilatih ulang pada 29 September, tetapi error BBM tetap tinggi dan pembelian otomatis tetap ditahan. Pengambilan API nyata perlu diuji dari jaringan perusahaan.

## SSO

OAuth client dibuat melalui SSO dan kredensialnya hanya disimpan di `.env`; tidak ada client ID/secret hardcoded atau bypass login. URL portal aplikasi diarahkan ke `/auth/sso` agar satu klik langsung memulai authorization flow. Role aplikasi tetap dikelola lokal sehingga perubahan model role di project lain tidak memengaruhi Bunker.
