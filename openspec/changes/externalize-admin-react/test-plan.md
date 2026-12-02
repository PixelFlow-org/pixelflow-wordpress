## Test Approach

Whether the bundle carries React is checked on the built file and by Plugin Check in CI.
Whether the page works on WordPress's React is checked by the admin E2E suite on the local
WordPress (7.1), which now runs React 18.3.1 from core. WordPress 6.5 gets a smoke check on a
disposable Docker site, because the local WordPress cannot be downgraded. PHP tests pin the
script registration contract.

## Scenario Coverage Matrix

| Capability | Requirement | Scenario | Layer | Test files | Status |
|---|---|---|---|---|---|
| admin-settings-app | The settings app uses the React that WordPress ships | The packaged admin script carries no React copy | e2e | `e2e/tests/admin-react-runtime.spec.ts`, CI Plugin Check | COVERED |
| admin-settings-app | The settings app uses the React that WordPress ships | The settings page renders on WordPress's React | e2e | `e2e/tests/admin-react-runtime.spec.ts`, `tests/test-admin-enqueue.php` | COVERED |
| admin-settings-app | The settings page works on the oldest WordPress the plugin supports | WordPress without the JSX runtime script | e2e | `e2e/compat/run.sh`, `e2e/compat/wp65-settings.spec.ts` | COVERED |
| admin-settings-app | The settings page works on the oldest WordPress the plugin supports | The declared minimum is unchanged | unit | `tests/test-admin-enqueue.php` | COVERED |

## Layers

### Unit

- `tests/test-admin-enqueue.php` (new): on `settings_page_pixelflow-settings` the plugin
  registers `pixelflow-admin` as a classic script with dependencies exactly `react` and
  `react-dom` (no `react-jsx-runtime`), in the footer, with the inline
  `window.pixelflowSettings` before it, and calls no `wp_enqueue_script_module()`; on any
  other hook nothing is enqueued. It also reads `Requires at least` from `readme.txt` and
  the `pixelflow.php` header and asserts both are `6.5`.
- `tests/test-tracking-onboarding.php`: its enqueue stubs follow the new registration.
- vitest: the existing 122 tests run on React 18.3; the JSX runtime shim gets a test that
  `jsx`/`jsxs` produce elements React renders, with `key` kept.

### Integration

None.

### E2E

- `e2e/tests/admin-react-runtime.spec.ts` (new, local WordPress): the settings page loads
  WordPress's `react` and `react-dom` scripts (`wp-includes/js/dist/vendor/react*.js` in
  the page), `window.React.version` equals the core version, the app renders inside
  `#pixelflowroot` with no console error; the built `app/dist/index.js` contains none of
  React DOM's signature strings (for example `rendererPackageName` with `react-dom`,
  `__CLIENT_INTERNALS_DO_NOT_USE_OR_WARN_USERS_THEY_CANNOT_UPGRADE`).
- The page-wide assertion that `react-jsx-runtime` is absent from the page was replaced: other
  active plugins enqueue `react-jsx-runtime` on every admin page, so the assertion depended on
  the plugin mix of the site. It is replaced by three checks that do not: a second test in
  `e2e/tests/admin-react-runtime.spec.ts` that aborts every `**/react-jsx-runtime*.js` request
  with `page.route`, then asserts the app renders inside `#pixelflowroot` and a tab switch works
  (errors are filtered to the PixelFlow bundle or React/jsx messages); the dependency check in
  `tests/test-admin-enqueue.php` (dependencies exactly `react` and `react-dom`); and the
  WordPress 6.5 smoke below.
- Existing admin E2E (auto-activation, not-active warning, tracking onboarding, forms and
  first-purchase settings, debug log) passes unchanged: it covers sign-in-free tabs, the
  onboarding window and activation on WordPress's React.
- WordPress 6.5 smoke (new, under `e2e/compat/`): a Docker site (`wordpress:6.5` image and a
  database container), the built `build/pixelflow.zip` installed and activated with WP-CLI,
  an administrator opens Settings → PixelFlow Settings, the app renders and its tabs switch,
  no console error. Run by hand before a release; not part of CI.
- CI Plugin Check step passes on the PR.

## Scenario Report Rows

Section "12. Admin interface & plugin lifecycle" of `docs/test-scenarios.html`:

| ID | Scenario | Expected behaviour | Verified in |
|---|---|---|---|
| ADM-07 | The packaged admin script | Carries no copy of `react` or `react-dom`; Plugin Check reports no `inlined_react_dom` | `e2e/tests/admin-react-runtime.spec.ts` · CI Plugin Check |
| ADM-08 | Settings page on WordPress's React | Loads core `react` and `react-dom`; the app renders with no console error | `e2e/tests/admin-react-runtime.spec.ts` · `tests/test-admin-enqueue.php` |
| ADM-09 | Settings page on WordPress 6.5 (no `react-jsx-runtime`) | The app renders and its tabs work | `e2e/compat/` WordPress 6.5 smoke |
| ADM-10 | Declared minimum WordPress | Readme and plugin header both say 6.5 | `tests/test-admin-enqueue.php` |

The release task updates the title, header line, "Last full run" line and counts after the
full run.

## Mock & Fixture Inventory

| Mock / Fixture | Used by | Maintained in |
|---|---|---|
| WordPress script-registration stubs (`wp_register_script`, `wp_add_inline_script`, ...) | PHP unit tests | the test files |
| Disposable WordPress 6.5 Docker site | 6.5 smoke | `e2e/compat/` |

## Risk Areas

- The 6.5 smoke depends on Docker and on pulling the official `wordpress:6.5` image.
- A React 19-only API inside a shared library: shows up only at runtime, hence the E2E layers.

## Intentional Gaps

- The WordPress 6.5 smoke is not in CI; it is run by hand in the release's full run.
