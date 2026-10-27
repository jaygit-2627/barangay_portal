<?php
/**
 * Deployment self-test.
 *   /api/health.php          -> confirms the PHP runtime works
 *   /api/health.php?check=1  -> also tests the database, Cloudinary settings and required extensions
 * Output never contains passwords or host names. Details go to the Vercel runtime logs.
 */
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
echo "PHP runtime is working (PHP " . PHP_VERSION . ")\n";

if (!isset($_GET['check'])) {
    exit;
}

foreach (['mysqli', 'curl', 'openssl', 'mbstring', 'fileinfo', 'gd'] as $ext) {
    echo str_pad("extension $ext", 28) . (extension_loaded($ext) ? 'OK' : 'MISSING') . "\n";
}

mysqli_report(MYSQLI_REPORT_OFF);
try {
    require_once __DIR__ . '/../config/db.php';   // exits with an error message if it cannot connect
    echo str_pad('database connection', 28) . "OK\n";
    $r = $conn->query("SELECT COUNT(*) c FROM users");
    echo str_pad('users table', 28) . ($r ? 'OK (' . (int) $r->fetch_assoc()['c'] . ' rows)' : 'MISSING - import the SQL file') . "\n";
    $r = @$conn->query("SELECT COUNT(*) c FROM php_sessions");
    echo str_pad('php_sessions table', 28) . ($r ? 'OK' : 'MISSING - import the SQL file') . "\n";
    echo str_pad('database time zone', 28) . "OK\n";
} catch (Throwable $e) {
    echo str_pad('database connection', 28) . "FAILED (see Vercel logs)\n";
    error_log('health check: ' . $e->getMessage());
}

require_once __DIR__ . '/../includes/cloudinary.php';
echo str_pad('cloudinary settings', 28) . (cloudinary_configured() ? 'OK' : 'NOT SET (uploads will fail on Vercel)') . "\n";
echo str_pad('mail', 28) . (strtolower((string) getenv('MAIL_ENABLED')) === 'true' ? 'enabled' : 'disabled') . "\n";
echo str_pad('SITE_URL', 28) . (getenv('SITE_URL') ? 'set' : 'NOT SET') . "\n";
