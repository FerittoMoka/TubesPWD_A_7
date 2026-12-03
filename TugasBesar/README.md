# Dolan Jogja

---

## 1. Anggota Kelompok

> `TubesPWD_<Kelas>_<Kelompok>`.

| Nama | NPM | Bagian |
|-------|----------|-------|
| Daniel Valentino Y | 250713197 | Register, proses register, bonus |
| Yusuf Dimas Restu Agung | 250713180 | Fitur login, Update Profil, bonus |
| Aurelius Danang Ruben A | 250713178 | Memmabtu buat Figma, Membantu bikin PPT, Bonus |
| Nama | NPM | bagian |


---

## 2. Akun Uji Coba


| Peran | Username | Email | Password |
|-------|----------|-------|----------|
| Admin | `admin_demo` | `admin@dolanjogja.test` | `demo1234` |
| Wisatawan | `user_demo` | `user@dolanjogja.test` | `demo1234` |

---

## 3. Fitur Utama & Lokasi File

| Fitur | Keterangan singkat | Lokasi file |
|-------|--------------------|-------------|
| Beranda & pencarian | Hero, pencarian dengan autocomplete, chip filter suasana/kategori, kartu wilayah, acak destinasi, tombol bandingkan 2 destinasi | `index.php`, `assets/js/main.js`, `assets/js/filter-beranda.js`, `assets/js/bandingkan.js`, `includes/mood.php`, `includes/wilayah.php` |
| Detail destinasi | Galeri horizontal (swipe/drag, thumbnail, caption, lightbox, keyboard), strip info praktis, galeri foto komunitas, rating & distribusi bintang, ulasan, favorit, kartu tiket + estimasi rombongan | `destinasi/detail.php`, `includes/fungsi.php`, `includes/galeri.php`, `includes/foto_ulasan.php`, `assets/uploads/destinasi/galeri/<id>/` |
| Ulasan | Tulis/ubah/hapus ulasan + lampiran 1 foto kunjungan, filter bintang, urut terbaru/rating, vote "Membantu" & badge kontributor | `review/simpan.php`, `review/hapus.php`, `review/vote.php`, `includes/ulasan_bantuan.php`, `includes/foto_ulasan.php` |
| Peta interaktif | Leaflet + OpenStreetMap, filter kategori, pencarian, rute rencana, sorot destinasi dari halaman detail, tandai posisi lewat klik peta atau koordinat manual | `peta.php` |
| Rencana Dolan | Simpan destinasi, atur hari & urutan, jam mulai per hari dengan jadwal tiba/keluar + peringatan jam buka, estimasi tiket, estimasi jarak & biaya transport, kalkulator patungan, cetak itinerary + QR | `user/rencana.php`, `user/toggle_rencana.php`, `includes/rencana_jadwal.php`, `assets/js/qrcode.js` |
| Favorit | Tandai/lepas favorit tanpa reload, badge jumlah favorit | `user/toggle_favorit.php`, `user/wishlist.php` |
| Terdekat | Geolocation dua tahap + fallback Tugu Jogja, titik keberangkatan populer, input koordinat manual, hasil tanpa reload (AJAX), jarak Haversine | `destinasi/terdekat.php`, `assets/js/geolokasi.js` |
| Akun | Registrasi (cek username/email real-time), login, logout, profil & foto, ganti password | `auth/*`, `user/profil.php` |
| Admin | CRUD destinasi, kategori, moderasi ulasan, daftar pengguna | `admin/*`, `includes/init.php` |
| Keamanan | Password `password_hash`, semua query `mysqli_prepare`, token CSRF di setiap form, escape output `e()`, pembatas percobaan login/daftar, jejak audit admin | `includes/auth.php`, `includes/csrf.php`, `includes/keamanan.php` |
| Mode perjalanan | Satu hari rencana untuk dibuka di HP: pos berikutnya, jam tiba, tombol "sudah sampai" di perangkat, rute tiap pos | `rencana_hari_ini.php` |

### Empat fitur unggulan

1. **Peta interaktif Leaflet** — `peta.php`
   Marker kustom berwarna per kategori, pencarian & filter di panel kiri, popup kaya informasi, rute rencana perjalanan, serta parameter `peta.php?fokus=<id>` untuk menyorot satu destinasi dan `peta.php?rute=1` untuk langsung menggambar rute.
