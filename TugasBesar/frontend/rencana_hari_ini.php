<?php
// Mode perjalanan: halaman ringkas satu hari rencana untuk dibuka dari HP saat di jalan.
// Memakai token tautan berbagi yang sama (termasuk gerbang kode akses), hanya-baca,
// dan tidak mencatat apa pun ke database selain statistik kunjungan tautan.
require_once __DIR__ . "/../backend/config/koneksi.php";
require_once __DIR__ . "/../backend/includes/auth.php";
require_once __DIR__ . "/../backend/includes/csrf.php";
require_once __DIR__ . "/../backend/includes/jam_buka.php";
require_once __DIR__ . "/../backend/includes/rencana_jadwal.php";
require_once __DIR__ . "/../backend/includes/rencana_bagi.php";

header("X-Robots-Tag: noindex, nofollow");
header("Referrer-Policy: no-referrer");

pastikan_rencana_hari($conn);
pastikan_rencana_bagi($conn);

$token = trim((string) ($_GET["token"] ?? ""));
$baris = ambil_baris_bagi($conn, $token);

if ($baris === null) {
    $judul = "Tautan tidak ditemukan";
    $pesan_tidak_ada = "Tautan ini tidak valid, sudah dimatikan, atau sudah kedaluwarsa.";
    require __DIR__ . "/../backend/includes/bagi_tidak_ada.php";
    exit;
}

/* ---------- Kode akses (sama seperti halaman publik) ---------- */
$tautan_halaman = url_rencana_hari_ini($token, (int) ($_GET["hari"] ?? 0));
list($pesan_kode, $kode_terbuka) = bagi_proses_kode($baris, $token);
if ($kode_terbuka) {
    header("Location: " . $tautan_halaman);
    exit;
}

if (!bagi_sudah_terbuka($baris)) {
    $judul = "Mode Perjalanan";
    require_once __DIR__ . "/../backend/includes/header.php";
    $kode_eyebrow = "Mode perjalanan";
    $kode_aksi = $tautan_halaman;
    $kode_tombol = "Buka";
    $kode_keterangan = ".";
    $kode_tautan = url_rencana_publik($token);
    require __DIR__ . "/../backend/includes/bagi_kode.php";
    require_once __DIR__ . "/../backend/includes/footer.php";
    exit;
}

/* ---------- Data rencana ---------- */
catat_akses_bagi($conn, $token);

/* Muat malas: hanya metadata tiap hari (tanggal, jam mulai, titik awal) tanpa lookup rute,
   karena halaman ini menampilkan satu hari saja. Jadwal hari terpilih dihitung di bawah. */
$data = muat_rencana_pengguna($conn, (int) $baris["user_id"], false);
$tampil_biaya = (int) $baris["tanpa_biaya"] === 0;
$hari_tersedia = array_keys($data["hari"]);

$judul = "Mode Perjalanan";
require_once __DIR__ . "/../backend/includes/header.php";

if (count($hari_tersedia) === 0) {
    ?>
    <div class="wadah">
        <div class="halaman-isi">
            <div class="panel">
                <h1>Rencana masih kosong</h1>
                <p>Pemilik belum menambahkan destinasi ke rencana ini.</p>
                <p><a class="tombol" href="<?php echo e(url_rencana_publik($token)); ?>">Buka halaman rencana</a></p>
            </div>
        </div>
    </div>
    <?php
    require_once __DIR__ . "/../backend/includes/footer.php";
    exit;
}

