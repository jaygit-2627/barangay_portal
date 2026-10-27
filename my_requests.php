<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/request_forms.php';
require_once __DIR__ . '/includes/booking.php';
require_login();
if (is_internal()) redirect(role_home());

$uid = $_SESSION['user_id'];

// ---- Cancel a pending document request ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_doc'])) {
    verify_csrf('my_requests.php');
    $id = (int) $_POST['cancel_doc'];
    $stmt = $conn->prepare("UPDATE document_requests SET status='cancelled' WHERE request_id=? AND user_id=? AND status='pending'");
    $stmt->bind_param('ii', $id, $uid);
    $stmt->execute();
    if ($stmt->affected_rows) notify_cancelled_by_resident($conn, 'document', $id, $uid);
    set_flash($stmt->affected_rows ? 'success' : 'warning', $stmt->affected_rows ? 'Request cancelled.' : 'That request can no longer be cancelled.');
    redirect('my_requests.php');
}

// ---- Cancel a pending facility booking ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_booking'])) {
    verify_csrf('my_requests.php');
    $id = (int) $_POST['cancel_booking'];
    $stmt = $conn->prepare("UPDATE facility_bookings SET status='cancelled' WHERE booking_id=? AND user_id=? AND status='pending'");
    $stmt->bind_param('ii', $id, $uid);
    $stmt->execute();
    if ($stmt->affected_rows) notify_cancelled_by_resident($conn, 'booking', $id, $uid);
    set_flash($stmt->affected_rows ? 'success' : 'warning', $stmt->affected_rows ? 'Booking cancelled.' : 'That booking can no longer be cancelled.');
    redirect('my_requests.php');
}

