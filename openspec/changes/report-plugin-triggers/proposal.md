## Why

The PixelFlow dashboard does not know which events the plugin sends on its own, so a merchant with WooCommerce tracking on adds a Purchase trigger in the dashboard and every order is sent twice. The plugin now tells PixelFlow what it tracks, and the dashboard lists it as System triggers and warns before a duplicate (PixelFlow API and dashboard already shipped the receiving side).

## What Changes

- The plugin builds a report of what it sends right now: the WooCommerce events (AddToCart, InitiateCheckout, Purchase, minus any disabled) and every form of a supported form plugin it would track at submit time, with the form plugin, title and event.
- The report is sent to `PUT /site/plugin-triggers/:site_external_id` with the site api-key after each PixelFlow save (general settings, form settings, the connection), once after a plugin update, and on activation through the next WP admin request.
- An empty report is sent on deactivation, and to the old Site before the credentials are removed or point at another Site.
- A send waits for the answer for at most 3 seconds; an unconfirmed send is sent again on the next WP admin request. A visitor's request never builds or sends a report: after an update it only schedules one background send.
- The Forms tab listing gains, per form, whether it is tracked and with which event (additive fields).
- Version 1.4.0.

## Capabilities

### New Capabilities
- `plugin-triggers-report`: what the plugin reports to PixelFlow about its own tracking, and when.

### Modified Capabilities

## Non-Goals

- Reporting changes made without a PixelFlow save (a new form published in a form plugin, WooCommerce deactivated) before the next save, update or deactivation. Decided in the workspace PRD `wp-plugin-triggers-sync`: the staleness is accepted.
- A recurring scheduled re-send, or a periodic check on WP admin requests. The one background send after an update is not repeated.
- Forms a site sends through the `pixelflow_track_form` action, and event changes made by site code through the form event filters: the plugin learns of them only at submit time.
- Reading anything back from PixelFlow: the sync is one-way.
- Any change to the events the plugin sends.

## Impact

- Code: `includes/plugin-triggers.php` (new), `pixelflow.php` (load, hooks, save points, version), `includes/forms/forms.php` (listing fields, send after save), `uninstall.php` (two new options).
- API: the endpoint from the PixelFlow API (ticket 01 of `wp-plugin-triggers-sync`); 1.4.0 is published only after it is live in production. Against an API without it a send fails and is retried, so order mistakes heal.
- Storage: two autoloaded options, `pixelflow_plugin_triggers_version` and `pixelflow_plugin_triggers_pending`.
- Requests: one extra outbound request per save (two when the connection moves to another Site), one per update per store.
- Listing: `readme.txt` § External services and privacy names the data the report carries.

## Flags

```yaml
modifies_existing: []
new_public_api: false
new_domain: false
architectural_risk: false
frontend_layer: false
mobile_layer: false
integration_tests: true
infra_changes: false
security_sensitive: false
new_public_user_flow: false
feature_flag: false
```
