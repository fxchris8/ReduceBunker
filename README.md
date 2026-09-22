# Bunker Optimization & Reduction

Laravel dashboard untuk analisis konsumsi kapal, normalisasi histori voyage, forecast durasi/konsumsi, dan rekomendasi pembelian bahan bakar.

## Menjalankan lokal

1. Salin `.env.example` menjadi `.env`, lalu isi kredensial SSO lokal.
2. Jalankan `docker compose up -d --build`.
3. Jalankan migrasi: `docker compose exec app php artisan migrate`.
4. Untuk bootstrap dari contoh Excel lokal, letakkan ketiga file pada root project lalu jalankan:

   ```bash
   docker compose exec app php artisan bunker:import-excel
   ```

   File Excel, `.env`, dan `AGENT.md` sengaja tidak dilacak Git.

5. Latih model:

   ```bash
   docker compose exec forecast python -c "import urllib.request; urllib.request.urlopen(urllib.request.Request('http://localhost:8000/train', method='POST')).read()"
   ```

Aplikasi tersedia di `http://localhost:8080`. MySQL (`reducebunker_db`) dan CatBoost (`reducebunker_forecast`) berada dalam stack Docker Bunker yang sama. Data dan model disimpan di named volume.

## Alur data

- Arrival (`report_id=13`) dan Departure (`report_id=12`) dipasangkan berdasarkan kapal, tujuan, serta waktu keberangkatan sebelum kedatangan. Durasi dihitung dari `FULL AWAY` sampai `ARRIVAL DATE`; nilai durasi mentah tidak dipakai sebagai sumber kebenaran.
- In Port (`report_id=14`) dan At Sea (`report_id=16`) disinkronkan setiap hari pukul 15:10 WIB, setelah batas revisi 15:00.
- Payload sumber disimpan sebagai JSON agar field EAV yang belum dipetakan tidak hilang.
- Model CatBoost MultiQuantile menghasilkan P10/P50/P90 untuk durasi, MFO, dan HSD. Rekomendasi pembelian menggunakan P90 dikurangi ROB agar lebih tahan terhadap outlier dan risiko kekurangan.
- Validasi model memakai pemisahan waktu 80/20 dan membandingkan MAE P50 dengan rata-rata historis kapal-rute.

`BUNKER_API_BASE_URL` mengatur host API laporan dan `FORECAST_URL` mengatur alamat service model. API internal hanya dapat disinkronkan ketika host menjalankan Docker di jaringan perusahaan.

## SSO

OAuth client dibuat melalui SSO dan kredensialnya hanya disimpan di `.env`; tidak ada client ID/secret hardcoded atau bypass login. URL portal aplikasi diarahkan ke `/auth/sso` agar satu klik langsung memulai authorization flow. Role aplikasi tetap dikelola lokal sehingga perubahan model role di project lain tidak memengaruhi Bunker.
