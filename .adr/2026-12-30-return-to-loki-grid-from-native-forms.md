# Return to the Loki grid from native URL rewrite forms

- Date: 2026-12-30
- Status: Accepted

## Context

Create, Edit and Delete open Magento's native URL rewrite controllers and forms.
Those requests do not carry the `loki_ui` marker that Loki Admin Components uses
to rewrite `Redirect` results of POST requests from Loki pages. The native
controllers also redirect with the legacy `_redirect()` and
`Response::setRedirect()` calls and render the Back button from
`getUrl('adminhtml/*/')`, so the marker would not help for Save, Delete and Back.
Every native form therefore returned to the core listing.

## Decision

`Model/GridOrigin.php` remembers in the administrator's session whether the
native form was opened from the Loki grid. It classifies the `Referer` of every
Edit, Save and Delete request by route: the Loki grid sets the flag, the native
form (reload, failed save, mode switch) keeps it, anything else (core grid, no
referer, foreign or malformed referer) clears it. The flag is only honoured when
it is exactly `true`.

`Plugin/ReturnToLokiGridPlugin.php` calls `remember()` before and rewrites the
`Location` of the Save and Delete responses after the native controllers run.
`Plugin/ReturnToLokiGridButtonPlugin.php` does the same for the Back button HTML
of `Magento\UrlRewrite\Block\Edit`. Only a URL that equals the core listing is
replaced, and only by the route the `UiUrlRewriter` map in `etc/adminhtml/di.xml`
assigns to it, so the rewrite can never target another location. Messages are
untouched because the session message queue is read by the Loki grid page.

## Consequences

- Native forms opened from the core listing keep returning to the core listing.
- The classification uses the browser's `Referer`. A browser that omits it
  (strict referrer policy) falls back to the core listing; the failure mode is
  the old behaviour, not a security issue. A forged referer can only choose
  between the two internal listings; Save and Delete still require the admin
  form key.
- Failed saves and failed deletes still return to the native form.
- No database schema, configuration or public API changes.
