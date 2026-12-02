<?php
/* Uji regresi jadwal Rencana Dolan dan ekspor .ics.
   Jalankan: php tools/uji_jadwal.php
   Tidak memerlukan database: semua data uji dibuat di memori, tanpa query. */
if (!defined("BASE_URL")) { define("BASE_URL", "/"); }
require_once __DIR__ . "/../includes/rencana_jadwal.php";
require_once __DIR__ . "/../includes/rencana_bagi.php";

$gagal = 0;
$jumlah = 0;
function cek($nama, $syarat, $detail = "") {
    global $gagal, $jumlah;
    $jumlah++;
    if ($syarat) {
        echo "OK   " . $nama . "\n";
    } else {
        $gagal++;
        echo "GAGAL " . $nama . ($detail !== "" ? " — " . $detail : "") . "\n";
    }
}

/* Item tiruan dengan bentuk yang sama seperti hasil muat_rencana_pengguna(). */
function item_uji($did, $lat, $lng, $nama, $menit = 0, $jam_buka = "") {
    return array(
        "id" => $did * 10, "did" => $did, "nama" => $nama,
        "lokasi" => "Lokasi " . $nama, "kategori" => "Budaya",
        "latitude" => $lat, "longitude" => $lng,
        "durasi_menit" => $menit, "jam_buka" => $jam_buka, "hari_tutup" => "",
        "_min" => 10000, "_maks" => 20000,
    );
}
function ada_catatan($catatan, $potongan) {
    foreach ($catatan as $c) { if (strpos($c[1], $potongan) !== false) { return true; } }
    return false;
}

$dekat = array(-7.7956, 110.3695);
$jauh = array(-8.025852, 110.333022);

/* ---------- Jadwal dan durasi ---------- */
$dua = array(
    item_uji(1, $dekat[0], $dekat[1], "A", 120),
    item_uji(2, $dekat[0], $dekat[1], "B", 90),
);
$jad = susun_jadwal_hari($dua, 480);
cek("dua durasi isian: selesai 11.30", $jad["selesai"] === 690, "selesai=" . $jad["selesai"]);
cek("dua durasi isian: tanpa peringatan hari", count($jad["catatan_hari"]) === 0);
cek("dua durasi isian: km 0", $jad["km"] == 0.0, "km=" . $jad["km"]);

$tutup = susun_jadwal_hari(array(item_uji(3, $dekat[0], $dekat[1], "C", 420, "08.00-14.30")), 480);
cek("melewati jam tutup terdeteksi", ada_catatan($tutup["item"][0]["catatan"], "melewati jam tutup 14.30"));

$malam = susun_jadwal_hari(array(item_uji(4, $dekat[0], $dekat[1], "D", 120), item_uji(5, $dekat[0], $dekat[1], "E", 120)), 1200);
cek("selesai malam diberi peringatan", ada_catatan($malam["catatan_hari"], "malam"), json_encode($malam["catatan_hari"]));

$panjang = susun_jadwal_hari(array(
    item_uji(6, $dekat[0], $dekat[1], "F", 300),
    item_uji(7, $dekat[0], $dekat[1], "G", 300),
    item_uji(8, $dekat[0], $dekat[1], "H", 300),
), 480);
cek("rentang hari panjang diberi peringatan", ada_catatan($panjang["catatan_hari"], "Rentang hari"));

$jauh_bolak = array();
for ($i = 0; $i < 6; $i++) {
    $t = ($i % 2 === 0) ? $jauh : $dekat;
    $jauh_bolak[] = item_uji(20 + $i, $t[0], $t[1], "J" . $i, 60);
}
$perjalanan = susun_jadwal_hari($jauh_bolak, 480);
cek("total perjalanan panjang diberi peringatan", ada_catatan($perjalanan["catatan_hari"], "Total perjalanan"), json_encode($perjalanan["catatan_hari"]));

/* ---------- Durasi isian pengguna (wishlists.durasi_menit) ---------- */
/* Kategori "Budaya" = 90-120 menit. Isian pengguna menggantikan rentang itu, termasuk saat
   menentukan jam tiba pos berikutnya dan peringatan jam buka. */
$durasi_kustom = susun_jadwal_hari(array(
    item_uji(30, $dekat[0], $dekat[1], "Durasi kustom", 300),
    item_uji(31, $dekat[0], $dekat[1], "Tutup siang", 60, "08.00-12.00"),
), 480);
$durasi_bawaan = susun_jadwal_hari(array(
    item_uji(30, $dekat[0], $dekat[1], "Durasi kustom", 0),
    item_uji(31, $dekat[0], $dekat[1], "Tutup siang", 60, "08.00-12.00"),
), 480);
cek("durasi isian: pulang pos 1 memakai isian pengguna",
    $durasi_kustom["item"][0]["pulang"] === 780 && $durasi_bawaan["item"][0]["pulang"] === 600,
    "kustom=" . $durasi_kustom["item"][0]["pulang"] . " bawaan=" . $durasi_bawaan["item"][0]["pulang"]);
