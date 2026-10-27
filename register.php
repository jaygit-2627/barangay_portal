<?php
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect(role_home());
}

$errors = [];
$old = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('register.php');
    $old = $_POST;

    $first_name   = clean($conn, $_POST['first_name']);
    $last_name    = clean($conn, $_POST['last_name']);
    $middle_name  = clean($conn, $_POST['middle_name'] ?? '');
    $email        = trim(clean($conn, $_POST['email'] ?? ''));
    $phone        = trim(clean($conn, $_POST['phone'] ?? ''));
    $address      = clean($conn, $_POST['address']);
    $birthdate    = clean($conn, $_POST['birthdate']);
    $sex          = clean($conn, $_POST['sex']);
    $civil_status = clean($conn, $_POST['civil_status']);
    $password     = $_POST['password'];
    $confirm      = $_POST['confirm_password'];
    $termsAccepted = isset($_POST['accept_terms']);

    // Optional fields: store NULL when left blank (strict-mode MySQL/MariaDB
    // rejects '' for DATE and ENUM columns and would crash the insert).
    $birthdate    = ($birthdate === '' || !strtotime($birthdate)) ? null : $birthdate;
    $sex          = in_array($sex, ['Male', 'Female'], true) ? $sex : null;
    $civil_status = in_array($civil_status, ['Single', 'Married', 'Widowed', 'Separated'], true) ? $civil_status : null;

    if ($email === '' && $phone === '') {
        $errors[] = "Please provide at least an email address or a mobile number — you'll need one of these to log in.";
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address, or leave it blank if you don't have one.";
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Password and confirmation do not match.';
    }
    if (!$termsAccepted) {
        $errors[] = 'You must read and accept the Terms & Conditions and Privacy Notice before creating an account.';
    }
    if (empty($_FILES['valid_id']) || $_FILES['valid_id']['error'] === UPLOAD_ERR_NO_FILE) {
        $errors[] = 'Please upload a photo of a valid government-issued ID.';
    }

    if (empty($errors) && $email !== '') {
        $stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $errors[] = 'An account with that email already exists.';
        }
    }
    if (empty($errors) && $phone !== '') {
        $stmt = $conn->prepare("SELECT user_id FROM users WHERE phone = ?");
        $stmt->bind_param('s', $phone);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $errors[] = 'An account with that mobile number already exists.';
        }
    }

    $idPath = null;
    if (empty($errors)) {
        $uploadError = null;
        $idPath = handle_image_upload('valid_id', 'valid_ids', $uploadError);
        if ($uploadError) {
            $errors[] = $uploadError;
        } elseif (!$idPath) {
            $errors[] = 'Please upload a photo of a valid government-issued ID.';
        }
    }

    if (empty($errors)) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $token = generate_token();
        // Store NULL (not '') for blank optional fields so the UNIQUE index on
        // email never treats two blank emails as duplicates.
        $emailDb = ($email === '') ? null : $email;
        $phoneDb = ($phone === '') ? null : $phone;
        $stmt = $conn->prepare("INSERT INTO users
            (first_name, last_name, middle_name, email, password, phone, address, birthdate, sex, civil_status,
             role, status, verification_token, verification_sent_at, valid_id_path, id_status, terms_accepted_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'resident', 'active', ?, NOW(), ?, 'pending', NOW())");
        $stmt->bind_param('ssssssssssss', $first_name, $last_name, $middle_name, $emailDb, $hash, $phoneDb, $address, $birthdate, $sex, $civil_status, $token, $idPath);

        if ($stmt->execute()) {
            log_activity($conn, $conn->insert_id, 'Registered a new account');
            // Bell notification for every admin: a new resident is waiting for ID approval.
            notify_admins($conn, 'new_resident', 'New resident to approve',
                trim($first_name . ' ' . $last_name) . ' registered and is waiting for ID approval.',
                'admin/manage_users.php');
            email_new_registration($conn, $first_name, $last_name, $emailDb, $phone);
            // Optional welcome email — only if they actually gave an email.
            if ($emailDb !== null) {
                $verifyLink = site_url('verify_email.php?token=' . $token);

                queue_mail($emailDb, $first_name, 'Welcome to the ' . BARANGAY_NAME . ' portal',
                    mail_welcome_html($first_name, $verifyLink));
            }

            set_flash('success', "Registration successful! A barangay staff member will review your uploaded ID, and you'll be able to log in once it's approved. This is the only step required.");
            redirect('index.php#login');
        } else {
            $errors[] = 'Something went wrong. Please try again.';
        }
    }
}

