<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <link rel="icon" href="/favicon.ico?v=2" sizes="48x48">
        <link rel="icon" href="/favicon.svg?v=2" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <link rel="manifest" href="/manifest.json">
        <meta name="theme-color" content="#115e59">
        <title inertia>{{ config('app.name', 'HAURA MEDICAL') }} - Portal Layanan Rumah Sakit &amp; SIMRS Terpadu</title>

        <meta name="description" content="{{ config('app.name', 'HAURA MEDICAL') }}: Portal layanan rumah sakit terpadu — IGD 24 jam, poliklinik spesialis, jadwal dokter real-time, ketersediaan kamar rawat inap, pendaftaran mandiri APM, bridging BPJS Kesehatan &amp; SATUSEHAT FHIR R4.">
        <meta name="keywords" content="Rumah Sakit, Portal Pasien, Jadwal Dokter, Ketersediaan Kamar Rawat Inap, APM Kiosk, Antrean Poliklinik, SIMRS, Bridging BPJS, VClaim, Antrean RS, SATUSEHAT Kemenkes">
        <meta name="robots" content="index, follow, max-snippet:-1, max-image-preview:large, max-video-preview:-1">
        <link rel="canonical" href="{{ url()->current() }}">

        <!-- Open Graph / WhatsApp / Facebook -->
        <meta property="og:type" content="website">
        <meta property="og:url" content="{{ url()->current() }}">
        <meta property="og:title" content="{{ config('app.name', 'HAURA MEDICAL') }} - Portal Layanan Rumah Sakit &amp; SIMRS Terpadu">
        <meta property="og:description" content="Layanan IGD 24 jam, poliklinik spesialis, jadwal praktik dokter, informasi kamar rawat inap real-time, anjungan pendaftaran mandiri (APM), serta sistem SIMRS terintegrasi BPJS &amp; SATUSEHAT.">
        <meta property="og:locale" content="id_ID">
        <meta property="og:site_name" content="{{ config('app.name', 'HAURA MEDICAL') }}">
        <meta property="og:image" content="{{ url('/images/og-image.png') }}">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta property="og:image:alt" content="{{ config('app.name', 'HAURA MEDICAL') }}: Portal Layanan Rumah Sakit dan SIMRS">

        <!-- Twitter Card -->
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ config('app.name', 'HAURA MEDICAL') }} - Portal Layanan Rumah Sakit &amp; SIMRS Terpadu">
        <meta name="twitter:description" content="Layanan rumah sakit terpadu: jadwal dokter, info bed rawat inap real-time, APM pasien, serta SIMRS &amp; bridging BPJS/SATUSEHAT.">
        <meta name="twitter:image" content="{{ url('/images/og-image.png') }}">

        @if(request()->routeIs('landing'))
        <!-- Schema.org JSON-LD Structured Data for Google Rich Snippets -->
        <script type="application/ld+json">
        {!! json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'SoftwareApplication',
            'name' => 'SIMRS Gateway BPJS & SATUSEHAT',
            'operatingSystem' => 'Linux, Windows, Web, Intranet RS',
            'applicationCategory' => 'HealthApplication',
            'description' => 'API Gateway dan Simulator BPJS Kesehatan (VClaim, Antrean RS, Apotek) dan SATUSEHAT FHIR R4 untuk Rumah Sakit dan Vendor SIMRS.',
            'offers' => [
                '@type' => 'Offer',
                'price' => (string) \App\Models\SiteSetting::get('pricing_monthly_price', 450000),
                'priceCurrency' => 'IDR',
                'availability' => 'https://schema.org/InStock',
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_HEX_TAG) !!}
        </script>
        @endif

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @inertiaHead
    </head>
    <body class="min-h-screen bg-[var(--app-canvas)] text-[var(--app-ink)] antialiased">
        @inertia
    </body>
</html>
