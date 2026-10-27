<?php
/**
 * Backend for the notification bell (there is no separate notifications page):
 *   GET  ?go=ID          mark one notification read, then open the page it points to
 *   POST action=mark_all mark everything read (CSRF-protected), returns the fresh feed
 *   GET  (no params)     JSON feed: unread count + latest notifications
 * Only ever touches the logged-in user's own notifications.
 */
require_once __DIR__ . '/includes/auth.php';

// ---- Open one notification: mark it read, then go to what it is about ----
if (isset($_GET['go'])) {
    require_login();
    $uid = (int) $_SESSION['user_id'];
    $id  = (int) $_GET['go'];

    $stmt = $conn->prepare("SELECT link FROM notifications WHERE notification_id = ? AND user_id = ?");
    $stmt->bind_param('ii', $id, $uid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if ($row) {
        $mark = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND user_id = ?");
        $mark->bind_param('ii', $id, $uid);
        $mark->execute();
    }

    // Links are always written by the server, but only follow plain internal paths anyway.
    $link = (string) ($row['link'] ?? '');
    if (!preg_match('#^[A-Za-z0-9_/\-]+\.php(\?[A-Za-z0-9_=&%.\-]*)?$#', $link)) {
        $link = role_home();
    }
    redirect($link);
}

header('Content-Type: application/json; charset=utf-8');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'not_logged_in']);
    exit;
}

$uid = (int) $_SESSION['user_id'];
notif_ensure_tables($conn);

// ---- Mark all as read ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_all') {
    $submitted = $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $submitted)) {
        http_response_code(403);
        echo json_encode(['error' => 'bad_token']);
        exit;
    }
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
    $stmt->bind_param('i', $uid);
    $stmt->execute();
}

session_write_close(); // polling shouldn't hold the session lock

// Housekeeping (now and then): drop this person's read notifications older than 60 days.
if (mt_rand(1, 20) === 1) {
    $prune = $conn->prepare("DELETE FROM notifications WHERE user_id = ? AND is_read = 1 AND created_at < (NOW() - INTERVAL 60 DAY)");
    $prune->bind_param('i', $uid);
    $prune->execute();
}

$items = [];
foreach (notif_recent($conn, $uid, 15) as $n) {
    [$icon, $color] = notif_icon($n['type']);
    $items[] = [
        'id'      => (int) $n['notification_id'],
        'title'   => $n['title'],
        'message' => $n['message'],
        'url'     => BASE_URL . 'notifications_feed.php?go=' . (int) $n['notification_id'],
        'read'    => (bool) $n['is_read'],
        'ago'     => notif_time_ago($n['age'], $n['created_at']),
        'icon'    => $icon,
        'color'   => $color,
    ];
}

echo json_encode([
    'unread' => notif_unread_count($conn, $uid),
    'items'  => $items,
]);
