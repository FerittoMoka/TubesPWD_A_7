<?php
// Cache rute OSRM di server. Satu hasil per deretan koordinat ("lng,lat;lng,lat..."),
// dipakai jadwal, peta, halaman publik, dan Mode Perjalanan agar OSRM tidak dipanggil
// berkali-kali dari tiap halaman.
//
// Bentuk hasil sama dengan jawaban rute.php:
// array("garis" => [[lat, lng], ...], "km" => float, "menit" => int, "legs" => [["km", "menit"], ...])

/* Umur pakai hasil OSRM sebelum dianggap basi dan diambil ulang (detik).
   Tanpa batas umur, waktu tempuh bisa membeku pada hasil lama saat kondisi jalan berubah. */
if (!defined("ROUTE_CACHE_TTL_SECONDS")) { define("ROUTE_CACHE_TTL_SECONDS", 86400); }

/* Tabel dibuat sendiri saat pertama dibutuhkan, seperti rencana_hari/rencana_meta. */
function pastikan_rute_cache($conn) {
    try {
        return (bool) @mysqli_query($conn, "CREATE TABLE IF NOT EXISTS rute_cache (
            kunci CHAR(40) NOT NULL PRIMARY KEY,
            jalur TEXT NOT NULL,
            km DECIMAL(8,2) NOT NULL,
            menit INT NOT NULL,
            legs MEDIUMTEXT NOT NULL,
            garis MEDIUMTEXT NOT NULL,
            dibuat DATETIME NOT NULL,
            terpakai DATETIME NOT NULL,
            KEY idx_terpakai (terpakai)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) {
        return false;
    }
}

/* Jalur OSRM untuk item rencana berurutan, atau "" bila ada titik tanpa koordinat.
   Angka ditulis lewat json_encode supaya sama persis dengan kunci yang dikirim browser. */
function jalur_rute_items($items) {
    $bagian = array();
    foreach ($items as $it) {
        if (!array_key_exists("latitude", $it) || !array_key_exists("longitude", $it)) { return ""; }
        if ($it["latitude"] === null || $it["longitude"] === null) { return ""; }
        $bagian[] = json_encode((float) $it["longitude"]) . "," . json_encode((float) $it["latitude"]);
    }
    return count($bagian) >= 2 ? implode(";", $bagian) : "";
}

/* Jawaban OSRM -> bentuk ringkas yang disimpan. Null bila jawaban tidak lengkap. */
function normalisasi_rute_osrm($j) {
    if (!is_array($j) || empty($j["routes"][0]["geometry"]["coordinates"])) { return null; }
    $rute = $j["routes"][0];
    $garis = array();
    foreach ($rute["geometry"]["coordinates"] as $c) {
        if (!isset($c[0]) || !isset($c[1])) { continue; }
        $garis[] = array((float) $c[1], (float) $c[0]);
    }
    if (count($garis) < 2) { return null; }
    $legs = array();
    foreach (($rute["legs"] ?? array()) as $l) {
        $legs[] = array(
            "km" => round(((float) $l["distance"]) / 1000, 2),
            "menit" => max(1, (int) round(((float) $l["duration"]) / 60)),
        );
    }
    return array(
        "garis" => $garis,
        "km" => round(((float) $rute["distance"]) / 1000, 2),
        "menit" => max(1, (int) round(((float) $rute["duration"]) / 60)),
        "legs" => $legs,
    );
}

function ambil_rute_cache($conn, $jalur) {
    try {
        $st = @mysqli_prepare($conn, "SELECT km, menit, legs, garis, UNIX_TIMESTAMP(dibuat) AS dibuat_ts FROM rute_cache WHERE kunci = ?");
        if (!$st) { return null; }
        $kunci = sha1($jalur);
        mysqli_stmt_bind_param($st, "s", $kunci);
        mysqli_stmt_execute($st);
        $baris = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
        mysqli_stmt_close($st);
    } catch (Throwable $e) {
        return null;
    }
    if (!$baris) { return null; }
    /* Entri yang lebih tua dari ROUTE_CACHE_TTL_SECONDS dianggap tidak ada: rute_tersimpan()
       akan meminta OSRM lagi lalu menyegarkan baris yang sama. Batas bawah 1 hari menjaga
       nilai konfigurasi 0/negatif tidak membuat semua entri basi. */
    $dibuat_ts = (int) ($baris["dibuat_ts"] ?? 0);
    if ($dibuat_ts <= 0 || $dibuat_ts < time() - max(1, (int) ROUTE_CACHE_TTL_SECONDS)) { return null; }
    $legs = json_decode((string) $baris["legs"], true);
    $garis = json_decode((string) $baris["garis"], true);
    if (!is_array($legs) || !is_array($garis) || count($garis) < 2) { return null; }
    return array(
        "garis" => $garis,
        "km" => (float) $baris["km"],
        "menit" => (int) $baris["menit"],
        "legs" => $legs,
    );
}

/* Buang entri yang tidak ditulis/diperbarui selama $umur_hari, memakai kolom terpakai.
   Sengaja hanya dipanggil dari simpan_rute_cache(): pembacaan cache di halaman tidak menambah kerja,
   dan pembersihan ini pun jarang (lihat mt_rand di bawah). */
function bersihkan_rute_cache($conn, $umur_hari = 30) {
    $umur_hari = max(1, (int) $umur_hari);
    /* Database lama belum punya indeks terpakai; ALTER gagal tanpa efek bila indeksnya sudah ada. */
    try { @mysqli_query($conn, "ALTER TABLE rute_cache ADD INDEX idx_terpakai (terpakai)"); } catch (Throwable $e) {}
    try {
        $ok = @mysqli_query($conn, "DELETE FROM rute_cache WHERE terpakai < (NOW() - INTERVAL " . $umur_hari . " DAY)");
        return $ok ? (int) mysqli_affected_rows($conn) : 0;
    } catch (Throwable $e) {
        return 0;
    }
}

function simpan_rute_cache($conn, $jalur, $rute) {
    try {
        $st = @mysqli_prepare($conn, "INSERT INTO rute_cache (kunci, jalur, km, menit, legs, garis, dibuat, terpakai)
            VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())
            ON DUPLICATE KEY UPDATE km = VALUES(km), menit = VALUES(menit), legs = VALUES(legs),
                garis = VALUES(garis), dibuat = NOW(), terpakai = NOW()");
        if (!$st) { return false; }
        $kunci = sha1($jalur);
        $km = (float) $rute["km"];
        $menit = (int) $rute["menit"];
        $legs = json_encode($rute["legs"], JSON_UNESCAPED_UNICODE);
        $garis = json_encode($rute["garis"], JSON_UNESCAPED_UNICODE);
        mysqli_stmt_bind_param($st, "ssdiss", $kunci, $jalur, $km, $menit, $legs, $garis);
        $ok = mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
        /* Penulisan cache jarang terjadi, jadi di sinilah pembersihan berkala dijalankan (~1 dari 20). */
        if ($ok && mt_rand(1, 20) === 1) { bersihkan_rute_cache($conn); }
        return (bool) $ok;
    } catch (Throwable $e) {
        return false;
    }
}

/* Ambil dari OSRM sekali; batas waktu pendek supaya halaman tidak menunggu lama. */
function minta_rute_osrm($jalur) {
    $url = "https://router.project-osrm.org/route/v1/driving/" . $jalur
        . "?overview=full&geometries=geojson";
    $teks = "";

    if (function_exists("curl_init")) {
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT => "DolanJogja/1.0 (cache rute)",
        ));
        $isi = curl_exec($ch);
        $kode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($isi !== false && $kode === 200) { $teks = (string) $isi; }
    } else {
        $konteks = stream_context_create(array("http" => array(
            "timeout" => 4,
            "header" => "User-Agent: DolanJogja/1.0 (cache rute)\r\n",
        )));
        $isi = @file_get_contents($url, false, $konteks);
        if ($isi !== false) { $teks = (string) $isi; }
    }

    if ($teks === "") { return null; }
    $j = json_decode($teks, true);
    return is_array($j) ? normalisasi_rute_osrm($j) : null;
}

