## MODIFIED Requirements

### Requirement: Every screenshot has exactly one caption

The number of `screenshot-N` files SHALL equal the number of entries under the
readme's Screenshots section, numbered 1 to N without gaps, each number having one
file in one format.

#### Scenario: Captions and files match

- **WHEN** the readme lists eleven screenshot captions
- **THEN** the listing-image directory contains `screenshot-1` to `screenshot-11`,
  one file each, and no `screenshot-12`

### Requirement: The display name matches across readme and plugin header

The name in the readme title line and the `Plugin Name` header of the main plugin
file SHALL be identical, so the WordPress.org page and the site's Plugins screen show
the same name.

#### Scenario: Names agree

- **WHEN** the readme title and the plugin header are compared
- **THEN** both read "PixelFlow: Server Side Ad Tracking for WooCommerce"

## ADDED Requirements

### Requirement: Installation steps name only controls the shipped settings page has

Every button, switch and menu item the readme's Installation section tells the owner to use
SHALL exist under that name in the settings page of the version the readme ships with.

#### Scenario: No step names a removed button

- **WHEN** the 1.3.0 readme's Installation section is compared with the 1.3.0 settings page
- **THEN** no step names "Save Changes & Insert Script", and the step after connecting the ad
  platforms says PixelFlow inserts its script and switches itself on, with "Activate
  PixelFlow" as the action when the page reports it is not active
