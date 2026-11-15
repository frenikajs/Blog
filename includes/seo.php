<?php
require_once __DIR__ . '/functions.php';

// Resolve any URL (image, etc.) to an absolute one. Crawlers and social
// scrapers require absolute og:image / canonical URLs, so relative paths from
// settings or uploads get prefixed with SITE_URL.
function seo_abs_url(string $url): string {
    $url = trim($url);
    if ($url === '') return '';
    if (preg_match('#^https?://#i', $url)) return $url;
    return rtrim(SITE_URL, '/') . '/' . ltrim($url, '/');
}

function render_seo_head(array $opts = []): void {
    $siteName    = h(SITE_NAME);
    $rawTitle    = $opts['title'] ?? SITE_NAME;
    $title       = h($rawTitle);
    $description = isset($opts['description']) ? h($opts['description']) : h(get_setting('site_description', SITE_DESCRIPTION));
    $canonical   = h(seo_abs_url($opts['canonical'] ?? current_url()));
    $type        = $opts['og_type']   ?? 'website';
    $rawImage    = $opts['image'] ?? get_setting('default_og_image', '');
    $image       = h(seo_abs_url((string)$rawImage));
    $robots      = $opts['robots']    ?? 'index, follow';
    $imageAlt    = h($opts['image_alt'] ?? $rawTitle);
    $locale      = h($opts['locale'] ?? get_setting('site_locale', 'en_US'));
    $author      = h($opts['author'] ?? get_setting('site_author', SITE_NAME));
    $imgW        = (int)($opts['image_width']  ?? 1200);
    $imgH        = (int)($opts['image_height'] ?? 630);
    $fullTitle   = ($rawTitle === SITE_NAME) ? $title : $title . ' — ' . $siteName;

    echo '<title>' . $fullTitle . '</title>' . "\n";
    echo '<meta name="description" content="' . $description . '">' . "\n";
    echo '<meta name="robots" content="' . h($robots) . '">' . "\n";
    // Let Google surface larger image/snippet/video previews in results.
    echo '<meta name="googlebot" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">' . "\n";
    echo '<meta name="author" content="' . $author . '">' . "\n";
    echo '<link rel="canonical" href="' . $canonical . '">' . "\n";

    // Open Graph
    echo '<meta property="og:type" content="' . h($type) . '">' . "\n";
    echo '<meta property="og:title" content="' . $title . '">' . "\n";
    echo '<meta property="og:description" content="' . $description . '">' . "\n";
    echo '<meta property="og:url" content="' . $canonical . '">' . "\n";
    echo '<meta property="og:site_name" content="' . $siteName . '">' . "\n";
    echo '<meta property="og:locale" content="' . $locale . '">' . "\n";
    if ($image) {
        echo '<meta property="og:image" content="' . $image . '">' . "\n";
        echo '<meta property="og:image:secure_url" content="' . $image . '">' . "\n";
        echo '<meta property="og:image:width" content="' . $imgW . '">' . "\n";
        echo '<meta property="og:image:height" content="' . $imgH . '">' . "\n";
        echo '<meta property="og:image:alt" content="' . $imageAlt . '">' . "\n";
    }

    // Article-specific Open Graph (only present on single posts)
    if ($type === 'article') {
        if (!empty($opts['published_time'])) echo '<meta property="article:published_time" content="' . h($opts['published_time']) . '">' . "\n";
        if (!empty($opts['modified_time']))  echo '<meta property="article:modified_time" content="' . h($opts['modified_time']) . '">' . "\n";
        if (!empty($opts['author']))         echo '<meta property="article:author" content="' . h($opts['author']) . '">' . "\n";
        if (!empty($opts['section']))        echo '<meta property="article:section" content="' . h($opts['section']) . '">' . "\n";
        foreach ($opts['tags'] ?? [] as $t)  echo '<meta property="article:tag" content="' . h($t) . '">' . "\n";
    }

    // Twitter Card
    echo '<meta name="twitter:card" content="' . ($image ? 'summary_large_image' : 'summary') . '">' . "\n";
    echo '<meta name="twitter:title" content="' . $title . '">' . "\n";
    echo '<meta name="twitter:description" content="' . $description . '">' . "\n";
    if ($image) {
        echo '<meta name="twitter:image" content="' . $image . '">' . "\n";
        echo '<meta name="twitter:image:alt" content="' . $imageAlt . '">' . "\n";
    }
    $twitterHandle = get_setting('twitter_handle', '');
    if ($twitterHandle) {
        $handle = h($twitterHandle);
        echo '<meta name="twitter:site" content="' . $handle . '">' . "\n";
        echo '<meta name="twitter:creator" content="' . $handle . '">' . "\n";
    }
}

// The publisher logo Google wants for article rich results. Falls back to the
// site logo setting, then the default OG image, then the SVG favicon — always
// resolved to an absolute URL.
function seo_publisher_logo(): string {
    $logo = get_setting('site_logo', '') ?: get_setting('default_og_image', '');
    if ($logo === '' && @file_exists(BASE_PATH . '/images/favicon.svg')) {
        $logo = 'images/favicon.svg';
    }
    return $logo ? seo_abs_url($logo) : '';
}

