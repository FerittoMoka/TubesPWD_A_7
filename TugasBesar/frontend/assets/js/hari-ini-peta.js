/* Peta hari aktif untuk Mode Perjalanan (rencana_hari_ini.php).
   Garis, pane, dan permintaan OSRM memakai assets/js/rute-bersama.js.
   Data: array pos hari [{ pos, nama, lat, lng }]. */
(function () {
    var PANE = "paneHariIni";
    var peta = null;
    var penggambar = null;
    var lapis = null;
    var titikHari = [];
    var posisiSaya = null;
    var markerSaya = null;

    function esc(s) {
        return String(s)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;");
    }

    function setStatus(el, html, tipe) {
        if (!el) { return; }
        el.hidden = html === "";
        el.className = "kecil" + (tipe ? " status-" + tipe : "");
        el.innerHTML = html;
    }

    /* Pos yang disorot "berikutnya" oleh daftar di halaman ini. */
    function titikBerikut() {
        var el = document.querySelector(".hari-ini-pos.berikutnya");
        if (!el) { return null; }
        var pos = parseInt(el.getAttribute("data-pos"), 10);
        for (var i = 0; i < titikHari.length; i++) {
            if (titikHari[i].pos === pos) { return titikHari[i]; }
        }
        return null;
    }

    function perbaruiNavigasi() {
        var navEl = document.getElementById("hari-ini-navigasi");
        if (!navEl) { return; }
        var tujuan = titikBerikut();
        if (!tujuan) {
            navEl.textContent = "Tidak ada destinasi berikutnya";
            navEl.removeAttribute("href");
            navEl.setAttribute("aria-disabled", "true");
            return;
        }
        navEl.textContent = "Navigasi ke " + tujuan.nama;
        navEl.setAttribute("href", "https://www.google.com/maps/dir/?api=1&travelmode=driving"
            + (posisiSaya ? "&origin=" + posisiSaya.lat + "," + posisiSaya.lng : "")
            + "&destination=" + tujuan.lat + "," + tujuan.lng);
        navEl.removeAttribute("aria-disabled");
    }

    function gambarRute() {
        if (!penggambar || titikHari.length < 2) { return; }
        var warna = DolanRute.warna(0);
        var koordinat = titikHari.map(function (t) { return [t.lat, t.lng]; });
        /* Garis lurus tampil dulu, lalu diganti garis jalan bila OSRM menjawab. */
        penggambar.gambarLurus(koordinat, warna, lapis);

        var jalur = titikHari.map(function (t) { return t.lng + "," + t.lat; }).join(";");
        var kendali = typeof AbortController !== "undefined" ? new AbortController() : null;
        var batasWaktu = setTimeout(function () { if (kendali) { kendali.abort(); } }, 8000);
        DolanRute.ambilRute(jalur, kendali ? kendali.signal : null).then(function (hasil) {
            clearTimeout(batasWaktu);
            penggambar.gambarJalan(hasil.garis, warna, lapis);
        }).catch(function () {
            clearTimeout(batasWaktu);
            setStatus(document.getElementById("status-hari-ini-peta"),
                "Rute jalan tidak tersedia; garis putus-putus dipakai sebagai perkiraan.", "peringatan");
        });
    }

    window.gambarHariIniPeta = function (idPeta, dataTitik) {
        var el = document.getElementById(idPeta);
        if (!el || typeof L === "undefined" || typeof DolanRute === "undefined" || !dataTitik || !dataTitik.length) { return; }

        titikHari = dataTitik;
        var statusEl = document.getElementById("status-hari-ini-peta");
        var tombolLokasi = document.getElementById("hari-ini-lokasi");
        var warna = DolanRute.warna(0);

        peta = L.map(el, { scrollWheelZoom: false }).setView([titikHari[0].lat, titikHari[0].lng], 13);
        L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
            maxZoom: 18,
            attribution: "&copy; OpenStreetMap"
        }).addTo(peta);
        penggambar = DolanRute.siapkan(peta, PANE, { weight: 4, casingWeight: 7, casingOpacity: 0.5 });
        lapis = L.layerGroup().addTo(peta);

        var batas = null;
        titikHari.forEach(function (t) {
            var ll = L.latLng(t.lat, t.lng);
            batas = batas ? batas.extend(ll) : L.latLngBounds(ll, ll);
            var ikon = L.divIcon({
                className: "rencana-peta-pin",
                html: '<span style="background:' + warna + ';">' + t.pos + "</span>",
                iconSize: [22, 22],
                iconAnchor: [11, 11],
                popupAnchor: [0, -12]
            });
            var penanda = L.marker([t.lat, t.lng], {
                icon: ikon,
                title: t.nama,
                alt: "Pos " + t.pos + ": " + t.nama
            }).addTo(peta);
            penanda.bindPopup("<strong>" + esc(t.nama) + "</strong><br />Posisi " + t.pos + " hari ini");
            /* divIcon tidak punya teks alternatif, jadi beri nama untuk pembaca layar. */
            if (penanda.getElement()) {
                penanda.getElement().setAttribute("aria-label", "Pos " + t.pos + ": " + t.nama);
            }
        });
        if (batas && batas.isValid()) { peta.fitBounds(batas.pad(0.25), { animate: false }); }

        gambarRute();
        perbaruiNavigasi();

        /* Posisi saya: titik biru di peta sekaligus titik asal tombol navigasi. */
        function tampilPosisi(lat, lng, sumber) {
            posisiSaya = { lat: lat, lng: lng };
            if (markerSaya) { peta.removeLayer(markerSaya); }
            var ikon = L.divIcon({
                className: "pin-anda-wrap",
                html: '<div class="pin-anda"></div>',
                iconSize: [20, 20],
                iconAnchor: [10, 10]
            });
            markerSaya = L.marker([lat, lng], { icon: ikon, zIndexOffset: 1000 }).addTo(peta);
            markerSaya.bindPopup('<strong>Posisi Anda</strong><br /><span class="kecil">Sumber: ' + esc(sumber) + "</span>");
            setStatus(statusEl, "Posisi Anda: <strong>" + Number(lat).toFixed(5) + ", " + Number(lng).toFixed(5)
                + "</strong> (" + esc(sumber) + ")", "sukses");
            peta.setView([lat, lng], 14);
            perbaruiNavigasi();
        }

        if (tombolLokasi) {
            tombolLokasi.addEventListener("click", function () {
                if (!window.DolanLokasi) {
                    setStatus(statusEl, "Modul lokasi belum siap. Muat ulang halaman lalu coba lagi.", "error");
                    return;
                }
                /* Status bisa saja masih hidden; pesan modul lokasi harus terlihat. */
                if (statusEl) { statusEl.hidden = false; }
                window.DolanLokasi.cari({
                    status: statusEl,
                    tombol: tombolLokasi,
                    onSukses: tampilPosisi
                });
            });
        }

        /* Tombol acuan dari modul lokasi juga dipakai sebagai posisi saya. */
        if (statusEl) {
            statusEl.addEventListener("click", function (e) {
                var btn = e.target.closest ? e.target.closest("button.btn-titik-acuan") : null;
                if (!btn) { return; }
                var lat = parseFloat(btn.getAttribute("data-lat"));
                var lng = parseFloat(btn.getAttribute("data-lng"));
                if (isNaN(lat) || isNaN(lng)) { return; }
                tampilPosisi(lat, lng, btn.getAttribute("data-label") || "titik acuan");
            });
        }
    };

    /* Dipanggil ulang oleh daftar saat tanda "sudah sampai" berubah. */
    window.perbaruiNavigasiHariIni = perbaruiNavigasi;
})();
