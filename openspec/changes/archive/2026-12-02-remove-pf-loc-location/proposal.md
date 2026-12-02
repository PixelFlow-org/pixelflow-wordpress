## Why

PixelFlow now resolves a visitor's location on its own servers, from a local geo database
keyed by the visitor's IP address. Its browser script (`pfm.js`, updated 2026-11-25) stopped
writing the `pf_loc` cookie, so the plugin reads a cookie that no longer exists, and the
PixelFlow backend developer asked for that code to be cleaned up. Location the shopper
entered is not affected.

## What Changes

- The plugin no longer reads the `pf_loc` cookie. Form events and WooCommerce AddToCart and
  InitiateCheckout stop filling city, state, postcode and country from it.
- Orders no longer save a copy of `pf_loc`, and Purchase no longer restores location from
  that copy. The debug log no longer records `pf_loc` among the request's cookies.
- Location the shopper entered is sent as before, hashed in `ct`, `st`, `zp` and `country`:
  the order's billing address, the address on a signed-in customer's account, and the city,
  state, postcode and country fields of a form.
- Tests: the PHP tests assert that `pf_loc` is ignored; the five live tests that waited for
  `pf_loc` are removed; the live test of a signed-in customer's address stays.
- Ships in 1.3.0: its changelog line gains a clause about location.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `form-events`: the form event payload takes city, state, postcode and country only from the
  form's own fields.
- `live-event-verification`: the location requirement checks only a signed-in customer's
  stored address and no longer needs the `pf_loc` cookie.

## Non-Goals

- Resolving a visitor's location in the plugin, from the IP address or any other source.
- Deleting the `pf_loc` copy already saved on existing orders; nothing reads it any more.
- Changing how an entered address is normalised or hashed.
- Live tests that assert the cookie is ignored: that rule is checked by the PHP tests.

## Impact

- `includes/helpers.php` (the `pf_loc` helper), `includes/forms/dispatcher.php` (form send
  path), `includes/woo/hooks/class-woocommerce-hooks.php` (cart events, order cookie copy,
  Purchase restore, debug-log cookie snapshot).
- Event payload sent to the PixelFlow API: events of visitors who entered no address carry no
  `ct`, `st`, `zp` or `country`, as agreed with the PixelFlow backend, which adds the
  location from the IP address.
- Tests: `tests/test-form-location.php`, `tests/test-current-user-customer-data.php`,
  `e2e/live/tests/user-location.spec.ts`, `e2e/live/tests/forms-send.spec.ts`; rows
  `LOC-01`..`LOC-03` and `FRM-39` of `docs/test-scenarios.html`.
- Release: the 1.3.0 changelog line in `readme.txt` and `README.md`.

## Flags

```yaml
modifies_existing: [form-events, live-event-verification]  # payload and live location requirements change
new_public_api: true         # event payload to the PixelFlow API no longer carries cookie location
new_domain: false            # new business domain, module or owned entity
architectural_risk: false    # tech-lead design review before coding
frontend_layer: false        # web UI work
mobile_layer: false          # React Native / Expo work
integration_tests: true      # live storefront tests change (qa-lead)
infra_changes: false         # Dockerfile / Terraform (devops-lead runs)
security_sensitive: false    # removes reading a cookie; no new input
new_public_user_flow: false  # new publicly visible user journey
feature_flag: false          # ships behind a feature flag
```
