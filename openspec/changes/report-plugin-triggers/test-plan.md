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
| plugin-triggers-report | The report is sent when what the plugin sends may have changed | A settings save | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | The report is sent when what the plugin sends may have changed | No credentials | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | The report is sent when what the plugin sends may have changed | After an update on a storefront request | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | The report is sent when what the plugin sends may have changed | Deactivation | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | The report is sent when what the plugin sends may have changed | The connection points at another Site | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | The report is sent when what the plugin sends may have changed | The same Site saved again | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | A failed send is sent again, and the storefront never waits | A failed save send | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | A failed send is sent again, and the storefront never waits | A failed empty report to an old Site | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | A failed send is sent again, and the storefront never waits | The storefront does not wait | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | A failed send is sent again, and the storefront never waits | A visitor's admin-ajax request | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | A send that keeps failing does not slow WP admin | A retry that fails | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | A send that keeps failing does not slow WP admin | An old Site that is gone | unit | tests/test-plugin-triggers.php | COVERED |
| plugin-triggers-report | A send that keeps failing does not slow WP admin | An old Site connected again | unit | tests/test-plugin-triggers.php | COVERED |

## Layers

### Unit

`tests/test-plugin-triggers.php`, run with `php tests/test-plugin-triggers.php` and by CI with the rest of `tests/test-*.php`.

### Integration

None: the API side is covered by the PixelFlow API's end-to-end tests.

### E2E

The live storefront specs that exercise settings saves and form tracking, and the full matrix before release. Confirmed on staging by the workspace staging check (ticket 07 of `wp-plugin-triggers-sync`).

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

- plugin-triggers-report/The report is sent when what the plugin sends may have changed/After an update on a storefront request: the real `init` hook order on a live site is not exercised by the unit suite; covered by the live matrix run before release.
