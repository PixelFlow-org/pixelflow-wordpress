## Why

New users connect the plugin, add a pixel and leave believing setup is done, yet the site sends
nothing: the tracking script is printed only when "Activate PixelFlow" is on
(`pixelflow.php` `inject_script()`), that toggle defaults to off, and the "Save Changes & Insert
Script" button they are told to press never turns it on. A customer reported this as the main
place onboarding fails.

## What Changes

- "Activate PixelFlow" turns on by itself the first time the plugin stores the site's tracking
  credentials (site identifier and API key), provided nobody has decided it yet. This is the
  earliest moment the script can work: the credentials are stored only once the owner is
  connected, the site is found in their account and it has at least one pixel.
- The activation is decided once per site. After the automatic step, the toggle, or (in
  `add-not-active-warning`) the warning's button, only the owner changes it; page reloads and
  "Regenerate script" never switch it back on.
- Sites connected before this version keep their current toggle value, recorded as decided, so
  an upgrade switches nothing on. A site upgraded without stored credentials is treated as a
  fresh install.
- The settings page shows the toggle on as soon as the automatic step happens, without a reload.
- First of three changes released together in 1.3.0, before `add-not-active-warning` and
  `add-onboarding-tracking-window`, which both rely on the decided-once rule.

## Capabilities

### New Capabilities

- `auto-activation`: when and how "Activate PixelFlow" turns on by itself, the decided-once rule,
  and the upgrade rule for already-connected sites.

### Modified Capabilities

None.

## Non-Goals

- Turning on WooCommerce or form tracking automatically. Both stay off until the owner enables
  them; `add-onboarding-tracking-window` offers them once, and the `form-events` requirement that
  form tracking defaults to off is unchanged.
- Changing what logging out does. Logging out does not stop tracking today and still does not;
  a later login does not count as a new first connection.
- Fixing the stale re-entrancy guard of the automatic credentials save in
  `app/source/src/features/home/index.tsx` (open task 9.6 of the archived
  `add-github-actions-ci`).

## Impact

- `pixelflow.php`: the script-params save handler (`ajax_save_script_params()`), the general
  options sanitizer, and a one-time step for sites upgraded with credentials already stored.
- Admin app (`app/source/src`): the settings page picks up the activation without a reload; the
  "Activate PixelFlow" toggle records the owner's decision.
- The script-params save response gains the activation result.
- Tests: PHP tests for activation, the decided-once rule and the upgrade rule; frontend unit
  tests; admin E2E for a fresh connection.
- Release: 1.3.0, together with the two follow-up changes; the version bump and changelog are
  tasks of `add-onboarding-tracking-window`, the last of the three.

## Flags

```yaml
modifies_existing: []        # capabilities / active changes whose contracts this touches
new_public_api: true         # the script-params save response gains the activation result
new_domain: false            # new business domain, module or owned entity
architectural_risk: false    # tech-lead design review before coding
frontend_layer: true         # settings page shows the toggle on without a reload
mobile_layer: false          # React Native / Expo work
integration_tests: true      # admin E2E for a fresh connection
infra_changes: false         # Dockerfile / Terraform (devops-lead runs)
security_sensitive: false    # no change to auth, permissions or input boundaries
new_public_user_flow: false  # changes a step of the existing onboarding
feature_flag: false          # ships behind a feature flag
```
