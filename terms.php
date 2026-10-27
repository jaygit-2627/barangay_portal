<?php
require_once __DIR__ . '/includes/auth.php';
// Public page — anyone can read the Terms & Conditions / Privacy Notice,
// whether or not they're registering right now.

$page_title = "Terms & Conditions";
include __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-8">
    <div class="contact-hero text-center mb-4">
      <h1>Terms &amp; Conditions</h1>
      <p>Please read this before creating an account or using the portal.</p>
    </div>

    <div class="contact-card">
      <?php include __DIR__ . '/includes/terms_content.php'; ?>
    </div>

    <p class="text-center text-muted small mt-4">
      Questions about this notice? <a href="<?= BASE_URL ?>contact.php">Contact the barangay office</a>.
    </p>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
