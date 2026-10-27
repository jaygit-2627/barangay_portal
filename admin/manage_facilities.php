<?php
require_once __DIR__ . '/../includes/auth.php';
require_admin();

// ---- Add ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_facility'])) {
    verify_csrf('admin/manage_facilities.php');
    $name = clean($conn, $_POST['facility_name']);
    $desc = clean($conn, $_POST['description']);
    $loc = clean($conn, $_POST['location']);
    $cap = (int) $_POST['capacity'];
    $rules = clean($conn, $_POST['rules']);
    $stmt = $conn->prepare("INSERT INTO facilities (facility_name, description, location, capacity, rules) VALUES (?,?,?,?,?)");
    $stmt->bind_param('sssis', $name, $desc, $loc, $cap, $rules);
    $stmt->execute();
    log_activity($conn, $_SESSION['user_id'], "Added facility: $name");
    set_flash('success', 'Facility added.');
    redirect('admin/manage_facilities.php');
}

// ---- Edit ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_facility'])) {
    verify_csrf('admin/manage_facilities.php');
    $id = (int) $_POST['facility_id'];
    $name = clean($conn, $_POST['facility_name']);
    $desc = clean($conn, $_POST['description']);
    $loc = clean($conn, $_POST['location']);
    $cap = (int) $_POST['capacity'];
    $rules = clean($conn, $_POST['rules']);
    $active = isset($_POST['is_active']) ? 1 : 0;
    $stmt = $conn->prepare("UPDATE facilities SET facility_name=?, description=?, location=?, capacity=?, rules=?, is_active=? WHERE facility_id=?");
    $stmt->bind_param('sssisii', $name, $desc, $loc, $cap, $rules, $active, $id);
    $stmt->execute();
    log_activity($conn, $_SESSION['user_id'], "Updated facility #$id: $name");
    set_flash('success', 'Facility updated.');
    redirect('admin/manage_facilities.php');
}

// ---- Delete ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_facility'])) {
    verify_csrf('admin/manage_facilities.php');
    $id = (int) $_POST['facility_id'];
    $lookup = $conn->prepare("SELECT facility_name FROM facilities WHERE facility_id=?");
    $lookup->bind_param('i', $id);
    $lookup->execute();
    $nameRow = $lookup->get_result()->fetch_assoc();
    $stmt = $conn->prepare("DELETE FROM facilities WHERE facility_id=?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    log_activity($conn, $_SESSION['user_id'], "Deleted facility #$id: " . ($nameRow['facility_name'] ?? '(unknown)'));
    set_flash('success', 'Facility removed.');
    redirect('admin/manage_facilities.php');
}

$facilities = $conn->query("SELECT * FROM facilities ORDER BY facility_name")->fetch_all(MYSQLI_ASSOC);

$page_title = "Manage Facilities";
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <h4 class="fw-bold mb-0"><i class="bi bi-building"></i> Manage Facilities</h4>
  <button class="btn btn-brand" data-bs-toggle="modal" data-bs-target="#addModal"><i class="bi bi-plus-lg"></i> Add Facility</button>
</div>

<div class="card p-3">
  <div class="table-responsive">
    <table class="table align-middle">
      <thead><tr><th>Name</th><th>Location</th><th>Capacity</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
      <?php foreach ($facilities as $f): ?>
        <tr>
          <td><?= htmlspecialchars($f['facility_name']) ?></td>
          <td class="small"><?= htmlspecialchars($f['location']) ?></td>
          <td><?= (int)$f['capacity'] ?></td>
          <td><?= $f['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>' ?></td>
          <td>
            <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editModal<?= $f['facility_id'] ?>">Edit</button>
            <form method="POST" class="d-inline">
              <?= csrf_field() ?>
              <input type="hidden" name="facility_id" value="<?= $f['facility_id'] ?>">
              <button type="submit" name="delete_facility" class="btn btn-sm btn-outline-danger confirm-action" data-confirm="Delete this facility? This cannot be undone.">Delete</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Edit modals rendered outside the table so the HTML stays valid and Bootstrap can find/open them reliably -->
<?php foreach ($facilities as $f): ?>
  <div class="modal fade" id="editModal<?= $f['facility_id'] ?>" tabindex="-1">
    <div class="modal-dialog">
      <form method="POST" class="modal-content">
        <?= csrf_field() ?>
        <div class="modal-header"><h5 class="modal-title">Edit Facility</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <input type="hidden" name="facility_id" value="<?= $f['facility_id'] ?>">
          <div class="mb-2"><label class="form-label">Name</label><input type="text" name="facility_name" class="form-control" value="<?= htmlspecialchars($f['facility_name']) ?>" required></div>
          <div class="mb-2"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="2"><?= htmlspecialchars($f['description']) ?></textarea></div>
          <div class="mb-2"><label class="form-label">Location</label><input type="text" name="location" class="form-control" value="<?= htmlspecialchars($f['location']) ?>"></div>
          <div class="mb-2"><label class="form-label">Capacity</label><input type="number" name="capacity" class="form-control" value="<?= (int)$f['capacity'] ?>"></div>
          <div class="mb-2"><label class="form-label">Rules</label><textarea name="rules" class="form-control" rows="2"><?= htmlspecialchars($f['rules']) ?></textarea></div>
          <div class="form-check"><input type="checkbox" name="is_active" class="form-check-input" <?= $f['is_active'] ? 'checked' : '' ?>><label class="form-check-label">Active (visible to residents)</label></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" name="edit_facility" class="btn btn-brand">Save</button></div>
      </form>
    </div>
  </div>
<?php endforeach; ?>

<div class="modal fade" id="addModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h5 class="modal-title">Add Facility</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-2"><label class="form-label">Name</label><input type="text" name="facility_name" class="form-control" required></div>
        <div class="mb-2"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="2"></textarea></div>
        <div class="mb-2"><label class="form-label">Location</label><input type="text" name="location" class="form-control"></div>
        <div class="mb-2"><label class="form-label">Capacity</label><input type="number" name="capacity" class="form-control"></div>
        <div class="mb-2"><label class="form-label">Rules</label><textarea name="rules" class="form-control" rows="2"></textarea></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" name="add_facility" class="btn btn-brand">Add Facility</button></div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
