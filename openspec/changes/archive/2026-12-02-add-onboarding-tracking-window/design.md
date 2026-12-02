## Context

See `proposal.md` for the motivation. This change builds on `add-auto-activation` (the
`enabled_decided` rule in the sanitizer, the `maybe_upgrade()` routine and its 1.3.0 step) and ships
with it and `add-not-active-warning` in 1.3.0. Current state:

- `admin_enqueue_scripts()` (`pixelflow.php:116`) passes `window.pixelflowSettings` to the admin app:
  `general_options`, `is_woocommerce_active` and others. `useSettings.ts` copies them into the
  settings context once (`isWooCommerceActive` is read the same way).
- Active form plugins are known in PHP only: `pixelflow_active_form_adapters()`
  (`includes/forms/forms.php:61`), each adapter with a `label()`.
- `woo_enabled` and `forms_enabled` default to 0 and are switched on their tabs
  (`WooCommerceSettings.tsx`, `FormsSettings.tsx`) through `saveSettings`. Form tracking sends only
  high-confidence forms without a per-form confirmation (`form-events` main spec).
- `features/home/index.tsx` opens `StartSetupModal` (`features/home/components/start-setup-modal.tsx`,
  a portal-based modal closed by Escape or a click outside) while the site has no pixel.

## Goals / Non-Goals

**Goals:**

- The one-time window of `tracking-onboarding/The owner chooses WooCommerce and form tracking in an
  onboarding window`, its answers kept per site, never shown to sites connected before 1.3.0.
- The 1.3.0 release: version, changelog, full test run and the scenario report.

**Non-Goals:**

- Detecting existing dashboard triggers; changing the WooCommerce or Form Settings tabs.

## Stack

| Scope | Stack token | Where |
|---|---|---|
| backend | wp-plugin | `pixelflow.php`, `includes/`, `tests/` |
| frontend | react-spa | `app/source/src/` |

## Decisions

- **Active form plugins reach the page in `pixelflowSettings.active_form_plugins`**, a list of
  `{ id, label }` built from `pixelflow_active_form_adapters()` next to `is_woocommerce_active`; the
  settings context exposes it as `activeFormPlugins`, read the way `isWooCommerceActive` is.
  Rejected: a new AJAX call for a value that is known when the page is rendered.
- **The answers are `onboarding_woo_answered` and `onboarding_forms_answered` (0/1) in
  `pixelflow_general_options`**, kept at 1 by the sanitizer once stored, the rule
  `add-auto-activation` uses for `enabled_decided`. "Enable" saves the tracking key and the answer
  together (`{ woo_enabled: 1, onboarding_woo_answered: 1 }`), "Skip" the answer alone. Rejected:
  browser storage, which would show the window again in another browser.
- **Turning tracking on answers its step.** When a save stores `woo_enabled = 1` the sanitizer also
  stores `onboarding_woo_answered = 1`, and the same for `forms_enabled`; so a step whose tracking is
  already on is never shown, whichever tab turned it on. Rejected: deciding on the page from the
  current `woo_enabled`, which would bring the step back after the owner turns tracking off.
- **Sites connected before 1.3.0 get both answers in the 1.3.0 upgrade step.** One line added to the
  step of `add-auto-activation`: when both credentials are stored, write
  `onboarding_woo_answered = 1` and `onboarding_forms_answered = 1`. The line goes inside the same
  guarded write, after the step's early return on a stored `enabled_decided`, so a site connected
  on this branch before the version bump is not marked as answered when the step runs again.
  A site upgraded without credentials is treated as new and can see the window. Rejected: a separate "connected before
  1.3.0" marker.
- **The window is `features/home/components/tracking-onboarding-modal.tsx`**, built like
  `start-setup-modal.tsx` (portal, Escape, click outside, close button). `Home` renders it while the
  owner is logged in, the site has at least one pixel, `generalOptions.enabled === 1`, Start Setup is
  not open, the owner has not closed it during this page load, and at least one step is pending. A
  step is pending when its plugin is active (`isWooCommerceActive`, `activeFormPlugins.length > 0`)
  and its answer is 0. The condition reads the settings copy, so the window appears without a reload
  once "Activate PixelFlow" turns on. Steps run in order, WooCommerce first; after the last answer the
  window closes.
- **Window copy** (English UI):
  - WooCommerce: title "Track WooCommerce events?", text "Send add to cart, checkout and purchase
    events from your store.", warning "If PixelFlow URL triggers already send these events, for
    example on the order-received page, remove them, or the events will be counted twice."
  - Forms: title "Track form submissions?", text "Send submissions from <labels, comma-separated> as
    Meta events. Forms PixelFlow cannot map with confidence wait for your confirmation on the Form
    Settings tab.", warning "If PixelFlow selector or thank-you-page triggers already track these
    forms, remove them, or submissions will be counted twice."
  - Buttons "Enable" and "Skip".

## API Contracts (scope: backend)

- `window.pixelflowSettings` (settings page only) gains
  `active_form_plugins: Array<{ id: string; label: string }>`, empty when no supported form plugin
  is active.
- `pixelflow_save_settings`: request and response shapes unchanged; `general_options` gains
  `onboarding_woo_answered` and `onboarding_forms_answered` (0/1).

## Data Model & Storage (scope: backend)

- `pixelflow_general_options['onboarding_woo_answered']`, `['onboarding_forms_answered']`: 0/1,
  default 0, kept at 1 once stored; set to 1 when the matching tracking key is stored as 1.
- Migration: the 1.3.0 step of `maybe_upgrade()` (see `add-auto-activation` design) sets both for
  sites with stored credentials. Rollback to 1.2.3: its sanitizer drops both keys on the next save;
  nothing reads them there.

## Frontend Components (scope: frontend)

- `features/settings/types/settings.types.ts`: the two answer keys; `defaultGeneralOptions` sets
  them to 0.
- `features/settings/hooks/useSettings.ts`: `activeFormPlugins` read from `pixelflowSettings`.
- `features/home/components/tracking-onboarding-modal.tsx`: steps, warnings, "Enable" and "Skip"
  through `saveSettings({ generalOptionsOverride })` and `updateGeneralOption`, close handling.
- `features/home/index.tsx`: visibility condition and the closed-this-load state.
- `features/home/utils/onboarding-steps.ts`: `getPendingOnboardingSteps`, the pending steps in order,
  shared by `Home` and the window (added during implementation).

## Risks / Trade-offs

- [Admin E2E has no PixelFlow account, so the window is never rendered in E2E.] → vitest renders it
  through `Home`'s conditions with mocked hooks; admin E2E covers the upgrade step on the real
  WordPress.
- [The sanitizer now derives the answer keys from the tracking keys.] → Covered by PHP tests,
  including the second sanitizer pass WordPress makes.

- [The window component is about 127 lines, mostly JSX (architecture review).] → Kept: it mirrors
  `start-setup-modal.tsx` as decided above.

## Migration Plan

Release 1.3.0 for all three changes: version in `pixelflow.php` (header and `PIXELFLOW_VERSION`),
`readme.txt` (`Stable tag:` and a `= 1.3.0 =` changelog entry), `README.md` (`### 1.3.0`), one
changelog line: "PixelFlow now turns itself on when a site is first connected, warns on the
settings page when the site is not sending, and offers WooCommerce and form tracking in a one-time
onboarding window." Then the full test run and `docs/test-scenarios.html` per the project rules,
published with `e2e/live/scripts/publish-report.sh`.

## Open Questions

