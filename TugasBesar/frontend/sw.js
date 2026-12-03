/* Service worker Dolan Jogja.
   Tujuan: Mode Perjalanan tetap terbuka saat sinyal hilang.
   - Navigasi ke rencana_hari_ini.php: network-first, salinan terakhir per URL dipakai saat offline.
   - Aset /assets/: cache-first lalu diperbarui di latar belakang.
   - Permintaan lain (login, admin, POST, peta tile) tidak disentuh. */
var CACHE = "dolan-jogja-v1";
var ASET = [
    "assets/css/style.css",
    "assets/js/main.js",
    "assets/js/geolokasi.js",
    "assets/js/rute-bersama.js",
    "assets/js/hari-ini-peta.js"
];

self.addEventListener("install", function (event) {
    event.waitUntil(
        caches.open(CACHE).then(function (cache) {
            /* Satu aset gagal tidak membatalkan instalasi. */
            return Promise.all(ASET.map(function (url) {
                return cache.add(url).catch(function () {});
            }));
        }).then(function () { return self.skipWaiting(); })
    );
});

self.addEventListener("activate", function (event) {
    event.waitUntil(
        caches.keys().then(function (kunci) {
            return Promise.all(kunci.filter(function (k) {
                return k.indexOf("dolan-jogja-") === 0 && k !== CACHE;
            })
                .map(function (k) { return caches.delete(k); }));
        }).then(function () { return self.clients.claim(); })
    );
});

/* Simpan salinan respons tanpa menahan respons ke pengguna. */
function simpan(event, request, res) {
    if (!res || !res.ok) { return; }
    var salinan = res.clone();
    event.waitUntil(caches.open(CACHE).then(function (cache) {
        return cache.put(request, salinan);
    }).catch(function () {}));
}

self.addEventListener("fetch", function (event) {
    var request = event.request;
    if (request.method !== "GET") { return; }

    var url = new URL(request.url);
    if (url.origin !== self.location.origin) { return; }

    /* Halaman Mode Perjalanan: utamakan jaringan, simpan salinan per URL lengkap. */
    if (request.mode === "navigate" && url.pathname.indexOf("rencana_hari_ini.php") !== -1) {
        event.respondWith(
            fetch(request).then(function (res) {
                simpan(event, request, res);
                return res;
            }).catch(function () {
                return caches.match(request).then(function (hit) {
                    if (hit) { return hit; }
                    return new Response("<!doctype html><meta charset=\"utf-8\"><title>Offline</title><p>Halaman ini belum tersimpan untuk mode offline. Sambungkan internet lalu buka kembali.</p>", {
                        status: 503, headers: { "Content-Type": "text/html; charset=utf-8" }
                    });
                });
            })
        );
        return;
    }

    if (url.pathname.indexOf("/assets/") !== -1) {
        event.respondWith(
            caches.match(request).then(function (hit) {
                var jaringan = fetch(request).then(function (res) {
                    simpan(event, request, res);
                    return res;
                }).catch(function () { return hit || new Response("", { status: 504 }); });
                return hit || jaringan;
            })
        );
    }
});
