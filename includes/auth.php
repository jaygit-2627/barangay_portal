<?php
/**
 * Authentication/session bootstrap.
 * Include this before accessing session variables on every PHP page.
 */

// The database comes first: sessions are stored in it (see includes/session_db.php).
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/session_db.php';

// Secure session cookie settings must be applied before session_start().
if (session_status() === PHP_SESSION_NONE) {
    // Vercel terminates HTTPS at its proxy, so also trust the forwarded protocol.
    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    if ($is_https) {
        $_SERVER['HTTPS'] = 'on';
    }

    ini_set('session.gc_maxlifetime', '3600');   // log out after 1 hour without activity
    ini_set('session.use_strict_mode', '1');
    session_set_save_handler(new PortalDbSessionHandler($conn), true);

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $is_https,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

// Prevent authenticated/protected pages from being restored from browser cache.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: 0');

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/notifications.php';

/**
 * Re-check the logged-in account against the database on EVERY request, so that
 * an admin disabling an account or changing its role takes effect immediately
 * instead of waiting for the person to log out and in again.
 *  - account deleted or disabled  -> logged out right away
 *  - role changed                 -> the new role applies from the very next click
 */
if (!empty($_SESSION['user_id'])) {
    $__chk = $conn->prepare("SELECT role, status, first_name, last_name FROM users WHERE user_id = ?");
    $__chk->bind_param('i', $_SESSION['user_id']);
    $__chk->execute();
    $__acct = $__chk->get_result()->fetch_assoc();

    if (!$__acct || $__acct['status'] !== 'active') {
        $__msg = $__acct
            ? 'Your account has been disabled. Please contact the barangay office.'
            : 'Your account no longer exists. Please contact the barangay office.';
        $_SESSION = [];
        session_regenerate_id(true);
        set_flash('danger', $__msg);
        if (basename($_SERVER['PHP_SELF']) !== 'index.php') {
            redirect('index.php');
        }
    } else {
        $__oldRole = $_SESSION['role'] ?? '';
        $_SESSION['role']       = $__acct['role'];
        $_SESSION['first_name'] = $__acct['first_name'];
        $_SESSION['last_name']  = $__acct['last_name'];
        if ($__oldRole !== '' && $__oldRole !== $__acct['role']) {
            // Role was changed by an admin: send them to the right home for their new role.
            set_flash('warning', 'Your account role was changed by an administrator.');
            if (basename($_SERVER['PHP_SELF']) !== 'logout.php') {
                redirect(role_home());
            }
        }
    }
}
?>