2. **Rencana Dolan (itinerary + anggaran)** — `user/rencana.php`
   Destinasi disusun per hari, urutan bisa dinaikkan/diturunkan, estimasi tiket dihitung otomatis untuk jumlah orang tertentu, kalkulator patungan, tombol salin ringkasan, serta mode cetak **"Itinerary Resmi — Dolan Jogja"** dengan tanggal cetak, jam buka tiap destinasi, ringkasan anggaran, dan kode QR lokal.
3. **Ulasan interaktif** — `destinasi/detail.php`, `review/vote.php`
   Rating bintang, distribusi rating, filter per bintang, pengurutan (termasuk **Paling Membantu**), tombol **"Membantu (👍)"** dengan basis data `review_helps`, dan badge **Kontributor Terverifikasi** untuk penulis ulasan yang ulasannya dinilai membantu.
4. **Pencarian & filter dinamis tanpa reload** — `index.php`, `assets/js/filter-beranda.js`
   Filter suasana/kategori/wilayah yang bisa dikombinasikan, autocomplete pencarian, animasi skeleton saat memuat, acak destinasi, dan riwayat "terakhir dilihat" lewat `localStorage`.

---

## 4. Struktur Folder

```
TugasBesar/
├── frontend/                 akar web: isi folder ini yang boleh diakses browser
│   ├── index.php             beranda
│   ├── peta.php              peta interaktif
│   ├── rencana_publik.php    rencana lewat tautan berbagi (token)
│   ├── rencana_hari_ini.php  mode perjalanan satu hari (token)
│   ├── rencana_ics.php       ekspor jadwal ke kalender (.ics)
│   ├── rute.php              API cache rute OSRM
│   ├── peta_peringatan.php   API peringatan jam buka di sepanjang rute
│   ├── auth/                 register, login, logout, cek ketersediaan username/email
│   ├── destinasi/            detail destinasi, API get.php, halaman terdekat
│   ├── review/               simpan, hapus, vote ulasan
│   ├── user/                 profil, rencana dolan, favorit, wishlist
│   ├── admin/                panel admin (destinasi, kategori, ulasan, pengguna, backup)
│   ├── assets/               css, js, dan upload gambar (dibuat otomatis saat unggah)
│   └── sw.js                 service worker
└── backend/                  logika server, tidak dibuka langsung dari browser
    ├── config/koneksi.php    koneksi MySQL + halaman panduan instalasi
    ├── config/konfigurasi.php  konstanta aplikasi (upload, rate limit, durasi, badge)
    ├── includes/             header, footer, auth, CSRF, helper (e, harga, foto), jadwal, galeri
    ├── database.sql          skema + data contoh + akun demo
    ├── database_hosting.sql  versi tanpa CREATE DATABASE/USE untuk Impor di hosting
    ├── tools/                uji_jadwal.php, uji_paritas_jadwal.php, db_kelola.php
    └── backups/              hasil dump database (ditolak .htaccess)
```

- Path yang disebut di dokumen ini relatif terhadap `frontend/` (mis. `admin/backup.php` = `frontend/admin/backup.php`).
- Saat diunggah ke hosting, isi `frontend/` menjadi isi `htdocs/` dan folder `backend/` diletakkan di dalamnya (`htdocs/backend/`), sehingga `require "../backend/..."` tetap benar.
- `BASE_URL` dihitung otomatis dari folder `frontend/` (lihat `backend/includes/auth.php`), jadi proyek tetap jalan di subfolder maupun di akar domain.


---

## 5. Catatan fitur terbaru

### Galeri foto horizontal destinasi
- Galeri multi-slide di `destinasi/detail.php`: geser dengan sentuhan/mouse, tombol panah, thumbnail, penghitung `1 / 3`, caption foto, dan lightbox layar penuh (klik foto, tombol `Esc` untuk menutup).
- Panah keyboard kiri/kanan aktif saat galeri terlihat, posisi slide tersimpan di URL hash (`#foto-2`), dan slide tetangga dipreload agar transisi tidak kosong.
- Sumber foto: tabel `destination_photos` (unggahan admin, punya caption) lalu berkas di `assets/uploads/destinasi/galeri/<id>/`. Bila keduanya kosong dipakai kolom `foto`; bila file itu juga tidak ada, tampil kartu monogram.
- Contoh folder yang sudah terisi: Candi Prambanan (id 1), Pantai Parangtritis (id 3), Tebing Breksi (id 6), dan Jalan Malioboro (id 10).
- Di bawah galeri ada strip info praktis: tiket masuk, jam operasional, estimasi durasi kunjungan, dan akses/parkir (durasi & akses diturunkan dari kategori).

