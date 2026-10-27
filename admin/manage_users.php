<?php
require_once __DIR__ . '/../includes/auth.php';
require_admin();

// ---- Toggle status ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_status'])) {
    verify_csrf('admin/manage_users.php');
    $id = (int) $_POST['user_id'];
    if ($id !== (int) $_SESSION['user_id']) {
        $stmt = $conn->prepare("UPDATE users SET status = IF(status='active','disabled','active') WHERE user_id=?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        log_activity($conn, $_SESSION['user_id'], "Toggled account status for user #$id");
        set_flash('success', 'Account status updated.');
    } else {
        set_flash('warning', 'You cannot disable your own account.');
    }
    redirect('admin/manage_users.php');
}

// ---- Manually verify email (e.g. resident never received the email) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verify_email'])) {
    verify_csrf('admin/manage_users.php');
    $id = (int) $_POST['user_id'];
    $stmt = $conn->prepare("UPDATE users SET email_verified = 1, verification_token = NULL WHERE user_id=?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    log_activity($conn, $_SESSION['user_id'], "Manually verified email for user #$id");
    set_flash('success', 'Email manually marked as verified. (Note: email verification is optional and does not affect whether this resident can log in — only ID approval does.)');
    redirect('admin/manage_users.php');
}

// ---- Approve uploaded ID ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['approve_id'])) {
    verify_csrf('admin/manage_users.php');
    $id = (int) $_POST['user_id'];
    $stmt = $conn->prepare("UPDATE users SET id_status='approved', id_review_notes=NULL, id_reviewed_by=?, id_reviewed_at=NOW() WHERE user_id=?");
    $stmt->bind_param('ii', $_SESSION['user_id'], $id);
    $stmt->execute();
    log_activity($conn, $_SESSION['user_id'], "Approved ID for user #$id");

    $lookup = $conn->prepare("SELECT first_name, email FROM users WHERE user_id=?");
    $lookup->bind_param('i', $id);
    $lookup->execute();
    if ($u = $lookup->get_result()->fetch_assoc()) {
        if (!empty($u['email'])) {
            queue_mail($u['email'], $u['first_name'], 'Your account is approved - you can now log in',
                mail_id_approved_html($u['first_name']));
        }
    }

    set_flash('success', 'ID approved. The resident can now log in.');
    redirect('admin/manage_users.php');
}

// ---- Reject uploaded ID ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reject_id'])) {
    verify_csrf('admin/manage_users.php');
    $id = (int) $_POST['user_id'];
    $reason = clean($conn, $_POST['reject_reason'] ?? '');
    $stmt = $conn->prepare("UPDATE users SET id_status='rejected', id_review_notes=?, id_reviewed_by=?, id_reviewed_at=NOW() WHERE user_id=?");
    $stmt->bind_param('sii', $reason, $_SESSION['user_id'], $id);
    $stmt->execute();
    log_activity($conn, $_SESSION['user_id'], "Rejected ID for user #$id" . ($reason ? " (reason: $reason)" : ''));

    $lookup = $conn->prepare("SELECT first_name, email FROM users WHERE user_id=?");
    $lookup->bind_param('i', $id);
    $lookup->execute();
    if ($u = $lookup->get_result()->fetch_assoc()) {
        if (!empty($u['email'])) {
            queue_mail($u['email'], $u['first_name'], 'Update on your registration',
                mail_id_rejected_html($u['first_name'], $reason));
        }
    }

    set_flash('success', 'ID rejected. The resident will see the reason you provided when they try to log in.');
    redirect('admin/manage_users.php');
}

// ---- Reset a resident's password (e.g. phone-only residents who can't use email reset) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_reset_password'])) {
    verify_csrf('admin/manage_users.php');
    $id = (int) $_POST['user_id'];
    $newPw = $_POST['new_password'] ?? '';
    if (strlen($newPw) < 8) {
        set_flash('danger', 'Temporary password must be at least 8 characters.');
    } else {
        $hash = password_hash($newPw, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE users SET password=?, failed_attempts=0, locked_until=NULL, reset_token=NULL, reset_expires=NULL WHERE user_id=?");
        $stmt->bind_param('si', $hash, $id);
        $stmt->execute();
        log_activity($conn, $_SESSION['user_id'], "Reset password for user #$id");
        set_flash('success', 'Password reset. Give the resident their temporary password in person and ask them to change it under Profile after logging in.');
    }
    redirect('admin/manage_users.php');
}

