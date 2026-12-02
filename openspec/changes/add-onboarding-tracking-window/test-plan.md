## Test Approach

The rules about answers live in the PHP sanitizer and the 1.3.0 upgrade step, so PHP tests carry
them, running the sanitizer on its own output as WordPress does. The window itself is shown only to
an owner logged in to a PixelFlow account with a pixel; admin E2E has no PixelFlow account, so the
window is covered by vitest, rendered through `Home` with its data hooks mocked. Admin E2E covers
what the real WordPress does: the upgrade step on a seeded site connected before 1.3.0, and the
`active_form_plugins` value on the settings page. The release task runs every suite in full.

## Scenario Coverage Matrix

| Capability | Requirement | Scenario | Layer | Test files | Status |
|---|---|---|---|---|---|
| tracking-onboarding | The owner chooses WooCommerce and form tracking in an onboarding window | New site with WooCommerce and a form plugin | unit | `app/source/src/features/home/tracking-onboarding.test.tsx` | COVERED |
| tracking-onboarding | The owner chooses WooCommerce and form tracking in an onboarding window | Owner enables WooCommerce and closes on the forms step | unit | `app/source/src/features/home/tracking-onboarding.test.tsx` | COVERED |
| tracking-onboarding | The owner chooses WooCommerce and form tracking in an onboarding window | Owner enables WooCommerce and closes on the forms step | unit | `tests/test-tracking-onboarding.php` | COVERED |
| tracking-onboarding | The owner chooses WooCommerce and form tracking in an onboarding window | Owner skips both steps | unit | `app/source/src/features/home/tracking-onboarding.test.tsx` | COVERED |
| tracking-onboarding | The owner chooses WooCommerce and form tracking in an onboarding window | Owner skips both steps | unit | `tests/test-tracking-onboarding.php` | COVERED |
| tracking-onboarding | The owner chooses WooCommerce and form tracking in an onboarding window | PixelFlow is off | unit | `app/source/src/features/home/tracking-onboarding.test.tsx` | COVERED |
| tracking-onboarding | The owner chooses WooCommerce and form tracking in an onboarding window | Only WooCommerce applies | unit | `app/source/src/features/home/tracking-onboarding.test.tsx` | COVERED |
| tracking-onboarding | The owner chooses WooCommerce and form tracking in an onboarding window | Only WooCommerce applies | unit | `tests/test-tracking-onboarding.php` | COVERED |
| tracking-onboarding | The owner chooses WooCommerce and form tracking in an onboarding window | Nothing applies | unit | `app/source/src/features/home/tracking-onboarding.test.tsx` | COVERED |
| tracking-onboarding | The owner chooses WooCommerce and form tracking in an onboarding window | Never alongside the setup window | unit | `app/source/src/features/home/tracking-onboarding.test.tsx` | COVERED |
| tracking-onboarding | The owner chooses WooCommerce and form tracking in an onboarding window | Existing site after upgrade | unit | `tests/test-tracking-onboarding.php` | COVERED |
| tracking-onboarding | The owner chooses WooCommerce and form tracking in an onboarding window | Existing site after upgrade | e2e | `e2e/tests/tracking-onboarding.spec.ts` | COVERED |

## Layers

### Unit

- PHP, `tests/test-tracking-onboarding.php`: `active_form_plugins` in the page settings with and
  without active form plugins; the answer keys kept at 1 once stored; storing `woo_enabled = 1` or
  `forms_enabled = 1` setting the matching answer; idempotence of a second sanitizer pass; the 1.3.0
  step writing both answers only when credentials are stored, leaving `woo_enabled` and
  `forms_enabled` unchanged.
- Vitest, `features/home/tracking-onboarding.test.tsx`: visibility (pixel, `enabled`, Start Setup,
  pending steps, appearing when `enabled` turns 1 on the same render tree); step order and content,
  the form plugin labels, both warnings; "Enable" and "Skip" saving the right override; closing by
  button, Escape and outside click without a save; only pending steps on the next mount.

### Integration

None.

### E2E

