<?php
require_once __DIR__ . "/../backend/config/koneksi.php";
require_once __DIR__ . "/../backend/includes/auth.php";
require_once __DIR__ . "/../backend/includes/csrf.php";
require_once __DIR__ . "/../backend/includes/jam_buka.php";
require_once __DIR__ . "/../backend/includes/rencana_jadwal.php";

$judul = "Peta Destinasi";
$menu_aktif = "peta";

$sql = "SELECT d.id, d.nama, d.lokasi, d.harga_tiket, d.harga_maks, d.jam_buka, d.foto, d.latitude, d.longitude,
        c.id AS category_id, c.nama AS kategori,
        (SELECT AVG(r.rating) FROM reviews r WHERE r.destination_id = d.id) AS rata,
        (SELECT COUNT(*) FROM reviews r WHERE r.destination_id = d.id) AS jml_ulasan
        FROM destinations d
        JOIN categories c ON d.category_id = c.id
        WHERE d.latitude IS NOT NULL AND d.longitude IS NOT NULL
        ORDER BY d.nama ASC";
$res = mysqli_query($conn, $sql);
$titik = array();
$kategori_map = array();
while ($row = mysqli_fetch_assoc($res)) {
    $kat_id = (int) $row["category_id"];
    $kategori_map[$kat_id] = $row["kategori"];
    $foto_url = "";
    if (!empty($row["foto"]) && is_file(__DIR__ . "/assets/uploads/destinasi/" . $row["foto"])) {
        $foto_url = BASE_URL . "assets/uploads/destinasi/" . $row["foto"];
    }
    $titik[] = array(
        "id"       => (int) $row["id"],
        "nama"     => $row["nama"],
        "lokasi"   => $row["lokasi"],
        "kategori" => $row["kategori"],
        "kat_id"   => $kat_id,
        "harga"    => rentang_harga($row["harga_tiket"], $row["harga_maks"]),
        "jam"      => $row["jam_buka"] ?: "Jam buka belum tersedia",
        "status"   => status_buka($row["jam_buka"]),
        "skor"     => $row["jml_ulasan"] > 0 ? number_format((float) $row["rata"], 1) : "-",
        "rating"   => $row["jml_ulasan"] > 0 ? number_format((float) $row["rata"], 1) . " (" . (int) $row["jml_ulasan"] . ")" : "Belum ada ulasan",
        "foto"     => $foto_url,
        "lat"      => (float) $row["latitude"],
        "lng"      => (float) $row["longitude"],
        "url"      => BASE_URL . "destinasi/detail.php?id=" . (int) $row["id"],
    );
}

/* Sorotan dari halaman detail: peta.php?fokus=12 */
$fokus = (int) ($_GET["fokus"] ?? 0);
$fokus_nama = "";
foreach ($titik as $t) {
    if ($t["id"] === $fokus) { $fokus_nama = $t["nama"]; }
}

/* Tampilkan rute rencana sejak awal: peta.php?rute=1 */
$rute_awal = (isset($_GET["rute"]) && $_GET["rute"] !== "0");

// Ambil urutan rute rencana user jika sedang login
$rute_user = array();
$id_tersimpan = array();
$asal_tersimpan = null;
$jam_mulai_peta = array();
if (sudah_login()) {
    $uid = (int) $_SESSION["user_id"];
    $st_r = mysqli_prepare(
        $conn,
        "SELECT d.id, d.nama, d.latitude, d.longitude, d.jam_buka, d.hari_tutup, w.hari_ke, w.durasi_menit, c.nama AS kategori
         FROM wishlists w
         JOIN destinations d ON d.id = w.destination_id
         JOIN categories c ON c.id = d.category_id
         WHERE w.user_id = ? AND d.latitude IS NOT NULL AND d.longitude IS NOT NULL
         ORDER BY w.hari_ke ASC, w.urutan ASC, w.id ASC"
    );
    if ($st_r) {
        mysqli_stmt_bind_param($st_r, "i", $uid);
        mysqli_stmt_execute($st_r);
        $res_r = mysqli_stmt_get_result($st_r);
        while ($rr = mysqli_fetch_assoc($res_r)) {
            /* Durasi kunjungan dipakai panel segmen untuk menghitung jam tiba; isian
               pengguna (wishlists.durasi_menit) menggantikan rentang kategori. */
            list($durasi_min, $durasi_maks) = durasi_kunjungan_menit($rr["kategori"]);
            $durasi_khusus = ($rr["durasi_menit"] !== null) ? (int) $rr["durasi_menit"] : 0;
            if ($durasi_khusus > 0) { $durasi_min = $durasi_khusus; $durasi_maks = $durasi_khusus; }
            $rute_user[] = array(
                "id"      => (int) $rr["id"],
                "nama"    => $rr["nama"],
                "hari"    => (int) $rr["hari_ke"],
                "lat"     => (float) $rr["latitude"],
                "lng"     => (float) $rr["longitude"],
                "kategori" => $rr["kategori"],
                "jam_buka" => $rr["jam_buka"],
                "hari_tutup" => $rr["hari_tutup"],
                "durasi_min" => (int) $durasi_min,
                "durasi_maks" => (int) $durasi_maks,
            );
        }
        mysqli_stmt_close($st_r);
    }

    /* Jam mulai per hari untuk panel segmen. Peringatan jam buka tidak dihitung di sini:
       peta_peringatan.php baru menghitungnya saat panel rute dibuka, jadi halaman peta tidak
       membayar lookup rute untuk panel yang masih tersembunyi. */
    if (count($rute_user) > 0) {
        pastikan_rencana_hari($conn);
        $jam_mulai_hari = ambil_jam_mulai_hari($conn, $uid);
        /* Titik awal tersimpan dipakai panel segmen, sama dengan halaman Rencana. */
        $asal_tersimpan = ambil_asal_rencana($conn, $uid);
        foreach ($rute_user as $r_r) {
            $h_r = $r_r["hari"] > 0 ? $r_r["hari"] : 1;
            if (isset($jam_mulai_peta[$h_r])) { continue; }
            $mulai_r = jam_ke_menit($jam_mulai_hari[$h_r] ?? "08:00");
            $jam_mulai_peta[$h_r] = $mulai_r === null ? 8 * 60 : $mulai_r;
        }
    }

    $st_t = mysqli_prepare($conn, "SELECT destination_id FROM wishlists WHERE user_id = ?");
    if ($st_t) {
        mysqli_stmt_bind_param($st_t, "i", $uid);
        mysqli_stmt_execute($st_t);
        foreach (mysqli_fetch_all(mysqli_stmt_get_result($st_t), MYSQLI_ASSOC) as $b_t) {
            $id_tersimpan[] = (int) $b_t["destination_id"];
        }
        mysqli_stmt_close($st_t);
    }
}
$csrf_peta = sudah_login() ? generate_csrf_token() : "";