$docs = $conn->prepare("SELECT dr.*, ds.service_name FROM document_requests dr
    JOIN document_services ds ON ds.service_id = dr.service_id
    WHERE dr.user_id = ? ORDER BY dr.requested_at DESC");
$docs->bind_param('i', $uid); $docs->execute();
$docs = $docs->get_result()->fetch_all(MYSQLI_ASSOC);

$bookings = $conn->prepare("SELECT fb.*, f.facility_name FROM facility_bookings fb
    JOIN facilities f ON f.facility_id = fb.facility_id
    WHERE fb.user_id = ? ORDER BY fb.created_at DESC");
$bookings->bind_param('i', $uid); $bookings->execute();
$bookings = $bookings->get_result()->fetch_all(MYSQLI_ASSOC);

// ---- Tracking: progress steps + timeline ----
$docSteps  = ['pending' => 'Submitted', 'processing' => 'Processing', 'ready_for_pickup' => 'Ready for Pickup', 'released' => 'Released'];
$bookSteps = ['pending' => 'Submitted', 'approved' => 'Approved', 'completed' => 'Completed'];

$docHistory  = status_history_for($conn, 'document', array_column($docs, 'request_id'));
$bookHistory = status_history_for($conn, 'booking',  array_column($bookings, 'booking_id'));

/** Requests filed before tracking existed have no history rows: rebuild a basic one from their dates. */
function track_timeline(array $history, $status, $filedAt, $updatedAt) {
    if ($history) return array_reverse($history); // newest first
    $rows = [['status' => 'pending', 'remarks' => 'Submitted', 'created_at' => $filedAt]];
    if ($status !== 'pending') $rows[] = ['status' => $status, 'remarks' => '', 'created_at' => $updatedAt];
    return array_reverse($rows);
}

/** Modal showing where a request/booking is right now and how it got there. */
function render_track_modal($modalId, $title, $ref, array $steps, $status, array $timeline) {
    $keys = array_keys($steps);
    $failed = in_array($status, ['rejected', 'cancelled'], true);
    $currentIdx = array_search($status, $keys, true);
    ?>
    <div class="modal fade" id="<?= htmlspecialchars($modalId) ?>" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header">
            <div>
              <h5 class="modal-title mb-0"><?= htmlspecialchars($title) ?></h5>
              <div class="small text-muted"><?= htmlspecialchars($ref) ?> &middot; <?= status_badge($status) ?></div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body">
            <ol class="track-steps">
              <?php if ($failed): ?>
                <li class="done"><span class="track-dot"><i class="bi bi-check-lg"></i></span>Submitted</li>
                <li class="failed"><span class="track-dot"><i class="bi bi-x-lg"></i></span><?= status_label($status) ?></li>
              <?php else: foreach ($keys as $i => $k):
                $cls = $i < $currentIdx ? 'done' : ($i === $currentIdx ? 'current' : ''); ?>
                <li class="<?= $cls ?>"><span class="track-dot"><?= $i < $currentIdx ? '<i class="bi bi-check-lg"></i>' : ($i + 1) ?></span><?= htmlspecialchars($steps[$k]) ?></li>
              <?php endforeach; endif; ?>
            </ol>

            <?php if ($status === 'ready_for_pickup'): ?>
              <div class="alert alert-success small py-2">Your document is ready for pickup. Please bring your valid ID and your reference number to the barangay hall to claim it.</div>
            <?php endif; ?>

            <h6 class="fw-bold small text-uppercase text-muted mb-3">Activity</h6>
            <ul class="track-timeline">
              <?php foreach ($timeline as $t): ?>
                <li>
                  <div><?= status_badge($t['status']) ?></div>
                  <?php if (trim((string) $t['remarks']) !== ''): ?>
                    <div class="small mt-1"><?= htmlspecialchars(notif_plain($t['remarks'])) ?></div>
                  <?php endif; ?>
                  <div class="track-time"><?= date('M d, Y g:i A', strtotime($t['created_at'])) ?></div>
                </li>
              <?php endforeach; ?>
            </ul>
          </div>
        </div>
      </div>
    </div>
    <?php
}

$page_title = "My Transactions";
include __DIR__ . '/includes/header.php';
?>

<h4 class="fw-bold mb-4"><i class="bi bi-clock-history"></i> My Transactions</h4>

<ul class="nav nav-tabs mb-3">
  <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#docsTab">Document Requests</a></li>
  <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#bookingsTab">Facility Bookings</a></li>
</ul>

<div class="tab-content">
  <div class="tab-pane fade show active" id="docsTab">
    <div class="card p-3">
      <div class="table-responsive">
        <table class="table align-middle">
          <thead><tr><th>Reference</th><th>Service</th><th>Purpose</th><th>Date Filed</th><th>Status</th><th>Remarks</th><th></th></tr></thead>
          <tbody>
          <?php if (count($docs) === 0): ?>
            <tr><td colspan="7" class="text-center text-muted py-3">No document requests yet.</td></tr>
          <?php endif; ?>
          <?php foreach ($docs as $d): ?>
            <tr id="doc-<?= (int) $d['request_id'] ?>">
              <td class="small"><?= htmlspecialchars($d['reference_no']) ?></td>
              <td><?= htmlspecialchars($d['service_name']) ?></td>
              <td class="small"><?= htmlspecialchars($d['purpose']) ?></td>
              <td class="small"><?= date('M d, Y', strtotime($d['requested_at'])) ?></td>
              <td><?= status_badge($d['status']) ?></td>
              <td class="small"><?= htmlspecialchars($d['remarks'] ?? '—') ?></td>
              <td class="text-nowrap">
                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#trackDoc<?= (int) $d['request_id'] ?>"><i class="bi bi-geo-alt"></i> Track</button>
                <?php if ($d['status'] === 'pending'): ?>
                  <form method="POST" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="cancel_doc" value="<?= $d['request_id'] ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger confirm-action" data-confirm="Cancel this request?">Cancel</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="tab-pane fade" id="bookingsTab">
    <div class="card p-3">
      <div class="table-responsive">
        <table class="table align-middle">
          <thead><tr><th>Reference</th><th>Facility</th><th>Event</th><th>Date</th><th>Time</th><th>Status</th><th>Remarks</th><th></th></tr></thead>
          <tbody>
          <?php if (count($bookings) === 0): ?>
            <tr><td colspan="8" class="text-center text-muted py-3">No facility bookings yet.</td></tr>
          <?php endif; ?>
          <?php foreach ($bookings as $b): ?>
            <tr id="book-<?= (int) $b['booking_id'] ?>">
              <td class="small"><?= htmlspecialchars($b['reference_no']) ?></td>
              <td><?= htmlspecialchars($b['facility_name']) ?></td>
              <td class="small"><?= htmlspecialchars($b['event_name']) ?></td>
              <td class="small"><?= date('M d, Y', strtotime($b['booking_date'])) ?></td>
              <td class="small"><?= booking_fmt_time($b['start_time']) ?> - <?= booking_fmt_time($b['end_time']) ?></td>
              <td><?= status_badge($b['status']) ?></td>
              <td class="small"><?= htmlspecialchars($b['remarks'] ?? '—') ?></td>
              <td class="text-nowrap">
                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#trackBook<?= (int) $b['booking_id'] ?>"><i class="bi bi-geo-alt"></i> Track</button>
                <?php if ($b['status'] === 'pending'): ?>
                  <form method="POST" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="cancel_booking" value="<?= $b['booking_id'] ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger confirm-action" data-confirm="Cancel this booking?">Cancel</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php foreach ($docs as $d):
  render_track_modal('trackDoc' . (int) $d['request_id'], $d['service_name'], $d['reference_no'], $docSteps, $d['status'],
    track_timeline($docHistory[(int) $d['request_id']] ?? [], $d['status'], $d['requested_at'], $d['updated_at']));
endforeach; ?>
<?php foreach ($bookings as $b):
  render_track_modal('trackBook' . (int) $b['booking_id'], $b['facility_name'], $b['reference_no'], $bookSteps, $b['status'],
    track_timeline($bookHistory[(int) $b['booking_id']] ?? [], $b['status'], $b['created_at'], $b['updated_at']));
endforeach; ?>

<script>
// Arriving from a notification (?track=doc-12 / ?track=book-3): open that item's tracker.
document.addEventListener('DOMContentLoaded', function () {
  var m = /^(doc|book)-(\d+)$/.exec(new URLSearchParams(location.search).get('track') || '');
  if (!m) return;
  var isBook = m[1] === 'book';
  if (isBook) {
    var tab = document.querySelector('a[href="#bookingsTab"]');
    if (tab) bootstrap.Tab.getOrCreateInstance(tab).show();
  }
  var modal = document.getElementById((isBook ? 'trackBook' : 'trackDoc') + m[2]);
  if (modal) bootstrap.Modal.getOrCreateInstance(modal).show();
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
