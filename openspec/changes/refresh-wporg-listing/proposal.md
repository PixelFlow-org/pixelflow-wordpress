## Why

PixelFlow now sends conversions to Google Ads, Reddit, Snapchat, ChatGPT Ads and Pinterest as
well as Meta and TikTok, and can be set up with an AI assistant. The WordPress.org listing
still presents the plugin as Meta and TikTok only. A new listing brief (2026-12-01) supplies
the readme text, eleven screenshots and both banners.

## What Changes

- `readme.txt` takes the brief's text: display name "PixelFlow: Server Side Ad Tracking for
  WooCommerce", tags, short description, Description, Installation, FAQ, Screenshots
  captions, the external-services and privacy section and the disclaimer.
- Two deviations from the brief: `Stable tag` stays 1.3.0 and the 1.3.0 changelog entry is
  kept (the brief was written against 1.2.3); Installation step 4 describes the 1.3.0
  settings page, where PixelFlow inserts its script and switches itself on, instead of a
  "Save Changes & Insert Script" button that 1.3.0 no longer has.
- The `Plugin Name` and `Description` headers of `pixelflow.php` take the new display name
  and short description.
- `.wordpress-org/` takes the brief's eleven screenshots and two banners; `icon.svg` is
  unchanged.
- `README.md` follows the readme where it repeats the same text.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `wordpress-org-listing`: eleven screenshots instead of ten, the new display name, and
  installation steps that name only controls the shipped settings page has.

## Non-Goals

- Changing the plugin's behaviour or the admin UI.
- Publishing to WordPress.org SVN; that is the release step after merge.
- Editing the brief's marketing claims beyond the two deviations above.

## Impact

- `readme.txt`, `README.md`, the header comment of `pixelflow.php`, `.wordpress-org/`.
- Ships with 1.3.0; no version change.

## Flags

```yaml
modifies_existing: [wordpress-org-listing]  # screenshot count, display name, installation steps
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