require_once __DIR__ . "/../backend/includes/header.php";
?>
<link rel="stylesheet" type="text/css" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<link rel="stylesheet" type="text/css" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css" />
<link rel="stylesheet" type="text/css" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css" />

<div class="peta-split">
    <aside class="peta-panel-kiri">
        <div class="peta-kontrol">
            <p class="eyebrow">Jelajah Peta</p>
            <h2>Peta Wisata Jogja</h2>
            <?php if ($fokus_nama !== "") { ?>
                <p class="peta-info-fokus">Menyorot: <strong><?php echo e($fokus_nama); ?></strong> &middot;
                    <a href="<?php echo BASE_URL; ?>peta.php">Tampilkan semua</a></p>
            <?php } ?>
            <div class="peta-lokasi-baris">
                <button type="button" class="tombol tombol-garis btn-kecil-peta" id="btnLokasiPeta">Gunakan lokasi saya</button>
            </div>
            <p class="kecil terdekat-status" id="status-lokasi-peta">Aktifkan lokasi, klik peta, atau isi koordinat untuk menandai posisi Anda.</p>
            <div class="peta-manual">
                <label for="peta-lat">Lat</label>
                <input type="text" id="peta-lat" inputmode="decimal" placeholder="-7.78289" />
                <label for="peta-lng">Lng</label>
                <input type="text" id="peta-lng" inputmode="decimal" placeholder="110.36708" />
                <button type="button" class="btn-kecil" id="btnLokasiManual">Tandai</button>
            </div>
            <p class="kecil">Tanpa GPS? Klik peta atau isi koordinat, lalu tekan Tandai.</p>
            <input type="text" id="peta-cari" placeholder="Cari nama atau lokasi..." />
            <div class="peta-filter-kat" id="peta-filter-kat">
                <button type="button" class="chip aktif" data-kat="0">Semua</button>
                <?php foreach ($kategori_map as $kid => $knama) { ?>
                    <button type="button" class="chip" data-kat="<?php echo (int) $kid; ?>"><?php echo e($knama); ?></button>
                <?php } ?>
            </div>
            <?php if (sudah_login() && count($rute_user) > 0) { ?>
                <button type="button" class="tombol tombol-garis btn-rute-peta" id="btn-toggle-rute">
                    Tampilkan Rute Rencana Saya (<?php echo count($rute_user); ?>)
                </button>
                <div class="peta-rute-alat" id="rute-alat" hidden>
                    <div class="peta-rute-asal">
                        <label for="rute-asal">Mulai dari</label>
                        <select id="rute-asal">
                            <option value="">Tanpa titik awal</option>
                            <option value="lokasi">Lokasi saya</option>
                            <option value="tugu">Tugu Yogyakarta</option>
                        </select>
                    </div>
                    <p class="kecil" id="status-rute-asal" aria-live="polite" hidden="hidden"></p>
                    <div class="peta-rute-hari" id="rute-hari" hidden></div>
                    <div class="peta-rute-aksi">
                        <a class="tombol tombol-garis btn-kecil-peta" id="rute-maps" href="https://www.google.com/maps" target="_blank" rel="noopener noreferrer">Buka di Google Maps</a>
                        <button type="button" class="tombol tombol-garis btn-kecil-peta" id="rute-gpx">Unduh GPX</button>
                        <button type="button" class="tombol tombol-garis btn-kecil-peta" id="rute-semua">Semua destinasi</button>
                    </div>
                    <ol class="peta-rute-segmen kecil" id="rute-segmen"></ol>
                </div>
                <p class="kecil" id="status-rute-peta" aria-live="polite"></p>
            <?php } ?>
            <p class="kecil" id="peta-hitung">Menampilkan <?php echo count($titik); ?> destinasi</p>
        </div>
        <div class="peta-daftar" id="peta-daftar"></div>
    </aside>

    <div class="peta-kanvas-bungkus">
        <div id="peta-jogja"></div>
    </div>
</div>

