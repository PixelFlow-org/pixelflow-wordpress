## Why

Even with automatic activation (`add-auto-activation`), a site can stay silent: the owner turned
"Activate PixelFlow" off, the automatic credentials save failed, or the site was connected before
1.3.0 and never switched on. Nothing on the settings page says so today. The page also pushes the
"Save Changes & Insert Script" button as if it completed setup, though it never turns tracking on;
its label always reads "Insert" because it depends on a `script_code` value PHP never sends; and
pressing it on a site without a pixel wipes the stored credentials before it checks for a pixel,
which silently stops tracking.

## What Changes

- The settings page shows a warning "PixelFlow is not active — your site is not sending any
  events" with an "Activate PixelFlow" button whenever the owner is connected, the site has a
  pixel, and "Activate PixelFlow" is off. It waits for the page's first automatic credentials
  save to end, so a new site that activates itself never sees it flash. Pressing the button turns
  tracking on as the owner's decision (the decided-once rule of `add-auto-activation`).
- "Save Changes & Insert Script" becomes a secondary "Regenerate script" button with a fixed
  label.
- "Regenerate script" checks its prerequisites before it touches the stored credentials, so a
  failed press leaves the site sending as before.
- The comment on the logout handler in `app/source/src/features/home/index.tsx`, which claims it
  disables the integration, is corrected to say what the code does. Behaviour is unchanged.
- Second of three changes released together in 1.3.0; depends on `add-auto-activation`.

## Capabilities

### New Capabilities

- `activation-status`: the settings-page warning for a site that is not sending, and the
  "Regenerate script" action.

### Modified Capabilities

None.

## Non-Goals

- A wp-admin-wide notice. The existing "plugin is not fully configured" notice
  (`display_unconfigured_notice()`) stays off behind the `pixelflow_show_unconfigured_notice`
  filter, as `fix-external-id-and-filter-junk-events` task 7.12 left it. Testing showed it
  appeared before the owner had started setup and stayed on the settings page after the site
  connected until a reload; its rules were left to be decided and are not decided here.
- Changing what logging out does: it still does not stop tracking. Only the misleading comment is
  corrected.
- Highlighting "Regenerate script": it is no longer a setup step.

## Impact

- Admin app (`app/source/src`): a new warning at the top of the settings page,
  `features/settings/components/ActivatePixelflow.tsx` (button label and style),
  `features/home/index.tsx` (`onRegenerateScript` order, first-save-ended state, logout comment).
- No PHP change beyond what `add-auto-activation` adds.
- Tests: frontend unit tests for the warning, its button and `onRegenerateScript`; admin E2E for
  the settings page with nobody logged in to PixelFlow (no warning) and the settings-header
  screenshots. Admin E2E has no PixelFlow account, so the connected states are covered by the
  frontend unit tests; rows `ACT-14`..`ACT-22` in `docs/test-scenarios.html`.
- Release: 1.3.0; the version bump is a task of `add-onboarding-tracking-window`.

## Flags

```yaml
modifies_existing: [add-auto-activation]  # relies on its decided-once rule and toggle decision
new_public_api: false        # uses the existing settings save; no contract change of its own
new_domain: false            # new business domain, module or owned entity
architectural_risk: false    # tech-lead design review before coding
frontend_layer: true         # warning, button label and style on the settings page
mobile_layer: false          # React Native / Expo work
integration_tests: true      # admin E2E for the warning and its button
infra_changes: false         # Dockerfile / Terraform (devops-lead runs)
security_sensitive: false    # logout behaviour unchanged; comment only
new_public_user_flow: false  # changes a step of the existing onboarding
feature_flag: false          # ships behind a feature flag
```
