# WT Redovisning: backup and restoration release gate

The **WT backup restoration acceptance** workflow rehearses the existing
`scripts/restore-test.sh` against newly created synthetic records, on an isolated
GitHub runner. It requires two companies, four posted vouchers and two encrypted
voucher attachments. It encrypts the database dump and private file archive with
a one-run passphrase, stops the source cluster, restores into a separate
socket-only PostgreSQL cluster, and verifies ledger chains, balanced rows,
numbering and attachment SHA-256 integrity using the application's existing
`backup:verify-restore` command. A second restoration deliberately uses a file
archive with no attachments; it must fail for missing documents. No backup or
key is uploaded as a GitHub artifact.

A passed workflow is evidence for the software's synthetic restore procedure,
**not** proof that WorkTasker's hosting, database roles, scheduled backup,
off-site copies, key custody or recovery objectives are configured. The release
gate remains open until the actual test environment has a documented
configuration and a successful independent recovery exercise. The backup
documentation describing another hosted installation is not evidence that WT
Redovisning has the same arrangements.

See [QA #10](https://github.com/tarekkasim/WT-Redovisning-QA/issues/10).
