## Context

See `proposal.md`. PixelFlow resolves location from the visitor's IP on its servers, and its
browser script no longer writes `pf_loc`. Current state of the code that reads it:

- `pixelflow_append_location_from_cookie()` (`includes/helpers.php:1122`) copies `ct`, `st`,
  `zp` and `country` from `pf_loc` into `customerData` where missing. Callers:
  `PixelFlow_Form_Dispatcher::post_event()` (`includes/forms/dispatcher.php:315`, which also
  adds the copied keys to the debug log's `identifiers`) and
  `append_request_customer_fields()` (`includes/woo/hooks/class-woocommerce-hooks.php:2369`,
  AddToCart and InitiateCheckout).
- Orders copy request cookies into `_pf_cookie_<name>` meta; `pf_loc` is in that list
  (`class-woocommerce-hooks.php:748`). Purchase restores location from `_pf_cookie_pf_loc`
  when `st` is empty (`:1636`).
- The WooCommerce debug-log entry snapshots a list of request cookies that includes `pf_loc`
  (`:1998`).
- Entered addresses (order billing, account address, form address fields) are read
  elsewhere and are not touched by this change.

This change ships in 1.3.0 with `add-auto-activation`, `add-not-active-warning` and
`add-onboarding-tracking-window`, on the same branch.

## Goals / Non-Goals

**Goals:**

- No code path reads `pf_loc` or `_pf_cookie_pf_loc`; `form-events/A form event carries hashed
  identifiers, the form title and nothing else from the form` and
  `live-event-verification/User location data is populated` as modified.
- The 1.3.0 changelog line mentions the change.

**Non-Goals:**

- Location resolution in the plugin; cleanup of existing order meta (see proposal).

## Stack

| Scope | Stack token | Where |
|---|---|---|
| backend | wp-plugin | `includes/`, `tests/`, `readme.txt`, `README.md` |

## Decisions

Starting position for the implementing agents, who may refine the details (the user asked
that technical details be settled during implementation):

- **Delete `pixelflow_append_location_from_cookie()` and both calls**, together with the
  dispatcher lines that add its keys to the debug log. Rejected: keeping the helper unused,
  which leaves dead code reading a cookie nobody writes.
- **Remove `pf_loc` from the order cookie-copy list and delete the Purchase restore block.**
  Existing `_pf_cookie_pf_loc` meta stays on old orders; nothing reads it after this change.
  Rejected: an upgrade step deleting the meta, which costs a query over every order for no
  behaviour change. Rollback to 1.2.3 reads the meta again only on orders that still have it.
- **Remove `pf_loc` from the debug-log cookie snapshot.**
- **PHP tests assert the cookie is ignored** instead of being deleted outright:
  `tests/test-form-location.php` keeps a request carrying `pf_loc` and asserts no `ct`, `st`,
  `zp` or `country` unless the form provided them; the `pf_loc` case of
  `tests/test-current-user-customer-data.php` asserts AddToCart ignores the cookie. The file
  may be renamed if its name no longer fits; the decision is the engineer's.
- **Live tests:** the five `test.fixme` tests in `e2e/live/tests/user-location.spec.ts` and
  `e2e/live/tests/forms-send.spec.ts` are deleted with their helpers; "location survives the
  pf_loc cookie being removed" stays and covers the modified live requirement (user's answer).
- **Changelog:** the existing 1.3.0 line in `readme.txt` and `README.md` gains a clause, for
  example "; location is no longer read from the pf_loc cookie, as PixelFlow now resolves it
  from the visitor's IP". No version change.

## Data Model & Storage (scope: backend)

- `_pf_cookie_pf_loc` order meta: no longer written or read. No migration; rollback note
  above.

## Risks / Trade-offs

- [Events of visitors who entered no address carry no location from the plugin.] → Agreed with
  the PixelFlow backend, which adds location from the IP address it already receives in
  `client_ip_address`.
- [A Purchase sent later for an order placed before the upgrade loses the saved location.] →
  Same backend resolution applies; accepted.

## Migration Plan

Ships in 1.3.0; no data migration. Full test run and the scenario report per the project
rules after this change, published with `e2e/live/scripts/publish-report.sh`.

## Open Questions

