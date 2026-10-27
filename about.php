<?php
require_once __DIR__ . '/includes/auth.php';
// Logged-in residents use the Services page as their home; these are public-only pages.
if (is_logged_in() && !is_internal()) redirect(role_home());
// Public page — anyone can view it, logged in or not.

$about = [

    'tagline' => 'Serving Barangay Daang-Bakal, Mandaluyong City since 1997.',

    'history' => "[Write 2–4 sentences here: how and when Barangay Daang-Bakal was founded, "
        . "and the story behind the name \"Daang-Bakal\" (railroad). Confirm the 1997 founding "
        . "year shown on the seal with the barangay secretary before publishing.]",

    'mission' => "To be able to actively carry out the mandates and ensures transparency, honesty and efficiency in the delivery of services in the Barangay.",
    'vision'  => "An independent and progressive barangay advocating principles and practices of good governance that helps builds and nurtures honesty and responsibility among it's 
public officials and employees and take appropriate measures to promote transparency in transacting with the public.",

    // What the seal's imagery represents — only fill this in if the barangay
    // has an official explanation; otherwise leave the placeholder text.
    'seal_meaning' => "[Explain what the outer green ring, the gold train, the stars, "
        . "and \"Bravo 9\" represent, if there is an official meaning behind them.]",

    'stats' => [
        ['label' => 'Population',      'value' => '4,699'],
        ['label' => 'Land Area',      'value' => '173,400 sq/m'],
        ['label' => 'Puroks / Zones', 'value' => '14'],
        ['label' => 'Established',    'value' => '1997'],
    ],

    // One entry per official. 'photo' is optional — leave null to show a
    // placeholder avatar with initials instead of a photo.
    'officials' => [
        ['name' => 'Richard "Richie" B. Basig',   'role' => 'Punong Barangay',            'photo' => null],
        ['name' => 'Hermini O. Dela Cruz',            'role' => 'Kagawad — Committee on [___]', 'photo' => null],
        ['name' => 'Angelo Cesar S. Barretto',            'role' => 'Kagawad — Committee on [___]', 'photo' => null],
        ['name' => '[Kagawad Full Name]',            'role' => 'Kagawad — Committee on [___]', 'photo' => null],
        ['name' => 'Aeron James C. Ingua',            'role' => 'Kagawad — Committee on [___]', 'photo' => null],
        ['name' => 'John Paul A. Bolos',            'role' => 'Kagawad — Committee on [___]', 'photo' => null],
	['name' => 'Patrocina E. Claudio',            'role' => 'Kagawad — Committee on [___]', 'photo' => null],
	['name' => 'Joseph S. Porcalla',            'role' => 'Kagawad — Committee on [___]', 'photo' => null],	
	['name' => 'Redd Louise T. Abanes',            'role' => 'Kagawad — Committee on [___]', 'photo' => null],	
        ['name' => 'Shaira Mae P. Gervacio',     'role' => 'SK Chairperson',             'photo' => null],
        ['name' => '[Barangay Secretary Full Name]', 'role' => 'Barangay Secretary',         'photo' => null],
        ['name' => 'Ma. Cecilia B. Tutanes', 'role' => 'Barangay Treasurer',         'photo' => null],
    ],

    // Optional capstone project credits. Set this to [] to hide the section entirely.
    'team' => [
        ['name' => 'Kim Brian Cadiao',    'role' => 'Developer'],
        ['name' => 'Jay Mark Raquel',  'role' => 'Developer'],
        ['name' => 'Menk Andrew Rocero',  'role' => 'Documentation'],
 	['name' => 'Juscen Isaac Bongolan',  'role' => 'Documentation'],	
        ['name' => 'Alvin Certeza', 'role' => 'Capstone Adviser'],
        ['name' => 'Makati Science Technological Institute of the Philippines',  'role' => 'Institution'],
    ],

];

/* ===================================================================== */

/** True if a value still contains an unfilled [placeholder]. */
function abt_is_placeholder($text) {
    return (bool) preg_match('/\[[^\]]*\]/', (string) $text);
}

/** Role text with any unfilled "Committee on [___]" part removed, so visitors never see brackets. */
function abt_clean_role($role) {
    $role = preg_replace('/\s*[—-]\s*Committee on\s*\[[^\]]*\]/u', '', (string) $role);
    return trim(preg_replace('/\s*\[[^\]]*\]/', '', $role));
}

