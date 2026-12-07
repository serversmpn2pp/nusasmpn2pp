# Monitoring TV Ujian Terpusat

## Aktivasi

1. Login sebagai administrator pada browser komputer yang tersambung ke TV.
2. Buka **Pusat CBT > Monitoring TV ujian**, atau **Kehadiran > Monitoring TV** (`/perangkat-monitoring?jenis=ujian`).
3. Pilih cakupan **Ujian terpusat** atau **Aktivitas siswa dan ujian terpusat**, serta kegiatan ujian yang diizinkan.
4. Konfirmasi lokasi terbatas guru, aktifkan browser, lalu pilih **Buka TV ujian**. Tab baru membuka `/monitoring-ujian-tv`.
5. Keluar akun admin pada tab pengaturan. Aktivasi TV tidak ikut berakhir.
6. Gunakan layar penuh/F11. Tab **Semua Ruang Aktif** terbuka secara bawaan; buka **Per Jadwal** untuk memilih satu paket atau melihat riwayat.

**Semua Ruang Aktif** menampilkan paket yang berjalan bersamaan dalam kegiatan yang diizinkan. Kartu dikelompokkan menurut tingkat dan mapel/jadwal. Ringkasan menghitung ruang, peserta di ruang, peserta yang mengumpulkan, serta jumlah ruang yang perlu perhatian. Kartu tetap di tempat dan dapat diklik untuk membuka rincian. Tata letak 13 ruang diuji dalam satu layar Full HD; layar kecil mengizinkan gulir.

**Per Jadwal** mempertahankan grafik, daftar perhatian/aktivitas, pilihan paket/sesi, serta mode **Ringkasan** dan **Detail ruang**. Mode detail menampilkan meja, nama, kelas, status, presensi ujian, jawaban tersimpan, sisa waktu, tambahan waktu, dan komunikasi terakhir.

Tab yang sedang dibuka diperbarui setiap **5 detik** tanpa reload. Khusus Per Jadwal, daftar berganti halaman setiap 15 detik; dalam mode detail seluruh halaman peserta satu ruang ditampilkan sebelum pindah ruang. Memilih ruang manual menonaktifkan pergiliran ruang; checkbox **Bergilir** mengaktifkannya lagi. Halaman peserta tetap berganti untuk daftar panjang.

## Statistik Nilai

- Buka **Statistik Nilai** di TV dan pilih ujian yang sudah berakhir. Otomatis memilih slot selesai terbaru dalam kegiatan yang diizinkan. Paket dengan mapel, tanggal, dan jam mulai yang sama dapat dibandingkan antartingkat; tiap paket baru masuk setelah jam selesainya sendiri. TV tidak berganti tab otomatis.
- **Per Tingkat** menghitung semua peserta dengan nilai siap pada paket tingkat tersebut. **Per Kelas** mengikuti kelas asal peserta, bukan ruang. Rata-rata tingkat adalah rata-rata nilai peserta, bukan rata-rata dari rata-rata kelas.
- Kartu memuat tertinggi, rata-rata, terendah, jumlah nilai siap, koreksi tertunda, susulan, dan peserta lain tanpa nilai. Grafik menunjukkan banyaknya peserta per rentang. Persentase mencapai KKM memakai nilai siap sebagai pembagi dan hanya tampil bila KKM paket diatur.
- Skor yang masih perlu dikoreksi atau belum tersedia tidak dianggap nol. Nilai nol yang sah tetap dihitung. **Sementara** berarti paket belum difinalisasi; **Final** berarti panitia telah memfinalisasi, bukan berarti nilai sudah dipublikasikan atau semua susulan selesai.
- Polling TV hanya menerima ringkasan, tanpa nama, nilai individu, atau jawaban. Jika nilai siap dalam satu kelompok kurang dari tiga, angka, sebaran, dan peringkat kelompok belum ditampilkan.
- Tekan **Lihat peringkat** pada kartu tingkat atau kelas untuk membuka modal berisi 5 teratas, jeda jumlah siswa yang tidak ditampilkan, dan 3 terbawah. Urutan asli dipertahankan, nilai sama ditandai **Seri**, dan kelompok kecil tidak menampilkan nama yang sama dua kali. Nilai individu diambil hanya saat modal dibuka, tanpa cache. Menutup modal, berganti cakupan, atau mencabut aktivasi layar membersihkan rincian.
- Modal memerlukan perangkat TV aktif dan akun web yang berizin melihat hasil. Jika belum masuk, **Masuk NUSA** membuka tab login; kembali ke TV dan tekan **Periksa lagi**. Guru mapel hanya bisa membuka peringkat kelas yang diampu. Peringkat seluruh tingkat hanya tersedia apabila semua kelas pada paket itu dapat dilihat oleh akun tersebut.
- Di web, buka paket dari **Ujian Terpusat > Nilai & Hasil** atau **Paket Soal Terpusat > Lihat nilai**. Pada **Rekap hasil CBT**, klik **Tertinggi**, **Terendah**, atau rentang pada **Sebaran nilai CBT** untuk melihat rincian. Seluruh siswa dengan nilai seri ikut tampil dalam cakupan kelas/sesi yang dipilih. Login serta izin Hasil Ujian tetap berlaku; guru mapel hanya menerima kelas yang diampu.