// ---- Change an existing account's role (e.g. promote a resident to staff) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_role'])) {
    verify_csrf('admin/manage_users.php');
    $id = (int) $_POST['user_id'];
    $newRole = $_POST['new_role'] ?? '';
    $validRoles = ['resident', 'staff', 'admin'];

    if (!in_array($newRole, $validRoles, true)) {
        set_flash('danger', 'Invalid role selected.');
    } elseif ($id === (int) $_SESSION['user_id']) {
        set_flash('warning', 'You cannot change your own role.');
    } else {
        // Promoting to staff/admin also auto-verifies/approves the account,
        // same as accounts created directly via "Add Staff/Admin" — staff and
        // admins are vouched for internally, so the resident-verification
        // gates don't apply to them.
        if (in_array($newRole, ['staff', 'admin'], true)) {
            $stmt = $conn->prepare("UPDATE users SET role=?, email_verified=1, id_status='approved' WHERE user_id=?");
        } else {
            $stmt = $conn->prepare("UPDATE users SET role=? WHERE user_id=?");
        }
        $stmt->bind_param('si', $newRole, $id);
        $stmt->execute();
        log_activity($conn, $_SESSION['user_id'], "Changed role for user #$id to: $newRole");
        set_flash('success', 'Role updated.');
    }
    redirect('admin/manage_users.php');
}

// ---- Add staff/admin account ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_staff'])) {
    verify_csrf('admin/manage_users.php');
    $first_name = clean($conn, $_POST['first_name']);
    $last_name  = clean($conn, $_POST['last_name']);
    $email      = clean($conn, $_POST['email']);
    $role       = clean($conn, $_POST['role']);
    $password   = $_POST['password'];

    $check = $conn->prepare("SELECT user_id FROM users WHERE email=?");
    $check->bind_param('s', $email); $check->execute();
    if ($check->get_result()->num_rows > 0) {
        set_flash('danger', 'Email already registered.');
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("INSERT INTO users (first_name, last_name, email, password, role, status, email_verified, id_status) VALUES (?,?,?,?,?,'active',1,'approved')");
        $stmt->bind_param('sssss', $first_name, $last_name, $email, $hash, $role);
        $stmt->execute();
        log_activity($conn, $_SESSION['user_id'], "Created $role account: $email");
        set_flash('success', 'Account created.');
    }
    redirect('admin/manage_users.php');
}

$search = trim($_GET['q'] ?? '');
$sql = "SELECT * FROM users WHERE 1=1";
$params = []; $types = '';
if ($search) {
    $sql .= " AND (first_name LIKE ? OR last_name LIKE ? OR email LIKE ? OR phone LIKE ?)";
    $like = "%$search%";
    array_push($params, $like, $like, $like, $like);
    $types .= 'ssss';
}
$sql .= " ORDER BY (id_status='pending') DESC, created_at DESC";

$perPage = 20;
$page = max(1, (int) ($_GET['page'] ?? 1));

