## Context

See proposal.md for the motivation. The PixelFlow API already accepts the report at `PUT /site/plugin-triggers/:site_external_id`, protected by the site api-key like the site configuration read in `includes/site-config.php`. The plugin has no scheduled jobs and posts its events fire-and-forget (`blocking => false`).

## Goals / Non-Goals

**Goals:**

- One function answers "what does this site send right now", using the same rules the send paths use.
- Every PixelFlow save, an update, deactivation and a credentials change reach the dashboard, and a failed send heals on the next WP admin request.
- No storefront request waits for PixelFlow.

**Non-Goals:**

- Catching changes made outside PixelFlow's settings before the next save (accepted staleness, see proposal.md).

## Stack

| Scope | Stack token | Where |
|---|---|---|
| backend | wp-plugin | `includes/plugin-triggers.php`, `pixelflow.php`, `includes/forms/forms.php` |

## Decisions

- **The report reuses the Forms tab listing (scope: backend).** `pixelflow_forms_listing()` already runs `pixelflow_form_effective_config()`, the rule the dispatcher applies at submit time. Each row gains `tracked` and `event`; a row for a form its plugin no longer lists is never tracked. The report keeps rows with `tracked`, so forms enabled by hand and forms tracked automatically are in, and switched-off and missing forms are out. Re-deriving the rule in the report was rejected: two copies of the rule would drift.
- **WooCommerce follows the integration's gates.** Main toggle, `woo_enabled`, `class_exists('WooCommerce')`, then each `woo_disable_*` key. The freebie toggles only filter some orders and do not remove an event.
- **Waiting depends on the request.** Admin saves, deactivation and empty reports to an old Site wait up to 3 seconds, so the result is known. The update send waits only on a WP admin request by a user with `manage_options`; elsewhere it is fire-and-forget and stays owed. Chosen with the merchant over fire-and-forget everywhere, which could not retry.
- **Owed sends are one autoloaded option.** `pixelflow_plugin_triggers_pending` holds `report` (the current Site's report is owed) and `clear` (old Site id to api key, each owed an empty report). `admin_init` resends the clears first, then the report, so the current Site ends on its full report. The option is written only when it changes.
- **A failed retry waits five minutes.** The option also holds `retry_after`. When the `admin_init` resend leaves something owed, nothing is resent before that time, so a PixelFlow outage does not cost every WP admin request, heartbeats included, a 3-second wait. The first resend after a failed save is not delayed. A timestamp in the same option was chosen over a transient, which is one more database read on every WP admin request.
- **An empty report ends on 401, 403 or 404.** The old Site is deleted or refuses the key, so it has nothing to clear and the send would never succeed. The current Site's report stays owed on the same answers, because an API without the endpoint also answers 404.
- **The connected Site is never owed an empty report.** Sending the report drops an empty one owed to the same Site (left and connected again, or deactivated and reactivated), which would otherwise wipe the rows the report just listed.
- **The update check is one autoloaded option.** `pixelflow_plugin_triggers_version` is compared with `PIXELFLOW_VERSION` on `init` (priority 99, after form plugins register) on every request; it is stored before the send so concurrent requests after an update do not all send. `maybe_upgrade()` was not reused because it runs on `admin_init` only.
- **Activation marks the report owed.** A deactivated and reactivated plugin reports again on the next WP admin request; the version is unchanged, so the update check would not.
- **`wp_remote_request` with `PUT`.** The endpoint is a PUT; `wp_remote_post` is not used for it.

## API Contracts (scope: backend)

Request: `PUT {api_url}/site/plugin-triggers/{site_external_id}`, headers `Content-Type: application/json`, `api-key: {site api key}`.

```json
{
  "plugin_version": "1.4.0",
  "woocommerce_events": ["AddToCart", "InitiateCheckout", "Purchase"],
  "forms": [{ "form_plugin": "cf7", "title": "Contact", "event": "Lead" }]
}
```

Response: 204 on success. Any non-2xx answer or transport error counts as a failed send.

## Data Model & Storage (scope: backend)

Two autoloaded options, `pixelflow_plugin_triggers_version` (string) and `pixelflow_plugin_triggers_pending` (`{report: bool, clear: {site_id: api_key}, retry_after: int}`). Both are deleted by `uninstall.php` with the other options. No migration: an absent version option means the report is owed after the update.

## Risks / Trade-offs

- [A save waits up to 3 seconds when PixelFlow is unreachable] → only in WP admin, on background AJAX saves; the storefront never waits.
- [The update send builds the forms listing inside one visitor's request] → once per update per store; the request does not wait for the answer.
- [The plugin folder deleted by hand sends no empty report] → accepted in the PRD; the dashboard rows outlive the tracking.
- [An old Site's api key is kept in an option until its empty report is confirmed] → the key is already public in the storefront page source.
- [A network-wide deactivation on multisite sends the empty report for the current blog only] → accepted, like the folder deleted by hand; the other blogs' dashboard rows outlive the tracking until the plugin is active there again and saves.

## Migration Plan

Publish 1.4.0 after the API endpoint is live in production. Existing stores report on their first request after the update. Rollback is the previous release: older versions never report, and the API keeps the last report.

## Open Questions
