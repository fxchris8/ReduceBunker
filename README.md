# Bunker Optimization & Reduction

Laravel dashboard untuk pemantauan dan analisis konsumsi bahan bakar armada kapal (Bunker Consumption), analisis performa laporan operasional maritim (Maritime Report Analysis), pemodelan & analisis baseline konsumsi, komparasi efisiensi kapal sejenis (Sister Ship Analytics), perencanaan pengisian bahan bakar (Refueling Planning), dan monitoring Purchase Order (PO) BBM.

---

## Daftar Fitur Aplikasi

### 1. Dashboard Konsumsi Bulanan & Analisis Sister Ship (`/`)
- **Ringkasan Bulanan (Monthly Summary)**: Rekapitulasi agregasi konsumsi bahan bakar per kapal untuk setiap bulan yang dipilih. Mencakup:
  - Main Engine (ME): MFO & HSD
  - Auxiliary Engine (AE): MFO & HSD
  - Boiler: MFO & HSD
  - Genset Consumption: HSD
  - Total MFO & Total HSD
- **Analisis Sister Ship (Sister Ship Analytics)**: Pengelompokan kapal berdasarkan tipe kelas serupa (`VesselSisterType`). Menyajikan metrik komparasi konsumsi antar kapal dalam satu kelompok, selisih varians, rata-rata konsumsi kelompok, serta distribusi efisiensi.
- **Detail Harian (Daily Detail Modal)**: Pemeriksaan mendalam log harian kapal (gabungan laporan *In Port* dan *At Sea*), mencakup jam berlayar/sandar, aktivitas deck/engine, ROB BBM, kecepatan (*speed*), *slip*, *crane duration*, *load* generator, dan jam paralel AE.
- **Koreksi Data Harian**: Fitur bagi admin untuk memperbarui atau mengoreksi data snapshot harian secara inline.
- **Sinkronisasi Per Tanggal**: Sinkronisasi data API untuk satu tanggal tertentu langsung melalui dashboard.
- **Ekspor Data**: Ekspor rekapitulasi bulanan dan rincian detail harian ke format CSV/Excel.

### 2. Analisis Laporan Maritim (Maritime Report Analysis) (`/report-analysis`)
- **Pelayaran Antarpelabuhan (Passages & Trips)**: Memasangkan laporan keberangkatan (*Departure*, report ID 12) dan kedatangan (*Arrival*, report ID 13) secara kronologis untuk membentuk riwayat perjalanan antarpelabuhan. Mengelompokkan rangkaian pelayaran yang pelabuhannya tersambung dengan jeda $\le 72$ jam sebagai satu kesatuan rute (*trip*).
- **Metrik Efisiensi & Kinerja**: Perhitungan konsumsi per mil laut (L/NM), *Main Engine Power Index* L/(NM·MW), rasio kecepatan terhadap konsumsi (*speed vs fuel rate*), dan *slip* baling-baling.
- **Panel Keyakinan Data (Data Confidence)**: Transparansi audit yang menampilkan persentase laporan yang digunakan vs dikecualikan (*skipped*) beserta alasan teknisnya.
- **Pemeriksaan Data & Deteksi Anomali (`/report-analysis/checks`)**: Rekonsiliasi konsistensi antara data voyage dengan laporan harian, deteksi anomali (misal: *slip* negatif, *speed* nol, konsumsi nol saat berlayar, atau jeda waktu laporan). Dilengkapi fitur ekspor temuan anomali ke Excel/CSV.
- **Penelusuran Data Sumber (Source Data - `/report-analysis/data`)**: Akses langsung ke data mentah 4 jenis dokumen API (12, 13, 14, 16) dengan indikator kelengkapan field (`fields_reported`) dan tampilan payload JSON mentah.
- **Standardisasi Nama Pelabuhan (`/report-analysis/names`)**: Pemeriksaan dan penggabungan alias *typo* nama pelabuhan (contoh: `MAKASAR` $\rightarrow$ `MAKASSAR`) secara terverifikasi tanpa mengubah payload JSON asli.
- **Sinkronisasi Massal Latar Belakang (Worker `maritime`)**: Tombol **Perbarui Semua Data** yang memanfaatkan queue worker khusus `maritime` (`SyncMaritimeReports`) untuk menarik hingga 30 hari data secara asinkron dengan progress bar realtime.
- **Status Koneksi API (`/report-analysis/api-status`)**: Pemantauan status operasional dan latensi endpoint API Bunker (Nanika).

### 3. Baseline Management & Baseline Analysis
- **Manajemen Baseline BBM (`/fuel-baseline`)**: Master data baseline konsumsi BBM per kapal (`FuelBaseline`) untuk ME statis, AE statis, maneuvering, faktor pengali kecepatan laut/pelabuhan, serta jenis bahan bakar utama (MFO/HSD).
- **Tarik Baseline dari Analisis Maritim**: Kalkulasi otomatis nilai baseline berdasarkan histori data maritim aktual (`previewMaritime` dan `pullMaritime`) dengan pengecekan batas toleransi deviasi.
- **Analisis Baseline (`/baseline-analysis`)**: Analisis kurva regresi polinomial kuadratik (*quadratic polynomial regression*) hubungan kecepatan (*speed*) vs konsumsi, kalkulasi daya mesin (kW), densitas bahan bakar, dan visualisasi grafik interaktif.

