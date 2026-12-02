## Why

Turning on "Activate PixelFlow" (`add-auto-activation`) starts only the base script. A store's
WooCommerce events (add to cart, checkout, purchase) also need the separate WooCommerce tracking
setting (`pixelflow.php` checks `woo_enabled` before it hooks them), and form submissions need
form tracking; both default to off and live on tabs a new owner may never open. Switching them on
silently is not safe either: an owner who already tracks the same events in the PixelFlow
dashboard would count them twice.

## What Changes

- A newly connected site with a pixel and "Activate PixelFlow" on gets a one-time onboarding
  window with up to two steps: "Track WooCommerce events?" when WooCommerce is active, then
  "Track form submissions?" when a supported form plugin is active, naming the active ones.
- Each step offers "Enable" and "Skip". The answer is saved immediately and that step is never
  asked again. Closing the window (close button, Escape, click outside) leaves the unanswered
  steps for the next visit to the settings page.
- Each step warns about double counting: the WooCommerce step about PixelFlow URL triggers that
  already send these events (for example on the order-received page), the forms step about
  PixelFlow selector or thank-you-page triggers already tracking the same forms. The owner is
  asked to remove them.
- Both settings stay off until the owner presses "Enable", and remain changeable on the
  WooCommerce and Form Settings tabs.
- Sites connected before this version never see the window.
- Version 1.3.0, the release that carries this change, `add-auto-activation` and
  `add-not-active-warning`.

## Capabilities

### New Capabilities

- `tracking-onboarding`: the one-time window that offers WooCommerce and form tracking to a
  newly connected site, its steps, answers and duplicate-tracking warnings.

### Modified Capabilities

None. The `form-events` requirement that form tracking defaults to off on a fresh install and on
an upgrade holds: the window only offers a way to turn it on.

## Non-Goals

- Turning WooCommerce or form tracking on automatically.
- Offering the window to sites connected before this version, including those with WooCommerce or
  form tracking off.
- Detecting existing dashboard triggers to warn only when they exist; the warnings are shown on
  every step.
- A wp-admin-wide notice (see `add-not-active-warning`).

## Impact

- `pixelflow.php`: the settings passed to the admin page gain the active form plugins; the general
  options gain the per-step answers, kept by the sanitizer.
- Admin app (`app/source/src`): a new onboarding window on the settings page, beside the existing
  Start Setup modal (`features/home/components/start-setup-modal.tsx`), never shown with it.
- Tests: PHP tests for the page settings, the sanitizer and the 1.3.0 upgrade step; frontend unit
  tests for the window's steps and answers; admin E2E for the upgrade step on a site connected
  before 1.3.0. Admin E2E has no PixelFlow account, so the window itself is covered by the
  frontend unit tests; rows `ONB-` in `docs/test-scenarios.html`.
- Release: version 1.3.0 in the five places the project lists, one changelog line covering all
  three changes, and the test scenario report.

## Flags

```yaml
modifies_existing: [add-auto-activation]  # relies on its activation and its marking of pre-1.3.0 sites
new_public_api: true         # page settings gain the active form plugins; general options gain the step answers
new_domain: false            # new business domain, module or owned entity
architectural_risk: false    # tech-lead design review before coding
frontend_layer: true         # new onboarding window
mobile_layer: false          # React Native / Expo work
integration_tests: true      # admin E2E for the window
infra_changes: false         # Dockerfile / Terraform (devops-lead runs)
security_sensitive: false    # saves existing settings through the existing nonce-checked save
new_public_user_flow: false  # adds a step to the existing admin onboarding
feature_flag: false          # ships behind a feature flag
```
