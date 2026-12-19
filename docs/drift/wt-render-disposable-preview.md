# Disposable WT Render preview (not release acceptance)

Owner-approved synthetic demonstration, no live data. The hosted Neon
database cannot enforce this project's role policy (see
[the blocked staging plan](wt-render-stage.md)). This separate image uses
stock PostgreSQL 17 in the same container, with no TCP listener, no database
passwords, peer authentication, separate main migration/runtime roles and
a separate demo database. The regular accounting schema and guest demo from
ADR-077 are used without modifying any accounting triggers or authentication.

**Every start creates a new, empty container-local cluster. All synthetic
changes can disappear at restart. Do not enter real names, company data,
documents, payroll, customer records, bank or authority information.**
This is a functional preview, not acceptance of a durable installation.
No changes to Neon, Marketplace, main/develop or production.

1. Complete independent review and the preview smoke test.
2. In Render's WT Redovisning / Test project, create a **new free** Docker web
   service. Repository: this fork, branch `chore/wt-render-disposable-demo`,
   Dockerfile `deploy/render-preview/Dockerfile`, repo-root context,
   manual deploys, health check `/up`. No shared environment group or
   pre-deploy secrets. Verify free quota before creation.
3. Set only `WT_DISPOSABLE_PREVIEW=1` and a private, independently generated
   `WT_PREVIEW_ACCESS` of at least 16 characters, kept in Render's environment
   secret store. Render supplies its HTTPS URL. No external database, API,
   authority, Stripe, banking or live mail credentials. The preview creates
   its own ephemeral Laravel application key; security settings are fixed.
4. Sign in to the outer HTTPS Basic Auth gate as `preview`, then use
   `/prova` and the built-in synthetic guest flow. Registration, waiting list
   and operator UI are unavailable. All mail uses array delivery and
   the guest's existing outbound-blocking policies apply.
5. Verify the actual URL and role gate, then test the guest's accounting flows.
   A later paid host requires a separate durable database and storage,
   backups, TLS, migrations/grants, full isolation and a real acceptance test.

No auto-deploy, no production secrets, no real customer data. Code and
configuration stay in GitHub and are reusable; disposable demo entries
are intentionally not a migration source for a future production ledger.