// Hide anything the barangay hasn't filled in yet. The page never shows "[___]" to the public;
// the items simply appear once the real text is entered at the top of this file.
$about['stats'] = array_values(array_filter($about['stats'] ?? [], fn($x) => !abt_is_placeholder($x['value'])));
$about['officials'] = array_values(array_filter($about['officials'] ?? [], fn($o) => !abt_is_placeholder($o['name'])));
foreach ($about['officials'] as &$__o) { $__o['role'] = abt_clean_role($__o['role']); }
unset($__o);
$hasHistory = !abt_is_placeholder($about['history']);

/** Initials fallback avatar for an official with no photo on file. */
function abt_initials($name) {
    $name = trim(preg_replace('/\[.*?\]/', '', $name)); // strip bracket placeholders
    if ($name === '') return '?';
    $parts = preg_split('/\s+/', $name);
    $first = mb_substr($parts[0], 0, 1);
    $last  = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';
    return mb_strtoupper($first . $last);
}

$page_title = "About Us";
include __DIR__ . '/includes/header.php';
?>

<!-- ============== HERO ============== -->
<section class="abt-hero">
  <div class="abt-hero-overlay"></div>
  <div class="abt-hero-content">
    <img src="<?= BASE_URL ?>assets/images/logo.png" alt="Barangay Daang-Bakal Seal" class="abt-hero-seal">
    <span class="abt-eyebrow">WE SERVE AND PROTECT</span>
    <h1>About Barangay Daang-Bakal</h1>
    <p><?= htmlspecialchars($about['tagline']) ?></p>
  </div>
</section>

<!-- ============== ABOUT THE PORTAL ============== -->
<section class="abt-section">
  <div class="row align-items-center g-4">
    <div class="col-lg-6">
      <div class="abt-heading">
        <span>THIS WEBSITE</span>
        <h2>About the E-Services Portal</h2>
      </div>
      <p class="abt-lead">
        This portal lets residents request barangay documents and reserve barangay facilities online,
        without needing to line up just to start a transaction.
      </p>
      <p>
        Create an account with a valid ID, and once a staff member approves it, you can submit document
        requests and facility bookings, track their status with a reference number, and pick up your
        document or attend your reserved facility at the barangay hall. Email is optional — a mobile
        number works just as well for logging in.
      </p>
      <div class="abt-notice">
        <i class="bi bi-shield-check"></i>
        <div><strong>No online payments.</strong> Any applicable fee is paid in person when you claim your document or use a facility — never through this website.</div>
      </div>
      <a href="<?= BASE_URL ?>our_services.php" class="btn btn-brand mt-3">See all services <i class="bi bi-arrow-right"></i></a>
    </div>
    <div class="col-lg-6">
      <div class="abt-portal-card">
        <div class="abt-portal-row"><i class="bi bi-person-vcard"></i><div><strong>Register with a valid ID</strong><span>Email or mobile number — either works.</span></div></div>
        <div class="abt-portal-row"><i class="bi bi-patch-check"></i><div><strong>Get approved by staff</strong><span>An admin verifies your ID before activation.</span></div></div>
        <div class="abt-portal-row"><i class="bi bi-file-earmark-text"></i><div><strong>Request or reserve</strong><span>Documents and facility bookings, tracked online.</span></div></div>
        <div class="abt-portal-row"><i class="bi bi-geo-alt"></i><div><strong>Pick up at the barangay hall</strong><span>Once your request shows Ready for Pickup, go to the barangay hall with your valid ID to claim your document. Any fee is paid there.</span></div></div>
      </div>
    </div>
  </div>
</section>

<!-- ============== MISSION & VISION ============== -->
<section class="abt-section abt-section-tinted">
  <div class="abt-heading abt-heading-center">
    <span>OUR COMMITMENT</span>
    <h2>Mission &amp; Vision</h2>
  </div>
  <div class="row g-4 justify-content-center">
    <div class="col-md-6 col-lg-5">
      <div class="abt-mv-card">
        <i class="bi bi-bullseye"></i>
        <h3>Mission</h3>
        <p><?= nl2br(htmlspecialchars($about['mission'])) ?></p>
      </div>
    </div>
    <div class="col-md-6 col-lg-5">
      <div class="abt-mv-card">
        <i class="bi bi-binoculars"></i>
        <h3>Vision</h3>
        <p><?= nl2br(htmlspecialchars($about['vision'])) ?></p>
      </div>
    </div>
  </div>
