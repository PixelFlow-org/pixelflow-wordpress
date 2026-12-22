## 1. The report

- [x] 1.1 [backend] Forms listing marks each form tracked or not, with its event, by the submit-time rule - covers: plugin-triggers-report/The report states what the plugin sends right now
- [x] 1.2 [backend] Report builder for WooCommerce events and forms, with the 100-form and 120-character limits - covers: plugin-triggers-report/The report states what the plugin sends right now

## 2. Sending it

- [x] 2.1 [backend] Send after the general settings, form settings and connection saves - covers: plugin-triggers-report/The report is sent when what the plugin sends may have changed
- [x] 2.2 [backend] Send once after an update on any request; empty report on deactivation and to the old Site; activation owes the report - covers: plugin-triggers-report/The report is sent when what the plugin sends may have changed
- [x] 2.3 [backend] Wait up to 3 seconds in WP admin, never on the storefront; resend owed sends on the next WP admin request - covers: plugin-triggers-report/A failed send is sent again, and the storefront never waits, plugin-triggers-report/A send that keeps failing does not slow WP admin
- [x] 2.4 [backend] Uninstall deletes the two new options - covers: plugin-triggers-report/The report is sent when what the plugin sends may have changed

- [x] 2.5 [backend] After an update the report is only marked owed and one background send is scheduled; the background run and the WP admin resend share one function, and a WP admin request sends at most once - covers: plugin-triggers-report/The report is sent when what the plugin sends may have changed, plugin-triggers-report/A failed send is sent again, and the storefront never waits
- [x] 2.6 [backend] An error thrown by a form plugin while the report is built leaves the report owed and the request intact; the five-minute wait is stored before a resend - covers: plugin-triggers-report/A send that keeps failing does not slow WP admin
- [x] 2.7 [backend] Reuse `pixelflow_site_config_credentials()`; name the report's data in readme.txt § External services and privacy - covers: plugin-triggers-report/The report states what the plugin sends right now
- [x] 2.8 [backend] Unit tests for 2.5 and 2.6, for the registered hooks, and a main-toggle case that fails without the toggle check - covers: plugin-triggers-report/The report states what the plugin sends right now, plugin-triggers-report/The report is sent when what the plugin sends may have changed, plugin-triggers-report/A send that keeps failing does not slow WP admin
- [x] 2.9 [backend] Review fixes: activation ends a running wait; tests for it, for a storefront request that does not build the report and for a connection save with a failing form plugin - covers: plugin-triggers-report/The report is sent when what the plugin sends may have changed, plugin-triggers-report/A failed send is sent again, and the storefront never waits, plugin-triggers-report/A send that keeps failing does not slow WP admin

## 3. Tests and release

- [x] 3.1 [qa] tests/test-plugin-triggers.php for every scenario - covers: plugin-triggers-report/The report states what the plugin sends right now
- [x] 3.5 [qa] Live spec `e2e/live/tests/plugin-triggers.spec.ts`: after a settings save on the test site PixelFlow confirms the report - covers: plugin-triggers-report/The report is sent when what the plugin sends may have changed
- [x] 3.6 [qa] Add the rows of test-plan.md § Scenario Report Rows to `docs/test-scenarios.html` - covers: plugin-triggers-report/The report states what the plugin sends right now, plugin-triggers-report/The report is sent when what the plugin sends may have changed, plugin-triggers-report/A failed send is sent again, and the storefront never waits, plugin-triggers-report/A send that keeps failing does not slow WP admin
- [ ] 3.2 [qa] Full run: PHP, vitest, admin E2E and the live storefront matrix; update and publish the test scenario report - covers: plugin-triggers-report/The report is sent when what the plugin sends may have changed
- [x] 3.3 [devops] Version 1.4.0 in pixelflow.php, readme.txt and README.md with the changelog entries - covers: plugin-triggers-report/The report is sent when what the plugin sends may have changed
- [ ] 3.4 [devops] Publish 1.4.0 after the API endpoint is live in production - covers: plugin-triggers-report/The report is sent when what the plugin sends may have changed