### 4. Analisis Konsumsi & Notifikasi Anomali (`/consumption-analysis`)
- Analisis perbandingan konsumsi aktual harian (*At Sea* & *In Port*) terhadap standar baseline kapal.
- Evaluasi selisih (*excess*) ME MFO, ME HSD, AE, maneuvering, genset, crane, dan reefer container.
- Pengiriman email notifikasi/alert anomali konsumsi ke penanggung jawab armada kapal (`ConsumptionAnomalyMail`).

### 5. Perencanaan Pengisian BBM (Refueling Planning) (`/refueling-planning`)
- Simulasi estimasi kebutuhan bahan bakar untuk jadwal pelayaran mendatang berbasis jadwal operasional kapal (*Daily Vessel Schedule* / DVS).
- Kalkulasi estimasi sisa BBM (*Remaining on Board* / ROB), konsumsi pelayaran, dan komparasi harga bahan bakar (MFO & HSD) di berbagai pelabuhan singgah.
- Rekomendasi kuantitas pengisian bunker dan ekspor lembar kerja perencanaan ke format Excel.

### 6. Pemantauan Purchase Order (PO) BBM (`/po`)
- Dashboard tracking status Purchase Order bahan bakar kapal (status OPEN/CLOSE, kuantitas order, sisa kuantitas penerimaan).
- Input PO baru dan pencatatan realisasi penerimaan BBM (`/po/monitoring`).
- Upload dokumen PO massal melalui file Excel/CSV.

### 7. Manajemen Sister Ship (`/vessel-sisters`)
- Pengelolaan tipe/kelas sister ship (`VesselSisterType`) untuk standardisasi armada.
- Penugasan (*assign*), pemindahan (*move*), dan pelepasan (*unassign*) kapal ke tipe sister ship tertentu.

### 8. Manajemen Pengguna & Otorisasi (`/users`)
- Pengelolaan pengguna aplikasi dan hak akses role (`admin`, `user`).
- Proteksi otorisasi gate `admin-access` untuk tindakan administratif (koreksi data harian, sinkronisasi massal, manajemen user, dan manajemen sister ship).

### 9. Single Sign-On (SSO) & Keamanan Sesi (`/login`, `/auth/sso`, `/auth/callback`)
- Integrasi otentikasi terpusat via Fleet Portal SSO (OAuth2 Authorization Code flow).
- *Dev Bypass Login* (`/auth/dev-bypass`) untuk mempermudah pengujian di lingkungan lokal tanpa ketergantungan server SSO eksternal.
- Middleware `EnsureSsoSessionIsFresh` untuk validasi keaktifan dan penyegaran token SSO secara periodik.

---

## Menjalankan Secara Lokal (Docker)

1. **Salin file environment**:
   ```bash
   cp .env.example .env
   ```
   Sesuaikan konfigurasi di `.env` (kredensial database, SSO, atau URL API Bunker). Secara default untuk docker lokal, `.env.example` telah menggunakan `COMPOSE_FILE=docker-compose.local.yml`.

2. **Build dan jalankan container**:
   ```bash
   docker compose up -d --build
   ```
   Layanan yang berjalan di stack lokal:
   - `app` (PHP-FPM Laravel)
   - `nginx` (Web Server di port `8080`)
   - `scheduler` (Laravel Scheduler worker)
   - `maritime-worker` (Background worker antrean `maritime`)
   - `db` (MySQL 8.4)

3. **Jalankan migrasi dan seeder**:
   ```bash
   docker compose exec app php artisan migrate
   docker compose exec app php artisan db:seed
   ```

4. **Bootstrap data dari file JSON export (Opsional)**:
   Jika memiliki file export JSON histori API, letakkan di root direktori lalu jalankan:
   ```bash
   docker compose exec app php artisan bunker:import-json
   docker compose exec app php artisan bunker:rebuild-pairing
   ```
   *File default: `noon12.json` (Departure), `noon13.json` (Arrival), `bunker16.json` (At Sea), `bunker14.json` (In Port).*

5. **Migrasi database pengujian & jalankan test**:
   Database aplikasi (`bunker`) dan database unit test (`bunker_test`) terpisah:
   ```bash
   docker compose exec -e DB_DATABASE=bunker_test app php artisan migrate
   docker compose exec app php artisan test
   ```

Aplikasi dapat diakses melalui browser di `http://localhost:8080`.

---

## Alur Data & Logika Maritim

