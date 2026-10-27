<?php
/**
 * Minimal Cloudinary client (no Composer/SDK needed, uses PHP's curl).
 *
 * Settings (Vercel environment variables) - use EITHER:
 *   CLOUDINARY_URL=cloudinary://<api_key>:<api_secret>@<cloud_name>
 * OR the three separate values:
 *   CLOUDINARY_CLOUD_NAME, CLOUDINARY_API_KEY, CLOUDINARY_API_SECRET
 *
 * Two kinds of files are stored:
 *   - announcement photos : public            (anyone may see them, they are shown on the website)
 *   - resident valid IDs  : "authenticated"   (NOT reachable by URL; only view_id.php can fetch them,
 *                                              after checking who is logged in)
 */

function cloudinary_config(): ?array {
    static $cfg = false;
    if ($cfg !== false) {
        return $cfg;
    }
    $cfg = null;
    $url = getenv('CLOUDINARY_URL') ?: '';
    if ($url !== '' && ($p = parse_url($url)) && !empty($p['host']) && !empty($p['user']) && !empty($p['pass'])) {
        $cfg = ['cloud' => $p['host'], 'key' => rawurldecode($p['user']), 'secret' => rawurldecode($p['pass'])];
    } else {
        $cloud  = getenv('CLOUDINARY_CLOUD_NAME') ?: '';
        $key    = getenv('CLOUDINARY_API_KEY') ?: '';
        $secret = getenv('CLOUDINARY_API_SECRET') ?: '';
        if ($cloud !== '' && $key !== '' && $secret !== '') {
            $cfg = ['cloud' => $cloud, 'key' => $key, 'secret' => $secret];
        }
    }
    return $cfg;
}

function cloudinary_configured(): bool {
    return cloudinary_config() !== null;
}

function cloudinary_api_base(): string {
    $c = cloudinary_config();
    // Accounts in the EU/Asia-Pacific regions may set CLOUDINARY_API_HOST (e.g. api-eu.cloudinary.com).
    $host = getenv('CLOUDINARY_API_HOST') ?: 'api.cloudinary.com';
    return 'https://' . $host . '/v1_1/' . rawurlencode($c['cloud']);
}

/** Signature used by Cloudinary: sorted "k=v&k=v" + secret, SHA-1. */
function cloudinary_sign(array $params): string {
    $c = cloudinary_config();
    $params = array_filter($params, fn($v) => $v !== null && $v !== '');
    ksort($params);
    $pairs = [];
    foreach ($params as $k => $v) {
        $pairs[] = $k . '=' . (is_array($v) ? implode(',', $v) : $v);
    }
    return sha1(implode('&', $pairs) . $c['secret']);
}

/** Runs one cURL request, returns [httpStatus, body] or [0, error text]. */
function cloudinary_http(string $method, string $url, ?array $postFields = null, bool $basicAuth = false): array {
    $c = cloudinary_config();
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT        => 25,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    if ($basicAuth) {
        curl_setopt($ch, CURLOPT_USERPWD, $c['key'] . ':' . $c['secret']);
    }
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields ?? []);
    }
    $body = curl_exec($ch);
    if ($body === false) {
        $err = curl_error($ch);
        curl_close($ch);
        return [0, $err];
    }
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$status, $body];
}

/**
 * Uploads a local file (e.g. $_FILES[..]['tmp_name']).
 * $type: 'upload' (public) or 'authenticated' (private).
 * Returns ['public_id' => ..., 'format' => ..., 'secure_url' => ...] or null on failure.
 */
function cloudinary_upload(string $filePath, string $publicId, string $type = 'upload'): ?array {
    if (!cloudinary_configured() || !is_file($filePath)) {
        return null;
    }
    $fields = [
        'file'      => new CURLFile($filePath),
        'public_id' => $publicId,
        'type'      => $type,
        'overwrite' => 'false',
    ];
    [$status, $body] = cloudinary_http('POST', cloudinary_api_base() . '/image/upload', $fields, true);
    $json = json_decode((string) $body, true);
    if ($status !== 200 || !is_array($json) || empty($json['public_id'])) {
        error_log('Cloudinary upload failed (HTTP ' . $status . '): ' . substr((string) $body, 0, 300));
        return null;
    }
    return [
        'public_id'  => $json['public_id'],
        'format'     => $json['format'] ?? '',
        'secure_url' => $json['secure_url'] ?? '',
    ];
}

/** Deletes an asset. Returns true when Cloudinary confirms (or the asset was already gone). */
function cloudinary_destroy(string $publicId, string $type = 'upload'): bool {
    if (!cloudinary_configured() || $publicId === '') {
        return false;
    }
    [$status, $body] = cloudinary_http('POST', cloudinary_api_base() . '/image/destroy', [
        'public_id'  => $publicId,
        'type'       => $type,
        'invalidate' => 'true',
    ], true);
    $json = json_decode((string) $body, true);
    return $status === 200 && is_array($json) && in_array($json['result'] ?? '', ['ok', 'not found'], true);
}

/**
 * Downloads a PRIVATE (authenticated) image on the server side using a signed, short-lived request.
 * The browser never receives a Cloudinary URL, so access always goes through our login checks.
 * Returns ['body' => bytes, 'mime' => 'image/jpeg'] or null.
 */
function cloudinary_fetch_private(string $publicId, string $format): ?array {
    if (!cloudinary_configured()) {
        return null;
    }
    $c = cloudinary_config();
    $params = [
        'public_id'  => $publicId,
        'format'     => $format,
        'type'       => 'authenticated',
        'timestamp'  => time(),
        'expires_at' => time() + 300,
    ];
    $params['signature'] = cloudinary_sign($params);
    $params['api_key']   = $c['key'];
    $url = cloudinary_api_base() . '/image/download?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    [$status, $body] = cloudinary_http('GET', $url);
    if ($status !== 200 || $body === '') {
        error_log('Cloudinary private download failed (HTTP ' . $status . ') for ' . $publicId);
        return null;
    }
    $mimeMap = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    $mime = $mimeMap[strtolower($format)] ?? null;
    if (!$mime) {
        return null;
    }
    return ['body' => $body, 'mime' => $mime];
}
