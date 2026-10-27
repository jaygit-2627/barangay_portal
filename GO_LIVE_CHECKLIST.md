> **Note for Vercel deployments:** mail settings, the site address and database details are now read from
> Vercel environment variables (see `.env.example` / `DEPLOY_VERCEL.md`). Do not copy `config/mail.example.php`
> over `config/mail.php`; set `MAIL_ENABLED`, `MAIL_USERNAME`, `MAIL_PASSWORD`, etc. in Vercel instead.
> The checklist below still applies for the Gmail app-password, admin e-mails and the test script.

# Going live: email checklist

## 1. New sender (do this first)
1. Create a Gmail account for the barangay (not a personal one) and turn on 2-Step Verification.
2. Google Account > Security > App passwords > create one for "Barangay Portal".
3. Copy `config/mail.example.php` to `config/mail.php` and fill in the new address and app password.
   Set `MAIL_ENABLED` to `true`.
4. In the OLD Gmail account, delete the exposed app password (Security > App passwords).
5. Never upload `config/mail.php`, `config/db.php` or `uploads/valid_ids/` to GitHub or share them in a zip.
   The included `.gitignore` already excludes these files.

## 2. Fill in `config/site.php`
- `SITE_URL`: your real address with a trailing slash, e.g. `https://yourdomain.gov.ph/`
- `BARANGAY_OFFICE_HOURS`: shown in "ready for pickup" and "approved" emails
- `MAIL_REPLY_TO`: optional, where resident replies should go

## 2b. Make sure every admin and staff account has its own real email
Alerts go to the email saved on each admin/staff account (nothing is sent to a shared list):
- New request or booking: every active admin and staff account.
- New resident registration: every active admin account.
The seeded staff account uses `staff@barangay.gov.ph`, which is probably not a real inbox.
Change it to the staff member's real email (or create the account from Admin > Residents > Add Staff/Admin).
Your admin account should use `m86041029@gmail.com`.

## 3. On the real host
- Test from the host itself (not only your laptop): some hosts block SMTP port 587.
  If the test fails, ask the host for the allowed SMTP port or use their SMTP relay.
- Check your host's error log for lines starting with "Mail send failed".
- Set `BASE_URL` in `config/db.php` to match where the portal lives.
- Use a real database password (not empty) and change the default staff login (`staff@barangay.gov.ph` / `Staff@123`).
- Turn on HTTPS.
- Replace the placeholder text in `about.php` (history, Barangay Secretary name) before publishing.

## 4. Test script (about 10 minutes)
1. Register a test resident with a real email you own: welcome email arrives.
2. Admin approves the ID: approval email arrives.
3. Resident files a document request: "We received your request" email, plus the staff inbox alert.
4. Resident books a facility: same two emails.
5. Staff changes status to processing, ready for pickup, approved, rejected: one email each, with remarks.
6. "Forgot password" and "Resend verification" emails arrive and the links open on the real domain.
7. Check the Spam folder; mark the first email "Not spam" so Gmail learns.
8. Phone-only resident: no email is sent, and nothing breaks (they still see the bell notifications).
