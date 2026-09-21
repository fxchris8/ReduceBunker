# Dashboard Konsumsi Bulanan

Dokumen ini menjelaskan sinkronisasi data dan penggunaan dashboard konsumsi bulanan.

## Ringkasan

Data konsumsi dari API bunker disimpan sebagai snapshot harian pada tabel:

```text
vessel_consumption_daily
```

Setiap snapshot menyimpan data berdasarkan:

- tanggal laporan;
- Vessel ID;
- tipe sesi: `port` (report ID `14`) atau `sea` (report ID `16`).

Dashboard menggabungkan data `port` dan `sea`, lalu menjumlahkan seluruh snapshot dalam bulan yang dipilih untuk setiap kapal.

## Kolom konsumsi

Tabel dashboard menampilkan total bulanan per Vessel ID untuk:

- ME MFO
- ME HSD
- AE MFO
- AE HSD
- Boiler HSD
- Boiler MFO
- Genset Consumption

## Deployment / Menjalankan dengan Docker

Untuk mem-build ulang image dan menjalankan seluruh container (`app`, `scheduler`, `nginx`) di background:

```sh
docker compose up -d --build
```

## Instalasi database

Jalankan migration untuk membuat tabel snapshot:

```sh
# Di dalam container Docker
docker exec -it reducebunker_app php artisan migrate --force

# Atau jika di lingkungan lokal tanpa Docker
php artisan migrate
```

## Sinkronisasi manual

Ambil data API dan simpan snapshot untuk tanggal hari ini:

```sh
# Jika di dalam container Docker
docker exec -it reducebunker_app php artisan bunker:sync-daily

# Atau jika di lingkungan lokal tanpa Docker
php artisan bunker:sync-daily
```

Untuk mengambil ulang data pada tanggal tertentu:

```sh
docker exec -it reducebunker_app php artisan bunker:sync-daily --date=2026-09-04
```

Untuk mengambil seluruh data dalam satu bulan tertentu (misal: September 2026):

```sh
docker exec -it reducebunker_app php artisan bunker:sync-daily --month=2026-09
```

> **Catatan `--month`:** Opsi ini akan melakukan iterasi sinkronisasi harian secara berurutan mulai dari tanggal 1 hingga akhir bulan yang ditentukan (misalnya `2026-09-01` sampai `2026-09-30`).

Command memakai timezone `Asia/Jakarta`. Data untuk report ID `14` dan `16` akan diambil lalu disimpan dengan `upsert`, sehingga menjalankan ulang command untuk tanggal yang sama akan memperbarui snapshot tanpa membuat duplikasi.

## Scheduler otomatis pukul 15.00 WIB

Jadwal Laravel telah didefinisikan di `app/Console/Kernel.php` untuk menjalankan sinkronisasi setiap hari pukul **15.00 WIB**:

```text
php artisan bunker:sync-daily
```

### 1. Di lingkungan Docker (Rekomendasi / Server)

Scheduler dijalankan otomatis oleh container khusus **`reducebunker_scheduler`** yang didefinisikan pada `docker-compose.yml`:

- **Perintah kerja**: Menjalankan `php artisan schedule:work` yang memantau dan mengeksekusi jadwal setiap menit secara foreground.

#### Perintah manajemen Docker Scheduler:

1. **Menjalankan / memastikan container scheduler aktif:**
   ```sh
   docker compose up -d scheduler
   ```

2. **Melihat log eksekusi scheduler secara realtime:**
   ```sh
   docker logs -f reducebunker_scheduler
   ```

3. **Restart scheduler (misalnya setelah ada perubahan kode):**
   ```sh
   docker compose restart scheduler
   ```

4. **Memastikan izin folder storage/cache:**
   Pastikan folder `storage` dan `bootstrap/cache` dapat ditulis oleh `www-data`:
   ```sh
   chmod -R 775 storage bootstrap/cache
   ```

### 2. Pengaturan Non-Docker (Alternatif)

Jika aplikasi dijalankan tanpa Docker (bare-metal), scheduler memerlukan pemanggilan setiap menit via sistem operasi:

#### Linux server (cron)
Tambahkan cron job dengan `crontab -e`:
```cron
* * * * * cd /path/to/ReduceBunker && php artisan schedule:run >> /dev/null 2>&1
```

#### Windows server (Task Scheduler)
Buat task yang berjalan setiap satu menit dengan program PHP dan argument:
```text
C:\path\to\php.exe C:\path\to\ReduceBunker\artisan schedule:run
```
Atur **Start in** ke direktori project: `C:\path\to\ReduceBunker`

## Memeriksa jadwal scheduler

Tampilkan seluruh daftar jadwal Laravel:

```sh
# Via Docker
docker exec -it reducebunker_app php artisan schedule:list

# Tanpa Docker
php artisan schedule:list
```

Harus terlihat task `php artisan bunker:sync-daily` dengan jadwal `15:00:00 Asia/Jakarta`.

Untuk menguji eksekusi manual scheduler yang sedang jatuh tempo:

```sh
docker exec -it reducebunker_app php artisan schedule:run
```

## Troubleshooting

### API timeout atau tidak dapat diakses

Jika command menampilkan error seperti berikut:

```text
cURL error 28: Failed to connect to nanika.spil.co.id port 3021
```

Periksa:

1. server dapat menjangkau `http://nanika.spil.co.id:3021`;
2. firewall, VPN, DNS, atau jaringan internal yang diperlukan sudah tersedia;
3. API bunker sedang aktif.

Jika koneksi API gagal, command berhenti dan tidak menandai sinkronisasi sebagai berhasil.

### Dashboard tidak menampilkan data

1. Pastikan migration telah dijalankan.
2. Jalankan sinkronisasi manual untuk satu tanggal.
3. Pastikan API mengembalikan data pada tanggal tersebut.
4. Buka dashboard dan pilih bulan yang sesuai dengan tanggal snapshot.
