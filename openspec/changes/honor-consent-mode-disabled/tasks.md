## 1. Verification first

- [x] 1.1 [qa] Write `tests/test-site-consent-mode.php` (and any `wp_remote_get` / transient stubs it needs) per test-plan.md § Integration, failing against the current code — covers: consent-resolution/A Site with Consent mode disabled sends server events without consent gating, consent-resolution/The plugin learns the Site's Consent mode from PixelFlow

- [x] 1.2 [qa] Add to `tests/test-site-consent-mode.php` the stale-cookie cases: a `not-required` cookie with `honorConsent: true` and a WP Consent API refusal or a denied order snapshot is blocked as before; with `honorConsent: false` or an unreachable configuration the cookie still lets the event through — covers: consent-resolution/A Site with Consent mode disabled sends server events without consent gating

## 2. Backend

- [x] 2.1 [backend] Merge PR #32's head into the branch and resolve per design.md: drop the CI `inlined_react_dom` ignore, keep 1.3.0 and fold the changelog text into the 1.3.0 line, merge `tests/test-form-hold.php` (hex-safe markers, PR #32's new case, `/\bAda\b/i` marker); PR #32's suites pass — covers: consent-resolution/A Site with Consent mode disabled sends server events without consent gating
- [x] 2.2 [backend] Add `includes/site-config.php` with `pixelflow_get_site_honor_consent()` (request, strict parsing, 300 s / 60 s transient, per-request copy, invalidation on credentials save) and the predicate `pixelflow_consent_mode_disabled()` — covers: consent-resolution/The plugin learns the Site's Consent mode from PixelFlow
- [x] 2.3 [backend] Apply the predicate in `pixelflow_resolve_blocked_event_reason()` and `pixelflow_held_events_disposition()` only where hold or deny would block, and stamp the `not-required` / `consent_mode_disabled` consent block on bypassed WooCommerce, form and held-replay events; `tests/test-site-consent-mode.php` passes — covers: consent-resolution/A Site with Consent mode disabled sends server events without consent gating, consent-resolution/The plugin learns the Site's Consent mode from PixelFlow

- [x] 2.4 [backend] Review fixes: a known `honorConsent: true` outranks the `not-required` cookie (predicate and the WP Consent API skip); debug-log lines for a failed configuration read and for a bypassed form event; one predicate the gates call (remove the unused wrapper or route through it); move the bypass and stamp block out of `post_event()` — covers: consent-resolution/A Site with Consent mode disabled sends server events without consent gating, consent-resolution/The plugin learns the Site's Consent mode from PixelFlow

- [ ] 2.5 [backend] Re-review fixes: the page-view hook reads only a kept configuration answer (no request) and records no `not-required` decision without one; the order records a refusal with its own source, not `consent_mode_disabled`; comments about when the configuration is read match the code; tests for both — covers: consent-resolution/A Site with Consent mode disabled sends server events without consent gating, consent-resolution/The plugin learns the Site's Consent mode from PixelFlow

## 3. Release verification

- [x] 3.1 [qa] Add rows GATE-11..GATE-15, CON-12, HELD-11, FRM-40, CFG-07, CFG-08 to `docs/test-scenarios.html` per test-plan.md § Scenario Report Rows — covers: consent-resolution/A Site with Consent mode disabled sends server events without consent gating, consent-resolution/The plugin learns the Site's Consent mode from PixelFlow
- [ ] 3.2 [qa] Full run (PHP, vitest, admin E2E, live storefront matrix with Consent mode enabled), the manual live check with Consent mode disabled per test-plan.md § E2E, update and publish `docs/test-scenarios.html` — covers: consent-resolution/A Site with Consent mode disabled sends server events without consent gating, consent-resolution/The plugin learns the Site's Consent mode from PixelFlow
