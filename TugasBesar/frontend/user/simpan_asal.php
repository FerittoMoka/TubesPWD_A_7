<?php
// Simpan titik awal rencana dari peta (peta.php) tanpa memuat ulang halaman.
// Token CSRF wajib, seperti toggle_rencana.php; pilihan destinasi dicari ulang di server
// agar koordinat dan nama tidak bisa dipalsukan dari browser.
header("Content-Type: application/json; charset=utf-8");
require_once __DIR__ . "/../../backend/config/koneksi.php";
require_once __DIR__ . "/../../backend/includes/auth.php";
require_once __DIR__ . "/../../backend/includes/csrf.php";
require_once __DIR__ . "/../../backend/includes/rencana_jadwal.php";

function jawab_asal($kode, $data) {
    http_response_code($kode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!sudah_login()) {
    jawab_asal(401, array("ok" => false, "pesan" => "Silakan masuk terlebih dahulu."));
}

if ($_SERVER["REQUEST_METHOD"] !== "POST" || !verify_csrf_token($_POST["csrf_token"] ?? "")) {
    jawab_asal(403, array("ok" => false, "pesan" => "Permintaan tidak valid."));
}

pastikan_rencana_hari($conn);
$uid = (int) $_SESSION["user_id"];
$kunci = trim((string) ($_POST["asal"] ?? ""));

/* "" = tanpa titik awal; baris meta lain (tanggal, revisi kalender) tetap. */
if ($kunci === "") {
    if (!hapus_asal_rencana($conn, $uid)) {
        jawab_asal(500, array("ok" => false, "pesan" => "Titik awal gagal dihapus."));
    }
    jawab_asal(200, array("ok" => true, "asal" => null));
}

if ($kunci === "tugu") {
    $asal = array("nama" => "Tugu Yogyakarta", "lat" => -7.782889, "lng" => 110.367083);
    $kunci_simpan = "tugu";
} elseif (strpos($kunci, "dest:") === 0) {
    $id = (int) substr($kunci, 5);
    $st = mysqli_prepare($conn, "SELECT nama, latitude, longitude FROM destinations WHERE id = ? AND status = 'aktif' LIMIT 1");
    mysqli_stmt_bind_param($st, "i", $id);
    mysqli_stmt_execute($st);
    $d = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
    mysqli_stmt_close($st);
    if (!$d || $d["latitude"] === null || $d["longitude"] === null) {
        jawab_asal(404, array("ok" => false, "pesan" => "Destinasi titik awal tidak ditemukan atau belum punya koordinat."));
    }
    $asal = array("nama" => (string) $d["nama"], "lat" => (float) $d["latitude"], "lng" => (float) $d["longitude"]);
    $kunci_simpan = "dest:" . $id;
} elseif ($kunci === "lokasi" || $kunci === "manual") {
    $pasangan = koordinat_parse($_POST["asal_lat"] ?? "", $_POST["asal_lng"] ?? "");
    if ($pasangan === null) {
        jawab_asal(400, array("ok" => false, "pesan" => "Koordinat titik awal tidak valid."));
    }
    $nama = $kunci === "lokasi" ? "Lokasi saya" : trim((string) ($_POST["asal_nama"] ?? ""));
    $asal = array("nama" => $nama !== "" ? $nama : "Titik awal", "lat" => $pasangan[0], "lng" => $pasangan[1]);
    $kunci_simpan = $kunci === "lokasi" ? "lokasi" : "manual";
} else {
    jawab_asal(400, array("ok" => false, "pesan" => "Pilihan titik awal tidak dikenal."));
}

if (!simpan_asal_rencana($conn, $uid, $asal["lat"], $asal["lng"], $asal["nama"], $kunci_simpan)) {
    jawab_asal(500, array("ok" => false, "pesan" => "Titik awal gagal disimpan."));
}

jawab_asal(200, array("ok" => true, "asal" => array(
    "nama"  => $asal["nama"],
    "lat"   => $asal["lat"],
    "lng"   => $asal["lng"],
    "kunci" => $kunci_simpan,
)));
