## Context

See `proposal.md`. Today every server-side WooCommerce and form event passes one gate,
`pixelflow_resolve_blocked_event_reason()` (`includes/blocked-events.php:159`), in the order:
bot detail, hold (`pixelflow_has_no_consent_decision_hold()`), denied
(`pixelflow_resolve_event_consent_block()`), inferred bot rule. Its callers are the WooCommerce
send path (`includes/woo/hooks/class-woocommerce-hooks.php:2184`, with `$allow_live` false for
an order-scoped event outside the buyer's request), the form dispatcher
(`includes/forms/dispatcher.php:100`) and the two held-queue flushes
(`includes/woo/hooks/trait-held-woo-events.php:156`, `includes/forms/dispatcher.php:440`).
Held queues are resolved by `pixelflow_held_events_disposition()`
(`includes/held-events.php:250`): keep / deny / send / abandon. The consent block on a sent
payload comes from `pixelflow_append_consent_to_payload()` (`includes/consent.php:381`).

PR #32 (branch `fix/consent-mode-disabled`, base `main`) already adds the cookie path:
`PIXELFLOW_CONSENT_STATE_NOT_REQUIRED`, `pixelflow_is_recordable_consent_state()` (accepts
`not-required` only with source `consent_mode_disabled`, which is already in
`PIXELFLOW_CONSENT_SOURCES`), `pixelflow_is_consent_not_required()`, a live `not-required`
lifting the hold, held disposition `send` on `not-required`, the WP Consent API ignored under a
live `not-required`, and the order-received sync recording `not-required` on the order. Its
tests: `tests/test-consent-mode-disabled.php` (new) plus cases in `test-form-events-gate.php`,
`test-form-hold.php`, `test-purchase-once.php`. `git merge-tree` against this branch conflicts
only in `README.md`, `pixelflow.php`, `readme.txt` and `tests/test-form-hold.php`.

The server path: `GET {api_url}/site/config/{siteExternalId}` with header `api-key` (the same
header `pixelflow_post_blocked_events()` sends). Observed from the test site on 2026-12-02:
HTTP 200, a JSON object whose top-level keys include `honorConsent` (boolean); HTTP 401 without
the key; no `Cache-Control` header. Credentials live in option `pixelflow_script_params`
(`siteExternalId`, `apiKey`); `api_url` comes from `includes/config.php`.

## Goals / Non-Goals

**Goals:** the two ADDED requirements of `specs/consent-resolution/spec.md`; adopt PR #32 into
this branch without its CI `ignore-codes` change and its 1.2.4 bump.

**Non-Goals:** re-sending purchases already reported blocked; any behaviour change for Sites
with Consent mode enabled; a plugin-side Consent mode setting; tracking-script changes.

## Stack

| Scope | Stack token | Where |
|---|---|---|
| backend | wp-plugin | `includes/consent.php`, `includes/blocked-events.php`, `includes/held-events.php`, `includes/woo/hooks/`, `includes/forms/dispatcher.php`, `pixelflow.php`, `tests/`, `readme.txt`, `README.md` |

## Decisions

Starting position for the implementing agents, who may refine the details (the user asked
that technical details be settled during implementation):

- **Adopt PR #32 by merging its head, then adapt.** Merge `pull/32/head` (504df76, 06349e9) into
  `feat/onboarding-kit`; resolve: drop the `ignore-codes: …,inlined_react_dom` line in
  `.github/workflows/ci.yml` (fixed by `externalize-admin-react`); keep version 1.3.0 in
  `pixelflow.php` and `readme.txt` and move the 1.2.4 changelog text into the existing 1.3.0
  line (`readme.txt`, `README.md`); in `tests/test-form-hold.php` keep this branch's hex-safe
  raw-value markers and per-value SHA-256 check, add PR #32's "Consent mode disabled sends a
  held submission…" case, and add a word-boundary marker `/\bAda\b/i` so a raw first name stored
  outside `customerData` is caught. Because: keeps the PR author's history and tests. Rejected:
  re-implementing the cookie path (duplicate work, diverges from the reviewed PR).
- **One predicate decides "Consent mode disabled".** One function answers for every gate: true
  when the cached site configuration says `honorConsent === false`; true for a `not-required`
  decision (PR #32's `pixelflow_is_consent_not_required()`) unless the configuration says
  `honorConsent === true`; else false. A known `true` outranks the cookie (user decision after the
  security review: a stale or hand-made cookie must not bypass an enabled Consent mode); the
  WP Consent API skip for a live `not-required` cookie follows the same rule. With a
  `not-required` cookie the configuration is therefore asked (cached, as below).
- **Ask the server only when consent would block.** In `pixelflow_resolve_blocked_event_reason()`
  keep the bot-detail check first; compute the hold / denied result as today; only when one of
  them would block, call the predicate; when it returns true, skip that block and fall through
  to the inferred-bot rule, then `null`. Same in `pixelflow_held_events_disposition()`: a
  `keep`, `deny` or `abandon` outcome becomes `send` when the predicate is true. Because: events
  that consent does not block (most traffic) never trigger a request or a transient read.
  Rejected: fetching on every event; fetching on `init` (adds latency to every page).
- **Page views never fetch the configuration.** A `not-required` cookie makes event paths ask
  the configuration (cached 300 s / 60 s), because a known `true` must outrank it before an event
  is gated. The page-view hook that records the visitor's decision on their open orders
  (`record_consent_decision_on_open_orders`, `wp` hook) only reads an answer already kept (no
  request): with none kept it does not record a `not-required` decision on the order, and
  granted/denied decisions are recorded as before. Because: on a Site with Consent mode off every
  visitor carries the cookie, and a remote read on page views would stall a page up to 3 s every
  cache period (re-review, architecture). Rejected: reading on every page view.
- **A decision's source is its own.** When a stale `not-required` cookie is outranked and the
  WP Consent API refuses, the order records `denied` with the API's source, never
  `consent_mode_disabled` (re-review, architecture).
- **Consent block on a bypassed event.** When the gate lets an event through because Consent
  mode is disabled, the payload's consent block is `{state: not-required, source:
  consent_mode_disabled, timestamp: now}` (the resolver's record of why it was sent), replacing
  a `denied` / `unknown` block. Events that were not blocked keep the block they resolve today
  (a granted visitor stays `granted`). The WooCommerce path builds the payload before the gate
  (`class-woocommerce-hooks.php:2168` then `:2184`), so the gate result carries a flag the send
  path uses to rewrite `eventData.consent`; the form dispatcher and the held replays do the same.
- **Site configuration client.** A new small file `includes/site-config.php` (required where
  `consent.php` is): `pixelflow_get_site_honor_consent(): ?bool`.
  - No credentials (either half empty) → `null`, no request.
  - Cache: transient `pixelflow_site_consent_mode_<md5(siteExternalId)>` holding
    `['honor' => bool|null]`; 300 s after a usable answer, 60 s after a failure (so an outage
    is not hammered and a recovered API is seen within a minute). A static per-request copy
    avoids repeated transient reads; `pixelflow_reset_site_config_cache(): void` clears that
    copy (tests simulate several requests in one process; credentials save calls it too).
  - Request: `wp_remote_get`, header `api-key`, `timeout` from the existing
    `pixelflow_request_timeout` filter (default 5) capped at 3 s, `redirection` 0,
    `sslverify` true.
  - Usable answer only for HTTP 200 with a JSON object whose `honorConsent` is a boolean;
    anything else (WP_Error, non-200, bad JSON, missing or non-boolean field) → `null`.
  - `null` means unknown: the gate honours consent (spec: "PixelFlow cannot be reached").
  - Saving new credentials deletes the transient for the old and the new site id.
  - Debug log (when enabled) records "consent mode disabled (server|cookie)" on a bypassed
    event and "site config unavailable" on a failed request, without the key.
  Rejected: an option instead of a transient (needs its own expiry logic); a WP-Cron refresh
  (fires without traffic, still needs the lazy path for the first event).
- **Bots and excluded roles stay first.** The bot detail check stays before the consent
  checks; the inferred bot rule still applies after a bypass; excluded roles are checked
  before the gate today and are untouched.
- **Already reported purchases.** The purchase-once guards (`_pf_purchase_sent`,
  `_pf_purchase_blocked_reported`) are untouched; no backfill.
- **Changelog.** The 1.3.0 line in `readme.txt` and `README.md` gains a clause such as "with
  Consent mode disabled in PixelFlow, WooCommerce and form server events send for every
  visitor". No version change.

## API & Contracts (scope: backend)

Outbound request (new):

```
GET {api_url}/site/config/{rawurlencode(siteExternalId)}
Headers: api-key: <apiKey>
200 → {"honorConsent": true|false, ...other keys ignored}
401 / 403 / 404 / 5xx / timeout → treated as unknown (honour consent), cached 60 s
```

Event payload: `eventData.consent` may now be
`{"state":"not-required","source":"consent_mode_disabled","timestamp":<unix>}` (PR #32 already
sends this shape for cookie-driven events). Blocked-events payload unchanged.

Consent cookie `_pf_consent`: state `not-required` accepted only with source
`consent_mode_disabled` (PR #32).

## Risks / Trade-offs

- [The config request adds latency to an event request.] → at most once per 5 minutes per site
  (60 s after a failure), 3 s cap; only on event paths that consent would block or that carry a
  `not-required` cookie; never on a plain page view.
- [The API changes the field name or shape.] → parsed strictly; anything unexpected is unknown,
  so behaviour falls back to today's.
- [A stale `not-required` cookie after the owner re-enables Consent mode.] → the script rewrites
  `_pf_consent` on the next page view; an order checked out while it was disabled keeps
  `not-required`, which matches the switch at the time of the checkout.
- [Sending a denied visitor's event.] → only when the Site owner disabled Consent mode in
  PixelFlow, which the dashboard documents as "send all events".

## Migration Plan

Ships in 1.3.0; no data migration; transients expire on their own. Rollback is the previous
archive. PR #32 is superseded by PR #31. Full test run and the scenario report per project
rules.

## Open Questions
