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
release providing the consumed contracts. Declare Magento Store, UI, Catalog,
CatalogUrlRewrite, CMS and Cron as direct dependencies because the module relies
on store-scoped records, native listing infrastructure, entity reference tables
and scheduled cleanup.

## Consequences

- Installations using Admin Components 1.2 must upgrade that dependency.
- Core URL rewrite forms and listing configuration remain authoritative.
- No database schema or public method signatures change.
- Declared compatibility is not a substitute for runtime verification against
  the minimum and current supported dependency versions.
