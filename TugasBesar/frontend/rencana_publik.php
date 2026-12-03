<?php
// Halaman publik hanya-baca untuk Rencana Dolan yang dibagikan lewat token.
require_once __DIR__ . "/../backend/config/koneksi.php";
require_once __DIR__ . "/../backend/includes/auth.php";
require_once __DIR__ . "/../backend/includes/csrf.php";
require_once __DIR__ . "/../backend/includes/rencana_jadwal.php";
require_once __DIR__ . "/../backend/includes/rencana_bagi.php";

// Halaman ini berisi tautan berbagi: jangan diindeks mesin pencari, dan token
// di URL tidak boleh ikut terkirim sebagai Referer saat pengunjung pindah halaman.
header("X-Robots-Tag: noindex, nofollow");
header("Referrer-Policy: no-referrer");

pastikan_rencana_hari($conn);
pastikan_rencana_bagi($conn);

$token = trim((string) ($_GET["token"] ?? ""));
$baris = ambil_baris_bagi($conn, $token);

if ($baris === null) {
    $judul = "Tautan tidak ditemukan";
    $pesan_tidak_ada = "Tautan berbagi ini tidak valid, sudah dimatikan, atau sudah kedaluwarsa.";
    require __DIR__ . "/../backend/includes/bagi_tidak_ada.php";
    exit;
}

/* ---------- Salin rencana ke akun pengunjung ---------- */
$pesan_salin = "";
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["aksi"] ?? "") === "salin") {
    if (!sudah_login()) {
        header("Location: " . BASE_URL . "auth/login.php");
        exit;
    }
    if (!verify_csrf_token($_POST["csrf_token"] ?? "")) {
        $pesan_salin = "Sesi sudah berakhir. Muat ulang halaman lalu coba lagi.";
    } elseif (bagi_sudah_terbuka($baris)) {
        list($ok_salin, $info_salin) = salin_rencana_bagi($conn, $token, (int) $_SESSION["user_id"]);
        if ($ok_salin) {
            $_SESSION["rencana_pesan"] = array("sukses", "Rencana disalin ke akun Anda (" . (int) $info_salin
                . " destinasi). Rencana sebelumnya bisa dikembalikan lewat tombol Batalkan aksi.");
            header("Location: " . BASE_URL . "user/rencana.php");
            exit;
        }
        $pesan_salin = $info_salin;
    }
}

/* ---------- Kode akses ---------- */
list($pesan_kode, $kode_terbuka) = bagi_proses_kode($baris, $token);
if ($kode_terbuka) {
    header("Location: " . url_rencana_publik($token));
    exit;
}

if (!bagi_sudah_terbuka($baris)) {
    $judul = "Rencana Dolan (dibagikan)";
    require_once __DIR__ . "/../backend/includes/header.php";
    $kode_eyebrow = "Rencana dibagikan";
    $kode_aksi = url_rencana_publik($token);
    $kode_tombol = "Buka rencana";
    $kode_keterangan = ", lalu masukkan di sini. Halaman ini tidak bisa diubah dari sisi pengunjung.";
    $kode_tautan = "";
    require __DIR__ . "/../backend/includes/bagi_kode.php";
    require_once __DIR__ . "/../backend/includes/footer.php";
    exit;
}

catat_akses_bagi($conn, $token);

$data = muat_rencana_pengguna($conn, (int) $baris["user_id"]);
$tampil_biaya = (int) $baris["tanpa_biaya"] === 0;

$teks_wa = "Rencana Dolan Jogja";
if (count($data["hari"]) > 0) {
    $teks_wa .= " (" . count($data["hari"]) . " hari, " . (int) $data["jumlah_item"] . " destinasi)";
    if ($data["tanggal_mulai"] !== "") { $teks_wa .= " mulai " . tanggal_ringkas($data["tanggal_mulai"]); }
}
$teks_wa .= ": " . url_rencana_publik($token);
if (bagi_terkunci($baris)) { $teks_wa .= " (kode akses diminta saat dibuka)"; }
$tautan_wa = "https://wa.me/?text=" . rawurlencode($teks_wa);
$tautan_hari_ini = url_rencana_hari_ini($token);
$boleh_salin = sudah_login() && (int) $_SESSION["user_id"] !== (int) $baris["user_id"];

/* Titik untuk peta rute baca-saja: hanya item yang punya koordinat. */
$peta_hari = array();
$peta_titik = 0;
foreach ($data["hari"] as $h_peta => $blok_peta) {
    $item_peta = array();
    foreach ($blok_peta["item"] as $r_peta) {
        if ($r_peta["latitude"] === null || $r_peta["longitude"] === null) { continue; }
        $item_peta[] = array(
            "nama" => $r_peta["nama"],
            "lat"  => (float) $r_peta["latitude"],
            "lng"  => (float) $r_peta["longitude"],
        );
    }
    if (count($item_peta) > 0) { $peta_hari[] = array("hari" => (int) $h_peta, "item" => $item_peta); }
    $peta_titik += count($item_peta);
}
/* Titik awal ikut digambar agar panjang rute di peta sama dengan jarak di jadwal. */
$peta_asal = null;
if (!empty($data["asal"])) {
    $peta_asal = array(
        "nama" => $data["asal"]["nama"],
        "lat"  => (float) $data["asal"]["lat"],
        "lng"  => (float) $data["asal"]["lng"],
    );
}
$tampil_peta = ($peta_titik + ($peta_asal !== null ? 1 : 0)) >= 2;

