## 1. Frontend

- [x] 1.1 [frontend] `firstAutoSaveEnded` in `features/home/index.tsx`, set after a stored, failed, no-API-key or site-not-found attempt, and `showNotActiveWarning` passed to `<ActivatePixelflow>` — covers: activation-status/The settings page says when the site is not sending
- [x] 1.2 [frontend] The warning in `ActivatePixelflow.tsx` on the shared `Notification` (type `warning`), its "Activate PixelFlow" button calling `handleToggle(true)` — covers: activation-status/The settings page says when the site is not sending
- [x] 1.3 [frontend] "Regenerate script": fixed label, "Regenerating…", `variant="neutral" mode="stroke"`; drop the `scriptCode`-based label — covers: activation-status/Regenerate script is a secondary action that cannot silence the site
- [x] 1.4 [frontend] `onRegenerateScript` without `removeScriptCode()`; remove the `removeScriptCode` mutation and `useRemoveScriptCodeMutation` from `features/settings/api/index.ts` — covers: activation-status/Regenerate script is a secondary action that cannot silence the site
- [x] 1.5 [frontend] Vitest: `ActivatePixelflow.test.tsx` and `features/home/not-active-warning.test.tsx` per test-plan.md — covers: activation-status/The settings page says when the site is not sending, activation-status/Regenerate script is a secondary action that cannot silence the site
- [x] 1.6 [frontend] Correct the `logoutHandler` comment in `features/home/index.tsx`; behaviour unchanged — covers: activation-status/Regenerate script is a secondary action that cannot silence the site

## 2. Verification

- [x] 2.1 [qa] Admin E2E `e2e/tests/not-active-warning.spec.ts`: configured site, nobody logged in to PixelFlow, no warning; settings-header screenshot — covers: activation-status/The settings page says when the site is not sending
- [ ] 2.2 [qa] Add rows `ACT-14`..`ACT-22` to section "21. Activation & onboarding" of `docs/test-scenarios.html` as described in test-plan.md § Scenario Report Rows, statuses from the tests that exist, and update row `ADM-05` — covers: activation-status/The settings page says when the site is not sending, activation-status/Regenerate script is a secondary action that cannot silence the site
