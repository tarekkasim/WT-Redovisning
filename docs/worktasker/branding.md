# WT Redovisning branding — staging only

This first slice adds an opt-in instance brand without changing accounting
behaviour, customer-level branding, original license notices or upstream
defaults. The provisional blue/yellow text wordmark is not a final logo.

For a new isolated WorkTasker test installation, start with the upstream
.env.example and set the following non-secret values in the private instance
configuration (never commit an actual .env):

```dotenv
APP_NAME="WT Redovisning"
WT_BRAND_NAME="WT Redovisning"
APP_URL=https://test-redovisning.worktasker.se
APP_ENV=production
APP_DEBUG=false
SESSION_SECURE_COOKIE=true
OTP_AUTOFILL=false
PASSKEYS_SKIP_LOCALLY=false
MAIL_MAILER=log
MAIL_FROM_ADDRESS=noreply@wt-redovisning.test
MAIL_FROM_NAME="${APP_NAME}"
NONOX_GITHUB_URL=https://github.com/tarekkasim/WT-Redovisning
NONOX_GITHUB_REPOSITORY=tarekkasim/WT-Redovisning
NONOX_INBOX_DOMAIN=in.wt-redovisning.test
NONOX_LANDING_PAGE=false
NONOX_HOSTED=false
NONOX_SECURITY_POLICY_PUBLISHED=false
SKATTEVERKET_ENVIRONMENT=test
```

The test hostname is planned, not a live site. The .test mail and inbox
addresses are non-deliverable placeholders; external mail and inbound
integrations must remain disabled until a restricted test transport is
configured. Never route mail to the upstream operator. Use an isolated
database, own app key, credentials and storage as described in
[environment-and-release.md](environment-and-release.md).

Verify the login mark, guest and signed-in footer, navigation fallback,
browser title, customer/firm logo override and mobile layout. Guest public
marketing pages and manual are intentionally not migrated in this slice.
Do not publish upstream prices, operator details, hosted terms, legal claims
or support links as WorkTasker's own. Re-enable the public pages only after
a separate marketing and legal review. See QA issue 3.

The original NONOX project is [STAFE-GROUP-AB/nonox](https://github.com/STAFE-GROUP-AB/nonox).
The AGPL-3.0 license and all copyright and attribution notices remain.
