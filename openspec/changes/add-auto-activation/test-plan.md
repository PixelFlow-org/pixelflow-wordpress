## Test Approach

The rules live in PHP, so the PHP suite carries the weight: plain `php` scripts over the WordPress
stubs, loading `pixelflow.php` as `tests/test-configuration-gate.php` does, and calling
`ajax_save_script_params()`, `sanitize_general_options()` and `maybe_upgrade()` directly. The stub
`update_option()` does not run the `register_setting()` sanitizer, so the tests also run the
sanitizer on its own output to prove the second pass WordPress makes changes nothing. Vitest covers
what only the page does: copying `activated` into the settings copy without a reload, and the
toggle sending `enabled_decided`. Admin E2E (`e2e/tests`) runs against the real WordPress with
WP-CLI fixtures: it posts the credentials save from the settings page and checks the storefront
script, and it runs the upgrade step on a seeded pre-1.3.0 site. Admin E2E has no PixelFlow
account, so the automatic save triggered by a real login and pixel is not driven end to end.

## Scenario Coverage Matrix

| Capability | Requirement | Scenario | Layer | Test files | Status |
|---|---|---|---|---|---|
| auto-activation | PixelFlow activates itself once on first connection | First connection with a pixel | unit | `tests/test-auto-activation.php` | COVERED |
| auto-activation | PixelFlow activates itself once on first connection | First connection with a pixel | unit | `app/source/src/features/home/auto-activation.test.tsx` | COVERED |
| auto-activation | PixelFlow activates itself once on first connection | First connection with a pixel | e2e | `e2e/tests/auto-activation.spec.ts` | COVERED |
| auto-activation | PixelFlow activates itself once on first connection | Owner turned it off | unit | `tests/test-auto-activation.php` | COVERED |
| auto-activation | PixelFlow activates itself once on first connection | Owner turned it off | unit | `app/source/src/features/settings/components/ActivatePixelflow.test.tsx` | COVERED |
| auto-activation | PixelFlow activates itself once on first connection | Owner turned it on before the first pixel | unit | `tests/test-auto-activation.php` | COVERED |
| auto-activation | PixelFlow activates itself once on first connection | A later settings save does not undo it | unit | `tests/test-auto-activation.php` | COVERED |
| auto-activation | PixelFlow activates itself once on first connection | A later settings save does not undo it | unit | `app/source/src/features/home/auto-activation.test.tsx` | COVERED |
| auto-activation | An upgrade does not activate an existing site | Existing site left off | unit | `tests/test-upgrade-routine.php` | COVERED |
| auto-activation | An upgrade does not activate an existing site | Existing site left off | e2e | `e2e/tests/auto-activation.spec.ts` | COVERED |
| auto-activation | An upgrade does not activate an existing site | Existing site left on | unit | `tests/test-upgrade-routine.php` | COVERED |
| auto-activation | An upgrade does not activate an existing site | Upgrade of a never-connected site | unit | `tests/test-upgrade-routine.php` | COVERED |

## Layers

### Unit

- PHP, `tests/test-auto-activation.php`: activation on the first credentials save, the
  `activated` key present only then, no activation when `enabled_decided` is stored, the
  sanitizer keeping `enabled_decided` at 1, the stale-save guard on `enabled`, the toggle path
  (`enabled_decided = 1` in the request) still switching `enabled`, idempotence of a second
  sanitizer pass.
- PHP, `tests/test-upgrade-routine.php`: `maybe_upgrade()` with no stored version, a lower one and
  the current one; the 1.3.0 step with and without stored credentials, with and without an
  existing `pixelflow_general_options`; `pixelflow_general_options` not created without
  credentials; `pixelflow_db_version` stored afterwards.
- Vitest: `generateAndSaveScript` updating `enabled` and `enabled_decided` on `activated: true`
  and leaving other keys untouched; a following `saveSettings` sending `enabled = 1`;
  `handleToggle` sending `enabled_decided: 1`; `saveParams()` reading `activated`.

### Integration

None: the AJAX handlers are exercised directly in the PHP suite and through the real WordPress in
admin E2E.

### E2E

- Fresh site: credentials save posted from the settings page with its nonce, then
  `pixelflow_general_options.enabled` is 1 and the storefront prints the script.
- Pre-1.3.0 site seeded with WP-CLI (credentials stored, `enabled = 0`, no
  `pixelflow_db_version`, no `pixelflow_general_options`): after an admin page load
  `enabled_decided` is 1, `enabled` is 0, and a credentials save does not activate; the logged-out
  settings page shows the settings panel.

