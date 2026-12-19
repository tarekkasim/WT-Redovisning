# WT Render staging (synthetic data only)

The Docker image is specifically for the isolated WT Redovisning staging
installation. Do not select a production branch or the Marketplace service.
This is not a production hosting recommendation: free Render instances have
shared quotas, an ephemeral filesystem and no isolated pre-deploy migration
command. No real bookkeeping, documents, payroll or external integrations.

1. Complete PR review and full CI. Build with
   `docker build -f deploy/render/Dockerfile -t wt-redovisning-stage .`.
2. Verify the empty, dedicated Neon staging branch and database
   `wt_redovisning_stage`. Follow [database roles](databasroller.md) for role
   creation and grants; adapt only after confirming managed PostgreSQL
   privileges. The migration owner may CREATE within this one stage database for trusted extensions such as pg_trgm and btree_gin; the application role must not. Managed Neon system-function permissions (including large-object creation) require separate validation before any production use. Run Laravel migrations and grants from a separate trusted
   process using the direct TLS connection and migration owner credential.
   Never store that credential in the Render web service. Do not run
   migrations in the Docker build or at web startup.
   Use `docker run --rm --env-file <private-file> --entrypoint /bin/sh wt-redovisning-stage /app/deploy/render/migrate-stage.sh` from a fresh trusted image on an independent runner. The private file must be outside the repository, readable only by the operator and removed after use; it contains the same stage target flags as step 4, with `WT_STAGE_MIGRATE_ONLY=1` instead of `WT_STAGE_ONLY`, a temporary `APP_KEY`, and `DB_MIGRATION_PASSWORD`. The separate runner rejects connection overrides, validates the owner/target, applies grants after the migration, and exits nonzero on either failure. The runtime environment must never include the migration-only flag or password.
3. Create a **new free** Docker web service in the EU region, with the
   reviewed staging branch and Dockerfile path `deploy/render/Dockerfile`,
   context repository root, manual deploys only, port 10000, health path
   `/up`. Check shared free quota first. Never upgrade the plan or alter
   Marketplace or production without approval.
4. Configure runtime-only settings: `WT_STAGE_ONLY=1`,
   `APP_ENV=staging`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, unique secret `APP_KEY`,
   `APP_URL=https://<stage-host>`, `DB_CONNECTION=pgsql`, direct staging
   `DB_HOST` and independently verified `WT_STAGE_DB_HOST` (same direct endpoint), `DB_PORT=5432`, `DB_DATABASE=wt_redovisning_stage`,
   `DB_USERNAME=nonox_app`, secret `DB_PASSWORD`,
   `DB_MIGRATION_USERNAME=nonox_owner`, `DB_SSLMODE=verify-full`,
   `MAIL_MAILER=array`, `QUEUE_CONNECTION=sync`, `NONOX_HOSTED=false`,
   `SKATTEVERKET_ENVIRONMENT=test`, `WT_BRAND_NAME=WT Redovisning`,
   `WT_PREVIEW_LANDING=false`. Do not supply DB_URL, migration password,
   demo overrides, live banking, payment, mail, or authority credentials. For share-register tests, configure a distinct stable secret NONOX_REGISTER_HASH_KEY; do not reuse APP_KEY.
5. The image fails closed if the target or least-privileged runtime role
   cannot be verified. First verify /up, then verify the app using synthetic
   accounts and real role/tenancy checks. Verify the actual session cookie is Secure over HTTPS. Validate forwarded HTTPS and real client-IP handling behind the verified Render proxy before configuring trusted proxies; never blindly trust arbitrary forwarded headers. A successful health check is not sufficient. Login needs a separate approved
   test-only email delivery mechanism; array mail deliberately sends nothing.
   Files and local sessions may be lost on restart; tests involving durable
   attachments require a reviewed persistent-storage approach before release.
6. No automatic production deployment, no real customer data or secrets in Git.
