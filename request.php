<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/request_forms.php';
require_once __DIR__ . '/includes/booking.php';
require_login();
if (is_internal()) redirect(role_home());

$uid   = $_SESSION['user_id'];
$forms = request_forms();
ensure_form_data_column($conn);

// Which form is open? (?form=clearance | indigency | jobseeker | blotter | facility)
$formKey = $_POST['form_key'] ?? ($_GET['form'] ?? '');
$isFacility = ($formKey === 'facility');
if (!$isFacility && !isset($forms[$formKey])) $formKey = '';

$errors = [];
$old = [];
// Links from the Services page can pre-select the type of certification (?form=clearance&type=...).
$certTypeByKey = [
    'residence'  => 'Barangay Clearance / Certificate of Residency',
    'good_moral' => 'Certificate of Good Standing / Good Moral Character',
    'no_case'    => 'Certificate of No Pending Case',
    'employment' => 'Certificate of Employment (Local / Abroad)',
    'enrollment' => 'Certificate of Enrollment',
    'indigency'  => 'Certificate of Indigency',
    'solo_parent'=> 'Certificate of Solo Parent',
    'senior'     => 'Certificate of Senior Citizen',
];
if ($formKey === 'clearance' && isset($certTypeByKey[$_GET['type'] ?? ''])) {
    $old['cert_type'] = $certTypeByKey[$_GET['type']];
}
$hasPost = false;

// ---------------------------------------------------------------
// Submit a document-type form (clearance, indigency, jobseeker, blotter)
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_form']) && isset($forms[$formKey])) {
    verify_csrf('request.php');
    $def = $forms[$formKey];
    $hasPost = true;
    $old = $_POST;

    $service = ensure_form_service($conn, $def);
    if (!$service || !(int) $service['is_active']) {
        $errors[] = 'This service is currently unavailable. Please check back later or visit the barangay office.';
    }

    [$pairs, $values] = validate_request_form($def, $_POST, $errors);

    if (empty($errors)) {
        $ref = generate_reference($conn, $def['prefix'], 'document_requests', 'reference_no');
        $purpose = mb_substr($def['purpose']($values), 0, 200);
        $notes = '';
        $json = json_encode([
            'form'      => $formKey,
            'title'     => $def['title'],
            'submitted' => date('Y-m-d H:i:s'),
            'fields'    => $pairs,
        ], JSON_UNESCAPED_UNICODE);
        $serviceId = (int) $service['service_id'];

        $stmt = $conn->prepare("INSERT INTO document_requests (reference_no, user_id, service_id, purpose, additional_notes, form_data)
            VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param('siisss', $ref, $uid, $serviceId, $purpose, $notes, $json);
        if ($stmt->execute()) {
            $newId = $stmt->insert_id;
            log_activity($conn, $uid, "Submitted {$def['short']} form (ref: $ref)");

            // Tracking timeline + tell admin/staff who filed it.
            record_status_history($conn, 'document', $newId, 'pending', 'Request submitted', $uid);
            $who = notif_user_name($conn, $uid);
            $q = '?q=' . urlencode($ref);
            notify_internal($conn, 'new_document',
                'New request: ' . $def['short'],
                "$who filed a {$def['short']} request ($ref).",
                'admin/manage_requests.php' . $q,
                'staff/requests.php' . $q);
            email_new_submission($conn, 'document', $newId);

            set_flash('success', "Your {$def['short']} form was submitted! Reference number: $ref. Track it under My Transactions.");
            redirect('request.php');
        }
        $errors[] = 'Failed to submit the form. Please try again.';
    }
}

