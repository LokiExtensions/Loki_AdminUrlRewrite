# Require the native listing adapter contract

- Date: 2026-12-29
- Status: Accepted

## Context

The URL rewrite grid uses the native listing adapter and URL rewriting services
from Loki Admin Components. The previous `^1.2` dependency allowed releases
without `UiComponent/ListingDefinitionReader.php` and
`UiComponent/UiUrlRewriter.php`, although the module relies on those services.

## Decision

Require `loki/magento2-admin-components` version `^1.3.0`, the first inspected
release providing the consumed contracts. Declare Magento Store, UI and CMS as direct
dependencies because the module relies on store-scoped records, native listing
infrastructure and CMS page assignments.

Update (2026-12-30): Magento Catalog, CatalogUrlRewrite and Cron are not
declared in `module.xml`, `composer.json` require or `MODULE.json`, because the
extension checker reports them as unnecessary: the module has no class-level
dependency on them. Product and category rewrites are validated only while
`Magento_Catalog` is enabled (checked through `Module\Manager` in
`Validator.php`); otherwise those rows are rejected with an `entity_type` error
and no catalog table is read. The product/category relation is only written
while `Magento_CatalogUrlRewrite` is enabled. The export cleanup job in
`etc/crontab.xml` is inert without Magento Cron. The three packages are listed
under `suggest`.

## Consequences

- Installations using Admin Components 1.2 must upgrade that dependency.
- Core URL rewrite forms and listing configuration remain authoritative.
- No database schema changes; `Validator` gains a `Module\Manager` constructor argument.
- Without Catalog, product and category rows in an import are rejected per row.
- Declared compatibility is not a substitute for runtime verification against
  the minimum and current supported dependency versions.