## Modal Rincian

- Kartu Peserta terdaftar, Mengerjakan, Selesai, Belum mulai, Tidak hadir, dan Perlu perhatian membuka modal dengan filter status yang sesuai. Belum mulai mencakup belum hadir serta hadir tetapi belum mulai; bukan peserta nonaktif atau terblokir.
- Klik kartu ruang untuk melihat peserta ruang tersebut sebagai modal, tanpa mengubah mode layar utama. Mode Detail ruang dan pilihan pergilirannya tetap tersedia. Ikon rincian pada workspace mengikuti ruang yang sedang dipilih ketika mode detail aktif.
- Ikon pada panel perhatian dan grafik membuka rincian peserta yang relevan. Klik nama peserta pada daftar perhatian atau tabel detail ruang untuk membuka rincian satu peserta. Reset filter menampilkan seluruh peserta dari jadwal/sesi yang sama.
- Modal memuat nama, kelas, ruang, meja, sesi, status, presensi ujian, batas/sisa waktu, tambahan waktu, komunikasi terakhir, dan indikator pemeriksaan. Tidak menambahkan isi jawaban, progres jawaban, skor, nilai, atau token ke dalam modal. Presensi ujian tetap dibedakan dari status pengerjaan.
- Pencarian nama, filter ruang, kelas, status, dan paginasi 20 baris dikerjakan pada snapshot yang sudah diterima. Pada Semua Ruang Aktif, daftar nama dikirim hanya setelah sebuah ruang diklik dan hanya berisi ruang tersebut. Polling yang sama memperbarui daftar itu sampai modal ditutup. Pada HP, tombol ikon filter membuka/menutup pilihan tambahan.
- Modal aktivitas menampilkan maksimal 20 aktivitas terbaru yang memang tersedia pada snapshot, bukan seluruh riwayat kejadian. Filter ruang dan kelas memakai metadata aktivitas yang telah dibatasi ke peserta jadwal/sesi terpilih. Tidak mengirim catatan atau metadata keamanan mentah.
- Polling 5 detik tetap berjalan, termasuk perubahan status saat modal terbuka. Posisi gulir, filter, halaman, dan fokus tetap dipertahankan; halaman disesuaikan jika jumlah halaman menyusut. Hitung mundur mengikuti waktu server dan tetap berjalan per detik tanpa mengubah batas waktu ujian.
- Rotasi otomatis ruang/daftar dijeda selama modal terbuka. Tutup dengan silang, Escape, atau klik di luar modal untuk kembali ke tampilan yang sama. Fokus tombol dipertahankan saat daftar diperbarui.
- Pergantian tab atau jadwal/sesi, termasuk saat ruang yang dipilih tidak lagi aktif, menutup dan membersihkan modal agar data dari dua konteks tidak tercampur. Koneksi terputus mempertahankan data terakhir dengan peringatan. Pencabutan akses menutup modal, menghapus data/opsi filter, menonaktifkan tombol rincian, dan menghentikan polling.

## Akses dan Privasi

