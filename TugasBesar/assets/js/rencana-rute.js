/* Peta rute baca-saja untuk halaman Rencana yang dibagikan (rencana_publik.php).
   Gambar garis, pane, palet, dan permintaan OSRM memakai assets/js/rute-bersama.js.
   Data: array hari [{ hari: 1, item: [{ nama, lat, lng }] }]. */
(function () {
    function esc(s) {
        return String(s)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;");
    }

    window.gambarRutePublik = function (idPeta, idLegenda, idCatatan, hari) {
        var el = document.getElementById(idPeta);
        if (!el || typeof L === "undefined" || typeof DolanRute === "undefined" || !hari || !hari.length) { return; }

        var peta = L.map(el, { scrollWheelZoom: false }).setView([-7.8014, 110.3648], 10);
        L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
            maxZoom: 18,
            attribution: "&copy; OpenStreetMap"
        }).addTo(peta);
        var penggambar = DolanRute.siapkan(peta, "paneRutePublik", { weight: 3, casingWeight: 5, casingOpacity: 0.45 });

        var batas = null;
        var catatanEl = document.getElementById(idCatatan);

        function perluas(lat, lng) {
            var ll = L.latLng(lat, lng);
            batas = batas ? batas.extend(ll) : L.latLngBounds(ll, ll);
        }

        function tampilCatatan() {
            if (!catatanEl) { return; }
            catatanEl.hidden = false;
            catatanEl.textContent = "Sebagian garis tampil lurus karena layanan rute jalan tidak tersedia.";
        }

        function ambilJalur(g, warna, lapis) {
            var jalur = g.item.map(function (t) { return t.lng + "," + t.lat; }).join(";");
            var kendali = typeof AbortController !== "undefined" ? new AbortController() : null;
            var batasWaktu = setTimeout(function () { if (kendali) { kendali.abort(); } }, 8000);
            DolanRute.ambilRute(jalur, kendali ? kendali.signal : null).then(function (hasil) {
                clearTimeout(batasWaktu);
                penggambar.gambarJalan(hasil.garis, warna, lapis);
            }).catch(function () {
                clearTimeout(batasWaktu);
                tampilCatatan();
            });
        }

        hari.forEach(function (g, urutan) {
            var warna = DolanRute.warna(urutan);
            var lapis = L.layerGroup().addTo(peta);
            var titik = g.item.map(function (t) { return [t.lat, t.lng]; });
            titik.forEach(function (t) { perluas(t[0], t[1]); });

            if (titik.length >= 2) {
                /* Garis putus-putus tampil dulu, lalu diganti garis jalan bila OSRM menjawab. */
                penggambar.gambarLurus(titik, warna, lapis);
                ambilJalur(g, warna, lapis);
            }

            g.item.forEach(function (t, i) {
                var ikon = L.divIcon({
                    className: "rencana-peta-pin",
                    html: '<span style="background:' + warna + ';">' + (i + 1) + "</span>",
                    iconSize: [22, 22],
                    iconAnchor: [11, 11],
                    popupAnchor: [0, -12]
                });
                L.marker([t.lat, t.lng], { icon: ikon }).addTo(peta)
                    .bindPopup("<strong>" + esc(t.nama) + "</strong><br />Hari " + g.hari + " &middot; pos " + (i + 1));
            });
        });

        var legenda = document.getElementById(idLegenda);
        if (legenda) {
            legenda.innerHTML = "";
            hari.forEach(function (g, urutan) {
                var chip = document.createElement("span");
                chip.className = "rencana-peta-chip";
                var titikWarna = document.createElement("span");
                titikWarna.className = "rencana-peta-titik";
                titikWarna.style.background = DolanRute.warna(urutan);
                chip.appendChild(titikWarna);
                chip.appendChild(document.createTextNode("Hari " + g.hari + " \u00b7 " + g.item.length + " destinasi"));
                legenda.appendChild(chip);
            });
        }

        if (batas && batas.isValid()) { peta.fitBounds(batas.pad(0.15), { animate: false }); }
    };
})();
