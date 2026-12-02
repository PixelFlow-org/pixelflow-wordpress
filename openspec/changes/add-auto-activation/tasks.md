## 1. Backend

- [x] 1.1 [backend] PHP tests first: `tests/test-auto-activation.php` and `tests/test-upgrade-routine.php` per test-plan.md, failing against the current code — covers: auto-activation/PixelFlow activates itself once on first connection, auto-activation/An upgrade does not activate an existing site
- [x] 1.2 [backend] `sanitize_general_options()`: add `enabled_decided`, kept at 1 once stored; keep the stored `enabled` when `enabled_decided` is stored as 1 and the request does not carry `enabled_decided = 1` — covers: auto-activation/PixelFlow activates itself once on first connection
- [x] 1.3 [backend] `ajax_save_script_params()`: on the first credentials save with no decision stored, write `enabled = 1` and `enabled_decided = 1` through the sanitizer and answer `activated: true` — covers: auto-activation/PixelFlow activates itself once on first connection
- [x] 1.4 [backend] `maybe_upgrade()` on `admin_init` with `pixelflow_db_version`, and the 1.3.0 step that records `enabled_decided = 1` for sites with stored credentials — covers: auto-activation/An upgrade does not activate an existing site

## 2. Frontend

- [x] 2.1 [frontend] `enabled_decided` in `PixelFlowGeneralOptions` and `defaultGeneralOptions` — covers: auto-activation/PixelFlow activates itself once on first connection
- [x] 2.2 [frontend] `saveParams()` returns `{ activated }` and the `saveScriptCode` mutation passes it on — covers: auto-activation/PixelFlow activates itself once on first connection
- [x] 2.3 [frontend] `generateAndSaveScript` in `features/home/index.tsx` sets `enabled` and `enabled_decided` to 1 on `activated`, with vitest in `features/home/auto-activation.test.tsx` — covers: auto-activation/PixelFlow activates itself once on first connection
- [x] 2.4 [frontend] `handleToggle` in `ActivatePixelflow.tsx` sets and sends `enabled_decided: 1`, with vitest in `ActivatePixelflow.test.tsx` — covers: auto-activation/PixelFlow activates itself once on first connection

## 3. Verification

- [x] 3.1 [qa] Admin E2E `e2e/tests/auto-activation.spec.ts`: fresh-site credentials save activates and the storefront prints the script; seeded pre-1.3.0 site is marked decided, stays off and shows the settings panel when logged out — covers: auto-activation/PixelFlow activates itself once on first connection, auto-activation/An upgrade does not activate an existing site
- [x] 3.2 [qa] Add section "21. Activation & onboarding" to `docs/test-scenarios.html` with rows `ACT-01`..`ACT-13` as described in test-plan.md § Scenario Report Rows, statuses from the tests that exist, and update row `DEP-04` — covers: auto-activation/PixelFlow activates itself once on first connection, auto-activation/An upgrade does not activate an existing site
