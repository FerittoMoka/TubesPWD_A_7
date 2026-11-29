/* Logika gambar rute bersama untuk peta.php dan halaman Rencana publik.
   Pemanggil menentukan nama pane dan ketebalan garis bila tampilannya berbeda. */
(function () {
    var PALET = ["#C5A15A", "#2F7F6F", "#7A4E9E", "#C46A2B", "#3D6EA8"];
    var CASING = "#3F2D1B";

    function siapkanPane(peta, nama) {
        peta.createPane(nama);
        peta.getPane(nama).style.zIndex = 640;
        return nama;
    }

    /* Garis cadangan sebelum rute jalan datang (atau saat layanan rute gagal). */
    function gambarLurus(titik, warna, lapis, opsi) {
        var o = opsi || {};
        L.polyline(titik, {
            pane: o.pane,
            color: warna,
            weight: o.weight || 4,
            dashArray: "8, 8",
            opacity: 0.9
        }).addTo(lapis);
    }

    function gambarJalan(garis, warna, lapis, opsi) {
        var o = opsi || {};
        lapis.clearLayers();
        /* Tepi gelap di bawah garis berwarna agar rute tidak menyatu dengan garis peta dan pin. */
        L.polyline(garis, {
            pane: o.pane,
            color: CASING,
            weight: o.casingWeight || 7,
            opacity: o.casingOpacity || 0.5
        }).addTo(lapis);
        L.polyline(garis, {
            pane: o.pane,
            color: warna,
            weight: o.weight || 4,
            opacity: 0.95
        }).addTo(lapis);
    }

    function urlRute(jalur) {
        return "https://router.project-osrm.org/route/v1/driving/" + jalur
            + "?overview=full&geometries=geojson";
    }

    /* Satu bentuk hasil untuk peta maupun cache: { garis, km, menit, legs: [{km, menit}] }.
       Pembatalan dan batas waktu tetap diatur pemanggil lewat signal. */
    function ambilRute(jalur, signal) {
        return fetch(urlRute(jalur), signal ? { signal: signal } : {}).then(function (r) {
            if (!r.ok) { throw new Error("HTTP " + r.status); }
            return r.json();
        }).then(function (j) {
            if (!j || !j.routes || !j.routes.length || !j.routes[0].geometry) {
                throw new Error("rute kosong");
            }
            var rute = j.routes[0];
            return {
                garis: rute.geometry.coordinates.map(function (c) { return [c[1], c[0]]; }),
                km: rute.distance / 1000,
                menit: Math.max(1, Math.round(rute.duration / 60)),
                legs: (rute.legs || []).map(function (l) {
                    return { km: l.distance / 1000, menit: Math.max(1, Math.round(l.duration / 60)) };
                })
            };
        });
    }

    window.DolanRute = {
        warna: function (urutan) { return PALET[(urutan < 0 ? 0 : urutan) % PALET.length]; },
        siapkanPane: siapkanPane,
        gambarLurus: gambarLurus,
        gambarJalan: gambarJalan,
        ambilRute: ambilRute
    };
})();
