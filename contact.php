<?php
require_once __DIR__ . '/includes/auth.php';
// Logged-in residents use the Services page as their home; these are public-only pages.
if (is_logged_in() && !is_internal()) redirect(role_home());
// Public page — accessible whether logged in or not, resident or admin.

ensure_contact_message_columns($conn);
$old = ['name' => '', 'email' => '', 'phone' => '', 'subject' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
    verify_csrf('contact.php');
    $name    = clean($conn, $_POST['name'] ?? '');
    $email   = trim(clean($conn, $_POST['email'] ?? ''));
    $phone   = trim(clean($conn, $_POST['phone'] ?? ''));
    $subject = clean($conn, $_POST['subject'] ?? '');
    $message = clean($conn, $_POST['message'] ?? '');
    $old = ['name' => $name, 'email' => $email, 'phone' => $phone, 'subject' => $subject];

    // Spam protection: a hidden field no human sees (bots that auto-fill
    // every input will fill this), plus a minimum time-to-submit check
    // (scripted bots usually submit instantly). Fail silently — pretend
    // success — so bots don't learn to adapt and keep trying.
    $honeypot = trim($_POST['hp_extra_info'] ?? '');
    $renderedAt = (int) ($_POST['form_rendered_at'] ?? 0);
    $submittedTooFast = ($renderedAt > 0) && (time() - $renderedAt < 2);

    if ($honeypot !== '' || $submittedTooFast) {
        error_log('Contact form dropped as spam (' . ($honeypot !== '' ? 'honeypot filled' : 'submitted too fast') . ')');
        set_flash('success', "Thank you, $name! Your message has been received. Barangay staff will get back to you soon.");
        redirect('contact.php');
    }

    $errors = [];
    if ($name === '') $errors[] = 'Please enter your name.';
    $phoneDigits = preg_replace('/\D/', '', $phone);
    if ($email === '' && $phone === '') {
        $errors[] = 'Please give us an email address or a mobile number so we can reply to you.';
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
    if ($phone !== '' && (strlen($phoneDigits) < 10 || strlen($phoneDigits) > 13)) $errors[] = 'Please enter a valid mobile number (e.g. 09171234567).';
    if ($message === '') $errors[] = 'Please enter your message.';

    if (empty($errors)) {
        $emailDb = ($email === '') ? null : $email;
        $phoneDb = ($phone === '') ? null : $phone;
        try {
            $stmt = $conn->prepare("INSERT INTO contact_messages (name, email, phone, subject, message) VALUES (?,?,?,?,?)");
            $stmt->bind_param('sssss', $name, $emailDb, $phoneDb, $subject, $message);
            $stmt->execute();
        } catch (Throwable $e) {
            error_log('Contact message save failed: ' . $e->getMessage());
            set_flash('danger', 'Sorry, your message could not be saved. Please try again, or call the barangay office.');
            redirect('contact.php');
        }
        set_flash('success', "Thank you, $name! Your message has been received. Barangay staff will get back to you soon.");
        redirect('contact.php');
    } else {
        set_flash('danger', implode(' ', $errors));
    }
}

$page_title = "Contact Us";
include __DIR__ . '/includes/header.php';
?>

<div class="contact-hero text-center mb-4">
  <h1>Contact Us</h1>
  <p>Have questions about our services or barangay documents? Send us a message below —<br class="d-none d-md-block">our staff will get back to you.</p>
</div>

<div class="row g-4 justify-content-center">
  <div class="col-lg-6">
    <div class="contact-card contact-form-card h-100">
      <form method="POST" action="contact.php">
        <?= csrf_field() ?>
        <input type="hidden" name="form_rendered_at" value="<?= time() ?>">
        <div class="hp-field" aria-hidden="true">
          <label for="hp_extra_info">Leave this field empty</label>
          <input type="text" id="hp_extra_info" name="hp_extra_info" tabindex="-1" autocomplete="new-password" data-lpignore="true" data-1p-ignore>
        </div>
        <div class="mb-3">
          <label class="form-label">Your Name</label>
          <input type="text" name="name" class="form-control" required value="<?= htmlspecialchars($old['name']) ?>">
        </div>
        <div class="mb-3">
          <label class="form-label">Your Email <span class="text-muted">(optional)</span></label>
          <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($old['email']) ?>">
        </div>
        <div class="mb-3">
          <label class="form-label">Your Mobile Number <span class="text-muted">(optional)</span></label>
          <input type="text" name="phone" class="form-control" inputmode="tel" placeholder="09XX XXX XXXX" value="<?= htmlspecialchars($old['phone']) ?>">
          <small class="text-muted">Give at least one. If you give an email, we'll reply by email; if you only give a mobile number, our staff will text you.</small>
        </div>
        <div class="mb-3">
          <label class="form-label">Subject</label>
          <input type="text" name="subject" class="form-control" value="<?= htmlspecialchars($old['subject']) ?>">
        </div>
        <div class="mb-3">
          <label class="form-label">Your Message</label>
          <textarea name="message" class="form-control" rows="5" required></textarea>
        </div>
        <button type="submit" name="send_message" class="btn btn-brand w-100 py-2 fw-bold">Send Message</button>
      </form>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="contact-card h-100">
      <ul class="contact-info-list">
        <li>
          <i class="bi bi-geo-alt-fill"></i>
          <span>V. Fabella near corner P. Martinez, Mandaluyong, Philippines, 1550</span>
        </li>
        <?php if (defined('BARANGAY_OFFICE_HOURS') && BARANGAY_OFFICE_HOURS !== ''): ?>
        <li>
          <i class="bi bi-clock-fill"></i>
          <span>Office hours: <?= htmlspecialchars(BARANGAY_OFFICE_HOURS) ?></span>
        </li>
        <?php endif; ?>
        <li>
          <i class="bi bi-telephone-fill"></i>
          <a href="tel:+63025353992">(02) 535 3992</a>
        </li>
        <li>
          <i class="bi bi-envelope-fill"></i>
          <a href="mailto:brgydaangbakal@gmail.com">brgydaangbakal@gmail.com</a>
        </li>
        <li>
          <i class="bi bi-globe2"></i>
          <a href="http://mandaluyong.gov.ph/" target="_blank" rel="noopener">mandaluyong.gov.ph</a>
        </li>
        <li>
          <i class="bi bi-folder-fill"></i>
          <a href="https://drive.google.com/drive/folders/1I8V09IUgzBpZDv-iRUiuBmYk9_0wA7Lt" target="_blank" rel="noopener">Brgy Daang Bakal Info (Drive)</a>
        </li>
      </ul>

      <div class="map-wrapper">
        <a class="map-open-btn" target="_blank" rel="noopener"
           href="https://www.bing.com/maps/default.aspx?v=2&pc=FACEBK&mid=8100&where1=%0AV.%20Fabella%20near%20corner%20P.%20Martinez%20%2C%20Mandaluyong%2C%20Philippines%2C%201550&FORM=FBKPL1&mkt=en-US">
          <i class="bi bi-box-arrow-up-right"></i> Open in Maps
        </a>
        <iframe
          title="Barangay Daang-Bakal location map"
          src="https://www.openstreetmap.org/export/embed.html?bbox=121.0260%2C14.5840%2C121.0380%2C14.5920&layer=mapnik&marker=14.5880%2C121.0320"
          width="100%" height="380" style="border:0; display:block;" loading="lazy">
        </iframe>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
