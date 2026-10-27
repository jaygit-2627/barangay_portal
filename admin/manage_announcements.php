<?php
require_once __DIR__ . '/../includes/auth.php';
require_admin();

// If a POST arrives with no $_POST/$_FILES data but a non-zero Content-Length,
// PHP's post_max_size limit was exceeded and the whole submission was silently
// dropped (a common gotcha with file uploads). Catch it here with a clear message
// instead of letting Edit/Add appear to "do nothing".
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && empty($_FILES) && !empty($_SERVER['CONTENT_LENGTH'])) {
    set_flash('danger', 'That submission was too large for the server to accept (likely the photo). Please use a smaller image (under 3MB) and try again.');
    redirect('admin/manage_announcements.php');
}

// ---- Add ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_announcement'])) {
    verify_csrf('admin/manage_announcements.php');
    $title = clean($conn, $_POST['title']);
    $content = clean($conn, $_POST['content']);

    $uploadError = null;
    $imagePath = handle_image_upload('photo', 'announcements', $uploadError);

    if ($uploadError) {
        set_flash('danger', $uploadError);
    } else {
        $stmt = $conn->prepare("INSERT INTO announcements (title, content, image_path, posted_by) VALUES (?,?,?,?)");
        $stmt->bind_param('sssi', $title, $content, $imagePath, $_SESSION['user_id']);
        $stmt->execute();
        log_activity($conn, $_SESSION['user_id'], "Posted announcement: $title");
        set_flash('success', 'Announcement posted.');
    }
    redirect('admin/manage_announcements.php');
}

// ---- Edit ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_announcement'])) {
    verify_csrf('admin/manage_announcements.php');
    $id = (int) $_POST['announcement_id'];
    $title = clean($conn, $_POST['title']);
    $content = clean($conn, $_POST['content']);
    $active = isset($_POST['is_active']) ? 1 : 0;
    $removePhoto = isset($_POST['remove_photo']);

    $uploadError = null;
    $newImagePath = handle_image_upload('photo', 'announcements', $uploadError);

    if ($uploadError) {
        set_flash('danger', $uploadError);
        redirect('admin/manage_announcements.php');
    }

    // Look up the existing photo so we know what (if anything) to delete from disk
    $current = $conn->prepare("SELECT image_path FROM announcements WHERE announcement_id=?");
    $current->bind_param('i', $id);
    $current->execute();
    $existingPath = $current->get_result()->fetch_assoc()['image_path'] ?? null;

    if ($newImagePath) {
        // A new photo was uploaded — replace the old one
        delete_uploaded_image($existingPath);
        $finalPath = $newImagePath;
    } elseif ($removePhoto) {
        // Admin explicitly checked "remove current photo"
        delete_uploaded_image($existingPath);
        $finalPath = null;
    } else {
        // Keep whatever photo was already there
        $finalPath = $existingPath;
    }

    $stmt = $conn->prepare("UPDATE announcements SET title=?, content=?, image_path=?, is_active=? WHERE announcement_id=?");
    $stmt->bind_param('sssii', $title, $content, $finalPath, $active, $id);
    $stmt->execute();
    log_activity($conn, $_SESSION['user_id'], "Updated announcement #$id: $title");
    set_flash('success', 'Announcement updated.');
    redirect('admin/manage_announcements.php');
}

// ---- Delete ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_announcement'])) {
    verify_csrf('admin/manage_announcements.php');
    $id = (int) $_POST['announcement_id'];
    $stmt = $conn->prepare("SELECT image_path FROM announcements WHERE announcement_id=?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if ($row) {
        delete_uploaded_image($row['image_path']);
        $del = $conn->prepare("DELETE FROM announcements WHERE announcement_id=?");
        $del->bind_param('i', $id);
        $del->execute();
        log_activity($conn, $_SESSION['user_id'], "Deleted announcement #$id");
        set_flash('success', 'Announcement removed.');
    }
    redirect('admin/manage_announcements.php');
}

