<?php
// Jadwal jam pada Rencana Dolan: jam mulai dan tanggal per hari, waktu tiba/keluar tiap destinasi,
// estimasi perjalanan antartitik, serta peringatan jam buka dan hari tutup.
// Hari kunjungan selalu diturunkan dari tanggal mulai, jadi tidak ada penyimpanan hari terpisah.
require_once __DIR__ . "/jam_buka.php";
require_once __DIR__ . "/fungsi.php";
require_once __DIR__ . "/rute_cache.php";

function pastikan_rencana_hari($conn) {
    $ok = (bool) @mysqli_query($conn, "CREATE TABLE IF NOT EXISTS rencana_hari (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        hari_ke TINYINT NOT NULL,
        jam_mulai TIME NOT NULL DEFAULT '08:00:00',
        UNIQUE KEY unik_hari_rencana (user_id, hari_ke),
        CONSTRAINT fk_hari_pengguna FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    /* Satu tanggal mulai per pengguna; hari ke-N dihitung dari sini.
       revisi/diubah dipakai ekspor kalender agar impor ulang memperbarui event yang sama.
       asal_* = titik awal perjalanan (opsional) yang dipakai jadwal, peta, dan tautan publik. */
    @mysqli_query($conn, "CREATE TABLE IF NOT EXISTS rencana_meta (
        user_id INT NOT NULL PRIMARY KEY,
        tanggal_mulai DATE DEFAULT NULL,
        revisi INT NOT NULL DEFAULT 0,
        diubah DATETIME DEFAULT NULL,
        asal_lat DECIMAL(10,7) DEFAULT NULL,
        asal_lng DECIMAL(10,7) DEFAULT NULL,
        asal_nama VARCHAR(100) NOT NULL DEFAULT '',
        asal_kunci VARCHAR(40) NOT NULL DEFAULT '',
        CONSTRAINT fk_meta_pengguna FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    @mysqli_query($conn, "ALTER TABLE rencana_meta ADD COLUMN IF NOT EXISTS revisi INT NOT NULL DEFAULT 0");
    @mysqli_query($conn, "ALTER TABLE rencana_meta ADD COLUMN IF NOT EXISTS diubah DATETIME DEFAULT NULL");
    @mysqli_query($conn, "ALTER TABLE rencana_meta ADD COLUMN IF NOT EXISTS asal_lat DECIMAL(10,7) DEFAULT NULL");
    @mysqli_query($conn, "ALTER TABLE rencana_meta ADD COLUMN IF NOT EXISTS asal_lng DECIMAL(10,7) DEFAULT NULL");
    @mysqli_query($conn, "ALTER TABLE rencana_meta ADD COLUMN IF NOT EXISTS asal_nama VARCHAR(100) NOT NULL DEFAULT ''");
    @mysqli_query($conn, "ALTER TABLE rencana_meta ADD COLUMN IF NOT EXISTS asal_kunci VARCHAR(40) NOT NULL DEFAULT ''");

    /* Durasi kunjungan khusus per item (menit); NULL = ikut rentang kategori destinasi. */
    @mysqli_query($conn, "ALTER TABLE wishlists ADD COLUMN IF NOT EXISTS durasi_menit SMALLINT UNSIGNED DEFAULT NULL");

    return $ok;
}

/* Peta hari_ke => "HH:MM" milik satu pengguna. */
function ambil_jam_mulai_hari($conn, $uid) {
    $hasil = array();
    $st = @mysqli_prepare($conn, "SELECT hari_ke, TIME_FORMAT(jam_mulai, '%H:%i') AS jam FROM rencana_hari WHERE user_id = ?");
    if (!$st) { return $hasil; }
    mysqli_stmt_bind_param($st, "i", $uid);
    mysqli_stmt_execute($st);
    foreach (mysqli_fetch_all(mysqli_stmt_get_result($st), MYSQLI_ASSOC) as $b) {
        $hasil[(int) $b["hari_ke"]] = $b["jam"];
    }
    mysqli_stmt_close($st);
    return $hasil;
}

function simpan_jam_mulai_hari($conn, $uid, $hari, $menit) {
    $st = @mysqli_prepare($conn, "INSERT INTO rencana_hari (user_id, hari_ke, jam_mulai) VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE jam_mulai = VALUES(jam_mulai)");
    if (!$st) { return false; }
    $jam = jam_input($menit) . ":00";
    mysqli_stmt_bind_param($st, "iis", $uid, $hari, $jam);
    $ok = mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
    if ($ok) { tandai_rencana_berubah($conn, $uid); }
    return (bool) $ok;
}

/* "Y-m-d" atau "" bila belum diatur. */
function ambil_tanggal_mulai($conn, $uid) {
    $st = @mysqli_prepare($conn, "SELECT DATE_FORMAT(tanggal_mulai, '%Y-%m-%d') AS tgl FROM rencana_meta WHERE user_id = ?");
    if (!$st) { return ""; }
    mysqli_stmt_bind_param($st, "i", $uid);
    mysqli_stmt_execute($st);
    $baris = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
    mysqli_stmt_close($st);
    return ($baris && $baris["tgl"]) ? $baris["tgl"] : "";
}

function simpan_tanggal_mulai($conn, $uid, $tanggal) {
    $st = @mysqli_prepare($conn, "INSERT INTO rencana_meta (user_id, tanggal_mulai) VALUES (?, ?)
        ON DUPLICATE KEY UPDATE tanggal_mulai = VALUES(tanggal_mulai)");
    if (!$st) { return false; }
    mysqli_stmt_bind_param($st, "is", $uid, $tanggal);
    $ok = mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
    if ($ok) { tandai_rencana_berubah($conn, $uid); }
    return (bool) $ok;
}

/* Tanggal dikosongkan tanpa menghapus baris, agar penghitung revisi kalender tetap ada. */
function hapus_tanggal_mulai($conn, $uid) {
    $st = @mysqli_prepare($conn, "UPDATE rencana_meta SET tanggal_mulai = NULL WHERE user_id = ?");
    if (!$st) { return false; }
    mysqli_stmt_bind_param($st, "i", $uid);
    $ok = mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
    if ($ok) { tandai_rencana_berubah($conn, $uid); }
    return (bool) $ok;
}

/* ---------- Titik awal perjalanan (opsional) ---------- */

/* "-7,80" maupun "-7.80" -> float; null bila bukan angka yang wajar. */
function angka_koordinat($teks) {
    $teks = trim(str_replace(",", ".", (string) $teks));
    if ($teks === "" || preg_match('/^-?\d{1,3}(\.\d+)?$/', $teks) !== 1) { return null; }
    return (float) $teks;
}

/* Pasangan teks koordinat -> array(lat, lng); null bila tidak valid. */
function koordinat_parse($lat, $lng) {
    $lat = angka_koordinat($lat);
    $lng = angka_koordinat($lng);
    if ($lat === null || $lng === null) { return null; }
    if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) { return null; }
    return array($lat, $lng);
}

/* Titik awal siap pakai: array("nama", "lat", "lng", "kunci") atau null bila tidak ada/tidak valid. */
function asal_berkoordinat($asal) {
    if (!is_array($asal)) { return null; }
    $pasangan = koordinat_parse($asal["lat"] ?? "", $asal["lng"] ?? "");
    if ($pasangan === null) { return null; }
    $nama = trim((string) ($asal["nama"] ?? ""));
    return array(
        "nama" => $nama !== "" ? $nama : "Titik awal",
        "lat" => $pasangan[0],
        "lng" => $pasangan[1],
        "kunci" => (string) ($asal["kunci"] ?? ""),
    );
}

/* Titik awal tersimpan milik satu pengguna; null bila belum diatur atau tabel belum siap. */
function ambil_asal_rencana($conn, $uid) {
    try {
        $st = @mysqli_prepare($conn, "SELECT asal_lat, asal_lng, asal_nama, asal_kunci FROM rencana_meta WHERE user_id = ?");
        if (!$st) { return null; }
        mysqli_stmt_bind_param($st, "i", $uid);
        mysqli_stmt_execute($st);
        $baris = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
        mysqli_stmt_close($st);
    } catch (Throwable $e) {
        return null;
    }
    if (!$baris || $baris["asal_lat"] === null || $baris["asal_lng"] === null) { return null; }
    return asal_berkoordinat(array(
        "nama" => $baris["asal_nama"],
        "lat" => $baris["asal_lat"],
        "lng" => $baris["asal_lng"],
        "kunci" => $baris["asal_kunci"],
    ));
}

/* Simpan/ganti titik awal. $kunci = "tugu", "dest:12", "lokasi", atau "manual". */
function simpan_asal_rencana($conn, $uid, $lat, $lng, $nama, $kunci) {
    $pasangan = koordinat_parse($lat, $lng);
    if ($pasangan === null) { return false; }
    $nama = mb_substr(trim((string) $nama), 0, 100, "UTF-8");
    if ($nama === "") { $nama = "Titik awal"; }
    $kunci = mb_substr((string) $kunci, 0, 40, "UTF-8");
    try {
        $st = @mysqli_prepare($conn, "INSERT INTO rencana_meta (user_id, asal_lat, asal_lng, asal_nama, asal_kunci)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE asal_lat = VALUES(asal_lat), asal_lng = VALUES(asal_lng),
                asal_nama = VALUES(asal_nama), asal_kunci = VALUES(asal_kunci)");
        if (!$st) { return false; }
        mysqli_stmt_bind_param($st, "iddss", $uid, $pasangan[0], $pasangan[1], $nama, $kunci);
        $ok = mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
    } catch (Throwable $e) {
        return false;
    }
    if ($ok) { tandai_rencana_berubah($conn, $uid); }
    return (bool) $ok;
}

/* Hapus titik awal tanpa menghapus baris meta lain (tanggal mulai, revisi kalender). */
function hapus_asal_rencana($conn, $uid) {
    try {
        $st = @mysqli_prepare($conn, "UPDATE rencana_meta SET asal_lat = NULL, asal_lng = NULL, asal_nama = '', asal_kunci = '' WHERE user_id = ?");
        if (!$st) { return false; }
        mysqli_stmt_bind_param($st, "i", $uid);
        $ok = mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
    } catch (Throwable $e) {
        return false;
    }
    if ($ok) { tandai_rencana_berubah($conn, $uid); }
    return (bool) $ok;
}

/* Tandai rencana berubah: penghitung naik dan waktu ubah dicatat untuk SEQUENCE/LAST-MODIFIED. */
function tandai_rencana_berubah($conn, $uid) {
    $st = @mysqli_prepare($conn, "INSERT INTO rencana_meta (user_id, revisi, diubah) VALUES (?, 1, NOW())
        ON DUPLICATE KEY UPDATE revisi = revisi + 1, diubah = NOW()");
    if (!$st) { return false; }
    mysqli_stmt_bind_param($st, "i", $uid);
    $ok = mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
    return (bool) $ok;
}

/* array("revisi" => int, "diubah" => "Y-m-d H:i:s" atau ""). */
function info_revisi_rencana($conn, $uid) {
    $hasil = array("revisi" => 0, "diubah" => "");
    $st = @mysqli_prepare($conn, "SELECT revisi, DATE_FORMAT(diubah, '%Y-%m-%d %H:%i:%s') AS ubah FROM rencana_meta WHERE user_id = ?");
    if (!$st) { return $hasil; }
    mysqli_stmt_bind_param($st, "i", $uid);
    mysqli_stmt_execute($st);
    $baris = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
    mysqli_stmt_close($st);
    if ($baris) {
        $hasil["revisi"] = (int) $baris["revisi"];
        $hasil["diubah"] = (string) ($baris["ubah"] ?? "");
    }
    return $hasil;
}

/* Tanggal Y-m-d yang benar-benar ada. $boleh_lampau = false menolak tanggal sebelum hari ini (WIB). */
function tanggal_valid($tanggal, $boleh_lampau = false) {
    $tanggal = (string) $tanggal;
    $t = DateTime::createFromFormat("!Y-m-d", $tanggal);
    if (!$t || $t->format("Y-m-d") !== $tanggal) { return false; }
    if ($boleh_lampau) { return true; }
    $hari_ini = new DateTimeImmutable("now", new DateTimeZone("Asia/Jakarta"));
    return $tanggal >= $hari_ini->format("Y-m-d");
}

/* Tanggal dan hari pekan untuk hari ke-$n, dihitung dari tanggal mulai.
   Hasil: array("tgl" => "Y-m-d", "pekan" => 1-7) atau null bila tanggal mulai tidak valid. */
function info_hari($mulai, $n) {
    $t = DateTime::createFromFormat("!Y-m-d", (string) $mulai);
    if (!$t) { return null; }
    $n = max(1, (int) $n);
    if ($n > 1) { $t->modify("+" . ($n - 1) . " day"); }
    return array("tgl" => $t->format("Y-m-d"), "pekan" => (int) $t->format("N"));
}

/* "2026-11-30" -> "30 Nov 2026". */
function tanggal_ringkas($tanggal) {
    $t = DateTime::createFromFormat("!Y-m-d", (string) $tanggal);
    if (!$t) { return ""; }
    $bulan = array(1 => "Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des");
    return $t->format("j") . " " . $bulan[(int) $t->format("n")] . " " . $t->format("Y");
}

/* Label siap tampil, mis. "Senin, 30 Nov 2026"; kosong bila hari tidak diketahui. */
function label_hari_tanggal($info) {
    if (!$info) { return ""; }
    return label_hari_pekan($info["pekan"]) . ", " . tanggal_ringkas($info["tgl"]);
}

/* "08:00" / "08.00" -> menit sejak 00.00; null bila tidak valid. */
function jam_ke_menit($teks) {
    if (!preg_match('/^(\d{1,2})[.:](\d{2})$/', trim((string) $teks), $m)) { return null; }
    $j = (int) $m[1];
    $i = (int) $m[2];
    if ($j > 23 || $i > 59) { return null; }
    return $j * 60 + $i;
}

/* Nilai untuk <input type="time">. */
function jam_input($menit) {
    $menit = max(0, min(1439, (int) $menit));
    return sprintf("%02d:%02d", intdiv($menit, 60), $menit % 60);
}

/* Tampilan jam gaya data destinasi, mis. "08.00"; lewat tengah malam diberi tanda "(besok)". */
function menit_ke_jam($menit) {
    $menit = (int) $menit;
    $lebih = intdiv($menit, 1440);
    $sisa = (($menit % 1440) + 1440) % 1440;
    $teks = sprintf("%02d.%02d", intdiv($sisa, 60), $sisa % 60);
    return $lebih > 0 ? $teks . " (besok)" : $teks;
}

/* Peringatan jam buka untuk satu kunjungan (kosong bila aman atau data jam belum ada). */
function catatan_jam_buka($teks_jam, $tiba, $pulang) {
    $rentang = rentang_jam_buka($teks_jam);
    if (count($rentang) === 0) { return array(); }

    foreach ($rentang as $r) {
        if ($tiba >= $r["mulai"] && $tiba < $r["selesai"]) {
            if ($r["selesai"] < 1440 && $pulang > $r["selesai"]) {
                return array(array("peringatan", "Perkiraan selesai pukul " . menit_ke_jam($pulang)
                    . ", melewati jam tutup " . menit_ke_jam($r["selesai"]) . "."));
            }
            return array();
        }
    }

    $pertama = $rentang[0];
    if ($tiba < $pertama["mulai"]) {
        return array(array("peringatan", "Tiba pukul " . menit_ke_jam($tiba)
            . ", destinasi baru buka pukul " . menit_ke_jam($pertama["mulai"]) . "."));
    }

    /* Tiba di sela dua rentang (mis. jam istirahat): sebutkan semua rentangnya. */
    $daftar = array();
    foreach ($rentang as $r) {
        $daftar[] = menit_ke_jam($r["mulai"]) . "\u{2013}" . menit_ke_jam($r["selesai"]);
    }
    return array(array("peringatan", "Tiba pukul " . menit_ke_jam($tiba)
        . ", di luar jam buka. Jam buka: " . implode(", ", $daftar) . "."));
}

/* Batasi lama kunjungan dari form: 0/kosong = ikut kategori, selain itu 15-720 menit.
   Hasil false menandakan nilai di luar batas (dipakai halaman Rencana untuk pesan galat). */
function menit_kunjungan_dari_form($menit) {
    $min = config('durasi.min', DURASI_MIN_DEFAULT);
    $max = config('durasi.max', DURASI_MAX_DEFAULT);
    $menit = (int) $menit;
    if ($menit < 0) { return 0; }
    if ($menit > $max) { return false; }
    return ($menit > 0 && $menit < $min) ? $min : $menit;
}

/* Susun jadwal satu hari dari daftar item berurutan.
   $hari = array("tgl" => ..., "pekan" => ...) dari info_hari(), atau null bila tanggal belum diisi.
   $asal = titik awal opsional dari ambil_asal_rencana(); bila ada, perjalanan dari titik awal
   dihitung sebagai leg pertama sehingga jam tiba dan jarak sama dengan rute di peta.
   Jarak dan waktu tempuh diambil dari cache rute OSRM (sama dengan angka di peta); haversine
   dengan asumsi 30 km/jam hanya dipakai bila rute jalan tidak tersedia.
   Satu basis durasi: kunjungan memakai batas atas (dmax), jadi pos berikutnya berangkat dari
   jam selesai pos sebelumnya dan selesai - mulai = menit_jalan + menit_kunjungan. */
function susun_jadwal_hari($items, $mulai, $hari = null, $conn = null, $asal = null) {
    $pekan = $hari ? (int) $hari["pekan"] : 0;
    $asal = asal_berkoordinat($asal);
    $jadwal = array(
        "mulai" => $mulai, "selesai" => $mulai, "km" => 0.0,
        "pekan" => $pekan, "tanggal" => $hari ? $hari["tgl"] : null,
        "menit_jalan" => 0, "menit_kunjungan" => 0, "asal" => $asal, "item" => array(),
        "catatan_hari" => array(),
    );
    $waktu = $mulai;
    /* Tanpa titik awal, leg pertama baru ada antara destinasi ke-1 dan ke-2. */
    $sebelum = $asal ? array("latitude" => $asal["lat"], "longitude" => $asal["lng"]) : null;

    /* Satu rute per hari untuk seluruh leg, sehingga angkanya sama dengan rute di peta. */
    $rute = null;
    if ($conn !== null) {
        $titik = $items;
        if ($asal) { array_unshift($titik, array("latitude" => $asal["lat"], "longitude" => $asal["lng"])); }
        $jalur = jalur_rute_items($titik);
        if ($jalur !== "") { $rute = rute_tersimpan($conn, $jalur); }
    }

    foreach ($items as $i => $it) {
        $km = 0.0;
        $menit_jalan = 0;
        /* Dengan titik awal, legs[0] adalah perjalanan menuju destinasi pertama. */
        $indeks_leg = $asal ? $i : $i - 1;
        $leg = ($rute !== null && isset($rute["legs"][$indeks_leg])) ? $rute["legs"][$indeks_leg] : null;
        if ($sebelum !== null
            && $it["latitude"] !== null && $it["longitude"] !== null
            && $sebelum["latitude"] !== null && $sebelum["longitude"] !== null) {
            if ($leg !== null) {
                $km = (float) $leg["km"];
                $menit_jalan = (int) $leg["menit"];
            } else {
                $km = jarak_km($sebelum["latitude"], $sebelum["longitude"], $it["latitude"], $it["longitude"]);
                $menit_jalan = $km > 0 ? max(5, (int) (round(($km / 30) * 60 / 5) * 5)) : 0;
            }
        }
        $waktu += $menit_jalan;

        list($dmin, $dmax) = durasi_kunjungan_menit($it["kategori"] ?? "");
        /* Isian pengguna menggantikan rentang kategori, sehingga dmin = dmax = isian. */
        $durasi_khusus = isset($it["durasi_menit"]) ? (int) $it["durasi_menit"] : 0;
        if ($durasi_khusus > 0) { $dmin = $durasi_khusus; $dmax = $durasi_khusus; }
        $tiba = $waktu;
        $pulang = $tiba + $dmax;

        /* Hari tutup lebih menentukan daripada jam: bila jatuh di hari tutup, jam tidak dicek lagi. */
        $tutup = hari_tutup_slug($it["hari_tutup"] ?? "");
        if ($pekan > 0 && in_array(slug_hari_pekan($pekan), $tutup, true)) {
            $catatan = array(array("peringatan", "Tutup setiap " . label_hari_tutup($it["hari_tutup"] ?? "")
                . " \u{2014} ganti tanggal mulai atau pilih destinasi lain."));
        } else {
            $catatan = catatan_jam_buka($it["jam_buka"] ?? "", $tiba, $pulang);
        }

        $jadwal["item"][$i] = array(
            "tiba" => $tiba,
            "pulang" => $pulang,
            "km" => $km,
            "menit_jalan" => $menit_jalan,
            "catatan" => $catatan,
        );
        $jadwal["km"] += $km;
        $jadwal["menit_jalan"] += $menit_jalan;
        /* Batas atas dipakai untuk total waktu di lokasi dan keberangkatan pos berikutnya,
           sama dengan "selesai ±" dan peringatan jam tutup di baris ini. */
        $jadwal["menit_kunjungan"] += $dmax;
        $waktu = $tiba + $dmax;
        $sebelum = $it;
    }

    if (count($jadwal["item"]) > 0) {
        $akhir = end($jadwal["item"]);
        $jadwal["selesai"] = $akhir["pulang"];

        /* Peringatan tingkat hari. Ambang sengaja longgar supaya rencana wajar (mis. 08.00-13.00,
           65 km) tetap tanpa catatan; hari kosong juga tidak pernah menghasilkan peringatan. */
        if ($jadwal["selesai"] >= 1320) {
            $jadwal["catatan_hari"][] = array("peringatan", "Perkiraan selesai pukul "
                . menit_ke_jam($jadwal["selesai"])
                . " — hari sudah malam. Pertimbangkan memulai lebih pagi atau memangkas destinasi.");
        }
        if ($jadwal["selesai"] - $jadwal["mulai"] >= 780) {
            $jadwal["catatan_hari"][] = array("peringatan", "Rentang hari "
                . jam_ringkas($jadwal["selesai"] - $jadwal["mulai"]) . " jam ("
                . menit_ke_jam($jadwal["mulai"]) . "\u{2013}" . menit_ke_jam($jadwal["selesai"])
                . "). Sisipkan istirahat atau pindahkan satu destinasi ke hari lain.");
        }
        if ($jadwal["menit_jalan"] >= 180) {
            $jadwal["catatan_hari"][] = array("peringatan", "Total perjalanan "
                . jam_ringkas($jadwal["menit_jalan"]) . " jam ("
                . number_format($jadwal["km"], 1, ",", ".") . " km) untuk "
                . jam_ringkas($jadwal["menit_kunjungan"])
                . " jam di lokasi. Pertimbangkan memangkas destinasi yang paling jauh.");
        } elseif ($jadwal["menit_jalan"] >= 90 && $jadwal["menit_jalan"] > $jadwal["menit_kunjungan"]) {
            $jadwal["catatan_hari"][] = array("peringatan", "Waktu di jalan "
                . (int) $jadwal["menit_jalan"] . " menit, lebih panjang daripada waktu di lokasi ("
                . (int) $jadwal["menit_kunjungan"] . " menit).");
        }
    }
    return $jadwal;
}

/* Susun ulang jadwal satu hari tanpa sebagian destinasi, dipakai Mode Perjalanan dan ekspor .ics.
   $lewati berisi id destinasi (did), bukan nomor pos, supaya daftar lewati tetap berlaku saat
   pengguna berpindah hari. $mulai opsional untuk menghitung ulang dari waktu sekarang.
   Mengembalikan jadwal, peta pos -> item jadwal, daftar item/pos aktif, dan pos yang dilewati. */
function saring_jadwal_hari($conn, $blok, $jad, $lewati = array(), $mulai = null) {
    $item_aktif = array();
    $pos_aktif = array();
    $pos_dilewati = array();
    foreach ($blok["item"] as $i => $r) {
        if (in_array((int) $r["did"], $lewati, true)) {
            $pos_dilewati[] = $i + 1;
            continue;
        }
        $item_aktif[] = $r;
        $pos_aktif[] = $i + 1;
    }

    $jadwal = $jad;
    /* Jadwal metadata dari muat_rencana_pengguna(..., false) belum punya item, jadi dihitung sekali. */
    if (count($pos_dilewati) > 0 || $mulai !== null || !empty($jad["metadata_saja"])) {
        $info = $jad["tanggal"] !== null
            ? array("tgl" => $jad["tanggal"], "pekan" => $jad["pekan"]) : null;
        $jadwal = susun_jadwal_hari($item_aktif, $mulai !== null ? $mulai : $jad["mulai"],
            $info, $conn, $jad["asal"] ?? null);
    }

    $per_pos = array();
    foreach ($pos_aktif as $k => $pos) { $per_pos[$pos] = $jadwal["item"][$k]; }
    return array(
        "jadwal" => $jadwal,
        "per_pos" => $per_pos,
        "item_aktif" => $item_aktif,
        "pos_aktif" => $pos_aktif,
        "dilewati" => $pos_dilewati,
    );
}

/* Baca daftar id destinasi yang dilewati dari query string (?lewati=3,7).
   Nilai tidak valid/duplikat dibuang dan hasilnya diurutkan agar URL stabil. */
function id_lewati_dari_teks($teks) {
    $id = array();
    foreach (explode(",", (string) $teks) as $v) {
        $v = (int) trim($v);
        if ($v > 0 && !in_array($v, $id, true)) { $id[] = $v; }
    }
    sort($id);
    return $id;
}

/* ---------- Format harga dan data rencana bersama ---------- */
if (!function_exists("rencana_rp")) {
    function rencana_rp($n) { return "Rp " . number_format((int) $n, 0, ",", "."); }
}
if (!function_exists("rencana_harga")) {
    function rencana_harga($min, $maks) {
        if ($maks <= 0) { return "Gratis"; }
        return $min === $maks ? rencana_rp($min) : rencana_rp($min) . " - " . rencana_rp($maks);
    }
}

/* Satu sumber data untuk halaman pemilik, tautan publik, dan ekspor .ics.
   Mengembalikan item per hari, subtotal per orang, jadwal jam, jarak, dan tanggal mulai.
   $hitung_jadwal = false hanya untuk tampilan satu hari dan ekspor tersaring: jadwal hari berisi
   metadata tanggal/jam dengan penanda metadata_saja, tanpa lookup rute. Item dan rute hari yang
   benar-benar dipakai baru dihitung sekali oleh saring_jadwal_hari(). */
function muat_rencana_pengguna($conn, $uid, $hitung_jadwal = true) {
    $st = mysqli_prepare($conn, "SELECT w.id, w.hari_ke, w.durasi_menit, d.id AS did, d.nama, d.lokasi, d.jam_buka, d.hari_tutup, d.harga_tiket, d.harga_maks, d.foto, d.latitude, d.longitude, c.nama AS kategori
        FROM wishlists w
        JOIN destinations d ON d.id = w.destination_id
        JOIN categories c ON c.id = d.category_id
        WHERE w.user_id = ? AND d.status = 'aktif'
        ORDER BY w.hari_ke, w.urutan, w.id");
    mysqli_stmt_bind_param($st, "i", $uid);
    mysqli_stmt_execute($st);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($st), MYSQLI_ASSOC);
    mysqli_stmt_close($st);

    $hari_list = array();
    $total_min = 0;
    $total_maks = 0;
    foreach ($rows as $r) {
        $min = (int) $r["harga_tiket"];
        $mx  = ($r["harga_maks"] !== null) ? max($min, (int) $r["harga_maks"]) : $min;
        $h   = max(1, (int) $r["hari_ke"]);
        if (!isset($hari_list[$h])) { $hari_list[$h] = array("item" => array(), "min" => 0, "maks" => 0); }
        $r["_min"] = $min;
        $r["_maks"] = $mx;
        $hari_list[$h]["item"][] = $r;
        $hari_list[$h]["min"]  += $min;
        $hari_list[$h]["maks"] += $mx;
        $total_min  += $min;
        $total_maks += $mx;
    }
    ksort($hari_list);

    $jam_mulai_hari = ambil_jam_mulai_hari($conn, $uid);
    $tanggal_mulai = ambil_tanggal_mulai($conn, $uid);
    $asal_rencana = ambil_asal_rencana($conn, $uid);
    $jadwal_hari = array();
    $jarak_total = 0.0;
    foreach ($hari_list as $h => $blok) {
        $mulai = jam_ke_menit($jam_mulai_hari[$h] ?? "08:00");
        if ($mulai === null) { $mulai = 8 * 60; }
        $info = $tanggal_mulai !== "" ? info_hari($tanggal_mulai, $h) : null;
        if ($hitung_jadwal) {
            $jadwal_hari[$h] = susun_jadwal_hari($blok["item"], $mulai, $info, $conn, $asal_rencana);
            $jarak_total += $jadwal_hari[$h]["km"];
        } else {
            /* Metadata saja; saring_jadwal_hari() mengisi item dan rute sekali saat hari dipakai. */
            $jadwal_hari[$h] = susun_jadwal_hari(array(), $mulai, $info, null, $asal_rencana);
            $jadwal_hari[$h]["metadata_saja"] = true;
        }
    }

    $revisi = info_revisi_rencana($conn, $uid);
    return array(
        "hari" => $hari_list,
        "jadwal" => $jadwal_hari,
        "uid" => (int) $uid,
        "min" => $total_min,
        "maks" => $total_maks,
        "km" => round($jarak_total, 1),
        "tanggal_mulai" => $tanggal_mulai,
        "asal" => $asal_rencana,
        "jumlah_item" => count($rows),
        "revisi" => $revisi["revisi"],
        "diubah" => $revisi["diubah"],
    );
}

/* Peringatan jam buka/hari tutup per destinasi untuk panel rute di peta.
   Hanya destinasi berkoordinat, dikelompokkan per hari seperti urutan rute di peta, dan memakai
   susun_jadwal_hari() yang sama dengan halaman Rencana. Hasil: id destinasi => daftar teks.
   Dipanggil dari peta_peringatan.php saat panel rute dibuka, bukan saat halaman peta dimuat. */
function peringatan_jam_buka_rute($conn, $uid) {
    $st = @mysqli_prepare($conn, "SELECT d.id, d.nama, d.latitude, d.longitude, d.jam_buka, d.hari_tutup, w.hari_ke, w.durasi_menit, c.nama AS kategori
        FROM wishlists w
        JOIN destinations d ON d.id = w.destination_id
        JOIN categories c ON c.id = d.category_id
        WHERE w.user_id = ? AND d.latitude IS NOT NULL AND d.longitude IS NOT NULL
        ORDER BY w.hari_ke ASC, w.urutan ASC, w.id ASC");
    if (!$st) { return array(); }
    mysqli_stmt_bind_param($st, "i", $uid);
    mysqli_stmt_execute($st);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($st), MYSQLI_ASSOC);
    mysqli_stmt_close($st);
    if (count($rows) === 0) { return array(); }

    $jam_mulai_hari = ambil_jam_mulai_hari($conn, $uid);
    $tanggal_mulai = ambil_tanggal_mulai($conn, $uid);
    $asal = ambil_asal_rencana($conn, $uid);

    $per_hari = array();
    foreach ($rows as $r) {
        $h = (int) $r["hari_ke"] > 0 ? (int) $r["hari_ke"] : 1;
        $per_hari[$h][] = $r;
    }

    $peringatan = array();
    foreach ($per_hari as $h => $daftar) {
        $item = array();
        foreach ($daftar as $r) {
            /* durasi_menit isian pengguna ikut dihitung, sama seperti halaman Rencana dan panel peta;
               bila kosong, susun_jadwal_hari() memakai batas atas rentang kategori. */
            $r["latitude"] = (float) $r["latitude"];
            $r["longitude"] = (float) $r["longitude"];
            $item[] = $r;
        }
        $mulai = jam_ke_menit($jam_mulai_hari[$h] ?? "08:00");
        if ($mulai === null) { $mulai = 8 * 60; }
        $jadwal = susun_jadwal_hari($item, $mulai, $tanggal_mulai !== "" ? info_hari($tanggal_mulai, $h) : null,
            $conn, $asal);
        foreach ($daftar as $pos => $r) {
            $teks = array();
            foreach ($jadwal["item"][$pos]["catatan"] as $c) { $teks[] = $c[1]; }
            if (count($teks) > 0) { $peringatan[(int) $r["id"]] = $teks; }
        }
    }
    return $peringatan;
}

/* ---------- Optimasi urutan rute satu hari ---------- */

/* Biaya satu urutan indeks pada matriks jarak. */
function biaya_urutan($rute, $jarak) {
    $total = 0.0;
    $n = count($rute);
    for ($i = 0; $i < $n - 1; $i++) { $total += $jarak[$rute[$i]][$rute[$i + 1]]; }
    return $total;
}

/* Perbaikan 2-opt untuk jalur terbuka: balik potongan bila jaraknya memendek. */
function perbaiki_urutan_2opt($rute, $jarak) {
    $n = count($rute);
    for ($ulang = 0; $ulang < 40; $ulang++) {
        $ada_perbaikan = false;
        for ($i = 0; $i < $n - 1; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $kiri = $i - 1;
                $kanan = $j + 1;
                $lama = 0.0;
                $baru = 0.0;
                if ($kiri >= 0) {
                    $lama += $jarak[$rute[$kiri]][$rute[$i]];
                    $baru += $jarak[$rute[$kiri]][$rute[$j]];
                }
                if ($kanan < $n) {
                    $lama += $jarak[$rute[$j]][$rute[$kanan]];
                    $baru += $jarak[$rute[$i]][$rute[$kanan]];
                }
                if ($baru + 1e-9 < $lama) {
                    $potong = array_reverse(array_slice($rute, $i, $j - $i + 1));
                    array_splice($rute, $i, $j - $i + 1, $potong);
                    $ada_perbaikan = true;
                }
            }
        }
        if (!$ada_perbaikan) { break; }
    }
    return $rute;
}

/* Urutkan item satu hari agar jarak tempuhnya paling pendek.
   Titik awal dicoba satu per satu (nearest neighbor), lalu diperbaiki 2-opt.
   Item tanpa koordinat ditaruh di akhir dengan urutan aslinya. */
function urutkan_rute_hari($items) {
    $items = array_values($items);
    if (count($items) < 3) { return $items; }

    $berkoordinat = array();
    $lain = array();
    foreach ($items as $it) {
        if ($it["latitude"] !== null && $it["longitude"] !== null
            && (string) $it["latitude"] !== "" && (string) $it["longitude"] !== "") {
            $berkoordinat[] = $it;
        } else {
            $lain[] = $it;
        }
    }
    $m = count($berkoordinat);
    if ($m < 3) { return $items; }

    $jarak = array();
    for ($i = 0; $i < $m; $i++) {
        $jarak[$i] = array();
        for ($j = 0; $j < $m; $j++) {
            $jarak[$i][$j] = ($i === $j) ? 0.0 : jarak_km(
                $berkoordinat[$i]["latitude"], $berkoordinat[$i]["longitude"],
                $berkoordinat[$j]["latitude"], $berkoordinat[$j]["longitude"]
            );
        }
    }

    $terbaik = null;
    $biaya_terbaik = INF;
    for ($awal = 0; $awal < $m; $awal++) {
        $belum = array_values(array_diff(range(0, $m - 1), array($awal)));
        $rute = array($awal);
        $posisi = $awal;
        while (count($belum) > 0) {
            $pilih = 0;
            $terdekat = INF;
            foreach ($belum as $k => $idx) {
                if ($jarak[$posisi][$idx] < $terdekat) {
                    $terdekat = $jarak[$posisi][$idx];
                    $pilih = $k;
                }
            }
            $posisi = $belum[$pilih];
            $rute[] = $posisi;
            unset($belum[$pilih]);
            $belum = array_values($belum);
        }
        $rute = perbaiki_urutan_2opt($rute, $jarak);
        $biaya = biaya_urutan($rute, $jarak);
        if ($biaya < $biaya_terbaik) {
            $biaya_terbaik = $biaya;
            $terbaik = $rute;
        }
    }

    $hasil = array();
    foreach ($terbaik as $idx) { $hasil[] = $berkoordinat[$idx]; }
    foreach ($lain as $it) { $hasil[] = $it; }
    return $hasil;
}

/* ---------- Riwayat singkat rencana (batalkan aksi terakhir) ---------- */

function pastikan_rencana_snapshot($conn) {
    @mysqli_query($conn, "CREATE TABLE IF NOT EXISTS rencana_snapshot (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        aksi VARCHAR(40) NOT NULL DEFAULT '',
        dibuat DATETIME NOT NULL,
        isi LONGTEXT NOT NULL,
        KEY kunci_snapshot_pengguna (user_id, id),
        CONSTRAINT fk_snapshot_pengguna FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/* Salin keadaan rencana SEBELUM diubah. Maksimal 5 riwayat per pengguna. */
function simpan_snapshot_rencana($conn, $uid, $aksi) {
    pastikan_rencana_snapshot($conn);
    $isi = array("item" => array(), "jam" => array(), "tanggal" => "", "asal" => null);

    $st = @mysqli_prepare($conn, "SELECT destination_id, hari_ke, urutan, durasi_menit FROM wishlists WHERE user_id = ? ORDER BY hari_ke, urutan, id");
    if ($st) {
        mysqli_stmt_bind_param($st, "i", $uid);
        mysqli_stmt_execute($st);
        foreach (mysqli_fetch_all(mysqli_stmt_get_result($st), MYSQLI_ASSOC) as $b) {
            $isi["item"][] = array("d" => (int) $b["destination_id"], "h" => (int) $b["hari_ke"],
                "u" => (int) $b["urutan"], "m" => $b["durasi_menit"] !== null ? (int) $b["durasi_menit"] : 0);
        }
        mysqli_stmt_close($st);
    }

    foreach (ambil_jam_mulai_hari($conn, $uid) as $h => $jam) {
        $isi["jam"][] = array("h" => (int) $h, "jam" => (string) $jam);
    }
    $isi["tanggal"] = ambil_tanggal_mulai($conn, $uid);
    $isi["asal"] = ambil_asal_rencana($conn, $uid);

    $st = @mysqli_prepare($conn, "INSERT INTO rencana_snapshot (user_id, aksi, dibuat, isi) VALUES (?, ?, NOW(), ?)");
    if (!$st) { return false; }
    $json = json_encode($isi);
    $aksi = substr((string) $aksi, 0, 40);
    mysqli_stmt_bind_param($st, "iss", $uid, $aksi, $json);
    $ok = mysqli_stmt_execute($st);
    mysqli_stmt_close($st);

    /* Hanya 5 riwayat terakhir yang disimpan. */
    @mysqli_query($conn, "DELETE FROM rencana_snapshot WHERE user_id = " . (int) $uid
        . " AND id NOT IN (SELECT id FROM (SELECT id FROM rencana_snapshot WHERE user_id = " . (int) $uid
        . " ORDER BY id DESC LIMIT 5) AS simpan)");
    return (bool) $ok;
}

/* Riwayat terakhir: array("id" =>, "aksi" =>, "dibuat" => "Y-m-d H:i") atau null. */
function snapshot_terakhir($conn, $uid) {
    pastikan_rencana_snapshot($conn);
    $st = @mysqli_prepare($conn, "SELECT id, aksi, DATE_FORMAT(dibuat, '%Y-%m-%d %H:%i') AS dibuat FROM rencana_snapshot WHERE user_id = ? ORDER BY id DESC LIMIT 1");
    if (!$st) { return null; }
    mysqli_stmt_bind_param($st, "i", $uid);
    mysqli_stmt_execute($st);
    $baris = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
    mysqli_stmt_close($st);
    return $baris ?: null;
}

function label_aksi_snapshot($aksi) {
    $label = array(
        "hapus"         => "hapus destinasi dari rencana",
        "pindah_hari"   => "pindah destinasi ke hari lain",
        "urutkan"       => "ubah urutan destinasi",
        "rapikan"       => "rapikan urutan rute",
        "jam_hari"      => "ubah jam mulai hari",
        "tanggal_mulai" => "ubah tanggal mulai",
        "titik_awal"    => "ubah titik awal perjalanan",
        "durasi"        => "ubah durasi kunjungan",
        "tambah_rencana" => "tambah destinasi ke rencana",
    );
    return $label[(string) $aksi] ?? "ubah rencana";
}

/* Ganti seluruh isi rencana dari data mentah: item (d=destinasi, h=hari, u=urutan),
   jam (h + "HH:MM"), tanggal mulai yang sudah divalidasi (null = tanggal kosong),
   dan titik awal opsional (null = tanpa titik awal).
   Dipakai pemulihan riwayat dan salin rencana. Tanpa transaksi; pemanggil yang membungkus.
   Destinasi yang sudah dihapus admin dilewati. Mengembalikan jumlah item yang disimpan. */
function ganti_isi_rencana($conn, $uid, $item, $jam, $tanggal, $asal = null) {
    $ada = array();
    $q = @mysqli_query($conn, "SELECT id FROM destinations");
    while ($q && ($d = mysqli_fetch_assoc($q))) { $ada[(int) $d["id"]] = true; }

    $del = mysqli_prepare($conn, "DELETE FROM wishlists WHERE user_id = ?");
    mysqli_stmt_bind_param($del, "i", $uid);
    mysqli_stmt_execute($del);
    mysqli_stmt_close($del);

    $jumlah = 0;
    $ins = mysqli_prepare($conn, "INSERT INTO wishlists (user_id, destination_id, hari_ke, urutan, durasi_menit) VALUES (?, ?, ?, ?, ?)");
    foreach ($item as $it) {
        $did = (int) ($it["d"] ?? 0);
        if (!isset($ada[$did])) { continue; }
        $hari = max(1, min(7, (int) ($it["h"] ?? 1)));
        $urut = max(1, (int) ($it["u"] ?? 1));
        /* 0/kosong = kembali ke rentang kategori; nilai di luar 15-720 dinormalkan ke NULL
           agar data dari snapshot/salinan tidak memasukkan durasi yang tidak bisa dibuat form. */
        $durasi = (int) ($it["m"] ?? 0);
        $min = config('durasi.min', DURASI_MIN_DEFAULT);
        $max = config('durasi.max', DURASI_MAX_DEFAULT);
        $durasi = ($durasi >= $min && $durasi <= $max) ? $durasi : null;
        mysqli_stmt_bind_param($ins, "iiiis", $uid, $did, $hari, $urut, $durasi);
        mysqli_stmt_execute($ins);
        $jumlah++;
    }
    mysqli_stmt_close($ins);

    $del = mysqli_prepare($conn, "DELETE FROM rencana_hari WHERE user_id = ?");
    mysqli_stmt_bind_param($del, "i", $uid);
    mysqli_stmt_execute($del);
    mysqli_stmt_close($del);

    $ins = mysqli_prepare($conn, "INSERT INTO rencana_hari (user_id, hari_ke, jam_mulai) VALUES (?, ?, ?)");
    foreach ((array) $jam as $j) {
        $menit = jam_ke_menit($j["jam"] ?? "");
        if ($menit === null) { continue; }
        $hari = max(1, min(7, (int) ($j["h"] ?? 1)));
        $teks = jam_input($menit) . ":00";
        mysqli_stmt_bind_param($ins, "iis", $uid, $hari, $teks);
        mysqli_stmt_execute($ins);
    }
    mysqli_stmt_close($ins);

    $st = mysqli_prepare($conn, "INSERT INTO rencana_meta (user_id, tanggal_mulai, asal_lat, asal_lng, asal_nama, asal_kunci)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE tanggal_mulai = VALUES(tanggal_mulai), asal_lat = VALUES(asal_lat),
            asal_lng = VALUES(asal_lng), asal_nama = VALUES(asal_nama), asal_kunci = VALUES(asal_kunci)");
    $asal_siap = asal_berkoordinat($asal);
    $lat_simpan = $asal_siap ? $asal_siap["lat"] : null;
    $lng_simpan = $asal_siap ? $asal_siap["lng"] : null;
    $nama_simpan = $asal_siap ? $asal_siap["nama"] : "";
    $kunci_simpan = $asal_siap ? $asal_siap["kunci"] : "";
    mysqli_stmt_bind_param($st, "isddss", $uid, $tanggal, $lat_simpan, $lng_simpan, $nama_simpan, $kunci_simpan);
    mysqli_stmt_execute($st);
    mysqli_stmt_close($st);

    return $jumlah;
}

/* Kembalikan isi rencana dari riwayat terakhir (sekali pakai). */
function pulihkan_snapshot_rencana($conn, $uid) {
    pastikan_rencana_hari($conn);
    pastikan_rencana_snapshot($conn);

    $st = @mysqli_prepare($conn, "SELECT id, aksi, isi FROM rencana_snapshot WHERE user_id = ? ORDER BY id DESC LIMIT 1");
    if (!$st) { return array(false, "Riwayat rencana tidak bisa dibaca."); }
    mysqli_stmt_bind_param($st, "i", $uid);
    mysqli_stmt_execute($st);
    $baris = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
    mysqli_stmt_close($st);
    if (!$baris) { return array(false, "Belum ada aksi yang bisa dibatalkan."); }

    $isi = json_decode((string) $baris["isi"], true);
    if (!is_array($isi) || !isset($isi["item"])) { return array(false, "Riwayat rencana tidak valid."); }

    $tanggal = (string) ($isi["tanggal"] ?? "");

    mysqli_begin_transaction($conn);
    try {
        ganti_isi_rencana($conn, $uid, $isi["item"], (array) ($isi["jam"] ?? array()),
            tanggal_valid($tanggal, true) ? $tanggal : null, $isi["asal"] ?? null);

        $hapus = mysqli_prepare($conn, "DELETE FROM rencana_snapshot WHERE id = ? AND user_id = ?");
        mysqli_stmt_bind_param($hapus, "ii", $baris["id"], $uid);
        mysqli_stmt_execute($hapus);
        mysqli_stmt_close($hapus);

        mysqli_commit($conn);
    } catch (Throwable $ex) {
        mysqli_rollback($conn);
        error_log("Dolan Jogja (pulihkan_snapshot_rencana): " . $ex->getMessage());
        return array(false, "Rencana gagal dipulihkan; tidak ada data yang berubah.");
    }

    tandai_rencana_berubah($conn, $uid);
    return array(true, label_aksi_snapshot($baris["aksi"]));
}