cek("durasi isian menggeser jam tiba pos berikutnya",
    $durasi_kustom["item"][1]["tiba"] === 780 && $durasi_bawaan["item"][1]["tiba"] === 600,
    "kustom=" . $durasi_kustom["item"][1]["tiba"] . " bawaan=" . $durasi_bawaan["item"][1]["tiba"]);
/* Satu basis batas atas: selesai - mulai selalu sama dengan perjalanan + waktu di lokasi,
   termasuk saat durasi masih rentang kategori dan ada waktu tempuh. */
$campur = susun_jadwal_hari(array(
    item_uji(32, $dekat[0], $dekat[1], "Kategori dekat", 0),
    item_uji(33, $jauh[0], $jauh[1], "Kategori jauh", 0),
), 480);
cek("jadwal: selesai - mulai = perjalanan + waktu di lokasi",
    $campur["menit_jalan"] > 0
    && ($campur["selesai"] - $campur["mulai"]) === ($campur["menit_jalan"] + $campur["menit_kunjungan"]),
    "span=" . ($campur["selesai"] - $campur["mulai"]) . " jumlah=" . ($campur["menit_jalan"] + $campur["menit_kunjungan"]));
cek("durasi isian memicu peringatan jam buka", ada_catatan($durasi_kustom["item"][1]["catatan"], "di luar jam buka"),
    json_encode($durasi_kustom["item"][1]["catatan"]));
cek("tanpa durasi isian: rentang kategori tidak memicu peringatan", count($durasi_bawaan["item"][1]["catatan"]) === 0,
    json_encode($durasi_bawaan["item"][1]["catatan"]));
/* Dua kueri ini menyuplai jam tiba di panel peta dan peringatan jam buka. Kolom durasi isian
   pengguna tidak boleh hilang, kalau tidak keduanya diam-diam kembali ke rentang kategori. */
foreach (array(
    "peringatan peta" => array("../includes/rencana_jadwal.php", '/function peringatan_jam_buka_rute.*?SELECT (.*?) FROM/s'),
    "panel peta" => array("../peta.php", '/\$st_r = mysqli_prepare\(.*?SELECT (.*?) FROM/s'),
) as $nama_cek => $kueri) {
    preg_match($kueri[1], file_get_contents(__DIR__ . "/" . $kueri[0]), $kolom);
    cek($nama_cek . ": kueri memilih durasi isian pengguna",
        strpos($kolom[1] ?? "", "w.durasi_menit") !== false, json_encode($kolom[1] ?? ""));
}
/* Panel peta menghitung jam tiba dari leg + durasi, jadi basisnya harus batas atas seperti
   susun_jadwal_hari() di server: pos berikutnya berangkat dari durasi_maks, bukan durasi_min. */
preg_match('/function waktuHari\(g\).*?\n    \}/s', file_get_contents(__DIR__ . "/../peta.php"), $waktu_hari);
$badan_waktu = $waktu_hari[0] ?? "";
cek("panel peta: waktuHari berangkat dari durasi_maks",
    strpos($badan_waktu, "waktu += it.durasi_maks") !== false
    && strpos($badan_waktu, "waktu += it.durasi_min") === false,
    $badan_waktu === "" ? "fungsi waktuHari tidak ditemukan" : preg_replace('/\s+/', ' ', substr($badan_waktu, 0, 160)));

/* ---------- Saring perjalanan (dipakai Mode Perjalanan dan .ics) ---------- */
$blok = array("item" => $dua);
$saring = saring_jadwal_hari(null, $blok, $jad, array(1));
cek("saring: pos aktif tinggal 2", $saring["pos_aktif"] === array(2), json_encode($saring["pos_aktif"]));
cek("saring: pos 1 tercatat dilewati", $saring["dilewati"] === array(1));
cek("saring: selesai dihitung ulang", $saring["jadwal"]["selesai"] === 570, "selesai=" . $saring["jadwal"]["selesai"]);
cek("saring: tiba pos 2 tetap 08.00", $saring["per_pos"][2]["tiba"] === 480);

$geser = saring_jadwal_hari(null, $blok, $jad, array(), 600);
cek("saring: mulai dari sekarang menggeser jadwal", $geser["jadwal"]["mulai"] === 600 && $geser["jadwal"]["selesai"] === 810,
    "mulai=" . $geser["jadwal"]["mulai"] . " selesai=" . $geser["jadwal"]["selesai"]);
