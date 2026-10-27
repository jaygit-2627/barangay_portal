<?php
/**
 * In-app notifications + request status history.
 *
 *  - notifications            : one row per recipient (so every admin/staff keeps
 *                               their own read/unread state).
 *  - request_status_history   : every status change of a document request or
 *                               facility booking, shown to residents as a
 *                               tracking timeline on My Transactions.
 *
 * Both tables are created automatically the first time they are needed
 * (same approach as ensure_form_data_column()), so nothing breaks if the
 * SQL file hasn't been imported yet. sql/add_notifications.sql does the same
 * thing by hand if you prefer.
 *
 * Notifications are a nice-to-have: nothing here may ever block the
 * request/booking action that triggered it.
 */

/** Creates the notification tables if they don't exist yet (one cheap query per page load). */
function notif_ensure_tables($conn) {
    static $done = false;
    if ($done) return;
    $done = true;

    $conn->query("CREATE TABLE IF NOT EXISTS `notifications` (
        `notification_id` INT(11) NOT NULL AUTO_INCREMENT,
        `user_id` INT(11) NOT NULL,
        `type` VARCHAR(40) NOT NULL,
        `title` VARCHAR(150) NOT NULL,
        `message` VARCHAR(500) NOT NULL,
        `link` VARCHAR(255) DEFAULT NULL,
        `is_read` TINYINT(1) NOT NULL DEFAULT 0,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`notification_id`),
        KEY `idx_notif_user` (`user_id`, `is_read`, `notification_id`),
        CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS `request_status_history` (
        `history_id` INT(11) NOT NULL AUTO_INCREMENT,
        `request_type` ENUM('document','booking') NOT NULL,
        `request_id` INT(11) NOT NULL,
        `status` VARCHAR(30) NOT NULL,
        `remarks` VARCHAR(255) DEFAULT NULL,
        `changed_by` INT(11) DEFAULT NULL,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`history_id`),
        KEY `idx_history_request` (`request_type`, `request_id`, `history_id`),
        CONSTRAINT `fk_history_changed_by` FOREIGN KEY (`changed_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/**
 * Text coming out of clean() is already HTML-escaped. Notifications are escaped
 * again on output, so store them as plain text to avoid "&amp;#039;" garbage.
 */
function notif_plain($text) {
    return trim(html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

function notif_cut($text, $max) {
    return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1) . '…' : $text;
}

/** Full name of a user (plain text), or 'A resident' if not found. */
function notif_user_name($conn, $userId) {
    $stmt = $conn->prepare("SELECT first_name, last_name FROM users WHERE user_id = ?");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $u = $stmt->get_result()->fetch_assoc();
    return $u ? notif_plain($u['first_name'] . ' ' . $u['last_name']) : 'A resident';
}

/** Sends one notification to one user. $link is relative to BASE_URL. */
function notif_create($conn, $userId, $type, $title, $message, $link = null) {
    notif_ensure_tables($conn);
    $title   = notif_cut(notif_plain($title), 150);
    $message = notif_cut(notif_plain($message), 500);
    $stmt = $conn->prepare("INSERT INTO notifications (user_id, type, title, message, link) VALUES (?, ?, ?, ?, ?)");
    if (!$stmt) return false;
    $stmt->bind_param('issss', $userId, $type, $title, $message, $link);
    return $stmt->execute();
}

/**
 * Notifies every active admin and staff account. Each role gets its own link
 * because the two portals live in different folders.
 */
function notify_internal($conn, $type, $title, $message, $adminLink, $staffLink, $excludeUserId = 0) {
    notif_ensure_tables($conn);
    $res = $conn->query("SELECT user_id, role FROM users WHERE role IN ('admin','staff') AND status = 'active'");
    if (!$res) return;
    while ($u = $res->fetch_assoc()) {
        if ((int) $u['user_id'] === (int) $excludeUserId) continue;
        notif_create($conn, (int) $u['user_id'], $type, $title, $message,
            $u['role'] === 'admin' ? $adminLink : $staffLink);
    }
}

/**
 * Notifies every active ADMIN account only (staff cannot manage residents or IDs).
 * Never blocks the action that triggered it: any failure is logged and ignored.
 */
function notify_admins($conn, $type, $title, $message, $link) {
    try {
        notif_ensure_tables($conn);
        $res = $conn->query("SELECT user_id FROM users WHERE role = 'admin' AND status = 'active'");
        if (!$res) return;
        while ($u = $res->fetch_assoc()) {
            notif_create($conn, (int) $u['user_id'], $type, $title, $message, $link);
        }
    } catch (Throwable $e) {
        error_log('notify_admins failed: ' . $e->getMessage());
    }
}

function notif_unread_count($conn, $userId) {
    notif_ensure_tables($conn);
    $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    return (int) $stmt->get_result()->fetch_assoc()['c'];
}

function notif_latest_id($conn, $userId) {
    notif_ensure_tables($conn);
    $stmt = $conn->prepare("SELECT COALESCE(MAX(notification_id), 0) AS m FROM notifications WHERE user_id = ?");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    return (int) $stmt->get_result()->fetch_assoc()['m'];
}

/** Newest notifications first. 'age' = seconds since created (computed by MySQL so time zones can't skew it). */
function notif_recent($conn, $userId, $limit = 6) {
    notif_ensure_tables($conn);
    $stmt = $conn->prepare("SELECT notification_id, type, title, message, link, is_read, created_at,
            TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age
        FROM notifications WHERE user_id = ? ORDER BY notification_id DESC LIMIT ?");
    $stmt->bind_param('ii', $userId, $limit);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function notif_time_ago($seconds, $createdAt = null) {
    $s = max(0, (int) $seconds);
    if ($s < 60)      return 'Just now';
    if ($s < 3600)    return floor($s / 60) . ' min ago';
    if ($s < 86400)   { $h = (int) floor($s / 3600); return $h . ' hr' . ($h > 1 ? 's' : '') . ' ago'; }
    if ($s < 604800)  { $d = (int) floor($s / 86400); return $d . ' day' . ($d > 1 ? 's' : '') . ' ago'; }
    return $createdAt ? date('M d, Y', strtotime($createdAt)) : floor($s / 86400) . ' days ago';
}

/** [bootstrap icon, colour class] for a notification type such as "doc_ready_for_pickup". */
function notif_icon($type) {
    $map = [
        'new_document'       => ['bi-file-earmark-plus', 'notif-blue'],
        'new_booking'        => ['bi-calendar-plus',     'notif-blue'],
        'new_resident'       => ['bi-person-plus',       'notif-blue'],
        'resident_cancelled' => ['bi-x-circle',          'notif-red'],
        'processing'         => ['bi-hourglass-split',   'notif-blue'],
        'ready_for_pickup'   => ['bi-box-seam',          'notif-green'],
        'released'           => ['bi-check-circle-fill', 'notif-green'],
        'approved'           => ['bi-calendar-check',    'notif-green'],
        'completed'          => ['bi-flag-fill',         'notif-green'],
        'rejected'           => ['bi-x-octagon',         'notif-red'],
        'cancelled'          => ['bi-slash-circle',      'notif-dark'],
        'pending'            => ['bi-clock',             'notif-gray'],
    ];
    if (isset($map[$type])) return $map[$type];
    // doc_<status> / booking_<status>
    $status = preg_replace('/^(doc|booking)_/', '', $type);
    return $map[$status] ?? ['bi-bell', 'notif-gray'];
}

// ---------------------------------------------------------------
// Status history (resident tracking timeline)
// ---------------------------------------------------------------

function record_status_history($conn, $kind, $requestId, $status, $remarks = '', $changedBy = null) {
    notif_ensure_tables($conn);
    $remarks = notif_cut(notif_plain($remarks), 255);
    $stmt = $conn->prepare("INSERT INTO request_status_history (request_type, request_id, status, remarks, changed_by)
        VALUES (?, ?, ?, ?, ?)");
    if (!$stmt) return;
    $stmt->bind_param('sissi', $kind, $requestId, $status, $remarks, $changedBy);
    $stmt->execute();
}

/**
 * History rows for many requests at once: [request_id => [row, row, ...]] oldest first.
 * $kind is 'document' or 'booking'; $ids is a list of request/booking ids.
 */
function status_history_for($conn, $kind, array $ids) {
    notif_ensure_tables($conn);
    $out = [];
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) return $out;
    $in = implode(',', $ids); // ints only — safe to inline
    $stmt = $conn->prepare("SELECT request_id, status, remarks, created_at FROM request_status_history
        WHERE request_type = ? AND request_id IN ($in) ORDER BY history_id ASC");
    $stmt->bind_param('s', $kind);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $out[(int) $r['request_id']][] = $r;
    }
    return $out;
}

// ---------------------------------------------------------------
// Resident-facing wording
// ---------------------------------------------------------------

/** [title, message] shown to the resident when a request/booking changes status. */
function notif_resident_text($kind, $item, $ref, $status) {
    if ($kind === 'document') {
        $texts = [
            'pending'          => ['Request back in queue',   "Your $item request ($ref) is waiting to be processed."],
            'processing'       => ['Request being processed', "Your $item request ($ref) is now being processed by the barangay."],
            'ready_for_pickup' => ['Ready for pickup',        "Your $item ($ref) is ready for pickup. Please bring your valid ID to the barangay hall to claim it."],
            'released'         => ['Document released',       "Your $item ($ref) has been released. Thank you!"],
            'rejected'         => ['Request rejected',        "Your $item request ($ref) was rejected."],
            'cancelled'        => ['Request cancelled',       "Your $item request ($ref) was cancelled."],
        ];
    } else {
        $texts = [
            'pending'   => ['Booking back in queue', "Your $item booking ($ref) is waiting for approval."],
            'approved'  => ['Booking approved',      "Your $item booking ($ref) has been approved."],
            'rejected'  => ['Booking rejected',      "Your $item booking ($ref) was rejected."],
            'cancelled' => ['Booking cancelled',     "Your $item booking ($ref) was cancelled."],
            'completed' => ['Booking completed',     "Your $item booking ($ref) is marked completed."],
        ];
    }
    return $texts[$status] ?? ['Status updated', "Your $item ($ref) is now: " . status_label($status) . '.'];
}

/**
 * Single entry point for admin AND staff status updates (documents and bookings).
 *   1. saves the new status/remarks,
 *   2. records it in the tracking history,
 *   3. sends the resident an in-app notification (+ the existing email),
 * but only when the status or remarks actually changed, so re-saving an
 * unchanged form doesn't spam the resident.
 *
 * $status / $remarks are expected to be validated / clean()'d by the caller.
 * Returns false if the request/booking doesn't exist.
 */
function apply_request_status($conn, $kind, $id, $status, $remarks, $actorId) {
    notif_ensure_tables($conn);

    if ($kind === 'document') {
        $sel = $conn->prepare("SELECT dr.reference_no, dr.user_id, dr.status, dr.remarks, ds.service_name AS item,
                u.first_name, u.email
            FROM document_requests dr
            JOIN document_services ds ON ds.service_id = dr.service_id
            JOIN users u ON u.user_id = dr.user_id
            WHERE dr.request_id = ?");
        $upd = $conn->prepare("UPDATE document_requests SET status=?, remarks=?, processed_by=? WHERE request_id=?");
        $emailLabel = 'document request';
    } else {
        $sel = $conn->prepare("SELECT fb.reference_no, fb.user_id, fb.status, fb.remarks, f.facility_name AS item,
                fb.booking_date, fb.start_time, fb.end_time,
                u.first_name, u.email
            FROM facility_bookings fb
            JOIN facilities f ON f.facility_id = fb.facility_id
            JOIN users u ON u.user_id = fb.user_id
            WHERE fb.booking_id = ?");
        $upd = $conn->prepare("UPDATE facility_bookings SET status=?, remarks=?, processed_by=? WHERE booking_id=?");
        $emailLabel = 'facility booking';
    }

    $GLOBALS['__status_mail_note'] = '';
    ensure_phone_contact_columns($conn);
    $sel->bind_param('i', $id);
    $sel->execute();
    $row = $sel->get_result()->fetch_assoc();
    if (!$row) return false;

    $upd->bind_param('ssii', $status, $remarks, $actorId, $id);
    $upd->execute();

    $changed = ($row['status'] !== $status) || (trim((string) $row['remarks']) !== trim((string) $remarks));
    if (!$changed) {
        $GLOBALS['__status_mail_note'] = 'Nothing was changed, so no notification or email was sent.';
        return true;
    }

    $item = notif_plain($row['item']);
    $ref  = $row['reference_no'];

    if ($row['status'] !== $status) {
        // New status = a new text may be needed, so clear any earlier "texted" mark.
        $tbl = $kind === 'document' ? 'document_requests' : 'facility_bookings';
        $pk  = $kind === 'document' ? 'request_id' : 'booking_id';
        $conn->query("UPDATE $tbl SET phone_contacted_at = NULL, phone_contacted_by = NULL WHERE $pk = " . (int) $id);
    }
    record_status_history($conn, $kind, $id, $status, $remarks, $actorId);

    [$title, $message] = notif_resident_text($kind, $item, $ref, $status);
    $plainRemarks = notif_plain($remarks);
    if ($plainRemarks !== '') $message .= ' Remarks: ' . $plainRemarks;

    notif_create($conn, (int) $row['user_id'],
        ($kind === 'document' ? 'doc_' : 'booking_') . $status,
        $title, $message,
        'my_requests.php?track=' . ($kind === 'document' ? 'doc' : 'book') . '-' . (int) $id);

    $mailDetails = [];
    if ($kind === 'booking') {
        $mailDetails['Date and time'] = date('F j, Y', strtotime($row['booking_date']))
            . ', ' . mail_fmt_time($row['start_time']) . ' to ' . mail_fmt_time($row['end_time']);
    }
    if (empty($row['email'])) {
        $GLOBALS['__status_mail_note'] = 'This resident has no email on their account, so only the portal notification was sent. Please text them, then press "Mark as texted" on the request.';
    } elseif (!MAIL_ENABLED) {
        $GLOBALS['__status_mail_note'] = 'Email is turned off (MAIL_ENABLED in config/mail.php), so no email was sent.';
    } else {
        $GLOBALS['__status_mail_note'] = 'Email is being sent to ' . $row['email'] . '.';
    }
    notify_status_change($row['email'], $row['first_name'], $emailLabel, $ref, $status, $remarks, $item, $mailDetails);
    return true;
}

/** Plain-text note about the email for the last apply_request_status() call, ready to add to a flash message. */
function status_mail_note() {
    $note = $GLOBALS['__status_mail_note'] ?? '';
    return $note === '' ? '' : ' ' . $note;
}

/** A resident cancelled their own pending request/booking: tell admin + staff. */
function notify_cancelled_by_resident($conn, $kind, $id, $residentId) {
    if ($kind === 'document') {
        $stmt = $conn->prepare("SELECT dr.reference_no, ds.service_name AS item FROM document_requests dr
            JOIN document_services ds ON ds.service_id = dr.service_id WHERE dr.request_id = ?");
        $label = 'request';
    } else {
        $stmt = $conn->prepare("SELECT fb.reference_no, f.facility_name AS item FROM facility_bookings fb
            JOIN facilities f ON f.facility_id = fb.facility_id WHERE fb.booking_id = ?");
        $label = 'booking';
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if (!$row) return;

    record_status_history($conn, $kind, $id, 'cancelled', 'Cancelled by resident', $residentId);

    $name = notif_user_name($conn, $residentId);
    $ref  = $row['reference_no'];
    $q    = '?q=' . urlencode($ref);
    $isDoc = $kind === 'document';
    notify_internal($conn, 'resident_cancelled',
        ($isDoc ? 'Request' : 'Booking') . ' cancelled by resident',
        "$name cancelled their " . notif_plain($row['item']) . " $label ($ref).",
        $isDoc ? 'admin/manage_requests.php' . $q : 'admin/manage_bookings.php' . $q,
        $isDoc ? 'staff/requests.php' . $q        : 'staff/bookings.php' . $q);
}


/**
 * The bell icon + dropdown (Facebook-style). There is no separate notifications page:
 * clicking the bell opens the list, clicking a notification opens the thing it is about.
 *   $variant 'nav' = resident navbar item, 'btn' = round button for the admin/staff bars.
 * assets/js/notifications.js finds these elements through their data-notif-* attributes,
 * so the bell can appear more than once on a page (e.g. desktop bar + mobile bar).
 */
function notif_render_bell($variant, $unread) {
    $badge  = $unread > 99 ? '99+' : (string) $unread;
    $hidden = $unread > 0 ? '' : 'hidden';
    $isNav  = $variant === 'nav';
    echo $isNav ? '<li class="nav-item dropdown ms-lg-2">' : '<div class="dropdown notif-dropdown">';
    if ($isNav) {
        echo '<a class="nav-link notif-bell" href="#" role="button" data-notif-toggle data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Notifications">'
           . '<i class="bi bi-bell-fill"></i><span class="d-lg-none ms-2">NOTIFICATIONS</span>'
           . '<span class="notif-badge" data-notif-badge ' . $hidden . '>' . $badge . '</span></a>';
    } else {
        echo '<button type="button" class="notif-btn" data-notif-toggle data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Notifications">'
           . '<i class="bi bi-bell-fill"></i>'
           . '<span class="notif-badge" data-notif-badge ' . $hidden . '>' . $badge . '</span></button>';
    }
    echo '<div class="dropdown-menu dropdown-menu-end notif-menu p-0">'
       . '<div class="notif-menu-head"><strong>Notifications</strong>'
       . '<button type="button" class="notif-markall" data-notif-markall>Mark all as read</button></div>'
       . '<div class="notif-menu-list" data-notif-list><div class="notif-empty">Loading…</div></div>'
       . '</div>';
    echo $isNav ? '</li>' : '</div>';
}


// ---------------------------------------------------------------
// Residents with no email: staff text them, then mark the request as "texted"
// ---------------------------------------------------------------

/** Adds the "texted" columns to document_requests / facility_bookings when they are missing. */
function ensure_phone_contact_columns($conn) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        foreach (['document_requests', 'facility_bookings'] as $t) {
            $res = $conn->query("SHOW COLUMNS FROM `$t` LIKE 'phone_contacted_at'");
            if ($res && $res->num_rows === 0) {
                $conn->query("ALTER TABLE `$t` ADD COLUMN phone_contacted_at DATETIME NULL, ADD COLUMN phone_contacted_by INT NULL");
            }
        }
    } catch (Throwable $e) {
        error_log('ensure_phone_contact_columns failed: ' . $e->getMessage());
    }
}

/** Contact-form upgrade: optional email OR mobile number, plus reply tracking. Runs once, safe to repeat. */
function ensure_contact_message_columns($conn) {
    static $done = false;
    if ($done) return;
    $done = true;
    // Each step is separate so one failure can't block the others.
    $steps = [
        'phone'         => "ADD COLUMN `phone` varchar(30) NULL",
        'replied_at'    => "ADD COLUMN `replied_at` datetime NULL",
        'replied_by'    => "ADD COLUMN `replied_by` int(11) NULL",
        'reply_text'    => "ADD COLUMN `reply_text` text NULL",
        'reply_channel' => "ADD COLUMN `reply_channel` varchar(10) NULL",
    ];
    foreach ($steps as $col => $sql) {
        try {
            $res = $conn->query("SHOW COLUMNS FROM `contact_messages` LIKE '$col'");
            if ($res && $res->num_rows === 0) {
                $conn->query("ALTER TABLE `contact_messages` $sql");
            }
        } catch (Throwable $e) {
            error_log("ensure_contact_message_columns ($col) failed: " . $e->getMessage());
        }
    }
    try {
        $conn->query("ALTER TABLE `contact_messages` MODIFY `email` varchar(150) NULL");
    } catch (Throwable $e) {
        error_log('ensure_contact_message_columns (email null) failed: ' . $e->getMessage());
    }
}

/** Statuses where a resident without email has to be told by phone. */
function phone_call_statuses($kind) {
    return $kind === 'booking' ? ['approved', 'rejected'] : ['ready_for_pickup', 'rejected'];
}

/** SQL conditions (needs the users table joined as u) for "no email, has phone, status needs a text, not texted yet". */
function phone_call_where($kind) {
    $a  = $kind === 'booking' ? 'fb' : 'dr';
    $in = "'" . implode("','", phone_call_statuses($kind)) . "'";
    return " AND (u.email IS NULL OR u.email = '') AND u.phone IS NOT NULL AND u.phone <> ''"
         . " AND $a.status IN ($in) AND $a.phone_contacted_at IS NULL";
}

/** How many requests/bookings are waiting for a text message. */
function count_phone_calls_needed($conn, $kind) {
    ensure_phone_contact_columns($conn);
    $tbl = $kind === 'booking' ? 'facility_bookings fb' : 'document_requests dr';
    $key = $kind === 'booking' ? 'fb.user_id' : 'dr.user_id';
    try {
        $res = $conn->query("SELECT COUNT(*) c FROM $tbl JOIN users u ON u.user_id = $key WHERE 1=1" . phone_call_where($kind));
        return (int) $res->fetch_assoc()['c'];
    } catch (Throwable $e) {
        return 0;
    }
}

function set_phone_contacted($conn, $kind, $id, $actorId, $contacted) {
    ensure_phone_contact_columns($conn);
    $tbl = $kind === 'booking' ? 'facility_bookings' : 'document_requests';
    $pk  = $kind === 'booking' ? 'booking_id' : 'request_id';
    if ($contacted) {
        $stmt = $conn->prepare("UPDATE $tbl SET phone_contacted_at = NOW(), phone_contacted_by = ? WHERE $pk = ?");
        $stmt->bind_param('ii', $actorId, $id);
    } else {
        $stmt = $conn->prepare("UPDATE $tbl SET phone_contacted_at = NULL, phone_contacted_by = NULL WHERE $pk = ?");
        $stmt->bind_param('i', $id);
    }
    $stmt->execute();
    return $stmt->affected_rows > 0;
}

/** Handles the "Mark as texted" / "Undo" buttons. Call once near the top of each staff/admin list page. */
function handle_phone_contact_post($conn, $kind, $redirectPath) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['phone_contact'])) return;
    verify_csrf($redirectPath);
    $id   = (int) ($_POST['item_id'] ?? 0);
    $mark = ($_POST['phone_contact'] === 'mark');
    if ($id > 0 && set_phone_contacted($conn, $kind, $id, $_SESSION['user_id'], $mark)) {
        log_activity($conn, $_SESSION['user_id'], ($mark ? 'Marked as texted' : 'Removed the texted mark') . " ($kind #$id)");
        set_flash('success', $mark ? 'Marked as texted.' : 'Texted mark removed.');
    } else {
        set_flash('warning', 'Nothing was changed.');
    }
    $qs = $_SERVER['QUERY_STRING'] ?? '';
    redirect($redirectPath . ($qs !== '' ? '?' . $qs : ''));
}

/** Text-to-do block for one table row (shows nothing for residents who have an email). */
function render_phone_contact($kind, array $row, $id) {
    if (!empty($row['email'])) return;
    if (!in_array($row['status'], phone_call_statuses($kind), true)) return;

    $phone = trim((string) ($row['phone'] ?? ''));
    echo '<div class="small mt-2">';
    if ($phone === '') {
        echo '<span class="badge bg-secondary">No email or phone on file</span></div>';
        return;
    }
    $sms = htmlspecialchars(preg_replace('/[^0-9+]/', '', $phone));
    $contacted = !empty($row['phone_contacted_at']);
    if ($contacted) {
        echo '<span class="text-success"><i class="bi bi-check2-circle"></i> Texted ' . date('M d, g:i A', strtotime($row['phone_contacted_at'])) . '</span>';
        $btn = '<button type="submit" name="phone_contact" value="clear" class="btn btn-link btn-sm p-0 ms-2">Undo</button>';
    } else {
        echo '<span class="badge bg-warning text-dark">No email: text needed</span> '
           . '<a href="sms:' . $sms . '" class="text-decoration-none"><i class="bi bi-chat-dots"></i> ' . htmlspecialchars($phone) . '</a>';
        $btn = '<button type="submit" name="phone_contact" value="mark" class="btn btn-outline-success btn-sm py-0 ms-2">Mark as texted</button>';
    }
    echo '<form method="POST" class="d-inline">' . csrf_field()
       . '<input type="hidden" name="item_id" value="' . (int) $id . '">' . $btn . '</form></div>';
}

/** Banner for dashboards: how many residents are still waiting for a text. */
function render_phone_call_banner($conn, $docLink, $bookLink) {
    $d = count_phone_calls_needed($conn, 'document');
    $b = count_phone_calls_needed($conn, 'booking');
    if ($d + $b === 0) return;
    echo '<div class="alert alert-warning d-flex align-items-center gap-2 mb-4"><i class="bi bi-chat-dots fs-5"></i><div>'
       . '<strong>' . ($d + $b) . ' resident(s) without email</strong> are waiting for a text message. '
       . ($d ? '<a href="' . htmlspecialchars($docLink) . '">' . $d . ' document request(s)</a>' : '')
       . ($d && $b ? ' &middot; ' : '')
       . ($b ? '<a href="' . htmlspecialchars($bookLink) . '">' . $b . ' booking(s)</a>' : '')
       . '</div></div>';
}