<script type="text/javascript" src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script type="text/javascript" src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js"></script>
<script type="text/javascript" src="<?php echo e(url_aset("assets/js/rute-bersama.js")); ?>"></script>
<script type="text/javascript">
//<![CDATA[
(function () {
    var data = <?php echo json_encode($titik, JSON_UNESCAPED_UNICODE); ?>;
    var ruteUser = <?php echo json_encode($rute_user, JSON_UNESCAPED_UNICODE); ?>;
    var idTersimpan = <?php echo json_encode($id_tersimpan, JSON_UNESCAPED_UNICODE); ?>;
    var login = <?php echo sudah_login() ? "true" : "false"; ?>;
    var csrfToken = <?php echo json_encode($csrf_peta, JSON_UNESCAPED_UNICODE); ?>;
    var endpointRencana = <?php echo json_encode(BASE_URL . "user/toggle_rencana.php", JSON_UNESCAPED_UNICODE); ?>;
    var endpointPeringatan = <?php echo json_encode(BASE_URL . "peta_peringatan.php", JSON_UNESCAPED_UNICODE); ?>;
    var fokusId = <?php echo (int) $fokus; ?>;
    var ruteAktif = <?php echo ($rute_awal && count($rute_user) > 0) ? "true" : "false"; ?>;
    var asalAwal = <?php echo json_encode($asal_tersimpan, JSON_UNESCAPED_UNICODE); ?>;
    var jamMulaiHari = <?php echo json_encode((object) $jam_mulai_peta, JSON_UNESCAPED_UNICODE); ?>;
    var endpointAsal = <?php echo json_encode(BASE_URL . "user/simpan_asal.php", JSON_UNESCAPED_UNICODE); ?>;

    var petaEl = document.getElementById("peta-jogja");
    if (!petaEl || typeof L === "undefined") { return; }

    var peta = L.map("peta-jogja").setView([-7.8014, 110.3648], 10);
    L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
        maxZoom: 18,
        attribution: "&copy; OpenStreetMap"
    }).addTo(peta);

    var warnaKat = ["#493126", "#493126", "#263B50", "#3F6B3A", "#C5A15A", "#79513B", "#B88962"];
    var daftarEl = document.getElementById("peta-daftar");
    var hitungEl = document.getElementById("peta-hitung");
    var inputCari = document.getElementById("peta-cari");
    var filterKat = document.getElementById("peta-filter-kat");
    var btnRute = document.getElementById("btn-toggle-rute");
    var alatRute = document.getElementById("rute-alat");
    var hariRuteEl = document.getElementById("rute-hari");
    var segmenRuteEl = document.getElementById("rute-segmen");
    var mapsRuteEl = document.getElementById("rute-maps");
    var gpxRuteEl = document.getElementById("rute-gpx");
    var semuaRuteEl = document.getElementById("rute-semua");
    var selectAsal = document.getElementById("rute-asal");
    var statusAsal = document.getElementById("status-rute-asal");

    /* Posisi pengguna: pin biru "Posisi Anda" lalu kamera peta terbang ke titik itu. */
    var btnLokasi = document.getElementById("btnLokasiPeta");
    var statusLokasi = document.getElementById("status-lokasi-peta");
    var btnManual = document.getElementById("btnLokasiManual");
    var inputLat = document.getElementById("peta-lat");
    var inputLng = document.getElementById("peta-lng");
    var markerSaya = null;

    function setStatusLokasi(html, tipe) {
        if (!statusLokasi) { return; }
        statusLokasi.className = "kecil terdekat-status" + (tipe ? " status-" + tipe : "");
        statusLokasi.innerHTML = html;
    }

    function tampilPosisi(lat, lng, sumber, terbang) {
        if (inputLat) { inputLat.value = Number(lat).toFixed(6); }
        if (inputLng) { inputLng.value = Number(lng).toFixed(6); }
        if (markerSaya) { peta.removeLayer(markerSaya); }
        var ikonSaya = L.divIcon({
            className: "pin-anda-wrap",
            html: '<div class="pin-anda"></div>',
            iconSize: [20, 20],
            iconAnchor: [10, 10]
        });
        markerSaya = L.marker([lat, lng], { icon: ikonSaya, zIndexOffset: 1000 }).addTo(peta);
        markerSaya.bindPopup('<strong>Posisi Anda</strong><br /><span class="kecil">Sumber: ' + esc(sumber) + '</span>');
        markerSaya.openPopup();
        if (terbang !== false) { peta.flyTo([lat, lng], 14, { duration: 0.8 }); }
        setStatusLokasi("Posisi Anda: <strong>" + Number(lat).toFixed(5) + ", " + Number(lng).toFixed(5) + "</strong> (" + esc(sumber) + ")", "sukses");
        ikutiPosisi(lat, lng, sumber);
    }

    /* Listener dipasang sekarang; modul geolokasi.js dimuat dengan defer sehingga
       baru tersedia setelah parsing. Cek ketersediaannya saat tombol diklik. */
    if (btnLokasi) {
        btnLokasi.addEventListener("click", function () {
            if (!window.DolanLokasi) {
                setStatusLokasi("GPS belum tersedia. Gunakan tombol 'Tandai' untuk masukkan koordinat manual, atau klik peta untuk menandai posisi.", "info");
                return;
            }
            window.DolanLokasi.cari({
                status: statusLokasi,
                tombol: btnLokasi,
                onSukses: function (lat, lng, sumber) { tampilPosisi(lat, lng, sumber); }
            });
        });
    }

    document.addEventListener("click", function (e) {
        var btn = e.target.closest ? e.target.closest("button.btn-titik-acuan") : null;
        if (!btn) { return; }
        var lat = parseFloat(btn.getAttribute("data-lat"));
        var lng = parseFloat(btn.getAttribute("data-lng"));
        if (isNaN(lat) || isNaN(lng)) { return; }
        tampilPosisi(lat, lng, btn.getAttribute("data-label") || "titik acuan");
    });

    /* Titik manual: isi koordinat atau klik peta, cocok untuk desktop tanpa GPS. */
    function angka(teks) {
        return parseFloat(String(teks).replace(",", ".").replace(/\s+/g, ""));
    }

    function pakaiManual(lat, lng, sumber, terbang) {
        if (isNaN(lat) || isNaN(lng) || lat < -90 || lat > 90 || lng < -180 || lng > 180) {
            setStatusLokasi("Koordinat tidak valid. Latitude -90 sampai 90, longitude -180 sampai 180.", "error");
            return;
        }
        tampilPosisi(lat, lng, sumber, terbang);
    }

    if (btnManual) {
        btnManual.addEventListener("click", function () {
            pakaiManual(angka(inputLat.value), angka(inputLng.value), "koordinat manual");
        });
    }

    if (inputLat && inputLng) {
        var tekanEnter = function (e) {
            if (e.key === "Enter" || e.keyCode === 13) {
                e.preventDefault();
                pakaiManual(angka(inputLat.value), angka(inputLng.value), "koordinat manual");
            }
        };
        inputLat.addEventListener("keydown", tekanEnter);
        inputLng.addEventListener("keydown", tekanEnter);
    }

    peta.on("click", function (e) {
        /* Klik peta hanya menandai titik; kamera tidak perlu terbang ke titik yang sama. */
        pakaiManual(e.latlng.lat, e.latlng.lng, "klik peta", false);
    });

    var katAktif = 0;
    var markerMap = {};
    var layerPOI = L.markerClusterGroup({ spiderfyOnMaxZoom: true, showCoverageOnHover: true, zoomToBoundsOnClick: true }).addTo(peta);
    var layerRute = L.layerGroup().addTo(peta);

    /* Pane + gaya garis rute untuk peta ini (bawaan modul). */
    var penggambar = DolanRute.siapkan(peta, "paneRute");

    function esc(s) {
        return String(s)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;");
    }

    function buatPopup(d) {
        var thumb = d.foto
            ? '<img class="poi-popup-foto" src="' + esc(d.foto) + '" alt="Foto ' + esc(d.nama) + '" width="310" height="135" />'
            : '<div class="poi-popup-foto poi-popup-inisial">' + esc(d.nama.charAt(0).toUpperCase()) + '</div>';
        var badge = d.status === "buka"
            ? '<span class="badge-buka">Buka</span>'
            : (d.status === "tutup" ? '<span class="badge-buka tutup">Tutup</span>' : "");
        var mapsUrl = "https://www.google.com/maps/dir/?api=1&destination=" + d.lat + "," + d.lng;

        var tombolRencana = "";
        if (login) {
            var sudah = idTersimpan.indexOf(d.id) !== -1;
            tombolRencana = '<button type="button" class="tombol btn-kecil-peta btn-rencana-toggle' + (sudah ? " tombol-garis" : "") + '"' +
                ' data-endpoint="' + esc(endpointRencana) + '" data-id="' + d.id + '" data-csrf="' + esc(csrfToken) + '">' +
                (sudah ? "&#10003; Tersimpan" : "+ Rencana") + "</button>";
        }

        return '<div class="poi-popup">' +
            thumb +
            '<div class="poi-popup-isi">' +
                '<div class="poi-popup-meta"><span class="label">' + esc(d.kategori) + '</span> ' + badge + '</div>' +
                '<h4>' + esc(d.nama) + '</h4>' +
                '<p class="kecil">' + esc(d.lokasi) + '</p>' +
                '<div class="poi-popup-info">' +
                    '<span class="poi-rating">&#9733; ' + esc(d.rating) + '</span>' +
                    '&middot; <strong>' + esc(d.harga) + '</strong>' +
                    '<br /><span class="kecil">' + esc(d.jam) + '</span>' +
                '</div>' +
                '<div class="poi-popup-aksi">' +
                    '<a class="tombol btn-kecil-peta" href="' + esc(d.url) + '">Lihat Detail</a>' +
                    tombolRencana +
                    '<a class="tombol tombol-garis btn-kecil-peta" href="' + esc(mapsUrl) + '" target="_blank" rel="noopener noreferrer">Rute Maps</a>' +
                '</div>' +
            '</div>' +
        '</div>';
    }

    function render(lewatiFit) {
        layerPOI.clearLayers();
        daftarEl.innerHTML = "";
        markerMap = {};
        var q = (inputCari ? inputCari.value : "").trim().toLowerCase();
        var grup = [];

        var urutanRute = {};
        if (ruteAktif) {
            grupRute().forEach(function (g) {
                g.item.forEach(function (r, idx) { urutanRute[r.id] = idx + 1; });
            });
        }

        data.forEach(function (d) {
            if (katAktif > 0 && d.kat_id !== katAktif) { return; }
            if (q && (d.nama + " " + d.lokasi).toLowerCase().indexOf(q) === -1) { return; }

            var warna = warnaKat[d.kat_id % warnaKat.length];
            var nomorRute = urutanRute[d.id] ? '<span class="poi-urut">#' + urutanRute[d.id] + '</span>' : "";
            var ikon = L.divIcon({
                className: "poi-pin-wrap",
                html: '<div class="poi-pin" style="background:' + warna + ';">' +
                      nomorRute +
                      '<span class="poi-pin-huruf">' + esc(d.nama.charAt(0).toUpperCase()) + '</span>' +
                      '<span class="poi-pin-skor">&#9733; ' + esc(d.skor) + '</span>' +
                      '</div>',
                iconSize: [44, 44],
                iconAnchor: [22, 44],
                popupAnchor: [0, -40]
            });

            var marker = L.marker([d.lat, d.lng], { icon: ikon }).addTo(layerPOI);
            marker.bindPopup(function () { return buatPopup(d); }, { maxWidth: 330, minWidth: 290 });
            markerMap[d.id] = marker;
            grup.push(marker);

            var card = document.createElement("div");
            card.className = "peta-kartu";
            card.innerHTML = '<div class="peta-kartu-atas"><span class="label">' + esc(d.kategori) + '</span><span>&#9733; ' + esc(d.skor) + '</span></div>' +
                '<h3>' + esc(d.nama) + '</h3>' +
                '<p class="kecil">' + esc(d.lokasi) + '</p>' +
                '<p class="kecil"><strong>' + esc(d.harga) + '</strong></p>';
            card.addEventListener("click", function () {
                peta.flyTo([d.lat, d.lng], 14, { duration: 0.7 });
                marker.openPopup();
            });
            daftarEl.appendChild(card);
        });

        if (hitungEl) {
            var count = layerPOI.getLayerCount();
            hitungEl.textContent = "Menampilkan " + count + " destinasi" + (count === 0 && katAktif > 0 ? " (filter tidak menemukan hasil)" : "");
        }
        if (layerPOI.getLayers().length > 0 && !lewatiFit) {
            peta.fitBounds(L.featureGroup(layerPOI.getLayers()).getBounds().pad(0.12));
        } else if (count === 0 && katAktif > 0) {
            /* Tampilkan pesan "tidak ada hasil" di daftar saat filter menghasilkan nol hasil */
            if (daftarEl) {
                daftarEl.innerHTML = '<p class="kecil text-terangguh">Destinasi dengan kategori ini tidak ditemukan.</p>';
            }
        }
    }

    var statusRute = document.getElementById("status-rute-peta");
    var permintaanRute = 0;
    var kendaliRute = null;
    var hariRute = bacaHariUrl();
    var grupHariCache = null;
    var geometriHari = {};
    var legsHari = {};
    var infoHari = {};
    var layerHari = {};
    /* Titik awal opsional; null berarti rute mulai dari destinasi pertama seperti biasa. */
    var asalRute = null;
    var nilaiAsal = "";
    var markerAsal = null;

    /* Hasil OSRM disimpan per urutan koordinat, jadi pindah hari tidak memanggil ulang. */
    var KUNCI_CACHE_RUTE = "dolan:osrm:v1";
    var cacheRute = {};
    try { cacheRute = JSON.parse(sessionStorage.getItem(KUNCI_CACHE_RUTE) || "{}") || {}; } catch (e) {}

    function jalurRute(g) {
        return titikHari(g).map(function (r) { return r.lng + "," + r.lat; }).join(";");
    }

    function simpanCacheRute(jalur, hasil) {
        cacheRute[jalur] = hasil;
        var kunci = Object.keys(cacheRute);
        if (kunci.length > 24) { delete cacheRute[kunci[0]]; }
        try { sessionStorage.setItem(KUNCI_CACHE_RUTE, JSON.stringify(cacheRute)); } catch (e) {}
    }

    /* Pilihan hari ikut di URL (?rute=1&hari=2) agar bisa dimuat ulang atau dibagikan. */
    function bacaHariUrl() {
        var cocok = /[?&]hari=(\d+)/.exec(window.location.search);
        return cocok ? Number(cocok[1]) : 0;
    }

    function simpanHariUrl() {
        try {
            var alamat = new URL(window.location.href);
            if (hariRute > 0) { alamat.searchParams.set("hari", hariRute); }
            else { alamat.searchParams.delete("hari"); }
            history.replaceState(null, "", alamat.pathname + alamat.search + alamat.hash);
        } catch (e) {}
    }

    function tampilStatusRute(teks) {
        if (statusRute) { statusRute.textContent = teks; }
    }

    function formatAngka(angka, digit) {
        return Number(angka).toFixed(digit).replace(".", ",");
    }

    /* Jam gaya data destinasi, mis. "08.17"; lewat tengah malam diberi "(besok)". */
    function jamDariMenit(menit) {
        var lebih = Math.floor(menit / 1440);
        var sisa = ((menit % 1440) + 1440) % 1440;
        var jam = Math.floor(sisa / 60);
        var mnt = sisa % 60;
        var teks = (jam < 10 ? "0" : "") + jam + "." + (mnt < 10 ? "0" : "") + mnt;
        return lebih > 0 ? teks + " (besok)" : teks;
    }

    /* Jam tiba tiap pos dari jam mulai + leg yang sudah tergambar, jadi ikut berubah
       saat titik awal diganti. Aturannya sama dengan susun_jadwal_hari() di server:
       pos berikutnya berangkat dari durasi_maks (batas atas) pos sebelumnya. */
    function waktuHari(g) {
        var waktu = jamMulaiHari[g.hari] || 480;
        var legs = legsHari[g.hari] || [];
        var geser = asalRute ? 0 : -1;
        var tiba = [];
        var kunjungan = 0;
        g.item.forEach(function (it, i) {
            var leg = legs[i + geser];
            var durasi = it.durasi_maks || 0;
            waktu += leg ? leg.menit : 0;
            tiba.push(waktu);
            kunjungan += durasi;
            waktu += durasi;
        });
        /* Selesai hari = waktu setelah kunjungan terakhir, sama dengan pulang pos terakhir;
           hari kosong berakhir di jam mulai seperti sebelumnya. */
        return { tiba: tiba, selesai: waktu, kunjungan: kunjungan };
    }

    /* Durasi ringkas gaya halaman Rencana: 240 -> "4", 210 -> "3,5". */
    function jamRingkas(menit) {
        var m = Number(menit) || 0;
        return (m % 60 === 0) ? String(m / 60) : formatAngka(m / 60, 1);
    }

    /* Rencana dikelompokkan per hari; item tanpa hari dianggap hari 1. */
    function grupRute() {
        if (grupHariCache) { return grupHariCache; }
        var perHari = {};
        ruteUser.forEach(function (r) {
            var h = r.hari > 0 ? r.hari : 1;
            if (!perHari[h]) { perHari[h] = []; }
            perHari[h].push(r);
        });
        grupHariCache = Object.keys(perHari).map(Number).sort(function (a, b) { return a - b; })
            .map(function (h) { return { hari: h, item: perHari[h] }; });
        return grupHariCache;
    }

    function grupTampil() {
        var grup = grupRute();
        if (hariRute > 0) {
            return grup.filter(function (g) { return g.hari === hariRute; });
        }
        return grup;
    }

    function warnaHari(hari) {
        return DolanRute.warna(grupRute().map(function (g) { return g.hari; }).indexOf(hari));
    }

    /* Satu layer per hari supaya hasil OSRM satu hari tidak menghapus hari lain. */
    function layerUntuk(hari) {
        if (!layerHari[hari]) {
            layerHari[hari] = L.layerGroup().addTo(layerRute);
        }
        return layerHari[hari];
    }

    /* Titik satu hari, diawali titik awal bila dipilih. */
    function titikHari(g) {
        if (!asalRute) { return g.item; }
        return [{ nama: asalRute.nama, lat: asalRute.lat, lng: asalRute.lng }].concat(g.item);
    }

    function hitungTitik(grup) {
        var titik = [];
        grup.forEach(function (g) { titik = titik.concat(titikHari(g)); });
        return titik;
    }

    function buatChipHari(hari, label) {
        var b = document.createElement("button");
        b.type = "button";
        b.className = "chip" + (hari === hariRute ? " aktif" : "");
        b.setAttribute("data-hari", hari);
        if (hari > 0) {
            var titik = document.createElement("span");
            titik.className = "peta-rute-titik";
            titik.style.background = warnaHari(hari);
            b.appendChild(titik);
        }
        b.appendChild(document.createTextNode(label));
        var jarak = document.createElement("span");
        jarak.className = "peta-rute-jarak";
        b.appendChild(jarak);
        b.addEventListener("click", function () {
            if (hari === hariRute) { return; }
            hariRute = hari;
            renderRute();
        });
        return b;
    }

    /* Jarak baru diketahui setelah OSRM menjawab atau cache terbaca. */
    function perbaruiChipJarak() {
        if (!hariRuteEl) { return; }
        Array.prototype.forEach.call(hariRuteEl.querySelectorAll("button[data-hari]"), function (b) {
            var info = infoHari[Number(b.getAttribute("data-hari"))];
            b.querySelector(".peta-rute-jarak").textContent = info
                ? " \u00b7 \u00b1" + formatAngka(info.km, 1) + " km"
                : "";
        });
    }

    function perbaruiHari() {
        if (!hariRuteEl) { return; }
        hariRuteEl.innerHTML = "";
        var grup = grupRute();
        if (grup.length < 2) {
            hariRuteEl.hidden = true;
            hariRute = 0;
            return;
        }
        hariRuteEl.hidden = false;
        var hariAda = grup.some(function (g) { return g.hari === hariRute; });
        if (hariRute !== 0 && !hariAda) { hariRute = 0; }
        hariRuteEl.appendChild(buatChipHari(0, "Semua hari"));
        grup.forEach(function (g) {
            hariRuteEl.appendChild(buatChipHari(g.hari, "Hari " + g.hari));
        });
    }

    function perbaruiSegmen() {
        if (!segmenRuteEl) { return; }
        segmenRuteEl.innerHTML = "";
        grupTampil().forEach(function (g) {
            var info = infoHari[g.hari];
            var waktu = waktuHari(g);
            var li = document.createElement("li");
            li.innerHTML = "<strong>Hari " + g.hari + "</strong> &middot; " + g.item.length + " destinasi";
            if (g.item.length > 0) { li.innerHTML += " &middot; &plusmn; " + jamRingkas(waktu.kunjungan) + " jam di lokasi"; }
            if (asalRute) { li.innerHTML += " &middot; dari " + esc(asalRute.nama); }
            if (titikHari(g).length < 2) {
                li.innerHTML += " &middot; perlu minimal dua untuk rute";
            } else if (info) {
                li.innerHTML += " &middot; &#177;" + formatAngka(info.km, 1) + " km &middot; " + info.menit + " mnt";
            }
            if (g.item.length > 0 && (info || titikHari(g).length < 2)) {
                li.innerHTML += " &middot; selesai &plusmn; " + jamDariMenit(waktu.selesai);
            }
            segmenRuteEl.appendChild(li);
            g.item.forEach(function (it) {
                (it.peringatan || []).forEach(function (teks) {
                    var lp = document.createElement("li");
                    lp.className = "peta-rute-peringatan";
                    lp.textContent = "\u26a0 " + it.nama + ": " + teks;
                    segmenRuteEl.appendChild(lp);
                });
            });
            if (hariRute > 0 && info) {
                (legsHari[g.hari] || []).forEach(function (l, idx) {
                    /* Leg ke-idx berakhir di pos ini: dengan titik awal, leg[0] menuju pos 1. */
                    var posItem = asalRute ? idx : idx + 1;
                    var ld = document.createElement("li");
                    ld.className = "peta-rute-leg";
                    ld.textContent = (waktu.tiba[posItem] !== undefined ? jamDariMenit(waktu.tiba[posItem]) + " tiba \u00b7 " : "")
                        + l.dari + " \u2192 " + l.ke + " \u00b7 " + formatAngka(l.km, 1) + " km \u00b7 " + l.menit + " mnt";
                    segmenRuteEl.appendChild(ld);
                });
            }
        });
        /* Peringatan jam buka tidak boleh hilang diam-diam saat permintaannya gagal. */
        if (peringatanGagal) {
            var ln = document.createElement("li");
            ln.className = "kecil";
            ln.textContent = "Peringatan jam buka belum bisa dimuat. Buka lagi panel rute untuk mencoba ulang.";
            segmenRuteEl.appendChild(ln);
        }
    }

    /* Google Maps hanya bisa satu perjalanan; mode "Semua hari" menunggu hari dipilih. */
    function perbaruiTautan() {
        var titik = hitungTitik(grupTampil());
        var siap = hariRute > 0 && titik.length >= 2;
        if (mapsRuteEl) {
            mapsRuteEl.textContent = hariRute > 0 ? "Buka Hari " + hariRute + " di Maps" : "Google Maps per hari";
            if (siap) {
                var asal = titik[0];
                var akhir = titik[titik.length - 1];
                var antara = titik.slice(1, -1).slice(0, 9);
                mapsRuteEl.href = "https://www.google.com/maps/dir/?api=1&travelmode=driving"
                    + "&origin=" + asal.lat + "," + asal.lng
                    + "&destination=" + akhir.lat + "," + akhir.lng
                    + (antara.length > 0
                        ? "&waypoints=" + antara.map(function (it) { return it.lat + "," + it.lng; }).join("|")
                        : "");
                mapsRuteEl.removeAttribute("aria-disabled");
                mapsRuteEl.title = titik.length > 11
                    ? "Google Maps menerima maksimal 11 titik; tautan memakai titik awal, 9 titik antara, dan tujuan akhir Hari " + hariRute + "."
                    : "Buka rute Hari " + hariRute + " di Google Maps";
            } else {
                /* Tanpa href, klik tidak membuka apa pun; label + tooltip menjelaskan alasannya. */
                mapsRuteEl.removeAttribute("href");
                mapsRuteEl.setAttribute("aria-disabled", "true");
                mapsRuteEl.title = hariRute === 0
                    ? "Rute Google Maps hanya untuk satu hari; pilih Hari 1/2/\u2026 dulu."
                    : "Hari ini baru punya satu destinasi; tambahkan minimal dua.";
            }
        }
        if (gpxRuteEl) { gpxRuteEl.disabled = titik.length < 2; }
    }

    function unduhGpx() {
        var grup = grupTampil();
        var titik = hitungTitik(grup);
        if (titik.length < 2) { return; }
        var judul = "Rencana Dolan Jogja" + (hariRute > 0 ? " - Hari " + hariRute : "");
        /* Deklarasi XML dipecah menjadi dua string: pada hosting dengan short_open_tag=On
           (mis. InfinityFree), tanda buka tag XML di luar blok PHP dibaca sebagai pembuka kode
           PHP dan memicu parse error. Teks yang dikirim ke browser tetap sama. */
        var xml = "<" + "?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
            + '<gpx version="1.1" creator="Dolan Jogja" xmlns="http://www.topografix.com/GPX/1/1">\n'
            + "  <metadata><name>" + esc(judul) + "</name></metadata>\n";
        if (asalRute) {
            xml += '  <wpt lat="' + asalRute.lat + '" lon="' + asalRute.lng + '"><name>' + esc("Mulai: " + asalRute.nama) + "</name></wpt>\n";
        }
        grup.forEach(function (g) {
            g.item.forEach(function (it) {
                xml += '  <wpt lat="' + it.lat + '" lon="' + it.lng + '"><name>' + esc(it.nama) + "</name></wpt>\n";
            });
            var garis = geometriHari[g.hari] || titikHari(g).map(function (it) { return [it.lat, it.lng]; });
            xml += "  <trk><name>" + esc("Hari " + g.hari) + "</name><trkseg>\n";
            garis.forEach(function (c) {
                xml += '    <trkpt lat="' + c[0] + '" lon="' + c[1] + '"/>\n';
            });
            xml += "  </trkseg></trk>\n";
        });
        xml += "</gpx>\n";
        var blob = new Blob([xml], { type: "application/gpx+xml" });
        var tautan = document.createElement("a");
        tautan.href = URL.createObjectURL(blob);
        tautan.download = "rencana-dolan" + (hariRute > 0 ? "-hari-" + hariRute : "") + ".gpx";
        document.body.appendChild(tautan);
        tautan.click();
        document.body.removeChild(tautan);
        setTimeout(function () { URL.revokeObjectURL(tautan.href); }, 2000);
    }

    if (gpxRuteEl) { gpxRuteEl.addEventListener("click", unduhGpx); }
    if (semuaRuteEl) {
        semuaRuteEl.addEventListener("click", function () {
            var b = null;
            Object.keys(markerMap).forEach(function (id) {
                var ll = markerMap[id].getLatLng();
                b = b ? b.extend(ll) : L.latLngBounds(ll, ll);
            });
            if (b && b.isValid()) { peta.fitBounds(b.pad(0.12), { animate: false }); }
        });
    }

    /* Peringatan jam buka dihitung server sekali, hanya setelah panel rute benar-benar dibuka. */
    var peringatanDiminta = false;
    var peringatanGagal = false;
    function muatPeringatanRute() {
        if (peringatanDiminta || ruteUser.length === 0) { return; }
        peringatanDiminta = true;
        fetch(endpointPeringatan, { credentials: "same-origin", headers: { "Accept": "application/json" } })
            .then(function (r) {
                if (!r.ok) { throw new Error("permintaan gagal"); }
                return r.json();
            })
            .then(function (j) {
                if (!j || !j.peringatan) { throw new Error("balasan kosong"); }
                peringatanGagal = false;
                ruteUser.forEach(function (it) {
                    var teks = j.peringatan[String(it.id)];
                    if (teks && teks.length > 0) { it.peringatan = teks; }
                });
                perbaruiSegmen();
            })
            .catch(function () {
                /* Dicoba lagi saat panel dibuka berikutnya; pengguna diberi tahu lewat catatan di panel. */
                peringatanDiminta = false;
                peringatanGagal = true;
                perbaruiSegmen();
            });
    }

    /* Rute mengikuti jalan lewat OSRM (OpenStreetMap), dipisah per hari. */
    function renderRute() {
        var nomor = ++permintaanRute;
        if (kendaliRute && kendaliRute.abort) { kendaliRute.abort(); }
        kendaliRute = null;
        layerRute.clearLayers();
        layerHari = {};
        geometriHari = {};
        legsHari = {};
        infoHari = {};
        if (segmenRuteEl) { segmenRuteEl.innerHTML = ""; }

        if (!ruteAktif || ruteUser.length < 2) {
            tampilStatusRute("");
            if (alatRute) { alatRute.hidden = true; }
            render();
            return;
        }

        if (alatRute) { alatRute.hidden = false; }
        muatPeringatanRute();
        perbaruiHari();
        simpanHariUrl();
        render(true);

        var grup = grupTampil();
        var perluRute = 0;
        /* Garis lurus selalu digambar lebih dulu sebagai cadangan bila layanan rute gagal. */
        grup.forEach(function (g) {
            var titik = titikHari(g);
            if (titik.length < 2) { return; }
            penggambar.gambarLurus(titik.map(function (it) { return [it.lat, it.lng]; }), warnaHari(g.hari), layerUntuk(g.hari));
            perluRute++;
        });

        var semuaTitik = hitungTitik(grup);
        if (semuaTitik.length >= 2) {
            /* Tanpa animasi: rute langsung pas di layar, juga saat tab tidak fokus. */
            peta.fitBounds(L.latLngBounds(semuaTitik).pad(hariRute > 0 ? 0.2 : 0.12), { animate: false });
        }
        perbaruiTautan();
        perbaruiSegmen();

        if (perluRute === 0) {
            tampilStatusRute(hariRute > 0
                ? "Hari ini baru punya satu destinasi; tambahkan minimal dua untuk melihat rute."
                : "Tiap hari baru punya satu destinasi; tambahkan minimal dua dalam satu hari untuk melihat rute.");
            return;
        }

        /* Hari yang sudah ada di cache digambar sinkron, jadi status ini langsung tertimpa. */
        tampilStatusRute("Memuat rute jalan...");
        var kendali = (typeof AbortController !== "undefined") ? new AbortController() : null;
        kendaliRute = kendali;
        var batas = setTimeout(function () { if (kendali) { kendali.abort(); } }, 8000);
        var selesai = 0;
        var gagal = 0;

        function satuSelesai() {
            selesai++;
            if (selesai < perluRute) { return; }
            clearTimeout(batas);
            perbaruiSegmen();
            perbaruiChipJarak();
            perbaruiTautan();
            if (gagal === 0) {
                var km = 0;
                var menit = 0;
                grupTampil().forEach(function (g) {
                    if (infoHari[g.hari]) {
                        km += infoHari[g.hari].km;
                        menit += infoHari[g.hari].menit;
                    }
                });
                tampilStatusRute("Rute jalan: \u00b1" + formatAngka(km, 1) + " km, sekitar " + Math.round(menit)
                    + " menit berkendara (data OSRM/OpenStreetMap).");
            } else if (gagal === perluRute) {
                tampilStatusRute("Rute jalan tidak tersedia; ditampilkan garis lurus antar titik.");
            } else {
                tampilStatusRute("Sebagian rute jalan tidak tersedia; bagian itu ditampilkan sebagai garis lurus.");
            }
        }

        /* Satu bentuk data untuk hasil cache maupun jawaban OSRM. */
        function terapkanRute(g, hasil) {
            penggambar.gambarJalan(hasil.garis, warnaHari(g.hari), layerUntuk(g.hari));
            geometriHari[g.hari] = hasil.garis;
            infoHari[g.hari] = { km: hasil.km, menit: hasil.menit };
            var titik = titikHari(g);
            legsHari[g.hari] = hasil.legs.map(function (l, i) {
                return {
                    dari: titik[i] ? titik[i].nama : "",
                    ke: titik[i + 1] ? titik[i + 1].nama : "",
                    km: l.km,
                    menit: l.menit
                };
            });
        }

        grup.forEach(function (g) {
            if (titikHari(g).length < 2) { return; }
            var jalur = jalurRute(g);
            var tersimpan = cacheRute[jalur];
            if (tersimpan && tersimpan.garis && tersimpan.legs) {
                terapkanRute(g, tersimpan);
                satuSelesai();
                return;
            }
            DolanRute.ambilRute(jalur, kendali ? kendali.signal : null).then(function (hasil) {
                if (nomor !== permintaanRute) { return; }
                simpanCacheRute(jalur, hasil);
                terapkanRute(g, hasil);
                satuSelesai();
            }).catch(function () {
                if (nomor !== permintaanRute) { return; }
                gagal++;
                satuSelesai();
            });
        });
    }

    if (inputCari) { inputCari.addEventListener("input", render); }
    if (filterKat) {
        filterKat.addEventListener("click", function (e) {
            var btn = e.target.closest ? e.target.closest("button[data-kat]") : null;
            if (!btn) { return; }
            katAktif = parseInt(btn.getAttribute("data-kat"), 10) || 0;
            Array.prototype.forEach.call(filterKat.querySelectorAll("button"), function (b) { b.classList.remove("aktif"); });
            btn.classList.add("aktif");
            render();
        });

        /* Keyboard accessibility: Enter/Space activates filter chips */
        Array.prototype.forEach.call(filterKat.querySelectorAll("button"), function (b) {
            b.setAttribute("role", "button");
            b.setAttribute("tabindex", "0");
            b.addEventListener("keydown", function (e) {
                if (e.key === "Enter" || e.key === " ") {
                    e.preventDefault();
                    var existing = filterKat.querySelector("button.aktif");
                    if (existing && existing !== b) { existing.classList.remove("aktif"); }
                    b.classList.toggle("aktif", !b.classList.contains("aktif"));
                    render();
                }
            });
        });
    }

    function perbaruiTombolRute() {
        if (!btnRute) { return; }
        btnRute.classList.toggle("tombol-garis", !ruteAktif);
        btnRute.textContent = ruteAktif
            ? "Sembunyikan Rute Rencana"
            : "Tampilkan Rute Rencana Saya (" + ruteUser.length + ")";
    }

    if (btnRute) {
        btnRute.addEventListener("click", function () {
            ruteAktif = !ruteAktif;
            perbaruiTombolRute();
            if (ruteAktif) { pakaiAsalTersimpan(); }
            renderRute();
        });
    }

    /* Titik awal opsional: lokasi saya, sebuah destinasi, atau Tugu Yogyakarta. */
    function setStatusAsal(html, tipe) {
        if (!statusAsal) { return; }
        statusAsal.hidden = html === "";
        statusAsal.className = "kecil" + (tipe ? " status-" + tipe : "");
        statusAsal.innerHTML = html;
    }

    function perbaruiMarkerAsal() {
        if (markerAsal) { peta.removeLayer(markerAsal); markerAsal = null; }
        if (!asalRute) { return; }
        var ikon = L.divIcon({
            className: "peta-asal-wrap",
            html: '<div class="peta-asal-pin">Mulai</div>',
            iconSize: [52, 22],
            iconAnchor: [26, 11]
        });
        markerAsal = L.marker([asalRute.lat, asalRute.lng], { icon: ikon, zIndexOffset: 900 }).addTo(peta);
        markerAsal.bindPopup("<strong>Titik awal</strong><br />" + esc(asalRute.nama));
    }

    function pakaiAsal(asal, nilai, simpan) {
        asalRute = asal;
        nilaiAsal = nilai || "";
        if (selectAsal) { selectAsal.value = nilaiAsal; }
        perbaruiMarkerAsal();
        setStatusAsal(asal ? "Titik awal: <strong>" + esc(asal.nama) + "</strong>." : "", asal ? "sukses" : "");
        if (simpan) { simpanAsalKeRencana(nilaiAsal, asal); }
        renderRute();
    }

    /* Simpan titik awal ke rencana agar halaman Rencana memakai jarak dan jam yang sama. */
    function simpanAsalKeRencana(nilai, asal) {
        if (!login || !endpointAsal) { return; }
        var isi = new FormData();
        isi.append("csrf_token", csrfToken);
        isi.append("asal", nilai);
        if (nilai === "lokasi" || nilai === "manual") {
            isi.append("asal_lat", asal ? asal.lat : "");
            isi.append("asal_lng", asal ? asal.lng : "");
            isi.append("asal_nama", asal ? asal.nama : "");
        }
        var teksAsal = asal ? "Titik awal: <strong>" + esc(asal.nama) + "</strong>." : "Titik awal dihapus.";
        fetch(endpointAsal, { method: "POST", body: isi, credentials: "same-origin" })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j || !j.ok) { throw new Error("gagal"); }
                setStatusAsal(teksAsal + " Tersimpan di rencana.", asal ? "sukses" : "info");
            })
            .catch(function () {
                setStatusAsal(teksAsal + " Hanya untuk sesi ini; gagal menyimpan ke rencana.", "error");
            });
    }

    /* Titik awal yang berasal dari "Lokasi saya" ikut pindah saat posisi diperbarui,
       supaya pin Mulai tidak tertinggal dari pin Posisi Anda. */
    function ikutiPosisi(lat, lng, sumber) {
        if (nilaiAsal !== "lokasi" || !asalRute) { return; }
        if (asalRute.lat === lat && asalRute.lng === lng) { return; }
        pakaiAsal({ nama: "Lokasi saya", lat: lat, lng: lng }, "lokasi");
        setStatusAsal("Titik awal: lokasi saya (" + esc(sumber) + ").", "sukses");
    }

    if (selectAsal) {
        var grupDest = document.createElement("optgroup");
        grupDest.label = "Destinasi";
        data.forEach(function (d) {
            var opsi = document.createElement("option");
            opsi.value = "dest:" + d.id;
            opsi.textContent = d.nama;
            grupDest.appendChild(opsi);
        });
        if (grupDest.children.length > 0) { selectAsal.appendChild(grupDest); }

        selectAsal.addEventListener("change", function () {
            var nilai = selectAsal.value;
            if (nilai === "") { pakaiAsal(null, "", true); return; }
            if (nilai === "tugu") {
                var pusat = (window.DolanLokasi && window.DolanLokasi.pusat) || { nama: "Tugu Yogyakarta", lat: -7.782889, lng: 110.367083 };
                pakaiAsal({ nama: pusat.nama, lat: pusat.lat, lng: pusat.lng }, "tugu", true);
                return;
            }
            if (nilai === "lokasi") {
                if (!window.DolanLokasi) {
                    selectAsal.value = nilaiAsal;
                    setStatusAsal("Modul lokasi belum siap. Muat ulang halaman lalu coba lagi.", "error");
                    return;
                }
                setStatusAsal("Mendeteksi lokasi untuk titik awal...", "info");
                window.DolanLokasi.cari({
                    status: statusAsal,
                    onSukses: function (lat, lng, sumber) {
                        /* Titik awal dulu, lalu pin posisi dan isian koordinat diisi lewat tampilPosisi(). */
                        pakaiAsal({ nama: "Lokasi saya", lat: lat, lng: lng }, "lokasi", true);
                        tampilPosisi(lat, lng, sumber, false);
                        setStatusAsal("Titik awal: lokasi saya (" + esc(sumber) + ").", "sukses");
                    },
                    onGagal: function () { selectAsal.value = nilaiAsal; }
                });
                return;
            }
            for (var i = 0; i < data.length; i++) {
                if ("dest:" + data[i].id === nilai) {
                    pakaiAsal({ nama: data[i].nama, lat: data[i].lat, lng: data[i].lng }, nilai, true);
                    return;
                }
            }
        });

        /* Tombol acuan dari modul lokasi juga dipakai sebagai titik awal. */
        if (statusAsal) {
            statusAsal.addEventListener("click", function (e) {
                var btn = e.target.closest ? e.target.closest("button.btn-titik-acuan") : null;
                if (!btn) { return; }
                var lat = parseFloat(btn.getAttribute("data-lat"));
                var lng = parseFloat(btn.getAttribute("data-lng"));
                if (isNaN(lat) || isNaN(lng)) { return; }
                pakaiAsal({ nama: btn.getAttribute("data-label") || "Titik acuan", lat: lat, lng: lng }, "manual", true);
            });
        }
    }

    /* Titik awal tersimpan dari halaman Rencana dipakai sebagai awal rute di peta.
       Pilihan "manual" (klik peta/titik acuan) tidak ada di daftar, jadi opsinya ditambah. */
    function pakaiAsalTersimpan() {
        if (!selectAsal || !asalAwal || nilaiAsal) { return; }
        var kunciAwal = asalAwal.kunci || "manual";
        if (kunciAwal === "manual") {
            var opsiManual = document.createElement("option");
            opsiManual.value = "manual";
            opsiManual.textContent = "Titik peta: " + asalAwal.nama;
            selectAsal.appendChild(opsiManual);
        }
        asalRute = asalAwal;
        nilaiAsal = kunciAwal;
        selectAsal.value = kunciAwal;
        perbaruiMarkerAsal();
        setStatusAsal("Titik awal: <strong>" + esc(asalAwal.nama) + "</strong> (dari rencana).", "sukses");
    }

    /* Sinkronkan penanda "+ Rencana" di popup setelah tombolnya diklik (main.js mengirim event). */
    document.addEventListener("dolan:rencana", function (e) {
        var info = e.detail || {};
        if (!info.id) { return; }
        var pos = idTersimpan.indexOf(info.id);
        if (info.saved && pos === -1) { idTersimpan.push(info.id); }
        if (!info.saved && pos !== -1) { idTersimpan.splice(pos, 1); }
    });

    if (ruteAktif) {
        perbaruiTombolRute();
        pakaiAsalTersimpan();
        renderRute();
    } else {
        render();
    }

    /* Sorot satu destinasi saat datang dari halaman detail. */
    if (fokusId > 0) {
        var fokusData = null;
        for (var i = 0; i < data.length; i++) {
            if (data[i].id === fokusId) { fokusData = data[i]; }
        }
        if (fokusData && markerMap[fokusId]) {
            peta.setView([fokusData.lat, fokusData.lng], 15);
            markerMap[fokusId].openPopup();
        }
    }
})();
//]]>
</script>
<?php require_once __DIR__ . "/../backend/includes/footer.php"; ?>
