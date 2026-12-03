# Panduan Penggunaan Dental Presence

Dental Presence adalah aplikasi presensi digital **Yayasan Hang Tuah — SMK Dental Asisten Sekesal Jakarta**. Panduan ini menjelaskan penggunaan dashboard **Admin/Pengelola**, **Guru**, dan **Siswa**.

## Konfigurasi database

Salin `.env.example` menjadi `.env`, lalu isi kredensial database:

```bash
cp .env.example .env
```

`config/config.php` membaca `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASSWORD`, dan `DB_NAME` dari `.env`. File `.env` tidak boleh di-commit karena berisi rahasia.

## Membuka aplikasi

1. Jalankan aplikasi melalui alamat yang disediakan sekolah atau administrator.
2. Gunakan halaman masuk sesuai peran:
   - **Admin/Pengelola:** buka `app/login/admin/login.php`.
   - **Siswa:** buka `app/login/student/login.php` atau `student/`.
3. Masukkan ID login atau Nomor Siswa dan kata sandi yang diberikan oleh administrator.
4. Pilih **Ingat saya** hanya jika perangkat yang digunakan bersifat pribadi.

Jika aplikasi dijalankan secara lokal dengan XAMPP, akses melalui `http://localhost/Dental-Presence/`. Fitur pemindaian kamera memerlukan koneksi aman (`https`) atau `localhost`, serta izin kamera dari browser.

## Panduan Admin/Pengelola

### 1. Melihat ringkasan

Setelah masuk, halaman **Dashboard** menampilkan ringkasan presensi hari ini, statistik siswa, statistik per kelas, dan aktivitas presensi terbaru.

### 2. Mengelola data

Gunakan menu **Pengaturan** untuk mengelola data aplikasi:

- **Pengaturan Pengguna:** tambah dan kelola akun pengguna.
- **Pengaturan Siswa:** tambah dan kelola data siswa. Tersedia template untuk input siswa dan fitur naik kelas.
- **Pengaturan Kelas:** kelola kelas dan penanggung jawabnya.
- **Pengaturan Mata Pelajaran:** kelola mata pelajaran.
- **Guru Pengampu dan Kelas:** atur pengampu mata pelajaran untuk kelas.
- **Pengaturan Jadwal:** kelola hari, mata pelajaran, guru, kelas, dan durasi jadwal.

Pada halaman pengaturan, gunakan kolom pencarian untuk menemukan data dan tombol **Tambah** untuk memasukkan data baru. Ikuti petunjuk pada formulir yang ditampilkan.

### 3. Memantau presensi

- Buka **Pemantauan Siswa** untuk melihat rekap kehadiran per siswa. Cari nama siswa, pilih kelas, dan tentukan periode 7 hari, 30 hari, atau semester ini.
- Buka **Pemantauan Kelas** untuk membandingkan kehadiran kelas pada tanggal yang dipilih.
- Buka **Absensi Siswa** untuk melihat catatan presensi. Gunakan pencarian, tanggal, kelas, dan status untuk menyaring data.
- Akun dengan peran **Admin** dapat memilih **Mode Guru** dan kembali ke **Mode Admin** melalui tombol di bagian atas dashboard. Dalam Mode Guru, admin dapat membuka absensi manual untuk semua kelas aktif.
- Guru dapat mencatat absensi manual pada kelas yang menjadi tanggung jawabnya atau kelas yang diajar, tanpa harus memiliki jadwal pelajaran pada hari tersebut. Waktu masuk manual menggunakan waktu saat absensi disimpan.

Status yang ditampilkan meliputi **Hadir**, **Terlambat**, **Izin**, **Sakit**, dan **Tanpa Keterangan**. Waktu masuk setelah pukul 06.30 ditampilkan sebagai terlambat; status yang disimpan di basis data tetap **hadir**.

### 4. Membuat laporan

