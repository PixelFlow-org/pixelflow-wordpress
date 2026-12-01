## Test Approach

The rule "the plugin ignores `pf_loc`" lives in PHP and is checked by PHP tests that put the
cookie on the request and assert it has no effect. The live matrix keeps one location test,
the signed-in customer's address; per the user's answer it does not assert the cookie is
ignored. The scenarios of the modified form requirement that this change does not alter keep
their existing PHP tests.

## Scenario Coverage Matrix

| Capability | Requirement | Scenario | Layer | Test files | Status |
|---|---|---|---|---|---|
| form-events | A form event carries hashed identifiers, the form title and nothing else from the form | Browser and click identifiers come from the request's cookies | unit | `tests/test-form-payload.php` | COVERED |
| form-events | A form event carries hashed identifiers, the form title and nothing else from the form | Contact form submission payload | unit | `tests/test-form-payload.php` | COVERED |
| form-events | A form event carries hashed identifiers, the form title and nothing else from the form | A form without location fields sends no location | unit | `tests/test-form-location.php` | COVERED |
| form-events | A form event carries hashed identifiers, the form title and nothing else from the form | A location field of the form is sent | unit | `tests/test-form-location.php` | COVERED |
| form-events | A form event carries hashed identifiers, the form title and nothing else from the form | Visitor identity matches WooCommerce events | unit | `tests/test-form-payload.php` | COVERED |
| form-events | A form event carries hashed identifiers, the form title and nothing else from the form | Visitor identifier cannot be resolved | unit | `tests/test-form-payload.php` | COVERED |
| form-events | A form event carries hashed identifiers, the form title and nothing else from the form | Credentials are missing | unit | `tests/test-form-payload.php` | COVERED |
| live-event-verification | User location data is populated | A signed-in customer's own address is sent | e2e | `e2e/live/tests/user-location.spec.ts` | COVERED |

## Layers

### Unit

- `tests/test-form-location.php`: a form with only an email field on a request carrying
  `pf_loc` sends no `ct`, `st`, `zp` or `country`; a mapped city field is sent hashed and the
  other three are absent; the debug log names no location key the form did not provide.
- `tests/test-current-user-customer-data.php`: AddToCart on a request carrying `pf_loc` adds
  no location key; a key already present is kept.
- Purchase: an order with `_pf_cookie_pf_loc` meta and no billing location sends no location
  from the meta (in the WooCommerce Purchase test file the engineer picks).
- The other scenarios of the requirement: existing tests, rerun.

### Integration

None.

### E2E

- `e2e/live/tests/user-location.spec.ts`: "location survives the pf_loc cookie being removed"
  stays; the four `pf_loc` tests are deleted.
- `e2e/live/tests/forms-send.spec.ts`: the `pf_loc` form test is deleted.

## Scenario Report Rows

Section of rows `LOC-` and row `FRM-39` of `docs/test-scenarios.html`:

| ID | Scenario | Expected behaviour | Verified in |
|---|---|---|---|
| LOC-01 | (removed) | The row is deleted: the plugin no longer depends on a location cookie | — |
| LOC-02 | A visitor who entered no address | No `ct`, `st`, `zp` or `country` from the plugin; a `pf_loc` cookie on the request is ignored | `tests/test-current-user-customer-data.php` |
| LOC-03 | A signed-in customer with a stored address | The account's city, postcode and country are sent, hashed | `e2e/live/tests/user-location.spec.ts` |
| FRM-39 | A form with no city, state, postcode or country fields | The event carries no location keys; a `pf_loc` cookie is ignored; a field the form provides is sent | `tests/test-form-location.php` |

The release task updates the title, header line, "Last full run" line and counts after the
full run.

## Mock & Fixture Inventory

| Mock / Fixture | Used by | Maintained in |
|---|---|---|
| `$_COOKIE['pf_loc']` set on the request | PHP unit tests | the test files |
| `pfcustomer` account with a billing address | live E2E | the live test site fixtures |

## Risk Areas

- A leftover read of `pf_loc` or `_pf_cookie_pf_loc`: `grep -rn "pf_loc" includes/ pixelflow.php`
  must find nothing after the change.

## Intentional Gaps

- live-event-verification/User location data is populated: the live matrix does not assert
  that `pf_loc` is ignored — the user's answer; PHP tests cover it.
