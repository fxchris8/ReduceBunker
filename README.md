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

   JSON, `.env`, dan `AGENT.md` sengaja tidak dilacak Git. Impor Excel sudah dihapus: format tanggal pada file Excel
   berubah (ada sel serial numerik dan sel teks dalam satu kolom) dan tidak cocok dengan format API.

5. Latih model:

   ```bash
   docker compose exec forecast python -c "import urllib.request; urllib.request.urlopen(urllib.request.Request('http://localhost:8000/train', method='POST')).read()"
   ```

Aplikasi tersedia di `http://localhost:8080`. MySQL (`reducebunker_db`) dan CatBoost (`reducebunker_forecast`) berada dalam stack Docker Bunker yang sama. Data dan model disimpan di named volume.

## Alur data

- Arrival (`report_id=13`) dan Departure (`report_id=12`) dipasangkan berdasarkan kapal, tujuan, dan kecocokan waktu. Pasangan hanya diterima jika durasi kalender masuk akal terhadap `DURATION AT SEA (HOURS)` yang dilaporkan kapal; tanpa itu, jendela lebar membuat keberangkatan 25 hari lalu terpasang dan kecepatan turunan meledak jadi 0,3 atau 200 knot. Kecepatan dihitung dari jam berlayar, bukan jam kalender.
- In Port (`report_id=14`) dan At Sea (`report_id=16`) disinkronkan setiap hari pukul 15:10 WIB, setelah batas revisi 15:00.
- API hanya memberi satu laporan per leg. Leg-leg berurutan yang berangkat dari pelabuhan yang sama dengan tujuan leg sebelumnya (jeda ≤ 72 jam) digabung jadi satu `trip`; tanpa ini "jumlah perjalanan" sebenarnya jumlah leg.
- Perbandingan lintas kapal dinormalkan terhadap `vc_main_power` (L/NM per kW). L/NM mentah naik seiring ukuran kapal, jadi "di atas rata-rata armada" tanpa normalisasi hanya mengukur ukuran kapal.
- Panel "Keyakinan data" melaporkan berapa persen laporan yang dipakai dan alasannya. Angka yang tidak lolos validasi sengaja dibuang, bukan dirapikan.
- Payload sumber disimpan sebagai JSON agar field EAV yang belum dipetakan tidak hilang.
- Model CatBoost MultiQuantile menghasilkan P10/P50/P90 untuk durasi, MFO, dan HSD. Rekomendasi pembelian menggunakan P90 dikurangi ROB agar lebih tahan terhadap outlier dan risiko kekurangan.
- Validasi model memakai pemisahan waktu 80/20 dan membandingkan MAE P50 dengan rata-rata historis kapal-rute.

`BUNKER_API_BASE_URL` mengatur host API laporan dan `FORECAST_URL` mengatur alamat service model. API internal hanya dapat disinkronkan ketika host menjalankan Docker di jaringan perusahaan.

## SSO

OAuth client dibuat melalui SSO dan kredensialnya hanya disimpan di `.env`; tidak ada client ID/secret hardcoded atau bypass login. URL portal aplikasi diarahkan ke `/auth/sso` agar satu klik langsung memulai authorization flow. Role aplikasi tetap dikelola lokal sehingga perubahan model role di project lain tidak memengaruhi Bunker.