$page_title = "Register";
include __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-7">
    <div class="card auth-card p-4">
      <h4 class="fw-bold mb-1"><i class="bi bi-person-plus"></i> Resident Registration</h4>
      <p class="text-muted small mb-4">Create an account to request documents and book barangay facilities online. A valid ID is required so barangay staff can confirm you're a resident before your account is activated.</p>

      <?php if ($errors): ?>
        <div class="alert alert-danger">
          <ul class="mb-0">
            <?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <?php $termsAlreadyAccepted = isset($old['accept_terms']); ?>

      <div id="termsStatus" class="alert alert-success py-2 small d-flex align-items-center justify-content-between <?= $termsAlreadyAccepted ? '' : 'd-none' ?>">
        <span><i class="bi bi-check-circle-fill"></i> You have read and accepted the Terms &amp; Conditions and Privacy Notice.</span>
        <a href="#" data-bs-toggle="modal" data-bs-target="#termsModal">Read again</a>
      </div>
      <div id="termsPending" class="alert alert-warning py-2 small <?= $termsAlreadyAccepted ? 'd-none' : '' ?>">
        <i class="bi bi-info-circle"></i> Please read and accept the Terms &amp; Conditions first. The registration form unlocks after you agree.
        <a href="#" data-bs-toggle="modal" data-bs-target="#termsModal">Open Terms &amp; Conditions</a>
      </div>

      <form method="POST" action="register.php" enctype="multipart/form-data" id="registerForm">
        <?= csrf_field() ?>
        <input type="hidden" name="accept_terms" id="acceptTermsField" value="1" <?= $termsAlreadyAccepted ? '' : 'disabled' ?>>
        <fieldset id="registerFields" <?= $termsAlreadyAccepted ? '' : 'disabled' ?>>
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label">First Name *</label>
            <input type="text" name="first_name" class="form-control" required value="<?= htmlspecialchars($old['first_name'] ?? '') ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label">Middle Name</label>
            <input type="text" name="middle_name" class="form-control" value="<?= htmlspecialchars($old['middle_name'] ?? '') ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label">Last Name *</label>
            <input type="text" name="last_name" class="form-control" required value="<?= htmlspecialchars($old['last_name'] ?? '') ?>">
          </div>

          <div class="col-md-6">
            <label class="form-label">Email Address <span class="text-muted">(optional)</span></label>
            <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($old['email'] ?? '') ?>">
            <small class="text-muted">Skip this if you don't have one — you can use your mobile number to log in instead.</small>
          </div>
          <div class="col-md-6">
            <label class="form-label">Mobile Number <span class="text-muted">(required if no email)</span></label>
            <input type="text" name="phone" class="form-control" placeholder="e.g. 09171234567" value="<?= htmlspecialchars($old['phone'] ?? '') ?>">
            <small class="text-muted">Either your email or mobile number can be used to log in.</small>
          </div>

          <div class="col-12">
            <label class="form-label">Complete Address *</label>
            <input type="text" name="address" class="form-control" required placeholder="House No., Street, Purok/Zone" value="<?= htmlspecialchars($old['address'] ?? '') ?>">
          </div>

          <div class="col-md-4">
            <label class="form-label">Birthdate</label>
            <input type="date" name="birthdate" class="form-control" value="<?= htmlspecialchars($old['birthdate'] ?? '') ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label">Sex</label>
            <select name="sex" class="form-select">
              <option value="">-- Select --</option>
              <option value="Male">Male</option>
              <option value="Female">Female</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label">Civil Status</label>
            <select name="civil_status" class="form-select">
              <option value="">-- Select --</option>
              <option value="Single">Single</option>
              <option value="Married">Married</option>
              <option value="Widowed">Widowed</option>
              <option value="Separated">Separated</option>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Password *</label>
            <input type="password" name="password" class="form-control" required minlength="8">
          </div>
          <div class="col-md-6">
            <label class="form-label">Confirm Password *</label>
            <input type="password" name="confirm_password" class="form-control" required minlength="8">
          </div>

          <div class="col-12">
            <label class="form-label">Valid ID showing you live in the barangay or a written proof of residency (like an authorization letter/certification from your landlord). *</label>
            <input type="file" name="valid_id" class="form-control" accept="image/jpeg,image/png,image/webp" required>
            <small class="text-muted">JPG, PNG, or WEBP, max 3MB. Examples: UMID, driver's license, national ID (PhilSys), passport, voter's ID, postal ID, or a barangay ID. A staff member will review this before your account is activated.</small>
          </div>
        </div>

        <button type="submit" class="btn btn-brand w-100 mt-4">Create Account</button>
        </fieldset>
        <p class="text-center small mt-3 mb-0">Already have an account? <a href="index.php#login">Login here</a></p>
      </form>
    </div>
  </div>
