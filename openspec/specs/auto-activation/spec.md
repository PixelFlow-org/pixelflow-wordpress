# auto-activation Specification

## Purpose
Makes a newly connected site start sending events without a hidden manual step, while never
overriding a decision the site owner made about "Activate PixelFlow".
## Requirements
### Requirement: PixelFlow activates itself once on first connection

The plugin SHALL turn "Activate PixelFlow" on by itself when it stores the site's tracking
credentials (site identifier and API key) at a moment when none were stored, provided the
activation has never been decided. Turning it on this way SHALL count as the decision. Once the
activation is decided, by this automatic step or by the owner, only the owner SHALL change it;
storing the credentials again SHALL NOT change it.

#### Scenario: First connection with a pixel
- **WHEN** a fresh install is connected, the site has a pixel, and the plugin stores the
  credentials for the first time
- **THEN** "Activate PixelFlow" is on, the tracking script is printed on storefront pages, and
  the settings page shows the toggle on without a reload

#### Scenario: Owner turned it off
- **WHEN** the owner has turned "Activate PixelFlow" off and then presses "Regenerate script"
- **THEN** "Activate PixelFlow" stays off and no tracking script is printed

#### Scenario: Owner turned it on before the first pixel
- **WHEN** the owner turned "Activate PixelFlow" on before the site had a pixel, and the
  credentials are later stored for the first time
- **THEN** "Activate PixelFlow" is on, as the owner left it

#### Scenario: A later settings save does not undo it
- **WHEN** the automatic step has turned "Activate PixelFlow" on and the owner then saves another
  setting on the same page without reloading
- **THEN** "Activate PixelFlow" is still on after that save

### Requirement: An upgrade does not activate an existing site

When a site that already has tracking credentials stored is upgraded to this version, the plugin
SHALL keep its current "Activate PixelFlow" value and SHALL record it as decided. A site upgraded
without stored credentials SHALL be treated as a fresh install.

#### Scenario: Existing site left off
- **WHEN** a site with stored credentials and "Activate PixelFlow" off is upgraded, and the owner
  then presses "Regenerate script"
- **THEN** "Activate PixelFlow" stays off and no tracking script is printed

#### Scenario: Existing site left on
- **WHEN** a site with stored credentials and "Activate PixelFlow" on is upgraded
- **THEN** "Activate PixelFlow" stays on and tracking continues unchanged

#### Scenario: Upgrade of a never-connected site
- **WHEN** a site without stored credentials is upgraded, and is later connected with a pixel
- **THEN** "Activate PixelFlow" turns on by itself as for a fresh install

