# Analisis Maritim Bunker

Istilah untuk membaca laporan kapal dan menghasilkan ringkasan konsumsi yang dapat ditelusuri. Angka laporan, kandidat pencocokan, dan kesimpulan operasional adalah hal yang berbeda.

## Language

**Catatan kru (REMARKS)**:
Informasi bebas tentang operasi, pekerjaan rutin, pengukuran, atau koreksi laporan. Istilah yang belum dipetakan bukan bukti anomali.
_Avoid_: Warning otomatis, kode tidak valid

**FWE**:
Finished with engines: penggunaan mesin untuk manuver selesai; bukan pernyataan bahwa semua mesin bantu dan konsumsi kapal berhenti.

**Slip propeller**:
Selisih jarak aktual terhadap jarak teoritis baling-baling, umumnya dinyatakan dalam persen. Nilai negatif dapat terjadi karena arus atau angin searah dan tidak sendirian membuktikan kesalahan atau kerusakan.

**Perjalanan antarpelabuhan**:
Satu perjalanan dari pelabuhan asal ke pelabuhan tujuan, misalnya Surabaya → Makassar. Dalam analisis, perjalanan disusun dari Arrival dan kandidat Departure kapal yang sama; kecocokan keduanya masih perlu verifikasi.
_Avoid_: Leg sebagai label pembaca awam, voyage bisnis yang sudah terverifikasi

**Kandidat pasangan**:
Departure dan Arrival yang cocok berdasarkan aturan laporan yang tersedia, tetapi identitas segmennya belum dikonfirmasi secara independen.
_Avoid_: Pasangan pasti, tidak ada tebakan

**Rangkaian perjalanan (perkiraan)**:
Beberapa perjalanan antarpelabuhan yang tampak tersambung berdasarkan pelabuhan dan waktu. Contoh: Surabaya → Makassar → Timika terdiri dari dua perjalanan antarpelabuhan. Pengelompokan ini belum tentu sama dengan voyage komersial.
_Avoid_: Trip atau voyage resmi yang sudah terverifikasi

**Nomor voyage sumber**:
Nomor perjalanan yang ditulis dalam laporan kapal. Satu nomor dapat muncul pada beberapa perjalanan antarpelabuhan; aturan penomoran dan cakupannya perlu dikonfirmasi kepada mentor.

**Waktu berangkat–tiba (durasi kalender perjalanan)**:
Selang waktu antara FULL AWAY Departure dan ARRIVAL DATE; dapat mencakup menunggu dan operasi selain layar.
_Avoid_: Jam layar murni, jam idle terbukti

**Jam layar dilaporkan**:
Nilai DURATION AT SEA (HOURS) atau steam_time dari sumber; jendela laporan harus cocok sebelum membandingkan atau menjumlahkannya.

**Speed sumber**:
Nilai ship_speed yang dikirim laporan, berbeda dari speed turunan jarak dibagi waktu.

**ROB**:
Sisa bahan bakar di kapal pada saat pengukuran; perubahan ROB bukan bukti pembelian atau konsumsi tanpa catatan operasi terkait.

**Versi laporan terbaru**:
Isian terakhir untuk kapal, tanggal laporan, dan kondisi yang sama (di laut atau di pelabuhan). Versi ini menggantikan isian sebelumnya, bukan ditambahkan ke dalam total; adanya revisi bukan kesalahan data.

**Reefer**:
Kontainer berpendingin yang memerlukan listrik. Jumlah reefer yang tercatat berulang pada laporan harian bukan jumlah kontainer unik; arti dan satuan kolom perhitungannya perlu dipastikan sebelum menjadi konsumsi BBM.

**Ton-mil laut muatan**:
Berat muatan dalam ton dikali jarak pelayaran dalam mil laut. Mengangkut 10 ton sejauh 100 mil laut menghasilkan 1.000 ton-mil laut; TOTAL WBT belum dapat dianggap sebagai berat muatan.

**TOTAL WBT**:
Field numerik pada Arrival yang definisi dan satuannya belum dikonfirmasi pada proyek ini.
_Avoid_: Muatan terverifikasi, ton-mile kargo

**Indikasi untuk verifikasi**:
Ketidakselarasan atau pola yang patut diperiksa pada sumber, bukan kesalahan data atau pemborosan yang sudah terbukti.
_Avoid_: Vonis salah input, kapal boros, kerusakan mesin

**BBM per jarak (intensitas konsumsi, L/NM)**:
Volume konsumsi dibagi jarak yang dilaporkan untuk kelompok perjalanan antarpelabuhan yang sama; tidak sendirian membuktikan efisiensi kapal atau peluang penghematan.

**Pemakaian setara per 100 mil laut**:
Cara membaca tingkat BBM per jarak pada perjalanan yang sudah terjadi dalam jumlah liter yang mudah dibayangkan. Bukan prediksi bahwa satu perjalanan sepanjang 100 mil laut akan memakai jumlah tersebut.
_Avoid_: Jumlah BBM yang aman dibeli, kebutuhan pasti rencana perjalanan

**Rentang historis perjalanan**:
Gambaran perbedaan jarak, waktu, kecepatan, atau pemakaian BBM di antara perjalanan pada pilihan kapal, rute, dan periode yang sama. Tidak menyamakan muatan dan kondisi operasi; rentang masa lalu tidak menjamin batas kebutuhan perjalanan berikutnya.
_Avoid_: Jaminan 80% perjalanan berikutnya, batas boros, peluang data salah

**Lokasi terakhir dilaporkan**:
Posisi atau tempat yang tercatat pada laporan terakhir yang tersedia. Tidak menunjukkan posisi kapal saat ini secara real-time.

**Rata-rata jarak per perjalanan**:
Total jarak seluruh perjalanan antarpelabuhan yang dihitung dibagi jumlah perjalanan pada kelompok yang sama. Setiap perjalanan mendapat bobot sama; bukan jarak terpendek antar kota atau jarak rute peta.

**Nama pelabuhan baku**:
Nama yang menyatukan variasi huruf, spasi, dan salah eja yang secara eksplisit dianggap sama. Anchorage, terminal, penyimpangan rute, dan kode singkatan yang belum dikonfirmasi tetap dibedakan. Nama asli laporan tetap menjadi bukti sumber.
