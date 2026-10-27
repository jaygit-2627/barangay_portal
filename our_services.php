<?php
require_once __DIR__ . '/includes/auth.php';
// Public page — anyone can browse the services. (request.php is the
// logged-in resident page where the built-in forms are filled out.)

$services = $conn->query("SELECT * FROM document_services WHERE is_active = 1 ORDER BY service_name")->fetch_all(MYSQLI_ASSOC);
$facilities = $conn->query("SELECT * FROM facilities WHERE is_active = 1 ORDER BY facility_name")->fetch_all(MYSQLI_ASSOC);

$isResident = is_logged_in() && !is_internal();

/** Picks a fitting icon from the service name; falls back to a generic document icon. */
function svc_icon($name) {
    $map = [
        'clearance'  => 'bi-shield-check',
        'indigency'  => 'bi-heart-pulse',
        'residency'  => 'bi-house-door',
        'business'   => 'bi-briefcase',
        'moral'      => 'bi-award',
        'job seeker' => 'bi-person-workspace',
        'jobseeker'  => 'bi-person-workspace',
    ];
    foreach ($map as $keyword => $icon) {
        if (stripos($name, $keyword) !== false) return $icon;
    }
    return 'bi-file-earmark-check';
}

/** The requirements column is a comma-separated string; turn it into a clean list. */
function svc_requirements($text) {
    return preg_split('/\s*,\s*/', trim((string) $text), -1, PREG_SPLIT_NO_EMPTY);
}

$requestUrl = $isResident ? BASE_URL . 'request.php' : BASE_URL . 'index.php#login';
$requestLabel = $isResident ? 'Request this document' : 'Log in to request';

$page_title = "Our Services";
include __DIR__ . '/includes/header.php';
?>

<!-- ============== HERO ============== -->
<section class="svc-hero">
  <span class="svc-eyebrow">BARANGAY DAANG-BAKAL E-SERVICES</span>
  <h1>Our Services</h1>
  <p>Everything you can request or reserve from the barangay, with the requirements, processing time, and fees spelled out — so you know exactly what to bring before you go.</p>

  <div class="svc-search">
    <i class="bi bi-search"></i>
    <input type="text" id="svcSearch" class="form-control" placeholder="Search services, e.g. clearance, court, hall…" autocomplete="off">
  </div>

  <div class="svc-chips">
    <a href="#documents"><i class="bi bi-file-earmark-text"></i> <?= count($services) ?> document services</a>
    <a href="#facilities"><i class="bi bi-building"></i> <?= count($facilities) ?> facilities</a>
    <a href="#how-it-works"><i class="bi bi-signpost-split"></i> How it works</a>
    <span><i class="bi bi-cash-coin"></i> No online payment</span>
  </div>
</section>

