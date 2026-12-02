## Test Approach

The gate is pure PHP over cookies, order meta and one outbound request, so the PHP suites carry
the scenarios: PR #32's `tests/test-consent-mode-disabled.php` and its added cases cover the
cookie path; a new `tests/test-site-consent-mode.php` covers the server path with
`wp_remote_get` and transients stubbed. The live storefront matrix must stay green on the test
Site with Consent mode enabled (no behaviour change). One manual live check with the test
Site's Consent mode switched off in the PixelFlow dashboard confirms the end-to-end path,
including a Purchase sent from a background status change after a banner decline.

## Scenario Coverage Matrix

| Capability | Requirement | Scenario | Layer | Test files | Status |
|---|---|---|---|---|---|
| consent-resolution | A Site with Consent mode disabled sends server events without consent gating | Purchase from the payment webhook after the buyer declined | integration | `tests/test-site-consent-mode.php` | COVERED |
| consent-resolution | A Site with Consent mode disabled sends server events without consent gating | Purchase for an order checked out with Consent mode disabled | integration | `tests/test-site-consent-mode.php` · `tests/test-consent-mode-disabled.php` · `tests/test-purchase-once.php` | COVERED |
| consent-resolution | A Site with Consent mode disabled sends server events without consent gating | Storefront event after a banner decline | integration | `tests/test-site-consent-mode.php` · `tests/test-consent-mode-disabled.php` | COVERED |
| consent-resolution | A Site with Consent mode disabled sends server events without consent gating | Held events once Consent mode is disabled | integration | `tests/test-site-consent-mode.php` · `tests/test-consent-mode-disabled.php` · `tests/test-form-hold.php` | COVERED |
| consent-resolution | A Site with Consent mode disabled sends server events without consent gating | Consent management platform refusal | integration | `tests/test-site-consent-mode.php` · `tests/test-consent-mode-disabled.php` · `tests/test-form-events-gate.php` | COVERED |
| consent-resolution | A Site with Consent mode disabled sends server events without consent gating | Automated traffic is still filtered | integration | `tests/test-site-consent-mode.php` | COVERED |
| consent-resolution | A Site with Consent mode disabled sends server events without consent gating | Consent mode enabled | integration | `tests/test-site-consent-mode.php` | COVERED |
| consent-resolution | A Site with Consent mode disabled sends server events without consent gating | Stale not-required cookie after Consent mode is enabled again | integration | `tests/test-site-consent-mode.php` | COVERED |
| consent-resolution | A Site with Consent mode disabled sends server events without consent gating | not-required claimed under a banner's name | unit | `tests/test-consent-mode-disabled.php` | COVERED |
| consent-resolution | The plugin learns the Site's Consent mode from PixelFlow | The switch is turned off in the dashboard | integration | `tests/test-site-consent-mode.php` | COVERED |
| consent-resolution | The plugin learns the Site's Consent mode from PixelFlow | PixelFlow cannot be reached | integration | `tests/test-site-consent-mode.php` | COVERED |
| consent-resolution | The plugin learns the Site's Consent mode from PixelFlow | Unconfigured site | unit | `tests/test-site-consent-mode.php` | COVERED |

## Layers

### Unit