/* Hari yang ditampilkan: pilihan ?hari=N, atau hari ini menurut tanggal mulai. */
$hari_hari_ini = 0;
$catatan_tanggal = "";
if ($data["tanggal_mulai"] !== "") {
    $zona = new DateTimeZone("Asia/Jakarta");
    $tgl_mulai = DateTimeImmutable::createFromFormat("!Y-m-d", $data["tanggal_mulai"], $zona);
    if ($tgl_mulai) {
        $tgl_kini = new DateTimeImmutable("today", $zona);
        $selisih = (int) round(($tgl_kini->getTimestamp() - $tgl_mulai->getTimestamp()) / 86400);
        $hari_hari_ini = $selisih + 1;
        $hari_terakhir = max($hari_tersedia);
        if ($hari_hari_ini < 1) {
            $catatan_tanggal = "Rencana dimulai " . tanggal_ringkas($data["tanggal_mulai"]) . ". Hari ke-1 ditampilkan sebagai gambaran.";
        } elseif ($hari_hari_ini > $hari_terakhir) {
            $catatan_tanggal = "Tanggal rencana sudah lewat. Hari ke-" . $hari_terakhir . " ditampilkan sebagai arsip.";
        }
    }
}

/* ?hari=N menang bila valid; kalau tidak, pakai hari ini menurut tanggal mulai. */
$hari_diminta = (int) ($_GET["hari"] ?? 0);
if (in_array($hari_diminta, $hari_tersedia, true)) {
    $hari_pilih = $hari_diminta;
} elseif ($hari_hari_ini >= 1 && $hari_hari_ini <= max($hari_tersedia)) {
    $hari_pilih = $hari_hari_ini;
} elseif ($hari_hari_ini > max($hari_tersedia)) {
    $hari_pilih = max($hari_tersedia);
} else {
    $hari_pilih = min($hari_tersedia);
}

$blok = $data["hari"][$hari_pilih];
$jad = $data["jadwal"][$hari_pilih];

/* Destinasi yang dilewati dari ?lewati=ID,ID (id destinasi) dan hitung ulang dari waktu sekarang
   lewat ?mulai=now. Keduanya hanya memengaruhi tampilan; isi rencana di database tidak diubah. */
$lewati = id_lewati_dari_teks($_GET["lewati"] ?? "");

$mulai_sekarang = (string) ($_GET["mulai"] ?? "") === "now";
$mulai_hitung = null;
if ($mulai_sekarang) {
    $zona = new DateTimeZone("Asia/Jakarta");
    $kini = new DateTimeImmutable("now", $zona);
    $menit_kini = ((int) $kini->format("H")) * 60 + (int) $kini->format("i");
    /* Bulatkan ke 5 menit berikutnya dan jangan mendahului jam rencana. */
    $mulai_hitung = max((int) $jad["mulai"], (int) (ceil($menit_kini / 5) * 5));
    if ($mulai_hitung === (int) $jad["mulai"]) { $mulai_hitung = null; }
}

/* Sisa hari dihitung ulang memakai fungsi jadwal yang sama dengan halaman Rencana.
   $jad_lama menyimpan jadwal penuh untuk baris yang dilewati (jamnya tidak dihitung ulang).
   Jadwal penuh itu baru diperlukan saat ada yang dilewati, jadi hanya dihitung sekali di sini. */
$jad_lama = $jad;
if (count($lewati) > 0 && !empty($jad["metadata_saja"])) {
    $jad_lama = saring_jadwal_hari($conn, $blok, $jad)["jadwal"];
    $jad = $jad_lama;
}
$saring = saring_jadwal_hari($conn, $blok, $jad, $lewati, $mulai_hitung);
$jad = $saring["jadwal"];
$item_aktif = $saring["item_aktif"];
$pos_aktif = $saring["pos_aktif"];
$jadwal_per_pos = $saring["per_pos"];
$jumlah_aktif = count($item_aktif);
$jumlah_dilewati = count($saring["dilewati"]);
$pos_pertama_aktif = $pos_aktif[0] ?? 0;

/* URL halaman ini; $lewati berisi id destinasi dan $sekarang mempertahankan ?mulai=now. */
function url_mode_hari($token, $hari, $lewati = array(), $sekarang = false) {
    $url = url_rencana_hari_ini($token, $hari);
    if (count($lewati) > 0) {
        sort($lewati);
        $url .= "&lewati=" . implode(",", $lewati);
    }
    return $sekarang ? $url . "&mulai=now" : $url;
}

