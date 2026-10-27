<?php
require_once __DIR__ . '/../config/mail.php';
require_once __DIR__ . '/../vendor/phpmailer/src/Exception.php';
require_once __DIR__ . '/../vendor/phpmailer/src/PHPMailer.php';
require_once __DIR__ . '/../vendor/phpmailer/src/SMTP.php';
require_once __DIR__ . '/mail_templates.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

/**
 * Attempts to send an HTML email. Returns true on confirmed send.
 * Returns false when MAIL_ENABLED is off or sending failed — callers
 * should treat false as "fall back to showing the link/message directly
 * on screen" rather than a hard error, since that's expected in dev mode.
 */
function send_mail_message($toEmail, $toName, $subject, $htmlBody) {
    $GLOBALS['__mail_last_error'] = '';
    if (!MAIL_ENABLED) {
        $GLOBALS['__mail_last_error'] = 'MAIL_ENABLED is false in config/mail.php.';
        return false;
    }

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = MAIL_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = MAIL_USERNAME;
        $mail->Password   = str_replace(' ', '', MAIL_PASSWORD); // Gmail shows app passwords with spaces; they must not be sent
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = MAIL_PORT;
        // Don't let a slow/unreachable mail server hang a page (default is 5 minutes).
        // Emails are optional extras, so fail fast and carry on.
        $mail->Timeout    = 8;

        // PHPMailer defaults to ISO-8859-1, which garbles characters such as the long dash or ñ.
        $mail->CharSet = 'UTF-8';

        $mail->setFrom(MAIL_FROM_ADDRESS, MAIL_FROM_NAME);
        if (MAIL_REPLY_TO !== '') {
            $mail->addReplyTo(MAIL_REPLY_TO, MAIL_FROM_NAME);
        }
        if (is_array($toEmail)) {
            // Several recipients (e.g. the staff inbox list): hidden from each other.
            foreach ($toEmail as $addr) {
                $mail->addBCC($addr);
            }
        } else {
            $mail->addAddress($toEmail, $toName);
        }

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;
        // Readable plain-text copy for mail apps that don't show HTML.
        $plain = preg_replace('/<(style|script)\b.*?<\/\1>/is', '', $htmlBody);
        $plain = preg_replace('/<\/(p|h2|tr|table)>|<br\s*\/?>/i', "\n", $plain);
        $plain = preg_replace('/<\/td>/i', ' ', $plain);
        $plain = html_entity_decode(strip_tags($plain), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $mail->AltBody = trim(preg_replace("/[ \t]*\n[ \t\n]*/", "\n\n", $plain));

        $mail->send();
        return true;
    } catch (\Throwable $e) {
        $GLOBALS['__mail_last_error'] = $mail->ErrorInfo ?: $e->getMessage();
        error_log('Mail send failed: ' . $GLOBALS['__mail_last_error']);
        return false;
    }
}

/**
 * Like send_mail_message(), but the email is sent AFTER the page has finished
 * and the browser has been released, so a slow Gmail connection never makes
 * staff or residents wait. Use it for notifications; keep send_mail_message()
 * where the page needs to know whether the email went out (password reset, etc.).
 */
function queue_mail($toEmail, $toName, $subject, $htmlBody) {
    static $registered = false;
    if (!MAIL_ENABLED) {
        return;
    }
    $GLOBALS['__mail_queue'][] = [$toEmail, $toName, $subject, $htmlBody];
    if (!$registered) {
        $registered = true;
        register_shutdown_function('mail_flush_queue');
    }
}

/** Finish the HTTP response (redirects have no body) so the user isn't kept waiting. */
function mail_release_response() {
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
        return;
    }
    if (headers_sent()) {
        return;
    }
    $isRedirect = false;
    foreach (headers_list() as $h) {
        if (stripos($h, 'Location:') === 0) { $isRedirect = true; break; }
    }
    if ($isRedirect && (ob_get_level() === 0 || ob_get_length() === 0)) {
        header('Content-Length: 0');
        header('Connection: close');
        while (ob_get_level() > 0) { @ob_end_flush(); }
        flush();
    }
}

function mail_flush_queue() {
    $queue = $GLOBALS['__mail_queue'] ?? [];
    $GLOBALS['__mail_queue'] = [];
    if (!$queue) {
        return;
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close(); // don't hold the session lock while talking to Gmail
    }
    ignore_user_abort(true);
    @set_time_limit(120);
    // On Vercel the response can't be released early (and the function may be frozen once it
    // finishes), so the e-mails are simply sent before the function ends. Each send has an 8s timeout.
    if (!getenv('VERCEL')) {
        mail_release_response();
    }
    foreach ($queue as $m) {
        try {
            send_mail_message($m[0], $m[1], $m[2], $m[3]);
        } catch (Throwable $e) {
            error_log('Queued mail failed: ' . $e->getMessage());
        }
    }
}

/** Generates a random 64-character token for verification/reset links. */
function generate_token() {
    return bin2hex(random_bytes(32));
}
