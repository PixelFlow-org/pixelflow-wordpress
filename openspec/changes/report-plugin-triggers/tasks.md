## 1. The report

- [x] 1.1 [backend] Forms listing marks each form tracked or not, with its event, by the submit-time rule - covers: plugin-triggers-report/The report states what the plugin sends right now
- [x] 1.2 [backend] Report builder for WooCommerce events and forms, with the 100-form and 120-character limits - covers: plugin-triggers-report/The report states what the plugin sends right now

## 2. Sending it

- [x] 2.1 [backend] Send after the general settings, form settings and connection saves - covers: plugin-triggers-report/The report is sent when what the plugin sends may have changed
- [x] 2.2 [backend] Send once after an update on any request; empty report on deactivation and to the old Site; activation owes the report - covers: plugin-triggers-report/The report is sent when what the plugin sends may have changed
- [x] 2.3 [backend] Wait up to 3 seconds in WP admin, never on the storefront; resend owed sends on the next WP admin request - covers: plugin-triggers-report/A failed send is sent again, and the storefront never waits
- [x] 2.4 [backend] Uninstall deletes the two new options - covers: plugin-triggers-report/The report is sent when what the plugin sends may have changed

## 3. Tests and release

- [x] 3.1 [qa] tests/test-plugin-triggers.php for every scenario - covers: plugin-triggers-report/The report states what the plugin sends right now
- [ ] 3.2 [qa] Live storefront specs for settings saves and form tracking, then the full matrix and the test scenario report - covers: plugin-triggers-report/The report is sent when what the plugin sends may have changed
- [x] 3.3 [devops] Version 1.4.0 in pixelflow.php, readme.txt and README.md with the changelog entries - covers: plugin-triggers-report/The report is sent when what the plugin sends may have changed
- [ ] 3.4 [devops] Publish 1.4.0 after the API endpoint is live in production - covers: plugin-triggers-report/The report is sent when what the plugin sends may have changed