- Cookie decoding: `not-required` accepted only with `consent_mode_disabled`; any other source
  rejected (PR #32 cases).
- Site configuration client: no credentials → no request; HTTP 200 with boolean field →
  value; WP_Error, 401, 500, bad JSON, missing or non-boolean field → unknown.

### Integration

`tests/test-site-consent-mode.php` (new), over the WordPress stubs with `wp_remote_get`
recording calls and returning scripted responses, transients in memory, a controllable clock:

- Purchase sent with `$allow_live` false, order meta `_pf_cookie__pf_consent` denied,
  config `honorConsent:false` → one `/event` POST with consent `not-required` /
  `consent_mode_disabled`, no `/blocked-events` POST.
- Same with `honorConsent:true` → no `/event`, one `denied` blocked row (unchanged behaviour).
- AddToCart with a live denied cookie, config false → sent; with a WP Consent API refusal
  stubbed → sent.
- Held WooCommerce queue and a held form recipe, hold cookie gone, config false → each sent
  once with its original `eventTime`, no blocked report.
- Bot user agent with config false → blocked row `bot`, no `/event`.
- Cache: two blocked-by-consent events within 300 s make one request; after 301 s a second
  request; a failed request is retried after 60 s, not before; a granted or no-banner event
  makes no request at all.
- Failure: WP_Error / 500 with nothing cached → event blocked as today.
- No credentials → zero `wp_remote_get` calls.
- The request carries header `api-key` and never logs the key.

PR #32 suites: `tests/test-consent-mode-disabled.php`, `tests/test-form-events-gate.php`,
`tests/test-form-hold.php`, `tests/test-purchase-once.php` must pass after the merge.

### E2E

The live storefront matrix (`e2e/live`) runs unchanged on the test Site with Consent mode
enabled as a regression check. `e2e/live/tests/consent-mode-disabled.spec.ts` is opt-in
(`PF_CONSENT_MODE_DISABLED=1`), run while the test Site's Consent mode is switched off in the
PixelFlow dashboard and switched back on afterwards: a shopper who declined the banner sends
AddToCart, InitiateCheckout and Purchase with consent `not-required` / `consent_mode_disabled` and
no blocked row; a Purchase sent from a wp-admin status change for an order that kept a denied
consent snapshot is sent with the same block. It also records whether the tracking script wrote
the `not-required` cookie (informational).

## Scenario Report Rows

| ID | Section | Scenario | Expected behaviour | Verified in |
|---|---|---|---|---|
| GATE-11 | 2. Send gate | Payment-webhook Purchase after a banner decline, Consent mode disabled on the server | Sent with consent `not-required`; no blocked row | `tests/test-site-consent-mode.php` |
| GATE-12 | 2. Send gate | Order checked out with the `not-required` cookie | Purchase sent from a background request | `tests/test-consent-mode-disabled.php` · `tests/test-purchase-once.php` |
| GATE-13 | 2. Send gate | Storefront AddToCart / InitiateCheckout after a decline or a WP Consent API refusal, Consent mode disabled | Sent | `tests/test-consent-mode-disabled.php` · `tests/test-site-consent-mode.php` |
| GATE-14 | 2. Send gate | Bot on a Site with Consent mode disabled | Not sent; blocked row `bot` | `tests/test-site-consent-mode.php` |
| GATE-15 | 2. Send gate | Consent mode enabled | Decline still blocks, as before | `tests/test-site-consent-mode.php` |
| CON-12 | 1. Consent resolution | `not-required` cookie under a banner's source | Rejected as untrustworthy | `tests/test-consent-mode-disabled.php` |
| HELD-11 | 4. Held events — server queue | Held WooCommerce events once Consent mode is disabled | Sent once with the original time; no blocked report | `tests/test-consent-mode-disabled.php` · `tests/test-site-consent-mode.php` |
| FRM-40 | 17. Form events | Held form submission once Consent mode is disabled | Sent once with the original time | `tests/test-form-hold.php` |
| GATE-16 | 2. Send gate | Stale `not-required` cookie after Consent mode is enabled again | The server's `honorConsent: true` outranks the cookie; a banner refusal still blocks | `tests/test-site-consent-mode.php` |
| CFG-07 | 16. Configuration gate | Site Consent mode read from PixelFlow | Kept for 5 minutes; a failure is retried after 1 minute and honours consent meanwhile | `tests/test-site-consent-mode.php` |
| CFG-08 | 16. Configuration gate | No credentials | No configuration request | `tests/test-site-consent-mode.php` |

## Mock & Fixture Inventory

- `wp_remote_get` stub with scripted responses and a call log (extend `tests/bootstrap-wp-stubs.php`
  if it has none; `wp_remote_post` already records event and blocked POSTs).
- In-memory transients with the controllable clock the form tests use (`$GLOBALS['__pf_now']`).
- Fixture consent cookies: denied CookieYes, denied GCM, `not-required` /
  `consent_mode_disabled`, `not-required` under `cookieyes` (must be rejected).

## Risk Areas

- Rewriting the consent block after the payload is built (WooCommerce path builds, then gates).
- Held replay paths must not double-send when both the cookie and the server say disabled.
- `test-form-hold.php` merge: keep both this branch's raw-value checks and PR #32's new case.

## Intentional Gaps

- The live check with Consent mode switched off is opt-in, not part of the regular matrix: the
  dashboard setting is switched by hand, and leaving it off would break the consent scenarios of
  the live matrix.
- Purchases already reported blocked are not re-sent (non-goal); no test.
