<!DOCTYPE html>
<html lang="en">
<head>
    @php
        $seo = $seo ?? [
            'title' => 'RIYANSH LIVING — Home Decor • Wooden Crafts • Handmade',
            'description' => 'Curated Indian wooden crafts, 4mm cotton macrame decor, and verified independent artisan ateliers.',
            'keywords' => 'wooden crafts, macrame wall hanging, Indian home decor, artisan marketplace',
            'canonical' => url()->current(),
            'robots' => 'index, follow',
            'og_type' => 'website',
            'image' => asset('images/riyansh-craft-studio-logo.png'),
            'price_amount' => null,
            'price_currency' => 'INR',
            'json_ld' => null,
        ];
    @endphp
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <meta name="robots" content="{{ $seo['robots'] }}" />
    <link rel="icon" type="image/png" href="/images/icons/app-icon.png" />
    <link rel="apple-touch-icon" href="/images/icons/app-icon.png" />
    <link rel="canonical" href="{{ $seo['canonical'] }}" />
    <title>{{ $seo['title'] }}</title>
    <meta name="description" content="{{ $seo['description'] }}" />
    <meta name="keywords" content="{{ $seo['keywords'] }}" />

    <!-- Open Graph & Social Media Previews (WhatsApp, Facebook, LinkedIn, Pinterest) -->
    <meta property="og:site_name" content="RIYANSH LIVING" />
    <meta property="og:locale" content="en_IN" />
    <meta property="og:type" content="{{ $seo['og_type'] }}" />
    <meta property="og:title" content="{{ $seo['title'] }}" />
    <meta property="og:description" content="{{ $seo['description'] }}" />
    <meta property="og:url" content="{{ $seo['canonical'] }}" />
    <meta property="og:image" content="{{ $seo['image'] }}" />
    @if(! empty($seo['price_amount']))
    <meta property="product:price:amount" content="{{ $seo['price_amount'] }}" />
    <meta property="product:price:currency" content="{{ $seo['price_currency'] }}" />
    @endif

    <!-- Twitter / X Cards -->
    <meta name="twitter:card" content="summary_large_image" />
    <meta name="twitter:title" content="{{ $seo['title'] }}" />
    <meta name="twitter:description" content="{{ $seo['description'] }}" />
    <meta name="twitter:image" content="{{ $seo['image'] }}" />

    @if(! empty($seo['json_ld']))
    <script id="rl-structured-data" type="application/ld+json">{!! json_encode($seo['json_ld'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
    @endif

    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,400;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <script src="https://checkout.razorpay.com/v1/checkout.js" defer></script>
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/main.jsx'])
</head>
<body class="bg-[#FCF9F8] text-[#1B1C1C]">
    <div id="root"></div>
</body>
</html>