1. Buka menu **Laporan**.
2. Pilih jenis laporan, periode (harian, mingguan, bulanan, atau per semester), kelas, dan keterangan.
3. Gunakan **Excel** untuk mengunduh laporan sebagai `.xlsx`.
4. Gunakan **Simpan PDF** atau **Cetak** untuk membuka dialog cetak browser; pilih printer atau opsi simpan sebagai PDF.

### 5. Menampilkan QR presensi sekolah

1. Buka menu **Kode QR**.
2. Tampilkan QR pada layar untuk dipindai siswa.
3. Gunakan **Cetak** atau **Simpan PDF** jika QR perlu dibagikan secara fisik.
4. Gunakan **Buat Ulang QR** untuk membuat kode QR baru, lalu tampilkan atau cetak kode QR terbaru.

### 6. Notifikasi dan keluar

Klik ikon lonceng untuk membuka notifikasi. Notifikasi dapat ditandai telah dibaca. Untuk mengakhiri sesi, pilih **Keluar** pada menu navigasi.

## Panduan Siswa

### 1. Masuk dan dashboard

Masuk menggunakan **Nomor Siswa** dan kata sandi. Dashboard menampilkan status presensi hari ini, ringkasan kehadiran semester ini, serta jadwal pelajaran hari ini.

### 2. Melakukan presensi dengan QR

Presensi masuk dan pulang dilakukan melalui kamera perangkat:

1. Minta kode QR presensi sekolah ditampilkan oleh petugas.
2. Buka menu **Pindai QR Absensi** atau pilih **Buka Pemindai QR Absensi** dari dashboard.
3. Izinkan peramban menggunakan kamera jika diminta.
4. Arahkan kamera ke kode QR sampai muncul konfirmasi **Absen masuk berhasil**.
5. Untuk presensi pulang, tunggu sampai pemindaian pulang tersedia (minimal 60 detik setelah presensi masuk), jauhkan kode QR dari kamera, lalu pindai kembali.
6. Pastikan dashboard menunjukkan waktu masuk dan waktu pulang. Setelah keduanya tercatat, presensi hari itu selesai.

Jika kamera tidak terbuka, periksa izin kamera peramban dan gunakan aplikasi melalui `https` atau `localhost`. Jika status presensi bukan Hadir (misalnya Izin atau Sakit), pemindai tidak dapat digunakan untuk mencatat presensi masuk/pulang hari itu; hubungi petugas jika status perlu diperiksa.

### 3. Melihat riwayat presensi

Buka menu **Absensi** untuk melihat tanggal, waktu masuk, waktu pulang, status, metode pencatatan, dan guru (jika presensi dicatat secara manual).

### 4. Melihat dan mencetak jadwal

Buka **Jadwal Pelajaran** untuk melihat jadwal kelas menurut hari, waktu, mata pelajaran, dan guru pengampu. Tekan **Cetak** untuk mencetak atau menyimpan jadwal sebagai PDF melalui dialog browser.

### 5. Profil, kata sandi, dan keluar

Pilih avatar profil untuk melihat informasi diri dan membuka **Ganti Kata Sandi**. Masukkan kata sandi saat ini, kata sandi baru minimal 8 karakter, lalu ulangi kata sandi baru dan simpan. Pilih **Keluar** untuk mengakhiri sesi.

## Kendala umum

- **Tidak bisa masuk:** pastikan ID/Nomor Siswa dan kata sandi benar; hubungi administrator jika akun belum dibuat, nonaktif, atau kata sandi perlu diatur ulang.
- **QR tidak terbaca:** pastikan QR yang ditampilkan adalah QR terbaru, layar/kertas cukup terang, dan QR seluruhnya masuk ke bingkai kamera.
- **Kamera tidak dapat digunakan:** izinkan akses kamera pada browser dan gunakan koneksi aman atau `localhost`.
- **Jadwal atau data tidak ditemukan:** data mungkin belum dimasukkan atau belum diaktifkan oleh pengelola. Hubungi administrator sekolah.

Jaga kerahasiaan kata sandi dan jangan menyimpan sesi pada perangkat umum.
