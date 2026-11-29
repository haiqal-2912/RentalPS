/**
 * Animasi PS ONE
 *  - Lenis                  : smooth scroll
 *  - GSAP + ScrollTrigger   : judul muncul per kata saat di-scroll
 *  - Motion                 : animasi masuk card + hover card
 *
 * Konten halaman dirender ulang oleh Livewire, jadi elemen dipantau dengan MutationObserver
 * supaya card/judul yang baru muncul ikut beranimasi (tanpa mengulang yang sudah tampil).
 */
(function () {
    'use strict';

    var root = document.documentElement;
    function lepasPending() { root.classList.remove('anim-pending'); }

    // Hormati pengaturan "kurangi gerakan" di perangkat pengguna
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        lepasPending();
        return;
    }

    var punyaGsap = typeof window.gsap !== 'undefined' && typeof window.ScrollTrigger !== 'undefined';
    var punyaMotion = typeof window.Motion !== 'undefined' && typeof window.Motion.animate === 'function';
    var punyaLenis = typeof window.Lenis !== 'undefined';

    if (!punyaGsap) console.warn('[animasi] GSAP/ScrollTrigger gagal dimuat - judul tidak dianimasikan.');
    if (!punyaMotion) console.warn('[animasi] Motion gagal dimuat - card tidak dianimasikan.');
    if (!punyaLenis) console.warn('[animasi] Lenis gagal dimuat - smooth scroll tidak aktif.');

    if (punyaGsap) gsap.registerPlugin(ScrollTrigger);

    // Selector (samakan dengan animasi.css)
    var SEL_JUDUL = '.container-fluid :is(h1, h2, h3, h4, h5, h6)';
    var SEL_CARD = '.card, .container-fluid .bg-light.rounded, .container-fluid .bg-white.rounded, .unit-kartu, .billing-kartu';
    var SEL_HOVER = '.card, .container-fluid .bg-light.rounded.d-flex.align-items-center, .unit-kartu:not(.unit-peringatan)';
    var SEL_LENIS_PREVENT = '.sidebar, .dropdown-menu, textarea';

    /* ------------------------------------------------------------------
     * 1) LENIS - smooth scroll
     * ---------------------------------------------------------------- */
    function mulaiLenis() {
        if (!punyaLenis) return;

        var lenis = new Lenis({
            duration: 1.15,
            easing: function (t) { return Math.min(1, 1.001 - Math.pow(2, -10 * t)); },
            smoothWheel: true
        });
        window.lenis = lenis;

        if (punyaGsap) {
            // Sinkronkan Lenis dengan ScrollTrigger lewat ticker GSAP
            lenis.on('scroll', ScrollTrigger.update);
            gsap.ticker.add(function (waktu) { lenis.raf(waktu * 1000); });
            gsap.ticker.lagSmoothing(0);
        } else {
            (function raf(waktu) { lenis.raf(waktu); requestAnimationFrame(raf); })(0);
        }

        // Tombol "back to top" bawaan template memakai jQuery .animate() yang bentrok dengan Lenis
        document.addEventListener('click', function (e) {
            var tombol = e.target.closest && e.target.closest('.back-to-top');
            if (!tombol) return;
            e.preventDefault();
            e.stopImmediatePropagation();
            lenis.scrollTo(0, { duration: 1.4 });
        }, true);
    }

    function tandaiLenis(el) {
        // Area yang punya scroll sendiri (sidebar, dropdown, textarea) tidak diambil alih Lenis
        el.setAttribute('data-lenis-prevent', '');
    }

    /* ------------------------------------------------------------------
     * 2) GSAP + ScrollTrigger - judul muncul per kata
     * ---------------------------------------------------------------- */
    var judulSelesai = new WeakSet();

    function pecahKata(el) {
        var unit = [];

        function jalan(node) {
            Array.prototype.slice.call(node.childNodes).forEach(function (anak) {
                if (anak.nodeType === 3) { // teks -> bungkus per kata
                    var potong = anak.textContent.split(/(\s+)/);
                    var frag = document.createDocumentFragment();
                    potong.forEach(function (bagian) {
                        if (!bagian) return;
                        if (/^\s+$/.test(bagian)) {
                            frag.appendChild(document.createTextNode(' '));
                            return;
                        }
                        var luar = document.createElement('span');
                        luar.className = 'kata';
                        luar.setAttribute('aria-hidden', 'true');
                        var dalam = document.createElement('span');
                        dalam.className = 'kata-isi';
                        dalam.textContent = bagian;
                        luar.appendChild(dalam);
                        frag.appendChild(luar);
                        unit.push(dalam);
                    });
                    node.replaceChild(frag, anak);
                } else if (anak.nodeType === 1) {
                    if (anak.tagName === 'BR') return;
                    if (anak.matches('.badge, i, img, svg')) {
                        anak.classList.add('kata-isi'); // ikon/badge dianimasikan utuh
                        unit.push(anak);
                    } else {
                        jalan(anak); // <b>, <small>, <span>: pecah isinya
                    }
                }
            });
        }

        var teks = el.textContent.trim();
        if (!teks) return unit;
        el.setAttribute('aria-label', teks); // pembaca layar tetap membaca judul utuh
        jalan(el);
        return unit;
    }

    function daftarJudul(el) {
        if (!punyaGsap || judulSelesai.has(el)) return;
        if (el.closest('.kata') || el.hasAttribute('data-no-split')) return;
        // Angka pada kartu statistik dashboard tidak perlu dipecah
        if (el.parentElement && el.parentElement.classList.contains('ms-3')) return;

        var unit = pecahKata(el);
        if (!unit.length) return;
        judulSelesai.add(el);

        gsap.set(unit, { yPercent: 115, opacity: 0 });

        var sudahMain = false;
        function main() {
            if (sudahMain) return;
            sudahMain = true;
            gsap.to(unit, {
                yPercent: 0,
                opacity: 1,
                duration: 0.8,
                ease: 'power3.out',
                stagger: 0.08,
                onComplete: function () { gsap.set(unit, { clearProps: 'transform,opacity' }); }
            });
        }

        var st = ScrollTrigger.create({
            trigger: el,
            start: 'top 90%',
            once: true,
            onEnter: main
        });
        // Judul yang sudah terlihat saat halaman dibuka langsung diputar
        if (st.isActive || st.progress > 0) main();
    }

    /* ------------------------------------------------------------------
     * 3) MOTION - card masuk + hover
     * ---------------------------------------------------------------- */
    var kartuTerdaftar = new WeakSet();
    var io = null;

    if (punyaMotion && 'IntersectionObserver' in window) {
        io = new IntersectionObserver(function (entries) {
            // Card yang masuk bersamaan dimunculkan berurutan (kiri-atas ke kanan-bawah)
            var masuk = entries.filter(function (e) { return e.isIntersecting; }).sort(function (a, b) {
                return (a.boundingClientRect.top - b.boundingClientRect.top) ||
                       (a.boundingClientRect.left - b.boundingClientRect.left);
            });
            masuk.forEach(function (e, i) {
                var el = e.target;
                io.unobserve(el);
                el.setAttribute('data-sedang-masuk', '');
                var selesai = function () {
                    el.style.opacity = '';
                    el.style.transform = '';
                    el.removeAttribute('data-sedang-masuk');
                };
                try {
                    var anim = Motion.animate(el, {
                        opacity: [0, 1],
                        transform: ['translateY(36px) scale(0.98)', 'translateY(0px) scale(1)']
                    }, {
                        duration: 0.7,
                        delay: Math.min(i * 0.08, 0.5),
                        ease: [0.22, 1, 0.36, 1]
                    });
                    Promise.resolve(anim).then(selesai, selesai);
                } catch (err) {
                    selesai();
                }
            });
        }, { threshold: 0, rootMargin: '0px 0px -6% 0px' });
    }

    function daftarKartu(el) {
        if (!io || kartuTerdaftar.has(el)) return;
        kartuTerdaftar.add(el);
        el.setAttribute('data-anim', '');
        el.style.opacity = '0'; // tetap tersembunyi sampai masuk layar
        io.observe(el);
    }

    // Hover: delegasi event supaya card yang dibuat Livewire otomatis ikut
    var stateHover = new WeakMap();

    function mulaiHover() {
        if (!punyaMotion) return;

        document.addEventListener('pointerover', function (e) {
            if (e.pointerType && e.pointerType !== 'mouse') return;
            var el = e.target.closest && e.target.closest(SEL_HOVER);
            if (!el || el.contains(e.relatedTarget)) return;
            if (el.hasAttribute('data-sedang-masuk')) return;

            var s = stateHover.get(el) || { id: 0, dasar: getComputedStyle(el).boxShadow };
            s.id++;
            stateHover.set(el, s);
            Motion.animate(el, {
                transform: 'translateY(-6px)',
                boxShadow: '0 16px 32px rgba(0, 0, 0, 0.16)'
            }, { duration: 0.25, ease: 'easeOut' });
        });

        document.addEventListener('pointerout', function (e) {
            if (e.pointerType && e.pointerType !== 'mouse') return;
            var el = e.target.closest && e.target.closest(SEL_HOVER);
            if (!el || el.contains(e.relatedTarget)) return;
            var s = stateHover.get(el);
            if (!s) return;

            var id = ++s.id;
            var bersih = function () {
                if (s.id !== id) return; // sudah ada hover baru, jangan dibersihkan
                el.style.transform = '';
                el.style.boxShadow = '';
                stateHover.delete(el);
            };
            Promise.resolve(Motion.animate(el, {
                transform: 'translateY(0px)',
                boxShadow: s.dasar
            }, { duration: 0.3, ease: 'easeOut' })).then(bersih, bersih);
        });
    }

    /* ------------------------------------------------------------------
     * Pindai elemen (saat halaman dibuka + setiap Livewire menambah elemen)
     * ---------------------------------------------------------------- */
    function cari(node, selector, fn) {
        if (node.matches(selector)) fn(node);
        node.querySelectorAll(selector).forEach(fn);
    }

    var butuhRefresh = false, timerRefresh = null;
    function jadwalkanRefresh() {
        if (!punyaGsap) return;
        clearTimeout(timerRefresh);
        timerRefresh = setTimeout(function () { ScrollTrigger.refresh(); }, 250);
    }

    function pindai(node) {
        if (!node || node.nodeType !== 1) return;
        cari(node, SEL_LENIS_PREVENT, tandaiLenis);
        cari(node, SEL_CARD, daftarKartu);
        cari(node, SEL_JUDUL, daftarJudul);
    }

    mulaiLenis();
    mulaiHover();
    pindai(document.body);
    lepasPending();

    // Livewire mengganti/menambah elemen: animasikan yang baru saja
    new MutationObserver(function (mutasi) {
        var ada = false;
        mutasi.forEach(function (m) {
            m.addedNodes.forEach(function (n) { pindai(n); ada = true; });
        });
        if (ada) jadwalkanRefresh();
    }).observe(document.body, { childList: true, subtree: true });

    // Hitung ulang posisi setelah gambar/font selesai dimuat
    window.addEventListener('load', jadwalkanRefresh);
})();
