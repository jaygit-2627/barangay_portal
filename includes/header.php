<?php
$flash = get_flash();
$dev_link = get_dev_link();
$current = basename($_SERVER['PHP_SELF']);
$full_width_page = !empty($full_width_page);
$use_admin_sidebar = is_internal() && !$full_width_page;
$notif_unread = is_logged_in() ? notif_unread_count($conn, (int) $_SESSION['user_id']) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= isset($page_title) ? $page_title . ' - ' . SITE_NAME : SITE_NAME ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="<?= BASE_URL ?>assets/css/style.css?v=<?= asset_version('assets/css/style.css') ?>" rel="stylesheet">
<?php if (is_logged_in()): ?>
<script>
window.addEventListener('pageshow', function (event) {
    if (event.persisted) {
        window.location.reload();
    }
});
</script>
<?php endif; ?>
</head>
<body>

<?php if ($use_admin_sidebar):
  $is_staff_portal = is_staff();
  $portal_dir      = $is_staff_portal ? 'staff' : 'admin';
  $portal_label    = $is_staff_portal ? 'STAFF PORTAL' : 'ADMIN PANEL';

  $unread_messages = 0;
  try { ensure_contact_message_columns($conn); $unread_messages = (int) $conn->query("SELECT COUNT(*) c FROM contact_messages WHERE status = 'new'")->fetch_assoc()['c']; } catch (Throwable $e) {}

  if ($is_staff_portal) {
    $admin_menu = [
      ['staff/index.php',     'bi-speedometer2',      'Dashboard',  ['index.php']],
      ['staff/requests.php',  'bi-file-earmark-text', 'Requests',   ['requests.php']],
      ['staff/bookings.php',  'bi-calendar-check',    'Bookings',   ['bookings.php']],
      ['admin/manage_messages.php', 'bi-envelope',    'Messages',   ['manage_messages.php'], $unread_messages],
      ['staff/account.php',   'bi-person-circle',     'My Account', ['account.php']],
    ];
  } else {
    $admin_menu = [
      ['admin/index.php',                'bi-speedometer2',     'Dashboard',     ['index.php']],
      ['admin/manage_requests.php',      'bi-file-earmark-text','Requests',      ['manage_requests.php']],
      ['admin/manage_bookings.php',      'bi-calendar-check',   'Bookings',      ['manage_bookings.php']],
      ['admin/manage_facilities.php',    'bi-building',         'Facilities',    ['manage_facilities.php']],
      ['admin/manage_services.php',      'bi-gear',             'Services',      ['manage_services.php']],
      ['admin/manage_announcements.php', 'bi-megaphone',        'Announcements', ['manage_announcements.php']],
      ['admin/manage_users.php',         'bi-people',           'Residents',     ['manage_users.php','view_id.php']],
      ['admin/manage_messages.php',      'bi-envelope',         'Messages',      ['manage_messages.php'], $unread_messages],
      ['admin/activity_log.php',         'bi-clock-history',    'Activity Log',  ['activity_log.php']],
    ];
  }
?>
<div class="admin-shell">

  <!-- Mobile top bar -->
  <div class="admin-topbar d-lg-none">
    <button class="admin-toggle" type="button" data-bs-toggle="offcanvas" data-bs-target="#adminSidebar" aria-controls="adminSidebar" aria-label="Open menu">
      <i class="bi bi-list"></i>
    </button>
    <img src="<?= BASE_URL ?>assets/images/logo.png" alt="" class="admin-topbar-logo">
    <span class="admin-topbar-title"><?= $is_staff_portal ? 'Barangay Staff' : 'Barangay Admin' ?></span>
    <div class="ms-auto"><?php notif_render_bell('btn', $notif_unread); ?></div>
  </div>

  <aside class="admin-sidebar <?= $is_staff_portal ? 'staff-portal ' : '' ?>offcanvas-lg offcanvas-start" tabindex="-1" id="adminSidebar" aria-label="<?= $is_staff_portal ? 'Staff' : 'Admin' ?> menu">
    <div class="admin-sidebar-inner">
      <div class="admin-sidebar-head">
        <a class="admin-brand" href="<?= BASE_URL ?><?= $portal_dir ?>/index.php">
          <img src="<?= BASE_URL ?>assets/images/logo.png" alt="Barangay Daang-Bakal Logo" class="admin-brand-logo">
          <span>
            <span class="admin-brand-main">BARANGAY DAANG-BAKAL</span>
            <span class="admin-brand-sub"><?= $portal_label ?></span>
          </span>
        </a>
        <button type="button" class="btn-close btn-close-white d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#adminSidebar" aria-label="Close"></button>
      </div>

      <nav class="admin-nav">
        <div class="admin-nav-label">Menu</div>
        <?php foreach ($admin_menu as $m):
          $is_active = in_array($current, $m[3], true) && (strpos($_SERVER['PHP_SELF'], '/' . $portal_dir . '/') !== false || $current === 'manage_messages.php'); ?>
          <a class="admin-nav-link <?= $is_active ? 'active' : '' ?>" href="<?= BASE_URL . $m[0] ?>">
            <i class="bi <?= $m[1] ?>"></i><span><?= $m[2] ?></span>
            <?php if (!empty($m[4])): ?><span class="badge bg-danger ms-auto"><?= (int) $m[4] ?></span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      </nav>

      <div class="admin-sidebar-foot">
        <a class="admin-nav-link" href="<?= BASE_URL ?>logout.php"><i class="bi bi-box-arrow-right"></i><span>Logout</span></a>
      </div>
    </div>
  </aside>

  <div class="admin-main">
    <div class="admin-actionbar d-none d-lg-flex">
      <?php notif_render_bell('btn', $notif_unread); ?>
    </div>
    <div class="admin-content">
