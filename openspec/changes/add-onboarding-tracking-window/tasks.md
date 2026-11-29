## 1. Backend

- [x] 1.1 [backend] PHP tests first: `tests/test-tracking-onboarding.php` per test-plan.md, failing against the current code — covers: tracking-onboarding/The owner chooses WooCommerce and form tracking in an onboarding window
- [x] 1.2 [backend] `active_form_plugins` (`{ id, label }` from `pixelflow_active_form_adapters()`) in the settings passed by `admin_enqueue_scripts()` — covers: tracking-onboarding/The owner chooses WooCommerce and form tracking in an onboarding window
- [x] 1.3 [backend] `sanitize_general_options()`: `onboarding_woo_answered` and `onboarding_forms_answered`, kept at 1 once stored and set when `woo_enabled` / `forms_enabled` is stored as 1 — covers: tracking-onboarding/The owner chooses WooCommerce and form tracking in an onboarding window
- [x] 1.4 [backend] The 1.3.0 step of `maybe_upgrade()` sets both answers on sites with stored credentials — covers: tracking-onboarding/The owner chooses WooCommerce and form tracking in an onboarding window

## 2. Frontend

- [x] 2.1 [frontend] Answer keys in `PixelFlowGeneralOptions` and `defaultGeneralOptions`; `activeFormPlugins` in the settings context — covers: tracking-onboarding/The owner chooses WooCommerce and form tracking in an onboarding window
- [x] 2.2 [frontend] `features/home/components/tracking-onboarding-modal.tsx`: steps, copy and warnings per design.md, "Enable" / "Skip" saves, close handling — covers: tracking-onboarding/The owner chooses WooCommerce and form tracking in an onboarding window
- [x] 2.3 [frontend] Visibility in `features/home/index.tsx` (pixel, `enabled`, Start Setup, pending steps, closed this load) — covers: tracking-onboarding/The owner chooses WooCommerce and form tracking in an onboarding window
- [x] 2.4 [frontend] Vitest `features/home/tracking-onboarding.test.tsx` per test-plan.md — covers: tracking-onboarding/The owner chooses WooCommerce and form tracking in an onboarding window

## 3. Verification

- [x] 3.1 [qa] Admin E2E `e2e/tests/tracking-onboarding.spec.ts`: upgrade of a seeded pre-1.3.0 site, `active_form_plugins` on the settings page — covers: tracking-onboarding/The owner chooses WooCommerce and form tracking in an onboarding window
- [x] 3.2 [qa] Add rows `ONB-01`..`ONB-10` to section "21. Activation & onboarding" of `docs/test-scenarios.html` as described in test-plan.md § Scenario Report Rows, statuses from the tests that exist, and update row `ADM-05` — covers: tracking-onboarding/The owner chooses WooCommerce and form tracking in an onboarding window

## 4. Release 1.3.0

- [x] 4.1 [backend] Version 1.3.0 in the five places of the project CLAUDE.md, with the changelog line from design.md § Migration Plan in `readme.txt` and `README.md` — covers: tracking-onboarding/The owner chooses WooCommerce and form tracking in an onboarding window
- [ ] 4.2 [qa] Full run of the PHP suite, vitest, admin E2E and the live storefront matrix after all three changes are in; update the title, header line, "Last full run" line and counts of `docs/test-scenarios.html`, then publish it with `e2e/live/scripts/publish-report.sh` — covers: tracking-onboarding/The owner chooses WooCommerce and form tracking in an onboarding window
