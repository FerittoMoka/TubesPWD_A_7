<?php
// Rute jalan untuk peta dan jadwal: jawaban dari cache server, OSRM hanya dihubungi saat cache kosong.
// GET rute.php?jalur=110.4915,-7.752;110.364203,-7.805285
// Balasan JSON: { garis: [[lat, lng], ...], km, menit, legs: [{km, menit}, ...] }
require_once __DIR__ . "/../backend/config/koneksi.php";
require_once __DIR__ . "/../backend/includes/rute_cache.php";

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: private, max-age=300");

/* Asal permintaan harus dari situs ini sendiri. Browser modern mengirim Sec-Fetch-Site;
   Origin/Referer dipakai sebagai cadangan. Permintaan tanpa petunjuk asal (curl, skrip
   internal) tetap dilayani karena endpoint ini hanya berisi jarak rute, bukan data pengguna. */
function rute_asal_situs_sendiri($url) {
    $b = parse_url($url);
    if (!is_array($b) || empty($b["host"])) { return false; }
    $port = isset($b["port"]) ? (int) $b["port"] : (strtolower((string) ($b["scheme"] ?? "")) === "https" ? 443 : 80);
    /* HTTP_HOST sudah memuat port bila bukan port bawaan; samakan bentuknya lalu bandingkan host:port. */
    $host_kita = strtolower((string) ($_SERVER["HTTP_HOST"] ?? ""));
    if ($host_kita === "") { $host_kita = strtolower((string) ($_SERVER["SERVER_NAME"] ?? "")); }
    if (strpos($host_kita, ":") === false) {
        $https = !empty($_SERVER["HTTPS"]) && strtolower((string) $_SERVER["HTTPS"]) !== "off";
        $host_kita .= ":" . ($https ? 443 : 80);
    }
    return (strtolower((string) $b["host"]) . ":" . $port) === $host_kita;
}

$situs = strtolower((string) ($_SERVER["HTTP_SEC_FETCH_SITE"] ?? ""));
$asal = (string) ($_SERVER["HTTP_ORIGIN"] ?? "");
if ($asal === "") { $asal = (string) ($_SERVER["HTTP_REFERER"] ?? ""); }
$situs_lain = $situs !== "" && !in_array($situs, array("same-origin", "same-site", "none"), true);
if ($situs_lain || ($asal !== "" && !rute_asal_situs_sendiri($asal))) {
    http_response_code(403);
    echo json_encode(array("error" => "permintaan hanya dari situs ini"));
    exit;
}

/* Pembatas sederhana per sesi: halaman normal memakai cache, jadi 120 permintaan/5 menit
   sudah jauh lebih dari cukup dan mencegah endpoint ini dipakai menguras kuota OSRM. */
if (session_status() !== PHP_SESSION_ACTIVE) { @session_start(); }
$kini = time();
$riwayat = isset($_SESSION["rute_permintaan"]) && is_array($_SESSION["rute_permintaan"])
    ? $_SESSION["rute_permintaan"] : array();
$riwayat = array_values(array_filter($riwayat, function ($t) use ($kini) { return (int) $t > $kini - 300; }));
if (count($riwayat) >= 120) {
    http_response_code(429);
    header("Retry-After: 300");
    echo json_encode(array("error" => "terlalu banyak permintaan rute, coba lagi sebentar"));
    exit;
}
$riwayat[] = $kini;
$_SESSION["rute_permintaan"] = $riwayat;

$jalur = trim((string) ($_GET["jalur"] ?? ""));
$bagian = $jalur === "" ? array() : explode(";", $jalur);
$sah = count($bagian) >= 2 && count($bagian) <= 25;

/* Hanya angka koordinat yang diteruskan; bentuknya juga dirapikan agar kunci cache konsisten. */
$bersih = array();
if ($sah) {
    foreach ($bagian as $b) {
        if (!preg_match('/^(-?\d{1,3}(?:\.\d+)?),(-?\d{1,3}(?:\.\d+)?)$/', $b, $m)) { $sah = false; break; }
        $lng = (float) $m[1];
        $lat = (float) $m[2];
        if ($lng < -180 || $lng > 180 || $lat < -90 || $lat > 90) { $sah = false; break; }
        $bersih[] = json_encode($lng) . "," . json_encode($lat);
    }
}

if (!$sah) {
    http_response_code(400);
    echo json_encode(array("error" => "jalur tidak valid"));
    exit;
}

$rute = rute_tersimpan($conn, implode(";", $bersih));
if ($rute === null) {
    http_response_code(502);
    echo json_encode(array("error" => "rute tidak tersedia"));
    exit;
}

echo json_encode($rute, JSON_UNESCAPED_UNICODE);
