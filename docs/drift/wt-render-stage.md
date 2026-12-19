# WT Render staging (synthetic data only)

The Docker image is specifically for the isolated WT Redovisning staging
installation. Do not select a production branch or the Marketplace service.
This is not a production hosting recommendation: free Render instances have
shared quotas, an ephemeral filesystem and no isolated pre-deploy migration
command. No real bookkeeping, documents, payroll or external integrations.

## Blocker: managed Neon is not compatible with this role policy

Verified on 2026-12-19 against the isolated, empty staging database: the
runtime role can execute `pg_catalog.lo_create(oid)`. The available
administrator cannot revoke that grant from PUBLIC. [Neon's database-access
documentation](https://neon.com/docs/manage/database-access) explicitly
describes this managed-service restriction. The role script and startup
guard must not waive it; `nonox:doctor` must pass on the actual runtime
connection.

Keep Neon as an unused test resource; **do not deploy to it**. The current
image is deliberately still restricted to an explicitly pinned Neon host;
this is a hard block, not a supported fallback. A different host requires
a separate reviewed adapter and new runtime checks before deployment. A full
acceptance stage requires a dedicated PostgreSQL 16+ instance with
administrative control of catalog function ACLs, isolated migration
execution, verified TLS (if remote) and durable storage for non-disposable
data. A separate disposable PostgreSQL instance inside a free Render web
container is only a potential synthetic demo approach: it would lose all
data on restart, needs a separately reviewed configuration and owner
approval for the demo database, and must not be represented as the actual
release acceptance environment. Do not enable the demo feature by default.

## Installation checklist (blocked until a supported database is verified)

1. Complete PR review and full CI. Build with
   `docker build -f deploy/render/Dockerfile -t wt-redovisning-stage .`.
2. Verify the empty, dedicated staging database
   `wt_redovisning_stage`. Follow [database roles](databasroller.md) for role
   creation and grants; adapt only after confirming managed PostgreSQL
   privileges. Run Laravel migrations and grants from a separate trusted
   process using the direct TLS connection and migration owner credential.
   Never store that credential in the Render web service. Do not run
   migrations in the Docker build or at web startup.
3. Create a **new free** Docker web service in the EU region, with the
   reviewed staging branch and Dockerfile path `deploy/render/Dockerfile`,
   context repository root, manual deploys only, port 10000, health path
   `/up`. Check shared free quota first. Never upgrade the plan or alter
   Marketplace or production without approval.
4. Configure runtime-only settings: `WT_STAGE_ONLY=1`,
   `APP_ENV=staging`, `APP_DEBUG=false`, unique secret `APP_KEY`,
   `APP_URL=https://<stage-host>`, `DB_CONNECTION=pgsql`, direct staging
   `DB_HOST` and independently verified `WT_STAGE_DB_HOST` (same direct endpoint), `DB_PORT=5432`, `DB_DATABASE=wt_redovisning_stage`,
   `DB_USERNAME=nonox_app`, secret `DB_PASSWORD`,
   `DB_MIGRATION_USERNAME=nonox_owner`, `DB_SSLMODE=verify-full`,
   `MAIL_MAILER=array`, `QUEUE_CONNECTION=sync`, `NONOX_HOSTED=false`,
   `SKATTEVERKET_ENVIRONMENT=test`, `WT_BRAND_NAME=WT Redovisning`,
   `WT_PREVIEW_LANDING=false`, `SESSION_SECURE_COOKIE=true`. Do not supply DB_URL, migration password,
   live banking, payment, mail, or authority credentials.
5. The image fails closed if the target or least-privileged runtime role
   cannot be verified. First verify /up, then verify the app using synthetic
   accounts and real role/tenancy checks. Login needs a separate approved
   test-only email delivery mechanism; array mail deliberately sends nothing.
   Files and local sessions may be lost on restart; tests involving durable
   attachments require a reviewed persistent-storage approach before release.
6. Verify Secure and HttpOnly cookie attributes over HTTPS and the actual
   application/database role, including forbidden large-object functions.
7. No automatic production deployment, no real customer data or secrets in Git.
