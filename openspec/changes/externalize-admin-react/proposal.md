## Why

WordPress's plugin checker now reports an error, `inlined_react_dom`, against
`app/dist/index.js`: the settings page bundles its own copy of React instead of loading the one
WordPress ships. The CI Plugin Check step fails on it, and a checker error blocks the merge, so
1.3.0 cannot ship until the settings page uses WordPress's React.

## What Changes

- The admin settings app is built without a copy of `react` or `react-dom` and loads both from
  the scripts WordPress registers. Plugin Check reports no `inlined_react_dom` finding.
- The settings page keeps working as it does now: sign-in, tabs, the onboarding window and
  activation. It runs on the React version WordPress ships (18.3.1 in WordPress 7.1) instead of
  the bundled 19.2.4.
- The plugin keeps supporting WordPress 6.5. That release registers no `react-jsx-runtime`
  script, so the settings page must render there too.
- Ships in 1.3.0 together with the five changes already on the branch.

## Capabilities

### New Capabilities

- `admin-settings-app`: how the admin settings page loads its React runtime and which
  WordPress versions it renders on.

### Modified Capabilities

None.

## Non-Goals

- Changing what the settings page does or shows.
- The storefront tracking scripts.
- Upgrading or pinning React beyond using the copy WordPress ships.
- Raising `Requires at least` above 6.5.

## Impact

- `app/source/` build configuration and entry point; `app/dist/` output.
- `pixelflow.php` (the settings page script registration).
- Shared libraries `@pixelflow-org/plugin-core`, `plugin-ui` and `plugin-features` run on
  WordPress's React; their peer range is `^18 || ^19`.
- CI: the Plugin Check step of `.github/workflows/ci.yml` turns green.
- Tests: admin E2E (`e2e/tests`) covers the settings page; a check on WordPress 6.5 is new.
- Rows in `docs/test-scenarios.html` for the settings page's React loading.

## Flags

```yaml
modifies_existing: []        # new capability; no existing requirement changes
new_public_api: false        # no API or payload change
new_domain: false            # new business domain, module or owned entity
architectural_risk: false    # tech-lead design review before coding
frontend_layer: true         # admin settings app build and loading
mobile_layer: false          # React Native / Expo work
integration_tests: true      # admin E2E and a WordPress 6.5 check (qa-lead)
infra_changes: false         # Dockerfile / Terraform (devops-lead runs)
security_sensitive: false    # no new input, auth or data handling
new_public_user_flow: false  # new publicly visible user journey
feature_flag: false          # ships behind a feature flag
```
