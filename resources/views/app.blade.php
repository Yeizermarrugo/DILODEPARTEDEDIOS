<!DOCTYPE html>
<html lang="es"
    class="{{ ($appearance ?? 'system') == 'dark' ? 'dark' : '' }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="facebook-domain-verification" content="61h5nmghvq2nlejfvee1cbqxyrrc56" />
    <meta name="ahrefs-site-verification" content="606b26e73011bbfefcc48758d92d1e7f4d3c82dc796523b618e47b8d19073037">

    @php
        $meta = $page['props']['meta'];
        // Temporada navideña: 1 dic - 6 ene. Mantener igual que resources/js/lib/christmas.ts
        $isChristmas = now()->month === 12 || (now()->month === 1 && now()->day <= 6);
        $defaultImage = asset($isChristmas ? 'assets/img/og-navidad.jpg' : 'assets/img/og-image.png');
        $image = $meta['image'] ?? $defaultImage;
        $isPrivate = \App\Support\PrivatePage::matches(request());
    @endphp

        <title inertia>{{ $meta['title'] }}</title>
        <meta name="description" content="{{ $meta['description'] }}">
        @if ($isPrivate)
            <meta name="robots" content="noindex">
        @endif
        <link rel="canonical" href="{{ url()->current() }}">

        <meta property="og:type" content="{{ $meta['type'] }}">
        <meta property="og:site_name" content="Dilo de parte de Dios">
        <meta property="og:locale" content="es_CO">
        <meta property="og:title" content="{{ $meta['title'] }}">
        <meta property="og:description" content="{{ $meta['description'] }}">
        <meta property="og:url" content="{{ url()->current() }}">
        <meta property="og:image" content="{{ $image }}">
        <meta property="og:image:secure_url" content="{{ $image }}">
        @if ($image === $defaultImage)
            <meta property="og:image:width" content="1200">
            <meta property="og:image:height" content="630">
        @endif
        <meta property="og:image:alt" content="{{ $meta['title'] }}">

        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ $meta['title'] }}">
        <meta name="twitter:description" content="{{ $meta['description'] }}">
        <meta name="twitter:image" content="{{ $image }}">

        @foreach ($meta['schema'] as $schema)
            <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
        @endforeach

        {{-- Web Push / PWA --}}
        <link rel="manifest" href="/manifest.json">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        <meta name="apple-mobile-web-app-title" content="Dilo de parte de Dios">
        <meta name="theme-color" content="#f75815" />
        <meta name="mobile-web-app-capable" content="yes" />

        <link rel="icon" type="image/png" href="/icon-192.png">

        <link rel="apple-touch-icon" href="/icon-192.png" />

        <link rel="shortcut icon" href="/icon-192.png">

        {{-- Imagen del modal habitual; en Navidad se muestra la tarjeta, que no la usa --}}
        @if (! $isChristmas && request()->is('/'))
            <link rel="preload" as="image" href="{{ asset('assets/img/estudio-biblico-1.webp') }}"
                fetchpriority="high">
        @endif

        {{-- La portada es un fondo CSS: sin esto el navegador la descubre cuando React ya cargó --}}
        @if ($page['component'] === 'DevocionalDetailsPage' && ! empty($page['props']['devocional']['imagen']))
            @php
                $cover = $page['props']['devocional']['imagen'];
                $phoneCover = \App\Support\ImageVariants::path($cover, \App\Support\ImageVariants::MEDIUM);
            @endphp
            @if ($phoneCover)
                {{-- Mismo corte que useCoverImage.tsx: cada pantalla descarga una sola. --}}
                <link rel="preload" as="image" href="{{ $phoneCover }}" media="(max-width: 480px)" fetchpriority="high">
                <link rel="preload" as="image" href="{{ $cover }}" media="not all and (max-width: 480px)" fetchpriority="high">
            @else
                <link rel="preload" as="image" href="{{ $cover }}" fetchpriority="high">
            @endif
        @endif

        {{-- Fuentes de la cabecera de contacto: si llegan tarde, el texto cambia de alto y la página salta --}}
        @if ($page['component'] === 'Contacto')
            @foreach (['cormorant-garamond/files/cormorant-garamond-latin-400-normal', 'cormorant-garamond/files/cormorant-garamond-latin-400-italic', 'instrument-sans/files/instrument-sans-latin-400-normal'] as $font)
                <link rel="preload" as="font" type="font/woff2" href="{{ Vite::asset("node_modules/@fontsource/{$font}.woff2") }}" crossorigin>
            @endforeach
        @endif

        @routes
        @viteReactRefresh
        @vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        @inertiaHead
</head>

<body class="font-sans antialiased">
    <script>
        (function() {
            const appearance = '{{ $appearance ?? "system" }}';
            if (appearance === 'system') {
                const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                if (prefersDark) {
                    document.documentElement.classList.add('dark');
                }
            }
        })();
    </script>

    <style>
        html {
            background-color: oklch(1 0 0);
        }

        html.dark {
            background-color: oklch(0.145 0 0);
        }
    </style>

    @unless ($isPrivate)
        <script src="https://analytics.ahrefs.com/analytics.js" data-key="tH+o+/Cdpn18Efh2crVnhQ" async></script>
    @endunless

    @if ($page['component'] === 'DevocionalDetailsPage')
        {{-- Igual que @inertia, pero con el contenido dentro --}}
        <div id="app" data-page="{{ json_encode($page) }}">@include('initial.article', \App\Support\InitialHtml::article($page['props']))</div>
    @else
        @inertia
    @endif

    {{-- Menú y texto para lectores sin JavaScript (buscadores, asistentes de IA) --}}
    @unless ($isPrivate)
        <noscript>
            @include('initial.nav')
            @if ($lists = \App\Support\InitialHtml::lists($page['component']))
                @include('initial.lists', ['lists' => $lists, 'title' => $meta['title']])
            @else
                @includeIf("initial.pages.{$page['component']}")
            @endif
        </noscript>
    @endunless
</body>

</html>
