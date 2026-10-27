<?php
/**
 * Public-facing site settings used by the emails.
 * No passwords live in this file, so it is safe to keep in version control.
 */

// The real address of the portal, WITH a trailing slash, e.g. 'https://portal.example.gov.ph/'.
// Leave '' while testing locally (links are then built from the browser address).
// Set it before going live so email links can't be influenced by a visitor's Host header.
if (!defined('SITE_URL')) define('SITE_URL', rtrim(getenv('SITE_URL') ?: '', '/') . ((getenv('SITE_URL') ?: '') !== '' ? '/' : ''));

if (!defined('BARANGAY_NAME')) define('BARANGAY_NAME', 'Barangay Daang-Bakal, Mandaluyong City');

// Shown in "ready for pickup" / "approved" emails. Leave '' to hide the line.
// Example: 'Monday to Friday, 8:00 AM to 5:00 PM'
if (!defined('BARANGAY_OFFICE_HOURS')) define('BARANGAY_OFFICE_HOURS', 'Monday to Friday, 8:00 AM to 5:00 PM');

// Optional: where replies from residents should go (e.g. the barangay's shared inbox).
if (!defined('MAIL_REPLY_TO')) define('MAIL_REPLY_TO', getenv('MAIL_REPLY_TO') ?: '');