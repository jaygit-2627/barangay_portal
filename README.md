# Barangay E-Services & Facility Scheduling Portal

A complete PHP + MySQL web application for a barangay to offer online document
requests and facility reservations — modeled after municipal e-services portals
(e.g. Quezon City E-Services), but scoped for barangay-level use with
**zero online payments**. All fees, if applicable, are settled on-site when the
resident claims a document or uses a facility.

## Features

**Resident (public) side**
- Register / login / logout, edit profile, change password
- Browse the document services catalog (Barangay Clearance, Certificate of
  Indigency, Certificate of Residency, Business Permit Endorsement, Good Moral
  Character, First Time Jobseeker Certificate) and submit requests
- Browse facilities (multi-purpose hall, covered court, function room) and
  submit booking requests with date/time-slot conflict checking
- Track all document requests and facility bookings in one "My Transactions"
  page, with reference numbers and live status badges
- Cancel a request/booking while it is still pending
- The Contact Us form has basic spam protection (an invisible honeypot field
  plus a minimum-fill-time check) that silently discards bot submissions
  without the bot knowing it failed
- Public pages that don't require login: About Us, our_services.php (full
  service/facility catalog with FAQ), Announcements, Contact Us, and Terms &
  Conditions — the same Terms & Conditions text is shared between the
  registration modal and its own standalone page (`terms.php`), so there's
  only one copy to keep up to date

**Notifications & request tracking**
- 🔔 **Everyone gets a bell icon, Facebook-style** — no separate page. Residents see it in the top
  navbar; staff and admins see it in the top-right corner of the portal (and in the mobile top bar).
  Click it to open the list of notifications, click one to open what it's about (it is marked read
  automatically), or use *Mark all as read*. The red badge refreshes every 30 seconds without
  reloading, and a small toast pops up when something new arrives while the page is open.
- **Staff & Admin are notified** whenever a resident files a document request or books a facility
  (who filed it, what, and the reference number) and when a resident cancels one. Clicking the notification
  jumps straight to that request, pre-filtered by reference number. Each staff/admin has their own
  read/unread state.
- **Residents are notified** on every status change of their request/booking (processing, ready for
  pickup, released, rejected, approved, completed, cancelled), including any remarks from staff.
- **Track my certificate:** *My Transactions → Track* shows a progress bar
  (Submitted → Processing → Ready for Pickup → Released) plus a dated activity timeline. Clicking a
  notification opens that tracker directly.
- The dropdown shows the 15 latest notifications. Read ones are auto-deleted after 60 days.
- Tables `notifications` and `request_status_history` are created automatically on first use;
  `sql/add_notifications.sql` does the same by hand. Code lives in `includes/notifications.php`.

**Roles & portals**
- **Resident** — one `request.php` page with built-in online forms (Barangay Clearance, Certificate of Indigency, First Time Jobseeker with Oath of Undertaking, Blotter/Reklamo, and Facility Booking), plus My Transactions and Profile
- **Staff** — separate portal under `staff/` (green sidebar), limited to the
  service flow: dashboard work queue, process document requests, handle
  facility bookings, and change own password. Staff **cannot** manage
  residents/IDs, services, facilities, announcements, accounts or the activity
  log, and cannot open any `admin/` page.
- **Admin** — full portal under `admin/` (navy sidebar). Admins also manage services,
  facilities, announcements, staff/admin accounts, and the activity log.
- Each role is sent to its own home page after login; opening another role's
  pages redirects back to your own portal. Create staff accounts from
  Admin → Residents → *Add Staff/Admin*, or promote an existing account.

**Admin side (full access)**
- Dashboard with key stats (residents, requests, bookings, pending counts)
- Manage document requests: filter/search, update status
  (pending → processing → ready for pickup → released / rejected), add remarks
- Manage facility bookings: filter/search, approve/reject/cancel/complete, add remarks
- **Contact messages** (`admin/manage_messages.php`) — read, search, reply (opens your email app), mark read/unread
  and delete the messages residents send through the Contact Us form; the sidebar shows an unread badge
- Manage facilities (add / edit / activate-deactivate / delete)
- Manage the document services catalog (add / edit / activate-deactivate / delete,
  including processing time and on-site fee)
