# tracking-onboarding Specification

## Purpose
Lets the owner of a newly connected site choose WooCommerce and form tracking once, in a short
onboarding window, with a warning about counting the same events twice.
## Requirements
### Requirement: The owner chooses WooCommerce and form tracking in an onboarding window

For a site first connected in this version, the settings page SHALL show an onboarding window
while the site has at least one pixel and "Activate PixelFlow" is on; while "Activate PixelFlow"
is off the window SHALL wait, and SHALL appear without a reload once it is turned on. The window
SHALL hold a WooCommerce step only while WooCommerce is active, and a forms step only while a
supported form plugin is active, naming the active ones, in that order; with neither, no window
SHALL appear. Each step SHALL offer "Enable", which turns that tracking on, and "Skip", which
leaves it off; either answer SHALL be saved immediately, and an answered step SHALL NOT be shown
again on that site. A step whose tracking is already on SHALL count as answered and SHALL NOT be
shown. Closing the window without answering SHALL leave every setting unchanged and
SHALL show the unanswered steps again on the next visit to the settings page. The WooCommerce step
SHALL warn that events already sent by PixelFlow URL triggers, such as one on the order-received
page, are counted twice and should be removed; the forms step SHALL warn the same about PixelFlow
selector or thank-you-page triggers for those forms. WooCommerce and form tracking SHALL stay off
until enabled, and SHALL remain changeable on their settings tabs. Sites that had tracking
credentials stored before this version SHALL NOT be shown the window.

#### Scenario: New site with WooCommerce and a form plugin
- **WHEN** a newly connected site with WooCommerce and a supported form plugin active has a pixel
  and "Activate PixelFlow" on, and the owner opens the settings page
- **THEN** the window shows the WooCommerce step and then the forms step, each with its
  duplicate-tracking warning

#### Scenario: Owner enables WooCommerce and closes on the forms step
- **WHEN** the owner presses "Enable" on the WooCommerce step and closes the window on the forms
  step
- **THEN** WooCommerce tracking is on, form tracking is off, and on the next visit the window
  shows only the forms step

#### Scenario: Owner skips both steps
- **WHEN** the owner presses "Skip" on both steps
- **THEN** WooCommerce and form tracking are both off, and the window does not appear on the next
  visit

#### Scenario: PixelFlow is off
- **WHEN** a newly connected site has a pixel and "Activate PixelFlow" is off
- **THEN** the window is not shown; once the owner turns "Activate PixelFlow" on, it is shown on
  the same page without a reload

#### Scenario: Only WooCommerce applies
- **WHEN** a newly connected site has WooCommerce active, and either no supported form plugin
  active or form tracking already on
- **THEN** the window shows only the WooCommerce step

#### Scenario: Nothing applies
- **WHEN** a newly connected site has neither WooCommerce nor a supported form plugin active
- **THEN** no window is shown

#### Scenario: Never alongside the setup window
- **WHEN** a connected site has no pixel yet and the Start Setup window is shown
- **THEN** the onboarding window is not shown

#### Scenario: Existing site after upgrade
- **WHEN** a site that had tracking credentials stored before this version is upgraded and the
  owner opens the settings page
- **THEN** no onboarding window is shown and WooCommerce and form tracking keep their values

