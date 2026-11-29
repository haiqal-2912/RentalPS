{{-- Anti-kedip: konten disembunyikan sebentar sampai animasi.js siap (dicabut otomatis maks. 2,5 detik) --}}
<script>
    (function () {
        var r = document.documentElement;
        if (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        r.classList.add('anim-pending');
        setTimeout(function () { r.classList.remove('anim-pending'); }, 2500);
    })();
</script>
{{-- Waktu server (untuk hitung mundur yang akurat walau jam perangkat salah) --}}
<meta name="server-time" content="{{ now()->timestamp * 1000 }}">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link href="{{ asset('assets/css/tema-gaming.css') }}?v=1" rel="stylesheet">
<link href="{{ asset('assets/css/animasi.css') }}?v=1" rel="stylesheet">
