## Why

A Site owner can turn Consent mode off in the PixelFlow dashboard ("ignore banners, Google
Consent Mode and GPC for this site and send all events"). The plugin never learns about that
switch, so it keeps gating its server events on the visitor's consent. On a WooCommerce site
with Consent mode off, a buyer who had declined a banner still carries that denial in
`_pf_consent`; checkout copies it onto the order, and when the payment webhook marks the order
paid (no browser, order meta only) the plugin resolves `denied`, skips the Purchase and reports
a blocked row. Meta's browser pixel still fires, so Meta shows conversions PixelFlow never
received. On the reporting site roughly four in ten stored purchases were refused this way,
about two thirds of them by a CookieYes decline and the rest by Google consent mode.

## What Changes

- The tracking script (pixelflow-scripts PR #118, ships first) writes `_pf_consent` with state
  `not-required` and source `consent_mode_disabled` while the Site's Consent mode is off, and
  clears the hold cookie. The plugin accepts that state (only with that source), copies it onto
  the order at checkout and on the order-received page, and treats it as "consent not required".
- The plugin also reads `honorConsent` from the PixelFlow site configuration
  (`GET /site/config/<siteExternalId>`, the site's API key) and keeps the answer for at most 5
  minutes, so orders and visitors whose cookie predates the switch are covered too.
- While Consent mode is off, neither a hold nor a denied decision (banner cookie, WP Consent
  API, Google consent mode, GPC) stops a WooCommerce or form server event: it is sent with the
  consent block `not-required` / `consent_mode_disabled`, and held events are sent once with
  their original time instead of being dropped. Automated-traffic checks and excluded roles
  still apply.
- When the configuration cannot be read and no unexpired answer is kept, the plugin honours
  consent as before.
- Adopts the work of PR #32 (branch `fix/consent-mode-disabled`) into the 1.3.0 branch, without
  its CI `inlined_react_dom` ignore (fixed properly by `externalize-admin-react`) and without its
  1.2.4 version bump; the changelog gains a line under 1.3.0.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `consent-resolution`: two ADDED requirements that take precedence over the consent gating
  requirements while the Site's Consent mode is disabled. Existing requirements are not
  rewritten, because older active changes (`fix-consent-gating-review`,
  `fix-store-api-consent-gate`, `fix-held-event-double-flush`) modify the same headers.

## Non-Goals

- Re-sending purchases already reported as blocked (`_pf_purchase_blocked_reported`): the fix
  repairs the orders that follow it.
- Any change for Sites with Consent mode enabled.
- A plugin setting for Consent mode: the dashboard switch stays the only control.
- Changing the tracking script; it ships in its own repository.

## Impact

- `includes/consent.php`, `includes/blocked-events.php`, `includes/held-events.php`,
  `includes/woo/hooks/class-woocommerce-hooks.php`, form hold/replay; a new outbound GET to the
  PixelFlow API with the stored API key, cached in the site's options or transients.
- Depends on pixelflow-scripts PR #118 for the cookie path; the server path works without it.
- Tests: PHP suites for consent, held events, purchase-once and form gating (PR #32 brings
  `tests/test-consent-mode-disabled.php`); live storefront checks need a test Site with Consent
  mode switched off in the dashboard.
- `readme.txt` / `README.md` 1.3.0 changelog line; rows in `docs/test-scenarios.html`.
- PR #32 is superseded by this change in PR #31.

## Flags

```yaml
modifies_existing: [consent-resolution, form-events]  # consent gating of Woo and form events changes under a new condition
new_public_api: false        # consumes an existing PixelFlow endpoint; exposes nothing new
new_domain: false            # new business domain, module or owned entity
architectural_risk: false    # tech-lead design review before coding
frontend_layer: false        # web UI work
mobile_layer: false          # React Native / Expo work
integration_tests: true      # PHP integration suites and live storefront checks (qa-lead)
infra_changes: false         # Dockerfile / Terraform (devops-lead runs)
security_sensitive: true     # sends events despite a visitor's refusal; uses the API key for a new request
new_public_user_flow: false  # new publicly visible user journey
feature_flag: false          # ships behind a feature flag
```