cek("saring: tanpa filter mempertahankan jumlah item", count($geser["item_aktif"]) === 2);
cek("lewati: id tidak valid/duplikat dibuang", id_lewati_dari_teks("3, 3, 0, -2, 7") === array(3, 7));

/* Bentuk jadwal metadata dari muat_rencana_pengguna(..., false). */
$placeholder = susun_jadwal_hari(array(), 480, null, null);
$placeholder["metadata_saja"] = true;
$saring_placeholder = saring_jadwal_hari(null, $blok, $placeholder, array());
cek("saring: jadwal placeholder diisi ulang", count($saring_placeholder["jadwal"]["item"]) === 2);
cek("saring: penanda metadata hilang setelah dihitung", empty($saring_placeholder["jadwal"]["metadata_saja"]));
cek("saring: jadwal penuh tidak dihitung ulang", saring_jadwal_hari(null, $blok, $jad, array())["jadwal"] === $jad);
/* Mode Perjalanan memuat metadata saja lalu menghitung satu hari; hasilnya harus sama. */
cek("saring: jadwal placeholder sama dengan pemuatan penuh", $saring_placeholder["jadwal"] == $jad);
$saring_malas = saring_jadwal_hari(null, $blok, $saring_placeholder["jadwal"], array(1));
cek("saring: lewati dari jadwal malas sama dengan pemuatan penuh",
    $saring_malas["jadwal"] == saring_jadwal_hari(null, $blok, $jad, array(1))["jadwal"]);

/* ---------- Ekspor .ics ---------- */
$ics_items = array(
    item_uji(1, -7.752, 110.4915, "Prambanan", 120),
    item_uji(2, -7.805285, 110.364203, "Keraton", 90),
);
$ics_jad = susun_jadwal_hari($ics_items, 480, info_hari("2026-12-05", 1));
$data = array(
    "uid" => 7,
    "hari" => array(1 => array("item" => $ics_items)),
    "jadwal" => array(1 => $ics_jad),
    "tanggal_mulai" => "2026-12-05",
    "sembunyi_biaya" => false,
    "revisi" => 3,
    "diubah" => "2026-12-01 08:00:00",
);
$ics = buat_ics_rencana($data);
cek("ics: 2 kunjungan + 1 perjalanan", substr_count($ics, "BEGIN:VEVENT") === 3,
    "vevent=" . substr_count($ics, "BEGIN:VEVENT"));
cek("ics: UID kunjungan memakai id pengguna + destinasi", strpos($ics, "UID:dolan-item-u7-d1@dolanjogja") !== false);
cek("ics: UID perjalanan memakai id pengguna + destinasi", strpos($ics, "UID:dolan-jalan-u7-d2@dolanjogja") !== false);
cek("ics: perjalanan transparan", strpos($ics, "TRANSP:TRANSPARENT") !== false);
cek("ics: baris tidak melebihi 75 oktet", (function ($teks) {
    foreach (explode("\r\n", $teks) as $b) { if (strlen($b) > 75) { return false; } }
    return true;
})($ics));
cek("ics: semua baris diakhiri CRLF", substr($ics, -2) === "\r\n" && strpos(str_replace("\r\n", "", $ics), "\n") === false);

$tanpa = buat_ics_rencana($data, array(1));
cek("ics: filter lewati menyisakan 1 kunjungan", substr_count($tanpa, "BEGIN:VEVENT") === 1,
    "vevent=" . substr_count($tanpa, "BEGIN:VEVENT"));
cek("ics: filter lewati membuang destinasi", strpos($tanpa, "Prambanan") === false);

$tiga = array($ics_items[0], $ics_items[1], item_uji(3, $dekat[0], $dekat[1], "Malioboro", 60));
$data_tiga = $data;
$data_tiga["hari"][1]["item"] = $tiga;
$data_tiga["jadwal"][1] = susun_jadwal_hari($tiga, 480, info_hari("2026-12-05", 1));
$ics_tiga = buat_ics_rencana($data_tiga, array(1));
cek("ics: leg memakai destinasi aktif sebelumnya", strpos($ics_tiga, "Rute: Keraton ke Malioboro") !== false);

$semua_dilewati = buat_ics_rencana($data, array(1, 2));
cek("ics: semua destinasi dilewati tidak menghasilkan event", substr_count($semua_dilewati, "BEGIN:VEVENT") === 0);

$hari_lain = buat_ics_rencana($data, array(), 2);
cek("ics: filter hari lain tidak menghasilkan event", substr_count($hari_lain, "BEGIN:VEVENT") === 0);

/* Ekspor hari=N saja memakai jadwal placeholder dari muat_rencana_pengguna(..., false):
   jadwal hari terpilih dihitung ulang, hari lain tidak, dan hasilnya sama dengan pemuatan penuh. */
