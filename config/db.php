<?php
/**
 * Database connection for local XAMPP and hosted environments (Vercel + Aiven MySQL).
 * Everything comes from environment variables, so no credentials live in the code.
 *
 *   DB_HOST, DB_PORT, DB_USER, DB_PASS, DB_NAME   connection details
 *   DB_SSL_CA   path to the provider's CA certificate (Aiven: certs/ca.pem). Relative paths start at the project root.
 *   DB_SSL      set to "true" to force TLS without a CA file (certificate is then not verified)
 *   DATABASE_URL  optional: a full mysql://user:pass@host:port/dbname URI instead of the separate DB_* values
 */
function portal_env(string $name, string $default = ''): string {
    $value = getenv($name);
    if ($value === false || $value === '') {
        $value = $_SERVER[$name] ?? $_ENV[$name] ?? false;
    }
    return ($value === false || $value === '') ? $default : (string) $value;
}

// Philippine time everywhere (Vercel servers run in UTC).
date_default_timezone_set(portal_env('APP_TIMEZONE', 'Asia/Manila'));

// Optional single-URI configuration, e.g. Aiven's "Service URI".
$__dbUrl = portal_env('DATABASE_URL', '');
$__dbParts = [];
if ($__dbUrl !== '' && portal_env('DB_HOST', '') === '') {
    $u = parse_url($__dbUrl);
    if ($u && !empty($u['host'])) {
        $__dbParts = [
            'host' => $u['host'],
            'port' => $u['port'] ?? 3306,
            'user' => isset($u['user']) ? rawurldecode($u['user']) : '',
            'pass' => isset($u['pass']) ? rawurldecode($u['pass']) : '',
            'name' => isset($u['path']) ? ltrim($u['path'], '/') : '',
        ];
    }
}

if (!defined('DB_HOST')) define('DB_HOST', $__dbParts['host'] ?? portal_env('DB_HOST', 'localhost'));
if (!defined('DB_USER')) define('DB_USER', $__dbParts['user'] ?? portal_env('DB_USER', 'root'));
if (!defined('DB_PASS')) define('DB_PASS', $__dbParts['pass'] ?? portal_env('DB_PASS', ''));
if (!defined('DB_NAME')) define('DB_NAME', $__dbParts['name'] ?? portal_env('DB_NAME', 'barangay_portal'));
if (!defined('DB_PORT')) define('DB_PORT', (int) ($__dbParts['port'] ?? portal_env('DB_PORT', '3306')));
if (!defined('SITE_NAME')) define('SITE_NAME', 'Barangay E-Services & Facility Scheduling Portal');

$baseUrl = portal_env('BASE_URL', '/');
if ($baseUrl === '') $baseUrl = '/';
if (substr($baseUrl, -1) !== '/') $baseUrl .= '/';
if (!defined('BASE_URL')) define('BASE_URL', $baseUrl);

$conn = mysqli_init();
if (!$conn) {
    http_response_code(500);
    error_log('Barangay Portal: mysqli initialization failed.');
    exit('The portal is temporarily unavailable. Please try again later.');
}
$conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);

// TLS for managed MySQL providers such as Aiven (they refuse unencrypted connections).
$sslCa = portal_env('DB_SSL_CA', '');
if ($sslCa !== '' && $sslCa[0] !== '/' && !preg_match('/^[A-Za-z]:[\\\\\/]/', $sslCa)) {
    $sslCa = dirname(__DIR__) . '/' . ltrim($sslCa, '/');
}
$clientFlags = 0;
if ($sslCa !== '' && is_file($sslCa)) {
    $conn->ssl_set(null, null, $sslCa, null, null);
    $clientFlags = MYSQLI_CLIENT_SSL;
} elseif ($sslCa !== '' || strtolower(portal_env('DB_SSL', 'false')) === 'true') {
    // CA file missing/not requested but TLS is required: encrypt without verifying the certificate.
    if ($sslCa !== '') {
        error_log('Barangay Portal: DB_SSL_CA file not found (' . $sslCa . '); connecting with TLS without verification.');
    }
    $conn->ssl_set(null, null, null, null, null);
    $clientFlags = MYSQLI_CLIENT_SSL | MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT;
}

try {
    $connected = @$conn->real_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT, null, $clientFlags);
} catch (Throwable $e) {
    $connected = false;
    error_log('Barangay Portal database connection exception: ' . $e->getMessage());
}
if (!$connected) {
    http_response_code(500);
    error_log('Barangay Portal database connection failed: ' . $conn->connect_error);
    exit('Database connection failed. Check the deployment environment variables and database network access.');
}
$conn->set_charset('utf8mb4');

// Keep MySQL's clock on Philippine time too, so NOW() and TIMESTAMP columns match the PHP side.
$__tz = (new DateTime('now', new DateTimeZone(date_default_timezone_get())))->format('P');
$conn->query("SET time_zone = '" . $conn->real_escape_string($__tz) . "'");
unset($__dbUrl, $__dbParts, $__tz);
