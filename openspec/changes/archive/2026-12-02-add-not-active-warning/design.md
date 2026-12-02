## Context

See `proposal.md` for the motivation. This change builds on `add-auto-activation`: the key
`enabled_decided` in `pixelflow_general_options`, the `activated` field of the credentials-save
response, and the toggle sending `enabled_decided: 1`. Current state of the page:

- `features/home/index.tsx` renders the header, then `<ActivatePixelflow>` (the toggle row with the
  "Save Changes & Insert Script" button, shown to a logged-in owner), then the tabs. Errors appear
  above the toggle row through the shared `Notification` component
  (`shared/components/Notification/Notification.tsx`, types `success | error | info | warning`).
- The automatic credentials save (`generateAndSaveScript` effect) returns early, leaving no trace,
  while the site id, the pixels or the site are missing, and when there is no API key. It reruns
  whenever its dependencies change.
- `onRegenerateScript` calls `removeScriptCode()` first, then checks the API key, the site and the
  pixels, then saves. A press without a pixel leaves the credentials deleted.
- The button label in `ActivatePixelflow.tsx` depends on `scriptCode`, which PHP never sends, so it
  always reads "Insert".
- `WordpressAdapter` implements `PlatformAdapter` from `@pixelflow-org/plugin-core`, whose
  interface requires `removeScript()`.
- `logoutHandler` says "Disable PixelFlow integration before logout" but only calls
  `saveSettings()`.

## Goals / Non-Goals

**Goals:**

- Show the not-active warning exactly as `activation-status/The settings page says when the site is
  not sending` requires, without a flash on a site that activates itself.
- Make "Regenerate script" a secondary action that never deletes the credentials
  (`activation-status/Regenerate script is a secondary action that cannot silence the site`).
- Correct the logout comment.

**Non-Goals:**

- Any PHP change; the wp-admin notice (`display_unconfigured_notice()`) stays off.
- Changing what logout does.

## Stack

| Scope | Stack token | Where |
|---|---|---|
| frontend | react-spa | `app/source/src/` |

## Decisions

- **"The first automatic attempt has ended" is a page state, `firstAutoSaveEnded`, in
  `features/home/index.tsx`.** It turns true once, and stays true for the page load, when the
  attempt stored the credentials (after the `activated` copy of `add-auto-activation`, in the same
  handler, so the toggle is already on when the flag flips), when it failed, when it stopped for a
  missing API key, or when the site was not found in the owner's account. The early returns while
  data is still loading do not set it. Rejected: deriving it from `isGeneratingScript`, which is
  false both before the first attempt and after it.
- **The warning lives in `ActivatePixelflow.tsx`, above the toggle row, built on the shared
  `Notification` with type `warning`**, its message holding the text and the "Activate PixelFlow"
  button. Home passes one prop, `showNotActiveWarning` (owner logged in, at least one pixel,
  `firstAutoSaveEnded`); the component adds `generalOptions.enabled === 0`. Rejected: a new banner
  component, which duplicates `Notification`; computing the whole condition in Home, which would
  need the settings copy there as well.
- **The warning's button calls the toggle's own handler, `handleToggle(true)`**, which stores
  `enabled = 1` and `enabled_decided = 1`; the warning disappears when the copy updates.
- **"Regenerate script" no longer deletes the credentials.** The `removeScriptCode()` call is
  dropped: `ajax_save_script_params()` overwrites `pixelflow_script_params` with `update_option()`,
  so deleting first adds nothing. Every prerequisite is checked before the save, so a failed press
  sends no request that touches the credentials. The `removeScriptCode` mutation and its hook export
  lose their only caller and are removed. `WordpressAdapter.removeScript()` and the PHP handler stay:
  the `PlatformAdapter` interface requires the method. Rejected: moving the delete after the checks,
  which keeps a pointless request and a moment with no credentials stored.
- **The button reads "Regenerate script" and "Regenerating…" while it runs, styled
  `variant="neutral" mode="stroke"`** (the UI kit's secondary look). `isScriptInserted` and the
  component's use of `scriptCode` go; `scriptCode` stays in the settings context, which
  `SettingsPage.tsx` still reads.
- **The logout comment says what the code does**: it saves the current settings before logging out
  and does not change "Activate PixelFlow".

## Frontend Components (scope: frontend)

- `features/home/index.tsx`: `firstAutoSaveEnded` state and the four places that set it;
  `showNotActiveWarning` passed to `<ActivatePixelflow>`; `onRegenerateScript` without
  `removeScriptCode`; the logout comment.
- `features/settings/components/ActivatePixelflow.tsx`: prop `showNotActiveWarning: boolean`; the
  warning with its button; the fixed label and secondary style of "Regenerate script".
- `features/settings/api/index.ts`: remove `removeScriptCode` and `useRemoveScriptCodeMutation`.

Warning text, verbatim from the spec: "PixelFlow is not active — your site is not sending any
events", button "Activate PixelFlow".

## Risks / Trade-offs

- [Testing `firstAutoSaveEnded` and `onRegenerateScript` means rendering `Home` with its data hooks
  mocked.] → The mocks live in the test file; the assertions go through the rendered page, not the
  hooks.
- [An account without an API key (`/user/hashed-api-key` answers an empty key; it is the server's
  answer, not a loading state, so it does not cause a flash) gets the warning, and its button turns
  tracking on while no credentials are stored, so the warning goes while nothing is sent.] →
  Accepted: the spec ties the warning to the toggle; "Regenerate script" still reports "API key is
  missing. Please contact support."

## Open Questions

