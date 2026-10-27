<?php
/** Common helper functions used across the portal. */

function clean($conn, $value) {
    return htmlspecialchars(trim($conn->real_escape_string($value)), ENT_QUOTES, 'UTF-8');
}

function redirect($path) {
    header('Location: ' . BASE_URL . $path);
    exit;
}

function set_flash($type, $message) {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash() {
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * DEV MODE ONLY: when MAIL_ENABLED is false, verification/reset emails
 * can't actually be sent, so we show the link directly on the next page
 * instead. This is kept separate from set_flash() (which escapes its
 * message) so the link can render as a real clickable <a> — the URL
 * itself is always server-generated (never raw user input), so this
 * never becomes an XSS vector.
 */
function set_dev_link($message, $url) {
    // SECURITY: never reveal reset/verification links on screen unless the site is
    // being opened from this very computer (localhost). On a live server this would
    // let anyone take over any account just by typing its email in "Forgot password".
    $host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
    $isLocal = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)
        && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    if (!$isLocal) {
        return;
    }
    $_SESSION['dev_link'] = ['message' => $message, 'url' => $url];
}

function get_dev_link() {
    if (!empty($_SESSION['dev_link'])) {
        $link = $_SESSION['dev_link'];
        unset($_SESSION['dev_link']);
        return $link;
    }
    return null;
}

function is_logged_in() {
    return !empty($_SESSION['user_id']);
}

/** Admin = full control of the system (admin/ portal). */
function is_admin() {
    return is_logged_in() && ($_SESSION['role'] ?? '') === 'admin';
}

/** Staff = day-to-day front-desk work only (staff/ portal). */
function is_staff() {
    return is_logged_in() && ($_SESSION['role'] ?? '') === 'staff';
}

/** Admin or staff — i.e. anyone who is NOT a resident. */
function is_internal() {
    return is_admin() || is_staff();
}

/** Where a logged-in user's home page is, based on role. */
function role_home() {
    if (is_admin()) return 'admin/index.php';
    if (is_staff()) return 'staff/index.php';
    return 'request.php';
}

/**
 * CSRF protection.
 * csrf_token()  — gets (or creates) this session's token.
 * csrf_field()  — echoes a hidden <input> to drop inside any <form method="POST">.
 * verify_csrf() — call at the top of every POST handler, before touching the
 *                 database. Redirects with a flash message and stops
 *                 execution if the token is missing/invalid.
 */
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token()) . '">';
}

function verify_csrf($fallbackPath = 'index.php') {
    $submitted = $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $submitted)) {
        set_flash('danger', 'Your session expired or this request could not be verified. Please try again.');
        redirect($fallbackPath);
    }
}

function require_login() {
    if (!is_logged_in()) {
        set_flash('warning', 'Please log in to continue.');
        redirect('index.php');
    }
}

function require_admin() {
    if (!is_admin()) {
        set_flash('danger', 'You do not have access to that page.');
        redirect(is_staff() ? 'staff/index.php' : 'index.php');
    }
}

function require_staff() {
    if (!is_staff()) {
        set_flash('danger', 'You do not have access to that page.');
        redirect(is_admin() ? 'admin/index.php' : 'index.php');
    }
}

/**
 * Shows the valid ID a resident uploaded when they registered (thumbnail + review status).
 * The image is streamed through view_id.php, which checks who is asking.
 * Pass the resident's user_id, users.valid_id_path and users.id_status.
 */