<!-- ============== DOCUMENT SERVICES ============== -->
<section class="svc-section" id="documents">
  <div class="svc-heading">
    <span>REQUEST ONLINE, CLAIM ON-SITE</span>
    <h2>Document Services</h2>
  </div>

  <?php if (count($services) === 0): ?>
    <p class="text-muted">No document services are available right now.</p>
  <?php else: ?>
  <div class="row g-4">
    <?php foreach ($services as $s):
        $reqs = svc_requirements($s['requirements']);
        $days = (int) $s['processing_days'];
        $search = strtolower($s['service_name'] . ' ' . $s['description'] . ' ' . $s['requirements']);
    ?>
      <div class="col-md-6 col-xl-4 svc-item" data-search="<?= htmlspecialchars($search) ?>">
        <article class="svc-card" id="svc-<?= (int) $s['service_id'] ?>">
          <div class="svc-card-top">
            <span class="svc-icon"><i class="bi <?= svc_icon($s['service_name']) ?>"></i></span>
            <h3><?= htmlspecialchars($s['service_name']) ?></h3>
          </div>

          <p class="svc-desc"><?= htmlspecialchars($s['description']) ?></p>

          <div class="svc-meta">
            <div>
              <small>Processing time</small>
              <strong><i class="bi bi-clock"></i> <?= $days ?> working day<?= $days === 1 ? '' : 's' ?></strong>
            </div>
            <div>
              <small>Fee</small>
              <?php if ($s['fee'] > 0): ?>
                <strong><i class="bi bi-cash"></i> ₱<?= number_format($s['fee'], 2) ?> <span class="svc-onsite">paid on-site</span></strong>
              <?php else: ?>
                <strong class="svc-free"><i class="bi bi-gift"></i> Free</strong>
              <?php endif; ?>
            </div>
          </div>

          <?php if ($reqs): ?>
            <div class="svc-reqs">
              <small>What to bring</small>
              <ul>
                <?php foreach ($reqs as $r): ?>
                  <li><i class="bi bi-check2-circle"></i> <?= htmlspecialchars($r) ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>

          <?php
            // Most certificates share one form: the Barangay Certification / Clearance form.
            $n = strtolower($s['service_name']);
            $typeKey = null;
            if (strpos($n, 'indigency') !== false)        $typeKey = 'indigency';
            elseif (strpos($n, 'good moral') !== false)   $typeKey = 'good_moral';
            elseif (strpos($n, 'no pending') !== false)   $typeKey = 'no_case';
            elseif (strpos($n, 'employment') !== false)   $typeKey = 'employment';
            elseif (strpos($n, 'enrollment') !== false)   $typeKey = 'enrollment';
            elseif (strpos($n, 'senior') !== false && strpos($n, 'solo') !== false) $typeKey = '';
            elseif (strpos($n, 'senior') !== false)       $typeKey = 'senior';
            elseif (strpos($n, 'solo') !== false)         $typeKey = 'solo_parent';
            elseif (strpos($n, 'clearance') !== false || strpos($n, 'residency') !== false) $typeKey = 'residence';
            $viaClearance = $typeKey !== null;
            $btnUrl = ($viaClearance && $isResident)
                ? BASE_URL . 'request.php?form=clearance' . ($typeKey !== '' ? '&type=' . $typeKey : '')
                : $requestUrl;
          ?>
          <?php if ($viaClearance): ?>
            <p class="small text-muted mb-2"><i class="bi bi-info-circle"></i> Free. Requested using the Barangay Certification / Clearance form.</p>
          <?php endif; ?>
          <a href="<?= $btnUrl ?>" class="btn btn-brand w-100 mt-auto">
            <?= $requestLabel ?> <i class="bi bi-arrow-right"></i>
          </a>
        </article>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>

<!-- ============== FACILITIES ============== -->
<section class="svc-section" id="facilities">
  <div class="svc-heading">
    <span>RESERVE FOR YOUR EVENT</span>
    <h2>Facility Booking</h2>
  </div>

  <?php if (count($facilities) === 0): ?>
    <p class="text-muted">No facilities are open for booking right now.</p>
  <?php else: ?>
  <div class="row g-4">
    <?php foreach ($facilities as $f):
        $search = strtolower($f['facility_name'] . ' ' . $f['description'] . ' ' . $f['location'] . ' facility booking reserve');
    ?>
      <div class="col-md-6 col-xl-4 svc-item" data-search="<?= htmlspecialchars($search) ?>">
        <article class="svc-card svc-card-facility">
          <div class="svc-card-top">
            <span class="svc-icon svc-icon-green"><i class="bi bi-building"></i></span>
            <h3><?= htmlspecialchars($f['facility_name']) ?></h3>
          </div>

          <p class="svc-desc"><?= htmlspecialchars($f['description']) ?></p>

          <div class="svc-meta">
            <div>
              <small>Capacity</small>
              <strong><i class="bi bi-people"></i> <?= (int) $f['capacity'] ?> people</strong>
            </div>
            <div>
              <small>Location</small>
              <strong><i class="bi bi-geo-alt"></i> <?= htmlspecialchars($f['location'] ?? '—') ?></strong>
            </div>
          </div>

          <?php if (!empty($f['rules'])): ?>
            <div class="svc-reqs">
              <small>House rules</small>
              <p class="svc-rules"><?= htmlspecialchars($f['rules']) ?></p>
            </div>
          <?php endif; ?>

          <a href="<?= $isResident ? BASE_URL . 'request.php?form=facility' : BASE_URL . 'index.php#login' ?>" class="btn btn-brand w-100 mt-auto">
            <?= $isResident ? 'Book this facility' : 'Log in to book' ?> <i class="bi bi-arrow-right"></i>
          </a>
        </article>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>

<div id="svcNoResults" class="text-center text-muted py-5 d-none">
  <i class="bi bi-search" style="font-size:2rem;"></i>
  <p class="mt-2 mb-0">No services match your search. Try a different word.</p>
</div>

