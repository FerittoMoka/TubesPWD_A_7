<?php
/* Uji paritas aturan jadwal: waktuHari() di peta.php harus menghasilkan jam yang sama
   dengan susun_jadwal_hari() di server untuk leg dan durasi yang sama.
   Jalankan: php tools/uji_paritas_jadwal.php
   Tidak memerlukan database; dilewati (exit 0) bila Node tidak tersedia.
   Leg diambil dari hasil server, jadi yang diuji adalah aturan durasi dan urutan pos,
   bukan sumber waktu tempuh. */
if (!defined("BASE_URL")) { define("BASE_URL", "/"); }
require_once __DIR__ . "/../includes/rencana_jadwal.php";

$sumber = (string) @file_get_contents(__DIR__ . "/../peta.php");
preg_match('/function waktuHari\(g\).*?\n    \}/s', $sumber, $cocok);
$fungsi = $cocok[0] ?? "";
if ($fungsi === "") {
    fwrite(STDERR, "GAGAL fungsi waktuHari() tidak ditemukan di peta.php\n");
    exit(1);
}

function item_paritas($did, $lat, $lng, $menit) {
    return array("id" => $did, "did" => $did, "nama" => "Pos " . $did, "kategori" => "Budaya",
        "latitude" => $lat, "longitude" => $lng, "durasi_menit" => $menit,
        "jam_buka" => "", "hari_tutup" => "");
}

$dekat = array(-7.7956, 110.3695);
$jauh = array(-8.025852, 110.333022);
$kasus = array(
    array(
        "nama" => "kategori + isian tanpa titik awal",
        "mulai" => 480,
        "asal" => null,
        "item" => array(item_paritas(1, $dekat[0], $dekat[1], 0), item_paritas(2, $jauh[0], $jauh[1], 45), item_paritas(3, $dekat[0], $dekat[1], 0)),
    ),
    array(
        "nama" => "dengan titik awal",
        "mulai" => 540,
        "asal" => array("lat" => $jauh[0], "lng" => $jauh[1], "nama" => "Titik awal"),
        "item" => array(item_paritas(4, $dekat[0], $dekat[1], 0), item_paritas(5, $jauh[0], $jauh[1], 30)),
    ),
    array(
        "nama" => "semua isian tanpa waktu tempuh",
        "mulai" => 1200,
        "asal" => null,
        "item" => array(item_paritas(6, $dekat[0], $dekat[1], 120), item_paritas(7, $dekat[0], $dekat[1], 90)),
    ),
);

$fixtures = array();
$harap = array();
foreach ($kasus as $k) {
    $jad = susun_jadwal_hari($k["item"], $k["mulai"], null, null, $k["asal"]);
    $geser = $k["asal"] ? 0 : -1;
    $legs = array();
    $item_js = array();
    foreach ($k["item"] as $i => $it) {
        list($dmin, $dmax) = durasi_kunjungan_menit($it["kategori"]);
        if (!empty($it["durasi_menit"])) { $dmin = $dmax = (int) $it["durasi_menit"]; }
        $item_js[] = array("durasi_min" => $dmin, "durasi_maks" => $dmax);
        $pos_leg = $i + $geser;
        if ($pos_leg >= 0) { $legs[$pos_leg] = array("menit" => (int) $jad["item"][$i]["menit_jalan"]); }
    }
    ksort($legs);
    $fixtures[] = array(
        "nama" => $k["nama"], "hari" => 1, "mulai" => $k["mulai"],
        "asal" => $k["asal"] ? array("nama" => $k["asal"]["nama"]) : null,
        "legs" => array_values($legs), "item" => $item_js,
    );
    $tiba = array();
    foreach ($jad["item"] as $j) { $tiba[] = (int) $j["tiba"]; }
    $harap[] = array("nama" => $k["nama"], "tiba" => $tiba,
        "selesai" => (int) $jad["selesai"], "kunjungan" => (int) $jad["menit_kunjungan"]);
}

/* Fungsi JS dipakai apa adanya dari peta.php, bersama global kecil yang dibacanya. */
$js = "var jamMulaiHari = {}, legsHari = {}, asalRute = null;\n"
    . $fungsi . "\n"
    . "var fixtures = " . json_encode($fixtures) . ";\n"
    . "var hasil = fixtures.map(function (f) {\n"
    . "  jamMulaiHari = {}; legsHari = {}; asalRute = f.asal;\n"
    . "  jamMulaiHari[f.hari] = f.mulai;\n"
    . "  legsHari[f.hari] = f.legs;\n"
    . "  var w = waktuHari({ hari: f.hari, item: f.item });\n"
    . "  return { tiba: w.tiba, selesai: w.selesai, kunjungan: w.kunjungan };\n"
    . "});\n"
    . "console.log(JSON.stringify(hasil));\n";
/* tempnam() sudah membuat berkas; nama itu dipakai apa adanya karena Node tidak butuh
   ekstensi .js, sehingga tidak ada berkas yatim yang tertinggal. */
$berkas = tempnam(sys_get_temp_dir(), "paritas");
if ($berkas === false) {
    echo "LEWAT: berkas sementara tidak bisa dibuat; uji paritas tidak dijalankan.\n";
    exit(0);
}
file_put_contents($berkas, $js);
$keluaran = shell_exec("node " . escapeshellarg($berkas) . " 2>&1");
@unlink($berkas);

if ($keluaran === null || trim($keluaran) === "") {
    echo "LEWAT: Node tidak tersedia; uji paritas panel vs server tidak dijalankan.\n";
    exit(0);
}
$hasil = json_decode(trim($keluaran), true);
if (!is_array($hasil)) {
    fwrite(STDERR, "GAGAL keluaran Node tidak terbaca: " . trim($keluaran) . "\n");
    exit(1);
}

$gagal = 0;
foreach ($harap as $i => $h) {
    $dapat = $hasil[$i] ?? array();
    $sama = ($dapat["tiba"] ?? null) === $h["tiba"]
        && (int) ($dapat["selesai"] ?? -1) === $h["selesai"]
        && (int) ($dapat["kunjungan"] ?? -1) === $h["kunjungan"];
    echo ($sama ? "OK   " : "GAGAL ") . "paritas: " . $h["nama"];
    if (!$sama) {
        $gagal++;
        echo " — panel tiba=" . json_encode($dapat["tiba"] ?? null)
            . " selesai=" . json_encode($dapat["selesai"] ?? null)
            . " kunjungan=" . json_encode($dapat["kunjungan"] ?? null)
            . " | server tiba=" . json_encode($h["tiba"])
            . " selesai=" . $h["selesai"] . " kunjungan=" . $h["kunjungan"];
    }
    echo "\n";
}
echo "\n" . (count($harap) - $gagal) . "/" . count($harap) . " paritas panel vs server lolos.\n";
exit($gagal === 0 ? 0 : 1);
