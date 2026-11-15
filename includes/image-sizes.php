<?php
// ── Image sizes ─────────────────────────────────────────────────────────────
//
// Upload a post image ONCE and it is saved in every size the blog and the
// family homepages draw it at — the same idea as the Project Tracker's product
// images. Each size is a file saved beside the original:
//
//     uploads/2026/09/1f39166156104d02.png            the upload, untouched
//     uploads/2026/09/1f39166156104d02-card.jpg       one per size below
//
// NO DATABASE CHANGE: the post keeps storing the original's path, and
// image_variant($path, 'card') returns the sized file when it exists, else the
// original. So posts saved before this feature, remote (imported) images, and a
// host without GD all keep working exactly as before — they just show the
// original until their sizes exist. admin/image-sizes.php creates missing
// sizes for every existing post in one click.
//
// Where each size is used:
//   card      index.php post list               .post-card-image, 16:9
//   featured  index.php featured cards (16:10), and homepage-feed.php → the
//             "From the blog" cards on frenikadevon / hello / experiences /
//             support (also 16:10)
//   share     og:image / twitter:image in post.php (the 1200×630 scrapers want)
//   thumb     related-post thumbnails in the sidebar (64px square)
//   large     the image at the top of the post — resized, NOT cropped
//
// Crops are "cover": centred side to side, and a quarter of the way down when
// the top or bottom has to go (titles usually sit at the top), so keep the
// important part of a featured image away from the very edges. Output is JPEG (transparency flattened onto white);
// animated GIFs are left alone.

//
// HAND-MADE CROPS: in the post editor each size is shown with where it is used
// and a "Replace this crop" upload (admin/image-variant.php). A replaced size
// is marked with a sidecar file (…-card.custom) so "Remake all sizes" never
// overwrites it; "Reset to automatic" removes the mark and re-cuts it.

const IMAGE_VARIANTS = [
    // key => width, height (0 = keep proportions, no crop), label, where it's used,
    //        and which of the post's images it is cut from:
    //        'listing'  = what the listing cards use (card_image_path()): the
    //                     Featured image; a stored Thumbnail only if there's none
    //        'featured' = always the Featured image
    'card'     => ['w' => 1200, 'h' => 675, 'label' => 'List card · 16:9',     'usedOn' => 'Post list on the blog homepage',                                   'from' => 'listing'],
    'featured' => ['w' => 1200, 'h' => 750, 'label' => 'Featured card · 16:10', 'usedOn' => 'Blog featured cards + “From the blog” cards on the family homepages', 'from' => 'listing'],
    'share'    => ['w' => 1200, 'h' => 630, 'label' => 'Social share · 1.91:1', 'usedOn' => 'Link previews on Facebook, Pinterest, X and texts',                'from' => 'featured'],
    'thumb'    => ['w' => 300,  'h' => 300, 'label' => 'Thumbnail · 1:1',       'usedOn' => 'Related-post thumbnails in the sidebar',                          'from' => 'listing'],
    'large'    => ['w' => 1600, 'h' => 0,   'label' => 'Post image · full width', 'usedOn' => 'The image at the top of the post (not cropped)',               'from' => 'featured'],
];
const IMAGE_VARIANT_QUALITY = 85;
// Where a too-tall image is cropped from: 0 = keep the top, 0.5 = dead centre.
const IMAGE_VARIANT_FOCUS_Y = 0.25;

/**
 * $path as a site-relative uploads/… path, or '' when it isn't one of this
 * blog's uploads. An absolute URL on this blog (how imported posts store their
 * images) counts; anyone else's URL doesn't.
 */
function image_local_path(string $path): string {
    $path = trim($path);
    $site = rtrim(SITE_URL, '/') . '/';
    if (stripos($path, $site) === 0) $path = substr($path, strlen($site));
    if (preg_match('#^https?://#i', $path)) return '';
    $path = ltrim($path, '/');
    if (strpos($path, 'uploads/') !== 0 || strpos($path, '..') !== false) return '';
    return $path;
}

/** The site-relative path a size of $path is (or would be) saved at. '' for non-local images. */
function image_variant_path(string $path, string $key): string {
    $path = image_local_path($path);
    if ($path === '' || !isset(IMAGE_VARIANTS[$key])) return '';
    $dot = strrpos($path, '.');
    $base = $dot === false ? $path : substr($path, 0, $dot);
    return $base . '-' . $key . '.jpg';
}