function render_resident_id($userId, $path, $status = '', $heading = 'Valid ID used at registration') {
    $h = htmlspecialchars($heading);
    if (empty($path)) {
        echo '<div class="resident-id resident-id-missing"><i class="bi bi-person-vcard"></i> <span>No registration ID on file.</span></div>';
        return;
    }
    // The database knows a file name, but the picture itself may be missing from this copy of the site
    // (e.g. the project folder was replaced and uploads/valid_ids/ wasn't copied across).
    if (strpos($path, 'cld:') !== 0 && !is_file(__DIR__ . '/../' . $path)) {
        echo '<div class="resident-id resident-id-missing"><i class="bi bi-exclamation-triangle text-danger"></i> '
           . '<span>ID image file is missing on the server (' . htmlspecialchars(basename($path)) . '). '
           . 'Copy the old <code>uploads/valid_ids</code> folder back into the site, or ask the resident to send their ID again.</span></div>';
        return;
    }
    $url = htmlspecialchars(BASE_URL . 'view_id.php?user_id=' . (int) $userId);
    $badges = [
        'approved' => ['success', 'ID verified by barangay'],
        'pending'  => ['warning text-dark', 'ID pending review'],
        'rejected' => ['danger', 'ID rejected'],
    ];
    [$cls, $txt] = $badges[$status] ?? ['secondary', 'Status unknown'];
    echo '<div class="resident-id">'
       . '<a href="' . $url . '" target="_blank" rel="noopener" title="Click to view full size">'
       . '<img src="' . $url . '" alt="Registration ID" class="resident-id-thumb" loading="lazy"></a>'
       . '<div class="resident-id-info"><div class="fw-semibold small">' . $h . '</div>'
       . '<span class="badge bg-' . $cls . '">' . $txt . '</span>'
       . '<div class="small"><a href="' . $url . '" target="_blank" rel="noopener">View full size <i class="bi bi-box-arrow-up-right"></i></a></div>'
       . '</div></div>';
}

/** Generates a short unique reference number, e.g. DOC-20260914-0001 / FAC-20260914-0007 */
function generate_reference($conn, $prefix, $table, $column) {
    $date = date('Ymd');
    $like = $prefix . '-' . $date . '-%';
    $stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM $table WHERE $column LIKE ?");
    $stmt->bind_param('s', $like);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $seq = str_pad(($res['cnt'] + 1), 4, '0', STR_PAD_LEFT);
    return $prefix . '-' . $date . '-' . $seq;
}

/** Best available way to reach a resident: email, else mobile number, else a dash. */
function contact_display($email, $phone) {
    if (!empty($email)) return $email;
    if (!empty($phone)) return $phone;
    return '—';
}

/** Plain-text version of a status, e.g. "ready_for_pickup" -> "Ready For Pickup". */
function status_label($status) {
    return ucwords(str_replace('_', ' ', $status));
}

function status_badge($status) {
    $map = [
        'pending'          => 'secondary',
        'processing'       => 'info',
        'ready_for_pickup' => 'primary',
        'released'         => 'success',
        'rejected'         => 'danger',
        'cancelled'        => 'dark',
        'approved'         => 'success',
        'completed'        => 'primary',
    ];
    $class = $map[$status] ?? 'secondary';
    return "<span class=\"badge bg-$class\">" . status_label($status) . "</span>";
}

/* notify_status_change() now lives in includes/mail_templates.php (new look + queued sending). */

/**
 * Renders Bootstrap pagination links, preserving the current page's other
 * query-string params (search, filters, etc.) on every page link.
 */
function render_pagination($page, $totalPages) {
    if ($totalPages <= 1) return;
    $qs = $_GET;
    echo '<nav class="mt-2"><ul class="pagination pagination-sm justify-content-center mb-0">';
    for ($p = 1; $p <= $totalPages; $p++) {
        $qs['page'] = $p;
        $active = $p === $page ? 'active' : '';
        $url = htmlspecialchars('?' . http_build_query($qs));
        echo "<li class=\"page-item $active\"><a class=\"page-link\" href=\"$url\">$p</a></li>";
    }
    echo '</ul></nav>';
}

function log_activity($conn, $user_id, $action) {
    $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
    $stmt->bind_param('is', $user_id, $action);
    $stmt->execute();
}

/**
 * Validates and stores an uploaded image (from $_FILES[$field]).
 *
 * Where it goes:
 *   - Cloudinary, when CLOUDINARY_URL (or the 3 CLOUDINARY_* values) is set  <- used on Vercel
 *       'valid_ids'     -> private "authenticated" asset, stored in the DB as  cld:<public_id>.<ext>
 *       anything else   -> public asset, stored in the DB as its https URL
 *   - the local uploads/<subfolder>/ folder, when running on XAMPP without Cloudinary settings.
 *
 * Returns the value to save in the database on success.
 * Returns null if no file was submitted (not an error - field was optional).
 * Returns false if a file was submitted but failed validation/upload ($error explains why).
 */