function render_article_jsonld(array $post): void {
    $desc = trim(preg_replace('/\s+/u', ' ', $post['meta_description'] ?: excerpt($post['content'], 35)));
    $logo = seo_publisher_logo();

    $publisher = [
        '@type' => 'Organization',
        'name'  => SITE_NAME,
        'url'   => SITE_URL,
    ];
    if ($logo) {
        $publisher['logo'] = ['@type' => 'ImageObject', 'url' => $logo];
    }

    $data = [
        '@context'         => 'https://schema.org',
        '@type'            => 'BlogPosting',
        'headline'         => mb_substr($post['title'], 0, 110),
        'description'      => $desc,
        'url'              => post_url($post),
        'datePublished'    => date('c', strtotime($post['published_at'])),
        'dateModified'     => date('c', strtotime($post['updated_at'] ?? $post['published_at'])),
        'inLanguage'       => str_replace('_', '-', get_setting('site_locale', 'en_US')),
        'wordCount'        => str_word_count(wp_strip_all_tags($post['content'])),
        'author'           => [
            '@type' => 'Person',
            'name'  => $post['author_name'] ?? SITE_NAME,
            'url'   => SITE_URL,
        ],
        'publisher'        => $publisher,
        'mainEntityOfPage' => [
            '@type' => 'WebPage',
            '@id'   => post_url($post),
        ],
    ];
    if (!empty($post['categories'][0]['name'])) {
        $data['articleSection'] = $post['categories'][0]['name'];
    }
    if (!empty($post['tags'])) {
        $data['keywords'] = implode(', ', array_map(fn($t) => $t['name'], $post['tags']));
    }
    if (!empty($post['featured_image'])) {
        // ImageObject with dimensions helps Google pick the article thumbnail.
        $data['image'] = [
            '@type'  => 'ImageObject',
            'url'    => seo_abs_url(media_url(image_variant($post['featured_image'], 'share'))),
            'width'  => 1200,
            'height' => 630,
        ];
    }
    echo '<script type="application/ld+json">' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
}

// WebSite schema with a SearchAction — enables the Google "sitelinks search box"
// and tells search engines the canonical site name. Emit once, on the homepage.
function render_website_jsonld(): void {
    $data = [
        '@context'        => 'https://schema.org',
        '@type'           => 'WebSite',
        'name'            => SITE_NAME,
        'url'             => SITE_URL,
        'description'     => get_setting('site_description', SITE_DESCRIPTION),
        'inLanguage'      => str_replace('_', '-', get_setting('site_locale', 'en_US')),
        'potentialAction' => [
            '@type'       => 'SearchAction',
            'target'      => [
                '@type'       => 'EntryPoint',
                'urlTemplate' => rtrim(SITE_URL, '/') . '/search?q={search_term_string}',
            ],
            'query-input' => 'required name=search_term_string',
        ],
    ];
    echo '<script type="application/ld+json">' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
}

// Organization / Publisher schema — feeds the Google knowledge panel. sameAs
// links (from settings) connect the site to its social profiles. Emit once,
// on the homepage.
function render_organization_jsonld(): void {
    $logo  = seo_publisher_logo();
    $sameAs = array_values(array_filter([
        get_setting('social_facebook', ''),
        get_setting('social_instagram', ''),
        get_setting('social_linkedin', ''),
        get_setting('social_youtube', ''),
        (function () {
            $h = get_setting('twitter_handle', '');
            return $h ? 'https://twitter.com/' . ltrim($h, '@') : '';
        })(),
    ]));

    $data = [
        '@context' => 'https://schema.org',
        '@type'    => 'Organization',
        'name'     => SITE_NAME,
        'url'      => SITE_URL,
    ];
    if ($logo)   $data['logo']   = $logo;
    if ($sameAs) $data['sameAs'] = $sameAs;
    echo '<script type="application/ld+json">' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
}

function render_breadcrumb_jsonld(array $items): void {
    $list = [];
    foreach ($items as $i => $item) {
        $list[] = [
            '@type'    => 'ListItem',
            'position' => $i + 1,
            'name'     => $item['name'],
            'item'     => $item['url'],
        ];
    }
    $data = [
        '@context'        => 'https://schema.org',
        '@type'           => 'BreadcrumbList',
        'itemListElement' => $list,
    ];
    echo '<script type="application/ld+json">' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
}

// The current page's absolute URL, used as the default canonical / og:url.
// The host comes from SITE_URL, never from the Host header: a request carrying
// an attacker's Host would otherwise have us publish canonical, og:url and
// sitemap links pointing at their domain (SEO poisoning / cache poisoning).
function current_url(): string {
    $path = (string)($_SERVER['REQUEST_URI'] ?? '/');
    // Drop anything after the path+query and normalise a proxied absolute URI.
    if (preg_match('#^https?://[^/]*(/.*)?$#i', $path, $m)) {
        $path = $m[1] ?? '/';
    }
    if ($path === '' || $path[0] !== '/') $path = '/' . $path;
    return rtrim(SITE_URL, '/') . $path;
}