/* Cache -> OSRM -> simpan. Null bila tidak tersedia; kegagalan pertama menghentikan
   percobaan berikutnya pada permintaan yang sama agar satu halaman tidak menunggu berkali-kali. */
function rute_tersimpan($conn, $jalur) {
    static $siap = false;
    static $putus = false;
    if ($jalur === "") { return null; }
    if (!$siap) { pastikan_rute_cache($conn); $siap = true; }

    $rute = ambil_rute_cache($conn, $jalur);
    if ($rute !== null) { return $rute; }
    /* Kegagalan OSRM ditunda sebentar per sesi agar halaman berikutnya tidak menunggu 4 detik lagi. */
    if ($putus || (session_status() === PHP_SESSION_ACTIVE
        && !empty($_SESSION["rute_gagal_sampai"]) && time() < (int) $_SESSION["rute_gagal_sampai"])) {
        return null;
    }

    $rute = minta_rute_osrm($jalur);
    if ($rute === null) {
        $putus = true;
        if (session_status() === PHP_SESSION_ACTIVE) { $_SESSION["rute_gagal_sampai"] = time() + 60; }
        return null;
    }
    if (session_status() === PHP_SESSION_ACTIVE) { unset($_SESSION["rute_gagal_sampai"]); }
    simpan_rute_cache($conn, $jalur, $rute);
    return $rute;
}