$hari2_items = array(item_uji(4, $dekat[0], $dekat[1], "Malioboro", 60));
$data_dua_hari = $data;
$data_dua_hari["hari"][2] = array("item" => $hari2_items);
$data_dua_hari["jadwal"][2] = susun_jadwal_hari($hari2_items, 480, info_hari("2026-12-05", 2));
$data_malas = $data_dua_hari;
foreach ($data_malas["jadwal"] as $h => $jad_h) {
    $data_malas["jadwal"][$h] = susun_jadwal_hari(array(), $jad_h["mulai"],
        info_hari("2026-12-05", $h), null, $jad_h["asal"]);
    $data_malas["jadwal"][$h]["metadata_saja"] = true;
}
$tanpa_stamp = function ($teks) {
    $baris = array();
    foreach (explode("\r\n", $teks) as $b) { if (strpos($b, "DTSTAMP:") !== 0) { $baris[] = $b; } }
    return implode("\r\n", $baris);
};
$penuh_hari1 = buat_ics_rencana($data_dua_hari, array(), 1);
$malas_hari1 = buat_ics_rencana($data_malas, array(), 1);
cek("ics: hari=N dari jadwal placeholder sama dengan pemuatan penuh",
    $tanpa_stamp($penuh_hari1) === $tanpa_stamp($malas_hari1));
cek("ics: hari=N hanya mengekspor hari itu", substr_count($malas_hari1, "BEGIN:VEVENT") === 3
    && strpos($malas_hari1, "Malioboro") === false,
    "vevent=" . substr_count($malas_hari1, "BEGIN:VEVENT"));
$malas_hari2 = buat_ics_rencana($data_malas, array(), 2);
cek("ics: hari=N menghitung ulang hari terpilih saja", substr_count($malas_hari2, "BEGIN:VEVENT") === 1
    && strpos($malas_hari2, "Malioboro") !== false,
    "vevent=" . substr_count($malas_hari2, "BEGIN:VEVENT"));
$malas_lewati = buat_ics_rencana($data_malas, array(1), 1);
cek("ics: hari=N + lewati memakai jadwal tersaring", substr_count($malas_lewati, "BEGIN:VEVENT") === 1
    && strpos($malas_lewati, "Prambanan") === false);

$ics_items[0]["id"] = 999;
$data2 = $data;
$data2["hari"][1]["item"] = $ics_items;
$data2["jadwal"][1] = susun_jadwal_hari($ics_items, 480, info_hari("2026-12-05", 1));
$ics2 = buat_ics_rencana($data2);
cek("ics: UID tidak berubah saat id wishlist berubah", strpos($ics2, "UID:dolan-item-u7-d1@dolanjogja") !== false);

/* Basis durasi pada ekspor: DTEND memakai batas atas kategori, dan isian pengguna menggantikannya. */
$ics_kategori = array(
    item_uji(8, $dekat[0], $dekat[1], "Kategori A", 0),
    item_uji(9, $dekat[0], $dekat[1], "Kategori B", 0),
);
$jad_kategori = susun_jadwal_hari($ics_kategori, 480, info_hari("2026-12-05", 1));
$data_kategori = $data;
$data_kategori["hari"] = array(1 => array("item" => $ics_kategori));
$data_kategori["jadwal"] = array(1 => $jad_kategori);
$ics_kategori_teks = buat_ics_rencana($data_kategori);
$kategori_kedua = $jad_kategori["item"][1];
cek("ics: DTSTART kunjungan kategori = jam tiba jadwal",
    strpos($ics_kategori_teks, "DTSTART:" . ics_waktu_utc("2026-12-05", $kategori_kedua["tiba"])) !== false);
cek("ics: DTEND kunjungan kategori memakai batas atas",
    $kategori_kedua["pulang"] - $kategori_kedua["tiba"] === 120
    && strpos($ics_kategori_teks, "DTEND:" . ics_waktu_utc("2026-12-05", $kategori_kedua["pulang"])) !== false,
    "durasi=" . ($kategori_kedua["pulang"] - $kategori_kedua["tiba"]));
$isian_ics = array(item_uji(10, $dekat[0], $dekat[1], "Isian", 45));
$jad_isian = susun_jadwal_hari($isian_ics, 480, info_hari("2026-12-05", 1));
$data_isian = $data;
$data_isian["hari"] = array(1 => array("item" => $isian_ics));
$data_isian["jadwal"] = array(1 => $jad_isian);
cek("ics: durasi isian pengguna dipakai di DTEND",
    strpos(buat_ics_rencana($data_isian), "DTEND:" . ics_waktu_utc("2026-12-05", 480 + 45)) !== false);

echo "\n" . ($jumlah - $gagal) . "/" . $jumlah . " pemeriksaan lolos.\n";
exit($gagal === 0 ? 0 : 1);
