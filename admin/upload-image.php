<?php
// Image upload endpoint for the TinyMCE editor.
// Receives a single file (field name "file", per TinyMCE convention) from the
// editor's upload dialog or an auto-uploaded pasted/dragged image, stores it in
// uploads/Y/m, records it in the Media Library, and returns JSON the editor
// understands: { "location": "<absolute URL>" } on success, or
// { "error": { "message": "…" } } with a 4xx status on failure.
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

function upload_fail(int $status, string $message): void {
    http_response_code($status);
    echo json_encode(['error' => ['message' => $message]]);
    exit;
}

// Must be an authenticated admin. The CSRF token is sent as a request header by
// the editor's upload handler (cookies alone aren't enough — defence in depth).
if (!is_logged_in()) {
    upload_fail(403, 'Your session has expired. Reload the editor and sign in again.');
}
if (!verify_csrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ''))) {
    upload_fail(403, 'Invalid request token. Reload the editor and try again.');
}

if (empty($_FILES['file']['name'])) {
    upload_fail(400, 'No file was received.');
}
$file = $_FILES['file'];
if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    upload_fail(400, 'Upload failed (error code ' . (int)($file['error'] ?? 0) . ').');
}
if ($file['size'] > 5 * 1024 * 1024) {
    upload_fail(400, 'Image is too large (max 5 MB).');
}

// Capture metadata before the file is moved (tmp file disappears afterwards).
$finfo    = new finfo(FILEINFO_MIME_TYPE);
$mime     = $finfo->file($file['tmp_name']);
$origName = $file['name'];
$size     = (int)$file['size'];

// handle_image_upload() validates the MIME type (JPEG/PNG/GIF/WebP) and moves
// the file into uploads/Y/m with a random name, returning the relative path.
$path = handle_image_upload('file');
if (!$path) {
    upload_fail(400, 'Unsupported image type. Use JPEG, PNG, GIF or WebP.');
}

// Also record it in the Media Library so it shows up there. Best-effort: if the
// media table is missing the image is already saved, so don't fail the upload.
try {
    db()->prepare('INSERT INTO media (filename, original_name, mime_type, file_size, path) VALUES (?, ?, ?, ?, ?)')
        ->execute([basename($path), $origName, $mime, $size, $path]);
} catch (PDOException $e) {
    // ignore — the image upload itself succeeded.
}

echo json_encode(['location' => media_url($path)]);
