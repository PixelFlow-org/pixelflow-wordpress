## Test Approach

Everything this change does happens in the admin page, and the warning and "Regenerate script" are
shown only to an owner logged in to a PixelFlow account with a pixel. Admin E2E (`e2e/tests`) has
no PixelFlow account (it signs in to WordPress only, and the PixelFlow login lives in
`@pixelflow-org/plugin-features`), so the connected states are covered by vitest: `ActivatePixelflow`
rendered with a settings context, and `Home` rendered with its data hooks mocked for the timing of
the first automatic attempt and for `onRegenerateScript`. Admin E2E covers the state it can reach,
a configured site with nobody logged in, and refreshes the settings-header screenshots. No PHP test:
this change has no PHP code.

## Scenario Coverage Matrix

| Capability | Requirement | Scenario | Layer | Test files | Status |
|---|---|---|---|---|---|
| activation-status | The settings page says when the site is not sending | Stuck site | unit | `app/source/src/features/settings/components/ActivatePixelflow.test.tsx` | COVERED |
| activation-status | The settings page says when the site is not sending | Not connected | unit | `app/source/src/features/home/not-active-warning.test.tsx` | COVERED |
| activation-status | The settings page says when the site is not sending | Not connected | e2e | `e2e/tests/not-active-warning.spec.ts` | COVERED |
| activation-status | The settings page says when the site is not sending | No pixel yet | unit | `app/source/src/features/home/not-active-warning.test.tsx` | COVERED |
| activation-status | The settings page says when the site is not sending | Active site | unit | `app/source/src/features/settings/components/ActivatePixelflow.test.tsx` | COVERED |
| activation-status | The settings page says when the site is not sending | New site while it activates itself | unit | `app/source/src/features/home/not-active-warning.test.tsx` | COVERED |
| activation-status | The settings page says when the site is not sending | Automatic attempt fails | unit | `app/source/src/features/home/not-active-warning.test.tsx` | COVERED |
| activation-status | Regenerate script is a secondary action that cannot silence the site | Regenerate with a pixel | unit | `app/source/src/features/home/not-active-warning.test.tsx` | COVERED |
| activation-status | Regenerate script is a secondary action that cannot silence the site | Regenerate without a pixel | unit | `app/source/src/features/home/not-active-warning.test.tsx` | COVERED |

## Layers

### Unit

- `ActivatePixelflow.test.tsx`: the warning shown for `showNotActiveWarning` with `enabled = 0`,
  hidden with `enabled = 1`; its button saving `enabled: 1, enabled_decided: 1` and the warning
  disappearing; the "Regenerate script" label not changing with `scriptCode`, "Regenerating…" while
  it runs. The secondary style is not asserted (a class-name check); it is left to the code and
  the build, and row `ACT-22` is Partial.
- `features/home/not-active-warning.test.tsx` (`Home` with mocked hooks): no warning logged out or
  with no pixel; no warning at any render while an attempt that returns `activated: true` runs; the
  warning after an attempt that fails, finds no API key or no site; "Regenerate script" saving the
  credentials with a pixel, and sending no save and no remove request without one, showing "Add at
  least one pixel before generating script".

### Integration

None.

### E2E

- `e2e/tests/not-active-warning.spec.ts`: configured site (WP-CLI seeds `pixelflow_general_options`
  with `enabled = 0`), nobody logged in to PixelFlow: the settings page shows the toggle and no
  warning; screenshot of the settings header.

## Scenario Report Rows

Rows in section "21. Activation & onboarding" of `docs/test-scenarios.html`, after `ACT-13` of
`add-auto-activation`.

| ID | Scenario | Expected behaviour | Verified in |
|---|---|---|---|
| ACT-14 | A connected owner with a pixel opens the settings page with "Activate PixelFlow" off | The warning "PixelFlow is not active — your site is not sending any events" and its "Activate PixelFlow" button are shown; the button turns it on, records the decision, and the warning goes without a reload | `app/source/src/features/settings/components/ActivatePixelflow.test.tsx` |
| ACT-15 | The settings page before the owner connects a PixelFlow account | No warning | `app/source/src/features/home/not-active-warning.test.tsx` · `e2e/tests/not-active-warning.spec.ts` |
| ACT-16 | A connected owner whose site has no pixel | No warning | `app/source/src/features/home/not-active-warning.test.tsx` |
| ACT-17 | A connected owner with a pixel and "Activate PixelFlow" on | No warning | `app/source/src/features/settings/components/ActivatePixelflow.test.tsx` |
| ACT-18 | A fresh site's first page load, where the automatic save turns "Activate PixelFlow" on | The warning is never rendered during that load | `app/source/src/features/home/not-active-warning.test.tsx` |
| ACT-19 | The first automatic save fails, finds no API key, or does not find the site, with "Activate PixelFlow" off | The warning appears once the attempt has ended, not before | `app/source/src/features/home/not-active-warning.test.tsx` |
| ACT-20 | "Regenerate script" with a pixel | The credentials are stored again, no remove request is sent, the success notification is shown | `app/source/src/features/home/not-active-warning.test.tsx` |
| ACT-21 | "Regenerate script" on a site with stored credentials and no pixel | The page asks to add a pixel first; no request touches the stored credentials, so the script stays printed | `app/source/src/features/home/not-active-warning.test.tsx` |
| ACT-22 | The "Regenerate script" button | Secondary style; the label reads "Regenerate script" whatever the script state, "Regenerating…" while it runs | `app/source/src/features/settings/components/ActivatePixelflow.test.tsx` |

Existing row `ADM-05` (onboarding / bootstrap and home screens): "Verified in" gains
`app/source/src/features/home/not-active-warning.test.tsx`, status Partial.

## Mock & Fixture Inventory

| Mock / Fixture | Used by | Maintained in |
|---|---|---|
| Settings context with `generalOptions`, `saveSettings`, `updateGeneralOption` | `ActivatePixelflow.test.tsx` | the test file |
| Mocked `useUsersData`, `usePixelsData`, `useAuth` state, `saveScriptCode` / RTK mutations, `adapter` | `not-active-warning.test.tsx` | the test file |
| WP-CLI option seeding and restore | admin E2E | `e2e/tests/not-active-warning.spec.ts` |

## Risk Areas

- The order of state updates at the end of the first automatic save: `enabled` must be on before
  `firstAutoSaveEnded` flips.
- Mocks of `Home`'s hooks drifting from the real hooks of `@pixelflow-org/plugin-features`.

## Intentional Gaps

- activation-status/The settings page says when the site is not sending/Stuck site: not covered in
  admin E2E — admin E2E has no PixelFlow account; covered by vitest.
- activation-status/Regenerate script is a secondary action that cannot silence the site/Regenerate
  without a pixel: not covered in admin E2E — same reason; covered by vitest.