/* Tautan ekspor kalender untuk hari dan daftar lewati yang sedang dilihat. */
function url_ics_hari($token, $hari, $lewati = array()) {
    $url = url_rencana_ics($token) . "&hari=" . (int) $hari;
    if (count($lewati) > 0) {
        sort($lewati);
        $url .= "&lewati=" . implode(",", $lewati);
    }
    return $url;
}
$label_tanggal = $jad["tanggal"] !== null
    ? label_hari_pekan($jad["pekan"]) . ", " . tanggal_ringkas($jad["tanggal"])
    : "Tanggal belum diisi";
$judul_halaman = "Hari ke-" . $hari_pilih;

/* Titik peta hari aktif: titik awal (bila ada) lalu destinasi yang punya koordinat.
   Nomor pin destinasi tetap sesuai pos di daftar; titik awal memakai pin "M". */
$titik_hari = array();
if (!empty($data["asal"])) {
    $titik_hari[] = array(
        "pos"  => "M",
        "nama" => "Titik awal: " . $data["asal"]["nama"],
        "lat"  => (float) $data["asal"]["lat"],
        "lng"  => (float) $data["asal"]["lng"],
    );
}
foreach ($blok["item"] as $i_p => $r_p) {
    if (in_array((int) $r_p["did"], $lewati, true)) { continue; }
    if ($r_p["latitude"] === null || $r_p["longitude"] === null) { continue; }
    $titik_hari[] = array(
        "pos"  => $i_p + 1,
        "nama" => $r_p["nama"],
        "lat"  => (float) $r_p["latitude"],
        "lng"  => (float) $r_p["longitude"],
    );
}
$tampil_peta = count($titik_hari) > 0;
?>
<?php if ($tampil_peta) { ?>
<link rel="stylesheet" type="text/css" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<?php } ?>
<div class="wadah">
    <div class="halaman-isi">
        <div class="bagi-kepala">
            <p class="eyebrow">Mode perjalanan</p>
            <h1><?php echo e($judul_halaman); ?></h1>
            <p class="kecil">
                <?php echo e($label_tanggal); ?> &middot;
                <?php echo e(menit_ke_jam($jad["mulai"])); ?>&ndash;<?php echo e(menit_ke_jam($jad["selesai"])); ?> &middot;
                &plusmn; <?php echo e(number_format($jad["km"], 1, ",", ".")); ?> km
                <?php if (!empty($jad["asal"])) { ?>&middot; dari <?php echo e($jad["asal"]["nama"]); ?><?php } ?> &middot;
                <?php echo $jumlah_aktif; ?> destinasi
                <?php if ($jumlah_dilewati > 0) { ?>&middot; <?php echo $jumlah_dilewati; ?> dilewati<?php } ?>
            </p>
            <?php if ($catatan_tanggal !== "") { ?><p class="kecil jadwal-catatan peringatan"><?php echo e($catatan_tanggal); ?></p><?php } ?>
            <?php if ($jumlah_dilewati > 0) { ?>
                <p class="kecil"><?php echo $jumlah_aktif === 0 ? "Semua destinasi dilewati." : "Jam dan jarak di bawah sudah dihitung ulang tanpa destinasi yang dilewati."; ?> <a href="<?php echo e(url_mode_hari($token, $hari_pilih, array(), $mulai_sekarang)); ?>">Tampilkan semua</a></p>
            <?php } ?>
            <?php if ($mulai_sekarang) { ?>
                <p class="kecil">Jam mulai memakai waktu sekarang pukul <?php echo e(menit_ke_jam($jad["mulai"])); ?><?php if ((int) $jad["mulai"] !== (int) $jad_lama["mulai"]) { ?>, bukan jam rencana <?php echo e(menit_ke_jam($jad_lama["mulai"])); ?><?php } ?>. <a href="<?php echo e(url_mode_hari($token, $hari_pilih, $lewati, false)); ?>">Kembali ke jam rencana</a></p>
            <?php } ?>
            <?php foreach ($jad["catatan_hari"] as $c_hari) { ?>
                <p class="kecil jadwal-catatan <?php echo e($c_hari[0]); ?>"><?php echo e($c_hari[1]); ?></p>
            <?php } ?>
            <p class="kecil status-jaringan" id="status-jaringan" hidden="hidden">Anda sedang offline &mdash; menampilkan data yang tersimpan di perangkat.</p>
        </div>

        <?php if (count($hari_tersedia) > 1) { ?>
            <div class="chip-baris hari-ini-hari">
                <?php foreach ($hari_tersedia as $h_pil) {
                    $label_pil = "Hari " . $h_pil;
                    $tgl_pil = $data["jadwal"][$h_pil]["tanggal"] ?? null;
                    if ($tgl_pil !== null) { $label_pil .= " \u00b7 " . tanggal_ringkas($tgl_pil); }
                ?>
                    <a class="chip<?php echo $h_pil === $hari_pilih ? " aktif" : ""; ?>" href="<?php echo e(url_mode_hari($token, $h_pil, $lewati, $mulai_sekarang)); ?>"<?php echo $h_pil === $hari_pilih ? ' aria-current="page"' : ""; ?>><?php echo e($label_pil); ?></a>
                <?php } ?>
            </div>
        <?php } ?>

        <?php if ($tampil_peta) { ?>
            <div class="panel">
                <div class="hari-ini-peta-kepala">
                    <h2>Peta hari ini</h2>
                    <button type="button" class="tombol tombol-garis btn-kecil-peta" id="hari-ini-lokasi">Posisi saya</button>
                </div>
                <div class="rencana-peta" id="peta-hari-ini"></div>
                <p class="kecil" id="status-hari-ini-peta" aria-live="polite" hidden="hidden"></p>
                <a class="tombol hari-ini-navigasi" id="hari-ini-navigasi" href="https://www.google.com/maps" target="_blank" rel="noopener noreferrer">Navigasi</a>
                <p class="kecil">Angka di peta sama dengan nomor pos di daftar. Rute mengikuti jalan (OSRM/OpenStreetMap); tombol navigasi membuka Google Maps ke destinasi berikutnya.</p>
            </div>
        <?php } ?>

        <div class="panel hari-ini">
            <div class="hari-ini-atas">
                <p class="kecil" id="hari-ini-status" aria-live="polite" aria-atomic="true">0 dari <?php echo $jumlah_aktif; ?> destinasi sudah dikunjungi.</p>
                <div class="hari-ini-bar"><span id="hari-ini-bar" style="width:0%"></span></div>
            </div>

            <div class="hari-ini-daftar" id="hari-ini-daftar" data-token="<?php echo e(substr($token, 0, 8) . "-" . $hari_pilih); ?>">
                <?php foreach ($blok["item"] as $i => $r) {
                    $pos = $i + 1;
                    $dilewati = in_array((int) $r["did"], $lewati, true);
                    /* Baris yang dilewati tetap tampil dengan jam lama agar posnya tidak hilang. */
                    $jp = $dilewati ? $jad_lama["item"][$i] : $jadwal_per_pos[$pos];
                    $koordinat = ($r["latitude"] !== null && $r["longitude"] !== null)
                        ? (float) $r["latitude"] . "," . (float) $r["longitude"] : "";
                    $tautan_maps = $koordinat !== ""
                        ? "https://www.google.com/maps/dir/?api=1&destination=" . rawurlencode($koordinat)
                        : "https://www.google.com/maps/search/?api=1&query=" . rawurlencode($r["nama"] . " " . $r["lokasi"]);
                ?>
                <div class="hari-ini-pos<?php echo $dilewati ? " dilewati" : ""; ?>" id="pos-<?php echo $pos; ?>" data-pos="<?php echo $pos; ?>">
                    <div class="hari-ini-jam">
                        <strong><?php echo e(menit_ke_jam($jp["tiba"])); ?></strong>
                        <span class="kecil"><?php echo $dilewati ? "dilewati" : "tiba"; ?></span>
                    </div>
                    <div class="hari-ini-isi">
                        <h3><span class="hari-ini-nomor"><?php echo $pos; ?></span> <?php echo e($r["nama"]); ?></h3>
                        <p class="kecil"><?php echo e($r["lokasi"]); ?> &middot; <?php echo e(menit_ke_jam($jp["tiba"])); ?>&ndash;<?php echo e(menit_ke_jam($jp["pulang"])); ?><?php if ($jp["km"] > 0) { ?> &middot; <?php echo e(number_format($jp["km"], 1, ",", ".")); ?> km <?php echo ($pos === $pos_pertama_aktif && !empty($jad["asal"])) ? "dari titik awal" : "dari pos sebelumnya"; ?><?php } ?></p>
                        <?php if ($dilewati) { ?>
                            <p class="kecil">Dilewati &mdash; jam di atas jam lama dan tidak dihitung di sisa hari.</p>
                        <?php } ?>
                        <?php if (!$dilewati) { foreach ($jp["catatan"] as $c) { ?>
                            <p class="jadwal-catatan <?php echo e($c[0]); ?>"><?php echo e($c[1]); ?></p>
                        <?php } } ?>
                        <?php if ($tampil_biaya) { ?>
                            <p class="kecil">Tiket: <strong><?php echo e(rencana_harga($r["_min"], $r["_maks"])); ?></strong> /orang</p>
                        <?php } ?>
                        <div class="hari-ini-aksi">
                            <?php if (!$dilewati) { ?>
                                <label class="hari-ini-cek">
                                    <input type="checkbox" data-pos="<?php echo $pos; ?>" />
                                    <span>Sudah sampai</span>
                                </label>
                            <?php } ?>
                            <a href="<?php echo BASE_URL; ?>destinasi/detail.php?id=<?php echo (int) $r["did"]; ?>">Detail</a>
                            <?php if ($dilewati) { ?>
                                <a href="<?php echo e(url_mode_hari($token, $hari_pilih, array_diff($lewati, array($r["did"])), $mulai_sekarang) . "#pos-" . $pos); ?>">Batalkan lewati</a>
                            <?php } else { ?>
                                <a href="<?php echo e($tautan_maps); ?>" target="_blank" rel="noopener">Rute</a>
                                <a href="<?php echo e(url_mode_hari($token, $hari_pilih, array_merge($lewati, array($r["did"])), $mulai_sekarang) . "#pos-" . $pos); ?>">Lewati</a>
                            <?php } ?>
                        </div>
                    </div>
                </div>
                <?php } ?>
            </div>

            <div class="rencana-aksi hari-ini-aksi-bawah">
                <button type="button" class="tombol tombol-garis" id="hari-ini-ulang">Ulangi tanda kunjungan</button>
                <a class="tombol tombol-garis" href="<?php echo e(url_mode_hari($token, $hari_pilih, $lewati, !$mulai_sekarang)); ?>"><?php echo $mulai_sekarang ? "Kembali ke jam rencana" : "Mulai dari sekarang"; ?></a>
                <a class="tombol tombol-garis" href="<?php echo e(url_ics_hari($token, $hari_pilih, $lewati)); ?>">Kalender sisa hari</a>
                <a class="tombol tombol-garis" href="<?php echo e(url_rencana_publik($token)); ?>">Rencana lengkap</a>
            </div>
            <p class="kecil">Tanda &quot;sudah sampai&quot; hanya tersimpan di perangkat ini (bukan di server), jadi bisa dipakai tanpa akun.</p>
        </div>
    </div>