/** The sidecar that marks a size as hand-made. */
function image_variant_marker(string $path, string $key): string {
    $v = image_variant_path($path, $key);
    return $v === '' ? '' : substr($v, 0, -4) . '.custom';
}

function image_variant_is_custom(string $path, string $key): bool {
    $m = image_variant_marker($path, $key);
    return $m !== '' && is_file(BASE_PATH . '/' . $m);
}

/** The best path to draw $path at size $key: the sized file if it exists, else the original. */
function image_variant(string $path, string $key): string {
    static $seen = [];
    $v = image_variant_path($path, $key);
    if ($v === '') return $path;
    if (!isset($seen[$v])) $seen[$v] = is_file(BASE_PATH . '/' . $v);
    return $seen[$v] ? $v : $path;
}

/** Which of a post's images size $key is cut from — the same choice the pages make. */
function image_variant_source(array $post, string $key): string {
    $from = IMAGE_VARIANTS[$key]['from'] ?? 'featured';
    return $from === 'listing' ? card_image_path($post) : trim((string)($post['featured_image'] ?? ''));
}

/** Whether this server can make sizes ('' when it can, otherwise why not). */
function image_variants_unavailable(): string {
    return function_exists('imagecreatetruecolor') ? '' : 'The PHP GD extension is not enabled, so images cannot be resized.';
}

/** Load an image file onto a white, opaque canvas. null when it can't (or shouldn't) be resized. */
function image_load_flat(string $file) {
    $info = @getimagesize($file);
    if (!$info || $info[0] * $info[1] > 40000000) return null;   // unreadable, or too big for GD's memory
    if ($info[2] === IMAGETYPE_GIF && image_gif_is_animated($file)) return null;
    @ini_set('memory_limit', '512M');
    $img = match ($info[2]) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
        IMAGETYPE_PNG  => @imagecreatefrompng($file),
        IMAGETYPE_GIF  => @imagecreatefromgif($file),
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file) : false,
        default        => false,
    };
    if (!$img) return null;
    $sw = imagesx($img); $sh = imagesy($img);
    $flat = imagecreatetruecolor($sw, $sh);
    imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
    imagecopy($flat, $img, 0, 0, 0, 0, $sw, $sh);
    imagedestroy($img);
    return $flat;
}

/** Cut $flat to size $key and save it as $dest (absolute). */
function image_write_variant($flat, string $key, string $dest): bool {
    $w = IMAGE_VARIANTS[$key]['w']; $h = IMAGE_VARIANTS[$key]['h'];
    $sw = imagesx($flat); $sh = imagesy($flat);
    if ($h === 0) {                      // resize to width, keep proportions, never enlarge
        $w = min($w, $sw); $h = (int)round($sh * $w / $sw);
        $sx = 0; $sy = 0; $cw = $sw; $ch = $sh;
    } else {                             // cover crop
        $scale = max($w / $sw, $h / $sh);
        $cw = (int)round($w / $scale); $ch = (int)round($h / $scale);
        $sx = (int)round(($sw - $cw) / 2);
        // Vertical crops lean toward the top: titles sit there on posters
        // and graphics (the Project Tracker's images do the same).
        $sy = (int)round(($sh - $ch) * IMAGE_VARIANT_FOCUS_Y);
    }
    $out = imagecreatetruecolor($w, $h);
    imagecopyresampled($out, $flat, 0, 0, $sx, $sy, $w, $h, $cw, $ch);
    $ok = @imagejpeg($out, $dest, IMAGE_VARIANT_QUALITY);
    imagedestroy($out);
    return $ok;
}

/**
 * Create the sizes of a local upload: only missing ones, or with $force all of
 * them — except hand-made crops, which only "Reset to automatic" replaces.
 * Returns the keys created. Never throws: a failure leaves the original in use.
 */
