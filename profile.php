<?php
require_once __DIR__ . '/includes/auth.php';
require_login();
if (is_internal()) redirect(role_home());

$uid = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_all'])) {
    verify_csrf('profile.php');
    $first_name = clean($conn, $_POST['first_name']);
    $last_name  = clean($conn, $_POST['last_name']);
    $email      = trim(clean($conn, $_POST['email'] ?? ''));
    $phone      = trim(clean($conn, $_POST['phone'] ?? ''));
    $address    = clean($conn, $_POST['address']);

    $current = $_POST['current_password'] ?? '';
    $new     = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    $changingPw = ($current !== '' || $new !== '' || $confirm !== '');

    $err = null;
    if ($email === '' && $phone === '') {
        $err = 'You need at least an email address or a mobile number — one of them is how you log in.';
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $err = 'Please enter a valid email address.';
    }
    if (!$err && $email !== '') {
        $chk = $conn->prepare("SELECT user_id FROM users WHERE email = ? AND user_id != ?");
        $chk->bind_param('si', $email, $uid);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) $err = 'That email address is already used by another account.';
    }
    if (!$err && $phone !== '') {
        $chk = $conn->prepare("SELECT user_id FROM users WHERE phone = ? AND user_id != ?");
        $chk->bind_param('si', $phone, $uid);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) $err = 'That mobile number is already used by another account.';
    }

    // Password is optional; validate only if the person started filling it in.
    if (!$err && $changingPw) {
        $stmt = $conn->prepare("SELECT password FROM users WHERE user_id=?");
        $stmt->bind_param('i', $uid); $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        if ($current === '') {
            $err = 'Enter your current password to change it.';
        } elseif (!password_verify($current, $row['password'])) {
            $err = 'Current password is incorrect.';
        } elseif (strlen($new) < 8) {
            $err = 'New password must be at least 8 characters.';
        } elseif ($new !== $confirm) {
            $err = 'New password confirmation does not match.';
        }
    }

    if ($err) {
        set_flash('danger', $err);
        redirect('profile.php');
    }

    $emailDb = ($email === '') ? null : $email;
    $phoneDb = ($phone === '') ? null : $phone;

    // If the email address changed, it's no longer a verified address.
    $stmt = $conn->prepare("UPDATE users SET first_name=?, last_name=?, phone=?, address=?,
        email_verified = IF(email <=> ?, email_verified, 0), email=? WHERE user_id=?");
    $stmt->bind_param('ssssssi', $first_name, $last_name, $phoneDb, $address, $emailDb, $emailDb, $uid);
    $stmt->execute();
    log_activity($conn, $uid, 'Updated profile');
    $_SESSION['first_name'] = $first_name;
    $_SESSION['last_name'] = $last_name;

    if ($changingPw) {
        $hash = password_hash($new, PASSWORD_DEFAULT);
        $upd = $conn->prepare("UPDATE users SET password=? WHERE user_id=?");
        $upd->bind_param('si', $hash, $uid);
        $upd->execute();
        log_activity($conn, $uid, 'Changed own password');
        set_flash('success', 'Profile and password updated successfully.');
    } else {
        set_flash('success', 'Profile updated successfully.');
    }
    redirect('profile.php');
}


$stmt = $conn->prepare("SELECT * FROM users WHERE user_id=?");
$stmt->bind_param('i', $uid); $stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

$page_title = "My Profile";
include __DIR__ . '/includes/header.php';
?>

<h4 class="fw-bold mb-4"><i class="bi bi-person-circle"></i> My Profile</h4>

<form method="POST" autocomplete="off">
<?= csrf_field() ?>
<div class="row g-4">
  <div class="col-lg-6">
    <div class="card p-4">
      <h6 class="fw-bold mb-3">Personal Information</h6>
        <div class="mb-3">
          <label class="form-label">Email <span class="text-muted">(optional)</span></label>
          <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($user['email'] ?? '') ?>">
          <small class="text-muted">You can log in with your email or your mobile number. Keep at least one.</small>
        </div>
        <div class="row g-2">
          <div class="col-6 mb-3">
            <label class="form-label">First Name</label>
            <input type="text" name="first_name" class="form-control" value="<?= htmlspecialchars($user['first_name']) ?>" required>
          </div>
          <div class="col-6 mb-3">
            <label class="form-label">Last Name</label>
            <input type="text" name="last_name" class="form-control" value="<?= htmlspecialchars($user['last_name']) ?>" required>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label">Mobile Number</label>
          <input type="text" name="phone" class="form-control" value="<?= htmlspecialchars($user['phone'] ?? '') ?>">
        </div>
        <div class="mb-3">
          <label class="form-label">Address</label>
          <input type="text" name="address" class="form-control" value="<?= htmlspecialchars($user['address'] ?? '') ?>">
        </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card p-4">
      <h6 class="fw-bold mb-1">Change Password</h6>
      <p class="text-muted small mb-3">Leave blank if you don't want to change your password.</p>
        <div class="mb-3">
          <label class="form-label">Current Password</label>
          <input type="password" name="current_password" class="form-control" autocomplete="current-password">
        </div>
        <div class="mb-3">
          <label class="form-label">New Password</label>
          <input type="password" name="new_password" class="form-control" minlength="8" autocomplete="new-password">
        </div>
        <div class="mb-3">
          <label class="form-label">Confirm New Password</label>
          <input type="password" name="confirm_password" class="form-control" minlength="8" autocomplete="new-password">
        </div>
    </div>
  </div>
</div>
<div class="mt-4">
  <button type="submit" name="save_all" class="btn btn-brand px-4">Save Changes</button>
</div>
</form>

<?php include __DIR__ . '/includes/footer.php'; ?>