## Scenario Report Rows

New section "21. Activation & onboarding" in `docs/test-scenarios.html`, shared with
`add-not-active-warning` (`ACT-14`..) and `add-onboarding-tracking-window` (`ONB-`). Each row's
status is set from the tests that exist when the row is written; the full-run line and the header
counts are updated by the release task of `add-onboarding-tracking-window`.

| ID | Scenario | Expected behaviour | Verified in |
|---|---|---|---|
| ACT-01 | A fresh site stores its credentials for the first time | "Activate PixelFlow" turns on, the response carries `activated: true`, the storefront prints the tracking script | `tests/test-auto-activation.php` · `e2e/tests/auto-activation.spec.ts` |
| ACT-02 | The settings page after that automatic save | The toggle shows on without a reload | `app/source/src/features/home/auto-activation.test.tsx` |
| ACT-03 | The owner turned it off, then the credentials are stored again | Stays off, no `activated` key, no tracking script | `tests/test-auto-activation.php` |
| ACT-04 | The owner turned it on before the first pixel, then the credentials are stored for the first time | Stays on, no `activated` key | `tests/test-auto-activation.php` |
| ACT-05 | Another setting is saved on the same page after the automatic activation | Still on after the save | `tests/test-auto-activation.php` · `app/source/src/features/home/auto-activation.test.tsx` |
| ACT-06 | A settings save from a page copy loaded before the decision (another tab, `enabled = 0`, no `enabled_decided`) | `enabled` keeps its stored value | `tests/test-auto-activation.php` |
| ACT-07 | The owner flips the toggle | The request carries `enabled_decided: 1` and the new `enabled` is stored | `app/source/src/features/settings/components/ActivatePixelflow.test.tsx` · `tests/test-auto-activation.php` |
| ACT-08 | A save that omits `enabled_decided`, and the second sanitizer pass WordPress makes | `enabled_decided` stays 1; running the sanitizer on its own output changes nothing | `tests/test-auto-activation.php` |
| ACT-09 | A site with credentials and "Activate PixelFlow" off is upgraded, then the credentials are stored again | `enabled_decided` is recorded, the site stays off, no tracking script | `tests/test-upgrade-routine.php` · `e2e/tests/auto-activation.spec.ts` |
| ACT-10 | A site with credentials and "Activate PixelFlow" on is upgraded | Stays on, tracking unchanged | `tests/test-upgrade-routine.php` |
| ACT-11 | A site without credentials is upgraded, then connected with a pixel | Nothing is written at upgrade (no `pixelflow_general_options` created); the first credentials save turns it on | `tests/test-upgrade-routine.php` |
| ACT-12 | A site with credentials but no `pixelflow_general_options` is upgraded | The option is created with `enabled_decided = 1`; a logged-out owner sees the settings panel instead of the login screen | `tests/test-upgrade-routine.php` · `e2e/tests/auto-activation.spec.ts` |
| ACT-13 | The upgrade routine on later admin requests | `pixelflow_db_version` is stored and the 1.3.0 step does not run again | `tests/test-upgrade-routine.php` |

Existing row `DEP-04` (version upgrade / option migration): "Verified in" gains
`tests/test-upgrade-routine.php`, status Partial (only the 1.3.0 step is covered).

## Mock & Fixture Inventory

| Mock / Fixture | Used by | Maintained in |
|---|---|---|
| WordPress function stubs (`get_option`, `update_option`, `check_ajax_referer`, `wp_send_json_*`) | PHP unit tests | `tests/bootstrap-wp-stubs.php`, `tests/bootstrap-forms.php` |
| `window.pixelflowSettings` and a mocked `wordpressAdapter.saveParams` | vitest | the test files |
| WP-CLI option seeding and restore | admin E2E | `e2e/tests/auto-activation.spec.ts` |

## Risk Areas

- The double sanitizer pass in WordPress, which the stubs do not reproduce.
- The order of `admin_init` callbacks on admin-ajax: the upgrade step must run before
  `ajax_save_script_params()`.

## Intentional Gaps

- auto-activation/PixelFlow activates itself once on first connection/First connection with a
  pixel: the trigger by a real PixelFlow login and pixel is not driven in E2E — admin E2E has no
  PixelFlow account; the browser part is covered by vitest and the server part by PHP and E2E.
