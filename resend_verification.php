<?php
require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('resend_verification.php');
    $email = clean($conn, $_POST['email'] ?? '');

    $stmt = $conn->prepare("SELECT user_id, first_name, email_verified FROM users WHERE email = ?");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    // Always show the same generic message whether or not the account
    // exists / is already verified — avoids leaking which emails are registered.
    $generic = "If that email is registered and not yet verified, we've sent a new verification link.";

    if ($user && !$user['email_verified']) {
        $token = generate_token();
        $upd = $conn->prepare("UPDATE users SET verification_token = ?, verification_sent_at = NOW() WHERE user_id = ?");
        $upd->bind_param('si', $token, $user['user_id']);
        $upd->execute();

        $verifyLink = site_url('verify_email.php?token=' . $token);

        $sent = send_mail_message($email, $user['first_name'], 'Verify your email', mail_verify_html($user['first_name'], $verifyLink));

        set_flash('success', $generic);
        if (!$sent) {
            set_dev_link("Verification link for $email:", $verifyLink);
        }
    } else {
        set_flash('success', $generic);
    }
    redirect('resend_verification.php');
}

$page_title = "Resend Verification";
include __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-5">
    <div class="card auth-card p-4">
      <h4 class="fw-bold mb-1"><i class="bi bi-envelope-check"></i> Resend Verification Email</h4>
      <p class="text-muted small mb-4">Didn't get the link, or did it expire? Enter your email below and we'll send a new one. <strong>Note:</strong> verifying your email is optional — it's not required to log in, only ID approval by barangay staff is.</p>
      <form method="POST" action="resend_verification.php">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label">Email Address</label>
          <input type="email" name="email" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-brand w-100">Send New Link</button>
        <p class="text-center small mt-3 mb-0"><a href="index.php#login">Back to login</a></p>
      </form>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