### Kelola galeri dari panel admin (`admin/destinasi.php`)
- Input `galeri_foto[]` bisa memilih banyak foto sekaligus (JPG/PNG/WEBP, maks. 5 MB/foto). Foto otomatis diperkecil ke lebar maks. 1280 px dan dikompres JPEG kualitas 82 lewat GD (`simpan_gambar_teroptimasi()`).
- Setiap foto punya kolom keterangan (caption) dan centang **Hapus foto ini** yang diproses saat menyimpan.
- Tabel `admin/index.php` menampilkan lencana jumlah foto: hijau `3+ Foto`, kuning `1-2 Foto`, merah `0 Foto`.
- Tabel `destination_photos` dibuat otomatis oleh `includes/galeri.php` bila belum ada, dan juga tersedia di `database.sql` untuk impor bersih.

### Foto dari pengunjung (community photo)
- Form ulasan di `destinasi/detail.php` punya input opsional `foto_ulasan` (JPG/PNG/WEBP, maks. 5 MB): satu foto pengalaman kunjungan per ulasan, otomatis diperkecil ke lebar maks. 1280 px lewat GD.
- Foto tampil sebagai lampiran di ulasan pemiliknya dan dikumpulkan di strip **Foto dari pengunjung** di bawah galeri resmi (maks. 8 foto terbaru).
- Foto bisa diganti dengan mengunggah file baru atau dihapus lewat centang **Hapus foto kunjungan**; berkas di `assets/uploads/ulasan/<id>/` ikut terhapus saat ulasan dihapus.
- Data disimpan pada tabel `review_photos` (`review_id` unik, cascade saat ulasan dihapus), dibuat otomatis oleh `includes/foto_ulasan.php` dan tersedia di `database.sql`.

### Kartu perbandingan 2 destinasi
- Setiap kartu di beranda punya tombol **Bandingkan**; pilihan (maks. 2) disimpan di `localStorage` sehingga tidak hilang saat filter/pencarian berubah.
- Panel perbandingan menampilkan foto utama, kategori, wilayah, harga tiket, jam buka, rating ulasan, dan jarak dari lokasi pengunjung (dihitung saat tombol **Hitung jarak dari lokasi saya** ditekan, rumus Haversine).
- Logika ada di `assets/js/bandingkan.js`; data kartu dikirim lewat atribut `data-b-*` di `index.php`, gaya di `assets/css/style.css`.

### Geolocation "Gunakan lokasi saya"
- `assets/js/geolokasi.js` memakai dua tahap: lokasi jaringan (cepat) lalu akurasi tinggi, lengkap dengan pesan error spesifik dan tombol fallback Tugu Jogja.
- Fitur ini hanya aktif di `http://localhost` / `http://127.0.0.1` atau HTTPS. Hasil terdekat dimuat tanpa reload halaman (JSON `terdekat.php?ajax=1`).
- Desktop tanpa GPS (atau izin lokasi ditolak) tetap bisa memakai fitur: di halaman **Terdekat** isi Latitude/Longitude lalu **Hitung dari koordinat** (form juga bekerja tanpa JavaScript), dan di halaman **Peta** klik titik mana pun atau isi koordinat lalu **Tandai**. Angka bisa disalin dari Google Maps (klik kanan lokasi) dan boleh memakai koma desimal.
- Untuk demo: DevTools > More tools > Sensors > Location = `-7.782889, 110.367083`.

