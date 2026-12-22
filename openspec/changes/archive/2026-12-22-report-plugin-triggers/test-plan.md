## Test Approach

The standalone PHP suite carries the weight: `tests/test-plugin-triggers.php` loads the real `pixelflow.php` through the activation harness, stubs WooCommerce and Contact Form 7 by class, and records the outbound request, so each case drives a save, an update or a deactivation and checks the report that went out. The admin app is unchanged, so the frontend suite and the admin E2E are not run for this change. From the live storefront matrix, the specs that exercise settings saves and form tracking run while the change is reviewed, and the full matrix once before release.

## Scenario Coverage Matrix

| Capability | Requirement | Scenario | Layer | Test files | Status |
|---|---|---|---|---|---|
| plugin-triggers-report | The report states what the plugin sends right now | Main toggle off | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | The report states what the plugin sends right now | WooCommerce tracking on and WooCommerce active | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | The report states what the plugin sends right now | WooCommerce tracking off or WooCommerce inactive | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | The report states what the plugin sends right now | An event disabled individually | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | The report states what the plugin sends right now | A form tracked automatically | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | The report states what the plugin sends right now | A form enabled by hand | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | The report states what the plugin sends right now | A form switched off | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | The report states what the plugin sends right now | A form whose plugin is inactive or which no longer exists | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | The report states what the plugin sends right now | Form tracking off | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | The report states what the plugin sends right now | Many forms and long titles | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | The report is sent when what the plugin sends may have changed | A settings save | unit, e2e | tests/test-plugin-triggers.php, e2e/live/tests/plugin-triggers.spec.ts | COVERED |
| plugin-triggers-report | The report is sent when what the plugin sends may have changed | No credentials | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | The report is sent when what the plugin sends may have changed | After an update on a storefront request | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | The report is sent when what the plugin sends may have changed | After an update on a WP admin request | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | The report is sent when what the plugin sends may have changed | Activated again | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | The report is sent when what the plugin sends may have changed | Deactivation | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | The report is sent when what the plugin sends may have changed | The connection points at another Site | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | The report is sent when what the plugin sends may have changed | The same Site saved again | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | A failed send is sent again, and the storefront never waits | A failed save send | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | A failed send is sent again, and the storefront never waits | A failed empty report to an old Site | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | A failed send is sent again, and the storefront never waits | The storefront does not wait | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | A failed send is sent again, and the storefront never waits | A visitor's admin-ajax request | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | A send that keeps failing does not slow WP admin | A retry that fails | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | A send that keeps failing does not slow WP admin | A form plugin that fails | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | A send that keeps failing does not slow WP admin | An old Site that is gone | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | A send that keeps failing does not slow WP admin | An old Site connected again | unit | tests/test-plugin-triggers.php | COVERED |

## Layers

### Unit

`tests/test-plugin-triggers.php`, run with `php tests/test-plugin-triggers.php` and by CI with the rest of `tests/test-*.php`.

### Integration

None: the API side is covered by the PixelFlow API's end-to-end tests.

### E2E

`e2e/live/tests/plugin-triggers.spec.ts`: a settings save on the test site leaves nothing owed, which means the production API confirmed the report. Then the full live matrix before release. Confirmed on staging by the workspace staging check (ticket 07 of `wp-plugin-triggers-sync`).

## Scenario Report Rows

New section "22. Plugin triggers report" in `docs/test-scenarios.html`. Verified in `tests/test-plugin-triggers.php` unless noted.

| ID | Scenario | Expected behaviour |
|---|---|---|
| PTR-01 | WooCommerce tracking on, WooCommerce active | The report lists AddToCart, InitiateCheckout and Purchase, minus any event disabled on its own |
| PTR-02 | Main toggle off, WooCommerce tracking off or WooCommerce inactive | No WooCommerce event; with the main toggle off no form either |
| PTR-03 | Forms tracked automatically or enabled by hand | Listed with form plugin, title and event; switched-off, missing and inactive-plugin forms are not |
| PTR-04 | More than 100 forms, or a title over 120 characters | The first 100 forms, titles cut at 120 characters |
| PTR-05 | General settings, form settings or connection saved | The full report is sent and waits at most 3 seconds; confirmed by the production API on the test site (also `e2e/live/tests/plugin-triggers.spec.ts`) |
| PTR-06 | First request after an update is a visitor's | Nothing is built or sent in it; the report is owed and one background send is scheduled |
| PTR-07 | First request after an update is a manager's WP admin request | The report is sent once in that request, also when PixelFlow fails |
| PTR-08 | Deactivation, then activation | An empty report, then the full report on the next WP admin request |
| PTR-09 | Connection moved to another Site or removed | The old Site gets an empty report first; the same Site saved again does not |
| PTR-10 | PixelFlow does not confirm a send | Sent again on the next WP admin request; after a failed resend the next one waits five minutes; a visitor's admin-ajax request sends nothing |
| PTR-11 | A form plugin throws while its forms are listed | The request completes and the report stays owed |
| PTR-12 | An old Site answers 401, 403 or 404, or is connected again | Its empty report is dropped |

## Mock & Fixture Inventory

| Mock / Fixture | Used by | Maintained in |
|---|---|---|
| `wp_remote_request` recorder with scripted answer | test-plugin-triggers.php | tests/bootstrap-activation.php |
| `wp_remote_request` recorder | form suites (form settings save) | tests/bootstrap-forms.php |
| `register_activation_hook` / `register_deactivation_hook` recorders | every suite that loads pixelflow.php | tests/bootstrap-wp-stubs.php |
| `WooCommerce`, `WPCF7_ContactForm` classes | test-plugin-triggers.php | tests/test-plugin-triggers.php |
| Built plugin configuration | test-plugin-triggers.php | tests/fixtures/config.php |

## Risk Areas

- The 3-second wait on admin saves when PixelFlow is slow.
- A form plugin whose listing differs from its submit path; covered by the existing form suites for the listing itself.

## Intentional Gaps

- plugin-triggers-report/The report is sent when what the plugin sends may have changed/After an update on a storefront request: the unit suite asserts the registered hooks and calls them directly; WP-Cron running the event is checked by hand on the test site after the deploy.
