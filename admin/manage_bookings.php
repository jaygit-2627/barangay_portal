<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/booking.php';
require_admin();
ensure_phone_contact_columns($conn);
handle_phone_contact_post($conn, 'booking', 'admin/manage_bookings.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    verify_csrf('admin/manage_bookings.php');
    $id = (int) $_POST['booking_id'];
    $status = clean($conn, $_POST['status']);
    $remarks = clean($conn, $_POST['remarks'] ?? '');
    $valid = ['pending','approved','rejected','cancelled','completed'];
    if (in_array($status, $valid)) {
        if (apply_request_status($conn, 'booking', $id, $status, $remarks, $_SESSION['user_id'])) {
            log_activity($conn, $_SESSION['user_id'], "Updated facility booking #$id to status: $status");
            set_flash('success', 'Booking status updated.' . status_mail_note());
        } else {
            set_flash('danger', 'Booking could not be found.');
        }
    }
    redirect('admin/manage_bookings.php');
}

$filter = $_GET['status'] ?? '';
$search = trim($_GET['q'] ?? '');

$sql = "SELECT fb.*, f.facility_name, u.first_name, u.last_name, u.email, u.phone, u.valid_id_path, u.id_status FROM facility_bookings fb
        JOIN facilities f ON f.facility_id = fb.facility_id
        JOIN users u ON u.user_id = fb.user_id WHERE 1=1";
$params = []; $types = '';

if ($filter) { $sql .= " AND fb.status = ?"; $params[] = $filter; $types .= 's'; }
if ($search) {
    $sql .= " AND (fb.reference_no LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ? OR f.facility_name LIKE ?)";
    $like = "%$search%";
    array_push($params, $like, $like, $like, $like);
    $types .= 'ssss';
}
$needCall = !empty($_GET['call']);
if ($needCall) { $sql .= phone_call_where('booking'); }
$sql .= " ORDER BY fb.booking_date DESC, fb.start_time ASC";

$perPage = 20;
$page = max(1, (int) ($_GET['page'] ?? 1));

$countSql = str_replace(
    "SELECT fb.*, f.facility_name, u.first_name, u.last_name, u.email, u.phone, u.valid_id_path, u.id_status FROM",
    "SELECT COUNT(*) AS c FROM",
    $sql
);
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
$bookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$page_title = "Manage Facility Bookings";
include __DIR__ . '/../includes/header.php';
?>

<h4 class="fw-bold mb-4"><i class="bi bi-building"></i> Manage Facility Bookings</h4>

<form method="GET" class="row g-2 mb-3">
  <div class="col-md-4">
    <input type="text" name="q" class="form-control" placeholder="Search reference, name, facility..." value="<?= htmlspecialchars($search) ?>">
  </div>
  <div class="col-md-3">
    <select name="status" class="form-select">
      <option value="">All Statuses</option>
      <?php foreach (['pending','approved','rejected','cancelled','completed'] as $s): ?>
        <option value="<?= $s ?>" <?= $filter === $s ? 'selected' : '' ?>><?= ucwords($s) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-2">
    <button class="btn btn-brand w-100">Filter</button>
  </div>
  <div class="col-md-3">
    <a href="?call=1" class="btn btn-outline-warning w-100"><i class="bi bi-chat-dots"></i> Needs a text (<?= count_phone_calls_needed($conn, 'booking') ?>)</a>
  </div>
</form>
<?php if ($needCall): ?>
  <div class="alert alert-warning py-2 small">Showing only residents without email who still need a text message. <a href="?">Show all</a></div>
<?php endif; ?>

<div class="card p-3">
  <div class="table-responsive">
    <table class="table align-middle">
      <thead><tr><th>Ref</th><th>Resident</th><th>Facility</th><th>Event</th><th>Date/Time</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
      <?php if (count($bookings) === 0): ?>
        <tr><td colspan="7" class="text-center text-muted py-3">No bookings found.</td></tr>
      <?php endif; ?>
      <?php foreach ($bookings as $b): ?>
        <tr>
          <td class="small"><?= htmlspecialchars($b['reference_no']) ?></td>
          <td class="small"><?= htmlspecialchars($b['first_name'].' '.$b['last_name']) ?><br><span class="text-muted"><?= htmlspecialchars(contact_display($b['email'], $b['phone'])) ?></span></td>
          <td class="small"><?= htmlspecialchars($b['facility_name']) ?></td>
          <td class="small"><?= htmlspecialchars($b['event_name']) ?></td>
          <td class="small"><?= date('M d, Y', strtotime($b['booking_date'])) ?><br><?= booking_fmt_time($b['start_time']) ?>-<?= booking_fmt_time($b['end_time']) ?></td>
          <td><?= status_badge($b['status']) ?></td>
          <td>
            <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#updModal<?= $b['booking_id'] ?>">Update</button>
            <?php render_phone_contact('booking', $b, $b['booking_id']); ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php render_pagination($page, $totalPages); ?>
</div>

<!-- Update modals rendered outside the table so the HTML stays valid and Bootstrap can find/open them reliably -->
<?php foreach ($bookings as $b): ?>
  <div class="modal fade" id="updModal<?= $b['booking_id'] ?>" tabindex="-1">
    <div class="modal-dialog">
      <form method="POST" class="modal-content">
        <?= csrf_field() ?>
        <div class="modal-header">
          <h5 class="modal-title">Update Booking <?= htmlspecialchars($b['reference_no']) ?></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="booking_id" value="<?= $b['booking_id'] ?>">
          <div class="mb-3"><?php render_resident_id($b['user_id'], $b['valid_id_path'] ?? '', $b['id_status'] ?? ''); ?></div>
          <div class="mb-3">
            <label class="form-label">Status</label>
            <select name="status" class="form-select">
              <?php foreach (['pending','approved','rejected','cancelled','completed'] as $s): ?>
                <option value="<?= $s ?>" <?= $b['status'] === $s ? 'selected' : '' ?>><?= ucwords($s) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label">Remarks</label>
            <textarea name="remarks" class="form-control" rows="2"><?= htmlspecialchars($b['remarks'] ?? '') ?></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" name="update_status" class="btn btn-brand">Save</button>
        </div>
      </form>
    </div>
  </div>
<?php endforeach; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