### Jadwal jam & validasi jam buka (Rencana Dolan)
- Setiap hari punya jam mulai sendiri (disimpan di tabel `rencana_hari`, dibuat otomatis oleh `includes/rencana_jadwal.php`).
- Hasil rute jalan disimpan di tabel `rute_cache` (dibuat otomatis) dan dipakai ulang; entri yang lebih tua dari **14 hari** (`RUTE_CACHE_UMUR_HARI`) dianggap basi lalu diambil ulang dari OSRM, sehingga waktu tempuh tidak membeku pada hasil lama. Endpoint `rute.php` hanya melayani permintaan dari situs sendiri dengan memeriksa `Sec-Fetch-Site`, lalu `Origin`/`Referer` sebagai cadangan (permintaan tanpa petunjuk asal seperti curl tetap dilayani karena isinya hanya jarak rute).
- Dari jam mulai itu, halaman menghitung perkiraan **waktu tiba dan selesai** tiap destinasi memakai lama kunjungan per destinasi (isian "Lama di lokasi" bila ada, selain itu **batas atas** estimasi kategori) dan waktu tempuh rute jalan dari cache OSRM (Haversine 30 km/jam hanya cadangan bila layanan rute tidak tersedia), termasuk jarak tempuh antartitik. Satu basis dipakai untuk semuanya: pos berikutnya berangkat dari jam selesai pos sebelumnya, sehingga "selesai − mulai" = waktu perjalanan + waktu di lokasi dan tidak ada baris yang tumpang tindih.
- **Aturan basis jadwal (jangan diubah diam-diam):** semua jam memakai **batas atas** durasi tiap destinasi — isian `wishlists.durasi_menit` bila ada, selain itu `durasi_kunjungan_menit()[1]`. Panel rute di `peta.php` menghitung ulang aturan yang sama di `waktuHari()` (untuk titik awal yang diganti di browser). Bila basis diubah, perbarui `tools/uji_jadwal.php` (penjaga `waktuHari`, identitas `selesai − mulai`, dan DTEND `.ics`) serta jalankan `php tools/uji_paritas_jadwal.php` yang membandingkan hasil panel dengan `susun_jadwal_hari()`.
- Jadwal dibandingkan dengan teks `jam_buka`: muncul peringatan bila tiba sebelum destinasi buka, tiba setelah tutup, atau perkiraan selesai melewati jam tutup. Destinasi tanpa data jam buka ditandai sekali per hari, bukan berulang di setiap baris.
- Seluruh destinasi kini punya teks `jam_buka`. Data batch kedua diisi lewat blok `UPDATE` di akhir `database.sql` yang hanya menyentuh kolom kosong; nilainya perkiraan dari informasi publik (November 2026) dan sebaiknya dicek ulang sebelum dipakai sungguhan.
- **Hari tutup** disimpan di kolom `destinations.hari_tutup` (SET hari, mis. `senin`; kosong = buka setiap hari) dan bisa diatur lewat centang di `admin/destinasi.php`. Halaman detail menampilkan "Tutup setiap …", sedangkan Rencana Dolan memberi peringatan bila hari kunjungan jatuh di hari tutup — bukan hanya membandingkan jam.
- **Tanggal mulai** (`rencana_meta.tanggal_mulai`, satu nilai per pengguna) adalah satu-satunya sumber hari: hari ke-N = tanggal mulai + (N−1), sehingga peringatan hari tutup muncul otomatis tanpa memilih hari tiap hari. Tanggal ikut tampil di judul hari, teks salin, dan header cetak. Tanggal tidak valid atau sudah lewat ditolak saat disimpan, dan tombol **Kosongkan** menghapusnya.
- **Lama kunjungan per destinasi** bisa diisi lewat kolom "Lama di lokasi" pada tiap baris Rencana (15–720 menit; kosong = kembali ke rentang kategori). Nilai disimpan di `wishlists.durasi_menit` dan menggantikan rentang kategori, sehingga jam tiba, jam selesai, peringatan jam buka, panel peta, serta `.ics` ikut berubah; rentang bawaan per kategori tetap dipakai bila kolom kosong. Saat snapshot/salinan dipulihkan, nilai di luar 15–720 dinormalkan menjadi NULL oleh `ganti_isi_rencana()`.
- **Blok perjalanan di ekspor `.ics`**: selain satu VEVENT per kunjungan, kalender berisi VEVENT "Perjalanan ke …" untuk tiap leg yang punya waktu tempuh. Jamnya `tiba - menit_jalan` sampai `tiba`, dengan ringkasan rute, waktu tempuh, dan jarak di deskripsi; blok ini `TRANSP:TRANSPARENT` karena waktu tempuhnya hanya perkiraan yang bisa berubah. UID `dolan-item-u<id pengguna>-d<id destinasi>` dan `dolan-jalan-u<id pengguna>-d<id destinasi>` tidak berubah saat snapshot dipulihkan (id wishlist berubah), sehingga impor ulang memperbarui event yang sama. Destinasi pertama tanpa titik awal tidak mendapat blok perjalanan. Ekspor menerima `&hari=N` dan `&lewati=ID,ID` untuk mengikuti tampilan Mode Perjalanan; filter yang menyisakan nol destinasi dibalas 404. Skema UID ini baru; impor pertama setelah pembaruan membuat event baru, impor berikutnya stabil.
- **Lewati destinasi di Mode Perjalanan**: tiap pos punya tautan "Lewati" yang menambahkan `?lewati=ID` (id destinasi, bukan nomor pos) pada URL; sisa hari dihitung ulang lewat `saring_jadwal_hari()` tanpa menulis apa pun ke database. Daftar lewati ikut terbawa saat berpindah hari/chip dan saat memakai "Mulai dari sekarang", kembali ke baris asal lewat `#pos-N`, dan bisa dibatalkan. Peta serta tombol navigasi memakai destinasi aktif; tautan "Kalender sisa hari" mengekspor versi yang sama ke `.ics`.
- **Mulai dari sekarang**: tautan `?mulai=now` menghitung ulang jam tiba/selesai dari waktu WIB saat ini (dibulatkan ke 5 menit dan tidak mendahului jam rencana), tanpa mengubah data. Peringatan tingkat hari ikut dihitung ulang dan kini juga tampil di Mode Perjalanan.
- **Mode Perjalanan di lapangan**: marker peta punya nama untuk pembaca layar, tautan aksi berukuran sentuh 44 px, status progres `aria-live`, dan service worker `sw.js` menyimpan halaman Mode Perjalanan terakhir serta asetnya agar tetap terbuka saat sinyal hilang (data perangkat). Banner "sedang offline" muncul otomatis.
- **Peringatan tingkat hari** muncul di atas daftar destinasi bila jadwal melampaui batas wajar: selesai pukul **22.00** atau lebih, rentang hari **13 jam** atau lebih, total perjalanan **3 jam** atau lebih (atau perjalanan ≥ 90 menit yang lebih lama daripada waktu di lokasi menurut batas atas durasi). Ambangnya longgar supaya rencana biasa tidak diberi peringatan, dan hari tanpa destinasi tidak pernah menghasilkan catatan. Peringatan per destinasi (jam tutup, hari tutup) tetap terpisah.
- **Titik awal perjalanan** (`rencana_meta.asal_lat/asal_lng/asal_nama/asal_kunci`, satu nilai per pengguna) bersifat opsional: tanpa titik awal, Tugu Yogyakarta, salah satu destinasi, atau koordinat lokasi. Bila diisi, perjalanan menuju destinasi pertama ikut dihitung di jarak, jam tiba, tautan publik, Mode Perjalanan, dan ekspor `.ics`. Pilihan di halaman Peta ikut tersimpan lewat `user/simpan_asal.php` (CSRF + koordinat destinasi dicari ulang di server).
- Jam mulai ikut tercetak di itinerary dan di teks tombol **Salin ringkasan**.

