# Portal PT - Rekrutmen & Absensi (Fase 1-4)

Dibangun di atas template Laravel 13 milikmu. Tampilan (font Hind, koral `#f8694a`, gelap `#30323a`, latar `#f5f6f8`)
mengikuti proyek MTU. Logika yang dipakai hanya yang masuk akal; yang bermasalah diperbaiki (lihat bagian akhir).

## 1. Pasang (urutan penting)

```bash
# 1) Timpa file proyekmu dengan isi zip ini (folder app, config, database, resources, routes, tests, bootstrap, dll)

# 2) Pasang Sanctum (dipakai API mobile)
composer require laravel/sanctum

# 3) Salin pengaturan baru dari .env.example ke .env milikmu:
#    APP_NAME, APP_LOCALE=id, dan blok ABSENSI_* (koordinat kantor WAJIB disesuaikan)

# 4) Database & akun HRD pertama
php artisan migrate --seed

# 5) Tampilan
npm install
npm run dev        # atau: npm run build

# 6) Jalankan
php artisan serve
```

Login HRD pertama: `hrd@portal-pt.test` / `password`. Sistem langsung memaksa ganti password.
**Ganti email ini** di `database/seeders/DatabaseSeeder.php` sebelum dipakai sungguhan.

Bila sebelumnya kamu sudah membuat model/migrasi `JobVacancy` (percobaan awal), hapus
`app/Models/JobVacancy.php` dan file migrasinya; tabel itu tidak dipakai lagi.

Cek semuanya: `php artisan test` (50 pengujian PHP) dan `node --test tests/pwa/*.test.mjs` (25 pengujian aplikasi absensi; uji layar butuh `npm i -D jsdom`, tanpa itu dilewati).

## 2. Alur sistem

| Fase | Halaman / endpoint | Isi |
|---|---|---|
| 1 | `/lowongan`, `/lowongan/{id}`, `/lowongan/{id}/lamar`, `/cek-status` | Dashboard Publik: daftar lowongan, form lamaran + upload CV/foto/KTP/ijazah, kode lamaran, cek status |
| 2 | `/login`, `/hrd/...` | Admin dan HRD membuka **Rekrutmen → Seleksi** untuk memeriksa berkas, menjadwalkan interview, mencatat hasil, lalu menetapkan penerimaan. Portal pelamar menampilkan notifikasi dan pengiriman email memakai konfigurasi mail di lingkungan aplikasi. |
| 3 | Admin atau HRD memilih **Terima Pelamar**. Pelamar membuka **Lamaran Saya**, menyatakan bersedia, lalu memilih **Buat Akun Karyawan**. | Setelah aktivasi, pelamar mendapat akses absensi dan lamaran lain yang masih berjalan ditutup. Mantan karyawan yang bergabung kembali memakai NIP lama. |
| 4 | `/api/...` | API mobile absensi GPS + selfie (Sanctum) |

Karyawan aktif dapat melihat riwayat lamaran. Setelah masa kerja berakhir, ia dapat melamar kembali dengan akun pelamar yang sama. Admin mengelola status kerja di **Data Karyawan** dan akses login di **Manajemen Pengguna**. Untuk data lama dengan kedua status nonaktif, periksa alasan penonaktifan sebelum mengaktifkan kembali login.

## 3. Kontrak API mobile

Semua balasan JSON. Kirim header `Accept: application/json`. Setelah login: `Authorization: Bearer <token>`.

| Method & URL | Keterangan |
|---|---|
| `POST /api/login` | body: `nip`, `password`, `device_name` -> `token`, `must_change_password`, data karyawan. Token berlaku 30 hari; satu token per nama perangkat |
| `PUT /api/password` | `current_password`, `password`, `password_confirmation`. Wajib dipanggil bila `must_change_password = true` |
| `GET /api/me` / `POST /api/logout` | profil / keluar |
| `GET /api/absensi/hari-ini` | koordinat & radius kantor, jam masuk, `bisa_masuk`, `bisa_pulang`, catatan hari ini |
| `POST /api/absensi/masuk` | multipart: `foto` (jpg/png, maks 5 MB), `latitude`, `longitude`, opsional `akurasi` (meter), `lokasi_palsu` (isMock Android) |
| `POST /api/absensi/pulang` | sama dengan masuk |
| `GET /api/absensi?bulan=2026-10` | riwayat bulanan + ringkasan |

Penolakan memakai kode HTTP + `kode` mesin: `di_luar_radius` (422), `akurasi_rendah` (422), `lokasi_palsu` (422),
`bukan_hari_kerja` (422), `sudah_absen` (409), `belum_masuk` (409), `sudah_pulang` (409),
`wajib_ganti_password` (403), `akun_nonaktif` (403).


