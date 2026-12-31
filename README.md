# FlowMailX

FlowMailX is a multi-tenant email marketing product built as a **Laravel modular monolith**: one deployable application with distinct business modules and tenant-scoped data.

## Modules

| Module | Responsibility |
|---|---|
| Identity | Server-side login/logout, session protection, rate-limited sign-in, and forced change of temporary passwords |
| Platform Admin | Create customer workspaces and first users; activate or suspend workspaces |
| Organizations | Workspace membership, role checks, agency-to-client workspaces, team provisioning, and dashboard |
| Contacts | Tenant-scoped contact records, Excel and CSV imports, consent history, and suppression |
| Groups | Contact tags and eligible audience counts |
| Templates | Reusable text message drafts and allowlisted personalization |
| Campaigns | Drafts, consent-aware audience review, inline images and private attachments, simulation, SMTP queueing, and per-recipient outcomes |
| Reporting | Per-recipient send/simulation history and administrative audit trail |

The boundary and data-flow notes are in [`docs/architecture.md`](docs/architecture.md).

## Local setup

Prerequisites: PHP 8.3+, Composer, and the `pdo_sqlite`, `zip`, `dom`, and `xmlreader` extensions enabled. From the project root:

```powershell
Copy-Item .env.example .env
composer install
php artisan key:generate
New-Item -ItemType File -Force database\database.sqlite
php artisan migrate
php artisan flowmailx:create-owner
php artisan serve
```

Open `http://127.0.0.1:8000`. The owner-creation command runs only when no users exist; it asks for the first platform administrator's password in the terminal. The platform admin can provision company or vendor/agency workspaces. Agency admins can create child client workspaces; each child has its own contacts, consent records, campaigns, and company admin. A provisioned user must replace their temporary password on first login.

Contact imports accept `.xlsx` and CSV files. The Contacts page provides matching Excel and CSV templates with the same headers and a fictional, non-consented example row. Excel reading and writing use OpenSpout, a free, open-source PHP library.

Regular campaign attachments support JPEG, PNG, GIF, WebP, PDF, Word, Excel, CSV, and text files: at most 5 files and 10 MB per file. Images can also be selected separately and inserted at the message cursor; up to 5 JPEG, PNG, GIF, or WebP images (5 MB each) are embedded in the email body. All regular attachments and inline images together are limited to 25 MB. Uploads are stored on the private local disk, and inline images are embedded in each individually addressed email rather than exposed through public URLs.

Real sending is implemented through Laravel SMTP and a database queue, but is **disabled by default**. The default mailer is `log`, and `FLOWMAILX_LIVE_EMAIL=false` prevents log-mode messages from being reported as sent. To enable it, configure the following in the server's private `.env` using a provider account and a sender verified by that provider:

```dotenv
MAIL_MAILER=smtp
FLOWMAILX_LIVE_EMAIL=true
MAIL_HOST=smtp.your-provider.example
MAIL_PORT=587
MAIL_SCHEME=tls
MAIL_USERNAME=your-provider-username
MAIL_PASSWORD=your-provider-password
MAIL_FROM_ADDRESS=campaigns@your-verified-domain.example
MAIL_FROM_NAME=FlowMailX
QUEUE_CONNECTION=database
APP_URL=https://your-public-domain.example
```

Set each company or client workspace's **Sender identity** to a sender address verified by your provider. Then run `php artisan config:clear` and keep `php artisan queue:work --sleep=3 --tries=1` running under a process manager. SMTP acceptance is recorded as `sent`; it does not prove inbox delivery. Automatic retries are disabled per recipient to avoid a duplicate message after an ambiguous SMTP response. Inspect failed outcomes before retrying. Signed unsubscribe links and one-click unsubscribe headers are included; production `APP_URL` must be public HTTPS.

### Schedule a one-time campaign

From a campaign's review page, choose a send date and time in your browser's time zone. FlowMailX stores the instant in UTC and displays the saved time zone. The campaign can be canceled back to draft before the delayed queue job runs. Keep the database queue worker active; at send time, FlowMailX selects the then-current audience and checks consent and suppression before each handoff. Multi-step follow-up sequences are not included.

## GitHub and hosting

GitHub is suitable for source control and CI, but GitHub Pages cannot execute PHP. To host FlowMailX, point a PHP-capable web host at the repository's `public/` directory, configure a persistent database and queue worker, set a private production `.env`, and restrict writable access to `storage/` and `bootstrap/cache/`. Do not expose the repository root or `.env`.

SQLite is intended for local development and single-user evaluation. Use PostgreSQL for a real multi-company deployment. Backups, restore drills, TLS, secure cookies, a secret manager, monitoring, abuse review, sender-domain verification, deliverability monitoring, and a deployment rollback plan are required before customer production data is used.

## Current release boundary

Implemented: account login, platform-admin company and agency provisioning/suspension, agency-managed child client workspaces, company roles, tenant-scoped contacts, Excel/CSV import, consent/suppression handling, tags, templates, campaign drafts, inline campaign images, private campaign attachments, one-time scheduled sends with cancellation, individualized simulation, gated SMTP delivery jobs, signed unsubscribe links, per-recipient history, and audit records.

Not implemented: multi-step follow-up sequences, SMTP credential setup UI, provider event/webhook ingestion and bounce reconciliation, sender verification automation, public signup/invitation emails, password reset, approval workflows, commercial billing, or production infrastructure. Do not treat simulation rows as accepted/delivered email.

Real email delivery has external provider, domain, and hosting costs/limits. The app can be developed locally at no software-license cost, but **real bulk sending cannot be promised free**. Free SMTP tiers, where available, impose volume and policy limits. Configure a provider only after consent, domain authentication, provider policy, budget, deliverability, and security gates have been verified.

## Checks

```powershell
composer test
composer format
```

The feature tests cover tenant isolation, agency access boundaries, regular and inline campaign files, scheduled-send time-zone conversion and cancellation, queueing, recipient consent checks, unsubscribe suppression, and the log-mailer safety gate.
