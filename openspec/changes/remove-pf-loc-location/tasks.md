## 1. Backend

- [x] 1.1 [backend] PHP tests first: `tests/test-form-location.php`, the `pf_loc` case of `tests/test-current-user-customer-data.php` and a Purchase case per test-plan.md, failing against the current code — covers: form-events/A form event carries hashed identifiers, the form title and nothing else from the form
- [x] 1.2 [backend] Remove `pixelflow_append_location_from_cookie()` and its calls in the form dispatcher (with the debug-log keys) and in `append_request_customer_fields()` — covers: form-events/A form event carries hashed identifiers, the form title and nothing else from the form
- [x] 1.3 [backend] Stop copying `pf_loc` to order meta, delete the Purchase restore from `_pf_cookie_pf_loc`, drop `pf_loc` from the debug-log cookie snapshot — covers: live-event-verification/User location data is populated
- [x] 1.4 [backend] Extend the 1.3.0 changelog line in `readme.txt` and `README.md` per design.md — covers: form-events/A form event carries hashed identifiers, the form title and nothing else from the form

## 2. Verification

- [x] 2.1 [qa] Delete the five `test.fixme` `pf_loc` tests and their helpers from `e2e/live/tests/user-location.spec.ts` and `e2e/live/tests/forms-send.spec.ts`; keep "location survives the pf_loc cookie being removed" — covers: live-event-verification/User location data is populated
- [x] 2.2 [qa] Update rows `LOC-01`..`LOC-03` and `FRM-39` of `docs/test-scenarios.html` per test-plan.md § Scenario Report Rows — covers: live-event-verification/User location data is populated, form-events/A form event carries hashed identifiers, the form title and nothing else from the form
- [ ] 2.3 [qa] Full run (PHP, vitest, admin E2E, live storefront matrix); update the title, header line, "Last full run" line and counts of `docs/test-scenarios.html`, then publish it with `e2e/live/scripts/publish-report.sh` — covers: live-event-verification/User location data is populated
