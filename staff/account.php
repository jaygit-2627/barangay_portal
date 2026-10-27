<?php
require_once __DIR__ . '/../includes/auth.php';
require_staff();

$uid = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    verify_csrf('staff/account.php');
    $current = $_POST['current_password'] ?? '';
    $new     = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    $stmt = $conn->prepare("SELECT password FROM users WHERE user_id=?");
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if (!$row || !password_verify($current, $row['password'])) {
        set_flash('danger', 'Current password is incorrect.');
    } elseif (strlen($new) < 8) {
        set_flash('danger', 'New password must be at least 8 characters.');
    } elseif ($new !== $confirm) {
        set_flash('danger', 'New password confirmation does not match.');
    } else {
        $hash = password_hash($new, PASSWORD_DEFAULT);
        $upd = $conn->prepare("UPDATE users SET password=? WHERE user_id=?");
        $upd->bind_param('si', $hash, $uid);
        $upd->execute();
        log_activity($conn, $uid, 'Changed own password');
        set_flash('success', 'Password updated.');
    }
    redirect('staff/account.php');
}

$stmt = $conn->prepare("SELECT first_name, last_name, email, phone FROM users WHERE user_id=?");
$stmt->bind_param('i', $uid);
$stmt->execute();
$me = $stmt->get_result()->fetch_assoc();

$page_title = "My Account";
include __DIR__ . '/../includes/header.php';
?>

<h4 class="fw-bold mb-4"><i class="bi bi-person-circle"></i> My Account</h4>

<div class="row g-4">
  <div class="col-lg-5">
    <div class="card p-4">
      <h6 class="fw-bold mb-3">Account details</h6>
      <p class="mb-1"><strong><?= htmlspecialchars($me['first_name'].' '.$me['last_name']) ?></strong> <span class="badge bg-info">Staff</span></p>
      <p class="small text-muted mb-1"><?= htmlspecialchars($me['email'] ?? '—') ?></p>
      <?php if (!empty($me['phone'])): ?><p class="small text-muted mb-0"><?= htmlspecialchars($me['phone']) ?></p><?php endif; ?>
      <p class="small text-muted mt-3 mb-0">To change your name or contact details, ask an administrator.</p>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="card p-4">
      <h6 class="fw-bold mb-3">Change password</h6>
      <form method="POST">
        <?= csrf_field() ?>
        <div class="mb-3"><label class="form-label">Current password</label><input type="password" name="current_password" class="form-control" required></div>
        <div class="mb-3"><label class="form-label">New password</label><input type="password" name="new_password" class="form-control" required minlength="8"></div>
        <div class="mb-3"><label class="form-label">Confirm new password</label><input type="password" name="confirm_password" class="form-control" required minlength="8"></div>
        <button type="submit" name="change_password" class="btn btn-outline-danger">Update Password</button>
      </form>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
