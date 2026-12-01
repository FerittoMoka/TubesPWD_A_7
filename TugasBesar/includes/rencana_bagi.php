<?php
// Tautan berbagi hanya-baca untuk Rencana Dolan dan ekspor jadwal ke kalender (.ics).
require_once __DIR__ . "/csrf.php";
require_once __DIR__ . "/rencana_jadwal.php";

function pastikan_rencana_bagi($conn) {
    @mysqli_query($conn, "CREATE TABLE IF NOT EXISTS rencana_bagi (
        user_id INT NOT NULL PRIMARY KEY,
        token CHAR(32) NOT NULL,
        dibuat TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        kedaluwarsa DATE DEFAULT NULL,
        kode_hash VARCHAR(255) NOT NULL DEFAULT '',
        tanpa_biaya TINYINT(1) NOT NULL DEFAULT 0,
        jumlah_buka INT NOT NULL DEFAULT 0,
        terakhir_diakses DATETIME DEFAULT NULL,
        UNIQUE KEY unik_token_bagi (token),
        CONSTRAINT fk_bagi_pengguna FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    /* Database lama: kolom baru ditambahkan tanpa menghapus data yang sudah ada. */
    $kolom = array(
        "kedaluwarsa"      => "DATE DEFAULT NULL",
        "kode_hash"        => "VARCHAR(255) NOT NULL DEFAULT ''",
        "tanpa_biaya"      => "TINYINT(1) NOT NULL DEFAULT 0",
        "jumlah_buka"      => "INT NOT NULL DEFAULT 0",
        "terakhir_diakses" => "DATETIME DEFAULT NULL",
    );
    foreach ($kolom as $nama => $def) {
        @mysqli_query($conn, "ALTER TABLE rencana_bagi ADD COLUMN IF NOT EXISTS " . $nama . " " . $def);
    }
}

/* ---------- Masa berlaku dan kode akses ---------- */

function masa_berlaku_pilihan() {
    return array(
        "rencana"   => "Sampai rencana selesai + 7 hari",
        "7"         => "7 hari",
        "30"        => "30 hari",
        "90"        => "90 hari",
        "selamanya" => "Tanpa batas waktu",
    );
}

/* Kode akses: 4-6 angka; selain itu dianggap tidak valid. */
function kode_akses_valid($kode) {
    return preg_match('/^[0-9]{4,6}$/', (string) $kode) === 1;
}

/* Tanggal (Y-m-d) terakhir tautan masih berlaku; null = tanpa batas waktu. */
function hitung_kedaluwarsa_bagi($conn, $uid, $masa) {
    $masa = (string) $masa;
    if ($masa === "selamanya") { return null; }

    if ($masa === "rencana") {
        $mulai = ambil_tanggal_mulai($conn, $uid);
        $hari_terakhir = 0;
        $st = @mysqli_prepare($conn, "SELECT COALESCE(MAX(hari_ke), 0) AS n FROM wishlists WHERE user_id = ?");
        if ($st) {
            mysqli_stmt_bind_param($st, "i", $uid);
            mysqli_stmt_execute($st);
            $hari_terakhir = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($st))["n"] ?? 0);
            mysqli_stmt_close($st);
        }
        if ($mulai !== "" && $hari_terakhir > 0) {
            $t = DateTime::createFromFormat("!Y-m-d", $mulai);
            if ($t) {
                $t->modify("+" . ($hari_terakhir - 1) . " day");
                $t->modify("+7 day");
                return $t->format("Y-m-d");
            }
        }
        $masa = "30";
    }

    $hari = max(1, min(365, (int) $masa));
    return date("Y-m-d", strtotime("+" . $hari . " day"));
}