</div>

<!-- Terms & Conditions / Privacy Notice modal (must be read before registering) -->
<div class="modal fade" id="termsModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-labelledby="termsModalTitle">
  <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="termsModalTitle"><i class="bi bi-file-text"></i> Terms &amp; Conditions and Privacy Notice</h5>
      </div>
      <div class="modal-body small" id="termsBody">
        <?php include __DIR__ . '/includes/terms_content.php'; ?>
      </div>
      <div class="modal-footer justify-content-between">
        <small class="text-muted" id="termsHint"><i class="bi bi-arrow-down-circle"></i> Scroll to the bottom to enable the Agree button.</small>
        <div class="d-flex gap-2">
          <a href="index.php" class="btn btn-outline-secondary" id="termsDecline">Decline</a>
          <button type="button" class="btn btn-brand" id="termsAgree" disabled>I Have Read &amp; I Agree</button>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var modalEl   = document.getElementById('termsModal');
  var body      = document.getElementById('termsBody');
  var agreeBtn  = document.getElementById('termsAgree');
  var declineBtn= document.getElementById('termsDecline');
  var hint      = document.getElementById('termsHint');
  var fields    = document.getElementById('registerFields');
  var hidden    = document.getElementById('acceptTermsField');
  var okBox     = document.getElementById('termsStatus');
  var pendBox   = document.getElementById('termsPending');
  var accepted  = <?= $termsAlreadyAccepted ? 'true' : 'false' ?>;
  var modal     = new bootstrap.Modal(modalEl);

  function atBottom() {
    return body.scrollTop + body.clientHeight >= body.scrollHeight - 8;
  }
  function refreshAgree() {
    if (accepted || atBottom()) {
      agreeBtn.disabled = false;
      hint.classList.add('d-none');
    }
  }
  function syncMode() {
    if (accepted) {
      agreeBtn.textContent = 'Close';
      declineBtn.classList.add('d-none');
      hint.classList.add('d-none');
      agreeBtn.disabled = false;
    }
  }

  body.addEventListener('scroll', refreshAgree);
  modalEl.addEventListener('shown.bs.modal', function () { syncMode(); refreshAgree(); });

  agreeBtn.addEventListener('click', function () {
    accepted = true;
    fields.disabled = false;
    hidden.disabled = false;
    okBox.classList.remove('d-none');
    pendBox.classList.add('d-none');
    modal.hide();
  });

  // Pop the Terms up first, before the person can fill in the form.
  if (!accepted) { modal.show(); }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
