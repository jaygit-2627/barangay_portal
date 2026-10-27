<?php
/**
 * Email wording + layout for every message the portal sends.
 * Plain helpers only — nothing here can block a request: if mail is off or
 * fails, the page carries on (see includes/mailer.php).
 */
require_once __DIR__ . '/../config/site.php';

/** Text from the database went through clean() (HTML-escaped). Undo that, then escape once for the email. */
function mail_plain($text) {
    return trim(html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}
function mail_e($text) {
    return htmlspecialchars(mail_plain($text), ENT_QUOTES, 'UTF-8');
}

/** Absolute link into the portal. Uses SITE_URL when set, else the address the visitor used. */
function site_url($path = '') {
    $path = ltrim($path, '/');
    if (SITE_URL !== '') {
        return rtrim(SITE_URL, '/') . '/' . $path;
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $host  = preg_replace('/[^A-Za-z0-9.\-:]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
    return ($https ? 'https' : 'http') . '://' . $host . rtrim(BASE_URL, '/') . '/' . $path;
}

/** "09:00:00" -> "9 AM" */
function mail_fmt_time($time) {
    $ts = strtotime($time);
    return date('i', $ts) === '00' ? date('g A', $ts) : date('g:i A', $ts);
}

/**
 * Shared look: barangay header, content, optional button, footer.
 * $bodyHtml must already be safe HTML (build it with mail_e()).
 */
function mail_layout($heading, $bodyHtml, $buttonLabel = '', $buttonUrl = '', $preheader = '') {
    $brand = '#14305c';
    $gold  = '#c9a227';
    $name  = mail_e(BARANGAY_NAME);
    $logo  = SITE_URL !== ''
        ? '<img src="' . mail_e(site_url('assets/images/logo.png')) . '" width="48" height="48" alt="" style="display:block;border:0;margin:0 auto 8px;">'
        : '';

    $button = '';
    if ($buttonLabel !== '' && $buttonUrl !== '') {
        $u = mail_e($buttonUrl);
        $button = '<p style="margin:24px 0 8px;text-align:center;">'
            . '<a href="' . $u . '" style="background:' . $brand . ';color:#ffffff;text-decoration:none;font-weight:bold;'
            . 'padding:12px 24px;border-radius:6px;display:inline-block;">' . mail_e($buttonLabel) . '</a></p>'
            . '<p style="margin:0;text-align:center;font-size:12px;color:#6b7280;">Button not working? Copy this link into your browser:<br>'
            . '<a href="' . $u . '" style="color:' . $brand . ';word-break:break-all;">' . $u . '</a></p>';
    }

    $footer = MAIL_REPLY_TO !== ''
        ? 'Questions? Reply to this email or visit the barangay hall.'
        : 'This is an automated message. For questions, please visit the barangay hall.';

    $pre = $preheader !== ''
        ? '<span style="display:none;visibility:hidden;opacity:0;height:0;width:0;overflow:hidden;">' . mail_e($preheader) . '</span>'
        : '';

    return '<!DOCTYPE html><html><body style="margin:0;padding:0;background:#eef0f2;">' . $pre
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef0f2;padding:24px 12px;">'
        . '<tr><td align="center">'
        . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:8px;overflow:hidden;font-family:Arial,Helvetica,sans-serif;color:#1d1d1d;">'
        . '<tr><td style="background:' . $brand . ';border-bottom:4px solid ' . $gold . ';padding:20px;text-align:center;color:#ffffff;">'
        . $logo
        . '<div style="font-size:18px;font-weight:bold;">' . $name . '</div>'
        . '<div style="font-size:12px;opacity:.85;">E-Services &amp; Facility Scheduling Portal</div>'
        . '</td></tr>'
        . '<tr><td style="padding:28px 28px 8px;font-size:15px;line-height:1.6;">'
        . '<h2 style="margin:0 0 16px;font-size:20px;color:' . $brand . ';">' . mail_e($heading) . '</h2>'
        . $bodyHtml . $button
        . '</td></tr>'
        . '<tr><td style="padding:20px 28px 24px;font-size:12px;color:#6b7280;border-top:1px solid #e5e7eb;">' . mail_e($footer) . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

/** A small label/value table, e.g. Reference no., Facility, Date. */
function mail_details(array $rows) {
    $out = '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;margin:12px 0;border:1px solid #e5e7eb;border-radius:6px;font-size:14px;">';
    foreach ($rows as $label => $value) {
        if (trim((string) $value) === '') continue;
        $out .= '<tr><td style="padding:8px 12px;color:#6b7280;width:38%;border-bottom:1px solid #f1f1f1;">' . mail_e($label) . '</td>'
              . '<td style="padding:8px 12px;font-weight:bold;border-bottom:1px solid #f1f1f1;">' . mail_e($value) . '</td></tr>';
    }
    return $out . '</table>';
}

function mail_p($text) {
    return '<p style="margin:0 0 14px;">' . mail_e($text) . '</p>';
}

function mail_office_hours_line() {
    return BARANGAY_OFFICE_HOURS !== '' ? ' Office hours: ' . BARANGAY_OFFICE_HOURS . '.' : '';
}

// ---------------------------------------------------------------
// Account emails
// ---------------------------------------------------------------

function mail_welcome_html($firstName, $verifyLink) {
    $body = mail_p("Hi $firstName,")
        . mail_p('Thank you for registering. A barangay staff member will now review the ID you uploaded. Your account will be activated once it is approved, and we will email you again when that happens.')
        . mail_p('Optional: verifying this email address is not required to use the portal, but it helps us reach you for account notices and password resets.');
    return mail_layout('Welcome to the portal', $body, 'Verify my email', $verifyLink, 'Your registration was received.');
}

function mail_id_approved_html($firstName) {
    $body = mail_p("Hi $firstName,")
        . mail_p('Good news: your ID has been approved. You can now log in to request documents and book barangay facilities.');
    return mail_layout('Your account is approved', $body, 'Log in', site_url('index.php#login'), 'You can now log in.');
}

function mail_id_rejected_html($firstName, $reason) {
    $body = mail_p("Hi $firstName,") . mail_p('Your uploaded ID could not be approved.');
    if (trim($reason) !== '') {
        $body .= '<p style="margin:0 0 14px;padding:10px 14px;background:#fdf6e3;border-left:4px solid #c9a227;"><strong>Reason:</strong> ' . mail_e($reason) . '</p>';
    }
    $body .= mail_p('Please visit the barangay hall so we can help you fix this, or contact us for more details.' . mail_office_hours_line());
    return mail_layout('Update on your registration', $body, '', '', 'Your ID could not be approved.');
}

function mail_reset_html($firstName, $resetLink) {
    $body = mail_p("Hi $firstName,")
        . mail_p('We received a request to reset your password. The link below expires in 1 hour.')
        . mail_p("If you didn't ask for this, you can ignore this email. Your password will not change.");
    return mail_layout('Reset your password', $body, 'Choose a new password', $resetLink, 'Password reset link (valid for 1 hour).');
}

function mail_contact_reply_html($name, $replyText, $originalSubject, $originalMessage) {
    $body = mail_p("Hi $name,")
        . '<p style="margin:0 0 14px;white-space:pre-wrap;">' . mail_e($replyText) . '</p>'
        . '<p style="margin:18px 0 6px;font-size:12px;color:#6b7280;">Your original message' . ($originalSubject !== '' ? ' (' . mail_e($originalSubject) . ')' : '') . ':</p>'
        . '<p style="margin:0 0 14px;padding:10px 14px;background:#f5f6f8;border-left:4px solid #c9a227;font-size:13px;color:#4b5563;white-space:pre-wrap;">' . mail_e($originalMessage) . '</p>'
        . mail_p('Thank you for contacting ' . BARANGAY_NAME . '.' . mail_office_hours_line());
    return mail_layout('Reply from ' . BARANGAY_NAME, $body, '', '', 'The barangay has replied to your message.');
}

function mail_verify_html($firstName, $verifyLink) {
    $body = mail_p("Hi $firstName,") . mail_p('Here is your new link to verify this email address.');
    return mail_layout('Verify your email', $body, 'Verify my email', $verifyLink, 'Your new verification link.');
}

// ---------------------------------------------------------------
// Request / booking emails
// ---------------------------------------------------------------

/** [headline, what happened, what to do next] for a status change. */
function mail_status_copy($isBooking, $item, $status) {
    $item = mail_plain($item) !== '' ? mail_plain($item) : ($isBooking ? 'facility' : 'document');
    $hours = mail_office_hours_line();

    if (!$isBooking) {
        $map = [
            'pending'          => ['Request back in queue', "Your $item request is waiting to be processed.", ''],
            'processing'       => ['Your request is being processed', "Your $item request is now being processed by the barangay.", "No action is needed from you. We'll email you again when there is an update."],
            'ready_for_pickup' => ['Ready for pickup', "Your $item is ready.", 'Please bring your valid ID and your reference number to the barangay hall to claim it.' . $hours],
            'released'         => ['Document released', "Your $item has been released.", 'Thank you for using the portal!'],
            'rejected'         => ['Request not approved', "Your $item request could not be approved.", 'Please read the remarks below. You can visit the barangay hall for help or file a new request.' . $hours],
            'cancelled'        => ['Request cancelled', "Your $item request was cancelled.", ''],
        ];
    } else {
        $map = [
            'pending'   => ['Booking back in queue', "Your $item booking is waiting for approval.", ''],
            'approved'  => ['Booking approved', "Your $item booking has been approved.", 'Please arrive on time and bring a valid ID. Fees, if any, are paid at the barangay hall.' . $hours],
            'rejected'  => ['Booking not approved', "Your $item booking could not be approved.", 'Please read the remarks below. You can pick another date or time and submit a new booking.'],
            'cancelled' => ['Booking cancelled', "Your $item booking was cancelled.", ''],
            'completed' => ['Booking completed', "Your $item booking is marked completed.", 'Thank you for using the facility!'],
        ];
    }
    return $map[$status] ?? ['Status updated', "Your " . ($isBooking ? 'booking' : 'request') . " is now: " . status_label($status) . '.', ''];
}

/**
 * Emails a resident when a request/booking changes status. Does nothing for
 * phone-only residents or when mail is off. Sent after the page finishes
 * (see queue_mail) so staff never wait on Gmail.
 *
 * $kindLabel is 'document request' or 'facility booking'; $details is an
 * optional label => value list (e.g. date and time for a booking).
 */
function notify_status_change($email, $firstName, $kindLabel, $refNo, $status, $remarks = '', $item = '', array $details = []) {
    if (empty($email)) return;

    $isBooking = (strpos($kindLabel, 'booking') !== false);
    [$headline, $what, $next] = mail_status_copy($isBooking, $item, $status);

    $rows = ['Reference no.' => $refNo];
    if (mail_plain($item) !== '') $rows[$isBooking ? 'Facility' : 'Document'] = $item;
    foreach ($details as $k => $v) $rows[$k] = $v;
    $rows['Status'] = status_label($status);

    $body = mail_p('Hi ' . mail_plain($firstName) . ',') . mail_p($what) . mail_details($rows);
    if (trim(mail_plain($remarks)) !== '') {
        $body .= '<p style="margin:0 0 14px;padding:10px 14px;background:#fdf6e3;border-left:4px solid #c9a227;"><strong>Remarks from staff:</strong><br>'
              . nl2br(mail_e($remarks)) . '</p>';
    }
    if ($next !== '') $body .= mail_p($next);

    queue_mail($email, $firstName, "$headline ($refNo)",
        mail_layout($headline, $body, 'View my transactions', site_url('my_requests.php'), "$headline - $refNo"));
}

/**
 * Right after a resident submits: "we received it" email to the resident and,
 * a heads-up to every active admin and staff account, at the email on that account.
 * $kind is 'document' or 'booking'. Looks everything up by id so call sites stay one line.
 */
function email_new_submission($conn, $kind, $id) {
    if (!MAIL_ENABLED) return;
    $id = (int) $id;

    if ($kind === 'document') {
        $stmt = $conn->prepare("SELECT dr.reference_no, dr.requested_at, ds.service_name AS item, ds.processing_days, ds.fee, ds.requirements,
                u.first_name, u.last_name, u.email
            FROM document_requests dr
            JOIN document_services ds ON ds.service_id = dr.service_id
            JOIN users u ON u.user_id = dr.user_id
            WHERE dr.request_id = ?");
    } else {
        $stmt = $conn->prepare("SELECT fb.reference_no, fb.event_name, fb.booking_date, fb.start_time, fb.end_time, fb.attendees, f.facility_name AS item,
                u.first_name, u.last_name, u.email
            FROM facility_bookings fb
            JOIN facilities f ON f.facility_id = fb.facility_id
            JOIN users u ON u.user_id = fb.user_id
            WHERE fb.booking_id = ?");
    }
    if (!$stmt) return;
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    if (!$r) return;

    $ref  = $r['reference_no'];
    $who  = mail_plain($r['first_name'] . ' ' . $r['last_name']);
    $when = $kind === 'booking'
        ? date('F j, Y', strtotime($r['booking_date'])) . ', ' . mail_fmt_time($r['start_time']) . ' to ' . mail_fmt_time($r['end_time'])
        : '';

    // ---- 1) Resident confirmation (only if they have an email) ----
    if (!empty($r['email'])) {
        if ($kind === 'document') {
            $rows = ['Reference no.' => $ref, 'Document' => $r['item'], 'Submitted' => date('F j, Y g:i A', strtotime($r['requested_at']))];
            if ((int) $r['processing_days'] > 0) $rows['Usual processing time'] = (int) $r['processing_days'] . ' working day(s)';
            if ((float) $r['fee'] > 0) $rows['Fee (paid at the hall)'] = 'PHP ' . number_format((float) $r['fee'], 2);
            $body = mail_p('Hi ' . mail_plain($r['first_name']) . ',')
                . mail_p('We received your request. Please keep your reference number.')
                . mail_details($rows)
                . mail_p('What happens next: barangay staff will review your request, and we will email you whenever its status changes. When it is ready, bring your valid ID to the barangay hall to claim it.' . mail_office_hours_line());
            if (trim(mail_plain($r['requirements'])) !== '') {
                $body .= mail_p('Requirements for this document: ' . $r['requirements']);
            }
            $heading = 'We received your request';
        } else {
            $rows = ['Reference no.' => $ref, 'Facility' => $r['item'], 'Event' => $r['event_name'], 'Date and time' => $when,
                     'Expected attendees' => (string) (int) $r['attendees']];
            $body = mail_p('Hi ' . mail_plain($r['first_name']) . ',')
                . mail_p('We received your booking request. It is not confirmed yet: barangay staff must approve it first.')
                . mail_details($rows)
                . mail_p('We will email you as soon as it is approved or if we need you to change anything. Fees, if any, are paid at the barangay hall.');
            $heading = 'We received your booking request';
        }
        queue_mail($r['email'], $r['first_name'], "$heading ($ref)",
            mail_layout($heading, $body, 'Track my request', site_url('my_requests.php'), "$heading - $ref"));
    }

    // ---- 2) Heads-up to each admin/staff account, at THEIR OWN email address ----
    $isDoc = ($kind === 'document');
    $rows = ['Reference no.' => $ref, 'Resident' => $who, ($isDoc ? 'Document' : 'Facility') => $r['item']];
    if (!$isDoc) { $rows['Event'] = $r['event_name']; $rows['Date and time'] = $when; }
    $heading = $isDoc ? 'New document request' : 'New facility booking';
    $intro = $isDoc ? 'A resident filed a new document request that needs processing.' : 'A resident requested a facility booking that needs a decision.';
    foreach (mail_internal_recipients($conn, ['admin', 'staff']) as $person) {
        $body = mail_p('Hi ' . mail_plain($person['first_name']) . ',') . mail_p($intro) . mail_details($rows);
        queue_mail($person['email'], $person['first_name'], "$heading ($ref)",
            mail_layout($heading, $body, 'Log in to review', site_url('index.php#login'), "$heading - $ref"));
    }
}

/**
 * Active admin/staff accounts that have an email, as [email, first_name] rows.
 * Each person is emailed separately at the address on their own account.
 */
function mail_internal_recipients($conn, array $roles) {
    $allowed = array_values(array_intersect($roles, ['admin', 'staff']));
    if (!$allowed) return [];
    $in = "'" . implode("','", $allowed) . "'"; // fixed whitelist above, safe to inline
    $res = $conn->query("SELECT first_name, email FROM users
        WHERE role IN ($in) AND status = 'active' AND email IS NOT NULL AND email <> ''");
    return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
}

/** Tell each admin (at their own account email) that a new resident is waiting for ID approval. */
function email_new_registration($conn, $firstName, $lastName, $email, $phone) {
    if (!MAIL_ENABLED) return;
    $contact = !empty($email) ? $email : $phone;
    foreach (mail_internal_recipients($conn, ['admin']) as $person) {
        $body = mail_p('Hi ' . mail_plain($person['first_name']) . ',')
            . mail_p('A new resident registered and is waiting for their ID to be reviewed. They cannot log in until it is approved.')
            . mail_details(['Name' => mail_plain($firstName . ' ' . $lastName), 'Contact' => $contact])
            . mail_p('Log in and open Residents to review the uploaded ID.');
        queue_mail($person['email'], $person['first_name'], 'New resident waiting for ID approval',
            mail_layout('New registration to review', $body, 'Log in to review', site_url('index.php#login'), 'A new resident is waiting for ID approval.'));
    }
}
