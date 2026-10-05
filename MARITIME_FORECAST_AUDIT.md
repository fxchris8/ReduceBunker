# Audit Maritime Analysis dan Forecast Bunker

## Rata-rata jarak tiap kapal — 1 Oktober 2026

- Koreksi permintaan pengguna: angka `total jarak semua kapal ÷ jumlah kapal` (misalnya 1.712,7 NM/kapal pada gambar) menjawab **total jarak per kapal selama periode**, bukan rata-rata jarak yang ditempuh kapal itu **sekali melewati rute**. Angka tersebut dihapus dari kartu, rincian, dan tabel agar tidak disalahartikan.
- Pilihan **Per rute** kini menampilkan daftar kapal tepat di bawah kartu jarak. Untuk setiap kapal pada rute dan tanggal terpilih: `rata-rata sekali jalan = total TOTAL STEAM. DIST. Arrival kapal pada rute ini ÷ jumlah perjalanan lengkap kapal pada rute ini`. Contoh: kapal A menempuh 100 dan 200 NM → 150 NM/perjalanan; kapal B sekali 600 NM → 600 NM/perjalanan. Rata-rata seluruh tiga perjalanan tetap 300 NM/perjalanan dan tidak menggambarkan masing-masing kapal.
- Pilihan **Keseluruhan** menampilkan rumus yang sama per kapal, tetapi perjalanan dari semua rute kapal itu tercampur. Tautan ke pilihan rute disediakan agar pengguna dapat melihat angka per kapal untuk rute tertentu. Tabel BBM yang lebih lengkap tetap berada di bagian rincian bawah; tabel jarak di ringkasan hanya memuat kapal, jumlah perjalanan, total jarak, dan rata-rata sekali jalan.
- Hanya perjalanan yang lulus aturan ringkasan serta masuk filter tanggal/rute yang dihitung. Kapal tanpa perjalanan tidak diberi angka nol atau masuk daftar. Jarak tetap berasal dari `TOTAL STEAM. DIST.` Arrival; `STEAM DIST` At Sea tidak dijumlahkan lagi. Tidak ada perubahan pada laporan sumber, aturan versi, SSO, penarikan API, maupun forecast.
- Verifikasi lokal untuk gambar pengguna, rute **Surabaya → Makassar** pada periode default: 44.529,2 NM / 108 perjalanan = 412,3 NM/perjalanan gabungan; 26 kapal terlibat. Di tabel baru, kapal HAS: 4.449,9 NM / 11 perjalanan = 404,5 NM/perjalanan; HSJ: 4.114,8 / 10 = 411,5 NM/perjalanan. Halaman rute HTTP 200 menampilkan angka HAS dan tidak lagi menampilkan `NM/kapal` ataupun literal `@elseBelum`. Sebanyak 61 tes terkait / 387 assertions lulus; delapan halaman analisis/sumber berhasil dirender setelah aplikasi Docker dimuat ulang.

## Evaluasi menyeluruh: jelaskan arti angkanya, bukan mengajarkan CV — 29 September 2026

Evaluasi ini memperbaiki tahap bahasa sebelumnya: kamus statistik saja belum cukup. Tampilan utama kini menjawab pertanyaan pengguna dengan **angka pada kapal, rute, dan periode yang dipilih**, bukan contoh umum atau simbol yang harus dipelajari dulu. Lingkup tetap Analisis Maritim; formula, aturan pemilihan laporan, model Forecast, data sumber, dan SSO tidak diubah. Komponen Blade, MathPHP, dan Chart.js yang sudah ada dipakai kembali, tanpa dependency baru.

| Bagian yang dievaluasi | Perubahan / cara membaca sekarang |
|---|---|
| Tujuh kartu ringkasan | BBM per jarak diterjemahkan menjadi liter per 100 mil laut dari angka aktual; knot dijelaskan sebagai mil laut per jam; porsi waktu sebagai jam perjalanan dan jeda dari setiap 100 jam yang dapat dibandingkan. Angka tersebut tetap ringkasan masa lalu, bukan pesanan BBM atau jam mesin aktif. |
| Sebaran lima ukuran dan sembilan rincian | Nilai tengah, rentang historis dalam satuan nyata, dan jumlah perjalanan mendahului statistik. Rincian hanya membuka ukuran yang relevan; ukuran lain serta SD/CV/IQR berada pada bagian opsional. Setiap rincian memiliki penjelasan metrik, input, dan sumber yang terpisah. |
| Data sedikit / kosong / sama | Nol data tidak ditulis seolah pola normal; satu perjalanan belum dapat menjelaskan variasi. Kurang dari lima memakai rentang terkecil–terbesar dan catatan data sedikit; nilai identik belum menjamin perjalanan berikutnya sama. Ini pilihan penyajian konservatif, bukan perubahan aturan seleksi atau jaminan kecukupan lima sampel. |
| Perubahan antarperiode | “Konsumsi naik” diperjelas menjadi **BBM per jarak** naik, bukan total BBM. Angka lama dan kini dinyatakan sebagai liter per 100 mil laut. Tidak diberi warna seolah turun selalu hemat atau naik selalu boros. |
| Kapal-rute yang sama | Membaca tingkat pemakaian aktual dan pembanding dalam liter per 100 mil laut, jumlah kombinasi kapal-rute, dan bagian jarak yang tercakup. Bagian yang tidak punya pembanding tidak ditebak. Muatan/cuaca/operasi tetap belum dikendalikan. |
| Empat grafik | Judul berupa pertanyaan, satuan pada sumbu, serta penjelasan arti batang/garis. Grafik kecepatan memakai batang BBM dan garis speed, bukan dua garis. Batang tinggi pada histogram berarti banyak perjalanan, bukan BBM besar. Grafik tanpa data menjelaskan bahwa data belum ada, bukan menunjukkan nol. |
| Rute, pelabuhan, kapal pembanding, dan kapasitas mesin | Lama tinggal berarti jeda tiba–berangkat berikutnya, bukan waktu bongkar muat. Selisih BBM per jarak bukan persen BBM terbuang. GT dijelaskan sebagai ukuran ruang, bukan berat muatan; kapasitas mesin bukan daya aktual. Ukuran mesin saja tidak menjadikan kapal-rute-muatan setara. |
| Aktivitas, catatan kru, dan rangkaian perjalanan | Hari dengan dua perjalanan belum bisa membagi BBM ke satu rute. Volume terbesar membantu memilih sumber yang berpengaruh untuk diperiksa, bukan volume yang pasti dapat dihemat. Catatan kru dan revisi tetap informasi biasa. Rangkaian rute masih perkiraan, bukan nomor voyage resmi. |
| Sisa stok | Stok lebih besar/kecil daripada hitungan sebelumnya, bukan otomatis pengisian/kehilangan. Ditunjukkan sebagai **total selisih beberapa hari**, bukan satu kejadian. Pesan ROB umum yang menyatakan belum dapat dihitung diganti tautan ke hasil stok sebenarnya. Asumsi saldo akhir dan ketiadaan data pengisian tetap dinyatakan. |
| Muatan, reefer, excess, dan kolom selisih | Definisi yang belum jelas tidak diberi interpretasi penghematan. Excess ditampilkan sebagai belum bisa diartikan, dengan angka sumber opsional. Catatan kesamaan kolom selisih hanya merujuk sampel sebelumnya, tidak mengklaim seluruh data live baru sudah diperiksa. |
| Pemeriksaan sumber, revisi, dan empat tab laporan | Label kode temuan diganti arti yang bisa dibaca; penanda memakai warna pemeriksaan, bukan kesalahan pasti. Jarak/jam/kecepatan dan MFO/HSD diberi label pada tiap nilai, bukan rangkaian angka dengan garis miring. Filter kapal/tanggal tetap dipakai saat ganti jenis laporan; jumlah tab adalah total tersimpan, bukan jumlah hasil filter. |
| Detail satu perjalanan dan alur waktu | Selisih total harian dijelaskan dalam liter. Pembanding hanya At Sea, tidak seluruh laporan di tabel bawah. “Selaras” berarti selisih ≤30% dari total yang lebih besar dengan tanggal lengkap; label baru tidak menyebut persis cocok. Total alur sebenarnya waktu berangkat–tiba, jadi tidak lagi disebut jam berlayar murni. Posisi terakhir dilaporkan bukan pelacakan real-time. |
| Admin: ejaan dan pengambilan data | Menyamakan ejaan dijelaskan dengan contoh MAKASAR → MAKASSAR, tanpa menggabungkan lokasi hanya karena mirip. Status queued/running/done memakai kalimat biasa. Layout layar kecil digunakan kembali khusus seluruh halaman analisis, tanpa mengubah layout fitur lain. |

### Asumsi dan pertanyaan yang tetap perlu dikonfirmasi