</section>

<!-- ============== HISTORY ============== -->
<section class="abt-section">
  <div class="row align-items-center g-4">
    <?php if ($hasHistory): ?>
    <div class="col-lg-5">
      <div class="abt-heading">
        <span>OUR STORY</span>
        <h2>A Brief History</h2>
      </div>
      <p><?= nl2br(htmlspecialchars($about['history'])) ?></p>
    </div>
    <?php endif; ?>
    <div class="<?= $hasHistory ? 'col-lg-7' : 'col-12' ?>">
      <img src="<?= BASE_URL ?>assets/images/cover.png" alt="Barangay Daang-Bakal" class="abt-history-photo">
    </div>
  </div>
</section>

<!-- ============== BARANGAY AT A GLANCE ============== -->
<?php if (!empty($about['stats'])): ?>
<section class="abt-stats">
  <div class="abt-heading abt-heading-center">
    <span>QUICK FACTS</span>
    <h2>Barangay Daang-Bakal at a Glance</h2>
  </div>
  <div class="row g-3">
    <?php foreach ($about['stats'] as $s): ?>
      <div class="col-6 col-lg-3">
        <div class="abt-stat-card">
          <strong><?= htmlspecialchars($s['value']) ?></strong>
          <small><?= htmlspecialchars($s['label']) ?></small>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<!-- ============== OFFICIALS ============== -->
<?php if (!empty($about['officials'])): ?>
<section class="abt-section abt-section-tinted">
  <div class="abt-heading abt-heading-center">
    <span>YOUR LEADERS</span>
    <h2>Barangay Officials</h2>
  </div>
  <div class="row g-4">
    <?php foreach ($about['officials'] as $o): ?>
      <div class="col-6 col-md-4 col-lg-3">
        <div class="abt-official">
          <?php if (!empty($o['photo'])): ?>
            <img src="<?= BASE_URL . htmlspecialchars($o['photo']) ?>" alt="<?= htmlspecialchars($o['name']) ?>" class="abt-official-photo">
          <?php else: ?>
            <div class="abt-official-avatar"><?= htmlspecialchars(abt_initials($o['name'])) ?></div>
          <?php endif; ?>
          <h4><?= htmlspecialchars($o['name']) ?></h4>
          <small><?= htmlspecialchars($o['role']) ?></small>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<!-- ============== PROJECT TEAM (optional) ============== -->
<?php if (!empty($about['team'])): ?>
<section class="abt-section abt-section-tinted">
  <div class="abt-heading abt-heading-center">
    <span>CAPSTONE PROJECT</span>
    <h2>Project Team</h2>
  </div>
  <div class="row g-3 justify-content-center">
    <?php foreach ($about['team'] as $m): ?>
      <div class="col-6 col-md-4 col-lg-2 text-center">
        <div class="abt-team-card">
          <strong><?= htmlspecialchars($m['name']) ?></strong>
          <small><?= htmlspecialchars($m['role']) ?></small>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<!-- ============== DATA PRIVACY NOTE ============== -->
<section class="abt-section">
  <div class="abt-privacy">
    <i class="bi bi-lock"></i>
    <div>
      <strong>Your privacy matters.</strong>
      Personal information and ID photos submitted through this portal are used only to verify residency
      and process your requests, in line with the Data Privacy Act of 2012 (RA 10173). Uploaded IDs are
      never publicly accessible — only authorized barangay staff can view them for verification.
      Read the full <a href="<?= BASE_URL ?>terms.php">Terms &amp; Conditions and Privacy Notice</a> for details.
    </div>
  </div>
</section>

<!-- ============== CTA ============== -->
<section class="abt-cta">
  <h2>Have a question, or ready to get started?</h2>
  <p>Reach out, or create your account today.</p>
  <a href="<?= BASE_URL ?>contact.php" class="btn btn-outline-light btn-lg">Contact Us</a>
  <a href="<?= BASE_URL ?>register.php" class="btn btn-gold btn-lg">Register</a>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
