## Why

<!-- 1-2 sentences: the problem or opportunity, and why now. -->

## What Changes

<!-- Bullet list of changes. Mark breaking changes with **BREAKING**. -->

## Capabilities

### New Capabilities
<!-- Each creates specs/<name>/spec.md. kebab-case. -->
- `<name>`: <what this capability covers>

### Modified Capabilities
<!-- Existing names from openspec/specs/ whose requirements change. Leave empty if none. -->
- `<existing-name>`: <what requirement is changing>

## Non-Goals

<!-- What this change explicitly does not do. -->

## Impact

<!-- Affected code, APIs, dependencies, systems. -->

## Flags

<!-- Set by the planner (sdlc-kit:spec-flags). Engineers never change them. -->

```yaml
modifies_existing: []        # capabilities / active changes whose contracts this touches
new_public_api: false        # new or changed external-facing API contract
new_domain: false            # new business domain, module or owned entity
architectural_risk: false    # tech-lead design review before coding
frontend_layer: false        # web UI work
mobile_layer: false          # React Native / Expo work
integration_tests: false     # integration / E2E tests (qa-lead runs)
infra_changes: false         # Dockerfile / Terraform (devops-lead runs)
security_sensitive: false    # auth, PII, payments, access control, new public input
new_public_user_flow: false  # new publicly visible user journey
feature_flag: false          # ships behind a feature flag
```