- Perangkat lama tetap bercakupan `siswa`; tidak otomatis mendapat akses ujian. Akses ujian harus diberikan administrator secara eksplisit, terikat satu kegiatan.
- Perangkat khusus ujian tidak dapat membaca monitoring siswa. Pilih `keduanya` bila kedua halaman diperlukan.
- Kepemilikan jadwal/sesi diperiksa sebelum cache; manipulasi ID tidak memberi akses kegiatan lain.
- Hanya administrator aktif, bukan akun siswa/orang tua yang salah diberi role, dapat mengelola perangkat. Izin akun operasional guru/panitia tidak diperluas.
- Cookie terenkripsi HttpOnly, SameSite Strict, host-only, Secure pada HTTPS; hash saja di database. Tidak ada token di URL/localStorage. Aktivasi terpisah dari login dan scanner.
- Endpoint TV tanpa login tidak mengirim nilai individu. Rincian peringkat berizin hanya mengirim urutan, nama, kelas, nilai, dan penanda seri untuk baris yang terlihat. Tidak mengirim pertanyaan, isi jawaban, kunci, token ujian, password, IP, catatan rahasia, atau metadata keamanan mentah.
- Pencabutan menghalangi request berikutnya meskipun cache ada. UI menghapus identitas dan berhenti polling. Aktivasi ulang diikuti reload tab.
- Layar hanya untuk area guru, bukan area publik.

## Arti Data

- Semua Ruang Aktif mengikuti jam server. Jadwal CBT yang siap ditayangkan sejak waktu mulai hingga sebelum waktu selesai; ruang dan sesi yang belum aktif, di luar jamnya, atau dinonaktifkan tidak ikut ditampilkan. Ruang yang sudah selesai dapat tetap terlihat sampai slotnya berakhir.
- Angka gabungan menghitung keikutsertaan peserta yang ditempatkan ke ruang aktif, bukan jumlah siswa unik. Ruang perlu perhatian menghitung ruang yang memiliki minimal satu peserta dengan indikator pemeriksaan.
- Per Jadwal mengambil **satu jadwal/paket**; sesi bisa difilter. Pilihan otomatis memilih paket hari ini: sedang berlangsung, berikutnya, atau terakhir hari ini. Jadwal lain dapat dipilih eksplisit. Asesmen kelas dan jadwal dibatalkan tidak tersedia.
- Presensi adalah **presensi ujian**, bukan scan datang sekolah. Status pengerjaan tetap terpisah.
- Peserta nonaktif termasuk total terdaftar dan persentase selesai. Perlu perhatian merupakan subset, bukan kategori tambahan untuk dijumlahkan.
- Peserta tanpa ruang tetap dihitung pada **Belum ditempatkan** di Per Jadwal. Jika slot sudah berakhir, gunakan Per Jadwal untuk melihat data paket tersebut, termasuk tambahan waktu.
- Jawaban adalah jumlah jawaban non-null tersimpan, dibatasi jumlah soal paket; bukan jawaban benar atau nilai.
- Batas waktu memakai layanan CBT yang sama, termasuk sesi, durasi, susulan, dan tambahan waktu.
- Komunikasi lebih dari 120 detik tanpa pembaruan saat pengerjaan diberi indikator pemeriksaan. Bukan kepastian internet putus atau kecurangan. Tanpa heartbeat, usia sesi/pengerjaan menjadi acuan; kolom komunikasi tetap `-`.
- Aktivitas keamanan memakai label netral; bukan vonis pelanggaran.
- Grafik batang: mengerjakan, selesai, belum mulai per ruang. Grafik garis: akumulasi timestamp selesai per 10 menit dan titik terbaru. Selesai tanpa timestamp valid masuk ringkasan tanpa waktu fiktif di grafik.
- **Selesai mengerjakan bukan finalisasi hasil.**

## Jalur Baca-Saja

`GET /monitoring-ujian-tv` dan `GET /monitoring-ujian-tv/data` memakai perangkat tanpa sesi web. Mode gabungan memakai `mode=aktif` dengan `ruang_id` opsional. Mode Per Jadwal menerima `jadwal_id` dan `sesi_id` opsional. Statistik memakai `mode=statistik` dengan `ujian_nilai` opsional. Mode TV tidak memanggil controller operasional yang menyelesaikan ujian kedaluwarsa atau menjalankan koreksi.