$judul = "Rencana Dolan (dibagikan)";
require_once __DIR__ . "/../backend/includes/header.php";
?>
<?php if ($tampil_peta) { ?>
<link rel="stylesheet" type="text/css" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<?php } ?>
<div class="wadah">
    <div class="halaman-isi">
        <div class="bagi-kepala">
            <p class="eyebrow">Rencana dibagikan</p>
            <h1>Rencana Dolan</h1>
            <?php if (count($data["hari"]) > 0) { ?>
                <p class="kecil">
                    <?php echo count($data["hari"]); ?> hari &middot; <?php echo (int) $data["jumlah_item"]; ?> destinasi
                    <?php if ($data["tanggal_mulai"] !== "") { ?> &middot; mulai <?php echo e(tanggal_ringkas($data["tanggal_mulai"])); ?><?php } ?>
                </p>
                <div class="rencana-aksi tidak-dicetak">
                    <button type="button" class="tombol" onclick="window.print();">Cetak</button>
                    <?php if ($data["tanggal_mulai"] !== "") { ?>
                        <a class="tombol tombol-garis" href="<?php echo BASE_URL; ?>rencana_ics.php?token=<?php echo rawurlencode($token); ?>">Simpan ke Kalender (.ics)</a>
                    <?php } else { ?>
                        <span class="kecil">Pemilik belum mengisi tanggal mulai, jadi ekspor kalender belum tersedia.</span>
                    <?php } ?>
                    <a class="tombol tombol-garis" href="<?php echo e($tautan_wa); ?>" target="_blank" rel="noopener">Bagikan ke WhatsApp</a>
                    <a class="tombol tombol-garis" href="<?php echo e($tautan_hari_ini); ?>">Mode Perjalanan</a>
                    <?php if ($boleh_salin) { ?>
                        <form method="post" action="<?php echo e(url_rencana_publik($token)); ?>" class="inline" onsubmit="return confirm('Rencana di akun Anda akan diganti dengan salinan rencana ini. Lanjutkan?');">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="aksi" value="salin" />
                            <button type="submit" class="tombol tombol-garis">Salin ke Rencana Saya</button>
                        </form>
                    <?php } elseif (!sudah_login()) { ?>
                        <a class="tombol tombol-garis" href="<?php echo BASE_URL; ?>auth/login.php">Masuk untuk menyalin</a>
                    <?php } ?>
                </div>
                <?php if ($pesan_salin !== "") { ?><p class="error"><?php echo e($pesan_salin); ?></p><?php } ?>
                <p class="kecil">Mode hanya baca &mdash; tidak perlu akun dan rencana tidak bisa diubah dari halaman ini. Anggota yang masuk bisa menyalinnya ke rencana sendiri.</p>
            <?php } ?>
        </div>

        <?php if (count($data["hari"]) === 0) { ?>
            <div class="panel">
                <h2>Rencana masih kosong</h2>
                <p>Pemilik belum menambahkan destinasi ke rencana ini. Coba buka tautannya lagi nanti.</p>
                <p><a class="tombol" href="<?php echo BASE_URL; ?>index.php">Jelajahi Destinasi</a></p>
            </div>
                <?php } else { ?>

            <?php if ($tampil_peta) { ?>
                <div class="panel">
                    <h3>Peta rute</h3>
                    <div class="rencana-peta-legenda" id="peta-legenda"></div>
                    <div class="rencana-peta" id="peta-rencana-publik"></div>
                    <p class="kecil" id="peta-catatan" hidden="hidden"></p>
                </div>
            <?php } ?>

            <?php foreach ($data["hari"] as $h => $blok) {
                $jad = $data["jadwal"][$h];
                $bisa_ubah = false;
                require __DIR__ . "/../backend/includes/rencana_hari.php";
            } ?>

            <div class="panel">
                <h3>Ringkasan</h3>
                <?php if ($tampil_biaya) { ?>
                    <p>Total estimasi tiket: <strong><?php echo e(rencana_harga($data["min"], $data["maks"])); ?></strong> <span class="kecil">(1 orang)</span></p>
                <?php } ?>
                <p>Estimasi jarak rute: <strong><?php echo e(number_format($data["km"], 1, ",", ".")); ?> km</strong> <span class="kecil">(belum termasuk perjalanan pulang<?php if ($peta_asal !== null) { ?>, termasuk perjalanan dari titik awal<?php } ?>)</span></p>
                <?php if ($tampil_biaya) { ?>
                    <p class="kecil">Perkiraan dari data harga tiket. Jam buka dan harga bisa berubah; konfirmasi ulang sebelum berangkat.</p>
                <?php } else { ?>
                    <p class="kecil">Pemilik rencana tidak menampilkan perkiraan biaya. Jam buka dan harga bisa berubah; konfirmasi ulang sebelum berangkat.</p>
                <?php } ?>
            </div>
        <?php } ?>
    </div>
</div>
<?php if ($tampil_peta) { ?>
<script type="text/javascript" src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script type="text/javascript" src="<?php echo e(url_aset("assets/js/rute-bersama.js")); ?>"></script>
<script type="text/javascript" src="<?php echo e(url_aset("assets/js/rencana-rute.js")); ?>"></script>
<script type="text/javascript">
//<![CDATA[
if (window.gambarRutePublik) {
    window.gambarRutePublik("peta-rencana-publik", "peta-legenda", "peta-catatan", <?php echo json_encode($peta_hari, JSON_UNESCAPED_UNICODE); ?>, <?php echo json_encode($peta_asal, JSON_UNESCAPED_UNICODE); ?>);
}
//]]>
</script>
<?php } ?>
<?php require_once __DIR__ . "/../backend/includes/footer.php"; ?>
