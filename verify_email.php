<?php
require_once __DIR__ . '/includes/auth.php';

$token = trim($_GET['token'] ?? '');

if ($token === '') {
    set_flash('danger', 'Invalid verification link.');
    redirect('index.php');
}

// Verification links expire after 24 hours — after that, the resident
// needs to request a fresh one from resend_verification.php.
$stmt = $conn->prepare("SELECT user_id, first_name, email_verified, verification_sent_at
    FROM users WHERE verification_token = ?");
$stmt->bind_param('s', $token);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
    set_flash('danger', 'That verification link is invalid or has already been used.');
    redirect('index.php');
}

if ($user['email_verified']) {
    set_flash('success', 'Your email is already verified. Thanks!');
    redirect('index.php#login');
}

$sentAt = strtotime($user['verification_sent_at'] ?? 'now');
if (time() - $sentAt > 24 * 3600) {
    set_flash('warning', 'That verification link has expired. Please request a new one below.');
    redirect('resend_verification.php');
}

$upd = $conn->prepare("UPDATE users SET email_verified = 1, verification_token = NULL WHERE user_id = ?");
$upd->bind_param('i', $user['user_id']);
$upd->execute();

set_flash('success', 'Email verified — thanks, ' . $user['first_name'] . '! (Note: this is optional and separate from your ID approval status.)');
redirect('index.php#login');