### Estimasi jarak & biaya transport (Rencana Dolan)
- Jarak rute diambil dari cache OSRM untuk urutan koordinat tiap hari (Haversine hanya cadangan), lalu dikalikan tarif moda: Motor Rp 1.500/km, Mobil Rp 2.500/km, Sewa mobil + driver Rp 6.000/km.

### Bagikan rencana & ekspor kalender (Rencana Dolan)
- Tombol **Buat tautan berbagi** membuat token acak 32 karakter di tabel `rencana_bagi` (dibuat otomatis oleh `includes/rencana_bagi.php`). Tautan `rencana_publik.php?token=...` bisa dibuka tanpa akun dan hanya menampilkan rencana; tidak ada form atau tombol ubah di halaman itu.
- Membuat tautan baru otomatis membatalkan tautan lama; **Hentikan tautan** menghapus token sehingga tautan lama menjadi 404. Token tidak dapat ditebak dan hanya memberi akses baca.
- **Unduh kalender (.ics)** memakai `rencana_ics.php` (lewat token berbagi atau pemilik yang sudah login). Setiap destinasi menjadi satu VEVENT berisi waktu tiba/selesai (WIB dikonversi ke UTC), judul, lokasi, harga, dan peringatan jam buka, sehingga bisa dibuka di aplikasi kalender HP.
- Ekspor memerlukan tanggal mulai; tanpa tanggal server membalas 400 dengan pesan. Halaman publik, .ics, dan halaman pemilik memakai `muat_rencana_pengguna()` sebagai sumber data yang sama; markup satu hari dipakai bersama lewat `includes/rencana_hari.php`.
- **Masa berlaku** dipilih saat membuat tautan: sampai rencana selesai + 7 hari (bawaan), 7/30/90 hari, atau tanpa batas. Tautan yang lewat tanggalnya dibalas 404 di halaman publik dan 403 di `.ics`; panel pemilik menampilkan tanggal berakhir, jumlah pembukaan, dan waktu akses terakhir.
- **Kode akses** opsional 4–6 angka, disimpan sebagai hash (`password_hash`), dengan pembatas 5 percobaan per menit per sesi. Halaman publik menampilkan form kode sebelum rencana terlihat, dan `rencana_ics.php` hanya melayani sesi yang sudah membuka kodenya.
- **Sembunyikan perkiraan biaya** menghapus semua nominal tiket dari halaman publik, ringkasan, dan isi VEVENT.
- **Langganan kalender**: `rencana_ics.php?token=...&langganan=1` mengirim berkas inline dengan `X-Published-TTL: PT1H`, jadi bisa dipasang sebagai kalender langganan di Google Calendar/iPhone. Hanya tersedia bila tautan tidak memakai kode akses.
- Setiap VEVENT memuat `SEQUENCE` dan `LAST-MODIFIED` dari penghitung `rencana_meta.revisi` (naik pada setiap perubahan rencana), plus `GEO` dan `URL` halaman detail, sehingga impor ulang memperbarui event yang sama dan bisa dibuka langsung di aplikasi peta.

