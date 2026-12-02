<?php
/**
 * Konfigurasi Terpusat Dolan Jogja
 * Semua konstanta aplikasi didefinisikan di sini untuk kemudahan pemeliharaan.
 */

// ============================================================
// LIMIT UNGGANGAN
// ============================================================
define('UPLOAD_MAX_FOTO_PROFIL', 2 * 1024 * 1024);      // 2 MB
define('UPLOAD_MAX_FOTO_DESTINASI', 5 * 1024 * 1024);    // 5 MB
define('UPLOAD_MAX_FOTO_GALERI', 5 * 1024 * 1024);       // 5 MB
define('UPLOAD_MAX_LEBAR_GAMBAR', 1280);                  // Maksimal lebar pixel
define('UPLOAD_KUALITAS_JPEG', 82);                       // Kualitas JPEG (1-100)
define('UPLOAD_MAX_FOTO_GALERI_JUMLAH', 8);               // Maksimal foto per destinasi
define('UPLOAD_EXT_VALID', ['image/jpeg', 'image/png', 'image/webp']);

// ============================================================
// PEMBATAS PERCOBAAN (RATE LIMITING)
// ============================================================
define('RATE_LOGIN_MAX_AKUN', 6);        // Percobaan per akun
define('RATE_LOGIN_MAX_IP', 20);         // Percobaan per IP
define('RATE_LOGIN_WINDOW_SECONDS', 900); // 15 menit
define('RATE_REGISTER_MAX_IP', 5);       // Pendaftaran per IP
define('RATE_REGISTER_WINDOW_SECONDS', 3600); // 1 jam

// ============================================================
// DURASI KUNJUNGAN DEFAULT (MENIT)
// ============================================================
define('DURASI_MIN_DEFAULT', 15);
define('DURASI_MAX_DEFAULT', 720);

// ============================================================
// WILAYAH DIY
// ============================================================
define('WILAYAH_DIY', [
    "Kota Yogyakarta",
    "Sleman",
    "Bantul",
    "Gunungkidul",
    "Kulon Progo"
]);

// ============================================================
// BADGE TRAVELER
// ============================================================
define('BADGE_TRAVELER', [
    'baru'        => ['label' => 'Wisatawan Baru',        'kelas' => 'badge-baru'],
    'penjelajah'  => ['label' => 'Penjelajah Jogja',       'kelas' => 'badge-penjelajah'],
    'duta'        => ['label' => 'Duta Wisata Istimewa',   'kelas' => 'badge-duta'],
]);
define('BADGE_THRESHOLD_PENJELAJAH', 1);
define('BADGE_THRESHOLD_DUTA', 4);

// ============================================================
// PAGINASI & BATAS QUERY
// ============================================================
define('ADMIN_LOG_LIMIT_DEFAULT', 8);
define('ADMIN_LOG_LIMIT_MAX', 50);
define('DESTINASI_PER_HALAMAN', 12);

// ============================================================
// CACHE RUTE OSRM
// ============================================================
define('ROUTE_CACHE_TTL_SECONDS', 86400); // 1 hari

// ============================================================
// FUNGSI BANTUAN KONFIGURASI
// ============================================================

/**
 * Dapatkan nilai konfigurasi dengan fallback
 */
function config($kunci, $default = null) {
    static $cache = null;
    if ($cache === null) {
        $cache = [
            'upload' => [
                'max_profil' => UPLOAD_MAX_FOTO_PROFIL,
                'max_destinasi' => UPLOAD_MAX_FOTO_DESTINASI,
                'max_galeri' => UPLOAD_MAX_FOTO_GALERI,
                'max_lebar' => UPLOAD_MAX_LEBAR_GAMBAR,
                'kualitas' => UPLOAD_KUALITAS_JPEG,
                'max_galeri_jumlah' => UPLOAD_MAX_FOTO_GALERI_JUMLAH,
                'ext_valid' => UPLOAD_EXT_VALID,
            ],
            'rate' => [
                'login_akun' => RATE_LOGIN_MAX_AKUN,
                'login_ip' => RATE_LOGIN_MAX_IP,
                'login_window' => RATE_LOGIN_WINDOW_SECONDS,
                'register_ip' => RATE_REGISTER_MAX_IP,
                'register_window' => RATE_REGISTER_WINDOW_SECONDS,
            ],
            'durasi' => [
                'min' => DURASI_MIN_DEFAULT,
                'max' => DURASI_MAX_DEFAULT,
            ],
            'wilayah' => WILAYAH_DIY,
            'badge' => BADGE_TRAVELER,
            'paginasi' => [
                'admin_log_default' => ADMIN_LOG_LIMIT_DEFAULT,
                'admin_log_max' => ADMIN_LOG_LIMIT_MAX,
                'destinasi_per_halaman' => DESTINASI_PER_HALAMAN,
            ],
            'route_cache_ttl' => ROUTE_CACHE_TTL_SECONDS,
        ];
    }
    $kunci = explode('.', $kunci);
    $val = $cache;
    foreach ($kunci as $k) {
        if (!isset($val[$k])) return $default;
        $val = $val[$k];
    }
    return $val;
}

/**
 * Dapatkan label dan kelas badge berdasarkan jumlah ulasan
 */
function badge_traveler_info(int $jumlah_ulasan): array {
    if ($jumlah_ulasan <= BADGE_THRESHOLD_PENJELAJAH) {
        return BADGE_TRAVELER['baru'];
    }
    if ($jumlah_ulasan < BADGE_THRESHOLD_DUTA) {
        return BADGE_TRAVELER['penjelajah'];
    }
    return BADGE_TRAVELER['duta'];
}

/**
 * Validasi ukuran file upload
 */
function validasi_ukuran_upload(int $ukuran, string $jenis = 'profil'): bool {
    $maks = match ($jenis) {
        'profil' => UPLOAD_MAX_FOTO_PROFIL,
        'destinasi' => UPLOAD_MAX_FOTO_DESTINASI,
        'galeri' => UPLOAD_MAX_FOTO_GALERI,
        default => UPLOAD_MAX_FOTO_PROFIL,
    };
    return $ukuran > 0 && $ukuran <= $maks;
}

/**
 * Validasi tipe MIME upload
 */
function validasi_tipe_upload(string $mime): bool {
    return in_array($mime, UPLOAD_EXT_VALID, true);
}

/**
 * Dapatkan ekstensi dari MIME type
 */
function ekstensi_dari_mime(string $mime): string {
    static $peta = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    return $peta[$mime] ?? 'jpg';
}