`GET /monitoring-ujian-tv/peringkat` juga memeriksa sesi akun web dan izin melihat hasil. Parameternya `ujian_nilai`, `jadwal_id`, dan `kelas_id` opsional. Rincian tidak masuk payload polling atau cache statistik.

Tidak menutup/membuka sesi, menambah waktu, memblokir, memberi poin, mengoreksi jawaban, atau memfinalisasi hasil. Pembaruan pendukung hanya waktu terakhir perangkat terhubung, maksimal sekali per menit.

Snapshot dibagi antarlayar dalam jendela maksimal 5 detik. Semua Ruang Aktif memakai satu kunci cache tetap per kegiatan, termasuk saat modal dibuka; Per Jadwal memakai kunci kegiatan/jadwal/sesi. Statistik menyimpan ringkasan saja dengan kunci stabil per slot dan cakupan paket yang sudah berakhir, tanpa kunci baru setiap polling. Batas 240 request/menit per IP. Polling tanpa tumpang tindih, timeout 4,5 detik; offline mempertahankan data terakhir dengan peringatan dan waktu pembaruan.

## Setelah Pull

```sh
php artisan migrate --force
php artisan optimize:clear
```

Tidak memerlukan seeder, worker tambahan, npm build, atau APK baru. Migrasi hanya menambah `cakupan` dan `kegiatan_ujian_cbt_id` pada `perangkat_monitoring`, tanpa mengubah peserta/hasil/jadwal. Browser TV lama perlu diperbarui aktivasinya hanya bila akan diberi akses ujian.

Pembaruan Semua Ruang Aktif, Statistik Nilai, dan modal peringkat tidak memerlukan migrasi, perubahan role, aktivasi ulang, atau AAB baru. Bila monitoring TV ujian sudah terpasang, cukup `php artisan optimize:clear` setelah pull dan muat ulang tab TV sekali untuk mengambil aset terbaru.

## Verifikasi

- `tests/Feature/MonitoringTvUjianTest.php`: aktivasi, logout, cakupan, isolasi kegiatan/jadwal/sesi, presensi ujian, kerahasiaan payload, progres, tambahan waktu, pembacaan tanpa perubahan peserta, pencabutan, kosong dan query terbatas.
- `tests/Browser/monitoring-ujian-tv.mjs`: enam viewport, grafik nonblank, mode ringkasan/detail, pergiliran peserta/ruang, pilihan manual, polling, filter, tanpa request tumpang tindih/POST, offline/pulih, aktivitas baru dan pembersihan data saat dicabut. Fixture siswa sintetis SQLite.
- `tests/Browser/monitoring-ujian-tv-rincian.mjs`: enam viewport, seluruh kartu status, modal ruang/peserta/aktivitas, filter kelas/status/ruang tanpa penempatan, pencarian aman, paginasi, timer, fokus/posisi gulir, koneksi gagal/pulih, pergantian jadwal, kondisi kosong dan pencabutan akses. Tidak melakukan perubahan data ujian.
- `tests/Browser/monitoring-ujian-tv-aktif.mjs`: dua tingkat, 13 ruang Full HD, ukuran laptop/HP, modal ruang dengan polling, transisi slot, pergantian tab, dan pencabutan akses.
- `tests/Browser/monitoring-ujian-tv-statistik.mjs`: sebelum dan sesudah slot selesai, dua mode statistik, grafik, pembaruan, modal peringkat, login dan izin kelas, pembersihan saat modal ditutup atau akses dicabut, serta modal nilai seri di halaman hasil web.

```powershell
$env:NUSA_CAPTURE_EXAM_TV='1'
php -d memory_limit=512M vendor/phpunit/phpunit/phpunit tests/Feature/MonitoringTvUjianTest.php
$env:PLAYWRIGHT_MODULE='PATH/node_modules/playwright/index.mjs'
$env:PLAYWRIGHT_CHANNEL='msedge'
node tests/Browser/monitoring-ujian-tv.mjs
node tests/Browser/monitoring-ujian-tv-rincian.mjs
node tests/Browser/monitoring-ujian-tv-aktif.mjs
node tests/Browser/monitoring-ujian-tv-statistik.mjs
```
