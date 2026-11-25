<?php
// user/navigation/seo-head.php
// SEO tags for public pages: title, description, canonical, robots,
// Open Graph (Facebook/Messenger), Twitter card, and JSON-LD structured data.
//
// Usage (inside <head>, instead of <title>):
//   include_once ROOT_PATH . '/user/navigation/seo-head.php';
//   nh_seo_head([
//       'title'       => 'Shop Building Materials',
//       'description' => 'Short summary shown on Google (max ~160 chars).',
//       'url'         => BASE_URL . '/shop',          // canonical URL
//       'image'       => BASE_URL . '/uploads/x.webp', // share picture (optional)
//       'robots'      => 'index,follow',              // or 'noindex,follow'
//       'type'        => 'website',                   // 'product' on product pages
//       'jsonld'      => [ [...], [...] ],             // structured data blocks (optional)
//   ]);

if (!function_exists('nh_seo_head')) {

    function nh_seo_head(array $o): void
    {
        $site = 'NobleHome Depot';
        $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');

        // Title: "<page> | NobleHome Depot"
        $title = trim($o['title'] ?? '');
        $title = $title === '' ? $site : (stripos($title, $site) === false ? $title . ' | ' . $site : $title);

        // Description: plain text, one line, max 160 characters
        $desc = trim(preg_replace('/\s+/u', ' ', strip_tags($o['description'] ?? '')));
        if (mb_strlen($desc) > 160) {
            $desc = rtrim(mb_substr($desc, 0, 157)) . '…';
        }

        $url    = $o['url'] ?? BASE_URL;
        $image  = $o['image'] ?? (BASE_URL . '/icon/logo.png');
        $robots = $o['robots'] ?? 'index,follow';
        $type   = $o['type'] ?? 'website';

        echo "\n    <title>{$e($title)}</title>\n";
        if ($desc !== '') {
            echo "    <meta name=\"description\" content=\"{$e($desc)}\">\n";
        }
        echo "    <meta name=\"robots\" content=\"{$e($robots)}\">\n";
        echo "    <link rel=\"canonical\" href=\"{$e($url)}\">\n";

        // Open Graph (Facebook, Messenger, Viber, LinkedIn)
        echo "    <meta property=\"og:site_name\" content=\"{$e($site)}\">\n";
        echo "    <meta property=\"og:type\" content=\"{$e($type)}\">\n";
        echo "    <meta property=\"og:title\" content=\"{$e($title)}\">\n";
        if ($desc !== '') {
            echo "    <meta property=\"og:description\" content=\"{$e($desc)}\">\n";
        }
        echo "    <meta property=\"og:url\" content=\"{$e($url)}\">\n";
        echo "    <meta property=\"og:image\" content=\"{$e($image)}\">\n";
        echo "    <meta property=\"og:locale\" content=\"en_PH\">\n";

        // Twitter / X
        echo "    <meta name=\"twitter:card\" content=\"summary_large_image\">\n";
        echo "    <meta name=\"twitter:title\" content=\"{$e($title)}\">\n";
        if ($desc !== '') {
            echo "    <meta name=\"twitter:description\" content=\"{$e($desc)}\">\n";
        }
        echo "    <meta name=\"twitter:image\" content=\"{$e($image)}\">\n";

        // Structured data (JSON-LD) — read by Google for rich results
        foreach ($o['jsonld'] ?? [] as $block) {
            echo '    <script type="application/ld+json">'
                . json_encode($block, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)
                . "</script>\n";
        }
    }
}