### Optimasi rute, mode perjalanan, dan pengaman tambahan
- **Rapikan urutan hari** menyusun ulang destinasi tiap hari dengan nearest neighbor dari setiap titik awal lalu diperbaiki 2-opt; pesan hasilnya menyebut jarak sebelum/sesudah. Algoritmanya di `urutkan_rute_hari()` (`includes/rencana_jadwal.php`) dan memakai koordinat yang sama dengan jadwal. Item tanpa koordinat tetap di akhir urutan.
- **Batalkan aksi** menyimpan keadaan rencana (item, jam mulai, tanggal) sebelum aksi yang mengubahnya — hapus, pindah hari, ubah urutan, rapikan rute, ubah jam/tanggal, dan tambah dari halaman detail. Lima riwayat terakhir disimpan di tabel `rencana_snapshot`; tombol **Batalkan aksi** memulihkan keadaan terakhir lalu menghapus riwayat itu, jadi bisa ditekan berulang untuk mundur beberapa langkah.
- **Salin ke Rencana Saya** di halaman publik hanya muncul untuk pengguna yang sudah masuk (bukan pemiliknya). Rencana penerima diganti seluruhnya setelah konfirmasi, tanggal yang sudah lewat tidak ikut disalin, dan pemulihannya tersedia lewat Batalkan aksi.
- **Mode Perjalanan** (`rencana_hari_ini.php?token=...`) memakai token berbagi dan kode akses yang sama. Hari yang tampil ditentukan tanggal mulai (bisa dipilih lewat `&hari=N`), pos pertama yang belum ditandai disorot, progres ditampilkan sebagai bilah, dan tanda "sudah sampai" hanya disimpan di `localStorage` perangkat.
- **Chip "Buka sekarang"** di beranda menyaring destinasi yang sedang buka menurut `status_buka()` (WIB). Chip ini bisa digabung dengan suasana/kategori/wilayah dan tetap jalan di filter tanpa reload (`assets/js/filter-beranda.js`).
- **Pembatas masuk/daftar**: maksimal 6 percobaan per akun dan 20 per alamat IP dalam 15 menit, serta 5 pendaftaran per IP per jam. Hitungan disimpan di tabel `percobaan_akses` dan jendelanya dihitung MySQL (`TIMESTAMPDIFF`) agar tidak terpengaruh beda zona waktu; login yang berhasil menghapus hitungan akun/IP tersebut.
- **Jejak audit admin** mencatat arsip/hapus destinasi, simpan destinasi, kategori, moderasi ulasan, perubahan pengguna, dan unduh backup ke tabel `log_admin`; delapan aktivitas terakhir tampil di ringkasan admin beserta ringkasan tautan berbagi (jumlah tautan aktif, total pembukaan, tautan teratas).
- **Unduh backup** dari ringkasan admin memakai `admin/backup.php`: `mysqldump` dijalankan dengan berkas kredensial sementara 0600, hasilnya dikirim langsung ke browser dari folder sementara, dan tidak pernah disimpan di webroot.
- **Rute mengikuti jalan** di peta memakai layanan publik OSRM (`overview=full`), lalu menampilkan jarak dan perkiraan waktu berkendara. Server menunggu OSRM maksimal 4 detik (peta membatalkan permintaan klien setelah 8 detik), lalu garis lurus antar titik tetap dipakai dan statusnya ditulis di panel peta. `rute.php` membatasi 120 permintaan per sesi per 5 menit (429 + `Retry-After`), dan kegagalan OSRM ditunda 60 detik per sesi supaya halaman berikutnya tidak menunggu lagi.

