# Transfer native rewrites without replacing existing records

- Date: 2026-12-29
- Status: Accepted

## Context

Administrators need CSV import and export alongside the native URL rewrite grid.
Replacing existing records during import could overwrite Magento-generated
rewrites or another administrator's work. Product, category and store references
also have meaning only within the installation that owns them.

## Decision

Implement bounded CSV parsing and native reference validation in
`Model/Transfer/Csv.php`, `RowValidator.php` and `Validator.php`. Custom,
product, category and CMS page rewrites are accepted. Import requires a preview
followed by an explicit commit. `Stage.php` binds the staged upload to the
administrator and keeps it in the cache for twenty hours, so reviewing a large
preview is not cut off (WCAG 2.2.1). Expired entries are dropped by the cache
lifetime and Magento's `backend_clean_cache` cron job.

`Csv.php` has its own parser instead of `fgetcsv()`, because `fgetcsv()` silently
accepts stray and unterminated quotes, while a malformed file must be rejected
rather than imported with altered values.

`Importer.php` revalidates the staged content and inserts records transactionally
without database-generated rewrite IDs, storing empty `description` and `metadata`
cells as `NULL` like core does (core queries such as the sitemap rely on
`metadata IS NULL`). Failures are logged. Any invalid row or conflicting store and
request path rejects the file. Existing records are never replaced. Database
uniqueness constraints remain authoritative when concurrent writes race.

`Exporter.php` streams the native listing's requested scope through a temporary
CSV file, in pages ordered with `url_rewrite_id` as the last sort column so tied
values cannot move between pages. A reversible apostrophe-escaping convention protects spreadsheet
consumers while retaining literal text. Import accepts at most 10,000 records
and 10 MiB; export is not capped to the import record limit.

Expose transfer actions through `Controller/Adminhtml/Transfer/` with dedicated
import and export ACL children under `Magento_UrlRewrite::urlrewrite`. State
changes require POST requests and Magento form-key validation. Scheduled cleanup
removes abandoned transfer files.

## Consequences

- Native custom, product, category and CMS page rewrites retain their installation-local
  IDs and metadata; this is not a cross-installation migration tool.
- Magento continues to own generated rewrites and may replace or remove them
  during regeneration.
- Exported rows conflict if imported while their original records still exist.
- The CSV format excludes `url_rewrite_id` and requires the documented escaping
  convention for lossless spreadsheet-safe round trips.
- New templates are `view/adminhtml/templates/transfer/import.phtml` and
  `transfer/link.phtml`; the new import layout is
  `view/adminhtml/layout/loki_url_rewrite_transfer_index.xml`.
- No database schema changes are introduced. Core editing forms remain in use.
- Flushing the cache discards pending previews.
- Product and category rows are only accepted while Magento Catalog is enabled
  (see the dependency contract ADR); other rows are unaffected.
- Rewrites that break the import rules (other entity types, or paths with
  spaces or colons) make the whole file unimportable.
- Import and export are synchronous. A full export was measured up to about
  110,000 rows; offset paging grows worse than linearly, and rows changed during
  an export can be missed or repeated. Larger tables need their own measurement.
