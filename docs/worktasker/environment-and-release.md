# WT Redovisning — environments and release process

WT Redovisning is WorkTasker’s independently maintained distribution of NONOX.
The existing AGPL-3.0 license, copyright notices and upstream attribution remain
in place. This document describes the intended deployment; it does not mean
that either server is already installed or that the software is production-ready.

## GitHub and release flow

| Branch | Purpose | Deployment target (planned) |
| --- | --- | --- |
| `main` | Reviewed, approved releases | `https://redovisning.worktasker.se` |
| `develop` | Integration and acceptance testing | `https://test-redovisning.worktasker.se` |
| `feat/*`, `fix/*`, `chore/*` | One scoped change per pull request | No deployment |

1. Create a branch from `develop`, implement the issue, add regression tests, open
   a pull request against `develop`.
2. Run the existing CI workflow, including PHP/JS tests, static analysis and
   build. Enable GitHub Actions on this fork if needed; inspect inherited
   workflows before enabling them, and do not supply upstream deploy credentials.
3. Review the change and merge into `develop` only after successful checks.
4. Deploy the identified commit to the isolated test server. Test with synthetic
   companies only; record the commit, test results and defects in GitHub.
5. Open a release pull request from `develop` to `main`. Require successful
   checks, independent review and acceptance sign-off. Deploy the exact approved
   commit, never a working tree or a direct server edit.
6. Verify production health, authentication and reports. Keep a versioned
   deployment record and a tested recovery procedure.

Repository administrator setup (pending): enable Actions; require pull requests
and passing CI on both long-lived branches, prevent force pushes and deletion,
and configure GitHub environments named `test` and `production` with
branch restrictions (`develop` and `main`, respectively). Require explicit
production approval where supported. No remote deployment workflow is enabled
by this document. Do not copy upstream production secrets or release settings.

## Infrastructure prerequisites

Verify the host supports PHP 8.4 with Composer-required extensions, PostgreSQL
(the CI uses PostgreSQL 18), and Node.js 22 for building assets; Laravel's
web root must be `public/`. Provide HTTPS, persistent file storage, a scheduler,
mail transport and operational monitoring; configure workers if using asynchronous
queues. Use an EU/EEA data centre for personal data and partner integrations.
If the current shared hosting cannot meet these requirements, select a suitable
VPS or managed service before attempting installation.

Provision fully separate databases, users, database-owner roles, storage,
application keys, OAuth keypairs, sessions, cache, backups and credentials.
Use separate PostgreSQL instances/clusters because the upstream SQL provisions fixed
role names. Use different credentials, separate Unix runtime, deploy and migration
users, and restrict network access. Restrict the test site to authorised
testers and prevent indexing; do not copy production data or keys to test.

### Instance configuration

Start from the repository's `.env.example` on each server; never commit `.env`.
The following are non-secret overrides, not a complete configuration.

| Setting | Test | Production |
| --- | --- | --- |
| APP_NAME | WT Redovisning | WT Redovisning |
| APP_ENV | production | production |
| APP_DEBUG | false | false |
| APP_URL | https://test-redovisning.worktasker.se | https://redovisning.worktasker.se |
| DB_CONNECTION | pgsql | pgsql |
| DB_DATABASE | wt_redovisning_stage | wt_redovisning_prod |
| DB_USERNAME | nonox_app | nonox_app |
| DB_MIGRATION_USERNAME | nonox_owner | nonox_owner |
| SESSION_SECURE_COOKIE | true | true |
| OTP_AUTOFILL | false | false |
| PASSKEYS_SKIP_LOCALLY | false | false |
| NONOX_HOSTED | false | false until operator/legal review |
| SKATTEVERKET_ENVIRONMENT | test | test until separately approved |

The two server instances use production-mode Laravel safety settings. The
staging name does not enable local passwordless bypasses. Generate unique
APP_KEY and Passport keys once per installation; store secrets in protected
server configuration or environment-specific secret storage. Configure separate
mail transport (a restricted test mailbox/sink in test), and set sender and
operator settings for WorkTasker rather than upstream defaults. Disable all
external integrations until explicit sandbox or production configuration
has been reviewed. Do not use any real credentials for test.

Follow the upstream database-role documentation, using a distinct owner for
migrations and a least-privilege app role. Use the upstream roles SQL as documented;
keep the migration owner's password out of runtime config (use peer authentication
via DB_MIGRATION_HOST=/var/run/postgresql where applicable). Take and verify an encrypted backup
before each production migration. Never run destructive migration commands,
reset production data, or share databases with automated tests.

Automated tests must run only on disposable `nonox_test` or `nonox_test_*` databases, separate
from both live instances, using UTC database sessions as described in the
agent quickstart. Demo seeding is permitted only on isolated `nonox_demo_*`
databases. If demo mode is enabled, configure a distinct DB_DEMO_DATABASE per
instance and keep it separate from its main database.

## Initial milestone and launch gates

- [ ] Verify host compatibility (including PostgreSQL, SSH/CLI and cron).
- [ ] Configure Actions, protected branches and environments; verify CI on fork.
- [ ] Provision isolated staging; verify HTTPS and mail.
- [ ] Rebrand public UI, documentation and mail for WT Redovisning, retaining
      required license notices and upstream attribution.
- [ ] Audit company isolation, permissions, immutable posted vouchers, audit
      trail, SIE4 import/export, balances, VAT, invoicing, year-end and annual
      reports with synthetic fixtures and independent accounting review.
- [ ] Test backup restoration, migrations, monitoring, recovery, authentication
      and integration sandbox flows.
- [ ] Review Swedish bookkeeping requirements, privacy, terms, source-code
      availability, and provider contracts before accepting real customers.
- [ ] Provision production and approve a specific tested release.
- [ ] Confirm deployment and smoke tests; enable customer access only after
      sign-off.

No launch is approved solely because the original NONOX project builds.
A green CI run is necessary but does not replace acceptance and accounting
verification. Keep upstream updates under review in a separate branch; do not
blindly sync the production branch.

## Reference material

See the existing `AGENTS.md`, `.env.example`, `.github/workflows/ci.yml`,
`docs/drift/databasroller.md` and `docs/systemdokumentation/README.md`.