$perPage = 20;
$page = max(1, (int) ($_GET['page'] ?? 1));
$total = $conn->query("SELECT COUNT(*) AS c FROM announcements")->fetch_assoc()['c'];
$totalPages = max(1, (int) ceil($total / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$stmt = $conn->prepare("SELECT * FROM announcements ORDER BY created_at DESC LIMIT ? OFFSET ?");
$stmt->bind_param('ii', $perPage, $offset);
$stmt->execute();
$announcements = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$page_title = "Manage Announcements";
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <h4 class="fw-bold mb-0"><i class="bi bi-megaphone"></i> Manage Announcements</h4>
  <button class="btn btn-brand" data-bs-toggle="modal" data-bs-target="#addModal"><i class="bi bi-plus-lg"></i> Post Announcement</button>
</div>

<div class="card p-3">
  <div class="table-responsive">
    <table class="table align-middle">
      <thead><tr><th>Photo</th><th>Title</th><th>Posted</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
      <?php if (count($announcements) === 0): ?>
        <tr><td colspan="5" class="text-center text-muted py-3">No announcements yet.</td></tr>
      <?php endif; ?>
      <?php foreach ($announcements as $a): ?>
        <tr>
          <td>
            <?php if ($a['image_path']): ?>
              <img src="<?= htmlspecialchars(upload_url($a['image_path'])) ?>" alt="" style="width:64px;height:48px;object-fit:cover;border-radius:.35rem;">
            <?php else: ?>
              <span class="text-muted small">No photo</span>
            <?php endif; ?>
          </td>
          <td><?= htmlspecialchars($a['title']) ?></td>
          <td class="small"><?= date('M d, Y', strtotime($a['created_at'])) ?></td>
          <td><?= $a['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>' ?></td>
          <td>
            <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editModal<?= $a['announcement_id'] ?>">Edit</button>
            <form method="POST" class="d-inline">
              <?= csrf_field() ?>
              <input type="hidden" name="announcement_id" value="<?= $a['announcement_id'] ?>">
              <button type="submit" name="delete_announcement" class="btn btn-sm btn-outline-danger confirm-action" data-confirm="Delete this announcement? This cannot be undone.">Delete</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php render_pagination($page, $totalPages); ?>
</div>

<!-- Edit modals rendered outside the table so the HTML stays valid and Bootstrap can find/open them reliably -->
<?php foreach ($announcements as $a): ?>
  <div class="modal fade" id="editModal<?= $a['announcement_id'] ?>" tabindex="-1">
    <div class="modal-dialog">
      <form method="POST" enctype="multipart/form-data" class="modal-content">
        <?= csrf_field() ?>
        <div class="modal-header"><h5 class="modal-title">Edit Announcement</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <input type="hidden" name="announcement_id" value="<?= $a['announcement_id'] ?>">
          <div class="mb-2"><label class="form-label">Title</label><input type="text" name="title" class="form-control" value="<?= htmlspecialchars($a['title']) ?>" required></div>
          <div class="mb-2"><label class="form-label">Content</label><textarea name="content" class="form-control" rows="4" required><?= htmlspecialchars($a['content']) ?></textarea></div>

          <div class="mb-2">
            <label class="form-label">Photo</label>
            <?php if ($a['image_path']): ?>
              <div class="mb-2">
                <img src="<?= htmlspecialchars(upload_url($a['image_path'])) ?>" alt="" style="max-width:100%;max-height:140px;border-radius:.5rem;">
              </div>
              <div class="form-check mb-2">
                <input type="checkbox" name="remove_photo" class="form-check-input" id="removePhoto<?= $a['announcement_id'] ?>">
                <label class="form-check-label small" for="removePhoto<?= $a['announcement_id'] ?>">Remove current photo</label>
              </div>
            <?php endif; ?>
            <input type="file" name="photo" class="form-control" accept="image/jpeg,image/png,image/webp">
            <small class="text-muted">Upload a new photo to replace the current one. JPG, PNG, or WEBP, max 3MB.</small>
          </div>

          <div class="form-check"><input type="checkbox" name="is_active" class="form-check-input" <?= $a['is_active'] ? 'checked' : '' ?>><label class="form-check-label">Active (visible on homepage)</label></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" name="edit_announcement" class="btn btn-brand">Save</button></div>
      </form>
    </div>
  </div>
<?php endforeach; ?>

<div class="modal fade" id="addModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" enctype="multipart/form-data" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h5 class="modal-title">Post Announcement</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-2"><label class="form-label">Title</label><input type="text" name="title" class="form-control" required></div>
        <div class="mb-2"><label class="form-label">Content</label><textarea name="content" class="form-control" rows="4" required></textarea></div>
        <div class="mb-2">
          <label class="form-label">Photo (optional)</label>
          <input type="file" name="photo" class="form-control" accept="image/jpeg,image/png,image/webp">
          <small class="text-muted">JPG, PNG, or WEBP, max 3MB. If left blank, the announcement shows with a default icon.</small>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" name="add_announcement" class="btn btn-brand">Post Announcement</button></div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