- **Pemasangan Voyage**: Data kedatangan (*Arrival*, `report_id=13`) dan keberangkatan (*Departure*, `report_id=12`) dipasangkan secara kronologis per kapal terhadap seluruh histori tersimpan. Satu Departure tidak boleh dipakai oleh dua Arrival. Departure terlambat atau revisi akan memperbarui payload, konsumsi, dan kecepatan voyage tanpa perlu mengambil ulang Arrival.
- **Snapshot Harian Unik**: Snapshot harian hanya satu per kapal/tanggal/sesi (`port` atau `sea`). Record ganda **tidak dijumlahkan**; versi submit terbaru diutamakan sementara histori versi tetap tersimpan di payload, dan konflik ditandai pada analisis.
- **Format Waktu & Zona Waktu**: Parser mempertahankan offset waktu lalu menyimpannya dalam jam lokal Jakarta (`Asia/Jakarta`). Tanggal tanpa jam ditandai bukan sebagai waktu kejadian terukur.
- **Istilah Perjalanan Antarpelabuhan**: Tampilan menggunakan istilah **perjalanan antarpelabuhan** (bukan *leg*). Rangkaian pelayaran yang pelabuhannya tersambung dengan jeda waktu $\le 72$ jam digabung sebagai **rangkaian perjalanan (perkiraan)**.
- **Ringkasan Periode**: Ringkasan memilih perjalanan berdasarkan tanggal *Arrival* dan menghitung seluruh konsumsi perjalanan tersebut, meskipun *Departure* terjadi sebelum batas awal filter.
- **Metrik Indeks Daya**: Menggunakan `vc_main_power` dengan asumsi satuan kW: $L / (NM \cdot MW)$, yang perlu dibaca sesuai konteks tipe kapal.
- **Kelengkapan Dokumen**: Kolom `fields_reported` pada tabel `vessel_consumption_daily` menghitung jumlah field numerik yang valid dikirim oleh API untuk mengukur kelengkapan data tanpa merusak nilai yang tersimpan.
- **Standardisasi Ejaan**: Alias salah eja pelabuhan disatukan secara eksplisit melalui halaman *Periksa nama pelabuhan*, sementara payload JSON mentah tetap dipertahankan.

---

## Perintah CLI Artisan yang Tersedia

Aplikasi menyediakan sejumlah command artisan untuk pemeliharaan dan sinkronisasi data:

```bash
# Sinkronisasi konsumsi harian (In Port 14 & At Sea 16) dari API
php artisan bunker:sync-daily --date=2026-10-15
php artisan bunker:sync-daily --month=2026-10
php artisan bunker:sync-daily --from=2026-10-01 --to=2026-10-15

# Sinkronisasi laporan ringkasan Departure 12 & Arrival 13
php artisan bunker:sync-summary 2026-10-15
php artisan bunker:sync-summary --from=2026-10-01 --to=2026-10-15

# Impor 4 dokumen bunker API dari berkas JSON ekspor
php artisan bunker:import-json --noon=noon12.json --arrival=noon13.json --sea=bunker16.json --port=bunker14.json

# Bangun ulang pemasangan (pairing) Departure dan Arrival menjadi voyage
php artisan bunker:rebuild-pairing

# Standardisasi nama/alias pelabuhan pada database
php artisan bunker:normalize-names           # Pratinjau perubahan
php artisan bunker:normalize-names --apply   # Terapkan perubahan
```

---

## Audit & Pengujian Maritim

Skrip audit yang dapat dijalankan di dalam container:

```bash
docker compose exec -T app php scripts/audit_maritime_json.php --dates
docker compose exec -T app php scripts/audit_maritime_json.php --coverage
docker compose exec -T app php scripts/audit_maritime_runtime.php --profile
```

---

## Arsitektur Worker Background `maritime`

Pengambilan data massal dari antarmuka web (tombol **Perbarui Semua Data**) dialihkan ke antrean database khusus bernama `maritime` untuk mencegah request timeout:
- Job `App\Jobs\SyncMaritimeReports` diproses oleh container `reducebunker_maritime_worker`.
- Progres dan status eksekusi dicatat di tabel `maritime_sync_runs` dan dapat dipantau realtime melalui antarmuka web.
- Container worker dijalankan dengan:
  ```bash
  docker compose up -d maritime-worker
  ```
  dan log dapat dipantau melalui:
  ```bash
  docker compose logs -f maritime-worker
  ```

---

## Otentikasi & Single Sign-On (SSO)

- Terintegrasi dengan Portal Fleet SSO via OAuth 2.0. Kredensial client dikonfigurasikan di `.env` (`SSO_CLIENT_ID`, `SSO_CLIENT_SECRET`, `SSO_BASE_URL`, `SSO_CALLBACK_URL`).
- Alamat portal diarahkan ke `/auth/sso` untuk memulai flow otentikasi.
- Role pengguna dikelola secara independen di database aplikasi Bunker.
- **Mode Dev Bypass**: Untuk pengembangan lokal tanpa koneksi ke SSO server, aktifkan `SSO_DEV_BYPASS_ENABLED=true` di `.env` dan gunakan tombol login bypass pada halaman `/login`.
