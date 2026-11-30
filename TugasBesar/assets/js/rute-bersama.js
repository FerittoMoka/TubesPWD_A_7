/* Logika gambar rute bersama untuk peta.php dan halaman Rencana publik.
   Pemanggil menyiapkan pane + gaya garis sekali lewat DolanRute.siapkan(). */
(function () {
    var PALET = ["#C5A15A", "#2F7F6F", "#7A4E9E", "#C46A2B", "#3D6EA8"];
    var CASING = "#3F2D1B";

    /* Siapkan pane dan gaya garis untuk satu peta.
       Bawaan: bingkai 7 px @0,5 dan garis 4 px; halaman yang tampilannya lebih tipis
       mengirim sendiri weight/casingWeight/casingOpacity. */
    function siapkan(peta, nama, gaya) {
        var g = gaya || {};
        var weight = g.weight || 4;
        var casingWeight = g.casingWeight || 7;
        var casingOpacity = g.casingOpacity || 0.5;

        /* Pane sendiri di atas markerPane (600) agar garis rute tidak tertutup pin. */
        peta.createPane(nama);
        peta.getPane(nama).style.zIndex = 640;

        /* Garis cadangan sebelum rute jalan datang (atau saat layanan rute gagal). */
        function gambarLurus(titik, warna, lapis) {
            L.polyline(titik, {
                pane: nama,
                color: warna,
                weight: weight,
                dashArray: "8, 8",
                opacity: 0.9
            }).addTo(lapis);
        }

        /* Tepi gelap di bawah garis berwarna agar rute tidak menyatu dengan garis peta dan pin. */
        function gambarJalan(garis, warna, lapis) {
            lapis.clearLayers();
            L.polyline(garis, {
                pane: nama,
                color: CASING,
                weight: casingWeight,
                opacity: casingOpacity
            }).addTo(lapis);
            L.polyline(garis, {
                pane: nama,
                color: warna,
                weight: weight,
                opacity: 0.95
            }).addTo(lapis);
        }

        return { gambarLurus: gambarLurus, gambarJalan: gambarJalan };
    }

    /* Satu bentuk hasil untuk peta maupun cache: { garis, km, menit, legs: [{km, menit}] }.
       Pembatalan dan batas waktu tetap diatur pemanggil lewat signal. */
    function ambilRute(jalur, signal) {
        var url = "https://router.project-osrm.org/route/v1/driving/" + jalur
            + "?overview=full&geometries=geojson";
        return fetch(url, { signal: signal }).then(function (r) {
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
        siapkan: siapkan,
        ambilRute: ambilRute
    };
})();
