<?php
/**
 * Facility booking helpers: whole-hour time slots + availability calendar.
 * Used by request.php.
 */

// Bookable window (24-hour clock). A booking may start at FIRST_HOUR at the
// earliest and must end by LAST_HOUR. Change these to match barangay hours.
if (!defined('BOOKING_FIRST_HOUR')) define('BOOKING_FIRST_HOUR', 6);   // 6 AM
if (!defined('BOOKING_LAST_HOUR'))  define('BOOKING_LAST_HOUR', 22);   // 10 PM

/** 13 -> "1 PM" (no minutes). */
function booking_hour_label($h) {
    $h = (int) $h;
    return (($h % 12) ?: 12) . ' ' . ($h >= 12 && $h < 24 ? 'PM' : 'AM');
}

/** Format a stored TIME for display: "09:00:00" -> "9 AM" (keeps minutes only if an old record has them). */
function booking_fmt_time($time) {
    $ts = strtotime($time);
    return date('i', $ts) === '00' ? date('g A', $ts) : date('g:i A', $ts);
}

/** Accepts "09:00" or "09:00:00" (whole hours only). Returns the hour (0-23) or null. */
function booking_parse_hour($value) {
    if (preg_match('/^([01]?\d|2[0-3]):00(:00)?$/', trim((string) $value), $m)) {
        return (int) $m[1];
    }
    return null;
}

/**
 * Validates the posted start/end hours. Appends to $errors and returns
 * [start_time, end_time] as "HH:00:00" strings ('' when invalid).
 */
function booking_read_hours(array $post, array &$errors) {
    $sh = booking_parse_hour($post['start_time'] ?? '');
    $eh = booking_parse_hour($post['end_time'] ?? '');
    if ($sh === null || $eh === null) {
        $errors[] = 'Please choose a start hour and an end hour.';
    } elseif ($sh < BOOKING_FIRST_HOUR || $eh > BOOKING_LAST_HOUR) {
        $errors[] = 'Bookings are available from ' . booking_hour_label(BOOKING_FIRST_HOUR)
                  . ' to ' . booking_hour_label(BOOKING_LAST_HOUR) . '.';
    } elseif ($eh <= $sh) {
        $errors[] = 'End time must be after start time.';
    } else {
        return [sprintf('%02d:00:00', $sh), sprintf('%02d:00:00', $eh)];
    }
    return ['', ''];
}

/**
 * Pending + approved bookings from today onward, grouped as
 * [facility_id][Y-m-d] = [[startHour, endHour, status], ...].
 * Only times and status are exposed (no names or event details).
 */
function booking_schedule_data($conn) {
    $from = date('Y-m-d');
    $to   = date('Y-m-d', strtotime('+13 months'));
    $stmt = $conn->prepare("SELECT facility_id, booking_date, start_time, end_time, status
        FROM facility_bookings
        WHERE status IN ('pending','approved') AND booking_date BETWEEN ? AND ?
        ORDER BY booking_date, start_time");
    $stmt->bind_param('ss', $from, $to);
    $stmt->execute();
    $out = [];
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $start = (int) substr($r['start_time'], 0, 2);
        $end   = (int) substr($r['end_time'], 0, 2) + ((int) substr($r['end_time'], 3, 2) > 0 ? 1 : 0);
        $out[(int) $r['facility_id']][$r['booking_date']][] = [$start, $end, $r['status']];
    }
    return $out;
}

/** Prints the schedule data + calendar script. Call once per page, before the footer include. */
function booking_render_assets($conn) {
    $json = json_encode([
        'schedule' => booking_schedule_data($conn),
        'first'    => BOOKING_FIRST_HOUR,
        'last'     => BOOKING_LAST_HOUR,
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    echo "<script>window.BOOKING_DATA = $json;</script>\n";
    echo '<script src="' . BASE_URL . 'assets/js/booking.js?v=' . asset_version('assets/js/booking.js') . "\"></script>\n";
}

/**
 * Renders the availability calendar + date / start hour / end hour fields.
 *   $facilitySelector  CSS selector of the facility <select> (request.php), or
 *   $facilityId        a fixed facility id (optional; request.php uses the selector instead).
 */
function booking_render_fields(array $old = [], $facilitySelector = '', $facilityId = 0) {
    $attr = $facilityId
        ? 'data-facility-id="' . (int) $facilityId . '"'
        : 'data-facility-select="' . htmlspecialchars($facilitySelector) . '"';
    $oldStart = booking_parse_hour($old['start_time'] ?? '');
    $oldEnd   = booking_parse_hour($old['end_time'] ?? '');
    ?>
    <div class="col-12 booking-widget" <?= $attr ?>>
      <div class="row g-3">
        <div class="col-12">
          <label class="form-label mb-1">Check the schedule</label>
          <div class="bk-cal" aria-live="polite"></div>
          <div class="bk-legend small text-muted">
            <span><i class="bk-sw bk-sw-partial"></i> Has bookings</span>
            <span><i class="bk-sw bk-sw-full"></i> Fully booked</span>
            <span><i class="bk-sw bk-sw-sel"></i> Selected</span>
          </div>
          <div class="bk-info small mt-2"></div>
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label">Date <span class="text-danger">*</span></label>
          <input type="date" name="booking_date" class="form-control bk-date" required
                 value="<?= htmlspecialchars($old['booking_date'] ?? '') ?>">
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label">Start <span class="text-danger">*</span></label>
          <select name="start_time" class="form-select bk-start" required>
            <option value="">Hour</option>
            <?php for ($h = BOOKING_FIRST_HOUR; $h < BOOKING_LAST_HOUR; $h++): ?>
              <option value="<?= sprintf('%02d:00', $h) ?>" <?= $oldStart === $h ? 'selected' : '' ?>><?= booking_hour_label($h) ?></option>
            <?php endfor; ?>
          </select>
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label">End <span class="text-danger">*</span></label>
          <select name="end_time" class="form-select bk-end" required>
            <option value="">Hour</option>
            <?php for ($h = BOOKING_FIRST_HOUR + 1; $h <= BOOKING_LAST_HOUR; $h++): ?>
              <option value="<?= sprintf('%02d:00', $h) ?>" <?= $oldEnd === $h ? 'selected' : '' ?>><?= booking_hour_label($h) ?></option>
            <?php endfor; ?>
          </select>
        </div>
      </div>
    </div>
    <?php
}
