<?php
require_once __DIR__ . '/../includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_service'])) {
    verify_csrf('admin/manage_services.php');
    $name = trim($_POST['service_name'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $reqs = trim($_POST['requirements'] ?? '');
    $days = (int) $_POST['processing_days'];
    $fee = (float) $_POST['fee'];
    $stmt = $conn->prepare("INSERT INTO document_services (service_name, description, requirements, processing_days, fee) VALUES (?,?,?,?,?)");
    $stmt->bind_param('sssid', $name, $desc, $reqs, $days, $fee);
    $stmt->execute();
    log_activity($conn, $_SESSION['user_id'], "Added document service: $name");
    set_flash('success', 'Service added.');
    redirect('admin/manage_services.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_service'])) {
    verify_csrf('admin/manage_services.php');
    $id = (int) $_POST['service_id'];
    $name = trim($_POST['service_name'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $reqs = trim($_POST['requirements'] ?? '');
    $days = (int) $_POST['processing_days'];
    $fee = (float) $_POST['fee'];
    $active = isset($_POST['is_active']) ? 1 : 0;
    $stmt = $conn->prepare("UPDATE document_services SET service_name=?, description=?, requirements=?, processing_days=?, fee=?, is_active=? WHERE service_id=?");
    $stmt->bind_param('sssidii', $name, $desc, $reqs, $days, $fee, $active, $id);
    $stmt->execute();
    log_activity($conn, $_SESSION['user_id'], "Updated document service #$id: $name");
    set_flash('success', 'Service updated.');
    redirect('admin/manage_services.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_service'])) {
    verify_csrf('admin/manage_services.php');
    $id = (int) $_POST['service_id'];
    $lookup = $conn->prepare("SELECT service_name FROM document_services WHERE service_id=?");
    $lookup->bind_param('i', $id);
    $lookup->execute();
    $nameRow = $lookup->get_result()->fetch_assoc();
    $used = $conn->prepare("SELECT COUNT(*) c FROM document_requests WHERE service_id=?");
    $used->bind_param('i', $id);
    $used->execute();
    if ((int) $used->get_result()->fetch_assoc()['c'] > 0) {
        // Past requests still point to this service, so it can't be deleted without losing their history.
        set_flash('warning', 'This service already has requests filed under it, so it can\'t be deleted. Edit it and untick "Active" to hide it from residents instead.');
        redirect('admin/manage_services.php');
    }
    $stmt = $conn->prepare("DELETE FROM document_services WHERE service_id=?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    log_activity($conn, $_SESSION['user_id'], "Deleted document service #$id: " . ($nameRow['service_name'] ?? '(unknown)'));
    set_flash('success', 'Service removed.');
    redirect('admin/manage_services.php');
}

$services = $conn->query("SELECT * FROM document_services ORDER BY service_name")->fetch_all(MYSQLI_ASSOC);

$page_title = "Manage Services";
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <h4 class="fw-bold mb-0"><i class="bi bi-file-earmark-text"></i> Manage Document Services</h4>
  <button class="btn btn-brand" data-bs-toggle="modal" data-bs-target="#addModal"><i class="bi bi-plus-lg"></i> Add Service</button>
</div>

<div class="card p-3">
  <div class="table-responsive">
    <table class="table align-middle">
      <thead><tr><th>Service</th><th>Processing</th><th>Fee</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
      <?php foreach ($services as $s): ?>
        <tr>
          <td><?= htmlspecialchars(html_entity_decode((string) $s['service_name'], ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?></td>
          <td class="small"><?= (int)$s['processing_days'] ?> day(s)</td>
          <td class="small"><?= $s['fee'] > 0 ? '₱'.number_format($s['fee'],2) : 'Free' ?></td>
          <td><?= $s['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>' ?></td>
          <td>
            <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editModal<?= $s['service_id'] ?>">Edit</button>
            <form method="POST" class="d-inline">
              <?= csrf_field() ?>
              <input type="hidden" name="service_id" value="<?= $s['service_id'] ?>">
              <button type="submit" name="delete_service" class="btn btn-sm btn-outline-danger confirm-action" data-confirm="Delete this service?">Delete</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Edit modals rendered outside the table so the HTML stays valid and Bootstrap can find/open them reliably -->
<?php foreach ($services as $s): ?>
  <div class="modal fade" id="editModal<?= $s['service_id'] ?>" tabindex="-1">
    <div class="modal-dialog">
      <form method="POST" class="modal-content">
        <?= csrf_field() ?>
        <div class="modal-header"><h5 class="modal-title">Edit Service</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <input type="hidden" name="service_id" value="<?= $s['service_id'] ?>">
          <div class="mb-2"><label class="form-label">Name</label><input type="text" name="service_name" class="form-control" value="<?= htmlspecialchars(html_entity_decode((string) $s['service_name'], ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?>" required></div>
          <div class="mb-2"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="2"><?= htmlspecialchars(html_entity_decode((string) $s['description'], ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?></textarea></div>
          <div class="mb-2"><label class="form-label">Requirements</label><textarea name="requirements" class="form-control" rows="2"><?= htmlspecialchars(html_entity_decode((string) $s['requirements'], ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?></textarea></div>
          <div class="row g-2">
            <div class="col-6"><label class="form-label">Processing Days</label><input type="number" name="processing_days" class="form-control" value="<?= (int)$s['processing_days'] ?>"></div>
            <div class="col-6"><label class="form-label">Fee (₱, on-site)</label><input type="number" step="0.01" name="fee" class="form-control" value="<?= $s['fee'] ?>"></div>
          </div>
          <div class="form-check mt-2"><input type="checkbox" name="is_active" class="form-check-input" <?= $s['is_active'] ? 'checked' : '' ?>><label class="form-check-label">Active (visible to residents)</label></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" name="edit_service" class="btn btn-brand">Save</button></div>
      </form>
    </div>
  </div>
<?php endforeach; ?>

<div class="modal fade" id="addModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h5 class="modal-title">Add Document Service</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-2"><label class="form-label">Name</label><input type="text" name="service_name" class="form-control" required></div>
        <div class="mb-2"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="2"></textarea></div>
        <div class="mb-2"><label class="form-label">Requirements</label><textarea name="requirements" class="form-control" rows="2"></textarea></div>
        <div class="row g-2">
          <div class="col-6"><label class="form-label">Processing Days</label><input type="number" name="processing_days" class="form-control" value="1"></div>
          <div class="col-6"><label class="form-label">Fee (₱, on-site)</label><input type="number" step="0.01" name="fee" class="form-control" value="0"></div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" name="add_service" class="btn btn-brand">Add Service</button></div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
