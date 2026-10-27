<?php
require_once __DIR__ . '/../includes/auth.php';
require_admin();
ensure_phone_contact_columns($conn);

$stats = [];
$stats['residents']    = $conn->query("SELECT COUNT(*) c FROM users WHERE role='resident'")->fetch_assoc()['c'];
$stats['doc_pending']  = $conn->query("SELECT COUNT(*) c FROM document_requests WHERE status IN ('pending','processing')")->fetch_assoc()['c'];
$stats['doc_total']    = $conn->query("SELECT COUNT(*) c FROM document_requests")->fetch_assoc()['c'];
$stats['book_pending'] = $conn->query("SELECT COUNT(*) c FROM facility_bookings WHERE status='pending'")->fetch_assoc()['c'];
$stats['book_total']   = $conn->query("SELECT COUNT(*) c FROM facility_bookings")->fetch_assoc()['c'];
$stats['facilities']   = $conn->query("SELECT COUNT(*) c FROM facilities WHERE is_active=1")->fetch_assoc()['c'];
$stats['id_pending']   = $conn->query("SELECT COUNT(*) c FROM users WHERE id_status='pending'")->fetch_assoc()['c'];

$recentDocs = $conn->query("SELECT dr.*, ds.service_name, u.first_name, u.last_name FROM document_requests dr
    JOIN document_services ds ON ds.service_id=dr.service_id
    JOIN users u ON u.user_id = dr.user_id
    ORDER BY dr.requested_at DESC LIMIT 6");

$recentBookings = $conn->query("SELECT fb.*, f.facility_name, u.first_name, u.last_name FROM facility_bookings fb
    JOIN facilities f ON f.facility_id=fb.facility_id
    JOIN users u ON u.user_id = fb.user_id
    ORDER BY fb.created_at DESC LIMIT 6");

// ---------------- Chart data ----------------

// Document requests per month, last 6 months (including months with zero requests)
$monthlyLabels = [];
$monthlyCounts = [];
$monthlyRaw = $conn->query("SELECT DATE_FORMAT(requested_at, '%Y-%m') ym, COUNT(*) c
    FROM document_requests
    WHERE requested_at >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
    GROUP BY ym")->fetch_all(MYSQLI_ASSOC);
$monthlyMap = array_column($monthlyRaw, 'c', 'ym');
for ($i = 5; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("-$i months"));
    $monthlyLabels[] = date('M Y', strtotime("-$i months"));
    $monthlyCounts[] = (int) ($monthlyMap[$ym] ?? 0);
}

// Most-requested document services (top 6)
$topServices = $conn->query("SELECT ds.service_name, COUNT(*) c
    FROM document_requests dr
    JOIN document_services ds ON ds.service_id = dr.service_id
    GROUP BY ds.service_name
    ORDER BY c DESC LIMIT 6")->fetch_all(MYSQLI_ASSOC);
$serviceLabels = array_column($topServices, 'service_name');
$serviceCounts = array_map('intval', array_column($topServices, 'c'));

// Facility usage: bookings per facility (top 6)
$facilityUsage = $conn->query("SELECT f.facility_name, COUNT(*) c
    FROM facility_bookings fb
    JOIN facilities f ON f.facility_id = fb.facility_id
    GROUP BY f.facility_name
    ORDER BY c DESC LIMIT 6")->fetch_all(MYSQLI_ASSOC);
$facilityLabels = array_column($facilityUsage, 'facility_name');
$facilityCounts = array_map('intval', array_column($facilityUsage, 'c'));

$hasChartData = ($stats['doc_total'] > 0 || $stats['book_total'] > 0);

$page_title = "Admin Dashboard";
include __DIR__ . '/../includes/header.php';
?>

<h4 class="fw-bold mb-1"><i class="bi bi-speedometer2"></i> Admin Dashboard</h4>
<p class="text-muted mb-4">Overview of barangay e-services activity.</p>

<?php if ((int) $stats['id_pending'] > 0): ?>
  <div class="alert alert-info d-flex align-items-center gap-2 mb-3">
    <i class="bi bi-person-check fs-5"></i>
    <div><strong><?= (int) $stats['id_pending'] ?> resident(s)</strong> are waiting for ID approval. <a href="<?= BASE_URL ?>admin/manage_users.php">Review now</a></div>
  </div>
<?php endif; ?>

<?php render_phone_call_banner($conn, BASE_URL . 'admin/manage_requests.php?call=1', BASE_URL . 'admin/manage_bookings.php?call=1'); ?>

<?php if ($hasChartData): ?>
<div class="row g-4 mb-1">
  <div class="col-lg-6">
    <div class="card p-3">
      <h6 class="fw-bold mb-3">Document Requests — Last 6 Months</h6>
      <canvas id="chartMonthly" height="160"></canvas>
    </div>
  </div>
  <div class="col-lg-3 col-6">
    <div class="card p-3 h-100">
      <h6 class="fw-bold mb-3">Top Services</h6>
      <?php if ($serviceLabels): ?>
        <canvas id="chartServices" height="220"></canvas>
      <?php else: ?>
        <p class="text-muted small mb-0">No document requests yet.</p>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-lg-3 col-6">
    <div class="card p-3 h-100">
      <h6 class="fw-bold mb-3">Facility Usage</h6>
      <?php if ($facilityLabels): ?>
        <canvas id="chartFacilities" height="220"></canvas>
      <?php else: ?>
        <p class="text-muted small mb-0">No facility bookings yet.</p>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="card p-3">
      <h6 class="fw-bold mb-3">Recent Document Requests</h6>
      <div class="table-responsive">
        <table class="table table-sm align-middle">
          <thead><tr><th>Ref</th><th>Resident</th><th>Service</th><th>Status</th></tr></thead>
          <tbody>
          <?php while ($r = $recentDocs->fetch_assoc()): ?>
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
      <a href="manage_requests.php" class="small">Manage all requests &raquo;</a>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card p-3">
      <h6 class="fw-bold mb-3">Recent Facility Bookings</h6>
      <div class="table-responsive">
        <table class="table table-sm align-middle">
          <thead><tr><th>Ref</th><th>Resident</th><th>Facility</th><th>Status</th></tr></thead>
          <tbody>
          <?php while ($b = $recentBookings->fetch_assoc()): ?>
            <tr>
              <td class="small"><?= htmlspecialchars($b['reference_no']) ?></td>
              <td class="small"><?= htmlspecialchars($b['first_name'].' '.$b['last_name']) ?></td>
              <td class="small"><?= htmlspecialchars($b['facility_name']) ?></td>
              <td><?= status_badge($b['status']) ?></td>
            </tr>
          <?php endwhile; ?>
          </tbody>
        </table>
      </div>
      <a href="manage_bookings.php" class="small">Manage all bookings &raquo;</a>
    </div>
  </div>
</div>

<?php if ($hasChartData): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
(function () {
  var navy = '#14305c', gold = '#c9a227', green = '#7fa373', steel = '#8a93a0';
  var palette = [navy, gold, green, '#4f6b45', '#9e7422', steel];

  new Chart(document.getElementById('chartMonthly'), {
    type: 'line',
    data: {
      labels: <?= json_encode($monthlyLabels) ?>,
      datasets: [{
        label: 'Requests',
        data: <?= json_encode($monthlyCounts) ?>,
        borderColor: navy,
        backgroundColor: 'rgba(20,48,92,0.08)',
        fill: true,
        tension: 0.3,
        pointBackgroundColor: gold
      }]
    },
    options: {
      plugins: { legend: { display: false } },
      scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
    }
  });

  <?php if ($serviceLabels): ?>
  new Chart(document.getElementById('chartServices'), {
    type: 'doughnut',
    data: {
      labels: <?= json_encode($serviceLabels) ?>,
      datasets: [{ data: <?= json_encode($serviceCounts) ?>, backgroundColor: palette }]
    },
    options: { plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 10 } } } } }
  });
  <?php endif; ?>

  <?php if ($facilityLabels): ?>
  new Chart(document.getElementById('chartFacilities'), {
    type: 'doughnut',
    data: {
      labels: <?= json_encode($facilityLabels) ?>,
      datasets: [{ data: <?= json_encode($facilityCounts) ?>, backgroundColor: palette }]
    },
    options: { plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 10 } } } } }
  });
  <?php endif; ?>
})();
</script>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