- `e2e/tests/tracking-onboarding.spec.ts`: a site seeded with WP-CLI as connected before 1.3.0
  (credentials stored, `woo_enabled` and `forms_enabled` set to known values, no
  `pixelflow_db_version`): after an admin page load both answers are 1 and both tracking values are
  unchanged; the settings page's `pixelflowSettings.active_form_plugins` lists Contact Form 7 while
  it is active.

## Scenario Report Rows

Rows `ONB-` in section "21. Activation & onboarding" of `docs/test-scenarios.html`, after the
`ACT-` rows of `add-auto-activation` and `add-not-active-warning`.

| ID | Scenario | Expected behaviour | Verified in |
|---|---|---|---|
| ONB-01 | A newly connected site with WooCommerce and a form plugin, a pixel and "Activate PixelFlow" on | The window shows the WooCommerce step, then the forms step naming the active plugins, each with its duplicate-tracking warning | `app/source/src/features/home/tracking-onboarding.test.tsx` |
| ONB-02 | The owner presses "Enable" on the WooCommerce step and closes on the forms step | WooCommerce tracking on, form tracking off; the next visit shows only the forms step | `app/source/src/features/home/tracking-onboarding.test.tsx` · `tests/test-tracking-onboarding.php` |
| ONB-03 | The owner presses "Skip" on both steps | Both tracking settings off; the window does not return | `app/source/src/features/home/tracking-onboarding.test.tsx` · `tests/test-tracking-onboarding.php` |
| ONB-04 | A new site with a pixel and "Activate PixelFlow" off | No window; it appears without a reload once "Activate PixelFlow" turns on | `app/source/src/features/home/tracking-onboarding.test.tsx` |
| ONB-05 | WooCommerce active, and no form plugin active or form tracking already on | Only the WooCommerce step is shown | `app/source/src/features/home/tracking-onboarding.test.tsx` · `tests/test-tracking-onboarding.php` |
| ONB-06 | Neither WooCommerce nor a supported form plugin is active | No window | `app/source/src/features/home/tracking-onboarding.test.tsx` |
| ONB-07 | A connected site with no pixel, Start Setup shown | The onboarding window is not shown | `app/source/src/features/home/tracking-onboarding.test.tsx` |
| ONB-08 | A site connected before 1.3.0 is upgraded | Both steps are recorded as answered, no window, WooCommerce and form tracking keep their values | `tests/test-tracking-onboarding.php` · `e2e/tests/tracking-onboarding.spec.ts` |
| ONB-09 | Tracking turned on from the WooCommerce or Form Settings tab | The matching step is recorded as answered and is never shown | `tests/test-tracking-onboarding.php` |
| ONB-10 | The settings page data | `active_form_plugins` lists the active supported form plugins with their labels, empty when none is active | `tests/test-tracking-onboarding.php` · `e2e/tests/tracking-onboarding.spec.ts` |

Existing row `ADM-05`: "Verified in" gains `app/source/src/features/home/tracking-onboarding.test.tsx`.
The release task also updates the title, the header line, the "Last full run" line and the counts.

## Mock & Fixture Inventory

| Mock / Fixture | Used by | Maintained in |
|---|---|---|
| WordPress stubs and a stub form adapter reporting itself active | PHP unit tests | `tests/bootstrap-wp-stubs.php`, `tests/bootstrap-forms.php` |
| Settings context, mocked `Home` data hooks (`usePixelsData`, `useUsersData`, auth state) | vitest | the test file |
| WP-CLI option seeding and restore; Contact Form 7 active on the local site | admin E2E | `e2e/tests/tracking-onboarding.spec.ts` |

## Risk Areas

- The sanitizer deriving answer keys from tracking keys, under the second pass WordPress makes.
- The window's visibility racing the first automatic save: it must appear only after `enabled`
  turns 1 in the copy.

## Intentional Gaps

- tracking-onboarding/The owner chooses WooCommerce and form tracking in an onboarding window/New
  site with WooCommerce and a form plugin: not covered in admin E2E — admin E2E has no PixelFlow
  account; covered by vitest.
