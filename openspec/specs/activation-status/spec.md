# activation-status Specification

## Purpose
Tells the site owner plainly, on the PixelFlow settings page, when the site is not sending events
and how to fix it, and keeps the manual script action from silently stopping tracking.
## Requirements
### Requirement: The settings page says when the site is not sending

The settings page SHALL show the warning "PixelFlow is not active — your site is not sending any
events" with an "Activate PixelFlow" button exactly when the owner is connected, the site has at
least one pixel, "Activate PixelFlow" is off, and the page's first automatic attempt to store the
tracking credentials has ended. That attempt has ended when it stored them, when it failed, or
when it was skipped for a missing prerequisite. The button SHALL turn "Activate PixelFlow" on as
the owner's decision, after which the warning SHALL disappear without a reload.

#### Scenario: Stuck site
- **WHEN** a connected owner whose site has a pixel opens the settings page with "Activate
  PixelFlow" off
- **THEN** the warning and its button are shown; pressing the button turns "Activate PixelFlow"
  on, the warning disappears, and the tracking script is printed on storefront pages

#### Scenario: Not connected
- **WHEN** the settings page is opened before the owner connects a PixelFlow account
- **THEN** the warning is not shown

#### Scenario: No pixel yet
- **WHEN** a connected owner whose site has no pixel opens the settings page
- **THEN** the warning is not shown

#### Scenario: Active site
- **WHEN** a connected owner whose site has a pixel opens the settings page with "Activate
  PixelFlow" on
- **THEN** the warning is not shown

#### Scenario: New site while it activates itself
- **WHEN** a fresh install with a pixel opens the settings page and the first automatic attempt
  turns "Activate PixelFlow" on
- **THEN** the warning is not shown at any moment of that page load

#### Scenario: Automatic attempt fails
- **WHEN** a connected owner whose site has a pixel and "Activate PixelFlow" off opens the
  settings page, and the first automatic attempt fails or is skipped
- **THEN** the warning is shown once the attempt has ended

### Requirement: Regenerate script is a secondary action that cannot silence the site

The settings page SHALL offer a secondary "Regenerate script" button to a connected owner, in
place of "Save Changes & Insert Script". Its label SHALL NOT change with the script's state. It
SHALL store the site's tracking credentials again. When a prerequisite is missing (no pixel, no
API key, site not found), it SHALL show the reason and SHALL leave the stored credentials
unchanged.

#### Scenario: Regenerate with a pixel
- **WHEN** a connected owner whose site has a pixel presses "Regenerate script"
- **THEN** the credentials are stored again and a success notification is shown

#### Scenario: Regenerate without a pixel
- **WHEN** a connected owner whose site has stored credentials and no pixel presses "Regenerate
  script"
- **THEN** the page asks to add at least one pixel first, the stored credentials are unchanged,
  and a tracking script that was printed before is still printed