</div>

<?php if ($tampil_peta) { ?>
<script type="text/javascript" src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script type="text/javascript" src="<?php echo e(url_aset("assets/js/rute-bersama.js")); ?>"></script>
<script type="text/javascript" src="<?php echo e(url_aset("assets/js/hari-ini-peta.js")); ?>"></script>
<script type="text/javascript">
//<![CDATA[
if (window.gambarHariIniPeta) {
    window.gambarHariIniPeta("peta-hari-ini", <?php echo json_encode($titik_hari, JSON_UNESCAPED_UNICODE); ?>);
}
//]]>
</script>
<?php } ?>
<script type="text/javascript">
//<![CDATA[
(function () {
    /* Status jaringan dan service worker (offline) untuk halaman ini. */
    function perbaruiJaringan() {
        var elJaringan = document.getElementById("status-jaringan");
        if (elJaringan) { elJaringan.hidden = navigator.onLine !== false; }
    }
    window.addEventListener("online", perbaruiJaringan);
    window.addEventListener("offline", perbaruiJaringan);
    perbaruiJaringan();
    if ("serviceWorker" in navigator) {
        navigator.serviceWorker.register("<?php echo BASE_URL; ?>sw.js").catch(function () { /* offline tidak tersedia */ });
    }

    var daftar = document.getElementById("hari-ini-daftar");
    if (!daftar) { return; }
    var kunci = "dolan-hari-ini-" + daftar.getAttribute("data-token");
    var kotak = daftar.querySelectorAll("input[type=checkbox][data-pos]");
    var posEl = daftar.querySelectorAll(".hari-ini-pos");
    var posAktif = daftar.querySelectorAll(".hari-ini-pos:not(.dilewati)");
    var status = document.getElementById("hari-ini-status");
    var bar = document.getElementById("hari-ini-bar");

    function baca() {
        try {
            var isi = JSON.parse(localStorage.getItem(kunci) || "[]");
            return Array.isArray(isi) ? isi.map(String) : [];
        } catch (e) { return []; }
    }
    function simpan(isi) {
        try { localStorage.setItem(kunci, JSON.stringify(isi)); } catch (e) { /* penyimpanan penuh */ }
    }
    function gambar() {
        var selesai = baca();
        var jumlah = 0;
        Array.prototype.forEach.call(posEl, function (el) {
            var pos = el.getAttribute("data-pos");
            var sudah = selesai.indexOf(pos) !== -1;
            el.classList.toggle("selesai", sudah);
            el.classList.remove("berikutnya");
            if (sudah && !el.classList.contains("dilewati")) { jumlah++; }
        });
        Array.prototype.forEach.call(kotak, function (cb) {
            cb.checked = selesai.indexOf(cb.getAttribute("data-pos")) !== -1;
        });
        /* Pos pertama yang belum ditandai dan tidak dilewati disorot sebagai tujuan berikutnya. */
        for (var i = 0; i < posAktif.length; i++) {
            if (selesai.indexOf(posAktif[i].getAttribute("data-pos")) === -1) {
                posAktif[i].classList.add("berikutnya");
                break;
            }
        }
        if (status) {
            status.textContent = jumlah + " dari " + posAktif.length + " destinasi sudah dikunjungi.";
        }
        if (bar) { bar.style.width = (posAktif.length > 0 ? Math.round((jumlah / posAktif.length) * 100) : 0) + "%"; }
        if (window.perbaruiNavigasiHariIni) { window.perbaruiNavigasiHariIni(); }
    }

    Array.prototype.forEach.call(kotak, function (cb) {
        cb.addEventListener("change", function () {
            var pos = cb.getAttribute("data-pos");
            var isi = baca();
            var i = isi.indexOf(pos);
            if (cb.checked && i === -1) { isi.push(pos); }
            if (!cb.checked && i !== -1) { isi.splice(i, 1); }
            simpan(isi);
            gambar();
        });
    });

    var ulang = document.getElementById("hari-ini-ulang");
    if (ulang) {
        ulang.addEventListener("click", function () {
            simpan([]);
            gambar();
        });
    }

    /* Tautan lewati/mulai sekarang memuat ulang halaman; beri tahu bahwa jadwal sedang dihitung. */
    Array.prototype.forEach.call(document.querySelectorAll("a[href*='lewati='], a[href*='mulai=now']"), function (a) {
        a.addEventListener("click", function () {
            if (status) { status.textContent = "Menghitung ulang jadwal\u2026"; }
        });
    });

    gambar();
})();
//]]>
</script>
<?php require_once __DIR__ . "/../backend/includes/footer.php"; ?>
