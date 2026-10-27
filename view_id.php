<?php
/**
 * Secure streaming of a resident's registration ID photo.
 *
 * Who may open it:
 *   - admin / staff  -> any resident's ID (needed to process their requests)
 *   - resident       -> ONLY their own ID (any ?user_id= is ignored)
 *
 * Where the picture lives:
 *   - Cloudinary as a PRIVATE ("authenticated") asset (value stored as  cld:<public_id>.<ext>).
 *     The browser never gets a Cloudinary link: this script downloads the file with a signed,
 *     5-minute request and streams it, so the login check above always applies.
 *   - or, on a local XAMPP copy, uploads/valid_ids/ (blocked from direct access by .htaccess).
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/cloudinary.php';
require_login();

$userId = is_internal() ? (int) ($_GET['user_id'] ?? 0) : (int) $_SESSION['user_id'];

$stmt = $conn->prepare("SELECT valid_id_path FROM users WHERE user_id = ?");
$stmt->bind_param('i', $userId);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();

if (!$row || !$row['valid_id_path']) {
    http_response_code(404);
    exit('No ID on file for this account.');
}

$stored = $row['valid_id_path'];

function send_id_image($bytes, $mime) {
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . strlen($bytes));
    header('Cache-Control: private, no-store'); // sensitive document - never cache
    header('X-Content-Type-Options: nosniff');
    echo $bytes;
    exit;
}

// ---- Cloudinary (private asset) ----
if (strpos($stored, 'cld:') === 0) {
    $ref = substr($stored, 4);
    // Only ever fetch files from our own private ID folder (guards against a tampered DB value).
    if (!preg_match('#^barangay_portal/valid_ids/[A-Za-z0-9_\-]+\.(jpg|jpeg|png|webp)$#i', $ref, $m)) {
        http_response_code(404);
        exit('File not found.');
    }
    $format   = strtolower($m[1]);
    $publicId = substr($ref, 0, -(strlen($format) + 1));

    $img = cloudinary_fetch_private($publicId, $format);
    if (!$img) {
        http_response_code(404);
        exit('File not found.');
    }
    send_id_image($img['body'], $img['mime']);
}

// ---- Local file (XAMPP) ----
// Only ever serve files that live inside uploads/valid_ids/ (guards against a tampered DB path).
$baseDir  = realpath(__DIR__ . '/uploads/valid_ids');
$fullPath = realpath(__DIR__ . '/' . $stored);
if (!$baseDir || !$fullPath || strpos($fullPath, $baseDir . DIRECTORY_SEPARATOR) !== 0 || !is_file($fullPath)) {
    http_response_code(404);
    exit('File not found.');
}

$ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
$mimeMap = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
if (!isset($mimeMap[$ext])) {
    http_response_code(415);
    exit('Unsupported file type.');
}

send_id_image(file_get_contents($fullPath), $mimeMap[$ext]);
