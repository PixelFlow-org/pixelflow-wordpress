# plugin-triggers-report Specification

## Purpose
The plugin tells PixelFlow which WooCommerce events and forms it tracks, so the dashboard lists them and warns before a merchant adds a duplicate trigger.
## Requirements
### Requirement: The report states what the plugin sends right now

The plugin SHALL build a full report of what it sends: the WooCommerce events it sends and every form of a supported form plugin it would track at submit time, each form with its form plugin, title and the event configured or suggested for it. The report SHALL NOT include a form a site sends through the `pixelflow_track_form` action, nor what site code changes or suppresses through the form event filters: neither is known before a submission. The report SHALL be empty when the plugin's main toggle is off. It SHALL carry at most 100 forms, and a title SHALL be cut at 120 characters.

#### Scenario: Main toggle off
- **GIVEN** the main toggle is off and WooCommerce and form tracking are on
- **WHEN** the report is built
- **THEN** it lists no WooCommerce event and no form

#### Scenario: WooCommerce tracking on and WooCommerce active
- **WHEN** WooCommerce tracking is on and WooCommerce is active
- **THEN** the report lists AddToCart, InitiateCheckout and Purchase

#### Scenario: WooCommerce tracking off or WooCommerce inactive
- **WHEN** WooCommerce tracking is off, or WooCommerce is not active
- **THEN** the report lists no WooCommerce event

#### Scenario: An event disabled individually
- **WHEN** one of AddToCart, InitiateCheckout or Purchase is disabled in the plugin
- **THEN** the report lists the other two only

#### Scenario: A form tracked automatically
- **GIVEN** form tracking is on and a form has email and phone fields and no setting of its own
- **WHEN** the report is built
- **THEN** it lists the form with the event the plugin would send for it

#### Scenario: A form enabled by hand
- **WHEN** the merchant enabled a form the plugin would not track on its own and chose its event
- **THEN** the report lists the form with that event

#### Scenario: A form switched off
- **WHEN** the merchant switched a form off
- **THEN** the report does not list it

#### Scenario: A form whose plugin is inactive or which no longer exists
- **WHEN** a configured form's form plugin is inactive, or the form plugin no longer lists the form
- **THEN** the report does not list it

#### Scenario: Form tracking off
- **WHEN** form tracking is off
- **THEN** the report lists no form

#### Scenario: Many forms and long titles
- **WHEN** more than 100 forms are tracked, or a title is longer than 120 characters
- **THEN** the report carries the first 100 forms, each title cut at 120 characters

### Requirement: The report is sent when what the plugin sends may have changed

The plugin SHALL send the report to the connected Site after each PixelFlow save (general settings, form settings, the connection), and once after a plugin update and after an activation. It SHALL send an empty report on deactivation, and to the old Site before the credentials are removed or point at another Site. Without credentials it SHALL send nothing.

#### Scenario: A settings save
- **WHEN** the general settings, the form settings or the connection are saved
- **THEN** the new report is sent to the connected Site

#### Scenario: No credentials
- **WHEN** the site has no Site id or API key
- **THEN** nothing is sent

#### Scenario: After an update on a storefront request
- **GIVEN** the plugin was updated
- **WHEN** the first request after it is a storefront request
- **THEN** the report is owed and one background send is scheduled, and once that send is confirmed later requests do not send it again

#### Scenario: After an update on a WP admin request
- **GIVEN** the plugin was updated
- **WHEN** the first request after it is a WP admin request of a user who manages the plugin
- **THEN** that request sends the report once, whether or not PixelFlow confirms it

#### Scenario: Activated again
- **GIVEN** the plugin was deactivated
- **WHEN** it is activated and the next WP admin request of a user who manages the plugin runs
- **THEN** the full report is sent to the connected Site

#### Scenario: Deactivation
- **WHEN** the plugin is deactivated
- **THEN** an empty report is sent to the connected Site

#### Scenario: The connection points at another Site
- **WHEN** the credentials are saved for another Site, or removed
- **THEN** an empty report is sent to the old Site before the credentials change

#### Scenario: The same Site saved again
- **WHEN** the credentials are saved for the same Site
- **THEN** no empty report is sent

### Requirement: A failed send is sent again, and the storefront never waits

A send SHALL wait for PixelFlow's answer for at most 3 seconds. A visitor's request SHALL neither build nor send a report: after an update the report is owed, and a scheduled background run or the next WP admin request of a user who manages the plugin sends it, whichever comes first. A send that PixelFlow did not confirm SHALL be sent again on the next WP admin request of a user who manages the plugin, unless the wait after a failed resend is still running, empty reports to old Sites first, and a confirmed send SHALL NOT be repeated. An empty report not confirmed on deactivation is the exception: the plugin no longer runs, so it SHALL NOT be sent again.

#### Scenario: A failed save send
- **GIVEN** PixelFlow answered a save send with an error
- **WHEN** the next WP admin request runs
- **THEN** the report is sent again, and once confirmed the following requests send nothing

#### Scenario: A failed empty report to an old Site
- **GIVEN** the empty report to an old Site failed
- **WHEN** the next WP admin request runs
- **THEN** the old Site gets its empty report, then the connected Site its report

#### Scenario: The storefront does not wait
- **WHEN** a storefront request finds the report owed after an update
- **THEN** the request builds and sends nothing, and the scheduled background run sends the report and waits for the answer

#### Scenario: A visitor's admin-ajax request
- **WHEN** a visitor's admin-ajax request runs while a send is unconfirmed
- **THEN** nothing is sent

### Requirement: A send that keeps failing does not slow WP admin

When a WP admin request sends again what is unconfirmed and a send stays unconfirmed, the plugin SHALL wait five minutes before it sends again. A report that cannot be built because a form plugin fails SHALL count as unconfirmed and SHALL NOT break the request that builds it. An empty report that an old Site answers with 401, 403 or 404 SHALL NOT be sent again. An empty report still unconfirmed for a Site SHALL be dropped when that Site is the connected Site, which gets its report.

#### Scenario: A retry that fails
- **GIVEN** a send is unconfirmed and the WP admin request that sent it again got no confirmation
- **WHEN** further WP admin requests run within five minutes
- **THEN** nothing is sent, and the first WP admin request after five minutes sends it again

#### Scenario: A form plugin that fails
- **GIVEN** a form plugin throws an error when its forms are listed
- **WHEN** a general settings or connection save, a background run or a WP admin request builds the report
- **THEN** the request completes, nothing is sent, and the report stays owed

#### Scenario: An old Site that is gone
- **WHEN** an old Site answers its empty report with 401, 403 or 404
- **THEN** the empty report is not sent again

#### Scenario: An old Site connected again
- **GIVEN** an empty report to a Site is unconfirmed
- **WHEN** that Site is connected again
- **THEN** the Site gets its report, and the empty report is not sent