function ensure_image_variants(string $path, bool $force = false): array {
    if (image_variants_unavailable() !== '') return [];
    $rel = image_local_path($path);
    if ($rel === '' || !is_file(BASE_PATH . '/' . $rel)) return [];   // remote, or missing

    $todo = [];
    foreach (array_keys(IMAGE_VARIANTS) as $key) {
        $exists = is_file(BASE_PATH . '/' . image_variant_path($rel, $key));
        if (!$exists || ($force && !image_variant_is_custom($rel, $key))) $todo[] = $key;
    }
    if (!$todo) return [];

    $flat = image_load_flat(BASE_PATH . '/' . $rel);
    if (!$flat) return [];
    $made = [];
    foreach ($todo as $key) {
        if (image_write_variant($flat, $key, BASE_PATH . '/' . image_variant_path($rel, $key))) $made[] = $key;
    }
    imagedestroy($flat);
    return $made;
}

/**
 * Replace ONE size of $path with a different image (cut to that size) and mark
 * it hand-made. Returns '' on success or a message fit to show.
 */
function replace_image_variant(string $path, string $key, string $uploadFile): string {
    if (($why = image_variants_unavailable()) !== '') return $why;
    if (!isset(IMAGE_VARIANTS[$key])) return 'Unknown size.';
    $rel = image_local_path($path);
    if ($rel === '' || !is_file(BASE_PATH . '/' . $rel)) return 'Only images uploaded to this blog can have their sizes replaced.';
    $mime = @(new finfo(FILEINFO_MIME_TYPE))->file($uploadFile);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) return 'Please choose a JPG, PNG, GIF or WebP image.';
    $flat = image_load_flat($uploadFile);
    if (!$flat) return 'That image could not be read (or is too large to resize).';
    $ok = image_write_variant($flat, $key, BASE_PATH . '/' . image_variant_path($rel, $key));
    imagedestroy($flat);
    if (!$ok) return 'Could not save the new crop (check the uploads folder permissions).';
    @file_put_contents(BASE_PATH . '/' . image_variant_marker($rel, $key), date('c'));
    return '';
}

/**
 * The retired Thumbnail box, carried forward: when a post has both a Featured
 * image and a separate (local) Thumbnail, the Thumbnail becomes the hand-made
 * crop for every card size (list card, featured card, thumbnail) that doesn't
 * already have one — so those cards keep looking exactly as they did.
 * Returns the keys adopted. Idempotent: once a size is marked custom it's left.
 */
function image_adopt_thumbnail(array $post): array {
    $featured = trim((string)($post['featured_image'] ?? ''));
    $thumb    = image_local_path((string)($post['thumbnail_image'] ?? ''));
    if ($featured === '' || $thumb === '' || image_local_path($featured) === '' || !is_file(BASE_PATH . '/' . $thumb)) return [];
    if (image_local_path($featured) === $thumb) return [];
    $done = [];
    foreach (IMAGE_VARIANTS as $key => $v) {
        if ($v['from'] !== 'listing' || image_variant_is_custom($featured, $key)) continue;
        if (replace_image_variant($featured, $key, BASE_PATH . '/' . $thumb) === '') $done[] = $key;
    }
    return $done;
}

/** Throw away a hand-made crop and cut that size from the original again. */
function reset_image_variant(string $path, string $key): string {
    $rel = image_local_path($path);
    if ($rel === '' || !isset(IMAGE_VARIANTS[$key])) return 'Only images uploaded to this blog have sizes.';
    $m = image_variant_marker($rel, $key);
    if (is_file(BASE_PATH . '/' . $m)) @unlink(BASE_PATH . '/' . $m);
    $flat = image_load_flat(BASE_PATH . '/' . $rel);
    if (!$flat) return 'The original image could not be read.';
    $ok = image_write_variant($flat, $key, BASE_PATH . '/' . image_variant_path($rel, $key));
    imagedestroy($flat);
    return $ok ? '' : 'Could not save the crop (check the uploads folder permissions).';
}

/** Remove every size of $path, and any hand-made marks (when the original is deleted). */
function delete_image_variants(string $path): void {
    foreach (array_keys(IMAGE_VARIANTS) as $key) {
        foreach ([image_variant_path($path, $key), image_variant_marker($path, $key)] as $f) {
            if ($f !== '' && is_file(BASE_PATH . '/' . $f)) @unlink(BASE_PATH . '/' . $f);
        }
    }
}

/** More than one frame = animated; resizing would freeze it, so it's skipped. */
function image_gif_is_animated(string $file): bool {
    $data = (string)@file_get_contents($file, false, null, 0, 4 * 1024 * 1024);
    return preg_match_all('#\x00\x21\xF9\x04.{4}\x00[\x2C\x21]#s', $data) > 1;
}
