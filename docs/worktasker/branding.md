# WT Redovisning branding — staging only

This first slice adds an opt-in instance brand without changing accounting
behaviour, customer-level branding, original license notices or upstream
defaults. The initial text wordmark has been replaced by the approved vector artwork.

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
navy navigation shell with the approved single-colour wordmark.
The sidebar identifies the installation above the company picker. The
self-contained sign-in layout has matching light/dark colours. The same
routes, permissions and accounting actions remain; a company/firm accent
continues to override the default palette. The upstream styling remains
unchanged when the installation brand is not WT Redovisning.

Design decision: blue is the primary interaction colour; the default shade 500
has about 4.56:1 contrast on white and 3.19:1 against navy. Yellow is reserved for intentional design accents, not the approved
wordmark or a status indicator. The original paper/ink tokens
remain unchanged for other installations. The initial prototype retains
the existing navigation structure for usability and compatibility.

Manual acceptance before merge/release: compare sign-in and dashboard
desktop/mobile in both brands, verify keyboard focus and firm/company
palette overrides. Browser screenshots and a full accessibility check
are pending an available web test environment. Full PWA identity,
public landing page and document/email templates remain separate work.

## Approved logo (third slice)

The owner selected the bold geometric wordmark. It is stored as scalable
SVG paths, with no external font or raster dependency: the navy
`public/brand/wt-redovisning.svg`, the white variant for the dark sidebar
and dark sign-in theme, and a compact WT browser icon. These use the
same traced outlines. The default upstream logo and custom icon overrides
remain unchanged. The branded installation omits the upstream PWA manifest
and Apple touch icon until a separate WT PWA package is ready. Public
marketing remains disabled pending review. Verify both logo variants,
favicon, and small-screen sizing in the browser before release.

## Separate WT preview homepage

Set `WT_PREVIEW_LANDING=true` only in an isolated WT installation with
`WT_BRAND_NAME="WT Redovisning"` and `NONOX_LANDING_PAGE=false`. The start
controller retains its setup checks and local first-run flow; signed-in WT
users go directly to the dashboard. The independent home page has responsive
light/dark styles, real brand assets, sign-in links and an informational feature
summary. It is intentionally noindex and marked as under development. It does
not include inherited prices, legal claims, operator terms, tracking or public
registration. Shared UI translation keys and WT-specific English entries are
loaded through the existing package translation mechanism.

This is not a public launch. Keep the staging host access-restricted. Some
upstream public routes remain reachable by direct URL in the codebase; audit
and guard the public route surface, review legal documents and pricing, and
finish document/email/PWA identity before opening customer access. Original
attribution and AGPL source availability remain intact.

## Email and invoice identity

WT Markdown email uses the approved navy logo rendered to a 600 × 100 PNG
for email-client compatibility and a separate blue mail theme. The existing
NONOX default and explicit custom mail themes are preserved. The real sender
address still comes from private installation mail configuration; do not enable
external delivery in the test instance. The existing firm-specific mail header
and invitation logic are unchanged.

New, completely unbranded seller invoice PDFs use navy instead of neutral ink
on WT installations. A seller's own logo/colours take precedence; the legal
seller name, payment information, tax amounts and document content are not
changed. The invoice email identifies the issuing company, not WorkTasker.
Previously stored issued invoice PDFs are not rewritten; the existing immutable
PDF mechanism remains untouched. Legacy invoices without a stored PDF (or a
fallback render when stored bytes are unavailable) may use the new default
colour, without changing their financial content. Validate rendered PDF layout and mail delivery
in the restricted test environment before release. Other report and document
templates remain a separate audit.

## Public identity cleanup

The owner confirmed that the long licence and upstream attribution text may be
removed from the customer-facing WT preview. The repository LICENSE, copyright
notices and history are untouched; a source link remains in the WT footers.
Verify the exact deployed corresponding source and applicable permissions before
a network release. WT cookie UI is branded and the inventory retains actual
technical storage names. The root service worker uses a WT-specific static
offline page; a complete WT installable manifest remains separate work.