## 3b. Aplikasi absensi karyawan (PWA) - buka `/absen`

Aplikasi HP berupa PWA yang disajikan Laravel sendiri (satu server, tanpa CORS). Karyawan membuka
`https://domain-kamu/absen`, login dengan akun karyawan aktif, lalu bisa **dipasang ke layar utama**
(Android: tombol "Pasang di layar utama" di tab Akun; iPhone: Safari > Bagikan > Tambah ke Layar Utama).

Layar: login -> (ganti password sementara) -> Beranda (jam WIB mengikuti server, jarak langsung ke kantor,
tombol Absen Masuk/Pulang -> kamera selfie -> kirim), Riwayat per bulan, Akun.

**Wajib HTTPS.** Browser hanya mengizinkan kamera dan GPS di situs HTTPS (atau `localhost`). Karena itu:
- Produksi: pasang SSL (Let's Encrypt / Cloudflare).
- Mencoba dari HP saat pengembangan: buka terowongan HTTPS ke komputermu, mis. `cloudflared tunnel --url http://localhost:8000`
  atau `ngrok http 8000`, lalu buka alamat https yang diberikan di HP.
- Hanya mencoba dari komputer: `http://localhost:8000/absen` sudah cukup.

Desain yang disengaja:
- Absen **tidak bisa dilakukan offline**. Jam dan jarak diverifikasi server; antrean offline akan membuka celah memalsukan jam.
  Halaman tetap terbuka saat offline, tetapi tombol absen dikunci dan ada pemberitahuan.
- Jam di layar mengikuti jam server, bukan jam HP. Aplikasi tidak mengirim jam sama sekali.
- Selfie diambil langsung dari kamera depan (bukan dari galeri), diperkecil sisi terpanjang 1024 px sebelum dikirim.
- Token login disimpan di penyimpanan browser; halaman memakai Content-Security-Policy yang hanya mengizinkan skrip dari
  domain sendiri dan tidak memuat skrip pihak ketiga. Semua teks dari server dirender sebagai teks (bukan HTML).
- Service worker hanya menyimpan kerangka aplikasi; permintaan `/api/*` tidak pernah disentuh/di-cache.

Batasan jujur versi web:
- Browser **tidak bisa mendeteksi lokasi palsu** (aplikasi native bisa lewat `isMock`). Karena itu `lokasi_palsu` tidak dikirim;
  pertahanan yang tersisa adalah radius, batas akurasi GPS, selfie langsung dari kamera, dan audit foto oleh Admin.
  Bila kecurangan lokasi menjadi masalah nyata, aplikasi native adalah langkah berikutnya.
- Izin lokasi/kamera harus diberikan karyawan; bila ditolak, aplikasi menampilkan cara memperbaikinya.
- Belum diuji di perangkat dan browser sungguhan (Chrome Android, Safari iOS): lihat catatan pengujian di bawah.

## 4. Absensi driver

Driver melihat jadwal di halaman Absen. Driver memilih Order atau Izin. Libur terjadwal tampil otomatis dan permintaan libur tambahan ditinjau Admin. Admin mencatat pemberi instruksi PT, isi instruksi, nomor surat jalan, lampiran surat jalan (wajib untuk semua order), tujuan, driver, dan waktu keberangkatan melalui Jadwal Order Driver. Driver melihat tugas di HP, memilih order hari ini, lalu merekam lokasi aktual dan selfie sebelum berangkat ketika kendaraan berhenti. Admin dapat membatalkan order yang belum dijalankan dan membuat jadwal penggantinya. Order boleh dicatat di luar kantor. Saat tiba, driver memilih **Selesai order** dan mengirim selfie serta lokasi baru. Driver dapat mengirim bukti selesai meskipun Admin baru memeriksa keberangkatan nanti.

Di **Pemeriksaan Order**, Admin melihat kedua foto, waktu server, lokasi, dan catatan driver. Jika kedua bukti sesuai, klik **Setujui Berangkat & Selesai**. Jika keberangkatan sudah disetujui, cukup klik **Setujui Selesai**. Untuk bukti yang meragukan, Admin dapat meminta klarifikasi atau menolak dengan alasan. Driver dapat menjawab permintaan klarifikasi dari beranda. Persetujuan selesai terkunci selama bukti berangkat masih ditolak atau perlu klarifikasi. Riwayat pemeriksaan menyimpan semua keputusan. Catatan order dari sebelum pembaruan tetap memakai perhitungan lama.

Admin mengelola jadwal kerja dan libur. Driver melaporkan sakit atau mengajukan izin lain-lain. Admin memutuskan izin lain-lain. Syarat surat dokter dan pengganti tersedia di Pengaturan. Jika pengganti opsional, Admin dapat menugaskannya kemudian melalui riwayat keputusan. Perubahan petugas tercatat di log. Keputusan Admin yang memuat pengganti tampil pada jadwal Admin dan beranda pengganti pada tanggal tugasnya.

Klik nama driver di Rekap Absensi untuk melihat dasar hasil hariannya. Hari kerja tanpa catatan sampai hari ini berstatus **Tanpa penugasan** bila tidak ada order. Order yang belum dimulai ditandai **Order belum dijalankan**. Hari kerja terjadwal dihitung dari jadwal eksplisit dan penugasan pengganti. Periksa jadwal dan konfirmasi keadaan driver sebelum mencatat alpa. Penjadwalan alpa otomatis dimatikan.

### Demo pameran

Gunakan akun dan data contoh di instalasi demo. Admin menjadwalkan satu order. Dari HP, driver mengirim bukti berangkat lalu bukti selesai. Buka antrean Admin dan setujui kedua bukti. Rekap menunjukkan satu hari hadir dan satu order selesai. Pada perangkat pameran gunakan HTTPS agar kamera dan lokasi bisa diakses. Atur nama perusahaan di Pengaturan, serta `ABSENSI_PROYEK_DEFAULT` dan `ABSENSI_TIMEZONE` di lingkungan instalasi.

Batasan jujur: server tidak bisa membuktikan GPS asli. Flag `lokasi_palsu` dikirim oleh aplikasi
(bisa dilewati perangkat yang di-root). Selfie + jarak tersimpan agar Admin bisa mengaudit.

## 5. Dari MTU: yang dipakai, diubah, dibuang

Dipakai: lowongan dengan kuota & periode, larangan melamar dua kali, validasi tipe/ukuran berkas, alur status lamaran,
data karyawan (NIK, jabatan, tanggal masuk/keluar), kalender libur, satu absensi per hari, pengecekan akun aktif.

Diperbaiki:
- Route terima/tolak/proses lamaran di MTU **tanpa login** (siapa pun bisa menerima/menolak) -> kini hanya petugas rekrutmen yang berwenang.
- Berkas KTP/SKCK dll. disimpan di disk **publik** -> kini privat, diunduh lewat route ber-login.
- Status "penuh" diubah di database saat halaman form dibuka (GET) -> kini dihitung dari kuota dan dikunci saat menerima.
- Status tersimpan ganda (`pelamar.status` dan `lamaran.status`) dan data pelamar saling menimpa -> satu status per lamaran.
- Cek status hanya dengan nama (LIKE) -> kini kode lamaran + nomor HP.

Dibuang (spesifik bisnis lain / belum bermakna): toko online (produk, order, Midtrans, RajaOngkir, login Google),
jenis armada / no. lambung / status order-pool, 8 berkas wajib (SIM, SKCK, paklaring, ...), rekap HK berbasis order,
tabel gaji (tanpa kode di MTU), role enum '0'-'3' (tak jelas artinya).

## Akun pelamar dan login Google

Pelamar dapat mendaftar di `/pelamar/daftar`. Jalankan `php artisan migrate` untuk menambahkan akun dan relasi kepemilikan lamaran. Di **Lamaran Saya**, pelamar dapat melihat riwayat atau menautkan lamaran lama dengan kode lamaran dan nomor HP saat mendaftar. Setelah diterima, relasi lamaran menghubungkan profil karyawan ke riwayat pelamar. Karyawan memakai NIP dan password di `/absen` dan pada pilihan **NIP karyawan** di portal pelamar. Jika diminta memperbarui password, masukkan password saat ini di halaman Absen lalu buat password baru. Jika sudah memiliki akun pelamar, masuk dengan email atau Google lalu pilih **Hubungkan akun karyawan** di Lamaran Saya.

Untuk mengaktifkan Google, buat OAuth client berjenis **Web application** di Google Cloud. Daftarkan URI callback persis seperti yang dipakai aplikasi, misalnya `http://localhost:8000/pelamar/google/callback` saat pengembangan atau URL HTTPS situs saat produksi. Gunakan host yang sama ketika membuka aplikasi dan saat menerima callback. Isi `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, dan `GOOGLE_REDIRECT_URI` melalui konfigurasi server atau file `.env` lokal. Muat ulang cache konfigurasi Laravel setelah mengubahnya. Jika aplikasi OAuth masih dalam mode pengujian, tambahkan akun penguji di pengaturan Google.

Pelamar yang mendaftar dengan email dan password dapat langsung masuk memakai keduanya.
