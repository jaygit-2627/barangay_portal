<?php
require_once __DIR__ . '/../includes/auth.php';
if (!is_internal()) { set_flash('danger', 'You do not have access to that page.'); redirect('index.php'); }
ensure_contact_message_columns($conn);

/** Contact-form text is stored already HTML-escaped (clean()), so decode it before escaping again on output. */
function msg_plain($text) {
    return html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('admin/manage_messages.php');
    $uidNow = (int) $_SESSION['user_id'];
    $id = (int) ($_POST['message_id'] ?? 0);
    $back = 'admin/manage_messages.php' . (!empty($_POST['return_qs']) ? '?' . preg_replace('/[^A-Za-z0-9_=&%.+-]/', '', $_POST['return_qs']) : '');

    if (isset($_POST['mark_read']) || isset($_POST['mark_unread'])) {
        $new = isset($_POST['mark_read']) ? 'read' : 'new';
        $stmt = $conn->prepare("UPDATE contact_messages SET status = ? WHERE message_id = ?");
        $stmt->bind_param('si', $new, $id);
        $stmt->execute();
    } elseif (isset($_POST['mark_all_read'])) {
        $conn->query("UPDATE contact_messages SET status = 'read' WHERE status = 'new'");
        set_flash('success', 'All messages marked as read.');
    } elseif (isset($_POST['send_reply'])) {
        $replyText = trim($_POST['reply_text'] ?? '');
        $stmt = $conn->prepare("SELECT * FROM contact_messages WHERE message_id = ?");
        $stmt->bind_param('i', $id); $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $to = $row ? trim(msg_plain($row['email'])) : '';
        if (!$row || $to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            set_flash('danger', 'This sender has no email address. Text them instead.');
        } elseif ($replyText === '') {
            set_flash('danger', 'Please type a reply first.');
        } else {
            $origSubject = trim(msg_plain($row['subject']));
            $subject = 'Re: ' . ($origSubject !== '' ? $origSubject : 'Your message to ' . BARANGAY_NAME);
            $html = mail_contact_reply_html(msg_plain($row['name']), $replyText, $origSubject, msg_plain($row['message']));
            if (send_mail_message($to, msg_plain($row['name']), $subject, $html)) {
                $upd = $conn->prepare("UPDATE contact_messages SET status='read', replied_at=NOW(), replied_by=?, reply_text=?, reply_channel='email' WHERE message_id=?");
                $upd->bind_param('isi', $uidNow, $replyText, $id); $upd->execute();
                log_activity($conn, $uidNow, "Replied by email to contact message #$id");
                set_flash('success', 'Reply emailed to ' . $to . '.');
            } else {
                set_flash('danger', 'The email could not be sent right now (' . ($GLOBALS['__mail_last_error'] ?? 'unknown error') . '). Your reply was not saved. Try again, or contact the sender another way.');
            }
        }
    } elseif (isset($_POST['mark_texted'])) {
        $upd = $conn->prepare("UPDATE contact_messages SET status='read', replied_at=NOW(), replied_by=?, reply_channel='text' WHERE message_id=?");
        $upd->bind_param('ii', $uidNow, $id); $upd->execute();
        log_activity($conn, $uidNow, "Texted sender of contact message #$id");
        set_flash('success', 'Marked as texted.');
    } elseif (isset($_POST['delete_message']) && is_admin()) {
        $stmt = $conn->prepare("DELETE FROM contact_messages WHERE message_id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        log_activity($conn, $_SESSION['user_id'], "Deleted contact message #$id");
        set_flash('success', 'Message deleted.');
    }
    redirect($back);
}

$filter  = $_GET['status'] ?? '';
$search  = trim($_GET['q'] ?? '');
$perPage = 20;
$page    = max(1, (int) ($_GET['page'] ?? 1));

$where = [];
$params = [];
$types = '';
if ($filter === 'new' || $filter === 'read') {
    $where[] = "status = ?";
    $params[] = $filter;
    $types .= 's';
} elseif ($filter === 'replied') {
    $where[] = "replied_at IS NOT NULL";
} elseif ($filter === 'needs_reply') {
    $where[] = "replied_at IS NULL";
}
if ($search !== '') {
    $where[] = "(name LIKE ? OR email LIKE ? OR phone LIKE ? OR subject LIKE ? OR message LIKE ?)";
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like);
    $types .= 'sssss';
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$cnt = $conn->prepare("SELECT COUNT(*) c FROM contact_messages $whereSql");
if ($params) $cnt->bind_param($types, ...$params);
$cnt->execute();
$total = (int) $cnt->get_result()->fetch_assoc()['c'];
$totalPages = max(1, (int) ceil($total / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$stmt = $conn->prepare("SELECT * FROM contact_messages $whereSql ORDER BY (status = 'new') DESC, created_at DESC LIMIT ? OFFSET ?");
$allParams = array_merge($params, [$perPage, $offset]);
$stmt->bind_param($types . 'ii', ...$allParams);
$stmt->execute();
$messages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$unread = (int) $conn->query("SELECT COUNT(*) c FROM contact_messages WHERE status = 'new'")->fetch_assoc()['c'];
$returnQs = http_build_query(array_filter(['status' => $filter, 'q' => $search, 'page' => $page > 1 ? $page : null]));

$page_title = "Messages";
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
  <h4 class="fw-bold mb-0"><i class="bi bi-envelope"></i> Contact Messages
    <?php if ($unread): ?><span class="badge bg-danger ms-1"><?= $unread ?> new</span><?php endif; ?>
  </h4>
  <?php if ($unread): ?>
  <form method="POST" class="m-0">
    <?= csrf_field() ?>
    <button name="mark_all_read" class="btn btn-sm btn-outline-secondary"><i class="bi bi-check2-all"></i> Mark all as read</button>
  </form>
  <?php endif; ?>
</div>

<form method="GET" class="row g-2 mb-3">
  <div class="col-md-5">
    <input type="text" name="q" class="form-control" placeholder="Search name, email, number, subject or message..." value="<?= htmlspecialchars($search) ?>">
  </div>
  <div class="col-md-3">
    <select name="status" class="form-select">
      <option value="">All messages</option>
      <option value="new"  <?= $filter === 'new'  ? 'selected' : '' ?>>New (unread)</option>
      <option value="read" <?= $filter === 'read' ? 'selected' : '' ?>>Read</option>
      <option value="needs_reply" <?= $filter === 'needs_reply' ? 'selected' : '' ?>>Not replied yet</option>
      <option value="replied" <?= $filter === 'replied' ? 'selected' : '' ?>>Replied / texted</option>
    </select>
  </div>
  <div class="col-md-2"><button class="btn btn-brand w-100">Filter</button></div>
</form>

<?php if (count($messages) === 0): ?>
  <div class="card p-4 text-center text-muted">No messages found.</div>
<?php endif; ?>

<?php foreach ($messages as $m):
  $isNew = $m['status'] === 'new';
  $name = msg_plain($m['name']); $email = trim(msg_plain($m['email'] ?? '')); $phone = trim(msg_plain($m['phone'] ?? ''));
  $subject = trim(msg_plain($m['subject'])) !== '' ? msg_plain($m['subject']) : '(no subject)';
  $hasEmail = $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL);
  $replied = !empty($m['replied_at']);
  $smsBody = 'Hello ' . $name . ', this is ' . BARANGAY_NAME . ' replying to your message: ';
  $phoneDigits = preg_replace('/[^0-9+]/', '', $phone);
?>
  <div class="card p-3 mb-3 <?= $isNew ? 'border-primary' : '' ?>">
    <div class="d-flex justify-content-between flex-wrap gap-2">
      <div>
        <strong><?= htmlspecialchars($subject) ?></strong>
        <span class="badge bg-<?= $isNew ? 'primary' : 'secondary' ?> ms-1"><?= $isNew ? 'New' : 'Read' ?></span>
        <?php if ($replied): ?><span class="badge bg-success ms-1"><i class="bi bi-check2"></i> <?= $m['reply_channel'] === 'text' ? 'Texted' : 'Replied by email' ?></span><?php endif; ?>
        <div class="small text-muted">
          From <?= htmlspecialchars($name) ?>
          <?php if ($hasEmail): ?>&middot; <i class="bi bi-envelope"></i> <a href="mailto:<?= htmlspecialchars($email) ?>"><?= htmlspecialchars($email) ?></a><?php endif; ?>
          <?php if ($phone !== ''): ?>&middot; <i class="bi bi-phone"></i> <a href="tel:<?= htmlspecialchars($phoneDigits) ?>"><?= htmlspecialchars($phone) ?></a><?php endif; ?>
          &middot; <?= date('M d, Y g:i A', strtotime($m['created_at'])) ?>
        </div>
      </div>
      <div class="d-flex gap-1 align-items-start flex-wrap">
        <?php if ($hasEmail && !$replied): ?>
          <button class="btn btn-sm btn-brand" type="button" data-bs-toggle="collapse" data-bs-target="#reply<?= (int) $m['message_id'] ?>"><i class="bi bi-reply"></i> Reply by email</button>
        <?php elseif (!$hasEmail && $phone !== '' && !$replied): ?>
          <a class="btn btn-sm btn-brand" href="sms:<?= htmlspecialchars($phoneDigits) ?>?body=<?= rawurlencode($smsBody) ?>"><i class="bi bi-chat-text"></i> Text them</a>
          <form method="POST" class="m-0">
            <?= csrf_field() ?>
            <input type="hidden" name="message_id" value="<?= (int) $m['message_id'] ?>">
            <input type="hidden" name="return_qs" value="<?= htmlspecialchars($returnQs) ?>">
            <button name="mark_texted" class="btn btn-sm btn-outline-success"><i class="bi bi-check2"></i> Mark as texted</button>
          </form>
        <?php endif; ?>
        <form method="POST" class="m-0">
          <?= csrf_field() ?>
          <input type="hidden" name="message_id" value="<?= (int) $m['message_id'] ?>">
          <input type="hidden" name="return_qs" value="<?= htmlspecialchars($returnQs) ?>">
          <?php if ($isNew): ?>
            <button name="mark_read" class="btn btn-sm btn-outline-secondary">Mark read</button>
          <?php else: ?>
            <button name="mark_unread" class="btn btn-sm btn-outline-secondary">Mark unread</button>
          <?php endif; ?>
        </form>
        <?php if (is_admin()): ?>
        <form method="POST" class="m-0" onsubmit="return confirm('Delete this message permanently?');">
          <?= csrf_field() ?>
          <input type="hidden" name="message_id" value="<?= (int) $m['message_id'] ?>">
          <input type="hidden" name="return_qs" value="<?= htmlspecialchars($returnQs) ?>">
          <button name="delete_message" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
        </form>
        <?php endif; ?>
      </div>
    </div>
    <hr class="my-2">
    <div style="white-space: pre-wrap;"><?= htmlspecialchars(msg_plain($m['message'])) ?></div>

    <?php if ($replied && !empty($m['reply_text'])): ?>
      <div class="mt-3 p-2 rounded small" style="background:#eef7ee;border-left:4px solid #198754;white-space:pre-wrap;"><strong>Our reply (<?= date('M d, g:i A', strtotime($m['replied_at'])) ?>):</strong>
<?= htmlspecialchars($m['reply_text']) ?></div>
    <?php elseif ($replied): ?>
      <div class="mt-3 small text-success"><i class="bi bi-check2-circle"></i> Texted on <?= date('M d, Y g:i A', strtotime($m['replied_at'])) ?>.</div>
    <?php endif; ?>

    <?php if ($hasEmail && !$replied): ?>
    <div class="collapse mt-3" id="reply<?= (int) $m['message_id'] ?>">
      <form method="POST" class="m-0">
        <?= csrf_field() ?>
        <input type="hidden" name="message_id" value="<?= (int) $m['message_id'] ?>">
        <input type="hidden" name="return_qs" value="<?= htmlspecialchars($returnQs) ?>">
        <label class="form-label small mb-1">Your reply to <?= htmlspecialchars($name) ?> (sent from the barangay email)</label>
        <textarea name="reply_text" class="form-control mb-2" rows="4" required></textarea>
        <button name="send_reply" class="btn btn-sm btn-brand"><i class="bi bi-send"></i> Send reply</button>
      </form>
    </div>
    <?php endif; ?>
  </div>
<?php endforeach; ?>

<?php render_pagination($page, $totalPages); ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
