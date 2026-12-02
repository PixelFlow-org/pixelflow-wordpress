## Context

See `proposal.md` for the motivation. Current state:

- `inject_script()` (`pixelflow.php:278`) prints the tracking script only when
  `pixelflow_general_options['enabled']` is set and `pixelflow_script_params` holds both
  credentials. `enabled` defaults to 0 (`useSettings.ts`, `defaultGeneralOptions`).
- The settings page stores the credentials automatically on every load once the owner is logged
  in, the site is found, it has a pixel and an API key: the `generateAndSaveScript` effect in
  `app/source/src/features/home/index.tsx` calls the `saveScriptCode` mutation
  (`features/settings/api/index.ts`), which calls `wordpressAdapter.saveParams()`
  (`adapters/wordpress-adapter.ts`). The adapter returns `void` and the mutation a fixed message;
  the PHP response is discarded.
- `ajax_save_script_params()` (`pixelflow.php:745`) writes `pixelflow_script_params` and answers
  only `message`.
- `sanitize_general_options()` (`pixelflow.php:214`) writes every listed checkbox as 0/1 and drops
  unknown keys; it already merges stored values for the first-purchase options
  (`pixelflow_sanitize_first_purchase_options()`, `includes/helpers.php`). It is also registered
  through `register_setting()` on `admin_init`, so in WordPress every `update_option()` of
  `pixelflow_general_options` runs it a second time; it must stay idempotent.
- Every settings save sends the page's whole in-memory copy (`useSettings.ts`, `saveSettings`).
  The home page and the toggle (`ActivatePixelflow.tsx`) share one `SettingsProvider`
  (`features/bootstrap/components/index.tsx`).
- "Regenerate script" deletes the credentials (`removeScriptCode()`) before it stores them again
  (`features/home/index.tsx`), so a regenerate passes through a moment with no credentials stored.
- The plugin has no stored-version upgrade routine. One existed (`maybe_run_migrations()` with the
  option `pixelflow_db_version`) and was removed in commit `0c562b2`; `uninstall.php` still
  deletes `pixelflow_db_version`. The only migration left, `migrate_product_id_format()`, runs on
  `admin_init` behind a done-flag and never creates `pixelflow_general_options` on a fresh install,
  because a non-empty option marks the site "configured" (`#pixelflow-configured`,
  `pixelflow.php:660`).

## Goals / Non-Goals

**Goals:**

- Turn "Activate PixelFlow" on in the same request that first stores the credentials, unless the
  activation was already decided (`auto-activation/PixelFlow activates itself once on first
  connection`).
- Show it on the page without a reload, and keep later saves from undoing it.
- Record the activation as decided on sites upgraded with credentials stored
  (`auto-activation/An upgrade does not activate an existing site`).

**Non-Goals:**

- Changing "Regenerate script" (button, label, order of its steps): `add-not-active-warning`.
- The warning for a site that is not sending: `add-not-active-warning`.
- The WooCommerce and forms onboarding window: `add-onboarding-tracking-window`, which adds its own
  line to the 1.3.0 upgrade step defined here.
- Refactoring `migrate_product_id_format()` into the new upgrade routine.

## Stack

| Scope | Stack token | Where |
|---|---|---|
| backend | wp-plugin | `pixelflow.php`, `tests/` |
| frontend | react-spa | `app/source/src/` |

## Decisions

- **The decision marker is the key `enabled_decided` (0/1) in `pixelflow_general_options`.** The
  sanitizer keeps it at 1 once stored, whatever the request carries, the same way it keeps the
  first-purchase options. Because it is in the same option as `enabled`, the toggle saves both in
  one request and the page receives it in `pixelflowSettings.general_options`; uninstall already
  removes it. Rejected: a separate option `pixelflow_activation_decided`, which needs its own write
  path, an uninstall line and an extra field to reach the page.
- **The activation happens in `ajax_save_script_params()`.** Before writing the credentials it
  reads the stored ones; "none stored" means `siteExternalId` or `apiKey` is empty, the same test
  as `display_unconfigured_notice()`. When none were stored and the stored `enabled_decided` is not
  1, it writes `pixelflow_general_options` as the stored options plus `enabled = 1` and
  `enabled_decided = 1`, passed through `$this->sanitize_general_options()` before
  `update_option()`, as `ajax_save_settings()` does. Rejected: activating from the page with a
  second request, which leaves a window where the credentials are stored and the site is off.
- **An empty credentials pair does not activate.** The activation also needs the saved
  `siteExternalId` and `apiKey` to be non-empty: an empty pair is "no credentials stored" by the
  test above, so storing it is not a first connection. Added during implementation. Rejected:
  activating on any save, which would mark the site decided without credentials.
- **`maybe_upgrade()` is registered on `admin_init` after `migrate_product_id_format()`.** The
  sanitizer fills a missing `woo_product_id_format` with its default, so a 1.3.0 step that ran
  first would make the migration skip. A PHP test checks the order. Rejected: an earlier priority.
- **The page learns of the activation from the response.** `ajax_save_script_params()` adds
  `activated: true` only when this call turned it on. `saveParams()` returns
  `{ activated: boolean }`, the mutation passes it on, and `generateAndSaveScript` calls
  `updateGeneralOption('enabled', 1)` and `updateGeneralOption('enabled_decided', 1)` when it is
  true. Only those two keys change, so unsaved edits elsewhere on the page survive, and later full
  saves carry `enabled = 1`. Rejected: returning the whole `general_options` and replacing the copy
  (overwrites unsaved edits, needs a new context method); re-requesting `pixelflow_get_settings`
  (extra request, same overwrite).
