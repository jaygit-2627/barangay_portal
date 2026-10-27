# Deploying the Barangay Portal to Vercel (quick reference)

Stack: **Vercel** (PHP via `vercel-php@0.7.4`) + **Aiven MySQL** + **Cloudinary** (uploads) + **GitHub**.
The full step-by-step guide is the separate "Deployment Guide" document.

## What is where
| Folder / file | Purpose |
|---|---|
| `api/index.php` | Single Vercel entry point; runs the real pages (`about.php`, `admin/...`) unchanged |
| `api/php.ini` | PHP settings (timezone, upload limits) |
| `api/health.php` | Self-test: `/api/health.php?check=1` |
| `public/assets/` | CSS, JS, images (served directly by Vercel) |
| `includes/session_db.php` | Logins stored in the database (serverless has no shared disk) |
| `includes/cloudinary.php` | Uploads: announcement photos (public) and resident IDs (private) |
| `certs/ca.pem` | Aiven CA certificate (public, safe to commit) |

## Environment variables (Vercel -> Settings -> Environment Variables)
See `.env.example` for the full list: `DB_HOST DB_PORT DB_USER DB_PASS DB_NAME DB_SSL_CA`,
`BASE_URL SITE_URL`, `CLOUDINARY_URL`, `MAIL_*`.

## Database
Import `1_aiven_schema.sql` (delivered separately, NOT in this repo) with MySQL Workbench into the Aiven database.

## Local XAMPP still works
Without `CLOUDINARY_URL` set, uploads fall back to the local `uploads/` folder, and without `DB_*` variables
the app uses `localhost / root / barangay_portal` as before.

## Never commit
`.env` files, SQL dumps, `uploads/valid_ids/*`, passwords, API secrets.