/* Baris tautan yang masih berlaku; null bila token salah, dimatikan, atau kedaluwarsa. */
function ambil_baris_bagi($conn, $token) {
    if (!is_string($token) || preg_match('/^[a-f0-9]{32}$/', $token) !== 1) { return null; }
    $st = @mysqli_prepare($conn, "SELECT user_id, token, kode_hash, tanpa_biaya, jumlah_buka,
            DATE_FORMAT(kedaluwarsa, '%Y-%m-%d') AS kedaluwarsa,
            DATE_FORMAT(terakhir_diakses, '%Y-%m-%d %H:%i') AS terakhir_diakses
        FROM rencana_bagi
        WHERE token = ? AND (kedaluwarsa IS NULL OR kedaluwarsa >= CURDATE())
        LIMIT 1");
    if (!$st) { return null; }
    mysqli_stmt_bind_param($st, "s", $token);
    mysqli_stmt_execute($st);
    $baris = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
    mysqli_stmt_close($st);
    return $baris ?: null;
}

/* Baris milik pemilik, termasuk yang sudah kedaluwarsa (untuk panel bagikan). */
function ambil_bagi_pemilik($conn, $uid) {
    $st = @mysqli_prepare($conn, "SELECT user_id, token, kode_hash, tanpa_biaya, jumlah_buka,
            DATE_FORMAT(kedaluwarsa, '%Y-%m-%d') AS kedaluwarsa,
            DATE_FORMAT(terakhir_diakses, '%Y-%m-%d %H:%i') AS terakhir_diakses
        FROM rencana_bagi WHERE user_id = ? LIMIT 1");
    if (!$st) { return null; }
    mysqli_stmt_bind_param($st, "i", $uid);
    mysqli_stmt_execute($st);
    $baris = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
    mysqli_stmt_close($st);
    return $baris ?: null;
}

function bagi_kedaluwarsa($baris) {
    return $baris !== null && $baris["kedaluwarsa"] !== null && (string) $baris["kedaluwarsa"] < date("Y-m-d");
}

/* Token yang masih berlaku milik satu pengguna; "" bila belum ada atau sudah berakhir. */
function ambil_token_bagi($conn, $uid) {
    $baris = ambil_bagi_pemilik($conn, $uid);
    return ($baris !== null && !bagi_kedaluwarsa($baris)) ? (string) $baris["token"] : "";
}

/* Membuat token baru; token lama langsung tidak berlaku. */
function buat_token_bagi($conn, $uid, $masa = "rencana", $kode = "") {
    $kode_hash = ((string) $kode !== "") ? password_hash((string) $kode, PASSWORD_DEFAULT) : "";
    $kedaluwarsa = hitung_kedaluwarsa_bagi($conn, $uid, $masa);

    for ($coba = 0; $coba < 5; $coba++) {
        $token = bin2hex(random_bytes(16));

        $st = @mysqli_prepare($conn, "SELECT user_id FROM rencana_bagi WHERE token = ? LIMIT 1");
        if (!$st) { continue; }
        mysqli_stmt_bind_param($st, "s", $token);
        mysqli_stmt_execute($st);
        $dipakai = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
        mysqli_stmt_close($st);
        if ($dipakai) { continue; }

        $st = @mysqli_prepare($conn, "INSERT INTO rencana_bagi
                (user_id, token, dibuat, kedaluwarsa, kode_hash, tanpa_biaya, jumlah_buka, terakhir_diakses)
            VALUES (?, ?, NOW(), ?, ?, 0, 0, NULL)
            ON DUPLICATE KEY UPDATE token = VALUES(token), dibuat = NOW(), kedaluwarsa = VALUES(kedaluwarsa),
                kode_hash = VALUES(kode_hash), jumlah_buka = 0, terakhir_diakses = NULL");
        if (!$st) { continue; }
        mysqli_stmt_bind_param($st, "isss", $uid, $token, $kedaluwarsa, $kode_hash);
        $ok = mysqli_stmt_execute($st);
        mysqli_stmt_close($st);

        if ($ok && ambil_token_bagi($conn, $uid) === $token) { return $token; }
    }
    return "";
}

/* Menyetel atau menghapus kode akses tautan yang sudah ada ($kode kosong = tanpa kode). */
function simpan_kode_akses_bagi($conn, $uid, $kode) {
    $kode_hash = ((string) $kode !== "") ? password_hash((string) $kode, PASSWORD_DEFAULT) : "";
    $st = @mysqli_prepare($conn, "UPDATE rencana_bagi SET kode_hash = ? WHERE user_id = ?");
    if (!$st) { return false; }
    mysqli_stmt_bind_param($st, "si", $kode_hash, $uid);
    $ok = mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
    return (bool) $ok;
}

/* Sembunyikan perkiraan biaya di halaman publik dan di isi kalender. */
function simpan_tanpa_biaya_bagi($conn, $uid, $tanpa) {
    $nilai = $tanpa ? 1 : 0;
    $st = @mysqli_prepare($conn, "UPDATE rencana_bagi SET tanpa_biaya = ? WHERE user_id = ?");
    if (!$st) { return false; }
    mysqli_stmt_bind_param($st, "ii", $nilai, $uid);
    $ok = mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
    return (bool) $ok;
}

/* Catat satu kunjungan tautan, sekali per sesi supaya angka di panel pemilik tidak menggelembung. */
function catat_akses_bagi($conn, $token) {
    if (!empty($_SESSION["bagi_dihitung"][$token])) { return false; }
    $st = @mysqli_prepare($conn, "UPDATE rencana_bagi SET jumlah_buka = jumlah_buka + 1, terakhir_diakses = NOW() WHERE token = ?");
    if (!$st) { return false; }
    mysqli_stmt_bind_param($st, "s", $token);
    $ok = mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
    $_SESSION["bagi_dihitung"][$token] = true;
    return (bool) $ok;
}

function hapus_token_bagi($conn, $uid) {
    $st = @mysqli_prepare($conn, "DELETE FROM rencana_bagi WHERE user_id = ?");
    mysqli_stmt_bind_param($st, "i", $uid);
    $ok = mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
    return $ok;
}

/* ---------- Kode akses saat tautan dibuka ---------- */

function bagi_terkunci($baris) {
    return $baris !== null && (string) $baris["kode_hash"] !== "";
}

/* Sudah dibuka pada sesi ini? Penanda berisi hash kode, jadi ganti kode = akses lama batal. */
function bagi_sudah_terbuka($baris) {
    if (!bagi_terkunci($baris)) { return true; }
    $token = (string) $baris["token"];
    if (!isset($_SESSION["bagi_terbuka"][$token]) || !is_string($_SESSION["bagi_terbuka"][$token])) {
        return false;
    }
    return hash_equals((string) $baris["kode_hash"], $_SESSION["bagi_terbuka"][$token]);
}

function buka_bagi($baris) {
    $_SESSION["bagi_terbuka"][(string) $baris["token"]] = (string) $baris["kode_hash"];
}

/* Pembatas percobaan kode: maksimal 5 kali per menit per sesi. */
function bagi_terlalu_banyak_coba($token) {
    $kunci = "bagi_coba_" . $token;
    $batas = time() - 60;
    $daftar = array();
    foreach ((array) ($_SESSION[$kunci] ?? array()) as $waktu) {
        if ((int) $waktu > $batas) { $daftar[] = (int) $waktu; }
    }
    $_SESSION[$kunci] = $daftar;
    return count($daftar) >= 5;
}

function catat_coba_kode($token) {
    $kunci = "bagi_coba_" . $token;
    $daftar = (array) ($_SESSION[$kunci] ?? array());
    $daftar[] = time();
    $_SESSION[$kunci] = $daftar;
}

function reset_coba_kode($token) {
    unset($_SESSION["bagi_coba_" . (string) $token]);
}

/* Proses kiriman form kode akses untuk halaman mana pun yang memakai tautan berbagi.
   Hasil: array(pesan galat, benar_bila_kode_baru_terbuka). Pemanggil hanya perlu
   mengalihkan halaman bila penanda kedua true; pesan pertama untuk ditampilkan. */
function bagi_proses_kode($baris, $token) {
    if ($_SERVER["REQUEST_METHOD"] !== "POST" || !isset($_POST["kode"]) || !bagi_terkunci($baris)) {
        return array("", false);
    }
    if (!verify_csrf_token($_POST["csrf_token"] ?? "")) {
        return array("Sesi sudah berakhir. Muat ulang halaman lalu coba lagi.", false);
    }
    if (bagi_terlalu_banyak_coba($token)) {
        http_response_code(429);
        return array("Terlalu banyak percobaan. Tunggu satu menit lalu coba lagi.", false);
    }
    if (!password_verify((string) $_POST["kode"], (string) $baris["kode_hash"])) {
        catat_coba_kode($token);
        return array("Kode akses salah. Periksa lagi angka dari pemilik rencana.", false);
    }
    buka_bagi($baris);
    reset_coba_kode($token);
    return array("", true);
}

/* ---------- Salin rencana dari tautan publik ---------- */

/* Salin isi rencana pemilik tautan ke akun penerima. Rencana penerima diganti seluruhnya,
   jadi aksi ini hanya dipakai setelah pengguna menyetujui lewat konfirmasi di halaman publik.
   Hasil: array(true, jumlah_item) atau array(false, pesan). */
function salin_rencana_bagi($conn, $token, $uid) {
    $baris = ambil_baris_bagi($conn, $token);
    if ($baris === null) { return array(false, "Tautan tidak valid, sudah dimatikan, atau sudah kedaluwarsa."); }
    $pemilik = (int) $baris["user_id"];
    $uid = (int) $uid;
    if ($pemilik === $uid) { return array(false, "Ini rencana milik Anda sendiri."); }

    pastikan_rencana_hari($conn);
    $data = muat_rencana_pengguna($conn, $pemilik);
    if (count($data["hari"]) === 0) { return array(false, "Rencana pada tautan ini masih kosong."); }

    /* Rencana penerima disimpan dulu agar bisa dibatalkan dari halaman Rencana. */
    simpan_snapshot_rencana($conn, $uid, "salin_rencana");

    $item = array();
    foreach ($data["hari"] as $h => $blok) {
        if ((int) $h > 7) { continue; }
        $urutan = 0;
        foreach ($blok["item"] as $it) {
            $urutan++;
            $item[] = array("d" => (int) $it["did"], "h" => (int) $h, "u" => $urutan,
                "m" => (int) ($it["durasi_menit"] ?? 0));
        }
    }
    $jam = array();
    foreach (ambil_jam_mulai_hari($conn, $pemilik) as $h_jam => $jam_teks) {
        if ((int) $h_jam > 7) { continue; }
        $jam[] = array("h" => (int) $h_jam, "jam" => $jam_teks);
    }

    /* Tanggal yang sudah lewat tidak ikut disalin agar hari tutup tidak salah dicek. */
    $tanggal = (string) $data["tanggal_mulai"];
    $tgl_simpan = tanggal_valid($tanggal) ? $tanggal : null;

    $jumlah = 0;
    mysqli_begin_transaction($conn);
    try {
        $jumlah = ganti_isi_rencana($conn, $uid, $item, $jam, $tgl_simpan);
        mysqli_commit($conn);
    } catch (Throwable $ex) {
        mysqli_rollback($conn);
        error_log("Dolan Jogja (salin_rencana_bagi): " . $ex->getMessage());
        return array(false, "Rencana gagal disalin; rencana Anda tidak berubah.");
    }

    tandai_rencana_berubah($conn, $uid);
    return array(true, $jumlah);
}

/* ---------- Alamat tautan ---------- */

function url_absolut($relatif) {
    $https = !empty($_SERVER["HTTPS"]) && strtolower((string) $_SERVER["HTTPS"]) !== "off";
    $host = (string) ($_SERVER["HTTP_HOST"] ?? "");
    $awal = $host !== "" ? (($https ? "https" : "http") . "://" . $host) : "";
    return $awal . BASE_URL . ltrim((string) $relatif, "/");
}

/* Alamat lengkap untuk dibagikan; memakai host permintaan saat tersedia. */
function url_rencana_publik($token) {
    return url_absolut("rencana_publik.php") . "?token=" . rawurlencode((string) $token);
}

/* Alamat mode perjalanan; $hari = 0 membuka hari ini menurut tanggal mulai. */
function url_rencana_hari_ini($token, $hari = 0) {
    $url = url_absolut("rencana_hari_ini.php") . "?token=" . rawurlencode((string) $token);
    return $hari > 0 ? $url . "&hari=" . (int) $hari : $url;
}

/* Alamat ekspor .ics; $langganan = true untuk URL langganan kalender. */
function url_rencana_ics($token, $langganan = false) {
    $url = url_absolut("rencana_ics.php") . "?token=" . rawurlencode((string) $token);
    return $langganan ? $url . "&langganan=1" : $url;
}

/* ---------- Kalender .ics ---------- */

function ics_escape($teks) {
    return strtr((string) $teks, array(
        "\\" => "\\\\",
        ";" => "\\;",
        "," => "\\,",
        "\r\n" => "\\n",
        "\n" => "\\n",
        "\r" => "\\n",
    ));
}

/* Lipat baris panjang sesuai RFC 5545 tanpa memotong karakter UTF-8. */
function ics_fold($baris) {
    $baris = (string) $baris;
    if ($baris === "") { return "\r\n"; }
    $keluar = "";
    $pertama = true;
    while (strlen($baris) > ($pertama ? 73 : 72)) {
        $batas = $pertama ? 73 : 72;
        while ($batas > 0 && (ord($baris[$batas]) & 0xC0) === 0x80) { $batas--; }
        if ($batas <= 0) { $batas = $pertama ? 73 : 72; }
        $keluar .= ($pertama ? "" : " ") . substr($baris, 0, $batas) . "\r\n";
        $baris = substr($baris, $batas);
        $pertama = false;
    }
    return $keluar . ($pertama ? "" : " ") . $baris . "\r\n";
}

/* Waktu WIB (Asia/Jakarta) diubah ke UTC agar tidak perlu VTIMEZONE. */
function ics_waktu_utc($tanggal, $menit) {
    $zona = new DateTimeZone("Asia/Jakarta");
    $d = new DateTimeImmutable($tanggal . " 00:00:00", $zona);
    $d = $d->modify("+" . max(0, (int) $menit) . " minutes");
    return $d->setTimezone(new DateTimeZone("UTC"))->format('Ymd\THis\Z');
}

/* LAST-MODIFIED dalam UTC dari waktu perubahan rencana (disimpan sebagai WIB). */
function ics_waktu_ubah($diubah) {
    if ((string) $diubah === "") { return gmdate('Ymd\THis\Z'); }
    $d = DateTime::createFromFormat("!Y-m-d H:i:s", (string) $diubah, new DateTimeZone("Asia/Jakarta"));
    return $d ? $d->setTimezone(new DateTimeZone("UTC"))->format('Ymd\THis\Z') : gmdate('Ymd\THis\Z');
}

/* $lewati = id destinasi yang tidak ikut diekspor; $hari > 0 membatasi ke satu hari saja.
   $conn dipakai untuk menghitung ulang waktu tempuh saat daftar destinasi disaring. */
function buat_ics_rencana($data, $lewati = array(), $hari = 0, $conn = null) {
    $stamp = gmdate('Ymd\THis\Z');
    /* SEQUENCE naik setiap rencana diubah, jadi impor ulang memperbarui event yang sama. */
    $urutan = max(0, (int) ($data["revisi"] ?? 0));
    $terakhir_ubah = ics_waktu_ubah($data["diubah"] ?? "");
    $tampil_biaya = empty($data["sembunyi_biaya"]);
    $uid_rencana = (int) ($data["uid"] ?? 0);

    $baris = array(
        "BEGIN:VCALENDAR",
        "VERSION:2.0",
        "PRODID:-//Dolan Jogja//Rencana Dolan//ID",
        "CALSCALE:GREGORIAN",
        "METHOD:PUBLISH",
        "X-WR-CALNAME:Rencana Dolan Jogja",
        "X-WR-TIMEZONE:Asia/Jakarta",
    );

    foreach ($data["hari"] as $h => $blok) {
        $jad = $data["jadwal"][$h] ?? null;
        if (!$jad || $jad["tanggal"] === null) { continue; }
        if ($hari > 0 && (int) $h !== $hari) { continue; }
        $item_tampil = $blok["item"];
        /* Hitung jadwal hari ini sekali bila ada destinasi yang dilewati atau jadwal masih
           placeholder dari muat_rencana_pengguna(..., false) pada ekspor hari=N. */
        if (count($lewati) > 0 || count($jad["item"]) !== count($item_tampil)) {
            $saring = saring_jadwal_hari($conn, $blok, $jad, $lewati);
            $jad = $saring["jadwal"];
            $item_tampil = $saring["item_aktif"];
        }
        foreach ($item_tampil as $i => $r) {
            $j = $jad["item"][$i];

            /* Blok perjalanan menuju destinasi ini, memakai waktu tempuh dan jarak yang sama
               dengan jadwal. Tanpa titik awal, destinasi pertama tidak punya leg sehingga
               menit_jalan = 0 dan blok ini tidak dibuat. */
            if ($j["menit_jalan"] > 0) {
                /* Leg pertama selalu berasal dari titik awal; leg lain dari destinasi sebelumnya. */
                $dari = $i > 0 ? $item_tampil[$i - 1]["nama"] : $jad["asal"]["nama"];
                $ket_jalan = "Rute: " . $dari . " ke " . $r["nama"]
                    . "\nWaktu tempuh: " . (int) $j["menit_jalan"] . " menit"
                    . "\nJarak: " . number_format($j["km"], 1, ",", ".") . " km"
                    . "\nPerkiraan rute jalan (OSRM/OpenStreetMap); bisa berubah bila lalu lintas padat.";

                $baris[] = "BEGIN:VEVENT";
                /* UID memakai id pengguna + id destinasi, bukan id wishlist: id wishlist berubah
                   saat snapshot dipulihkan, sedangkan pasangan ini tetap sehingga impor ulang
                   memperbarui event yang sama. */
                $baris[] = "UID:dolan-jalan-u" . $uid_rencana . "-d" . (int) $r["did"] . "@dolanjogja";
                $baris[] = "DTSTAMP:" . $stamp;
                $baris[] = "LAST-MODIFIED:" . $terakhir_ubah;
                $baris[] = "SEQUENCE:" . $urutan;
                $baris[] = "DTSTART:" . ics_waktu_utc($jad["tanggal"], $j["tiba"] - $j["menit_jalan"]);
                $baris[] = "DTEND:" . ics_waktu_utc($jad["tanggal"], $j["tiba"]);
                /* Perjalanan bisa tumpang tindih dengan jam selesai kunjungan (rentang durasi), jadi
                   tidak ditandai sebagai waktu sibuk di kalender. */
                $baris[] = "TRANSP:TRANSPARENT";
                $baris[] = "SUMMARY:" . ics_escape("Perjalanan ke " . $r["nama"]);
                if ($r["latitude"] !== null && $r["longitude"] !== null) {
                    $baris[] = "GEO:" . (float) $r["latitude"] . ";" . (float) $r["longitude"];
                }
                $baris[] = "DESCRIPTION:" . ics_escape($ket_jalan);
                $baris[] = "END:VEVENT";
            }

            $ket = "Kategori: " . $r["kategori"];
            if ($tampil_biaya) {
                $ket .= "\nHarga tiket: " . rencana_harga($r["_min"], $r["_maks"]) . " /orang";
            }
            if (!empty($r["jam_buka"])) { $ket .= "\nJam buka: " . $r["jam_buka"]; }
            foreach ($j["catatan"] as $c) { $ket .= "\n" . $c[1]; }

            $baris[] = "BEGIN:VEVENT";
            $baris[] = "UID:dolan-item-u" . $uid_rencana . "-d" . (int) $r["did"] . "@dolanjogja";
            $baris[] = "DTSTAMP:" . $stamp;
            $baris[] = "LAST-MODIFIED:" . $terakhir_ubah;
            $baris[] = "SEQUENCE:" . $urutan;
            $baris[] = "DTSTART:" . ics_waktu_utc($jad["tanggal"], $j["tiba"]);
            $baris[] = "DTEND:" . ics_waktu_utc($jad["tanggal"], $j["pulang"]);
            $baris[] = "SUMMARY:" . ics_escape($r["nama"]);
            $baris[] = "LOCATION:" . ics_escape($r["lokasi"]);
            if ($r["latitude"] !== null && $r["longitude"] !== null) {
                $baris[] = "GEO:" . (float) $r["latitude"] . ";" . (float) $r["longitude"];
            }
            $baris[] = "URL:" . url_absolut("destinasi/detail.php") . "?id=" . (int) $r["did"];
            $baris[] = "DESCRIPTION:" . ics_escape($ket);
            $baris[] = "END:VEVENT";
        }
    }
    $baris[] = "END:VCALENDAR";

    $keluar = "";
    foreach ($baris as $b) { $keluar .= ics_fold($b); }
    return $keluar;
}

/* $langganan = true: berkas ditampilkan sebagai langganan kalender, bukan unduhan sekali. */
function kirim_ics_rencana($data, $langganan = false, $lewati = array(), $hari = 0, $conn = null) {
    $isi = buat_ics_rencana($data, $lewati, $hari, $conn);
    if (strpos($isi, "BEGIN:VEVENT") === false) { return false; }

    $nama = "rencana-dolan";
    if ($data["tanggal_mulai"] !== "") { $nama .= "-" . str_replace("-", "", $data["tanggal_mulai"]); }
    $nama .= ".ics";

    header("Content-Type: text/calendar; charset=UTF-8");
    if ($langganan) {
        header("Content-Disposition: inline; filename=\"" . $nama . "\"");
        header("Cache-Control: private, max-age=300");
        header("X-Published-TTL: PT1H");
    } else {
        header("Content-Disposition: attachment; filename=\"" . $nama . "\"");
        header("Cache-Control: private, no-store, max-age=0");
    }
    header("X-Content-Type-Options: nosniff");
    header("X-Robots-Tag: noindex, nofollow");
    header("Referrer-Policy: no-referrer");
    echo $isi;
    return true;
}
