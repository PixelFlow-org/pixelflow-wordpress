# admin-settings-app Specification

## Purpose
TBD - created by archiving change externalize-admin-react. Update Purpose after archive.
## Requirements
### Requirement: The settings app uses the React that WordPress ships

The admin settings app SHALL NOT ship its own copy of `react` or `react-dom`. It SHALL load
React from the `react` and `react-dom` scripts WordPress registers, and it SHALL keep working
as before on that React.

#### Scenario: The packaged admin script carries no React copy

- **WHEN** the plugin package is built
- **THEN** the shipped admin script contains no copy of `react` or `react-dom`
- **AND** Plugin Check reports no `inlined_react_dom` finding

#### Scenario: The settings page renders on WordPress's React

- **WHEN** an administrator opens Settings → PixelFlow Settings
- **THEN** the page loads React from WordPress's `react` and `react-dom` scripts
- **AND** the settings app renders and works as before: sign-in, tabs, the onboarding window
  and activation

### Requirement: The settings page works on the oldest WordPress the plugin supports

The settings page SHALL render and work on every WordPress version from the plugin's declared
minimum, 6.5, upward, including versions that register no `react-jsx-runtime` script.

#### Scenario: WordPress without the JSX runtime script

- **WHEN** the plugin runs on WordPress 6.5, which registers no `react-jsx-runtime` script
- **AND** an administrator opens the settings page
- **THEN** the settings app renders and works as on current WordPress

#### Scenario: The declared minimum is unchanged

- **WHEN** the readme and the plugin header are read
- **THEN** both say `Requires at least: 6.5`

