## Context

See proposal.md for the motivation. The PixelFlow API already accepts the report at `PUT /site/plugin-triggers/:site_external_id`, protected by the site api-key like the site configuration read in `includes/site-config.php`. The plugin has no recurring jobs; the WooCommerce integration schedules single WP-Cron events. Events are posted fire-and-forget (`blocking => false`).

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
- **Every send waits, and no visitor's request sends.** Saves, deactivation, empty reports, the WP admin resend and the background run wait up to 3 seconds, so the result is known. `blocking => false` was rejected for the storefront: WordPress's cURL transport runs `curl_exec()` to the end, so such a request still takes up to its timeout (3.02 s measured against a slow server with a 3 s timeout, 1.00 s with 0.01), and the forms listing, which for Elementor reads every Elementor post, would run inside a visitor's request.
- **Owed sends are one autoloaded option.** `pixelflow_plugin_triggers_pending` holds `report` (the current Site's report is owed) and `clear` (old Site id to api key, each owed an empty report). `admin_init` resends the clears first, then the report, so the current Site ends on its full report. The option is written only when it changes.
- **A failed retry waits five minutes.** The option also holds `retry_after`. When the `admin_init` resend leaves something owed, nothing is resent before that time, so a PixelFlow outage does not cost every WP admin request, heartbeats included, a 3-second wait. The first resend after a failed save is not delayed unless a wait is already running. An update and an activation end a running wait. A timestamp in the same option was chosen over a transient, which is one more database read on every WP admin request.
- **An empty report ends on 401, 403 or 404.** The old Site is deleted or refuses the key, so it has nothing to clear and the send would never succeed. The current Site's report stays owed on the same answers, because an API without the endpoint also answers 404.
- **The connected Site is never owed an empty report.** Sending the report drops an empty one owed to the same Site (left and connected again, or deactivated and reactivated), which would otherwise wipe the rows the report just listed.
- **The update check is one autoloaded option.** `pixelflow_plugin_triggers_version` is compared with `PIXELFLOW_VERSION` on `init` on every request. A difference marks the report owed first, then stores the version, then schedules one WP-Cron event (`pixelflow_plugin_triggers_send`), so a request that dies in between loses nothing. It never sends itself: on a WP admin request of a manager the `admin_init` resend that follows in the same request sends the report, once. `maybe_upgrade()` was not reused because it runs on `admin_init` only.
- **The background run and the WP admin resend are one function.** Both send what is owed under the same five-minute wait; only the WP admin caller checks `manage_options`. With WP-Cron disabled and no system cron the report stays owed until a WP admin request. Deactivation clears the scheduled event.
- **A failing form plugin does not break the request.** The listing calls third-party code, so an error thrown while the report is built is caught where the report is sent, and the report stays owed. A form settings save still fails in that case, as before: its answer is the same listing. The five-minute wait is stored before the resend starts, not after, so a failure PHP cannot catch (memory, time limit) costs one request in five minutes, and overlapping WP admin requests do not all resend.
- **Activation marks the report owed.** A deactivated and reactivated plugin reports again on the next WP admin request; the version is unchanged, so the update check would not.
- **Credentials come from `pixelflow_site_config_credentials()`.** The report adds only the check for the API origin.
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

- [A save waits up to 3 seconds when PixelFlow is unreachable, up to 6 when the connection moves to another Site, plus one resend when one is due] → only in WP admin, on background AJAX saves; the storefront never waits.
- [A copy of the site, such as staging, that holds the production credentials reports for the same Site: its last report replaces production's, and deactivating the plugin on it clears the rows until production's next save or update] → accepted; the copy also sends its events to that Site already. Use a separate Site for a copy.
- [An unconfirmed empty report on deactivation is not sent again, because the plugin no longer runs] → accepted; the dashboard rows stay until the plugin is active there again.
- [WP admin requests, or a WP admin request and the background run, that overlap during a 3-second wait can overwrite each other's owed sends or reach an old Site after its empty report] → accepted; the window is short and the next save sends a full report.
- [The plugin folder deleted by hand sends no empty report] → accepted in the PRD; the dashboard rows outlive the tracking.
- [An old Site's api key is kept in an option until its empty report is confirmed] → the key is already public in the storefront page source.
- [A network-wide deactivation on multisite sends the empty report for the current blog only] → accepted, like the folder deleted by hand; the other blogs' dashboard rows outlive the tracking until the plugin is active there again and saves.

## Migration Plan

Publish 1.4.0 after the API endpoint is live in production. Existing stores report in the background after their first request on the new version. Rollback is the previous release: older versions never report, and the API keeps the last report.

## Open Questions
