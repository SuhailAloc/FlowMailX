# FlowMailX application architecture

## Chosen shape

FlowMailX uses a **Laravel modular monolith** with a server-rendered, responsive web UI. The system has one application, one deployment boundary, and a database-backed module boundary by business capability. It deliberately avoids microservices: early SaaS operations benefit more from one well-understood deployable than from distributed messaging and service ownership overhead.

The primary runtime is PHP 8.2+ and Laravel 12. Blade renders the web application; Laravel routes, middleware, controllers, Eloquent models, services, migrations, queues, and feature tests hold the server-side behavior. Local development defaults to SQLite. PostgreSQL is the intended production database.

## Module boundaries

```text
Browser (responsive Blade web app)
  |
  +-- Identity                 login, logout, session, password change
  +-- Platform Admin           workspaces, client account provisioning, suspension
  +-- Organizations            memberships, agency/client workspace hierarchy
  +-- Contacts                 contacts, import, consent events, suppression
  +-- Groups                   tag-based audience discovery
  +-- Templates                reusable message content
  +-- Campaigns                drafts, inline images, attachments, consent checks, SMTP jobs
  +-- Reporting                per-recipient history, audit trail
  |
  +-- Shared infrastructure    Laravel database, auth, validation, queues, logging
                                  |
                                  +-- PostgreSQL (production) / SQLite (local)
                                  +-- Database queue worker (required for live sends)
                                  +-- SMTP transport (explicitly disabled until configured)
```

### Dependency direction

- Controllers validate requests and coordinate one module's application service; Blade templates never perform database writes.
- Contacts and consent are authoritative for campaign eligibility. Campaign code asks the contact/consent model before creating a recipient record.
- `AuditLogger` is a small shared reporting service used after administrative state changes.
- Workspace membership middleware establishes the authorized tenant and role before any customer route executes.
- Platform-wide actions live under a separate platform-admin route group; a workspace admin is not a platform admin.
- SMTP settings are server-side environment configuration; per-workspace sender names and addresses are stored as non-secret configuration and must be verified with the provider. Credentials and send calls must not be put in Blade, browser JavaScript, or the database as plaintext.

## Tenant isolation and authorization

Customer-owned queries begin from the route-bound workspace relationship, rather than a user-supplied workspace ID. `EnsureWorkspaceMember` verifies the workspace is active and that the signed-in user is a member (or the platform admin). A vendor/agency administrator may enter only its own active child client workspaces; agency viewers cannot. Each child has independent contacts, consent, campaigns, and memberships. `EnsureWorkspaceRole` restricts writes: Admin manages company membership, Editor manages campaign content/audience, and Viewer is read-only. Controllers additionally scope record lookup through the authorized workspace.

The first platform owner is created through `php artisan flowmailx:create-owner`; there is no public account registration or unauthenticated first-run setup page. Platform Admin provisions company or agency workspaces and their first account. Agency Admin provisions isolated client workspaces and client admins; Company Admin can provision Editors and Viewers. Temporary passwords must be distributed securely and are replaced on first sign-in.

## Important data flows

### Contact consent and suppression

1. Contact import normalizes an address only for duplicate matching; it preserves the supplied address for display.
2. A contact becomes marketing-eligible only when its status is subscribed and its latest marketing consent event is granted.
3. An import does not create consent from an email address alone. A subscribed Excel or CSV row must include a source and parseable consent timestamp.
4. An unsubscribe records a withdrawal and a suppression entry. Reimport does not silently reactivate the contact.
5. Simulation or live-send queue creation checks consent, status, and suppression again and records one individual recipient row per eligible contact.

### Campaign lifecycle

```text
Draft -> Scheduled -> Queued -> Sending -> Sent | Partially sent | Failed
  |       \-> Draft (canceled schedule)
  |-> Queued (send now)
  \-> Simulated
```

Scheduling stores the requested instant in UTC and preserves the user's IANA time zone for display. A delayed database-queue job starts normal delivery at the chosen time; canceling returns the campaign to draft, and the delayed job checks campaign status before doing any work. The queue worker must remain active. At execution time, the sender selects currently permissioned contacts, and the worker checks consent and suppression again immediately before handoff. Simulation and queue creation run transactionally and use a unique `(campaign_id, contact_id)` constraint. The sender creates one private file set per campaign and one personalized SMTP message per eligible recipient. Inline-image markers are replaced only with server-generated, escaped image markup and MIME content IDs; ordinary files remain downloadable MIME attachments. Messages include visible and RFC 8058 one-click unsubscribe controls. `sent` means the configured SMTP transport accepted the message; it is not an inbox-delivery, inbox-placement, or read status. SMTP attempts are not automatically retried because acceptance can be ambiguous and a retry could duplicate a marketing email.

### Live-delivery configuration and remaining controls

Live delivery remains disabled until `MAIL_MAILER=smtp`, `FLOWMAILX_LIVE_EMAIL=true`, a valid sender, and a database queue worker are configured. Queue jobs and recipient rows use the same database transaction. A provider can still accept a message immediately before a worker crash, so delivery-event reconciliation and operational review are needed before high-volume use. Provider credentials stay outside the application database. Provider event/webhook ingestion, bounce processing, per-tenant quotas, sender setup UI, provider approval, and production monitoring remain future controls.

## Persistence

- `users`, `workspaces`, `memberships`: account identity, tenant isolation, agency/client hierarchy, sender identity, platform-admin status, and company role.
- `contacts`, `consent_events`, `suppression_entries`: audience data and permission/withdrawal evidence.
- `templates`, `campaigns`, `campaign_attachments`, `deliveries`: message content, private files and inline-image flags, scheduled time and time zone, campaign lifecycle, and per-recipient outcomes.
- `audit_logs`: actor, workspace, action, and minimal detail; do not put credentials or full body content in audit entries.
- `sessions`, `jobs`, `failed_jobs`: Laravel server-side session and queue persistence.

Live queueing requires an explicitly configured database queue worker. Local `.env` defaults keep live sending disabled.

## Release gates before selling live service

1. Run migrations and tests against the selected database and actual PHP/Laravel versions.
2. Review authorization, workspace isolation, backup/restore, error handling, session security, dependency updates, and deployment secrets.
3. Add email verification/invitation, password recovery, account disablement, provider setup UI, and privacy/retention workflows.
4. Implement authenticated provider-event ingestion, bounce reconciliation, quotas, idempotent retry/recovery, and operational alerts.
5. Verify sender domains and provider approval; agree to and pay any applicable provider/hosting costs.
6. Conduct a controlled pilot using recipients with documented permission before enabling customer campaigns.