<!-- ============== HOW IT WORKS ============== -->
<section class="svc-section" id="how-it-works">
  <div class="svc-heading">
    <span>FOUR SIMPLE STEPS</span>
    <h2>How it works</h2>
  </div>

  <div class="row g-3">
    <div class="col-md-6 col-lg-3">
      <div class="svc-step"><b>1</b>
        <h4>Register</h4>
        <p>Create an account and upload a valid government-issued ID. No email? Your mobile number works too.</p>
      </div>
    </div>
    <div class="col-md-6 col-lg-3">
      <div class="svc-step"><b>2</b>
        <h4>Get approved</h4>
        <p>Barangay staff review your ID and activate your account.</p>
      </div>
    </div>
    <div class="col-md-6 col-lg-3">
      <div class="svc-step"><b>3</b>
        <h4>Submit a request</h4>
        <p>Pick a document or facility, fill in the short form, and get a reference number.</p>
      </div>
    </div>
    <div class="col-md-6 col-lg-3">
      <div class="svc-step"><b>4</b>
        <h4>Pick up at the barangay hall</h4>
        <p>Track the status online. Once it shows Ready for Pickup, bring your valid ID to the barangay hall to claim your document.</p>
      </div>
    </div>
  </div>

  <div class="svc-notice">
    <i class="bi bi-info-circle-fill"></i>
    <div>
      <strong>No online payments.</strong> This portal never asks for card or e-wallet details. Any fee shown above is paid in person at the barangay hall when you claim your document or use a facility.
    </div>
  </div>
</section>

<!-- ============== FAQ ============== -->
<section class="svc-section" id="faq">
  <div class="svc-heading">
    <span>GOOD TO KNOW</span>
    <h2>Frequently asked questions</h2>
  </div>

  <div class="accordion svc-faq" id="faqAccordion">
    <?php
    $faqs = [
        ['Do I need an account to request a document?',
         'Yes. Register with a valid ID so barangay staff can confirm you are a resident. Once your ID is approved, you can log in and submit requests and bookings.'],
        ['I don\'t have an email address. Can I still use the portal?',
         'Yes. Email is optional — you can register and log in with your mobile number instead.'],
        ['How do I pay?',
         'You don\'t pay online. If a document has a fee, you pay it at the barangay hall when you claim it. Free services are marked "Free".'],
        ['How do I know when my document is ready?',
         'Log in and open My Transactions. Every request and booking has a reference number and a live status, from Pending to Ready for Pickup to Released.'],
        ['Can I cancel a request?',
         'Yes, while it is still Pending. Open My Transactions and choose Cancel.'],
    ];
    foreach ($faqs as $i => [$q, $a]): ?>
      <div class="accordion-item">
        <h3 class="accordion-header">
          <button class="accordion-button <?= $i ? 'collapsed' : '' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#faq<?= $i ?>">
            <?= htmlspecialchars($q) ?>
          </button>
        </h3>
        <div id="faq<?= $i ?>" class="accordion-collapse collapse <?= $i ? '' : 'show' ?>" data-bs-parent="#faqAccordion">
          <div class="accordion-body"><?= htmlspecialchars($a) ?></div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- ============== CTA ============== -->
<section class="svc-cta">
  <?php if ($isResident): ?>
    <h2>Ready to get started?</h2>
    <p>Submit a request or check on one you already filed.</p>
    <a href="<?= BASE_URL ?>request.php" class="btn btn-gold btn-lg">Request a document</a>
    <a href="<?= BASE_URL ?>my_requests.php" class="btn btn-outline-light btn-lg">My Transactions</a>
  <?php else: ?>
    <h2>Ready to get started?</h2>
    <p>Create an account and upload your ID — it only takes a few minutes.</p>
    <a href="<?= BASE_URL ?>register.php" class="btn btn-gold btn-lg">Register</a>
    <a href="<?= BASE_URL ?>index.php#login" class="btn btn-outline-light btn-lg">Log in</a>
  <?php endif; ?>
</section>

<script>
// Live search: hide cards that don't match, and show a message if nothing does.
(function () {
  var input = document.getElementById('svcSearch');
  var items = document.querySelectorAll('.svc-item');
  var empty = document.getElementById('svcNoResults');
  if (!input) return;
  input.addEventListener('input', function () {
    var q = input.value.trim().toLowerCase();
    var shown = 0;
    items.forEach(function (el) {
      var match = !q || el.getAttribute('data-search').indexOf(q) !== -1;
      el.classList.toggle('d-none', !match);
      if (match) shown++;
    });
    empty.classList.toggle('d-none', shown !== 0);
  });
})();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
