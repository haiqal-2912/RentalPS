/**
 * Realtime helper:
 *  - Hitung mundur / hitung maju untuk elemen [data-countdown] (data-mode="turun" | "naik")
 *  - Peringatan "layar biru" pada kartu .unit-kartu saat sisa waktu <= data-peringatan (detik)
 *  - Event Livewire: 'buka-wa' (buka WhatsApp) dan 'scroll-ke' (gulir ke elemen)
 * Waktu dihitung dari jam SERVER (meta server-time), jadi akurat walau jam perangkat salah.
 */
(function () {
    'use strict';

    var meta = document.querySelector('meta[name="server-time"]');
    var selisih = meta ? (parseInt(meta.getAttribute('content'), 10) - Date.now()) : 0;

    function pad(n) { return n < 10 ? '0' + n : '' + n; }
    function hms(detik) {
        detik = Math.max(0, Math.floor(detik));
        return Math.floor(detik / 3600) + ':' + pad(Math.floor((detik % 3600) / 60)) + ':' + pad(detik % 60);
    }

    function tik() {
        var sekarang = (Date.now() + selisih) / 1000;
        var daftar = document.querySelectorAll('[data-countdown]');
        for (var i = 0; i < daftar.length; i++) {
            var el = daftar[i];
            var target = parseFloat(el.getAttribute('data-countdown'));
            if (isNaN(target)) continue;
            var naik = el.getAttribute('data-mode') === 'naik';
            var s = naik ? sekarang - target : target - sekarang;
            var teks = (!naik && s < 0) ? '-' + hms(-s) : hms(s);
            if (el.textContent !== teks) el.textContent = teks;

            if (!naik) {
                var kartu = el.closest('.unit-kartu');
                if (kartu) {
                    var batas = parseInt(kartu.getAttribute('data-peringatan'), 10) || 300;
                    kartu.classList.toggle('unit-peringatan', s > 0 && s <= batas);
                    kartu.classList.toggle('unit-habis', s <= 0);
                }
            }
        }
    }
    setInterval(tik, 1000);
    tik();

    // Argumen event Livewire bisa berupa objek ({url}) atau array ([{url}])
    function ambil(e, kunci) {
        if (e && e[kunci] !== undefined) return e[kunci];
        if (e && e[0] && e[0][kunci] !== undefined) return e[0][kunci];
        return null;
    }

    document.addEventListener('livewire:init', function () {
        Livewire.on('buka-wa', function (e) {
            var url = ambil(e, 'url');
            if (url) window.open(url, '_blank', 'noopener'); // jika diblokir browser, tombol manual tetap ada
        });

        Livewire.on('scroll-ke', function (e) {
            var id = ambil(e, 'id');
            setTimeout(function () {
                var el = id && document.getElementById(id);
                if (!el) return;
                if (window.lenis) window.lenis.scrollTo(el, { offset: -90, duration: 1.2 });
                else el.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }, 80);
        });
    });
})();
