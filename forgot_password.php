<?php
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect(role_home());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('forgot_password.php');
    $email = clean($conn, $_POST['email'] ?? '');

    $stmt = $conn->prepare("SELECT user_id, first_name FROM users WHERE email = ? AND status = 'active'");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    // Same generic message either way, so this form can't be used to
    // discover which email addresses have accounts.
    $generic = "If that email has an account, we've sent a password reset link to it. No email registered? Please visit the barangay office and staff will help you change your password.";

    if ($user) {
        $token = generate_token();
        $upd = $conn->prepare("UPDATE users SET reset_token = ?, reset_expires = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE user_id = ?");
        $upd->bind_param('si', $token, $user['user_id']);
        $upd->execute();

        $resetLink = site_url('reset_password.php?token=' . $token);

        $sent = send_mail_message($email, $user['first_name'], 'Reset your password', mail_reset_html($user['first_name'], $resetLink));

        set_flash('success', $generic);
        if (!$sent) {
            set_dev_link("Password reset link for $email:" . (!empty($GLOBALS['__mail_last_error']) ? ' (Email not sent: ' . $GLOBALS['__mail_last_error'] . ')' : ''), $resetLink);
        }
    } else {
        set_flash('success', $generic);
    }
    redirect('forgot_password.php');
}

$page_title = "Forgot Password";
include __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-5">
    <div class="card auth-card p-4">
      <h4 class="fw-bold mb-1"><i class="bi bi-key"></i> Forgot Password</h4>
      <p class="text-muted small mb-4">Enter the email address on your account and we'll send you a link to reset your password. <strong>Registered with a mobile number only?</strong> Reset links are sent by email, so please visit the barangay office and staff will help you reset your password.</p>
      <form method="POST" action="forgot_password.php">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label">Email Address</label>
          <input type="email" name="email" class="form-control" required autofocus>
        </div>
        <button type="submit" class="btn btn-brand w-100">Send Reset Link</button>
        <p class="text-center small mt-3 mb-0"><a href="index.php#login">Back to login</a></p>
      </form>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