- Rentang tengah menggunakan P10–P90 empiris yang sudah dihitung layanan: sekitar 80% tengah data historis, bukan interval prediksi, confidence interval, rentang minimum–maksimum, atau jumlah BBM yang aman dibeli. Interpolasi dan sampel kecil membuat jumlah baris di dalam batas tidak selalu persis 80%. Median bukan angka yang paling sering muncul. CV tidak diubah menjadi label “stabil/boros” lewat batas yang dibuat-buat. Referensi: [NIST: lokasi, median dan pengaruh nilai ekstrem](https://www.itl.nist.gov/div898/handbook/eda/section3/eda351.htm), [NIST: CV dan keterbatasannya](https://www.itl.nist.gov/div898/software/dataplot/refman2/auxillar/coefvari.htm).
- Setara per 100 NM adalah perubahan skala angka historis, **bukan prediksi perjalanan sepanjang 100 NM**. Tidak menambahkan safety factor atau mengklaim setiap perjalanan membutuhkan angka tersebut.
- Toleransi pembanding perjalanan–harian 30%, minimal tiga perjalanan per periode untuk pembanding kapal-rute, jendela pengukuran harian, serta definisi daya/RPM/WBT/reefer/excess masih harus disepakati mentor. Tidak ada parameter atau sumber baru yang diasumsikan sudah terkonfirmasi.
- Pengelompokan “HSD-only” internal berasal dari pola laporan, bukan spesifikasi mesin yang dikonfirmasi. UI kini menyebut **MFO jarang tercatat**, tidak memastikan mesin hanya memakai HSD.
- Penarikan perusahaan tidak dijalankan lagi. Data live pengguna tetap 2.954 Arrival, 2.898 Departure, 27.286 laporan harian, 860 rangkaian; nol pasangan Departure dipakai ulang. Nilai dan versi MAN tanggal 27 September tetap mengikuti sumber yang didokumentasikan di bawah.

### Bukti verifikasi tahap ini

- **219 tes Laravel / 929 assertions** lulus, mencakup angka/sumber/versi lama, seluruh scope, dan tiga regresi baru: penjelasan sebaran dengan angka aktual hanya kapal terpilih; keadaan kosong/satu/sedikit/identik tanpa janji pola; pembanding liter aktual dan cakupan parsial. Tes label lama diperbarui, tes hitungan dan aturan keselamatan tetap dipertahankan.
- Render lokal HTTP 200 untuk armada, MAN, OSA, rute Surabaya–Banjarmasin, detail perjalanan dan keempat tab sumber. Tiga layanan konsisten: MAN 6 perjalanan / 1.773 NM / 17,63 L/NM; OSA 79 / 39.252,2 NM / 8,21 L/NM; rute 40 / 8.831,6 NM / 21,98 L/NM; armada 2.199 / 1.130.491,5 NM / 19,6 L/NM. Sumber sampel SBR masih 6.820 liter dan 24 jam, bukan hasil penggandaan.
- Browser memakai render Laravel nyata MAN dengan transport Ajax lokal dan status API simulasi. Desktop 1.416 px dan layar kecil 492 px: empat grafik siap, sembilan rincian menjelaskan angka aktual dan membuka satu sebaran yang relevan, statistik lengkap tertutup, delapan tautan navigasi berfungsi, fokus kembali, tanpa overflow halaman, error JavaScript, atau navigasi global tak sengaja. Ini bukan uji SSO live atau uji ponsel 390 px.
- Docker Desktop sempat tidak berjalan dan dinyalakan kembali; container/database tidak dihapus. Tidak ada commit/push; AGENT.md dan profil browser sementara tidak menjadi deliverable.

## Pembaruan bahasa, revisi laporan, dan navigasi — 29 September 2026

Bagian ini menggantikan peringatan revisi dan perhitungan reefer pada catatan lama. Lingkup perubahan hanya analisis maritim; sumber laporan, database operasional, SSO, dan fitur lain tidak diubah. Tidak ada dependency baru, commit, atau push.

### Aturan versi terbaru dan bukti penarikan pengguna

- Asumsi yang disepakati: satu kapal, tanggal periode, dan kondisi (At Sea atau In Port) memakai isian terakhir; versi sebelumnya adalah riwayat, tidak dijumlahkan. Revisi biasa bukan anomali. Pemindaian tetap memeriksa **nilai versi terbaru**, misalnya durasi yang perlu dikonfirmasi atau isian konsumsi bertanda minus; keberadaan versi lama sendiri tidak menjadi flag.
- Penarikan pengguna 23–29 September 2026: `maritime_sync_runs` ID `0de53b14-13c7-4320-988c-531c521b3699`, status `done`, 7 hari/28 dokumen, selesai dalam 319 detik. Diterima 619 laporan logis setelah pivot: 58 baru (4 Arrival, 4 Departure, 17 At Sea, 33 In Port), 550 sama, 11 versi tambahan; nol gagal. Ke-11 versi tersimpan pada payload; 10 sama selain identitas/waktu submit, 1 memiliki perubahan isian. Ini bukan 11 laporan hilang atau 619 perjalanan.
- Bukti perubahan: **API In Port (14), kapal MAN, tanggal periode 2026-09-27, baris database 148905**. `_source_reports[0]` ID `409003`, `tanggal=2026-09-27T13:19:37Z`, `rob_hsd=86074`; `_source_reports[1]` ID `409020`, `tanggal=2026-09-27T15:05:48Z`, `rob_hsd=26074`. Yang dipakai 26.074 sesuai submit terbaru. **Hanya rob_hsd berbeda**; me_hsd=4.655 dan ae_hsd=700 pada keduanya. Tidak ada file/sheet/row Excel untuk penarikan live ini. Buka `/report-analysis/data?type=port&vessel_id=MAN&start_date=2026-09-27&end_date=2026-09-27`, lalu sumber In Port untuk kedua versi JSON.
- Analisis rentang tersebut berhasil dibuka (HTTP 200): 55 perjalanan, 32.488,9 NM, rata-rata 590,71 NM/perjalanan. Ringkasan tiga layanan konsisten. Empat Arrival baru memiliki sumber Departure kandidat; ini bukan konfirmasi identitas perjalanan oleh mentor.

### Bahasa dan penempatan informasi

- Ringkasan dan grafik terlihat lebih awal. Status kapal terpilih, rute terakhir, dan tanggal filter tampak sebelum angka utama. Navigasi tetap di atas saat scroll: ringkasan, grafik, perjalanan, aktivitas/stok, pemeriksaan data, arti istilah, status kapal, dan tarik data bagi admin.
- Bagian teknis dikelompokkan memakai `details` native. Semua informasi tetap tersedia; tombol lompat membuka kelompok tujuan beserta induknya. Kontrol tarik data dan hasil terakhir tidak lagi mendorong angka analisis jauh ke bawah. Selama impor aktif, tautan progres tetap terlihat di header.
- Istilah dijelaskan dengan contoh: NM, knot, L/NM, ROB, M/E, A/E, manuver, empat jenis laporan, median, P10–P90, IQR, SD, CV, histogram, reefer/crane. Istilah seperti “sumbu hari operasional” diganti “ringkasan kegiatan per hari”; “rekonsiliasi inventaris” dijelaskan sebagai membandingkan sisa stok dengan pemakaian.
- Nilai total jarak/BBM tampil langsung dalam NM/liter, bukan pembulatan “juta liter” yang bisa tampak nol pada kapal kecil. Rincian statistik menjelaskan simbol sebelum tabel; rumus teknis bisa dibuka terpisah.
- Perbaikan layout layar kecil dibatasi pada halaman analisis menggunakan selector halaman; layout fitur lain tidak diubah. Navigasi kecil digeser mendatar, bukan menutup layar dengan banyak baris tombol.
- Reproduksi browser menemukan listener navigasi global masih terpicu pada 9 klik metrik. Handler dialog kini bekerja pada fase capture dan menghentikan penerusan **hanya** klik rincian metrik. Sesudah perbaikan: nol percobaan navigasi global; klik normal membuka dialog, shortcut tab baru tetap mengikuti browser. Layout global tidak diedit.

### Koreksi bagian muatan/mesin pada gambar pengguna

- Angka −0,7% dahulu berasal dari `SUM(l_ae_rf + l_ae_rf_h) / SUM(ae_hsd)`. Definisi dan satuan dua kolom belum dipastikan, sehingga tidak aman menjumlahkannya sebagai liter konsumsi. Persentase reefer dan liter/kontainer kini **tidak dihitung**, termasuk jika isian positif. Kedua jumlah kolom asli tetap dapat dilihat terpisah tanpa mengarang satuan. Nilai negatif bukan otomatis kesalahan, penghematan, atau konsumsi fisik negatif.
- `SUM(total_rf)` adalah akumulasi isian semua laporan, bukan jumlah kontainer unik. Jam crane berasal dari `crane_duration` laporan pilihan; masih mengasumsikan sesi tidak bertumpang tindih. Definisi apakah `l_ae_rf_h` adalah laju per jam, rasio, atau selisih perlu ditanyakan kepada mentor sebelum konversi konsumsi.
- Ton-mil laut tetap ditahan karena berat muatan belum tersedia dengan definisi yang pasti. Penjelasan contoh 10 ton × 100 NM kini tersedia; TOTAL WBT belum dianggap ton muatan.
- Daya mesin dibandingkan dengan kapasitas hanya pada satu kapal dengan data yang tersedia, tetap berlabel sementara/asumsi kW. Rata-rata RPM global tidak lagi tampil seolah angka operasi pasti pada kartu utama; isian mentah tersedia pada rincian. Nilai ekstrem tidak dibuang atau dibetulkan diam-diam. Konfirmasikan unit/definisi daya dan RPM sebelum menjadikannya KPI beban mesin.

### Pengujian dan batasan

- Seluruh **216 tes Laravel, 900 assertions** lulus setelah perubahan aturan revisi, cargo, dan struktur halaman. Regresi khusus ROB memastikan stok 26.074 dipakai, BBM tidak digandakan, sumber terjaga, dan revisi tidak menjadi warning.
- Snapshot browser memakai render Laravel dan data lokal nyata kapal MAN, respons Ajax lokal, serta status API yang disimulasikan agar tidak mengakses API perusahaan. Empat grafik dan sembilan rincian terbuka; semua tujuan navigasi terlihat setelah klik, fokus kembali, kontrol tanggal tidak memulai import, nol error JavaScript. Desktop dan layar kecil diuji; ini bukan pengujian sesi login SSO live.
- Audit ulang kapal MAN: 6 perjalanan, 1.773 NM, rata-rata 295,5 NM, 13,3 knot turunan, 17,63 L/NM; tiga layanan sama. Jumlah laporan tetap 2.954 Arrival, 2.898 Departure, 27.286 harian dan 860 rangkaian perkiraan. Tidak ada penarikan API tambahan atau normalisasi ulang database pada tahap UI ini.
- Model tidak dilatih ulang untuk perubahan bahasa/penempatan UI ini. Batas akurasi dan larangan pembelian otomatis pada audit sebelumnya tetap berlaku. `AGENT.md` dan artefak profil browser sementara tidak masuk commit.

Untuk mengulang snapshot kapal tertentu: `docker compose exec -T app php scripts/audit_maritime_runtime.php --page-only --export-browser --vessel=MAN`. Artefak browser berada di `/tmp/bunker-browser-analysis.html`, bukan route bypass autentikasi.

## Pembaruan timeout, rincian metrik, statistik dan nama — 29 September 2026

Bagian bertanggal sebelumnya di bawah tetap menjadi histori audit, bukan pengukuran runtime terbaru. Lingkup perubahan ini hanya analisis maritim, forecasting, serta Docker/antrean pendukung keduanya. Kode/protokol SSO dan fitur lain tidak diubah. `AGENT.md`, sumber JSON dan backup tidak masuk commit. Tidak ada commit/push pada tahap ini.

### Yang diperbaiki dan cara melihatnya

- Pengambilan 7 hari sebelumnya menjalankan 28 panggilan API berurutan dalam satu request web, masing-masing dapat menunggu hingga 120 detik; nginx dibatasi 300 detik. Sekarang POST hanya menyimpan pekerjaan, lalu worker Laravel mengerjakan satu hari per job. Progres persisten dapat dilihat setelah halaman dibuka kembali; hasil membedakan sukses, gagal, kosong yang valid, dan skipped. Klik ganda memakai run aktif yang sama. Data yang sudah tersimpan tidak dihapus saat proses gagal.
- Antrean khusus `maritime`, tanpa mengubah konfigurasi antrean fitur lain. Worker timeout 600 detik/hari, `retry_after=660`, PCNTL aktif, satu percobaan; batas eksekusi PHP web dimatikan hanya pada proses CLI worker sehingga timer PCNTL mengatur batas job. Jika worker berhenti mendadak, pekerjaan reserved menunggu masa retry sebelum dinyatakan gagal. Status gagal melepas pembatas satu run aktif; admin dapat mengulang rentang secara idempoten. Jangan memakai `queue:retry` untuk run yang sudah terminal—buat run baru lewat UI.
- Pilihan 7/14/30 hari sekarang hanya mengisi tanggal. Satu tombol **Perbarui Semua Data** yang memulai pengambilan, bukan tiga tombol yang diam-diam mengirim. Batas validasi tepat 30 hari inklusif. Route manual `sync-daily` lama tetap kompatibel tetapi diarahkan ke antrean empat laporan yang sama; scheduler/console tetap tersedia.
- Ringkasan memperoleh **rata-rata jarak per perjalanan**. Semua tujuh kartu, pembagian konsumsi harian, dan perubahan antarperiode membuka satu dialog bersama: rumus, input sebelum pembulatan, statistik, serta seluruh sumber berpaginasi 25 baris. Tanpa JavaScript tautan membuka halaman detail biasa. Dialog native mendukung Escape, fokus keyboard, dan pemulihan fokus. Race event `close` setelah reopen cepat sudah memiliki reproduksi browser dan guard.
- Tabel 50 perjalanan terbaru di bagian bawah dihapus karena fungsinya digantikan rincian seluruh perjalanan di dialog. Tabel bulanan tetap ada untuk akses angka grafik, bukan kartu tambahan.
- Footer konsumsi harian kini jelas terpisah dari konsumsi Arrival/Departure. Pada filter rute, snapshot tanggal batas dapat terkait beberapa perjalanan, jadi tidak diklaim konsumsi eksklusif rute. Laporan yang belum memenuhi kebijakan sementara tidak lagi disebut “tidak bisa dipercaya”.
- Interval pelabuhan tidak dibentuk jika tujuan Arrival berbeda dengan asal perjalanan berikutnya. Angka porsi kalender ini bukan utilisasi seluruh armada dan tidak menunjukkan jam mesin mati/layar murni. Hanya interval teramati positif ≤60 hari dari urutan perjalanan layak hitung dalam periode; perjalanan yang hilang/tidak dihitung bisa membuat cakupan parsial. Tidak ada klaim interval ini sudah diverifikasi mentor.
- Tanpa interval pelabuhan teramati, porsi waktu tidak ditampilkan sebagai 100%; hasil ditandai belum tersedia agar ketiadaan data tidak tampak sebagai operasi terus-menerus.

### Statistik untuk referensi keputusan, bukan angka kalkulator saja

Statistik memakai dependency MathPHP yang sudah terpasang, bukan dependency Python/JS baru. Histogram memakai Chart.js yang sudah dipakai proyek.

| Pengukuran | Cara membaca / rumus |
|---|---|
| Rata-rata jarak | `Σ TOTAL STEAM. DIST. Arrival / jumlah perjalanan layak hitung`; NM tiap Arrival tidak dijumlahkan lagi dengan jarak harian At Sea. |
| Speed tertimbang | `Σ NM / Σ jam basis speed`; prioritas `DURATION AT SEA (HOURS)`, fallback selang `FULL AWAY → ARRIVAL DATE` dengan label. Bukan `ship_speed` asli atau mean speed tiap baris. |
| Intensitas utama | `Σ konsumsi perjalanan / Σ NM` pada kelompok perjalanan yang sama. ROB tidak termasuk konsumsi. |
| Mean/median | Mean memberi gambaran rerata; median tahan terhadap ekstrem. Dibaca bersama ukuran sampel `n`, kapal/rute, dan periode. Mean L/NM tiap perjalanan pada tabel statistik **berbeda** dari intensitas tertimbang pada kartu. |
| P10/P90 | Persentil empiris dengan interpolasi linear indeks `(n−1)×q`, metode sama dengan MathPHP `Descriptive::percentile`. Tengah sekitar 80% data historis, bukan rentang prediksi atau batas kebutuhan maksimum. |
| IQR | `P75−P25`, lebar 50% tengah data. |
| SD/CV | SD sampel `sqrt(Σ(x−mean)^2/(n−1))`; CV `SD/mean×100%` untuk mean positif. SD/CV tidak tersedia untuk n<2. CV besar berarti variasi besar, bukan otomatis anomali. |
| Histogram | Bin sama lebar, `ceil(log2(n)+1)` (Sturges), dibatasi 5–20; satu bin untuk semua nilai sama. Nilai maksimum masuk bin terakhir; jumlah bin counts selalu sama dengan n. Bin dipilih demi keterbacaan; bentuk dapat berubah jika pengaturan bin berbeda. |
| Pembanding lebih setara | Kelompok **kapal+asal+tujuan yang sama**, minimal 3 perjalanan di masing-masing periode. Bobot memakai NM kelompok pada periode kini. `reference_fuel = Σ(NM_kini_kelompok × L/NM_lama_kelompok)`; perubahan `Σ fuel_kini_kelompok / reference_fuel − 1`. Cakupan `Σ NM kelompok yang cocok / Σ NM seluruh periode kini`. Kelompok yang tidak cukup sampel tidak ditebak. |

Distribusi tersedia untuk jarak, durasi kalender, volume konsumsi, speed turunan, dan L/NM tiap perjalanan. Pembanding kapal-rute mengurangi bias perubahan komposisi armada/rute, tetapi **belum** mengendalikan muatan/draft, cuaca, gelombang, kondisi mesin, dan operasi. Tidak dibuat uji sebab-akibat, klaim penghematan, confidence interval populasi, atau warning otomatis dari CV/ekor histogram. Ketika periode sebelumnya tipis, hasil pembanding ditandai belum tersedia. Kebijakan minimal 3 adalah asumsi eksplorasi yang perlu disepakati mentor, bukan bukti kecukupan statistik.

Referensi primer untuk cara membaca sebaran: [NIST — lokasi, lebar dan bentuk distribusi](https://www.itl.nist.gov/div898/handbook/ppc/section1/ppc131.htm), [NIST — ukuran penyebaran dan IQR](https://www.itl.nist.gov/div898/handbook/eda/section3/eda356.htm), [NIST — coefficient of variation](https://www.itl.nist.gov/div898/software/dataplot/refman2/auxillar/coefvari.htm). Aturan PCNTL/timeout/retry mengikuti [Laravel 12 Queue](https://laravel.com/framework/docs/12.x/queues).

### Nama baku dan typo berikutnya

- Alias eksplisit pada `app/Services/MaritimeNames.php` menyatukan ejaan teramati seperti MAKASAR/MAKASSSAR/MAKASSASR dan variasi kota lain. Ini **asumsi ejaan**, bukan geocoding pelabuhan. Singkatan MAK/MKS/SUB/AMQ, anchorage, dermaga, rute via/deviation, dan lokasi berbeda tidak digabung otomatis. Nama kapal memakai ID master dan normalisasi huruf/spasi; kemiripan nama tidak boleh menggabungkan dua ID kapal.
- Admin membuka **Periksa nama pelabuhan**. Typo baru diberi saran Levenshtein ≤2 dan rasio ≤25% untuk nama ≥5 karakter; hanya saran, bukan anomaly/merge otomatis. Admin dapat mengonfirmasi alias sesuai pengetahuan mentor. Alias disimpan persisten, diterapkan ke laporan analisis lama, dan digunakan kembali saat ingest JSON/API berikutnya. User biasa tidak dapat melihat halaman admin atau mengonfirmasi alias.
- Penyatuan memeriksa benturan identitas kapal+pelabuhan+waktu sebelum menerapkan apa pun. Jika dua laporan akan menjadi identitas sama, seluruh perubahan dibatalkan; versi laporan tidak dihapus/dipilih diam-diam. Rangkaian perjalanan dan pasangan dihitung ulang secara transaksional. Setelah alias tambahan dikonfirmasi, latih ulang model Forecast agar histori model mengikuti nama baru.
- Pratinjau saat ini: 77 Arrival, 37 Departure, 3.759 snapshot harian diperbarui; **nol benturan identitas**. Perubahan hanya kolom analisis/kunci turunan/pairing, bukan ID atau payload asli. Pratinjau kedua menunjukkan nol perubahan (idempoten).
- Backup sebelum standardisasi: `backups/bunker-names-before-normalization-20260929.sql` (~67 MB), mencakup voyages, Departure, daily dan trips; diabaikan Git. Jangan restore/reset database secara sembarang; backup untuk pemulihan terarah jika diperlukan.
- Nama pelabuhan yang hanya angka/tanggal tidak dianggap nama kota. Laporan tetap tersimpan jika sudah ada tetapi tidak masuk kelompok perhitungan; contoh tidak dijadikan rute palsu. Definisi ini mengasumsikan port pada endpoint adalah nama/kode huruf, bukan ID numerik—konfirmasi jika kontrak API berubah.

### Hasil verifikasi lokal tahap ini

- Database kini berisi 2.950 Arrival, 2.894 Departure, 27.236 snapshot harian dan 859 rangkaian perkiraan. Jumlah ini berbeda dari snapshot 28 September karena data lokal sudah bertambah sebelum audit ini. Penyatuan nama tidak menghapus laporan. Nol kelompok Departure yang dipakai ulang.
- Untuk **30 September 2025–29 September 2026** saat pengukuran: ketiga layanan sepakat **2.196 perjalanan**, **1.129.381,1 NM**, **514,29 NM/perjalanan**, **9,0 knot**, **19,61 L/NM**. Jumlah subset berbeda bila aturan/periode berubah; angka bukan fixture permanen.
- Audit sumber JSON setelah normalisasi: semua 2.862 identitas Departure valid dan 2.916 Arrival valid pada ekspor panjang ditemukan di DB. Dua laporan yang identitas pelabuhannya tidak terbaca tetap hanya di sumber: RAH `noon12 (1).json` logical row 2084 (DESTINATION=0); HJE `noon13 (1).json` logical row 255 (asal/tujuan=0). JSON tidak memiliki sheet/row Excel; `logical row` adalah indeks laporan setelah pivot, bukan indeks atribut EAV.
- Snapshot SBR dari `bunker_sea (1).json` records 17–18 tetap M/E MFO **6.820 L**, steam_time **24 jam**, RPM **520**; MFO nol tidak dijadikan anomali otomatis untuk semua kapal.
- Suite Laravel dan model Python, worker persistent database dengan API simulasi, halaman keseluruhan/kapal/rute/detail/empat penjelajah sumber, serta browser headless diperiksa. Snapshot browser merender HTML/rincian dari aplikasi asli tetapi mensimulasikan respons transport Ajax untuk menghindari akses jaringan perusahaan; bukan bukti login SSO live atau keberhasilan API nyata. Tidak ada API perusahaan yang saya ambil untuk verifikasi tahap ini.
- Hasil suite akhir: **214 tes Laravel / 861 assertions**, **5 tes Python**, seluruhnya lulus. Browser: 4 grafik utama dan seluruh histogram yang ditampilkan siap, 9 rincian terbuka, pagination/fokus/pilihan periode benar, nol error JavaScript. Pengukuran halaman utama lokal ~2,6–3,8 detik dan 48 query (bukan SLA); tiga layanan konsisten juga pada scope kapal dan rute.
- Model dilatih ulang dari data lokal setelah nama/guard terbaru dimuat: **2.361 perjalanan**, **9.459 laporan harian**. Validasi perjalanan 693 sampel: WAPE durasi **16,77%**, MFO **67,10%**, HSD **52,82%**. Harian seluruh sampel termasuk konsumsi kecil/nol: MFO **17,59%**, HSD **40,44%**. Error BBM tetap tinggi; belum layak pembelian otomatis. Angka tidak dapat langsung dibandingkan sebagai peningkatan/penurunan model dengan audit kemarin karena sampel/periode berubah.

### Yang masih perlu mentor / jaringan perusahaan

1. Uji tombol 7 hari saat memakai Wi-Fi perusahaan: POST harus segera kembali, worker memproses 28 laporan, hasil menunjukkan kegagalan/skip sebenarnya. Proses backend dan UI sudah diuji simulasi; konektivitas/hasil API perusahaan **belum diverifikasi**. Jangan menganggap 504 lama pasti berasal dari error DNS yang kebetulan ada di log; keterikatan proses panjang ke request web adalah masalah struktural yang diperbaiki.
2. Konfirmasi daftar alias; apakah kode pelabuhan, kota, terminal dan anchorage boleh disatukan untuk keputusan yang dimaksud? Jangan samakan semuanya hanya agar daftar terlihat pendek.
3. Apakah interval pelabuhan teramati dan batas 60 hari sesuai domain? Bagaimana memperlakukan perjalanan/laporan yang hilang? Angka porsi waktu kalender belum cocok untuk KPI utilisasi.
4. Apakah sampel minimal 3 dan cakupan matched group cukup untuk diskusi? Untuk keputusan formal diperlukan lebih banyak data dan kesetaraan muatan/cuaca, belum tersedia saat ini.
5. Prioritas statistik sebaiknya kebutuhan BBM/kisaran durasi pada **kapal-rute tertentu**, bukan menilai kapal boros dari histogram armada. Pembelian tetap membutuhkan ROB terverifikasi, keselamatan/rencana operasi, dan model dengan error memadai.

Perintah pemeriksaan dapat diulang tanpa API perusahaan:

```bash
docker compose exec -T app php artisan test --compact
docker compose exec -T app php artisan bunker:normalize-names # preview only
docker compose exec -T app php scripts/audit_maritime_json.php --coverage
docker compose exec -T app php scripts/audit_maritime_runtime.php --profile
docker compose exec -T app php scripts/audit_maritime_runtime.php --page-only --export-browser
docker compose exec -T forecast python -m unittest test_voyage test_daily
docker compose exec -T forecast python audit_runtime.py --predict
docker compose logs --tail 30 maritime-worker
```

`audit_maritime_runtime.php --export-browser` menghasilkan artefak sementara `/tmp/bunker-browser-analysis.html`; probe browser memeriksa empat grafik utama, sembilan rincian, buka-tutup cepat, pagination, fokus, dan pilihan periode yang tidak mengirim form. Ini CLI-only, bukan route bypass autentikasi. Backup dan profil sementara tidak dipush.

## Pembaruan parser JSON, perhitungan harian, performa dan model — 28 September 2026

Bagian ini adalah hasil tahap terbaru. Angka/tugas bertanda “belum selesai” pada tahap bertanggal sama di bawah merupakan catatan pengukuran sebelumnya, bukan status performa atau model sekarang. Keputusan istilah: **perjalanan antarpelabuhan** menggantikan label `leg`, tanpa mengganti skema database atau nama respons integrasi. Ponytail digunakan untuk memperbaiki jalur bersama, membuang scan/query berulang dan elemen UI ganda; tidak menambah dependency.

### Bug kode yang dibuktikan, bukan vonis terhadap data kapal

| Area | Reproduksi dan perbaikan |
|---|---|
| Hari dengan At Sea + In Port | Sebelumnya seluruh konsumsi hari “campuran” hilang dari kedua subtotal sesi. Sekarang konsumsi masing-masing sesi masuk sekali; jumlah hari kedua sesi boleh beririsan. Arrival tidak dijumlahkan ke angka harian. |
| RF dan crane | Field pertama diinisialisasi lalu dijumlahkan lagi. RF kini memakai nilai tertinggi yang dilaporkan hari tersebut (asumsi ukuran snapshot); crane menjumlahkan durasi tiap sesi sekali (asumsi sesi tidak tumpang tindih). |
| Pergantian perjalanan | Satu tanggal dapat bersinggungan dengan dua perjalanan. Semua kandidat dipertahankan; hari tersebut **belum dialokasikan** ke satu perjalanan, bukan otomatis milik perjalanan pertama. Data kapal lain tidak membuktikan cakupan perjalanan kapal ini. |
| ROB kosong di tengah | Konsumsi pada hari tanpa ROB sebelumnya hilang dari neraca saldo berikutnya. Sekarang seluruh konsumsi tercatat di antara dua saldo diketahui ikut dikurangi. **Asumsi ROB adalah saldo akhir periode**, bukan saldo awal; konfirmasi mentor tetap diperlukan. |
| Daftar temuan >200 | Jumlah temuan dihitung seluruh data, tetapi hanya 200 dikirim ke penjelajah. Batas itu dihapus; regresi memeriksa 205 flag sampai paginator web. Halaman utama hanya menampilkan cuplikan 30, bukan memotong data/filter flag. |
| Rekonsiliasi lambat | Setiap perjalanan mengulang query sumber/harian. Pembacaan batch sekarang maksimal dua query dalam regresi tiga perjalanan; perbandingan tetap memakai data dan toleransi yang sama. |
| ISO, date-only, kalender | Offset ISO dikonversi ke Jakarta sebelum DATETIME disimpan. Date-only tidak meminjam jam saat importer dijalankan dan membuat duplikat. Kalender mustahil ditolak, bukan digeser ke bulan lain. Contoh **31 Februari adalah fixture pengujian**, bukan temuan pada export pengguna. |
| Ketelitian jam kejadian | Tanggal tanpa jam / fallback tanggal submit diberi metadata `_event_time_unmeasured`. Tengah malam teknis bukan pengukuran: jam kalender, speed terukur dan pelatihan perjalanan ditahan. Field sumber tetap ada. |
| Bentuk respons | API noon/harian harus memberi `data` list. HTTP 200 dengan objek pesan error bukan sinkron kosong berhasil, dan indikator koneksi tidak mengklaim “siap” hanya karena HTTP 200. File menerima list atau envelope `data` list, bukan nilai-nilai objek error. |
| Cakupan impor | Arrival dengan identitas terbaca tidak lagi dibuang karena jarak nol/>5.000 NM, tahun <2015 atau tanggal masa depan. Kebijakan ringkasan tetap memisahkan yang belum layak dihitung. Baris rusak tanpa identitas atau tanggal kalender tidak terbaca dihitung sebagai skipped; bukan diklaim telah tersimpan. |
| Grafik/UI | Grafik bulanan dan kartu angka identik disatukan; label bulan parsial ikut tampil pada Chart.js dan tabel angkanya. Empat grafik utama tetap ada. Grafik speed–BBM berlabel **M/E** karena query memakai mesin utama, bukan total BBM semua mesin. Log sinkron panjang dibuka melalui rincian. |

### Temuan sumber dan asumsi tanggal yang perlu ditanyakan

- `noon13 (1).json`, **laporan logis 2738**, kapal **PRA**, timestamp submit `2026-09-08T11:31:30Z`, field **ARRIVAL DATE**: `07-09-2026 20: 1`. Nilai terlihat pada baris teks **780867, 780876, 780885** (tiga atribut identik akibat pengulangan EAV). Parser menormalkan format ini menjadi `2026-09-07 20:01:00`; JSON asli tidak diedit. Ini format jam dengan spasi/menit satu digit, **bukan anomali operasional**. JSON tidak memiliki sheet; nomor laporan logis bukan nomor row Excel.
- Audit seluruh export noon yang tersedia: setelah normalisasi tersebut, **0 tanggal kejadian tidak terbaca**, **0 date-only kejadian**, **0 kejadian ber-offset ISO** dan **0 fallback hanya submit**. Regresi ISO/date-only menjaga kemungkinan respons mendatang; tidak boleh digunakan untuk menuduh sumber sekarang mengandung bug itu.
- Pada seluruh file yang diaudit: **0 konflik nilai atribut EAV dalam identitas laporan yang sama** dan **0 atribut EAV tanpa vessel/timestamp**. Pengulangan atribut identik tidak menambah konsumsi. Pivot masih mengasumsikan identitas vessel + timestamp submit + reportname; mintalah ID laporan/revisi resmi bila format API kelak berubah.
- Export harian sekarang **tidak memiliki `report_date` eksplisit**. Konversi `tanggal` submit UTC → tanggal Jakarta mengubah hari pada **94 record `bunker_port (1).json`** dan **45 record `bunker_sea (1).json`**. Itu **bukan 139 kesalahan kapal**, melainkan dampak asumsi zona waktu. File harian mendatang mengutamakan tanggal periode eksplisit; tanpa itu memakai tanggal Jakarta secara sementara. API live memakai tanggal periode yang diminta endpoint.
- **Histori database tidak dihapus, digeser tanggalnya, atau diimpor ulang secara massal pada tahap ini.** Sebelum reimport harian, pastikan arti timestamp `Z` (UTC asli atau serialisasi jam lokal), tanggal periode noon, dan apakah laporan terlambat memakai tanggal operasi sebelumnya. Identitas harian lama bisa berbeda tanggal; reimport buta dapat meninggalkan dua snapshot untuk satu periode.
- Jendela `TOTAL STEAM. DIST.` / `DURATION AT SEA (HOURS)` / komponen konsumsi Arrival belum dikonfirmasi. Tetap diasumsikan jarak total perjalanan, dibandingkan terpisah dengan laporan At Sea; tidak menjumlahkan dua sumber. Kesamaan tanggal kalender tidak membuktikan jendela pengukuran sama. Prioritas mentor: total Arrival vs akumulasi harian, cakupan hari pertama/terakhir, RF/crane antar-sesi dan waktu pengukuran ROB.

Ulangi audit sumber: `docker compose exec -T app php scripts/audit_maritime_json.php --dates`. Hash, contoh duplikat, catatan kru normal dan kasus MFO nol ada pada bagian sumber di bawah; tidak dipindahkan menjadi warning hanya karena belum dipahami.

### Model yang benar-benar terpasang, bukan klaim akurasi

Audit menemukan artefak voyage lama masih memakai **1.411 row Excel**, meskipun database sudah JSON. Loader juga menerima satu perjalanan tanpa konsumsi positif. Loader diperbaiki: total positif, guard ROB memakai kolom normalisasi yang sama dengan analisis (bukan parsing float mentah berbeda untuk koma), serta jam kejadian terukur. Audit seluruh histori sekarang menyamakan **2.332 row** loader forecast dengan aturan analisis; model harian membaca **9.432 row**.

Model kemudian **dilatih ulang dari database JSON tersimpan**, termasuk setelah pemulihan noon. Metadata voyage terbaru menunjukkan `source_counts={api:2332}` dan `validation_source_counts={api:673}`; label `api` mencakup ekspor lokal, **bukan** bukti semua row berasal dari request live. Split waktu tetap sekitar 60/20/20 berdasarkan tanggal (belajar/kalibrasi/validasi), bukan row acak. Validasi voyage 10 Juli–25 September 2026; harian 5 Juli–27 September 2026.

| Validasi terbaru | Hasil | Batas interpretasi |
|---|---|---|
| Durasi kalender perjalanan | 673 row; WAPE **16,84%**, MAE **9,30 jam** | Median jam/NM historis; bukan jaminan jadwal tiba. |
| BBM perjalanan MFO / HSD | WAPE **66,12% / 51,24%** | Error masih besar; belum layak keputusan pembelian otomatis. |
| Baseline median BBM, split yang sama | WAPE **80,91% / 64,58%** | CatBoost lebih baik pada uji ini, tetapi “lebih baik” tidak berarti cukup akurat. Tidak menambah model lebih kompleks tanpa bukti. |
| At Sea MFO, seluruh 2.139 row validasi | WAPE **16,00%**, P90 upper coverage **88,3%** | Metrik subset >100 L tampak lebih baik (11,56%); seluruh-sampel tetap ditampilkan agar nol/tipis tidak disembunyikan. |
| At Sea HSD, seluruh 2.139 row validasi | WAPE **39,92%**, P90 upper coverage **90,3%** | Belum cukup akurat untuk menyatakan jumlah pembelian pasti. |

`purchase_ready` tetap ditahan oleh batas akurasi/coverage/sampel; metrik global saat ini gagal batasnya. P10/P90 adalah rentang residual historis, bukan batas fisik atau jaminan masa depan. **Tidak** menganggap residual model sebagai anomali kapal yang terbukti. Cuaca/gelombang, muatan/draft dan BDN belum tersedia; tidak dibuat data pengganti seolah-olah observasi. Asumsi periode konsumsi Arrival dan pembentukan pasangan masih lebih prioritas daripada tuning model membabi buta. Ulangi dengan `docker compose exec -T forecast python audit_runtime.py --baseline` (baca-saja).

### Bukti performa dan pemeriksaan akhir tahap

- Loop awal `php scripts/audit_maritime_runtime.php --page-only --max-seconds=3` gagal pada **10,117 detik**. Profil awal **430 query**, scan operational-day sekitar **8,4 detik**. Setelah scan dikelompokkan per kapal, query batch dan proyeksi field: **47 query** pada halaman utama; pemeriksaan terakhir **2,531 detik**, pengukuran lain sekitar **3,8 detik**. Ini benchmark mesin lokal, bukan SLA yang dijamin.
- HTML utama turun dari sekitar **1,23 MB** menjadi **660.198 byte**; cuplikan tidak mengubah total/daftar lengkap penjelajah. Ketiga ringkasan tetap **2.171 perjalanan**, **1.113.191,3 NM**, **9,0 knot**, **19,71 L/NM** pada filter 29 September 2025–28 September 2026. Angka 2.332 loader memakai **seluruh histori**, sehingga bukan selisih bug dengan filter setahun 2.171.
- Database tetap **2.756 Arrival**, **2.862 Departure**, **27.164 snapshot harian**, **867 rangkaian**. Tidak ada grup Departure dipakai dua Arrival; konflik snapshot seluruh histori tetap 166. SBR record 17–18 tetap MFO M/E 6.820 L / 24 jam / RPM 520, bukan dijumlahkan dua kali.
- Pemeriksaan delapan halaman (keseluruhan, kapal, rute, detail, empat tab sumber) menghasilkan HTTP 200 dalam proses Laravel dengan akun lokal yang sudah ada. Edge headless dengan profil sementara membuktikan **4 canvas siap**, dimensi non-nol, **0 error JavaScript**, istilah awam tampil dan `Total Leg` tidak muncul. Ini snapshot data nyata, bukan tes login SSO.
- Saat tahap ini diuji pertama penuh: **197 tes PHP lulus / 737 asersi**, lalu tes indikator API dan akses flag >200 diperkuat. Hasil suite ulang/deploy dicatat setelah verifikasi akhir di bawah. Python **5 tes lulus**, termasuk kasus loader nol BBM; tidak membuat klaim bahwa lima tes membuktikan semua kondisi model.
- Image forecast kini memasukkan semua modul Python, bukan hanya `app.py`. Build/restart hanya stack Bunker, volume database/model dipertahankan. SSO, planning, baseline dan consumption-analysis tidak diubah. `AGENT.md`, sumber JSON, `.env` dan kredensial tidak dimasukkan commit; belum melakukan commit/push pada tahap ini.

### Hasil verifikasi akhir

**198 tes PHP lulus, 742 asersi; 5 tes Python lulus.** Pemeriksaan format dan `git diff --check` bersih. Setelah rebuild/restart, kelima service aktif, MySQL/forecast sehat, cache dibersihkan, Blade dikompilasi, login HTTP lokal 200. Delapan halaman analisis kembali 200; render keseluruhan terakhir **2,608 detik / 660.413 byte**. Snapshot akhir kembali menginisialisasi keempat grafik tanpa error JavaScript.

Respons **HTTP forecast aktual** untuk PGL BALIKPAPAN → SURABAYA / 448,3 NM berhasil, semua rentang non-negatif dan P10 ≤ P50 ≤ P90; `purchase_ready=false` sesuai metrik yang belum memadai. Ini smoke test kontrak, bukan bukti prediksi perjalanan tersebut akurat.

Probe API live pada **28 September 2026 20:53 WIB** memberi `offline / reachable=false / ready=false`: server perusahaan tidak terjangkau dari container saat diperiksa. Pengujian kode API memakai fixture kontrak; **tidak** mengklaim fetch live telah berhasil. Perlu jaringan/VPN perusahaan untuk verifikasi eksternal. Tidak mengubah host/kredensial/SSO untuk memaksakan koneksi.

### Pemulihan laporan noon yang dulu dilewati — pemeriksaan cakupan tambahan

Audit identitas sumber (`--coverage`) menemukan **160 Arrival beridentitas valid belum tersimpan**, bukan hanya perbedaan jumlah atribut EAV. Contoh: `noon13 (1).json`, laporan logis **25 (OGA), 63 (SLA), 88 (OGA), 101 (SLA), 114 (OGA)**, dengan `TOTAL STEAM. DIST.=0`. Jarak nol tidak membuktikan kapal salah melapor; importer lama menghilangkan row tersebut sebelum dapat diperiksa.

Sebelum pemulihan dibuat backup **`backups/bunker-noon-before-recovery-20260928.sql`** (sekitar 15,4 MB, di-ignore Git), berisi tabel Arrival, Departure dan rangkaian/pairing sebelum perubahan. **Hanya 160 identitas Arrival yang belum ada** dipulihkan dalam transaksi, tidak mengimpor ulang seluruh file harian atau menggeser tanggal historinya. JSON asli tidak diubah. Sesudahnya audit `--coverage` menunjukkan **0 identitas noon valid yang belum tersimpan**.

Dua laporan tetap di file sumber karena port bernilai placeholder `0`, bukan dibuatkan rute fiktif:

- `noon12 (1).json`, laporan logis **2084**, **RAH**, `FULL AWAY=14-07-2026 10:48`, `DESTINATION=0`.
- `noon13 (1).json`, laporan logis **255**, **HJE**, `ARRIVAL DATE=04-10-2025 18:34`, `DEPARTURE PORT=0`, `DESTINATION=0`.

Sesudah laporan pulih, pairing/rangkaian turunan dihitung ulang dalam transaksi dengan backup dipertahankan. Tabel rangkaian lama **867 record turunan** diganti dengan **887 rangkaian perkiraan**; yang diganti adalah hasil pengelompokan, bukan laporan kapal asli. Backup dapat dipakai untuk pemulihan keadaan sebelumnya melalui prosedur restore yang terkontrol, bukan diimpor sembarangan ke database aktif.

Angka **setelah pemulihan**, menggantikan pengukuran sebelum pemulihan di atas: **2.916 Arrival**, **2.862 Departure**, **27.164 snapshot harian**, **887 rangkaian perkiraan**, **0 grup Departure dipakai ulang**. Pada filter setahun yang sama, ketiga ringkasan sepakat **2.171 perjalanan / 1.113.082,2 NM / 9,0 knot / 19,71 L/NM**. Kehadiran laporan PRA yang kini terbaca dan seluruh histori dapat mengubah pasangan; jumlah/metrik lama tidak dipaksakan tetap agar terlihat konsisten. Kandidat pairing tetap perlu konfirmasi, bukan ground truth. Loader forecast tetap 2.332 row dan model dilatih ulang setelah pemulihan.

Verifikasi ulang setelah pemulihan: **198 tes PHP / 742 asersi** dan **5 tes Python** tetap lulus. Stack terakhir sudah dibangun/restart, kelima service aktif dengan DB/forecast sehat; delapan halaman 200, login lokal 200. Render utama terakhir **2,530 detik / 661.540 byte**. Snapshot data akhir di Edge kembali menunjukkan empat grafik siap dan nol error JavaScript. Snapshot HTML, screenshot/profil browser sementara dibersihkan; backup pemulihan tetap disimpan dan tidak dilacak Git. Tidak melakukan commit/push.

Lingkup audit implementasi: jalur impor JSON dan API empat jenis laporan; pemulihan cakupan noon; pairing/revisi/duplikat; konsistensi cohort/jarak/jam/speed/BBM; perhitungan harian/ROB; insight deskriptif yang tidak memvonis; penjelajah seluruh data/flag; grafik/UI; provenance/model yang dilatih ulang; tes dan runtime Docker. Pertanyaan domain di atas adalah batas penggunaan dan tindak lanjut mentor, **bukan fakta yang diisi dengan tebakan**. Tidak menjanjikan bebas semua bug atau layak pembelian hanya karena tes hijau. Tidak mengubah fitur di luar scope, dan tidak melakukan commit/push pada tahap ini.


## Istilah awam dan konsistensi ringkasan — 28 September 2026

Tampilan utama memakai **perjalanan antarpelabuhan**, bukan `leg`. Contoh Surabaya → Makassar → Timika terdiri dari **dua perjalanan antarpelabuhan**. Beberapa perjalanan yang tampak tersambung disebut **rangkaian perjalanan (perkiraan)**; aturan jeda ≤72 jam belum membuktikan bahwa rangkaian tersebut sama dengan satu nomor voyage resmi. Nama `leg`, `trip`, dan key respons internal tetap dipertahankan. ID pada halaman detail bukan nomor voyage sumber. Glosarium ada di `CONTEXT.md`.

### Perbaikan yang sudah diverifikasi

- Tes reproduksi menemukan ketiga ringkasan berbeda: perjalanan yang berangkat sebelum awal filter dihitung pada dua service tetapi dibuang pada service analisis. Asumsi sekarang: **periode mengikuti tanggal Arrival, seluruh perjalanan dihitung** jika memenuhi aturan tinjauan. Ini konsumsi perjalanan yang selesai dalam periode, **bukan** konsumsi yang dialokasikan per hari kalender. Arrival di luar filter tidak dimasukkan ke jumlah temuan periode tersebut.
- Dasar speed ketiga ringkasan disatukan: jarak Arrival / jam layar Arrival jika positif dan menghasilkan 1–25 knot; jika tidak, fallback ke durasi kalender pasangan. Speed agregat = total jarak / total jam yang dipakai, bukan rata-rata sederhana knot tiap perjalanan. Detail tetap memperlihatkan **speed kalender** dengan label eksplisit. Tidak mengklaim speed turunan otomatis lebih benar daripada `ship_speed` sumber.
- Arrival setelah **waktu sekarang**, termasuk nanti sore pada hari yang sama, belum dihitung sebagai perjalanan selesai. Ringkasan, detail dan timeline memakai batas waktu yang konsisten.
- Kebijakan menahan HSD M/E yang sama dengan ROB kini berlaku konsisten pada ringkasan PHP/SQL menggunakan kolom hasil ingest. Ambang ≥10.000 L adalah aturan tinjauan sementara, bukan bukti salah salin. Total konsumsi nol/tidak positif tidak masuk ringkasan intensitas, tetapi tidak diputuskan sebagai kesalahan laporan.
- Filter kapal/rute tidak dikenal ditolak, tidak diam-diam berubah menjadi angka seluruh armada. Kapal yang hanya memiliki laporan harian tetap dapat dipilih meskipun belum ada Arrival.
- Label `source=api` diperjelas sebagai ingest JSON/API **termasuk ekspor lokal**, bukan bukti koneksi live berhasil. Klaim penyebab perubahan konsumsi pada keterangan grafik dihapus. SSO tidak diubah.

### Bukti runtime dan browser

- **179 tes lulus, 687 asersi**, termasuk lima regresi konsistensi baru dan pengujian istilah awam.
- Pemeriksaan baca-saja pada database lokal, filter keseluruhan **29 September 2025–28 September 2026**: ketiga ringkasan sama-sama menghasilkan **2.171 perjalanan**, **1.113.191,3 NM**, **9,0 knot**, **19,71 L/NM**. Ini hasil menurut asumsi/aturan tinjauan di atas, bukan verifikasi independen sumber.
- Contoh scope kapal PGL juga konsisten: 11 perjalanan; contoh BALIKPAPAN → SURABAYA: 18 perjalanan. Halaman keseluruhan/kapal/rute/detail serta empat tab penjelajah semuanya HTTP 200 pada pemeriksaan dalam proses Laravel dengan akun lokal yang sudah ada; tidak membuat akun ataupun route bypass login.
- Snapshot HTML dari data nyata dibuka di **Edge headless**, profil sementara terpisah: keempat canvas Chart.js terinisialisasi, berukuran non-nol, tanpa error JavaScript. Label perjalanan antarpelabuhan terlihat dan `Total Leg` tidak muncul pada teks tampilan. Pemeriksaan snapshot bukan pengujian login SSO atau keberhasilan koneksi API live.
- Ulangi pemeriksaan metrik: `docker compose exec -T app php scripts/audit_maritime_runtime.php`. Opsi `--export-browser` menghasilkan artefak sementara `/tmp/bunker-browser-analysis.html`, bukan endpoint web baru. Artefak browser/profil di luar repo tidak disertakan commit.
- Setelah seluruh suite diuji ulang (179 lulus), image app/scheduler/forecast dibangun ulang dan stack Bunker dijalankan. Kelima service aktif; MySQL dan forecast sehat, cache dibersihkan, Blade dikompilasi, HTTP login lokal 200. Volume database dipertahankan. Tidak melakukan commit/push, dan `AGENT.md` tetap di-ignore.

### Concern yang belum selesai

Definisi jendela `DURATION AT SEA (HOURS)` versus `TOTAL STEAM. DIST.`, waktu UTC/LT/noon dan tanggal submit masih perlu kontrak sumber/mentor; aturan batas speed dan ROB masih kebijakan sementara. Halaman keseluruhan masih sekitar **1,23 MB** dan render terakhir **11,9 detik**: belum boleh diklaim cepat. Audit menyeluruh API, performa serta bagian UI redundan tetap berlangsung; goal keseluruhan belum dinyatakan selesai. Temuan tanggal Excel historis tidak otomatis berlaku untuk JSON.

## Pembelajaran domain dan pengendalian false positive — 28 September 2026

Prioritas pengguna: false positive lebih berbahaya daripada false negative. **Catatan kru bukan warning**. Belum dikenali parser tidak berarti istilah/data salah. Perbedaan statistik tidak membuktikan pemborosan, kerusakan, atau penerimaan BBM.

### Empat report: konteks dan batas perhitungannya

| Report / sumber | Apa yang dapat dibaca | Batas penting |
|---|---|---|
| Departure (12), `noon12 (1).json` | Kejadian berangkat, FULL AWAY, pelabuhan, nomor voyage, ROB, manuver keberangkatan | Bukan total konsumsi seluruh perjalanan. Nomor voyage dapat mencakup beberapa leg; pengulangan nomor bukan bukti Departure ganda. |
| Arrival (13), `noon13 (1).json` | ARRIVAL DATE, asal/tujuan, TOTAL STEAM. DIST., DURATION AT SEA (HOURS), komponen BBM, ROB | TOTAL STEAM. DIST. diperlakukan sementara sebagai total jarak leg. Definisi jendela DURATION perlu konfirmasi sebelum membaginya ke jarak total. TOTAL WBT belum dipastikan muatan ton. |
| At Sea (16), `bunker_sea (1).json` | Snapshot laporan harian: steam_dist, steam_time, ship_speed sumber, konsumsi, RPM, slip, REMARKS | Hari pertama/terakhir bisa parsial. Tidak dijumlahkan lagi ke total Arrival. Kategori At Sea atau speed nol saja tidak membuktikan salah kategori; kapal dapat menunggu atau tidak membuat laju. |
| In Port (14), `bunker_port (1).json` | Snapshot laporan pelabuhan: konsumsi M/E, A/E, genset, ROB dan field operasi | M/E yang mengonsumsi BBM tidak otomatis idle/boros. Manuver dan layanan kapal dapat membutuhkan mesin. Posisi kosong hanya keterbatasan field, bukan bukti kapal tidak berada di pelabuhan. |

Interpretasi spesifik SPIL di tabel adalah **asumsi kerja berdasarkan nama field dan contoh sumber**, bukan spesifikasi API yang telah disahkan mentor. DNV mendeskripsikan log arrival/noon/departure sebagai laporan konsumsi, posisi, jarak dan waktu, serta membutuhkan BDN dan ROB untuk neraca bahan bakar; itu tidak mengesahkan rumus atau interval field SPIL. [DNV — FAQs IMO DCS](https://www.dnv.com/maritime/insights/topics/dcs/FAQs-IMO-DCS/).

### Istilah yang tidak boleh disalahartikan

- **FWE**: Finished with engines, selesai penggunaan mesin untuk manuver; tidak berarti semua A/E, genset, atau kebutuhan konsumsi berhenti. Terjemahan sebelumnya “selesai naik mesin” sudah diperbaiki. **Stand by engine** adalah kesiapan mesin untuk manuver, bukan error. Pemetaan singkatan lokal seperti SBE/OHN tetap perlu konfirmasi penggunaan perusahaan; yang belum dipetakan tetap informasi netral. [IMO A.918(22), Standard Engine Orders, salinan regulator Belanda](https://puc.overheid.nl/nsi/doc/PUC_1418_14/1/).
- **Slip propeller**: selisih jarak aktual terhadap jarak teoritis pitch × putaran; dapat negatif ketika ada arus atau angin searah. Tidak ada dasar terkonfirmasi untuk batas universal 0–10% pada semua kapal ini. Aturan warning otomatis tersebut dihapus, bukan mengubah nilai sumber. [Wärtsilä — Slip](https://www.wartsila.com/encyclopedia/term/slip).
- **REMARKS**: log bebas tentang manuver, pekerjaan dek/mesin, pengukuran, atau koreksi ROB. Pekerjaan las, temperatur, viskositas, jam A/E paralel, dan tambah oli tidak otomatis merupakan anomali. Catatan yang secara eksplisit menyebut insiden tetap dapat dibaca sebagai pernyataan kru, bukan diagnosis otomatis sistem.
- **TOTAL WBT**: tidak diartikan sebagai muatan ton hanya karena numerik. Ton-mile dan L/ton-mile sekarang **ditahan (null)**. Nilai mentah dan jumlah leg dengan WBT positif tetap tersedia.
- **Intensitas**: L/NM adalah deskripsi konsumsi/ jarak pada data terpilih. Perbandingan antar-kapal/rute yang belum menyetarakan ukuran, muatan, cuaca, speed dan operasi bukan ranking efisiensi yang tervalidasi. Indeks daya sebelumnya berlabel L/NM/kW, tetapi faktor ×1.000 menghasilkan L/(NM·MW) **jika** master daya memang kW; label dan asumsi sudah diperjelas, tanpa warna merah/hijau yang memvonis.

### Bukti dari catatan asli (bukan anomali)

Nomor berikut adalah **record 1-based** untuk file datar; JSON tidak memiliki sheet. Untuk EAV, gunakan nomor laporan logis setelah pivot beserta vessel/tanggal untuk menelusuri atribut sumber.

| File / record | Kapal | Isi dan perlakuan |
|---|---|---|
| `bunker_sea (1).json`, record 2 | FOR | Pekerjaan tukang las/perbaikan railing dan dinding kamar mandi. Informasi pekerjaan, bukan warning. |
| `bunker_sea (1).json`, record 3 | VEI | SCAVING AIR TEMPERATURE ME: 49, 48, 48, 50, 49, 48. Pengukuran kru; belum ada batas OEM untuk menilai anomali. |
| `bunker_sea (1).json`, record 4 | VER | A/E paralel 7,3 jam untuk persiapan manuver, manuver, BT, crane; angka desimal bukan jam kejadian HH:MM. |
| `bunker_sea (1).json`, record 5–6 | HAP / HAS | Suhu bearing/scavenge, viskositas 11,5/11,9 dan running hours purifier. Parser tidak boleh mengubah desimal menjadi kode kejadian lalu memperingatkannya. |
| `bunker16.json`, record 1–2 | ASG / ASN | Tambah LO dan Main Bearing Temperature. Catatan pengukuran tetap diringkas meskipun tidak ada event jam. LO adalah oli pelumas, bukan otomatis pembelian MFO/HSD. |
| `bunker16.json`, record 6 | BKU | REVISI ROB HSD/MFO 31 JULI 2026. Koreksi tertulis ditampilkan; tidak otomatis diterapkan sebagai receipt atau koreksi neraca tanpa verifikasi dokumen terkait. |
| `noon13.json`, laporan logis 1–3 | PNN / PWE / KXP | OHN, SBE, FWE, POB, tug dan catatan berlabuh. Singkatan yang belum dipetakan tampil sebagai informasi abu-abu, bukan daftar warning. |

Audit baca-saja dapat diulang: `docker compose exec -T app php scripts/audit_maritime_json.php --remarks`.

### Perbaikan dan batas tahap ini

- Reproduksi regresi membuktikan `15.5 liter` sebelumnya terbaca sebagai jam 15:05 dan kode `liter`. Parser sekarang mengenali menit dua digit/jam yang valid serta menghindari satuan pengukuran. Narasi bebas tidak lagi menjadi “kode tidak dikenal”. Format yang belum didukung tetap ada pada payload asli; tidak dipaksakan menjadi timeline.
- Ringkasan REMARKS sebelumnya melewatkan semua koreksi ROB/suhu/tambah LO yang tidak memiliki event jam. Guard tersebut dihapus; catatan terstruktur yang terbaca tetap diringkas.
- Daftar singkatan yang belum dipetakan menggunakan gaya informasi, bukan amber/warning. Nol konsumsi, posisi kosong, dan speed/jarak nol diringkas sebagai informasi cakupan, tidak otomatis menjadi flag di penjelajah data.
- Selisih speed sumber terhadap NM/jam memakai toleransi pemeriksaan yang sama, 3 knot, di kedua panel. Itu hanya **indikasi untuk mengonfirmasi basis dan periode speed**, bukan bukti salah input. Durasi >24 jam juga mensyaratkan asumsi periode harian; pesan tidak lagi mengarang sebab salah kategori/idle.
- Nomor voyage berulang tidak lagi diperingatkan; lompatan tidak lagi mengklaim jumlah Departure hilang. Hanya format yang dikenali dinormalisasi; format lain dan angka ambigu tetap disimpan tanpa mengarang nomor/tahun.
- Status cocok interval ditampilkan sebagai kandidat, bukan “pasti/terverifikasi mentor”. Konsumsi pelabuhan, genset, manuver, excess dan konsentrasi volume tidak lagi diberi klaim penghematan atau “laporan terburuk”; detektor idle berdasarkan 20% rata-rata armada dihapus karena tidak membuktikan status mesin.

Concern mentor tetap terbuka: konvensi SBE/OHN/BOSV/FAW dan tanggal LT; definisi durasi Arrival versus total jarak; satuan daya/load/reefer/WBT; periode speed (instantaneous/rata-rata, over-ground/through-water); rentang slip/temperatur menurut OEM; serta konvensi nomor voyage yang mencakup banyak port call. Referensi industri membantu memahami istilah, **tidak menggantikan kontrak data SPIL**. Audit keseluruhan konsistensi antar-panel dan grafik belum selesai; perubahan ini tidak menyentuh SSO.

### Verifikasi tahap domain/false-positive

- **174 test lulus, 651 asersi**, termasuk reproduksi gagal sebelum perubahan pada parser, catatan tanpa event, laporan berhenti, pengulangan voyage, dan WBT. Test yang sebelumnya mengharuskan slip/zero/posisi kosong menjadi warning diperbarui sesuai keputusan konservatif pengguna, bukan dianggap pembuktian bahwa sumber selalu normal.
- Docker app/scheduler/forecast dibangun ulang dan dijalankan ulang; DB serta forecast sehat. Cache lama dibersihkan dan Blade dikompilasi ulang. HTTP `/login` lokal menghasilkan 200.
- Smoke check setelah restart: scope keseluruhan/kapal/rute, detail leg, dan keempat tab penjelajah semuanya 200; juga memeriksa bahwa klaim “Tidak ada tebakan”, penghematan terbukti, dan singkatan kru sebagai warning tidak muncul kembali.
- HTML keseluruhan masih sekitar **1,23 MB**, render sekitar **10,4 detik** pada pengukuran terakhir. Ini masih concern performa, bukan klaim peningkatan kecepatan. Pengujian browser/JavaScript grafik, kesamaan cohort antar-panel, dan pemeriksaan kontrak tanggal JSON tetap perlu diselesaikan.
- Pemeriksaan sumber menggunakan **JSON/EAV aktual**, bukan importer Excel. Temuan tanggal Excel di bagian historis tidak dibawa otomatis menjadi warning untuk JSON. Konsistensi date-only, ISO UTC, waktu kejadian LT, tanggal submit, dan tanggal noon harus diperiksa berdasarkan isi JSON serta kontrak API yang nyata.
- Pemeriksaan provenance seluruh tabel voyage: **2.756 row berlabel `source=api`**, tidak ada label Excel pada tabel tersebut saat dicek. Label ini mencakup ingest export JSON melalui service API, bukan bukti bahwa setiap row di-fetch langsung dari endpoint live. Rebuild normalisasi memperbarui 158 leg tanpa menghapus laporan sumber; pengulangan nomor tidak lagi dikeluarkan sebagai warning.
- Tidak melakukan commit/push pada tahap ini; `AGENT.md` tetap dikecualikan. Tidak mengubah file JSON sumber, SSO, ataupun fitur di luar area analisis yang diperiksa.

Catatan awal: 24 September 2026 (WIB), database Docker lokal. Bagian historis di bawah memakai Excel dan **bukan angka terkini untuk dataset JSON**. Angka berubah bila impor/API atau filter tanggal berubah. Dokumen ini mencatat bukti dan batasnya; sumber tidak dikoreksi.

## Audit ulang JSON — 28 September 2026 (masih berlangsung)

Sumber kerja sekarang adalah export JSON di root. Excel dan hasil model bertanggal 24 September di bagian historis tidak boleh dianggap membuktikan kualitas model/dataset JSON sekarang. Audit menyeluruh insight, grafik, dan tampilan belum selesai.

### Perbaikan yang sudah dibuktikan dengan tes

- Pairing melihat seluruh histori tersimpan untuk kapal yang terkena perubahan, bukan hanya batch API terbaru. Arrival antar-sync tidak boleh memakai ulang satu Departure.
- Departure terlambat/revisi memperbarui pasangan, payload sumber, jam kalender, speed, nomor voyage, konsumsi, dan komponen manuver. Rebuild memakai perhitungan yang sama dengan impor/API dan tidak menambah konsumsi ketika diulang.
- Urutan respons API tidak mengubah pasangan kronologis. Pengurutan Departure lama ternyata hanya mengubah salinan array; Arrival juga perlu diurutkan sebelum penandaan pasangan terpakai.
- Semua komponen M/E, A/E, boiler untuk MFO/HSD pada Arrival dan manuver Departure dipetakan konsisten. Sebelumnya komponen HSD manuver M/E Arrival dan boiler Departure dapat hilang dari total, sedangkan beberapa komponen manuver mesin bantu tidak mengikuti pasangan.
- Record harian identik dengan ID berbeda tidak dijumlahkan. RPM, load, speed, dan ROB diambil dari snapshot yang sama dengan konsumsi, bukan dijumlahkan atau dicampur dari versi berbeda.
- Perubahan ROB/payload saja juga dilaporkan sebagai update. Report ID tidak dikenal ditolak, bukan diam-diam dianggap Departure/In Port.
- Konflik versi harian muncul sebagai flag di ringkasan dan penjelajah At Sea/In Port. Semua versi dari batch tersimpan di `raw_payload._source_reports`; pilihan sementara dicatat di `_selection`.

### Asumsi kerja dan batasan — wajib konfirmasi mentor

1. **Satu snapshot per kapal/tanggal/sesi.** Mengikuti pengetahuan domain bahwa satu kapal memiliki maksimal dua kondisi harian: At Sea dan In Port. Record ganda dengan isi sama selain ID/timestamp diperlakukan sebagai duplikasi, bukan konsumsi tambahan.
2. **Record berbeda: submit terbaru dipakai sementara.** Diasumsikan revisi snapshot, bukan segmen konsumsi terpisah. Pemilihan berdasarkan timestamp; bila sama, ID numerik terbesar, kemudian urutan payload sebagai tie-breaker deterministik. Ini bukan bukti bahwa versi terbaru benar. Flag konflik tetap terlihat dan angka harian terkait tidak layak menjadi dasar pembelian tanpa verifikasi. Semua versi yang diterima dalam batch dipertahankan; ini belum merupakan arsip revisi lintas semua request sepanjang waktu.
3. **Arrival `TOTAL STEAM. DIST.` adalah jarak total leg yang dilaporkan; At Sea `steam_dist` adalah jarak jendela harian.** Tidak dijumlahkan menjadi jarak baru. Total Arrival diharapkan sebanding dengan akumulasi At Sea untuk interval layar yang sama, tetapi hari pertama/terakhir dapat parsial. Kesetaraan persis tidak diasumsikan hanya dari kesamaan tanggal.
4. **Konsumsi Arrival dan manuver Departure menggambarkan fase terpisah.** Total leg sementara menjumlahkannya satu kali, tanpa menambahkan konsumsi harian lagi. Mentor perlu memastikan apakah manuver keberangkatan sudah tercakup dalam total Arrival; bila iya rumus harus dikoreksi.
5. **Speed dilaporkan versus diturunkan dibedakan.** `ship_speed` JSON adalah angka sumber. Speed voyage memakai jarak Arrival / jam layar Arrival bila menghasilkan 1–25 knot, dengan fallback ke jam kalender pasangan. Jam kalender tetap disimpan terpisah. Ambang ini pemeriksaan kualitas sementara, bukan spesifikasi semua kapal dan bukan bukti pairing benar.
6. **Selang waktu hanya kandidat pairing.** Departure terakhir sebelum Arrival tidak membuktikan identitas voyage jika laporan hilang, port berbeda, atau ada revisi. Tidak mengklaim semua pasangan berstatus “terverifikasi” telah diverifikasi mentor.
7. **Nol MFO bukan otomatis kesalahan.** Bisa HSD-only, alih jenis BBM, atau isian belum lengkap. ROB adalah stok, bukan konsumsi. Perubahan ROB tanpa dokumen bunkering tidak membuktikan pembelian/penerimaan BBM.

### Bukti dari JSON asli

Nomor record berikut **1-based dalam array JSON**, bukan nomor baris teks, sheet Excel, atau ID database. File JSON tidak memiliki sheet. Audit sumber dapat diulang tanpa mengubah DB:

```bash
docker compose exec -T app php scripts/audit_maritime_json.php --duplicates
```

| File | Record sumber | Kapal / timestamp | Temuan |
|---|---|---|---|
| `bunker_sea (1).json` | 17–18 | SBR, `2025-08-01T12:52:19Z`, ID 359484/359485 | Identik: MFO M/E 6.820 L, HSD A/E 720 L, jam 24, jarak 256,1 NM, RPM 520. Penjumlahan lama menghasilkan MFO 13.640 L dan 48 jam, sehingga flag jam >24 dapat berasal dari bug kita. |
| `bunker_port (1).json` | 25–31 | MVI, `2025-08-01T13:06:28Z`, ID 359505–359511 | Tujuh record identik: A/E MFO 2.498 L dan ROB MFO 890.523 L. ID berbeda tidak membuktikan tujuh pemakaian terpisah. |
| `bunker16.json` | 14–15 | MAN, 1 Agustus 2026, ID 401513/401502 | Isi saling berbeda: jam 15,4/24; jarak 104,1/217,2 NM; RPM 645/385; ROB HSD 67.814/36.973 L. Pilihan terbaru **asumsi**, bukan keputusan bahwa sumber lama salah. |
| `bunker14.json` | 20–21 | PBE, 1 Agustus 2026, ID 401506/401501 | Isi konsumsi dan ROB sama, timestamp berbeda; HSD A/E 68 L tidak boleh otomatis menjadi 136 L. |

Checksum SHA-256 ada di output audit sumber. Export terbaru yang lebih luas: `noon12 (1).json` 41.229 atribut / 2.875 laporan logis; `noon13 (1).json` 92.672 atribut / 2.925 laporan logis; `bunker_sea (1).json` 11.385 record; `bunker_port (1).json` 16.699 record. Jumlah source record **bukan** jumlah snapshot tersimpan atau voyage valid.

### Pertanyaan mentor prioritas sekarang

- Apakah `tanggal` pada endpoint harian adalah timestamp submit atau tanggal periode laporan? Bagaimana API menentukan hari noon/WIB, termasuk submit lewat tengah malam UTC?
- Apakah record berbeda pada kapal/hari/sesi sama adalah revisi, duplikasi join, salah identitas kapal, atau segmen terpisah? Jika segmen, mana identifier dan batas waktunya? Contoh MAN di atas wajib dikonfirmasi.
- Apakah `TOTAL STEAM. DIST.` Arrival benar total `steam_dist` At Sea untuk leg yang sama? Bagaimana segmen awal/akhir yang tidak tepat noon diperhitungkan?
- Apakah `DURATION AT SEA (HOURS)` Arrival total sejak FULL AWAY atau hanya segmen terakhir sejak noon? Perbedaan definisi akan mengubah denominator speed.
- Apakah BBM manuver Departure sudah tercakup pada Arrival? Apakah semua komponen BBM memakai liter, bukan ton/kiloliter?
- Apa arti MFO nol, ROB nol/kosong, slip, load, `TOTAL WBT`, dan excess/baseline? Jangan menafsirkan TOTAL WBT sebagai muatan atau excess sebagai potensi penghematan tanpa definisi resmi.
- Mana bukti nomor voyage/port yang dapat memverifikasi pasangan, dan mana dokumen penerimaan BBM yang membuktikan pembelian?
- Apakah satu nomor voyage memang mencakup beberapa leg/port call? Rebuild sekarang masih mengeluarkan banyak peringatan nomor berulang; **pengulangan belum membuktikan kesalahan** jika satu voyage bisnis berisi beberapa leg. Aturan urutan ini perlu diaudit ulang sebelum dipakai sebagai anomali manajemen.

### Pemeriksaan lanjutan yang belum selesai

Validasi timezone/tanggal noon, revisi yang mengubah waktu kejadian, benturan pairing/rute, kesesuaian denominator antar-panel, bias cakupan rekonsiliasi, filter grafik, makna ukuran kapal/muatan, dan pemeriksaan tampilan browser dengan dataset JSON penuh. Hasil model lama belum divalidasi ulang atas snapshot yang sudah diperbaiki; jangan gunakan metrik historis di bawah sebagai klaim akurasi dataset terbaru.

### Verifikasi runtime setelah perbaikan tahap ini

- 165 tes Laravel lulus (614 asersi), termasuk reproduksi gagal sebelum perbaikan; kompilasi Blade berhasil.
- Image app/scheduler/forecast dibangun ulang, container dijalankan ulang, DB dan forecast sehat. `.dockerignore` mengecualikan `.env`, AGENT.md, dan export sumber dari image; sumber lokal tetap tersedia melalui bind mount.
- Histori JSON terbaru diimpor secara upsert tanpa menghapus file/laporan sumber. DB lokal memuat 2.756 Arrival/leg, 2.862 Departure, 27.164 snapshot harian, dan 867 trip heuristik. Ini jumlah seluruh DB, bukan otomatis jumlah data layak pada filter UI.
- Pemeriksaan seluruh DB menemukan **0 grup Departure dipakai ulang** dan **166 snapshot harian dengan versi berbeda**. Konflik bukan 166 kesalahan yang terbukti; pilihan versi terbaru masih asumsi.
- Sampel SBR dari record 17–18 terkonfirmasi di DB: MFO M/E **6.820 L**, jam **24**, RPM **520**, bukan nilai ganda.
- Render in-process dengan DB aktual: keseluruhan, kapal, rute, detail leg, dan empat tab penjelajah semuanya HTTP 200. Akses HTTP `/login` di localhost:8080 juga 200. Tidak menambahkan bypass login atau mengubah SSO.
- **Concern performa/UI masih nyata:** render keseluruhan sekitar **8,2 detik**, HTML sekitar **1,75 MB** pada pemeriksaan ini. Belum ada pembuktian browser bahwa seluruh grafik bebas masalah; optimasi payload dan audit visual tetap pekerjaan lanjutan.
- Tes API memakai respons terkontrol; replay export JSON membuktikan pemrosesan data lokal, **bukan** jaminan endpoint live di jaringan perusahaan selalu tersedia atau mengirim jendela laporan yang sama.

Pemeriksaan dapat diulang dengan `docker compose exec -T app php scripts/audit_maritime_runtime.php`. Script ini CLI-only, memeriksa DB/render tanpa membuat akun atau mengubah konfigurasi autentikasi. Goal audit keseluruhan **belum dinyatakan selesai**.

## Ringkasan keputusan

- Maritime Analysis kini memiliki ringkasan manajemen, grafik tren konsumsi, rute tersibuk, jenis anomali, rumus kecepatan, daftar seluruh temuan, dan penjelajah seluruh data empat report (50 baris/halaman, filter, flag, payload sumber). Pada filter bawaan 24 September (25 September 2025–24 September 2026), **1.186** voyage layak berasal dari Excel. Ada **1.463 catatan** kualitas, bukan 1.463 voyage unik; satu voyage dapat memiliki lebih dari satu temuan.
- Forecast voyage memakai CatBoost untuk MFO/HSD dan median historis untuk durasi. Setelah waktu Departure inferensi dikeluarkan dan model dilatih ulang, pada **387** voyage uji terbaru WAPE MFO **69,68%**, HSD **49,25%**, durasi **51,87%**. Hasil ini **belum layak menjadi dasar pembelian otomatis**.
- Forecast At Sea diuji pada seluruh 1.909 laporan berikutnya, termasuk nol/kecil: WAPE MFO **15,76%**, HSD **42,64%**. Hasil At Sea bukan total voyage: manuver, waktu pelabuhan, dan cadangan tidak tercakup.
- Data cuaca/gelombang, arus, muatan, dan draft belum tersedia secara terstruktur dan terkait waktu/posisi. Sekitar satu tahun data At Sea tidak membuktikan pola musim. Model voyage tidak memakai bulan karena uji bergulir tidak menunjukkan manfaat konsisten; model At Sea memakai bulan hanya untuk MFO, bukan sebagai klaim pengaruh musim.
- Voyage yang tervalidasi seluruhnya masih berasal dari Excel. Akurasi pada sumber API yang akan datang **belum diketahui**.

## Pekerjaan yang telah dibuat

| Bagian | Hasil |
|---|---|
| Maritime Analysis | Grafik konsumsi L/NM per bulan dengan label bulan parsial, delapan rute tersibuk, grafik jenis temuan, ringkasan untuk manajemen, rincian kapal/rute/voyage, dan daftar anomali lengkap dalam filter. |
| Rumus speed | Kecepatan efektif voyage = jarak NM / jam dari Departure sampai Arrival. Armada = total NM / total jam. Ini bukan speed kapal saat layar karena waktu tunggu/operasi bisa ikut terhitung. At Sea = `steam_dist / steam_time`, dibandingkan dengan `ship_speed` tersimpan yang dapat berasal dari impor lama. |
| Data quality | Voyage terpotong, waktu tidak lengkap/masa depan, speed di luar 1–25 knot, konsumsi di luar pola kapal-rute, HSD yang sama dengan ROB, MFO hampir nol pada kapal MFO-aktif, dan speed At Sea tidak wajar. Dugaan ROB tersalin dikeluarkan dari ringkasan/pelatihan; MFO hampir nol **tetap dihitung** sampai artinya dipastikan. |
| Forecast voyage | Model CatBoost MFO/HSD memakai kapal, asal, tujuan, jarak; median jam/NM untuk durasi; rentang P10/P90 dari galat pada periode kalibrasi terpisah. Tidak ada angka manuver tetap yang dibuat-buat. |
| Forecast At Sea | CatBoost memakai kapal, speed, jarak, waktu; bulan hanya untuk MFO. Validasi ditampilkan untuk laporan positif maupun semua laporan termasuk nol. Pemeriksaan silang At Sea tidak dijumlahkan ke total voyage. |
| Pengaman pembelian | ROB kosong tidak dianggap 0 L; kekurangan terhadap P90 hanya dihitung bila ROB diisi. Bulan rencana dapat dipilih. Status kelayakan pembelian tetap ditampilkan. |
| Keterlacakan | `scripts/trace_maritime_source.php` membaca workbook tanpa mengubahnya dan melaporkan file, checksum, sheet, baris fisik Excel, dan nilai sel. Mode `--low-mfo` menampilkan semua lokasi temuan MFO hampir nol pada filter bawaan. |
| Semua data | `/report-analysis/data` menampilkan semua 2.716 Arrival/voyage, 2.656 Departure, 9.963 At Sea, dan 14.592 In Port yang tersimpan; jumlah dapat berubah bila sinkronisasi berjalan. Tab Arrival/At Sea memperlihatkan flag dan alasan; Departure/In Port secara jujur bertanda **belum dinilai otomatis**. |
| Koreksi Departure | Pencocokan kini eksklusif via `VoyageMatcher` (satu Departure untuk satu Arrival kronologis; dipakai Excel + API). Grup dipakai-ulang turun 292 → 3 (654 → 6 voyage); contoh ID 20 benar, ID 76 jujur tanpa pasangan. Validasi vs DVS Juli 2026: 137/162 selaras (84,6%, konservatif). |

Perubahan dibatasi pada impor sumber untuk Maritime Analysis, Forecast, Maritime Analysis, tes, dan audit ini. Workbook sumber, SSO, serta fitur lain tidak diubah. `AGENT.md` tidak disertakan dalam commit.

## Arti empat jenis report dan kolom yang mirip

| Report | Kapan/untuk apa | Kolom penting | Cara membaca BBM |
|---|---|---|---|
| **Departure** | Peristiwa kapal meninggalkan pelabuhan. | `FULL AWAY` adalah waktu berangkat yang dipakai untuk pasangan voyage; `DESTINATION` tujuan; `VOYAGE` hanya ada di Departure, bukan Arrival; kolom `... AT MANEUVERING` mencatat BBM fase manuver keberangkatan. `DATE`/`tanggal` pada payload tidak otomatis sama dengan `FULL AWAY`. | BBM manuver awal, **bukan** total pelayaran. |
| **At Sea** | Laporan kondisi harian saat kapal berlayar, biasanya sekitar siklus noon. | `report_date`, `steam_dist` (NM), `steam_time` (jam layar), `ship_speed` (knot), `position`, `me_mfo`, `ae_hsd`, dan seterusnya. | BBM menurut mesin utama (`me`), mesin bantu (`ae`), boiler/genset **selama jendela laporan harian**. Bisa melintasi batas dua voyage dan tidak boleh ditambahkan begitu saja ke Arrival. |
| **In Port** | Laporan kondisi harian ketika kapal berada di pelabuhan. | Struktur mirip At Sea karena formulir konsumsi yang sama; `session_type=port`. Posisi, pekerjaan dek/mesin, dan konsumsi mesin bantu/boiler lebih relevan; `steam_dist` atau speed sering tidak bermakna sebagai jarak voyage. | BBM operasi di pelabuhan, **bukan** konsumsi At Sea dan bukan stok ROB. |
| **Arrival** | Peristiwa kapal tiba di tujuan. | `ARRIVAL DATE`, `DEPARTURE PORT`, `DESTINATION`, `TOTAL STEAM. DIST.`, `DURATION AT SEA (HOURS)`, komponen `... CONSUMPTION AT SEA/AT MANEUVERING`, dan `ROB MFO/HSD`. | Konsumsi yang dilaporkan untuk pelayaran/segmen sampai tiba; `ROB` adalah **remaining on board** (sisa stok saat tiba), **bukan** BBM yang dipakai. |

Satu baris **voyage** di aplikasi adalah gabungan Arrival dengan *kandidat* Departure (kapal + tujuan + keberangkatan paling akhir dalam 30 hari). Ini bukan jenis laporan kelima. Durasi efektif = `ARRIVAL DATE − FULL AWAY`, dan speed efektif = `TOTAL STEAM. DIST. / durasi efektif`; berbeda dari `DURATION AT SEA (HOURS)` di Arrival dan `ship_speed` di laporan harian. Misalnya kapal menunggu di alur pelabuhan, speed efektif turun walaupun speed saat layar normal. Aturan database menyimpan maksimum satu At Sea dan satu In Port per kapal/tanggal; revisi dapat memperbarui baris, tidak berarti riwayat revisi lengkap tersedia. Empat report bisa berisi angka BBM yang tampak serupa karena mengamati fase/interval yang saling beririsan. **Jangan jumlahkan angka di empat tab.**

## Cara menghitung NM, jam, knot, dan konsumsi

**Satuan:** `NM` atau `nm` di laporan berarti *nautical mile* (mil laut), **1 NM = 1,852 km**. Satu **knot (kn)** berarti **1 NM per jam**, bukan km/jam. Liter (`L`) adalah volume BBM. Angka NM di aplikasi **dibaca dari report**, bukan dihitung dari koordinat atau jarak lurus peta: voyage memakai `TOTAL STEAM. DIST.` pada Arrival, sedangkan At Sea memakai `steam_dist` pada laporan harian. Karena tidak ada jejak koordinat berurutan yang lengkap, aplikasi tidak mengklaim mengetahui jarak lintasan aktual dari titik GPS.

| Nilai di aplikasi | Rumus dan asal | Contoh sederhana |
|---|---|---|
| Durasi efektif voyage (jam) | `(ARRIVAL DATE − FULL AWAY) dalam menit / 60`, hanya bila ada Departure sumber dan Arrival sesudahnya. Ini waktu kalender sejak berangkat sampai tiba, termasuk kemungkinan tunggu/operasi. | 20 jam |
| Speed efektif voyage (knot) | `TOTAL STEAM. DIST. (NM) / durasi efektif (jam)`; dihitung ulang dari waktu sumber. Bukan speed mesin atau speed sesaat. | `240 NM / 20 jam = 12 kn` |
| Speed pembanding At Sea (knot) | `steam_dist (NM) / steam_time (jam layar)` bila jam >0. Dibandingkan dengan `ship_speed` yang dilaporkan; pada impor Excel, `ship_speed` diisi dari pembagian ini hanya jika kolom sumber kosong. | `180 NM / 15 jam = 12 kn` |
| Speed gabungan kapal/rute/armada | `jumlah NM voyage layak / jumlah jam efektif voyage layak`, **bukan** rata-rata aritmetika angka knot per baris. | `(240 + 120) NM / (20 + 12) jam = 11,25 kn` |
| Durasi rata-rata per rute | `jumlah jam efektif voyage layak pada rute / jumlah voyage layak pada rute`. | `(20 + 12) jam / 2 = 16 jam` |
| BBM voyage (L) | Komponen MFO/HSD At Sea dan manuver pada Arrival, ditambah komponen manuver awal dari **kandidat** Departure yang dipasangkan. ROB tidak ikut dijumlahkan karena ROB adalah sisa stok. | Misal MFO 6.000 L dan HSD 1.000 L. |
| Intensitas konsumsi (L/NM) | `(jumlah MFO voyage + jumlah HSD voyage) / jumlah NM voyage` untuk baris layak. Untuk kelompok kapal/rute, pembilang dan penyebut **sama-sama dijumlah dahulu**. | `(6.000 + 1.000) L / 240 NM = 29,17 L/NM` |
| Waktu layar rencana untuk pemeriksaan silang | `jarak rencana (NM) / speed rencana (kn)`; hasil jam layar murni lalu dibagi 24 untuk menskalakan estimasi At Sea harian. Ini **bukan** ETA atau durasi voyage forecast. | `240 NM / 12 kn = 20 jam` |

Validasi menandai speed efektif voyage di luar **1–25 kn** dan speed At Sea di luar batas yang sama atau berbeda lebih dari **2 kn** dari `ship_speed` sumber. Batas ini aturan tinjauan data, bukan spesifikasi teknis semua kapal. Perbedaan antara durasi efektif, `DURATION AT SEA (HOURS)`, `steam_time`, dan `ship_speed` tidak otomatis kesalahan: jendela waktunya berbeda. Konversi ilustratif: 240 NM = 444,48 km; 12 kn = 22,224 km/jam. Estimasi durasi forecast memakai median jam/NM historis, sementara BBM memakai model CatBoost; input speed rencana hanya untuk pemeriksaan silang At Sea, bukan untuk memaksa prediksi durasi voyage.

## Validasi model

Data dipisah menurut waktu: periode lama untuk belajar, periode berikutnya untuk kalibrasi P10/P90, dan periode terbaru untuk uji. Model akhir kemudian dilatih dengan semua data layak. WAPE = `jumlah |aktual − prediksi tengah| / jumlah aktual × 100%`; lebih kecil lebih baik.

| Target | Baris uji | WAPE | MAE | Aktual di bawah P90 |
|---|---:|---:|---:|---:|
| Voyage MFO | 387 | 69,68% | 5.009 L | 90,7% |
| Voyage HSD | 387 | 49,25% | 987 L | 86,8% |
| Durasi voyage | 387 | 51,87% | 49,91 jam | 91,5% |
| At Sea MFO, semua laporan | 1.909 | 15,76% | — | 85,7% |
| At Sea HSD, semua laporan | 1.909 | 42,64% | — | 90,4% |

Jika hanya laporan konsumsi positif dihitung, WAPE At Sea MFO 12,19% (1.841 laporan >100 L) dan HSD 38,83% (1.683 laporan >10 L). Angka positif-saja **bukan** akurasi semua kondisi. Tiga uji bergulir untuk memilih model BBM voyage:

| Periode uji | Voyage | MFO median → CatBoost (WAPE) | HSD median → CatBoost (WAPE) |
|---|---:|---:|---:|
| 14 Feb–29 Apr 2026 | 236 | 78,67% → 61,42% | 83,12% → 43,17% |
| 29 Apr–8 Jul 2026 | 281 | 80,30% → 56,80% | 77,45% → 39,74% |
| 8 Jul–data terbaru | 387 | 79,31% → 66,33% | 64,52% → 44,72% |

Uji bergulir di atas dijalankan ulang setelah koreksi Departure pada 1.411 voyage bersumber jelas. Model CatBoost tanpa bulan mengungguli median sederhana untuk BBM pada ketiga periode, tetapi galat masih tinggi. Ini **bukan** klaim akurasi tinggi atau validasi sumber API.

## Kualitas data pada filter bawaan 24 September

| Kategori | Catatan | Perlakuan |
|---|---:|---|
| Terpotong awal/akhir filter | 14 / 0 | Batas periode, bukan kesalahan sumber; tidak dihitung |
| Arrival di masa depan | 193 | Tidak dihitung; semuanya dari Excel |
| Departure hilang/tidak urut | 885 | Termasuk Arrival tanpa laporan Departure sumber; tidak dihitung |
| Jarak atau speed voyage tidak wajar | 184 | Di luar 1–25 knot; tidak dihitung |
| HSD mesin utama sama dengan ROB HSD | 1 | Dugaan kuat salah salin; tidak dihitung/dilatih |
| MFO hampir nol | 58 | Perlu cek apakah nol benar, pindah jenis BBM, atau tidak terisi; **tetap** dihitung/dilatih |
| Speed At Sea perlu tinjauan | 6 | Dicatat terpisah |
| Konsumsi di luar pola kapal-rute | 122 | L/NM <0,5× atau >1,75× median ≥5 voyage; tetap dihitung |

Hanya **414 dari 1.186 voyage** mempunyai minimal lima pembanding kapal-rute untuk menilai konsumsi; 772 belum dapat dinilai oleh aturan itu. Tidak ditandai bukan berarti normal.

## Verifikasi ulang tiap aturan anomali (24 September 2026)

Keputusan: tanggal masa depan **tetap anomali data**; BBM dikelompokkan **ME / AE / Boiler+Genset**.

| Aturan | Bukti | Verdict |
|---|---|---|
| Arrival di masa depan | 193 baris di DB (maks 2026-12-10); sampel ID 799/801/804/987/989 semuanya `source=excel`. Sync API harian hanya mengambil tanggal lampau, jadi baris masa depan tidak mungkin berasal dari API. | Anomali data asli (isi Excel), bukan salah hitung. Aturan dipertahankan. |
| Jarak/speed tidak wajar | Sampel: ID 76 RUM 150,3 NM ÷ 184,1 jam = 0,8 knot padahal `DURATION AT SEA` sumber = 12,9 jam (≈11,6 knot); ID 273 AKA 217,4 NM ÷ 1,9 jam = 114 knot padahal sumber = 10 jam (≈21,7 knot). Pola umum: durasi Arrival−Departure jauh lebih besar/kecil dari kolom durasi sumber. | Hitungan kita benar; flag menandakan salah pasang Departure (jendela 30 hari) atau waktu tunggu/operasi ikut terhitung. Anomali asli. |
| Konsumsi sama dengan ROB | Pengecekan 4 kolom (M/E & A/E × MFO & HSD vs ROB, ≥10.000 L, selisih <0,01): hanya `M/E HSD CONSUMPTION AT SEA` yang cocok (1 baris). | Cakupan aturan sudah tepat; tidak perlu diperluas. |
| MFO hampir nol | Kapal HSD-only: PBE (167 laporan At Sea, 0 bermuatan MFO), MAN (173/1), PSM (200/0), THT (73/0). Aturan mensyaratkan ≥90% laporan bermuatan MFO, sehingga kapal-kapal ini **tidak mungkin** ter-flag — dibuktikan test `test_hsd_only_vessels_are_listed_and_never_flagged_low_mfo`. | Bukan salah hitung; aturan sudah benar. Kapal HSD-only kini diberi label di UI agar MFO≈0 tidak dibaca sebagai anomali. |
| Konsumsi di luar pola | Basis median hanya berisi voyage valid (baris invalid_speed/suspect_rob_copy/missing_departure sudah dikeluarkan sebelum agregasi; baris low_mfo tetap ikut karena masih dihitung). | Bukan salah hitung. Batas <5 voyage tetap berarti "belum dinilai", kini berlabel di tabel rute. |

## Bukti anomali sampai sel sumber

1. **Kemungkinan ROB tersalin menjadi konsumsi HSD.** DB voyage ID **1256**, VEI, SURABAYA → TARAKAN, Arrival 29 Maret 2026 09:00. Sumber `summary_report_ALL_FIELDS_Arrival.xlsx`, sheet **Report**, baris **1258**. Sel **R1258** (`M/E HSD CONSUMPTION AT SEA`) = **88.901 L**, persis sama dengan **X1258** (`ROB HSD`) = **88.901 L**; jarak **AE1258** = 785,7 NM. Total HSD hasil agregasi DB = **93.712 L**. Ini indikasi, belum bukti definitif salah input; sumber perlu dikonfirmasi. Sistem menandai dan mengecualikannya tanpa mengubah data asal.
2. **MFO nol yang perlu diperiksa, bukan diputuskan salah.** DB voyage ID **2007**, VEI, JAYAPURA → BIAK, Arrival 14 Juli 2026 04:00. Sumber workbook Arrival yang sama, sheet **Report**, baris **2009**: sel **T2009** (`M/E MFO CONSUMPTION AT SEA`) = **0 L**, jarak **AE2009** = 302 NM; total MFO DB 0 L, HSD 15.133 L. Pembanding: `vessel_consumption_20260918_140657.xlsx`, sheet **Sea**, baris **7976** tanggal 13 Juli 2026: sel **D7976** (`me_mfo`) = **11.200 L**, `steam_time` **N7976** = 13 jam, `steam_dist` **O7976** = 179,8 NM. Karena laporan Sea sekitar pukul 12 tidak pasti identik jendela waktunya dengan satu voyage, ini **bukan bukti** Arrival 0 L salah. Harus dikonfirmasi apakah nol berarti tidak memakai MFO, beralih HSD, atau data Arrival tidak lengkap.

SHA-256 workbook Arrival: `b28b7ad452177195d18615267468b27b611c7877d0c4cb5264858640b5e57127`; workbook konsumsi: `15704d11caf8201d005930bc82084ff015fb84ef61c8dd921703727cd696f792`. Beberapa tanggal workbook tersimpan sebagai serial Excel; pelacak memakai zona Asia/Jakarta seperti importer. Nomor baris adalah **baris fisik Excel termasuk header**, bukan ID database.
Ketiga workbook contoh di root bersifat lokal dan diabaikan Git; file-file itu tidak ikut push. Impor ulang pada clone baru membutuhkan salinan workbook yang sama atau sinkronisasi API. `ship-particular.csv` juga lokal dan tidak ikut push; tanpa file ini pembandingan spesifikasi kapal menjadi tidak tersedia, tetapi analisis utama tetap berjalan.

## Daftar seluruh 58 MFO hampir nol

Aturan: MFO voyage ≤100 L, jarak ≥100 NM, kapal memiliki ≥20 laporan At Sea pada periode sama dan ≥90% di antaranya mencatat MFO >100 L. Semua lokasi di bawah berada di workbook Arrival, sheet **Report**. Ini **indikasi untuk verifikasi**, bukan 58 kesalahan yang terbukti. Daftar dapat dibuat ulang dengan `docker compose exec -T app php scripts/trace_maritime_source.php --low-mfo`.

| Baris Excel | DB ID | Kapal | Arrival (WIB) | Rute | MFO (L) | HSD (L) |
|---:|---:|---|---|---|---:|---:|
| 71 | 70 | RUM | 2025-09-26 13:24:00 | JAKARTA → KETAPANG | 37 | 1704 |
| 253 | 251 | RAH | 2025-10-21 06:54:00 | SEMARANG → JAKARTA | 0 | 1193 |
| 297 | 295 | RAH | 2025-10-27 12:00:00 | TANJUNG PRIOK → SAMARINDA | 0 | 871 |
| 429 | 426 | RET | 2025-11-14 12:42:00 | SURABAYA → SAMARINDA | 60 | 1596 |
| 431 | 428 | MAG | 2025-11-15 12:00:00 | JAKARTA → SURABAYA | 0 | 822 |
| 485 | 482 | ASG | 2025-11-22 13:36:00 | SAMARINDA → JAKARTA | 0 | 945 |
| 489 | 486 | REN | 2025-11-22 21:00:00 | BANJARMASIN → SURABAYA | 0 | 4212 |
| 532 | 530 | RUM | 2025-11-29 13:35:00 | KETAPANG → PONTIANAK | 0 | 1286 |
| 654 | 651 | MAG | 2025-12-18 12:42:00 | SURABAYA → PALU | 0 | 1331 |
| 734 | 731 | RAH | 2025-12-30 12:12:00 | SAMARINDA → SURABAYA | 0 | 225 |
| 1273 | 1271 | HAY | 2026-01-04 18:30:00 | MERAUKE → TIMIKA | 0 | 547 |
| 1896 | 1894 | RAH | 2026-01-07 18:30:00 | SAMARINDA → SURABAYA | 0 | 2114 |
| 838 | 835 | REN | 2026-01-14 12:48:00 | KETAPANG → PONTIANAK | 66 | 445 |
| 912 | 907 | RET | 2026-01-26 12:48:00 | SAMARINDA → SURABAYA | 67 | 1908 |
| 923 | 918 | ASG | 2026-01-29 12:00:00 | BANJARMASIN → JAKARTA | 0 | 2544 |
| 2223 | 2220 | HAS | 2026-02-08 17:12:00 | MAKASSAR → SURABAYA | 0 | 9783 |
| 1058 | 1056 | RAH | 2026-02-21 11:36:00 | TIMIKA → SURABAYA | 0 | 708 |
| 1098 | 1096 | OSA | 2026-02-27 12:36:00 | JAKARTA → BANJARMASIN | 0 | 304 |
| 1198 | 1196 | OSA | 2026-03-16 11:54:00 | JAKARTA → BANJARMASIN | 0 | 591 |
| 1925 | 1923 | RAH | 2026-04-07 19:30:00 | SURABAYA → SAMARINDA | 0 | 2106 |
| 1343 | 1340 | RAH | 2026-04-15 11:30:00 | SURABAYA → BALIKPAPAN | 0 | 2107 |
| 1412 | 1409 | OSA | 2026-04-27 12:30:00 | JAKARTA → BANJARMASIN | 0 | 546 |
| 1949 | 1947 | KLE | 2026-05-07 19:42:00 | JAKARTA → BALIKPAPAN | 0 | 750 |
| 1550 | 1548 | RAH | 2026-05-20 11:48:00 | SAMARINDA → SURABAYA | 0 | 1515 |
| 1555 | 1553 | REN | 2026-05-20 12:30:00 | PONTIANAK → JAKARTA | 0 | 3453 |
| 1579 | 1577 | ASG | 2026-05-25 13:18:00 | BANJARMASIN → JAKARTA | 0 | 1902 |
| 1608 | 1606 | RUM | 2026-05-30 11:54:00 | JAKARTA → KETAPANG | 0 | 1603 |
| 1662 | 1660 | RAH | 2026-06-06 15:30:00 | SURABAYA → SAMARINDA | 0 | 1695 |
| 2606 | 2604 | TIT | 2026-06-09 23:30:00 | AMBON → TUAL | 12 | 953 |
| 1728 | 1726 | RUM | 2026-06-13 10:42:00 | PONTIANAK → JAKARTA | 0 | 2143 |
| 1814 | 1812 | BKU | 2026-06-21 18:06:00 | MAKASSAR → TANGKIANG | 0 | 1463 |
| 1889 | 1887 | OSA | 2026-06-30 21:24:00 | SURABAYA → MAKASSAR | 0 | 4550 |
| 1959 | 1957 | HAS | 2026-07-07 22:42:00 | SURABAYA → MAKASSAR | 9 | 4170 |
| 2007 | 2005 | OSA | 2026-07-13 16:00:00 | KENDARI → SURABAYA | 0 | 1989 |
| 2009 | 2007 | VEI | 2026-07-14 04:00:00 | JAYAPURA → BIAK | 0 | 15133 |
| 2017 | 2015 | RAH | 2026-07-14 09:54:00 | SAMARINDA → SURABAYA | 0 | 982 |
| 2047 | 2045 | RUM | 2026-07-17 07:30:00 | PONTIANAK → JAKARTA | 0 | 9468 |
| 2046 | 2044 | RAH | 2026-07-17 12:00:00 | SURABAYA → SAMARINDA | 0 | 1755 |
| 2090 | 2088 | HAS | 2026-07-21 20:36:00 | TIMIKA → MERAUKE | 0 | 5711 |
| 2094 | 2092 | MAG | 2026-07-22 12:42:00 | MAKASSAR → SAMARINDA | 0 | 540 |
| 2168 | 2165 | VEI | 2026-07-29 04:00:00 | JAKARTA → MAKASSAR | 0 | 15631 |
| 2198 | 2195 | RAH | 2026-07-31 11:30:00 | SURABAYA → BALIKPAPAN | 0 | 246 |
| 2364 | 2361 | HAS | 2026-08-14 18:36:00 | MAKASSAR → TIMIKA | 0 | 4754 |
| 2362 | 2359 | TIT | 2026-08-14 22:00:00 | AMBON → KAIMANA | 16 | 981 |
| 2389 | 2386 | TIT | 2026-08-16 19:48:00 | KAIMANA → FAK FAK | 6 | 1330 |
| 2417 | 2414 | PRI | 2026-08-19 14:42:00 | BERAU → SURABAYA | 0 | 2955 |
| 2430 | 2427 | TIT | 2026-08-21 02:30:00 | FAKFAK → AMBON | 11 | 1837 |
| 2455 | 2452 | ASN | 2026-08-23 09:30:00 | PALU → SURABAYA | 0 | 1108 |
| 2488 | 2485 | MAG | 2026-08-26 09:29:00 | BATULICIN → SURABAYA | 0 | 1003 |
| 2490 | 2487 | PNN | 2026-08-26 15:12:00 | BANJARMASIN → JAKARTA | 85 | 1432 |
| 2540 | 2538 | PRA | 2026-08-30 13:00:00 | JAKARTA → BATAM | 80 | 496 |
| 2538 | 2536 | TIT | 2026-08-31 04:00:00 | FAKFAK → AMBON | 12 | 1813 |
| 1309 | 1307 | VEI | 2026-09-04 10:30:00 | NUNUKAN → SURABAYA | 0 | 11748 |
| 2640 | 2638 | BGI | 2026-09-09 21:30:00 | JAKARTA → BANJARMASIN | 13 | 311 |
| 2692 | 2690 | PRI | 2026-09-15 10:42:00 | BERAU → SURABAYA | 0 | 2351 |
| 2691 | 2689 | ASN | 2026-09-15 12:30:00 | SURABAY → BANJARMASIN | 25 | 2322 |
| 2706 | 2704 | RUM | 2026-09-16 14:36:00 | PONTIANAK → JAKARTA | 0 | 2764 |
| 2716 | 2714 | OGA | 2026-09-17 07:24:00 | JAKARTA → SURABAYA | 25 | 1150 |

## Akar masalah pairing (ditemukan 24 September 2026)

**Satu Departure dipakai banyak Arrival.** `matchingDeparture` lama memilih Departure terbaru ≤ Arrival tanpa menandai terpakai: 292 Departure dipakai >1 Arrival (654 voyage, 362 di antaranya Arrival non-pertama). Contoh: departure RUM KETAPANG 19-09-2026 16:48 dipakai ID 20 (tiba 20-09, 10,6 knot, benar) DAN ID 76 (tiba 27-09, 0,8 knot, salah). Ini menjelaskan mayoritas flag `invalid_speed` — salah kita, bukan human error.

**Perbaikan:** `app/Services/VoyageMatcher.php` (matching kronologis eksklusif, jendela 30 hari) dipakai importer Excel dan sync API. Setelah import ulang: grup dipakai-ulang 292 → 3 (654 → 6 voyage); contoh ID 76 kini jujur tanpa pasangan. `invalid_speed` 317 → 184; sisanya pola serupa (waktu tunggu/operasi atau pasangan tak tersedia) dan tetap di-flag.

**Validasi independen vs DVS:** `php scripts/validate_pairs_dvs.php` → 137/162 voyage Juli 2026 selaras dengan port call DVS (±36 jam, 84,6%, konservatif karena 5 contoh tak selaras berangkat Juni di luar cakupan etd DVS).

**Forensik tanggal:** isi workbook teramati = string `d-m-Y H:i` (1631 Arrival, 1610 Departure), serial Excel numerik (1094/1059), ISO `tanggal` — semuanya ditangani importer; tidak ada kesalahan parse sistematis. Format tanggal-only (`d/m/Y` tanpa jam) ditambahkan sebagai pertahanan. Dugaan "human error format tanggal" massal **tidak terbukti**; yang terbukti human error di data: 193 Arrival masa depan di Excel, 1 salin-ROB, MFO nol yang perlu konfirmasi.

**DVS (`data-dvs-2tahun.xls`, lokal, tidak di-commit):** 1.145 port call (eta/etb/etd `d/m/Y H:i` tegas, from_port kode UN seperti IDBTW, rute kumulatif, nomor voyage `NN/YYYY`, 76 kapal, overlap 60/62 kapal DB). Cakupan aktual ± Juni–Agustus 2026. Kolom VOYAGE workbook Departure campur aduk (`10`, `25/PRA/2025`, `27/2025`, serial `45992`) sehingga pairing nomor-voyage belum dapat diandalkan — pencocokan kronologis eksklusif tetap dipakai.

## Pertanyaan untuk mentor (tertunda verifikasi wifi perusahaan)

1. **Mapping report_id noon — sudah terkonfirmasi**: 12=Departure, 13=Arrival sesuai `reportname` pada respons asli. Ini bukan lagi pertanyaan terbuka. Mapping tetap konfigurabel (`BUNKER_NOON_DEPARTURE_ID`, `BUNKER_NOON_ARRIVAL_ID`, `BUNKER_SEA_REPORT_ID`, `BUNKER_PORT_REPORT_ID`).
2. **Normalisasi nomor voyage**: format DVS `NN/YYYY` vs workbook campur — adakah kanoniknya untuk pairing pasti?
3. **MFO nol**: nol = tidak pakai, alih HSD, atau tak terisi? (Daftar 58 baris di atas + KLE/VEI/TIT sebagai contoh HSD-dominan.)
4. **ROB vs konsumsi**: kolom resmi pembelian + cadangan operasional dihitung bagaimana?
5. **Checklist saat wifi tersedia**: (a) `bunker:sync-daily --date=HARI_INI` dan `--month` + lihat progress di console dan widget "Sinkron API terakhir"; (b) bandingkan 1 kapal (cth TIT) API vs Excel; (c) pastikan `sync_progress` terisi `done`; (d) API hanya untuk tanggal lampau — pastikan tak ada arrival masa depan baru dari API.

## Format API EAV (terkonfirmasi dari respons asli 24 September 2026)

Setiap baris = satu atribut: `{baseline, fieldid, fieldname, reportname, tanggal, value, vesselid}`.
Contoh `report_id=13` → `reportname: "ARRIVAL REPORT"` — dengan ini mapping **12=Departure, 13=Arrival terbukti benar** dari dua sisi (payload tersimpan + respons live).

- Satu laporan logis = banyak baris dengan `(vesselid, tanggal, reportname)` sama; `tanggal` = waktu submit (`2026-09-18T01:50:04Z`), bukan tanggal kejadian.
- Nama field sama dengan header Excel (`DEPARTURE PORT`, `ARRIVAL DATE`, `ROB HSD`...), plus field baru (sounding, TOTAL WBT).
- Duplikat atribut ada (`ARRIVAL DATE` 3× nilai sama; `FULL AWAY` 3×).
- Nama field API bisa berekor spasi (`"DATE "`, `"M/E HSD CONSUMPTION AT MANEUVERING "`) — dipangkas saat pivot agar BBM manuver ikut terhitung; tanpa ini total HSD voyage dari API kekurangan.
- `App\Services\Eav::pivot()` melipatnya menjadi record datar per laporan (duplikat: nilai terakhir menang; alias huruf-kecil ditambahkan agar lolos ke agregat harian); baris non-EAV diteruskan apa adanya. Dipakai kedua endpoint (noon + bunker-analysis).
- Kasus 14:32 "238 fetched, 0 stored": respons berisi atribut terpisah sehingga parser lama (mencari kolom datar) membuang semua; setelah pivot, bentuk yang sama tersimpan 1 voyage per laporan (dibuktikan test `test_eav_noon_response_stores_single_arrival`).
- Endpoint harian (`get-bunker-analysis`, file `bunker14/16.json` 01/08/2026): record DATAR (bukan EAV), kunci huruf-kecil persis kolom DB (`me_mfo`, `steam_dist`, `ship_speed`...), 36 sea (35 kapal) + 30 port (29 kapal); kapal ganda dijumlahkan agregat. `ship_speed` terisi di sea (terukur, cth 142,4/23,5=6,06 ✓) dan kosong di port (wajar). Kelebihan kolom (load mesin, rpm, reefer, crane, excess, baseline) tersimpan di `raw_payload`.
- Uji end-to-end file asli: noon 10 departures (4 baru) + 7 arrivals (1 baru); daily 29 port + 35 sea (1 baru) — sisanya menimpa baris Excel yang sama (konsisten). Voyage API pertama (THT KETAPANG→JAKARTA) jujur ter-flag speed dan tampil di anomali + penjelajah.

## Cara verifikasi dan tindak lanjut

```powershell
docker compose exec -T app php scripts/trace_maritime_source.php summary_report_ALL_FIELDS_Arrival.xlsx Report VEI '29-03-2026 09:00'
docker compose exec -T app php scripts/trace_maritime_source.php summary_report_ALL_FIELDS_Arrival.xlsx Report VEI '14-07-2026 04:00'
docker compose exec -T app php scripts/trace_maritime_source.php vessel_consumption_20260918_140657.xlsx Sea VEI 2026-07-13
docker compose exec -T app php scripts/trace_maritime_source.php --low-mfo
docker compose exec -T forecast python benchmark_voyage.py
docker compose exec -T forecast python -m unittest test_voyage test_daily
docker compose exec -T app php artisan test
docker compose ps
```

Saat audit diperbarui, 32 tes Laravel (196 asersi) dan 4 tes Python lulus, Blade berhasil dikompilasi, daftar 58 baris MFO cocok dengan pelacak workbook, dan validasi DVS 84,6%. Container aplikasi/forecast/scheduler/nginx sudah direstart dan sehat; percobaan rebuild image berhenti karena unduhan paket Composer terakhir macet di 99%. Kode tetap aktif lewat bind mount dan model terlatih tersimpan di volume Docker. Tindak lanjut: konfirmasi apakah pasangan Departure kandidat memang voyage yang sama; konfirmasi arti nilai nol dan kasus ROB tersalin; cocokkan definisi konsumsi Arrival vs At Sea beserta periode pukul 12; validasi ulang saat data API tersedia per kapal/rute dan cakupan P90. API laporan harian yang lama menyimpan agregat per kapal/tanggal/sesi, tetapi tidak selalu payload mentah sehingga kolom sumber lengkap di penjelajah hanya terjamin untuk impor Excel. Data cuaca/muatan/draft baru berguna bila terkait waktu dan posisi voyage. Sampai semua ini terpenuhi, status **belum layak pembelian otomatis** harus dipertahankan.
