<?php
require_once __DIR__ . '/includes/auth.php';

// Log the logout before destroying the session.
if (is_logged_in()) {
    log_activity($conn, (int)$_SESSION['user_id'], 'Logged out');
}

// Remove every session variable.
$_SESSION = [];

// Remove the session cookie from the browser.
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'] ?? '',
        $params['secure'],
        $params['httponly']
    );
}

// Destroy the server-side session.
session_destroy();

// Start a fresh session only for the one-time logout message.
session_start();
set_flash('success', 'You have been logged out successfully.');

// Do not allow the browser to restore a previous authenticated page.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: 0');

// Always send the user to the public landing/login page.
redirect('index.php');
?>
