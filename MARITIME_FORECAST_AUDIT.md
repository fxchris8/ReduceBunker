# Audit Maritime Analysis dan Forecast Bunker

Snapshot: 24 September 2026 (WIB), database Docker lokal. Angka berubah bila impor/API atau filter tanggal berubah. Dokumen ini mencatat bukti dan batasnya; workbook sumber tidak dikoreksi.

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

1. **Mapping report_id noon**: kode memakai 12=Departure, 13=Arrival (sesuai README dan EAV `reportname` di Excel). Konfirmasi dari sisi API: request `report_id=13` untuk TIT mengembalikan Arrival atau Departure? Mapping kini konfigurabel (`BUNKER_NOON_DEPARTURE_ID`, `BUNKER_NOON_ARRIVAL_ID`, `BUNKER_SEA_REPORT_ID`, `BUNKER_PORT_REPORT_ID`) agar koreksi tak perlu ubah kode.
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
