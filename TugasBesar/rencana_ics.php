<?php
// Ekspor jadwal Rencana Dolan ke kalender (.ics).
// Bisa lewat tautan berbagi (?token=...) atau langsung oleh pemilik yang sudah masuk.
// ?langganan=1 menampilkan berkas untuk langganan kalender, bukan unduhan sekali.
require_once __DIR__ . "/config/koneksi.php";
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/includes/rencana_jadwal.php";
require_once __DIR__ . "/includes/rencana_bagi.php";

pastikan_rencana_hari($conn);
pastikan_rencana_bagi($conn);

function ics_tolak($kode, $pesan) {
    http_response_code($kode);
    header("Content-Type: text/plain; charset=UTF-8");
    header("Cache-Control: no-store");
    echo $pesan;
    exit;
}

$token = trim((string) ($_GET["token"] ?? ""));
$langganan = !empty($_GET["langganan"]);
$sembunyi_biaya = false;

if ($token !== "") {
    /* Token kedaluwarsa/dimatikan dan token salah sama-sama ditolak tanpa membedakan alasannya. */
    $baris = ambil_baris_bagi($conn, $token);
    if ($baris === null) {
        ics_tolak(403, "Tautan berbagi tidak valid, sudah dimatikan, atau sudah kedaluwarsa.");
    }
    if (!bagi_sudah_terbuka($baris)) {
        ics_tolak(403, "Buka dulu tautan berbagi dan masukkan kode akses, lalu unduh kalender dari halaman itu.");
    }
    $uid = (int) $baris["user_id"];
    $sembunyi_biaya = (int) $baris["tanpa_biaya"] === 1;
} elseif (sudah_login()) {
    $uid = (int) $_SESSION["user_id"];
} else {
    ics_tolak(403, "Masuk ke Dolan Jogja atau gunakan tautan berbagi untuk mengunduh kalender.");
}

$data = muat_rencana_pengguna($conn, $uid);
$data["sembunyi_biaya"] = $sembunyi_biaya;

/* Filter opsional: lewati=id destinasi (dipisah koma) dan hari=N untuk satu hari saja. */
$lewati = array();
foreach (explode(",", (string) ($_GET["lewati"] ?? "")) as $v) {
    $v = (int) trim($v);
    if ($v > 0 && !in_array($v, $lewati, true)) { $lewati[] = $v; }
}
$hari = max(0, (int) ($_GET["hari"] ?? 0));
if ($hari > 0 && !isset($data["jadwal"][$hari])) {
    ics_tolak(404, "Hari yang diminta tidak ada di rencana ini.");
}

if (count($data["hari"]) === 0) {
    ics_tolak(404, "Rencana ini masih kosong, belum ada jadwal yang bisa diekspor.");
}
if ($data["tanggal_mulai"] === "") {
    ics_tolak(400, "Isi tanggal mulai di halaman Rencana Dolan agar jadwal bisa diekspor ke kalender.");
}

$jumlah_tampil = 0;
foreach ($data["hari"] as $h => $blok) {
    if ($hari > 0 && (int) $h !== $hari) { continue; }
    if (count($lewati) === 0) { $jumlah_tampil += count($blok["item"]); continue; }
    $saring = saring_jadwal_hari($conn, $blok, $data["jadwal"][$h], $lewati);
    $jumlah_tampil += count($saring["item_aktif"]);
}
if ($jumlah_tampil === 0) {
    ics_tolak(404, "Tidak ada destinasi yang bisa diekspor dengan filter itu.");
}

kirim_ics_rencana($data, $langganan, $lewati, $hari, $conn);
