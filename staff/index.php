<?php
require_once __DIR__ . '/../includes/auth.php';
require_staff();
ensure_phone_contact_columns($conn);

$stats = [];
$stats['doc_pending']   = $conn->query("SELECT COUNT(*) c FROM document_requests WHERE status='pending'")->fetch_assoc()['c'];
$stats['doc_process']   = $conn->query("SELECT COUNT(*) c FROM document_requests WHERE status='processing'")->fetch_assoc()['c'];
$stats['doc_ready']     = $conn->query("SELECT COUNT(*) c FROM document_requests WHERE status='ready_for_pickup'")->fetch_assoc()['c'];
$stats['book_pending']  = $conn->query("SELECT COUNT(*) c FROM facility_bookings WHERE status='pending'")->fetch_assoc()['c'];

$queueDocs = $conn->query("SELECT dr.*, ds.service_name, u.first_name, u.last_name FROM document_requests dr
    JOIN document_services ds ON ds.service_id=dr.service_id
    JOIN users u ON u.user_id = dr.user_id
    WHERE dr.status IN ('pending','processing')
    ORDER BY dr.requested_at ASC LIMIT 8");

$queueBookings = $conn->query("SELECT fb.*, f.facility_name, u.first_name, u.last_name FROM facility_bookings fb
    JOIN facilities f ON f.facility_id=fb.facility_id
    JOIN users u ON u.user_id = fb.user_id
    WHERE fb.status='pending'
    ORDER BY fb.created_at ASC LIMIT 8");

$page_title = "Staff Dashboard";
include __DIR__ . '/../includes/header.php';
?>

<h4 class="fw-bold mb-1"><i class="bi bi-speedometer2"></i> Staff Dashboard</h4>
<p class="text-muted mb-4">Welcome, <?= htmlspecialchars($_SESSION['first_name']) ?>. Here is your work queue for today.</p>

<?php render_phone_call_banner($conn, BASE_URL . 'staff/requests.php?call=1', BASE_URL . 'staff/bookings.php?call=1'); ?>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="card p-3">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0">Document Requests to Process</h6>
        <a href="<?= BASE_URL ?>staff/requests.php" class="small">View all</a>
      </div>
      <div class="table-responsive">
        <table class="table table-sm align-middle">
          <thead><tr><th>Ref</th><th>Resident</th><th>Service</th><th>Status</th></tr></thead>
          <tbody>
          <?php if ($queueDocs->num_rows === 0): ?>
            <tr><td colspan="4" class="text-center text-muted py-3">Nothing waiting — all caught up.</td></tr>
          <?php endif; ?>
          <?php while ($r = $queueDocs->fetch_assoc()): ?>
            <tr>
              <td class="small"><?= htmlspecialchars($r['reference_no']) ?></td>
              <td class="small"><?= htmlspecialchars($r['first_name'].' '.$r['last_name']) ?></td>
              <td class="small"><?= htmlspecialchars($r['service_name']) ?></td>
              <td><?= status_badge($r['status']) ?></td>
            </tr>
          <?php endwhile; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card p-3">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0">Facility Bookings to Review</h6>
        <a href="<?= BASE_URL ?>staff/bookings.php" class="small">View all</a>
      </div>
      <div class="table-responsive">
        <table class="table table-sm align-middle">
          <thead><tr><th>Ref</th><th>Resident</th><th>Facility</th><th>Date</th></tr></thead>
          <tbody>
          <?php if ($queueBookings->num_rows === 0): ?>
            <tr><td colspan="4" class="text-center text-muted py-3">No pending bookings.</td></tr>
          <?php endif; ?>
          <?php while ($b = $queueBookings->fetch_assoc()): ?>
            <tr>
              <td class="small"><?= htmlspecialchars($b['reference_no']) ?></td>
              <td class="small"><?= htmlspecialchars($b['first_name'].' '.$b['last_name']) ?></td>
              <td class="small"><?= htmlspecialchars($b['facility_name']) ?></td>
              <td class="small"><?= date('M d, Y', strtotime($b['booking_date'])) ?></td>
            </tr>
          <?php endwhile; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
