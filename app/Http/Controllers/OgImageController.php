<?php

namespace App\Http\Controllers;

use App\Models\CmsBlock;
use App\Models\MarketplaceEvent;
use App\Models\Product;
use App\Models\Shop;
use App\Services\SeoService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OgImageController extends Controller
{
    public function render(Request $request): Response
    {
        $type = strtolower(trim((string) $request->query('type', 'page')));
        $slug = trim((string) $request->query('slug', ''));

        $badge = trim((string) $request->query('badge', 'RIYANSH LIVING • HANDCRAFTED INDIA'));
        $title = trim((string) $request->query('title', 'RIYANSH LIVING — Handcrafted Home Decor & Artisan Crafts'));
        $subtitle = trim((string) $request->query('subtitle', 'Discover authentic wooden crafts, hammered brassware & artisan ateliers across India.'));
        $highlightPill = '';
        $localImagePath = null;

        if ($type === 'product' && $slug !== '') {
            $product = Product::with(['shop:id,name,city,state', 'category:id,name', 'images'])
                ->where('slug', $slug)
                ->first();
            if ($product) {
                $seo = SeoService::buildProductSeoMetadata([
                    'name' => $product->name,
                    'short_description' => $product->short_description,
                    'description' => $product->description,
                    'brand_name' => $product->brand_name ?: $product->shop?->name,
                    'category_name' => $product->category?->name,
                    'meta_title' => $product->meta_title,
                    'meta_description' => $product->meta_description,
                    'slug' => $product->slug,
                ]);
                $badge = strtoupper(($product->category?->name ?: 'HANDCRAFTED CRAFT') . ' • ' . ($product->brand_name ?: 'RIYANSH LIVING'));
                $title = $product->name;
                $subtitle = $seo['meta_description'] ?: $subtitle;
                $eff = (float) $product->effectivePrice();
                $highlightPill = 'Rs ' . number_format($eff, $eff == floor($eff) ? 0 : 2) . '  •  FREE SHIPPING';
                $localImagePath = $this->resolveLocalAssetPath($product->images->first()?->image_path);
            }
        } elseif ($type === 'shop' && $slug !== '') {
            $shop = Shop::where('slug', $slug)->first();
            if ($shop) {
                $seo = SeoService::buildVendorSeoMetadata([
                    'name' => $shop->name,
                    'tagline' => $shop->tagline,
                    'description' => $shop->description,
                    'city' => $shop->city,
                    'state' => $shop->state,
                    'meta_title' => $shop->meta_title,
                    'meta_description' => $shop->meta_description,
                    'slug' => $shop->slug,
                ]);
                $loc = trim(implode(', ', array_filter([$shop->city, $shop->state])));
                $badge = strtoupper('VERIFIED ARTISAN ATELIER' . ($loc !== '' ? " • {$loc}" : ''));
                $title = $shop->name;
                $subtitle = $seo['meta_description'] ?: $subtitle;
                $rating = (float) ($shop->rating_avg ?? 0);
                $highlightPill = $rating > 0
                    ? number_format($rating, 1) . '★ RATED STUDIO' . ($loc !== '' ? " • {$loc}" : '')
                    : ($loc !== '' ? "CRAFT STUDIO • {$loc}" : 'VERIFIED INDIA ATELIER');
                $localImagePath = $this->resolveLocalAssetPath($shop->logo_path ?: $shop->banner_path);
            }
        } elseif ($type === 'event' && $slug !== '') {
            $event = MarketplaceEvent::where('slug', $slug)->first();
            if ($event) {
                $badge = 'SEASONAL CRAFT CAMPAIGN • RIYANSH LIVING';
                $title = $event->title;
                $subtitle = strip_tags((string) ($event->description ?: "Explore {$event->title} handcrafted offers across India."));
                if (! empty($event->discount_percent)) {
                    $highlightPill = ((float) $event->discount_percent) . '% OFF HANDMADE COLLECTION';
                }
                $localImagePath = $this->resolveLocalAssetPath($event->banner_image ?: $event->poster_image);
            }
        } elseif ($type === 'page' && $slug !== '') {
            $page = CmsBlock::where('slug', $slug)->first();
            if ($page) {
                $seo = SeoService::buildPageSeoMetadata([
                    'title' => $page->title,
                    'subtitle' => $page->subtitle,
                    'content' => $page->content,
                    'meta_title' => $page->meta_title,
                    'meta_description' => $page->meta_description,
                    'slug' => $page->slug,
                ]);
                $badge = strtoupper(($page->subtitle ?: 'RIYANSH LIVING') . ' • OFFICIAL PAGE');
                $title = $page->title;
                $subtitle = $seo['meta_description'] ?: $subtitle;
                $localImagePath = $this->resolveLocalAssetPath($page->image_path);
            }
        }

        if ($localImagePath === null) {
            $localImagePath = $this->resolveLocalAssetPath('/images/riyansh-craft-studio-logo.png');
        }

        $png = $this->drawOgCard($badge, $title, $subtitle, $highlightPill, $localImagePath);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    protected function resolveLocalAssetPath(?string $raw): ?string
    {
        $raw = trim((string) $raw);
        if ($raw === '' || str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://')) {
            return null;
        }

        $normalized = '/' . ltrim(str_replace('\\', '/', $raw), '/');
        if (str_starts_with($normalized, '/storage/')) {
            $rel = substr($normalized, strlen('/storage/'));
            $candidate = storage_path('app/public/' . $rel);

            return is_file($candidate) ? $candidate : null;
        }

        $publicCandidate = public_path(ltrim($normalized, '/'));

        return is_file($publicCandidate) ? $publicCandidate : null;
    }

    protected function drawOgCard(
        string $badge,
        string $title,
        string $subtitle,
        string $highlightPill,
        ?string $visualPath
    ): string {
        $width = 1200;
        $height = 630;
        $im = imagecreatetruecolor($width, $height);
        imagealphablending($im, true);
        imagesavealpha($im, true);

        // Colors: Warm parchment canvas + deep forest band + bronze accent
        $bgCream = imagecolorallocate($im, 250, 246, 240);
        $forestDark = imagecolorallocate($im, 16, 39, 29);
        $forestMid = imagecolorallocate($im, 46, 79, 62);
        $bronze = imagecolorallocate($im, 118, 84, 56);
        $pillBg = imagecolorallocate($im, 238, 229, 215);
        $inkDark = imagecolorallocate($im, 27, 28, 28);
        $inkMuted = imagecolorallocate($im, 92, 77, 64);
        $cardBorder = imagecolorallocate($im, 223, 212, 196);
        $white = imagecolorallocate($im, 255, 255, 255);

        imagefilledrectangle($im, 0, 0, $width, $height, $bgCream);
        // Top forest strip & bottom bar
        imagefilledrectangle($im, 0, 0, $width, 14, $forestDark);
        imagefilledrectangle($im, 0, 560, $width, $height, $forestDark);
        // Left vertical craft accent stripe
        imagefilledrectangle($im, 0, 14, 16, 560, $bronze);

        // Right visual frame
        $frameX = 710;
        $frameY = 72;
        $frameW = 430;
        $frameH = 430;
        imagefilledrectangle($im, $frameX - 8, $frameY - 8, $frameX + $frameW + 8, $frameY + $frameH + 8, $cardBorder);
        imagefilledrectangle($im, $frameX, $frameY, $frameX + $frameW, $frameY + $frameH, $white);

        if ($visualPath && is_file($visualPath)) {
            $src = $this->loadGdImage($visualPath);
            if ($src) {
                $srcW = imagesx($src);
                $srcH = imagesy($src);
                if ($srcW > 0 && $srcH > 0) {
                    $scale = max($frameW / $srcW, $frameH / $srcH);
                    $cropW = (int) round($frameW / $scale);
                    $cropH = (int) round($frameH / $scale);
                    $srcX = (int) max(0, floor(($srcW - $cropW) / 2));
                    $srcY = (int) max(0, floor(($srcH - $cropH) / 2));
                    imagecopyresampled($im, $src, $frameX, $frameY, $srcX, $srcY, $frameW, $frameH, $cropW, $cropH);
                }
                imagedestroy($src);
            }
        }

        $boldFont = $this->resolveFont([
            'C:\\Windows\\Fonts\\arialbd.ttf',
            'C:\\Windows\\Fonts\\segoeuib.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
        ]);
        $regularFont = $this->resolveFont([
            'C:\\Windows\\Fonts\\arial.ttf',
            'C:\\Windows\\Fonts\\segoeui.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf',
        ]);

        $cleanBadge = mb_strtoupper(mb_substr(trim($badge) ?: 'RIYANSH LIVING', 0, 52));
        $cleanTitle = trim($title) ?: 'RIYANSH LIVING';
        $cleanSub = trim(preg_replace('/\s+/', ' ', strip_tags($subtitle)) ?? '');

        if ($boldFont && $regularFont) {
            // Badge pill
            imagefilledrectangle($im, 60, 68, 660, 108, $pillBg);
            imagettftext($im, 13, 0, 76, 94, $bronze, $boldFont, $cleanBadge);

            // Headline Title (max 3 lines)
            $titleLines = $this->wrapTtfText($cleanTitle, $boldFont, 31, 610, 3);
            $y = 174;
            foreach ($titleLines as $line) {
                imagettftext($im, 31, 0, 60, $y, $inkDark, $boldFont, $line);
                $y += 50;
            }

            // Subtitle (max 3 lines)
            if ($cleanSub !== '') {
                $subLines = $this->wrapTtfText($cleanSub, $regularFont, 17, 610, 3);
                $y += 14;
                foreach ($subLines as $line) {
                    imagettftext($im, 17, 0, 60, $y, $inkMuted, $regularFont, $line);
                    $y += 30;
                }
            }

            // Highlight pill (price or rating/location)
            if ($highlightPill !== '') {
                imagefilledrectangle($im, 60, 466, 540, 514, $forestMid);
                imagettftext($im, 16, 0, 80, 497, $white, $boldFont, mb_substr($highlightPill, 0, 44));
            }

            // Footer
            imagettftext($im, 16, 0, 60, 603, $white, $boldFont, 'RIYANSH LIVING');
            imagettftext($im, 14, 0, 860, 603, $pillBg, $regularFont, 'riyanshliving.in  •  Made in India');
        } else {
            imagestring($im, 4, 60, 80, substr($cleanBadge, 0, 56), $bronze);
            imagestring($im, 5, 60, 150, substr($cleanTitle, 0, 48), $inkDark);
            imagestring($im, 3, 60, 220, substr($cleanSub, 0, 72), $inkMuted);
            if ($highlightPill !== '') {
                imagestring($im, 4, 60, 475, substr($highlightPill, 0, 44), $forestMid);
            }
            imagestring($im, 4, 60, 588, 'RIYANSH LIVING  |  riyanshliving.in', $white);
        }

        ob_start();
        imagepng($im, null, 6);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);

        return $bytes;
    }

    protected function resolveFont(array $candidates): ?string
    {
        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    protected function loadGdImage(string $path): ?\GdImage
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return match ($ext) {
            'png' => @imagecreatefrompng($path) ?: null,
            'jpg', 'jpeg' => @imagecreatefromjpeg($path) ?: null,
            'webp' => function_exists('imagecreatefromwebp') ? (@imagecreatefromwebp($path) ?: null) : null,
            'gif' => @imagecreatefromgif($path) ?: null,
            default => null,
        };
    }

    protected function wrapTtfText(string $text, string $font, int $size, int $maxWidth, int $maxLines): array
    {
        $words = preg_split('/\s+/', trim($text)) ?: [];
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            $candidate = $current === '' ? $word : "{$current} {$word}";
            $box = imagettfbbox($size, 0, $font, $candidate);
            $lineWidth = $box ? abs((int) $box[2] - (int) $box[0]) : strlen($candidate) * $size;

            if ($lineWidth > $maxWidth && $current !== '') {
                $lines[] = $current;
                $current = $word;
                if (count($lines) >= $maxLines) {
                    $lines[$maxLines - 1] = rtrim(mb_substr($lines[$maxLines - 1], 0, 42)) . '...';
                    return $lines;
                }
            } else {
                $current = $candidate;
            }
        }

        if ($current !== '' && count($lines) < $maxLines) {
            $lines[] = $current;
        }

        return $lines;
    }
}
