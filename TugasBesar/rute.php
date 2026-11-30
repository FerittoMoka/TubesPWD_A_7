<?php
// Rute jalan untuk peta dan jadwal: jawaban dari cache server, OSRM hanya dihubungi saat cache kosong.
// GET rute.php?jalur=110.4915,-7.752;110.364203,-7.805285
// Balasan JSON: { garis: [[lat, lng], ...], km, menit, legs: [{km, menit}, ...] }
require_once __DIR__ . "/config/koneksi.php";
require_once __DIR__ . "/includes/rute_cache.php";

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: private, max-age=300");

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