<?php else: ?>
<?php if ($full_width_page): ?>
<div class="home-utility">
  <div class="container d-flex justify-content-between align-items-center">
    <span><i class="bi bi-geo-alt-fill"></i> Barangay Daang-Bakal, Mandaluyong City</span>
    <span class="d-none d-md-inline">PUBLIC SERVICE PORTAL &nbsp;|&nbsp; <i class="bi bi-telephone-fill"></i> Barangay Office</span>
  </div>
</div>
<?php endif; ?>

<nav class="navbar navbar-expand-lg navbar-dark bg-brand shadow-sm <?= $full_width_page ? 'home-navbar' : '' ?>">
  <div class="container">
    <a class="navbar-brand-portal" href="<?= BASE_URL ?><?= is_logged_in() ? role_home() : 'index.php' ?>">
  <img src="<?= BASE_URL ?>assets/images/logo.png"
       alt="Barangay Daang-Bakal Logo"
       class="portal-logo">

  <span>
    <span class="brand-text-main">BARANGAY DAANG-BAKAL</span>
    <span class="brand-text-sub">E-SERVICES PORTAL • MANDALUYONG CITY</span>
  </span>
</a>

    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="nav">
      <ul class="navbar-nav ms-auto align-items-lg-center">
        <?php if (!is_logged_in()): ?>
        <li class="nav-item"><a class="nav-link <?= $current=='index.php'?'active':'' ?>" href="<?= BASE_URL ?>index.php">HOME</a></li>
        <?php endif; ?>

        <?php if (is_logged_in() && !is_internal()): ?>
          <li class="nav-item"><a class="nav-link <?= $current=='request.php'?'active':'' ?>" href="<?= BASE_URL ?>request.php">SERVICES</a></li>
          <li class="nav-item"><a class="nav-link <?= $current=='my_requests.php'?'active':'' ?>" href="<?= BASE_URL ?>my_requests.php">MY TRANSACTIONS</a></li>
          <li class="nav-item"><a class="nav-link <?= $current=='profile.php'?'active':'' ?>" href="<?= BASE_URL ?>profile.php">PROFILE</a></li>
          <?php notif_render_bell('nav', $notif_unread); ?>
          <li class="nav-item ms-lg-2"><a class="btn btn-sm btn-outline-light" href="<?= BASE_URL ?>logout.php">LOGOUT</a></li>

        <?php elseif (is_internal()): ?>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>admin/index.php">ADMIN</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>admin/manage_requests.php">REQUESTS</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>admin/manage_bookings.php">BOOKINGS</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>admin/manage_facilities.php">FACILITIES</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>admin/manage_services.php">SERVICES</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>admin/manage_announcements.php">ANNOUNCEMENTS</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>admin/manage_users.php">RESIDENTS</a></li>
          <li class="nav-item"><a class="nav-link <?= $current=='manage_messages.php'?'active':'' ?>" href="<?= BASE_URL ?>admin/manage_messages.php">MESSAGES</a></li>
          <li class="nav-item"><a class="nav-link <?= $current=='activity_log.php'?'active':'' ?>" href="<?= BASE_URL ?>admin/activity_log.php">ACTIVITY LOG</a></li>
          <li class="nav-item ms-lg-2"><a class="btn btn-sm btn-outline-light" href="<?= BASE_URL ?>logout.php">LOGOUT</a></li>

        <?php else: ?>
          <li class="nav-item"><a class="nav-link <?= $current=='our_services.php'?'active':'' ?>" href="<?= BASE_URL ?>our_services.php">SERVICES</a></li>
          <li class="nav-item"><a class="nav-link <?= $current=='announcements.php'?'active':'' ?>" href="<?= BASE_URL ?>announcements.php">ANNOUNCEMENTS</a></li>
          <li class="nav-item"><a class="nav-link <?= $current=='about.php'?'active':'' ?>" href="<?= BASE_URL ?>about.php">ABOUT</a></li>
          <li class="nav-item"><a class="nav-link <?= $current=='contact.php'?'active':'' ?>" href="<?= BASE_URL ?>contact.php">CONTACT</a></li>
          <li class="nav-item ms-lg-2"><a class="btn btn-sm btn-light px-3" href="<?= BASE_URL ?>index.php#login">LOGIN</a></li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</nav>

<div class="<?= $full_width_page ? 'home-page-content' : 'container mt-4 mb-5' ?>">
<?php endif; ?>
<?php if ($flash): ?>
  <div class="container mt-3">
    <div class="alert alert-<?= $flash['type'] ?> alert-dismissible fade show" role="alert">
      <?= htmlspecialchars($flash['message']) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  </div>
<?php endif; ?>
<?php if ($dev_link): ?>
  <div class="container mt-3">
    <div class="alert alert-warning alert-dismissible fade show" role="alert">
      <strong><i class="bi bi-code-slash"></i> DEV MODE</strong> — email sending isn't configured yet, so here's the link directly:
      <br>
      <?= htmlspecialchars($dev_link['message']) ?>
      <a href="<?= htmlspecialchars($dev_link['url']) ?>" class="fw-bold"><?= htmlspecialchars($dev_link['url']) ?></a>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  </div>
<?php endif; ?>