The original marketing, demo, waitlist, operator terms, public security/status
and roadmap/changelog pages are blocked for WT (even if the legacy landing
flag is mistakenly enabled). Robots and sitemap are also restricted.
Cookie settings remain available. These guards are for the isolated preview,
not a substitute for approved WT privacy notices, customer agreements, security
contact, accessibility information and pricing before launch. Developer and
manual/guide content, specialised app manifests and all remaining templates
still require a separate audit. No production rollout is authorised here.

## Customer-facing report, help and settings audit (2026-12-18)
Reviewed 188 candidate Blade views and 340 report, export, settings, help and
document-related PHP files, plus 19 module declarations. Replaced the named
product in selected translated UI and report notices with a configurable
`:program` placeholder; original Swedish and English default output is
preserved. Module keys and permissions are unchanged. Internal analysis,
archive and group PDFs use navy headings only on WT. Statutory annual-report
layouts, financial values, stored issued documents, signature evidence and
protocol/schema identifiers remain unchanged. SIE export already reads
`app.name` for its program metadata.
WT users get an authenticated starter help page linked from the existing
help control. The original public manual and HTML developer portal are not
published on WT; the developer OpenAPI file route and API itself remain.
Public business guide access is off; its signed-in articles remain readable
to avoid breaking the personal start plan. A full reviewed WT manual and
guide, including page-specific help and verified legal text, is still needed.
The remaining references in technical cookie/cache IDs, environment variable
names, namespace identifiers, upstream notices and the signed-document
evidence templates are intentional. The original privacy disclosures in
signing and the customer portal require review for the actual WT operator and
contractual arrangements before any external customer use; do not relabel
them as approved WT legal notices. Specialist PWA manifests, detailed
administration texts and operational integrations still require further audit.
No production deployment. CI and signed-in UI/PDF acceptance required before
merge.

## Contextual WT help and print identity

The authenticated WT help page now has topic anchors for bookkeeping,
reports, SIE, invoicing, VAT, year-end, documents, payroll, company settings
and employee self-service. The existing help link selects a topic from the
named route; unmatched pages keep the general help page. Instructions use
existing navigation labels and warn against live filings or real data in test.
The original manual, its public route restriction and its upstream content
remain unchanged. This is a starter guide, not the complete release manual.

Core ledger reports and VAT printouts include the approved WT mark only when
printing in a WT installation; the company, organisation number, period,
filters, values and exports remain unchanged. New mileage attachments use the
same navy heading as the internal report PDFs. Existing attachment bytes are
not re-rendered or rewritten. Quotes, orders, payslips, price agreements and
customer statements retain the issuing company's brand; do not alter signed
PDF evidence, statutory annual reports or previously issued documents. A
visual print/PDF check in the isolated web environment remains required.

## WT ledger and VAT document printing

The WT report and VAT routes use a print-only paper layout. Navigation,
application footer and unreviewed upstream guide tips are not part of the
printed report. The company identity, period, accounting data and company
warnings remain; the voucher list shows the column headings on screen and paper, and keeps
short vouchers (reference, headings and posting rows) together where they fit
on a page. On-screen navigation and upstream-branded installations are unchanged.
The WT browser smoke workflow posts two synthetic vouchers first, verifies the
reports, CSVs and print PDFs, then adds 60 sales in its isolated runner database.
It checks every voucher in multipage PDFs, downloads SIE4 and analyses it
without confirming an import into the already populated ledger. Visual inspection
of the PDF artifacts remains part of acceptance before a release.

## Customer documents and reminder acceptance

Invoices, credit invoices, quotes, order confirmations and their mail previews use the same WT navy fallback only when the seller has no configured colours or logo. The seller remains the sender; no operator logo is injected. Existing stored invoice PDFs are not regenerated. The runner-local `WT document smoke` workflow creates synthetic documents, verifies amounts, references, long invoice pagination and stored PDF integrity, and uploads previews for visual review. Mail is faked; this does not verify external delivery. Other currencies, tax edge cases and other document families require their own release checks.