- Manage resident and staff accounts (search, create staff/admin accounts,
  activate/disable resident accounts, **promote/demote an existing account's
  role** via the "Change Role" button — promoting to staff/admin
  auto-verifies the email and approves the ID, same as accounts created
  through "Add Staff/Admin")
- **Status-change email notifications** — when an admin updates a document
  request's or facility booking's status, or approves/rejects a resident's
  ID, the resident gets an email if they have one on file (silently skipped
  for phone-only residents — never blocks the status update itself)
- **Activity Log** (`admin/activity_log.php`) — a searchable, filterable,
  paginated audit trail covering both resident actions (registration,
  logins, profile/password changes, requests, bookings) and admin actions
  (approvals/rejections, status changes, adds/edits/deletes). The 8 most
  recent entries also appear directly on the admin dashboard.
- **Dashboard charts** — once there's at least one document request or
  facility booking, the admin dashboard shows requests-per-month (last 6
  months), a breakdown of the most-requested services, and facility usage,
  via Chart.js. Nothing is loaded or shown on a brand-new install with no
  data yet, so the dashboard stays lean until there's something to chart.
- **Pagination** on the admin lists most likely to grow large over time —
  Document Requests, Facility Bookings, Residents, and Announcements (20
  rows per page). Facilities and Services aren't paginated since those are
  naturally small, fixed catalogs for a single barangay.

## Tech stack
- PHP 8 (procedural, mysqli with prepared statements)
- MySQL / MariaDB (via XAMPP)
- Bootstrap 5 + Bootstrap Icons (via CDN) for the UI
- No external PHP frameworks or Composer dependencies required

## Installation (XAMPP)

1. Copy the `barangay-portal` folder into your XAMPP `htdocs` directory, e.g.
   `C:\xampp\htdocs\barangay-portal`. The `sql/` folder inside it is blocked from
   web access by its own `.htaccess`, so it is safe to leave there.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open **phpMyAdmin** (`http://localhost/phpmyadmin`), create an empty database named
   `barangay_portal`, **click it in the left sidebar**, then use the **Import** tab to
   import `sql/schema.sql`. This creates all 10 tables and adds starter data (the
   document services, a sample facility, a welcome announcement and the default admin
   account). It contains no resident data.
4. Open `config/db.php` and confirm the DB credentials match your setup
   (defaults: host `localhost`, user `root`, password empty, db
   `barangay_portal`). Adjust `BASE_URL` if you placed the project in a
   different sub-folder. Also copy `config/mail.example.php` to `config/mail.php`.
5. **Email setup (optional for demo/testing).** Open `config/mail.php`.
   By default `MAIL_ENABLED` is `false`, so verification/reset emails are
   never actually sent — instead, the link is shown directly on-screen in a
   yellow "DEV MODE" banner so you can test the full flow with zero setup.
   To send real emails, set `MAIL_ENABLED` to `true` and fill in a real
   mailbox's SMTP details (a Gmail account with an **App Password** is the
   easiest option — see the comments in that file for exact steps).
6. Visit `http://localhost/barangay-portal/` in your browser.

### Default accounts
- **Admin:** `admin@barangay.gov.ph` / `Admin@123` (pre-verified, pre-approved, no extra steps needed)
- **Staff:** `staff@barangay.gov.ph` / `Staff@123` — create it by importing
  `sql/seed_staff.sql` in phpMyAdmin (database `barangay_portal`) after `schema.sql`. Logs in to the Staff Portal.
- Residents self-register via the **Register** page, uploading a valid ID
  and agreeing to the Terms & Conditions. Before they can log in, an admin
  must review and approve their ID under **Admin → Residents**. Email
  verification is optional and does not block login.

> Change the default admin password immediately after first login (Profile →
> Change Password, or create a new staff/admin account and disable the seed
> account under Admin → Residents).

### Account security features
- **Admin ID verification (required)** — every registration requires
  uploading a photo of a valid government-issued ID. The account can't log
  in until a barangay staff/admin reviews it under **Admin → Residents →
  Review ID** and clicks **Approve** (or **Reject** with a reason, which
  the resident will see when they try to log in). This is the only gate
  on login. ID photos are stored outside any public URL — they're only
  viewable through the authenticated admin screen, never by a direct link.
