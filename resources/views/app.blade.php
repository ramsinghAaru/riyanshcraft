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
    <meta name="p:domain_verify" content="3bc2b8e21b4605559fff6f1d5d70e7a0"/>
    <link rel="icon" type="image/png" href="/images/icons/app-icon.png" />
    <link rel="apple-touch-icon" href="/images/icons/app-icon.png" />
    <link rel="canonical" href="{{ $seo['canonical'] }}" />
    <link rel="sitemap" type="application/xml" title="Sitemap" href="/sitemap.xml" />
    <link rel="alternate" type="text/markdown" title="LLMs Context Summary" href="/llms.txt" />
    <link rel="alternate" type="text/markdown" title="LLMs Full Catalog" href="/llms-full.txt" />
    <link rel="alternate" type="application/json" title="AI Product Catalog Feed" href="/ai-catalog.json" />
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
    <meta property="og:image:width" content="{{ $seo['image_width'] ?? 1200 }}" />
    <meta property="og:image:height" content="{{ $seo['image_height'] ?? 630 }}" />
    <meta property="og:image:alt" content="{{ $seo['image_alt'] ?? $seo['title'] }}" />
    @if(! empty($seo['price_amount']))
    <meta property="product:price:amount" content="{{ $seo['price_amount'] }}" />
    <meta property="product:price:currency" content="{{ $seo['price_currency'] }}" />
    @endif

    <!-- Twitter / X Cards -->
    <meta name="twitter:card" content="summary_large_image" />
    <meta name="twitter:title" content="{{ $seo['title'] }}" />
    <meta name="twitter:description" content="{{ $seo['description'] }}" />
    <meta name="twitter:image" content="{{ $seo['image'] }}" />
    <meta name="twitter:image:alt" content="{{ $seo['image_alt'] ?? $seo['title'] }}" />

    @if(! empty($seo['json_ld']))
    <script id="rl-structured-data" type="application/ld+json">{!! json_encode($seo['json_ld'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
    @endif

    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,400;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <script src="https://sdk.cashfree.com/js/v3/cashfree.js" defer></script>
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/main.jsx'])
    <script async src="https://www.googletagmanager.com/gtm.js?id=GTM-WD87GNVX"></script>
    <script>
      window.dataLayer = window.dataLayer || [];
      function gtag(){dataLayer.push(arguments);}
      gtag('js', new Date());
    </script>
    <script async src="https://www.googletagmanager.com/gtm.js?id=GTM-MPFXTQ6B"></script>
    <script>
      window.dataLayer = window.dataLayer || [];
      function gtag(){dataLayer.push(arguments);}
      gtag('js', new Date());
    </script>
    <script type="text/javascript">
        (function(c,l,a,r,i,t,y){
            c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};
            t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;
            y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);
        })(window, document, "clarity", "script", "zpv19zs7th");
    </script>
</head>
<body class="bg-[#FCF9F8] text-[#1B1C1C]">
    <div id="root"></div>
</body>
</html>
