# Loki_AdminUrlRewrite

**A drop-in alternative for the URL Rewrites grid in the Magento 2 Admin Panel (**Marketing > SEO & Search > URL Rewrites (Loki)**), built with [Loki Admin Components](https://github.com/LokiExtensions/Loki_AdminComponents) instead of the KnockoutJS-based UI components.**

The grid is driven by the core UI component `url_rewrite_listing`: columns, filters, keyword search, sorting, paging, the Delete mass action, inline editing, row actions and the toolbar button come from that listing. The Loki grid shares its bookmarks with the core grid, and posts its mass actions and inline edits to the original core controllers. Editing a URL rewrite opens the core edit page, because that page is not a UI component.

## Installation
```bash
composer require loki/magento2-admin-url-rewrite
bin/magento module:enable Loki_AdminUrlRewrite
```

## Permissions
The grid requires the ACL resource `Magento_UrlRewrite::urlrewrite`, like the core grid.
