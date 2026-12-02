## 1. Verification first

- [x] 1.1 [qa] Write `e2e/tests/admin-react-runtime.spec.ts` and the WordPress 6.5 smoke under `e2e/compat/` per test-plan.md — covers: admin-settings-app/The settings app uses the React that WordPress ships, admin-settings-app/The settings page works on the oldest WordPress the plugin supports

## 2. Frontend

- [x] 2.1 [frontend] Pin `react`, `react-dom` and their `@types` to 18.3; add the JSX runtime shim over `React.createElement` with its vitest test; build `app/dist/index.js` as an IIFE with `react`, `react-dom`, `react-dom/client` external to the `React` / `ReactDOM` globals and the JSX runtime aliased, per design.md — covers: admin-settings-app/The settings app uses the React that WordPress ships, admin-settings-app/The settings page works on the oldest WordPress the plugin supports

## 3. Backend

- [x] 3.1 [backend] Write `tests/test-admin-enqueue.php` and update the stubs in `tests/test-tracking-onboarding.php`, failing against the current code — covers: admin-settings-app/The settings app uses the React that WordPress ships, admin-settings-app/The settings page works on the oldest WordPress the plugin supports
- [x] 3.2 [backend] Register `pixelflow-admin` as one classic footer script depending on `react` and `react-dom` with the inline settings before it; remove the script-module call, the module data and the source-less registration — covers: admin-settings-app/The settings app uses the React that WordPress ships
- [x] 3.3 [backend] Extend the 1.3.0 changelog line in `readme.txt` and `README.md` per design.md — covers: admin-settings-app/The settings app uses the React that WordPress ships

## 4. Release verification

- [x] 4.1 [qa] Add rows `ADM-07`..`ADM-10` to `docs/test-scenarios.html` per test-plan.md § Scenario Report Rows — covers: admin-settings-app/The settings app uses the React that WordPress ships, admin-settings-app/The settings page works on the oldest WordPress the plugin supports
- [x] 4.2 [qa] Full run (PHP, vitest, admin E2E, WordPress 6.5 smoke, live storefront matrix); confirm the CI Plugin Check step passes; update the title, header line, "Last full run" line and counts of `docs/test-scenarios.html` and publish it with `e2e/live/scripts/publish-report.sh` — covers: admin-settings-app/The settings app uses the React that WordPress ships, admin-settings-app/The settings page works on the oldest WordPress the plugin supports