// ---------------------------------------------------------------
// Submit a facility booking
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_booking'])) {
    verify_csrf('request.php');
    $hasPost = true;
    $old = $_POST;

    $facility_id  = (int) $_POST['facility_id'];
    $event_name   = clean($conn, $_POST['event_name'] ?? '');
    $booking_date = clean($conn, $_POST['booking_date'] ?? '');
    $attendees    = (int) ($_POST['attendees'] ?? 0);
    $purpose      = clean($conn, $_POST['purpose'] ?? '');

    $chk = $conn->prepare("SELECT facility_id FROM facilities WHERE facility_id = ? AND is_active = 1");
    $chk->bind_param('i', $facility_id);
    $chk->execute();
    if ($chk->get_result()->num_rows === 0) {
        $errors[] = 'Please choose a facility.';
    }
    if ($event_name === '') {
        $errors[] = 'Event / activity name is required.';
    }
    if ($booking_date === '' || !strtotime($booking_date)) {
        $errors[] = 'Please choose a valid date.';
    } elseif (strtotime($booking_date) < strtotime(date('Y-m-d'))) {
        $errors[] = 'Booking date cannot be in the past.';
    }
    // Whole hours only (e.g. 9 AM to 12 PM); returns "HH:00:00" strings.
    list($start_time, $end_time) = booking_read_hours($_POST, $errors);

    // Check for overlapping approved/pending bookings on the same facility & date
    if (empty($errors)) {
        $conflict = $conn->prepare("SELECT booking_id FROM facility_bookings
            WHERE facility_id = ? AND booking_date = ? AND status IN ('pending','approved')
            AND NOT (end_time <= ? OR start_time >= ?)");
        $conflict->bind_param('isss', $facility_id, $booking_date, $start_time, $end_time);
        $conflict->execute();
        if ($conflict->get_result()->num_rows > 0) {
            $errors[] = 'That facility is already booked (or pending approval) for an overlapping time slot. Please choose another date/time.';
        }
    }

    if (empty($errors)) {
        $ref = generate_reference($conn, 'FAC', 'facility_bookings', 'reference_no');
        $stmt = $conn->prepare("INSERT INTO facility_bookings
            (reference_no, user_id, facility_id, event_name, booking_date, start_time, end_time, attendees, purpose)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param('sisssssis', $ref, $uid, $facility_id, $event_name, $booking_date, $start_time, $end_time, $attendees, $purpose);
        if ($stmt->execute()) {
            $newId = $stmt->insert_id;
            log_activity($conn, $uid, "Booked facility (ref: $ref)");

            // Tracking timeline + tell admin/staff who booked what.
            record_status_history($conn, 'booking', $newId, 'pending', 'Booking submitted', $uid);
            $who = notif_user_name($conn, $uid);
            $fn  = $conn->prepare("SELECT facility_name FROM facilities WHERE facility_id = ?");
            $fn->bind_param('i', $facility_id);
            $fn->execute();
            $facName = ($fn->get_result()->fetch_assoc()['facility_name'] ?? 'a facility');
            $q = '?q=' . urlencode($ref);
            notify_internal($conn, 'new_booking',
                'New facility booking',
                "$who requested $facName on " . date('M d, Y', strtotime($booking_date))
                    . ', ' . booking_fmt_time($start_time) . ' - ' . booking_fmt_time($end_time) . " ($ref).",
                'admin/manage_bookings.php' . $q,
                'staff/bookings.php' . $q);
            email_new_submission($conn, 'booking', $newId);

            set_flash('success', "Booking request submitted! Reference number: $ref. Await approval under My Transactions.");
            redirect('request.php');
        }
        $errors[] = 'Failed to submit booking. Please try again.';
    }
    $isFacility = true;
    $formKey = 'facility';
}

// ---------------------------------------------------------------
// Data for display
// ---------------------------------------------------------------
$u = $conn->prepare("SELECT first_name, middle_name, last_name, address, birthdate, sex, civil_status, phone, valid_id_path, id_status FROM users WHERE user_id = ?");
$u->bind_param('i', $uid);
$u->execute();
$me = $u->get_result()->fetch_assoc() ?: [];
$prefill = request_prefill($me);

$facilities = $conn->query("SELECT * FROM facilities WHERE is_active = 1 ORDER BY facility_name")->fetch_all(MYSQLI_ASSOC);

$page_title = $formKey ? ($isFacility ? 'Facility Booking' : $forms[$formKey]['short']) : 'Request a Service';
include __DIR__ . '/includes/header.php';
?>

<?php if ($errors): ?>
  <div class="alert alert-danger">
    <strong>Please fix the following:</strong>
    <ul class="mb-0">
      <?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<?php if ($formKey === ''): ?>

  <!-- ======================= HUB: choose a form ======================= -->
  <h4 class="fw-bold mb-1"><i class="bi bi-grid"></i> Request a Service</h4>
  <p class="text-muted mb-4">Choose what you need and fill out the form online. Fees (if any) are payable on-site when you claim your document. Track everything under My Transactions.</p>

  <div class="row g-3">
    <?php foreach ($forms as $key => $def):
      if (!empty($def['hidden'])) continue;
      $svc = ensure_form_service($conn, $def);
      $available = $svc && (int) $svc['is_active'];
    ?>
      <div class="col-md-6 col-lg-4">
        <div class="card service-card p-3 h-100">
          <div class="icon-circle mb-2"><i class="bi <?= $def['icon'] ?>"></i></div>
          <h6 class="fw-bold"><?= htmlspecialchars($def['short']) ?></h6>
          <p class="small text-muted"><?= htmlspecialchars($def['summary']) ?></p>
          <?php if ($svc): ?>
            <p class="small mb-3">
              <strong>Processing:</strong> <?= (int) $svc['processing_days'] ?> working day(s) &middot;
              <strong>Fee:</strong> <?= $svc['fee'] > 0 ? '₱' . number_format($svc['fee'], 2) . ' (on-site)' : 'Free' ?>
            </p>
          <?php endif; ?>
          <?php if ($available): ?>
            <a href="request.php?form=<?= $key ?>" class="btn btn-brand btn-sm mt-auto"><i class="bi bi-pencil-square"></i> Fill Out Form</a>
          <?php else: ?>
            <button class="btn btn-secondary btn-sm mt-auto" disabled>Currently unavailable</button>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>

    <div class="col-md-6 col-lg-4">
      <div class="card service-card p-3 h-100">
        <div class="icon-circle mb-2"><i class="bi bi-building"></i></div>
        <h6 class="fw-bold">Facility Booking</h6>
        <p class="small text-muted">Reserve the hall, covered court or function room for your event.</p>
        <p class="small mb-3"><strong>Approval:</strong> subject to schedule availability.</p>
        <a href="request.php?form=facility" class="btn btn-brand btn-sm mt-auto"><i class="bi bi-calendar-plus"></i> Book a Facility</a>
      </div>
    </div>
  </div>

<?php elseif ($isFacility): ?>

  <!-- ======================= FACILITY BOOKING FORM ======================= -->
  <a href="request.php" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> All services</a>

  <div class="card form-sheet p-4 mt-2">
    <div class="form-letterhead text-center mb-4">
      <img src="<?= BASE_URL ?>assets/images/logo.png" alt="" class="form-letterhead-logo">
      <div class="small text-uppercase text-muted">Republic of the Philippines &middot; City of Mandaluyong</div>
      <div class="fw-bold">Barangay Daang Bakal</div>
      <h5 class="fw-bold mt-3 mb-0">Facility Booking Request Form</h5>
    </div>

    <?php if (empty($facilities)): ?>
      <p class="text-muted mb-0">No facilities are available for booking right now.</p>
    <?php else: ?>
    <div class="mb-3">
      <?php render_resident_id($uid, $me['valid_id_path'] ?? '', $me['id_status'] ?? ''); ?>
      <div class="form-text">This is the ID you registered with. It is sent automatically with your booking request.</div>
    </div>
    <form method="POST" action="request.php?form=facility">
      <?= csrf_field() ?>
      <input type="hidden" name="form_key" value="facility">
      <div class="row g-3">
        <div class="col-12">
          <label class="form-label" for="facility_id">Facility <span class="text-danger">*</span></label>
          <select name="facility_id" id="facility_id" class="form-select" required>
            <option value="">-- Select a facility --</option>
            <?php foreach ($facilities as $f): ?>
              <option value="<?= (int) $f['facility_id'] ?>"
                data-location="<?= htmlspecialchars($f['location'] ?? '') ?>"
                data-capacity="<?= (int) $f['capacity'] ?>"
                data-rules="<?= htmlspecialchars($f['rules'] ?? '') ?>"
                data-desc="<?= htmlspecialchars($f['description'] ?? '') ?>"
                <?= ((int) ($old['facility_id'] ?? 0) === (int) $f['facility_id']) ? 'selected' : '' ?>>
                <?= htmlspecialchars($f['facility_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <div id="facilityInfo" class="alert alert-light border small mt-2 mb-0 d-none"></div>
        </div>
        <div class="col-12">
          <label class="form-label" for="event_name">Event / Activity Name <span class="text-danger">*</span></label>
          <input type="text" name="event_name" id="event_name" class="form-control" required maxlength="150" value="<?= htmlspecialchars($old['event_name'] ?? '') ?>">
        </div>
        <?php booking_render_fields($old, '#facility_id'); ?>
        <div class="col-md-6">
          <label class="form-label" for="attendees">Expected Attendees</label>
          <input type="number" name="attendees" id="attendees" class="form-control" min="1" value="<?= htmlspecialchars($old['attendees'] ?? '') ?>">
        </div>
        <div class="col-12">
          <label class="form-label" for="purpose">Purpose</label>
          <textarea name="purpose" id="purpose" class="form-control" rows="2"><?= htmlspecialchars($old['purpose'] ?? '') ?></textarea>
        </div>
      </div>
      <button type="submit" name="submit_booking" class="btn btn-brand w-100 mt-4">Submit Booking Request</button>
    </form>
    <?php endif; ?>
  </div>

<?php else:
  $def = $forms[$formKey];
  $svc = ensure_form_service($conn, $def);
  $available = $svc && (int) $svc['is_active'];
?>

  <!-- ======================= BUILT-IN FORM ======================= -->
  <a href="request.php" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> All services</a>

  <div class="card form-sheet p-4 mt-2">
    <div class="form-letterhead text-center mb-4">
      <img src="<?= BASE_URL ?>assets/images/logo.png" alt="" class="form-letterhead-logo">
      <div class="small text-uppercase text-muted">Republic of the Philippines &middot; City of Mandaluyong</div>
      <div class="fw-bold">Barangay Daang Bakal</div>
      <h5 class="fw-bold mt-3 mb-1"><?= htmlspecialchars($def['title']) ?></h5>
      <div class="text-muted small"><?= htmlspecialchars($def['title_fil']) ?></div>
    </div>

    <?php if (!$available): ?>
      <div class="alert alert-warning mb-0">This service is currently unavailable. Please check back later or visit the barangay office.</div>
    <?php else: ?>

      <div class="alert alert-light border small">
        <strong>Requirements (Mga Kailangan):</strong>
        <ul class="mb-1 mt-1">
          <?php foreach ($def['requirements'] as $r): ?><li><?= htmlspecialchars($r) ?></li><?php endforeach; ?>
        </ul>
        <span class="text-muted">Bring the original copies when you visit the barangay hall. Some fields are filled in from your profile — please check that they are correct.</span>
      </div>

      <div class="mb-3">
        <?php render_resident_id($uid, $me['valid_id_path'] ?? '', $me['id_status'] ?? ''); ?>
        <div class="form-text">This is the ID you registered with. It is sent automatically with your request, so you don't need to upload it again.</div>
      </div>

      <form method="POST" action="request.php?form=<?= htmlspecialchars($formKey) ?>" id="builtInForm">
        <?= csrf_field() ?>
        <input type="hidden" name="form_key" value="<?= htmlspecialchars($formKey) ?>">
        <?php render_request_fields($def, $old, $prefill, $hasPost); ?>
        <button type="submit" name="submit_form" class="btn btn-brand w-100 mt-4"><i class="bi bi-send"></i> Submit Form</button>
      </form>

    <?php endif; ?>
  </div>

<?php endif; ?>

<?php if ($isFacility && !empty($facilities)) booking_render_assets($conn); ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
  // Live hints under selects (e.g. which document to bring for each type of assistance).
  document.querySelectorAll('select[data-hints]').forEach(function (sel) {
    var hints = JSON.parse(sel.getAttribute('data-hints'));
    var out = document.getElementById(sel.getAttribute('data-hint-target'));
    function show() { out.textContent = hints[sel.value] || ''; }
    sel.addEventListener('change', show);
    show();
  });

  // Fill the blanks in the Oath of Undertaking as the person types.
  var form = document.getElementById('builtInForm');
  if (form) {
    form.querySelectorAll('[data-bind]').forEach(function (span) {
      var input = form.elements[span.getAttribute('data-bind')];
      if (!input) return;
      var blank = span.textContent;
      function sync() { span.textContent = input.value.trim() || blank; }
      input.addEventListener('input', sync);
      sync();
    });
  }

  // Facility details panel.
  var fac = document.getElementById('facility_id');
  var info = document.getElementById('facilityInfo');
  if (fac && info) {
    var att = document.getElementById('attendees');
    function showFacility() {
      var o = fac.options[fac.selectedIndex];
      if (!o || !o.value) { info.classList.add('d-none'); return; }
      info.classList.remove('d-none');
      info.innerHTML = '';
      [['Description', o.dataset.desc], ['Location', o.dataset.location], ['Capacity', o.dataset.capacity + ' pax'], ['Rules', o.dataset.rules]]
        .forEach(function (row) {
          if (!row[1]) return;
          var p = document.createElement('div');
          var b = document.createElement('strong'); b.textContent = row[0] + ': ';
          p.appendChild(b); p.appendChild(document.createTextNode(row[1]));
          info.appendChild(p);
        });
      if (att && o.dataset.capacity) att.max = o.dataset.capacity;
    }
    fac.addEventListener('change', showFacility);
    showFacility();
  }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
