<?php
/**
 * TEMPLATE: copy this file to config/mail.php and fill in the real details.
 * config/mail.php is listed in .gitignore and must never be uploaded or shared.
 *
 * Mail settings for account verification and password-reset emails.
 *
 * ── FOR YOUR CAPSTONE DEMO ──────────────────────────────────────────────
 * If you haven't set up a real mailbox yet, leave MAIL_ENABLED as false.
 * The system will still work end-to-end — instead of emailing the
 * verification/reset link, it will show the link directly on screen
 * (clearly labeled "DEV MODE") so you can click it yourself. This lets
 * you demo and test the full flow with zero email setup.
 *
 * ── TO SEND REAL EMAILS ──────────────────────────────────────────────────
 * 1. Set MAIL_ENABLED to true below.
 * 2. Fill in MAIL_HOST / MAIL_USERNAME / MAIL_PASSWORD with a real mailbox.
 *    Easiest option: a Gmail account with an "App Password" (Google Account
 *    → Security → 2-Step Verification → App passwords). Do NOT use your
 *    normal Gmail password — Gmail blocks that for this kind of login.
 * 3. MAIL_FROM_ADDRESS should usually match MAIL_USERNAME.
 */

define('MAIL_ENABLED', false); // set to true once real SMTP details are filled in below

define('MAIL_HOST', 'smtp.gmail.com');
define('MAIL_PORT', 587);
define('MAIL_USERNAME', 'your-barangay-mailbox@gmail.com');
define('MAIL_PASSWORD', 'xxxx xxxx xxxx xxxx'); // Gmail App Password
define('MAIL_FROM_ADDRESS', 'your-barangay-mailbox@gmail.com');
define('MAIL_FROM_NAME', SITE_NAME);
