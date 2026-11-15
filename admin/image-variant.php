<?php
// ── admin/image-variant.php — replace or reset ONE size of a post's image ────
//
//   POST post_id, key, action=replace + file   swap that size for a hand-made crop
//   POST post_id, key, action=reset            back to the automatic crop
//   → JSON { ok, url, custom, error }
//
// Called by the "Image sizes" panel in admin/edit-post.php, which uploads the
// moment a file is picked (like the Project Tracker's product images). The
// image a size is cut from is worked out HERE from the saved post
// (image_variant_source()), never taken from the browser, so this can only
// ever write a size of an image that post really uses.

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_login();

header('Content-Type: application/json; charset=utf-8');
function iv_out(array $body, int $status = 200): void { http_response_code($status); echo json_encode($body); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') iv_out(['ok' => false, 'error' => 'Use POST.'], 405);
if (!verify_csrf($_POST['csrf_token'] ?? '')) iv_out(['ok' => false, 'error' => 'Your session expired — refresh the page and try again.'], 403);

$post = get_post_by_id((int)($_POST['post_id'] ?? 0));
$key  = (string)($_POST['key'] ?? '');
if (!$post) iv_out(['ok' => false, 'error' => 'Save the post first.'], 404);
if (!isset(IMAGE_VARIANTS[$key])) iv_out(['ok' => false, 'error' => 'Unknown size.'], 422);

$src = image_variant_source($post, $key);
if ($src === '' || image_local_path($src) === '') {
    iv_out(['ok' => false, 'error' => 'This image is hosted on another site, so its sizes can’t be changed here. Upload it to the blog first.'], 422);
}

if (($_POST['action'] ?? '') === 'reset') {
    $err = reset_image_variant($src, $key);
} else {
    $f = $_FILES['file'] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        iv_out(['ok' => false, 'error' => 'The upload failed — the file may be too large for the server.'], 422);
    }
    ensure_image_variants($src);   // the other sizes exist too, if they didn't already
    $err = replace_image_variant($src, $key, $f['tmp_name']);
}
if ($err !== '') iv_out(['ok' => false, 'error' => $err], 422);

$v = image_variant_path($src, $key);
iv_out([
    'ok'     => true,
    'url'    => media_url($v) . '?v=' . @filemtime(BASE_PATH . '/' . $v),
    'custom' => image_variant_is_custom($src, $key),
]);
