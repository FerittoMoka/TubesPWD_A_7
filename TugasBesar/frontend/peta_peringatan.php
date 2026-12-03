<?php
// Peringatan jam buka untuk panel rute di peta, dihitung hanya saat panel itu dibuka.
// Balasan JSON: { "peringatan": { "<id destinasi>": ["teks peringatan", ...] } }
require_once __DIR__ . "/../backend/config/koneksi.php";
require_once __DIR__ . "/../backend/includes/auth.php";
require_once __DIR__ . "/../backend/includes/rencana_jadwal.php";

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: private, no-store, max-age=0");
header("X-Content-Type-Options: nosniff");
header("X-Robots-Tag: noindex, nofollow");

if (!sudah_login()) {
    http_response_code(401);
    echo json_encode(array("error" => "Masuk dulu untuk melihat peringatan rute."));
    exit;
}

$uid = (int) $_SESSION["user_id"];
pastikan_rencana_hari($conn);

echo json_encode(array("peringatan" => (object) peringatan_jam_buka_rute($conn, $uid)), JSON_UNESCAPED_UNICODE);
