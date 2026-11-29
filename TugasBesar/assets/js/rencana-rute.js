/* Peta rute baca-saja untuk halaman Rencana yang dibagikan (rencana_publik.php).
   Data: array hari [{ hari: 1, item: [{ nama, lat, lng }] }]. */
(function () {
    var PALET = ["#C5A15A", "#2F7F6F", "#7A4E9E", "#C46A2B", "#3D6EA8"];

    function esc(s) {
        return String(s)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;");
    }

    window.gambarRutePublik = function (idPeta, idLegenda, idCatatan, hari) {
        var el = document.getElementById(idPeta);
        if (!el || typeof L === "undefined" || !hari || !hari.length) { return; }

        var peta = L.map(el, { scrollWheelZoom: false }).setView([-7.8014, 110.3648], 10);
        L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
            maxZoom: 18,
            attribution: "&copy; OpenStreetMap"
        }).addTo(peta);
        /* Garis di atas pin, sama seperti peta utama. */
        peta.createPane("paneRutePublik");
        peta.getPane("paneRutePublik").style.zIndex = 640;

        var batas = null;
        var catatanEl = document.getElementById(idCatatan);

        function perluas(lat, lng) {
            var ll = L.latLng(lat, lng);
            batas = batas ? batas.extend(ll) : L.latLngBounds(ll, ll);
        }

        function gambarJalan(garis, warna, lapis) {
            lapis.clearLayers();
            L.polyline(garis, { pane: "paneRutePublik", color: "#3F2D1B", weight: 5, opacity: 0.45 }).addTo(lapis);
            L.polyline(garis, { pane: "paneRutePublik", color: warna, weight: 3, opacity: 0.95 }).addTo(lapis);
        }

        function tampilCatatan() {
            if (!catatanEl) { return; }
            catatanEl.hidden = false;
            catatanEl.textContent = "Sebagian garis tampil lurus karena layanan rute jalan tidak tersedia.";
        }

        function ambilJalur(g, warna, lapis) {
            var jalur = g.item.map(function (t) { return t.lng + "," + t.lat; }).join(";");
            var url = "https://router.project-osrm.org/route/v1/driving/" + jalur + "?overview=full&geometries=geojson";
            var kendali = typeof AbortController !== "undefined" ? new AbortController() : null;
            var batasWaktu = setTimeout(function () { if (kendali) { kendali.abort(); } }, 8000);
            fetch(url, kendali ? { signal: kendali.signal } : {}).then(function (r) {
                if (!r.ok) { throw new Error("HTTP " + r.status); }
                return r.json();
            }).then(function (j) {
                clearTimeout(batasWaktu);
                if (!j || !j.routes || !j.routes.length || !j.routes[0].geometry) { throw new Error("rute kosong"); }
                gambarJalan(j.routes[0].geometry.coordinates.map(function (c) { return [c[1], c[0]]; }), warna, lapis);
            }).catch(function () {
                clearTimeout(batasWaktu);
                tampilCatatan();
            });
        }

        hari.forEach(function (g, urutan) {
            var warna = PALET[urutan % PALET.length];
            var lapis = L.layerGroup().addTo(peta);
            var titik = g.item.map(function (t) { return [t.lat, t.lng]; });
            titik.forEach(function (t) { perluas(t[0], t[1]); });

            if (titik.length >= 2) {
                /* Garis putus-putus tampil dulu, lalu diganti garis jalan bila OSRM menjawab. */
                L.polyline(titik, { pane: "paneRutePublik", color: warna, weight: 3, dashArray: "8, 8", opacity: 0.9 }).addTo(lapis);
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
                titikWarna.style.background = PALET[urutan % PALET.length];
                chip.appendChild(titikWarna);
                chip.appendChild(document.createTextNode("Hari " + g.hari + " \u00b7 " + g.item.length + " destinasi"));
                legenda.appendChild(chip);
            });
        }

        if (batas && batas.isValid()) { peta.fitBounds(batas.pad(0.15), { animate: false }); }
    };
})();