- **After the decision, only a request that knows about it changes `enabled`.** When the stored
  `enabled_decided` is 1 and the request does not carry `enabled_decided = 1`, the sanitizer keeps
  the stored `enabled`. The page carries `enabled_decided = 1` whenever its copy was loaded or
  updated after the decision, and the toggle always sends it; a copy loaded before the decision
  (another tab) cannot switch the site off. The rule is idempotent under the second sanitizer pass.
  Rejected: no guard, which lets a stale tab silently undo the activation.
- **The toggle is the owner's decision.** `handleToggle` sets and sends `enabled_decided = 1`
  together with the new `enabled`.
- **Upgrades use a stored-version routine.** `maybe_upgrade()` on `admin_init` compares the option
  `pixelflow_db_version` with `PIXELFLOW_VERSION`; when it is missing or lower, it runs the steps of
  every newer version, then stores `PIXELFLOW_VERSION`. Exactly: it returns at once when the stored
  version is equal to or higher than `PIXELFLOW_VERSION`; otherwise it runs every step whose version
  is higher than the stored one (a missing option counts as `0`). A step is not capped at
  `PIXELFLOW_VERSION`, so the 1.3.0 step already runs on this branch before the version bump; every
  step is data-guarded, so running it again after the bump changes nothing. This is the common WordPress pattern
  (version option checked on `admin_init` or `plugins_loaded`, not `upgrader_process_complete`,
  which runs the old code and skips FTP or git updates), and it reuses the option name the plugin
  had before. `admin_init` also runs on admin-ajax, so the step finishes before the first
  credentials save after an upgrade. Rejected: a one-off done-flag migration like
  `migrate_product_id_format()`, which leaves no place for the onboarding change to add its step;
  a marker option `pixelflow_connected_before_130`.
- **The 1.3.0 step is guarded by data, not by "fresh install or upgrade".** When both credentials
  are stored and `enabled_decided` is not 1, it writes the stored options plus
  `enabled_decided = 1`, through the sanitizer; `enabled` keeps its value. Without stored
  credentials it does nothing, so a fresh install and a never-connected upgraded site are treated
  alike and `pixelflow_general_options` is not created for them.

## API Contracts (scope: backend)

`POST admin-ajax.php`, `action=pixelflow_save_script_params`. Request, nonce, capability check and
errors unchanged:

- `403 { success: false, data: { message: "Unauthorized access" } }`
- `400 { success: false, data: { message: "Invalid base64 params payload" | "Invalid JSON payload" | "Missing required parameter: <key>" } }`

Success response:

```json
{ "success": true, "data": { "message": "Script parameters saved successfully", "activated": true } }
```

`activated` is present, and `true`, only when this call turned "Activate PixelFlow" on; otherwise
the key is absent. The frontend treats a missing key as `false`.

`POST admin-ajax.php`, `action=pixelflow_save_settings`: request and response shapes unchanged;
`general_options` gains the key `enabled_decided` (0/1) in both.

## Data Model & Storage (scope: backend)

- `pixelflow_general_options['enabled_decided']`: 0/1, default 0. Added to the sanitizer's
  checkbox handling with the "kept at 1 once stored" rule.
- `pixelflow_db_version`: string, the plugin version whose upgrade steps have run. Deleted on
  uninstall by the existing lines in `uninstall.php`.

## Frontend Components (scope: frontend)

- `features/settings/types/settings.types.ts`: `PixelFlowGeneralOptions` gains
  `enabled_decided: number`; `defaultGeneralOptions` in `useSettings.ts` sets it to 0.
- `adapters/wordpress-adapter.ts`: `saveParams()` returns `Promise<{ activated: boolean }>`,
  from `data.data?.activated === true`.
- `features/settings/api/index.ts`: `saveScriptCode` returns `{ message, activated }`.
- `features/home/index.tsx`, `generateAndSaveScript`: on `activated`, update the two keys through
  `updateGeneralOption` from `useSettingsContext()`.
- `features/settings/components/ActivatePixelflow.tsx`, `handleToggle`: update and send
  `enabled_decided: 1` with `enabled`.

## Risks / Trade-offs

- [A site upgraded with credentials but without `pixelflow_general_options` gets the option
  created by the 1.3.0 step, and a logged-out owner then sees the settings panel instead of the
  login screen.] → This is how every connected site that ever saved a setting behaves today;
  covered by an admin E2E case.
- [A site whose credentials were wiped before the upgrade is treated as fresh and activates on its
  next connection, even if its owner had it off.] → Agreed in the spec ("A site upgraded without
  stored credentials SHALL be treated as a fresh install").
- [The sanitizer runs twice per save in WordPress.] → Both new rules depend only on the stored
  option and the input, and PHP tests run the sanitizer on its own output.

- [Rollback to 1.2.3 and upgrade again: 1.2.3 drops `enabled_decided` on its next settings save, and
  the 1.3.0 step does not rerun because `pixelflow_db_version` already says 1.3.0. A later
  credentials save that sees no stored credentials would then activate a site the owner had off.]
  → Accepted. The only page action that deletes the credentials, "Regenerate script", stops
  deleting them in `add-not-active-warning`, released together in 1.3.0; what remains is a
  downgrade followed by a manual wipe of the credentials.
- [`ajax_save_script_params()` and `sanitize_general_options()` grew past 50 lines (architecture
  review).] → Left as is to keep the change surgical; extracting helpers is follow-up work.

## Migration Plan

- Deploy: on the first admin request after the update, `maybe_upgrade()` runs the 1.3.0 step and
  stores `pixelflow_db_version = 1.3.0`. No user action.
- Rollback to 1.2.3: the old code ignores `enabled_decided` and `pixelflow_db_version`; the
  sanitizer of 1.2.3 drops `enabled_decided` on the next settings save. `enabled` keeps whatever
  value it had. Upgrading again reruns the 1.3.0 step only if `pixelflow_db_version` was removed.

## Open Questions

