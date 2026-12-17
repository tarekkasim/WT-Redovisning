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

## Installation theme (second slice)

The exact `WT_BRAND_NAME="WT Redovisning"` activates the blue palette and
navy navigation shell with a yellow detail on the provisional wordmark.
The sidebar identifies the installation above the company picker. The
self-contained sign-in layout has matching light/dark colours. The same
routes, permissions and accounting actions remain; a company/firm accent
continues to override the default palette. The upstream styling remains
unchanged when the installation brand is not WT Redovisning.

Design decision: blue is the primary interaction colour; the default shade 500
has about 4.56:1 contrast on white and 3.19:1 against navy. Yellow is only a
wordmark accent, never a status indicator. The original paper/ink tokens
remain unchanged for other installations. The initial prototype retains
the existing navigation structure for usability and compatibility.

Manual acceptance before merge/release: compare sign-in and dashboard
desktop/mobile in both brands, verify keyboard focus and firm/company
palette overrides. Browser screenshots and a full accessibility check
are pending an available web test environment. Favicon, PWA identity,
public landing page and document/email templates remain separate work.
