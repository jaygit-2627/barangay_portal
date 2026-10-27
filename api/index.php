<?php
declare(strict_types=1);

/**
 * Single entry point for the whole portal on Vercel.
 * vercel.json sends every request that is not a static file (public/) here as ?route=<path>.
 * The original page (about.php, admin/index.php, ...) is then executed unchanged.
 */

// Behind Vercel's proxy the app only sees plain HTTP; trust the forwarded protocol so that
// secure cookies, absolute e-mail links and redirects work correctly.
if (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
    $_SERVER['HTTPS'] = 'on';
}

// Which page was requested?
$route = trim((string) ($_GET['route'] ?? ''), '/');

// "/", "/admin", "/admin/", "/staff", "/staff/" -> their index pages.
if ($route === '') {
    $route = 'index.php';
} elseif ($route === 'admin' || $route === 'staff') {
    $route .= '/index.php';
}

// Only these PHP files may ever be executed from the web.
$allowedPages = [
    'index.php',
    'about.php',
    'announcements.php',
    'contact.php',
    'forgot_password.php',
    'logout.php',
    'my_requests.php',
    'notifications_feed.php',
    'our_services.php',
    'print_request.php',
    'profile.php',
    'register.php',
    'request.php',
    'resend_verification.php',
    'reset_password.php',
    'terms.php',
    'verify_email.php',
    'view_id.php',

    'admin/activity_log.php',
    'admin/index.php',
    'admin/manage_announcements.php',
    'admin/manage_bookings.php',
    'admin/manage_facilities.php',
    'admin/manage_messages.php',
    'admin/manage_requests.php',
    'admin/manage_services.php',
    'admin/manage_users.php',

    'staff/account.php',
    'staff/bookings.php',
    'staff/index.php',
    'staff/requests.php',
];

if (!in_array($route, $allowedPages, true)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Page not found.');
}

$page = dirname(__DIR__) . '/' . $route;
if (!is_file($page)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Page not found.');
}

// The "route" parameter is internal plumbing. Remove it so the pages never see it
// (otherwise pagination/filter links built from $_GET would contain ?route=...).
unset($_GET['route'], $_REQUEST['route']);
$_SERVER['QUERY_STRING'] = http_build_query($_GET);

// Make the page look like it was requested directly.
$_SERVER['SCRIPT_NAME'] = '/' . $route;
$_SERVER['PHP_SELF']    = '/' . $route;
$_SERVER['SCRIPT_FILENAME'] = $page;

require $page;