### Pencegahan destinasi duplikat
- Seed hanya memuat satu baris per destinasi. Tujuh baris kembar di batch kedua (Keraton, Malioboro, Gembira Loka, Hutan Pinus, Parangtritis, Tebing Breksi, Goa Pindul) sudah dihapus; foto/harga/jam/koordinat terbarunya digabung ke baris batch pertama yang menyimpan ulasan.
- `destinations.nama` memakai `UNIQUE KEY unik_nama_destinasi`, sehingga impor ulang atau penambahan lewat admin tidak bisa membuat nama yang sama.
- Form admin juga menolak nama yang mirip (mis. "Keraton Yogyakarta" vs "Keraton Ngayogyakarta Hadiningrat") lewat `destinasi_kembar()` di `includes/fungsi.php`, dengan pesan yang menyebut destinasi yang sudah ada.

### Backup, restore, dan reset demo
- **Jangan impor `database.sql` langsung ke database berisi data.** File itu memakai `CREATE DATABASE`/`USE db_wisata` dan menghapus tabel; gunakan alat di bawah.
- `php tools/db_kelola.php backup` — membuat dump bertanggal di `backups/` tanpa mengubah data.
- `php tools/db_kelola.php daftar` — menampilkan backup yang tersedia.
- `php tools/db_kelola.php restore backups/NAMA.sql` — memulihkan backup. Isinya diimpor ke database sementara dan divalidasi lebih dulu; database hidup baru disentuh setelah lolos.
- `php tools/db_kelola.php reset` — backup otomatis, validasi seed di database sementara, lalu isi ulang database hidup dari `database.sql`.
- `php tools/uji_jadwal.php` — uji regresi jadwal, peringatan tingkat hari, filter lewati, dan keluaran `.ics` (UID, lipatan baris, filter hari/lewati); tidak memerlukan MySQL dan tidak menulis data.
- Aksi yang menimpa data meminta konfirmasi ketik `RESET`/`RESTORE`; tambahkan `--ya` untuk otomatisasi. Bila impor ke database hidup gagal, backup otomatis dipulihkan. Semua aksi dicatat di `backups/riwayat.log`.
- `CREATE DATABASE`/`USE`/`DROP DATABASE` dari berkas SQL dibuang sebelum impor, sehingga tidak ada impor yang “nyasar” ke database lain. Folder `backups/` diberi `.htaccess` penolak akses (berlaku di Apache/XAMPP).
- Server PHP bawaan (`php -S`) mengabaikan `.htaccess`, sehingga berkas backup bisa diunduh lewat HTTP. Untuk lingkungan seperti itu, jalankan dengan `BACKUP_DIR` di luar webroot, mis. `BACKUP_DIR="$TEMP/dolanjogja-backup" php tools/db_kelola.php backup`.

### Indeks database
- `database.sql` menambahkan indeks `idx_reviews_user`, `idx_wishlists_destination`, `idx_favorites_user`, `idx_favorites_destination`, dan `idx_dest_wilayah` untuk mempercepat join, filter wilayah, dan urutan rating.
