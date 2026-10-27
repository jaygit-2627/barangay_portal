<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/request_forms.php';
require_admin();
ensure_phone_contact_columns($conn);
handle_phone_contact_post($conn, 'document', 'admin/manage_requests.php');

// ---- Update status ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    verify_csrf('admin/manage_requests.php');
    $id = (int) $_POST['request_id'];
    $status = clean($conn, $_POST['status']);
    $remarks = clean($conn, $_POST['remarks'] ?? '');
    $valid = ['pending','processing','ready_for_pickup','released','rejected','cancelled'];
    if (in_array($status, $valid)) {
        if (apply_request_status($conn, 'document', $id, $status, $remarks, $_SESSION['user_id'])) {
            log_activity($conn, $_SESSION['user_id'], "Updated document request #$id to status: $status");
            set_flash('success', 'Request status updated.' . status_mail_note());
        } else {
            set_flash('danger', 'Request could not be found.');
        }
    }
    redirect('admin/manage_requests.php');
}

$filter = $_GET['status'] ?? '';
$search = trim($_GET['q'] ?? '');

$sql = "SELECT dr.*, ds.service_name, u.first_name, u.last_name, u.email, u.phone, u.valid_id_path, u.id_status FROM document_requests dr
        JOIN document_services ds ON ds.service_id = dr.service_id
        JOIN users u ON u.user_id = dr.user_id WHERE 1=1";
$params = []; $types = '';

if ($filter) { $sql .= " AND dr.status = ?"; $params[] = $filter; $types .= 's'; }
if ($search) {
    $sql .= " AND (dr.reference_no LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ? OR ds.service_name LIKE ?)";
    $like = "%$search%";
    array_push($params, $like, $like, $like, $like);
    $types .= 'ssss';
}
$needCall = !empty($_GET['call']);
if ($needCall) { $sql .= phone_call_where('document'); }
$sql .= " ORDER BY dr.requested_at DESC";

$perPage = 20;
$page = max(1, (int) ($_GET['page'] ?? 1));

$countSql = str_replace(
    "SELECT dr.*, ds.service_name, u.first_name, u.last_name, u.email, u.phone, u.valid_id_path, u.id_status FROM",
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
$requests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$page_title = "Manage Document Requests";
include __DIR__ . '/../includes/header.php';
?>

<h4 class="fw-bold mb-4"><i class="bi bi-file-earmark-text"></i> Manage Document Requests</h4>

<form method="GET" class="row g-2 mb-3">
  <div class="col-md-4">
    <input type="text" name="q" class="form-control" placeholder="Search reference, name, service..." value="<?= htmlspecialchars($search) ?>">
  </div>
  <div class="col-md-3">
    <select name="status" class="form-select">
      <option value="">All Statuses</option>
      <?php foreach (['pending','processing','ready_for_pickup','released','rejected','cancelled'] as $s): ?>
        <option value="<?= $s ?>" <?= $filter === $s ? 'selected' : '' ?>><?= ucwords(str_replace('_',' ',$s)) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-2">
    <button class="btn btn-brand w-100">Filter</button>
  </div>
  <div class="col-md-3">
    <a href="?call=1" class="btn btn-outline-warning w-100"><i class="bi bi-chat-dots"></i> Needs a text (<?= count_phone_calls_needed($conn, 'document') ?>)</a>
  </div>
</form>
<?php if ($needCall): ?>
  <div class="alert alert-warning py-2 small">Showing only residents without email who still need a text message. <a href="?">Show all</a></div>
<?php endif; ?>

<div class="card p-3">
  <div class="table-responsive">
    <table class="table align-middle">
      <thead><tr><th>Ref</th><th>Resident</th><th>Service</th><th>Purpose</th><th>Filed</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
      <?php if (count($requests) === 0): ?>
        <tr><td colspan="7" class="text-center text-muted py-3">No requests found.</td></tr>
      <?php endif; ?>
      <?php foreach ($requests as $r): ?>
        <tr>
          <td class="small"><?= htmlspecialchars($r['reference_no']) ?></td>
          <td class="small"><?= htmlspecialchars($r['first_name'].' '.$r['last_name']) ?><br><span class="text-muted"><?= htmlspecialchars(contact_display($r['email'], $r['phone'])) ?></span></td>
          <td class="small"><?= htmlspecialchars($r['service_name']) ?></td>
          <td class="small"><?= htmlspecialchars($r['purpose']) ?></td>
          <td class="small"><?= date('M d, Y', strtotime($r['requested_at'])) ?></td>
          <td><?= status_badge($r['status']) ?></td>
          <td>
            <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#viewModal<?= $r['request_id'] ?>">View Form</button>
            <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#updModal<?= $r['request_id'] ?>">Update</button>
            <?php render_phone_contact('document', $r, $r['request_id']); ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php render_pagination($page, $totalPages); ?>
</div>

<!-- Update modals rendered outside the table so the HTML stays valid and Bootstrap can find/open them reliably -->
<?php foreach ($requests as $r): ?>
  <div class="modal fade" id="updModal<?= $r['request_id'] ?>" tabindex="-1">
    <div class="modal-dialog">
      <form method="POST" class="modal-content">
        <?= csrf_field() ?>
        <div class="modal-header">
          <h5 class="modal-title">Update Request <?= htmlspecialchars($r['reference_no']) ?></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="request_id" value="<?= $r['request_id'] ?>">
          <div class="mb-3">
            <label class="form-label">Status</label>
            <select name="status" class="form-select">
              <?php foreach (['pending','processing','ready_for_pickup','released','rejected','cancelled'] as $s): ?>
                <option value="<?= $s ?>" <?= $r['status'] === $s ? 'selected' : '' ?>><?= ucwords(str_replace('_',' ',$s)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label">Remarks</label>
            <textarea name="remarks" class="form-control" rows="2"><?= htmlspecialchars($r['remarks'] ?? '') ?></textarea>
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

<!-- Submitted form details -->
<?php foreach ($requests as $r): ?>
  <div class="modal fade" id="viewModal<?= $r['request_id'] ?>" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title"><?= htmlspecialchars($r['service_name']) ?> — <?= htmlspecialchars($r['reference_no']) ?></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <p class="small text-muted mb-2">Filed by <strong><?= htmlspecialchars($r['first_name'].' '.$r['last_name']) ?></strong> on <?= date('M d, Y g:i A', strtotime($r['requested_at'])) ?> &middot; <?= htmlspecialchars(contact_display($r['email'], $r['phone'])) ?></p>
          <div class="mb-3"><?php render_resident_id($r['user_id'], $r['valid_id_path'] ?? '', $r['id_status'] ?? ''); ?></div>
          <?php render_request_details($r['form_data'] ?? null, $r['purpose'] ?? '', $r['additional_notes'] ?? ''); ?>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        </div>
      </div>
    </div>
  </div>
<?php endforeach; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
