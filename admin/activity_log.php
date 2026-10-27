<?php
require_once __DIR__ . '/../includes/auth.php';
require_admin();

$search = trim($_GET['q'] ?? '');
$roleFilter = $_GET['role'] ?? '';
$dateFrom = $_GET['from'] ?? '';
$dateTo = $_GET['to'] ?? '';
$perPage = 25;
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = [];
$params = [];
$types = '';

if ($search !== '') {
    $where[] = "(al.action LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?)";
    $like = "%$search%";
    array_push($params, $like, $like, $like, $like);
    $types .= 'ssss';
}
if ($roleFilter !== '') {
    $where[] = "u.role = ?";
    $params[] = $roleFilter;
    $types .= 's';
}
if ($dateFrom !== '') {
    $where[] = "al.created_at >= ?";
    $params[] = $dateFrom . ' 00:00:00';
    $types .= 's';
}
if ($dateTo !== '') {
    $where[] = "al.created_at <= ?";
    $params[] = $dateTo . ' 23:59:59';
    $types .= 's';
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// Total count for pagination
$countSql = "SELECT COUNT(*) c FROM activity_log al LEFT JOIN users u ON u.user_id = al.user_id $whereSql";
$countStmt = $conn->prepare($countSql);
if ($params) $countStmt->bind_param($types, ...$params);
$countStmt->execute();
$total = $countStmt->get_result()->fetch_assoc()['c'];
$totalPages = max(1, (int) ceil($total / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$sql = "SELECT al.*, u.first_name, u.last_name, u.email, u.phone, u.role
        FROM activity_log al
        LEFT JOIN users u ON u.user_id = al.user_id
        $whereSql
        ORDER BY al.created_at DESC
        LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$allParams = $params;
$allTypes = $types . 'ii';
$allParams[] = $perPage;
$allParams[] = $offset;
$stmt->bind_param($allTypes, ...$allParams);
$stmt->execute();
$logs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$page_title = "Activity Log";
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <h4 class="fw-bold mb-0"><i class="bi bi-clock-history"></i> Activity Log</h4>
  <span class="text-muted small"><?= number_format($total) ?> total entries</span>
</div>

<form method="GET" class="row g-2 mb-3">
  <div class="col-md-4">
    <input type="text" name="q" class="form-control" placeholder="Search action, name, or email..." value="<?= htmlspecialchars($search) ?>">
  </div>
  <div class="col-md-2">
    <select name="role" class="form-select">
      <option value="">All Roles</option>
      <option value="resident" <?= $roleFilter === 'resident' ? 'selected' : '' ?>>Resident</option>
      <option value="staff" <?= $roleFilter === 'staff' ? 'selected' : '' ?>>Staff</option>
      <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>Admin</option>
    </select>
  </div>
  <div class="col-md-2">
    <input type="date" name="from" class="form-control" value="<?= htmlspecialchars($dateFrom) ?>" title="From date">
  </div>
  <div class="col-md-2">
    <input type="date" name="to" class="form-control" value="<?= htmlspecialchars($dateTo) ?>" title="To date">
  </div>
  <div class="col-md-2">
    <button class="btn btn-brand w-100">Filter</button>
  </div>
</form>

<div class="card p-3">
  <div class="table-responsive">
    <table class="table align-middle">
      <thead><tr><th style="width:160px;">When</th><th>Who</th><th>Action</th></tr></thead>
      <tbody>
      <?php if (count($logs) === 0): ?>
        <tr><td colspan="3" class="text-center text-muted py-3">No activity found for these filters.</td></tr>
      <?php endif; ?>
      <?php foreach ($logs as $log): ?>
        <tr>
          <td class="small text-muted">
            <?= date('M d, Y', strtotime($log['created_at'])) ?><br>
            <?= date('g:i:s A', strtotime($log['created_at'])) ?>
          </td>
          <td class="small">
            <?php if ($log['user_id'] === null || $log['first_name'] === null): ?>
              <span class="text-muted">Deleted / unknown account</span>
            <?php else: ?>
              <?= htmlspecialchars($log['first_name'] . ' ' . $log['last_name']) ?>
              <span class="badge bg-<?= $log['role']==='admin'?'dark':($log['role']==='staff'?'info':'secondary') ?>"><?= ucfirst($log['role']) ?></span>
              <br>
              <span class="text-muted"><?= htmlspecialchars($log['email'] ?: $log['phone'] ?: '—') ?></span>
            <?php endif; ?>
          </td>
          <td><?= htmlspecialchars($log['action']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php render_pagination($page, $totalPages); ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
