## Test Approach

The listing is static text and images; there is no automated suite for it, as for the archived
`update-wporg-listing`. Each scenario is verified by a command the engineer runs and quotes in
the report. No rows are added to `docs/test-scenarios.html`: it records plugin behaviour, and
the listing has none.

## Scenario Coverage Matrix

| Capability | Requirement | Scenario | Layer | Test files | Status |
|---|---|---|---|---|---|
| wordpress-org-listing | Every screenshot has exactly one caption | Captions and files match | unit | INTENTIONALLY-NOT-COVERED — checked by command: `ls .wordpress-org/screenshot-*` against the Screenshots captions | INTENTIONALLY-NOT-COVERED |
| wordpress-org-listing | The display name matches across readme and plugin header | Names agree | unit | INTENTIONALLY-NOT-COVERED — checked by command: readme title line against `Plugin Name` | INTENTIONALLY-NOT-COVERED |
| wordpress-org-listing | Installation steps name only controls the shipped settings page has | No step names a removed button | unit | INTENTIONALLY-NOT-COVERED — checked by command: grep of the Installation section against the 1.3.0 settings page labels | INTENTIONALLY-NOT-COVERED |

## Layers

### Unit

None automated; the commands above.

### Integration

None.

### E2E

None.

## Scenario Report Rows

None (see Test Approach).

## Mock & Fixture Inventory

None.

## Intentional Gaps

- wordpress-org-listing/*: verified by commands at implementation, not by a suite — static
  listing content.