$countSql = str_replace("SELECT * FROM users", "SELECT COUNT(*) AS c FROM users", $sql);
$countSql = preg_replace('/ORDER BY.*$/', '', $countSql);
$countStmt = $conn->prepare($countSql);
if ($params) $countStmt->bind_param($types, ...$params);
$countStmt->execute();
$total = $countStmt->get_result()->fetch_assoc()['c'];
$totalPages = max(1, (int) ceil($total / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$sql .= " LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$allParams = $params; $allTypes = $types . 'ii';
$allParams[] = $perPage; $allParams[] = $offset;
$stmt->bind_param($allTypes, ...$allParams);
$stmt->execute();
$users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$page_title = "Manage Users";
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <h4 class="fw-bold mb-0"><i class="bi bi-people"></i> Manage Residents &amp; Staff</h4>
  <button class="btn btn-brand" data-bs-toggle="modal" data-bs-target="#addStaffModal"><i class="bi bi-person-plus"></i> Add Staff/Admin</button>
</div>

<form method="GET" class="row g-2 mb-3">
  <div class="col-md-4">
    <input type="text" name="q" class="form-control" placeholder="Search name, email, or mobile..." value="<?= htmlspecialchars($search) ?>">
  </div>
  <div class="col-md-2"><button class="btn btn-brand w-100">Search</button></div>
</form>

<div class="card p-3">
  <div class="table-responsive">
    <table class="table align-middle">
      <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Email (optional)</th><th>Valid ID (required)</th><th>Joined</th><th>Action</th></tr></thead>
      <tbody>
      <?php if (count($users) === 0): ?>
        <tr><td colspan="8" class="text-center text-muted py-3">No accounts found.</td></tr>
      <?php endif; ?>
      <?php foreach ($users as $u): ?>
        <tr>
          <td><?= htmlspecialchars($u['first_name'].' '.$u['last_name']) ?></td>
          <td class="small"><?= htmlspecialchars($u['email'] ?? '—') ?><?php if (!empty($u['phone'])): ?><br><span class="text-muted"><i class="bi bi-telephone"></i> <?= htmlspecialchars($u['phone']) ?></span><?php endif; ?></td>
          <td><span class="badge bg-<?= $u['role']==='admin'?'dark':($u['role']==='staff'?'info':'secondary') ?>"><?= ucfirst($u['role']) ?></span></td>
          <td><?= $u['status']==='active' ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-danger">Disabled</span>' ?></td>
          <td><?= $u['email_verified'] ? '<span class="badge bg-success">Verified</span>' : '<span class="badge bg-warning text-dark">Unverified</span>' ?></td>
          <td>
            <?php if ($u['id_status'] === 'approved'): ?>
              <span class="badge bg-success">Approved</span>
            <?php elseif ($u['id_status'] === 'rejected'): ?>
              <span class="badge bg-danger">Rejected</span>
            <?php else: ?>
              <span class="badge bg-warning text-dark">Pending</span>
            <?php endif; ?>
          </td>
          <td class="small"><?= date('M d, Y', strtotime($u['created_at'])) ?></td>
          <td class="d-flex flex-wrap gap-1">
            <?php if ($u['valid_id_path']): ?>
              <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#reviewIdModal<?= $u['user_id'] ?>">
                Review ID
              </button>
            <?php endif; ?>

            <?php if (!$u['email_verified']): ?>
              <form method="POST" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
                <button type="submit" name="verify_email" class="btn btn-sm btn-outline-primary confirm-action" data-confirm="Mark this email as verified? This is optional and doesn't affect login — only ID approval does.">
                  Verify Email
                </button>
              </form>
            <?php endif; ?>

            <?php if ($u['role'] === 'resident'): ?>
              <button class="btn btn-sm btn-outline-dark" data-bs-toggle="modal" data-bs-target="#resetPwModal<?= $u['user_id'] ?>">Reset Password</button>
            <?php endif; ?>

            <?php if ($u['user_id'] !== (int) $_SESSION['user_id']): ?>
              <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#roleModal<?= $u['user_id'] ?>">Change Role</button>
            <?php endif; ?>

            <form method="POST" class="d-inline">
              <?= csrf_field() ?>
              <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
              <button type="submit" name="toggle_status" class="btn btn-sm btn-outline-<?= $u['status']==='active'?'danger':'success' ?> confirm-action" data-confirm="<?= $u['status']==='active' ? 'Disable this account?' : 'Re-activate this account?' ?>">
                <?= $u['status']==='active' ? 'Disable' : 'Activate' ?>
              </button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php render_pagination($page, $totalPages); ?>
</div>

<!-- Review ID modals, rendered outside the table so the HTML stays valid -->
<?php foreach ($users as $u): if (!$u['valid_id_path']) continue; ?>
  <div class="modal fade" id="reviewIdModal<?= $u['user_id'] ?>" tabindex="-1">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Review ID — <?= htmlspecialchars($u['first_name'].' '.$u['last_name']) ?></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <p class="small text-muted mb-2">Compare this photo against the name and details this resident registered with (<?= htmlspecialchars(contact_display($u['email'], $u['phone'])) ?>).</p>
          <img src="<?= BASE_URL ?>view_id.php?user_id=<?= $u['user_id'] ?>" alt="Uploaded ID" class="img-fluid rounded border mb-3" style="max-height:420px;">

          <?php if ($u['id_status'] === 'rejected' && $u['id_review_notes']): ?>
            <div class="alert alert-danger small">Previously rejected — reason: <?= htmlspecialchars($u['id_review_notes']) ?></div>
          <?php endif; ?>

          <div class="row g-2">
            <div class="col-md-6">
              <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
                <button type="submit" name="approve_id" class="btn btn-success w-100 confirm-action" data-confirm="Approve this ID? The resident will be able to log in right away — email verification is not required.">
                  <i class="bi bi-check-circle"></i> Approve ID
                </button>
              </form>
            </div>
            <div class="col-md-6">
              <form method="POST" class="d-flex gap-1">
                <?= csrf_field() ?>
                <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
                <input type="text" name="reject_reason" class="form-control form-control-sm" placeholder="Reason (optional)">
                <button type="submit" name="reject_id" class="btn btn-outline-danger flex-shrink-0 confirm-action" data-confirm="Reject this ID?">
                  Reject
                </button>
              </form>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        </div>
      </div>
    </div>
  </div>
<?php endforeach; ?>

<!-- Reset password modals, rendered outside the table so the HTML stays valid -->
<?php foreach ($users as $u): if ($u['role'] !== 'resident') continue; ?>
  <div class="modal fade" id="resetPwModal<?= $u['user_id'] ?>" tabindex="-1">
    <div class="modal-dialog">
      <form method="POST" class="modal-content">
        <?= csrf_field() ?>
        <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
        <div class="modal-header"><h5 class="modal-title">Reset Password — <?= htmlspecialchars($u['first_name'].' '.$u['last_name']) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <p class="small text-muted">Set a temporary password, then tell the resident in person. Only do this after confirming who they are (e.g. by checking their ID at the counter). This also clears any login lockout.</p>
          <label class="form-label">Temporary Password</label>
          <input type="text" name="new_password" class="form-control" minlength="8" required autocomplete="off">
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" name="admin_reset_password" class="btn btn-brand">Set Password</button></div>
      </form>
    </div>
  </div>
<?php endforeach; ?>

<!-- Change Role modals, rendered outside the table so the HTML stays valid -->
<?php foreach ($users as $u): if ($u['user_id'] === (int) $_SESSION['user_id']) continue; ?>
  <div class="modal fade" id="roleModal<?= $u['user_id'] ?>" tabindex="-1">
    <div class="modal-dialog">
      <form method="POST" class="modal-content">
        <?= csrf_field() ?>
        <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
        <div class="modal-header"><h5 class="modal-title">Change Role — <?= htmlspecialchars($u['first_name'].' '.$u['last_name']) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <p class="small text-muted">Currently: <strong><?= ucfirst($u['role']) ?></strong>. Promoting to Staff or Admin automatically marks the account as email-verified and ID-approved, since staff/admin accounts are vouched for internally rather than through resident self-registration.</p>
          <label class="form-label">New Role</label>
          <select name="new_role" class="form-select">
            <option value="resident" <?= $u['role']==='resident'?'selected':'' ?>>Resident</option>
            <option value="staff" <?= $u['role']==='staff'?'selected':'' ?>>Staff</option>
            <option value="admin" <?= $u['role']==='admin'?'selected':'' ?>>Admin</option>
          </select>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" name="change_role" class="btn btn-brand confirm-action" data-confirm="Change this account's role?">Save Role</button></div>
      </form>
    </div>
  </div>
<?php endforeach; ?>

<div class="modal fade" id="addStaffModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h5 class="modal-title">Add Staff / Admin Account</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-2">
          <div class="col-6 mb-2"><label class="form-label">First Name</label><input type="text" name="first_name" class="form-control" required></div>
          <div class="col-6 mb-2"><label class="form-label">Last Name</label><input type="text" name="last_name" class="form-control" required></div>
        </div>
        <div class="mb-2"><label class="form-label">Email</label><input type="email" name="email" class="form-control" required></div>
        <div class="mb-2"><label class="form-label">Role</label>
          <select name="role" class="form-select">
            <option value="staff">Staff</option>
            <option value="admin">Admin</option>
          </select>
        </div>
        <div class="mb-2"><label class="form-label">Temporary Password</label><input type="password" name="password" class="form-control" required minlength="8"></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" name="add_staff" class="btn btn-brand">Create Account</button></div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
