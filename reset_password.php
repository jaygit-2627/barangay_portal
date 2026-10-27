<?php
require_once __DIR__ . '/includes/auth.php';

$token = trim($_GET['token'] ?? $_POST['token'] ?? '');

if ($token === '') {
    set_flash('danger', 'Invalid password reset link.');
    redirect('forgot_password.php');
}

$stmt = $conn->prepare("SELECT user_id, first_name FROM users WHERE reset_token = ? AND reset_expires > NOW()");
$stmt->bind_param('s', $token);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
    set_flash('danger', 'This password reset link is invalid or has expired. Please request a new one.');
    redirect('forgot_password.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_password'])) {
    verify_csrf('forgot_password.php');
    $newPassword = $_POST['new_password'] ?? '';
    $confirm     = $_POST['confirm_password'] ?? '';

    if (strlen($newPassword) < 8) {
        $errors[] = 'New password must be at least 8 characters long.';
    }
    if ($newPassword !== $confirm) {
        $errors[] = 'Password confirmation does not match.';
    }

    if (empty($errors)) {
        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        // Clear the reset token AND any login lockout — a successful reset
        // proves ownership of the account, so there's no reason to keep it locked.
        $upd = $conn->prepare("UPDATE users
            SET password = ?, reset_token = NULL, reset_expires = NULL, failed_attempts = 0, locked_until = NULL
            WHERE user_id = ?");
        $upd->bind_param('si', $hash, $user['user_id']);
        $upd->execute();
        log_activity($conn, $user['user_id'], 'Reset password via emailed link');

        set_flash('success', 'Password reset successfully! You can now log in with your new password.');
        redirect('index.php#login');
    }
}

$page_title = "Reset Password";
include __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-5">
    <div class="card auth-card p-4">
      <h4 class="fw-bold mb-1"><i class="bi bi-shield-lock"></i> Reset Your Password</h4>
      <p class="text-muted small mb-4">Hi <?= htmlspecialchars($user['first_name']) ?>, choose a new password below.</p>

      <?php if ($errors): ?>
        <div class="alert alert-danger">
          <ul class="mb-0">
            <?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <form method="POST" action="reset_password.php">
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
        <div class="mb-3">
          <label class="form-label">New Password</label>
          <input type="password" name="new_password" class="form-control" required minlength="8" autofocus>
        </div>
        <div class="mb-3">
          <label class="form-label">Confirm New Password</label>
          <input type="password" name="confirm_password" class="form-control" required minlength="8">
        </div>
        <button type="submit" name="reset_password" class="btn btn-brand w-100">Reset Password</button>
      </form>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