- **Pick up at the barangay hall** — residents do not print documents themselves. After filing a request, they track it in **My Transactions**; when the status becomes *Ready for Pickup* (they also get an in-app notification and an email), they go to the barangay hall with their valid ID and reference number to claim the document. Any fee is paid in person at the hall.
- **Registration ID travels with every request** — the ID photo a resident uploaded at registration is shown on
  their request/booking forms (so they know it's already on file) and on the staff/admin *View Form* and booking
  *Update* screens, with its review status. It is streamed through `view_id.php`: admin/staff can open any
  resident's ID, a resident can only open their own, and direct URLs stay blocked.
- **Email is optional at registration** — residents without an email can
  register with just a mobile number and log in with it (the login box
  accepts either). Everything else works the same; only email-based
  features (verification and password-reset links) need an email.
- **Email verification (optional)** — residents can optionally verify their
  email via the link sent at registration (or shown in DEV MODE), which
  helps ensure notifications/password resets reach them. This is
  intentionally **not required** to log in, since some residents
  (particularly older ones) don't reliably use email — ID approval alone
  is sufficient.
- **Terms & Conditions** — residents must tick a checkbox agreeing to the
  Terms & Conditions / Privacy Notice (viewable in a modal on the
  registration page) before an account can be created. The acceptance
  timestamp is recorded per account.
- **Login throttling** — after 5 failed password attempts on the same
  account, it locks for 15 minutes. Successfully resetting the password
  also clears any active lockout.
- **Forgot password** — click **Forgot password?** on the login card to
  request a reset link (valid for 1 hour).
- **CSRF protection** — every form that changes data (login, registration,
  admin actions, cancellations, etc.) includes a per-session token that's
  verified before anything is saved, so a malicious external page can't
  trick a logged-in user/admin into triggering an action without their
  knowledge.

## Folder structure

```
barangay-portal/                ← copy this whole folder into htdocs
├── admin/                       Admin-only pages (dashboard, manage_*.php, activity_log.php)
├── staff/                       Staff portal (work queue, requests, bookings, account)
├── assets/                      CSS / JS / images
├── config/
│   ├── db.php                    Database connection (never commit or share)
│   ├── mail.example.php          Copy to mail.php and fill in the SMTP details
│   ├── mail.php                  Real SMTP login (never commit or share)
│   └── site.php                  Public site settings used in emails
├── includes/                    auth, functions, mailer, notifications, forms, header/footer
├── sql/                         Blocked from web access by .htaccess
│   ├── schema.sql                 FRESH INSTALL: all tables + starter data + default admin
│   ├── seed_staff.sql             Optional default staff account
│   ├── set_alert_emails.sql       Helper: point alert emails at real inboxes
│   └── upgrades/                  Only for databases made before those features existed
│       ├── add_notifications.sql
│       └── add_request_forms.sql
├── uploads/                     Resident-submitted / admin-uploaded files (not public for IDs)
├── vendor/phpmailer/            PHPMailer (bundled, no Composer needed)
├── index.php                    Public landing page + login
├── register.php                 Resident self-registration
├── request.php                  Resident home: online forms and facility booking
├── my_requests.php              Resident transaction history + tracker
├── profile.php                  Resident profile & password change
├── about.php  our_services.php  announcements.php  contact.php  terms.php   Public pages
├── forgot_password.php  reset_password.php  verify_email.php  resend_verification.php
├── notifications_feed.php       Backend for the bell icon
├── view_id.php  print_request.php
├── README.md  GO_LIVE_CHECKLIST.md
```

## Security notes
- Passwords hashed with `password_hash()` / verified with `password_verify()`.
- All queries use mysqli prepared statements (protection against SQL injection).
- User-supplied output is escaped with `htmlspecialchars()` before rendering.
- Role-based access via `require_login()` / `require_admin()` guards on every
  protected page.
- No payment gateway, card, or wallet integration exists anywhere in the
  codebase, by design — this system intentionally does not process any
  online transactions.

## Extending the system
Ideas for further development: email/SMS notifications on status changes,
uploading of valid ID / requirements as attachments (the `uploads/` folder
and `valid_id_path` column are already scaffolded for this), QR-code
verification on released documents, exportable reports (CSV/PDF) for admin,
and multi-barangay support for a city-wide deployment.