function handle_image_upload($field, $subfolder, &$error = null) {
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return null; // nothing uploaded - not an error
    }

    $file = $_FILES[$field];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = 'Upload failed. Please try again.';
        return false;
    }

    $maxBytes = 3 * 1024 * 1024; // 3MB
    if ($file['size'] > $maxBytes) {
        $error = 'Image is too large. Maximum size is 3MB.';
        return false;
    }

    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = mime_content_type($file['tmp_name']);
    if (!isset($allowed[$mime])) {
        $error = 'Only JPG, PNG, or WEBP images are allowed.';
        return false;
    }

    // Must also parse as a real image (not just look like one by its first bytes).
    if (@getimagesize($file['tmp_name']) === false) {
        $error = 'That file is not a valid image.';
        return false;
    }

    // Unguessable file name (uniqid() is predictable).
    $baseName = $subfolder . '_' . bin2hex(random_bytes(16));

    // ---- Cloudinary (Vercel / production) ----
    require_once __DIR__ . '/cloudinary.php';
    if (cloudinary_configured()) {
        $private = ($subfolder === 'valid_ids');
        $result = cloudinary_upload($file['tmp_name'], 'barangay_portal/' . $subfolder . '/' . $baseName, $private ? 'authenticated' : 'upload');
        if (!$result) {
            $error = 'Could not save the uploaded image. Please try again in a moment.';
            return false;
        }
        if ($private) {
            return 'cld:' . $result['public_id'] . '.' . ($result['format'] ?: $allowed[$mime]);
        }
        return $result['secure_url'];
    }

    // Vercel's disk is read-only: refuse clearly instead of failing silently.
    if (getenv('VERCEL')) {
        error_log('Image upload attempted but Cloudinary is not configured (set CLOUDINARY_URL).');
        $error = 'Image uploads are not available right now. Please contact the barangay office.';
        return false;
    }

    // ---- Local disk (XAMPP development) ----
    $destDir = __DIR__ . '/../uploads/' . $subfolder;
    if (!is_dir($destDir)) {
        mkdir($destDir, 0755, true);
    }
    $filename = $baseName . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $destDir . '/' . $filename)) {
        $error = 'Could not save the uploaded image.';
        return false;
    }
    return 'uploads/' . $subfolder . '/' . $filename;
}

/** Deletes a previously stored image (value returned by handle_image_upload). */
function delete_uploaded_image($stored) {
    if (!$stored) return;
    require_once __DIR__ . '/cloudinary.php';

    // Private resident ID on Cloudinary:  cld:<public_id>.<ext>
    if (strpos($stored, 'cld:') === 0) {
        $publicId = preg_replace('/\.[A-Za-z0-9]+$/', '', substr($stored, 4));
        cloudinary_destroy($publicId, 'authenticated');
        return;
    }

    // Public announcement photo on Cloudinary:  https://res.cloudinary.com/<cloud>/image/upload/v123/<public_id>.<ext>
    if (preg_match('#^https?://#i', $stored)) {
        if (preg_match('#/image/upload/(?:[^/]+/)*?(?:v\d+/)?(barangay_portal/.+?)\.[A-Za-z0-9]+(?:\?.*)?$#', $stored, $m)) {
            cloudinary_destroy($m[1], 'upload');
        }
        return;
    }

    // Local file (XAMPP)
    $full = __DIR__ . '/../' . $stored;
    if (is_file($full)) {
        @unlink($full);
    }
}

/**
 * Address to use in <img src> / CSS url() for a stored announcement image.
 * Cloudinary photos are full https URLs; older local ones are paths inside the site.
 * (Callers still run the result through htmlspecialchars.)
 */
function upload_url($stored) {
    if (preg_match('#^https?://#i', (string) $stored)) {
        return $stored;
    }
    return BASE_URL . ltrim((string) $stored, '/');
}

/**
 * Cache-busting version for CSS/JS links. On Vercel the file's modified time is not available
 * (and would change on every request), so the deployment's commit id is used instead:
 * browsers re-download the files after each deployment, and cache them in between.
 */
function asset_version($relativePath) {
    foreach ([__DIR__ . '/../public/' . $relativePath, __DIR__ . '/../' . $relativePath] as $f) {
        if (is_file($f) && !getenv('VERCEL')) {
            return filemtime($f);
        }
    }
    $sha = getenv('VERCEL_GIT_COMMIT_SHA') ?: getenv('VERCEL_DEPLOYMENT_ID') ?: '1';
    return substr($sha, 0, 12);
}
