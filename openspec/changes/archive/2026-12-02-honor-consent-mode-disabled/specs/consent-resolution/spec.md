## ADDED Requirements

### Requirement: A Site with Consent mode disabled sends server events without consent gating

The plugin SHALL treat the Site's Consent mode as disabled when the PixelFlow site configuration
reports `honorConsent` false, or when the consent-state cookie (live, or persisted on the order)
carries state `not-required` with source `consent_mode_disabled` and the site configuration does
not report `honorConsent` true. A known `honorConsent` true SHALL outrank such a cookie: the
cookie then supplies no decision, and the visitor's other consent signals apply as before. While it is disabled,
neither a hold nor a denied decision (from a banner cookie, the WP Consent API, Google consent
mode or GPC) SHALL stop a WooCommerce or form server event: the event is sent, and an event held
earlier is sent once with its original event time instead of being dropped. Each such event
SHALL carry the consent block state `not-required`, source `consent_mode_disabled`. The
automated-traffic checks and excluded roles SHALL still apply. A Site with Consent mode enabled
SHALL behave as before.

#### Scenario: Purchase from the payment webhook after the buyer declined

- **WHEN** the order persisted a denied decision, the Purchase is sent from a payment-gateway
  callback, and the site configuration reports `honorConsent` false
- **THEN** the Purchase is POSTed with the `not-required` consent block and no blocked row is
  sent

#### Scenario: Purchase for an order checked out with Consent mode disabled

- **WHEN** the order persisted a `not-required` consent cookie and the Purchase is sent from a
  background request
- **THEN** the Purchase is POSTed

#### Scenario: Storefront event after a banner decline

- **WHEN** a visitor whose consent cookie is denied adds to cart or starts checkout on a Site
  with Consent mode disabled
- **THEN** the event is POSTed and no blocked row is sent

#### Scenario: Held events once Consent mode is disabled

- **WHEN** WooCommerce events or a form submission were held on an unanswered banner, and the
  visitor's next request finds Consent mode disabled
- **THEN** each held event is sent once with its original event time, and no blocked report is
  sent

#### Scenario: Consent management platform refusal

- **WHEN** the WP Consent API reports no marketing consent on a Site with Consent mode disabled
- **THEN** the event is POSTed

#### Scenario: Automated traffic is still filtered

- **WHEN** a bot user agent triggers an event on a Site with Consent mode disabled
- **THEN** the event is not POSTed and the blocked row reason is `bot`

#### Scenario: Consent mode enabled

- **WHEN** the site configuration reports `honorConsent` true and the visitor declined
- **THEN** the event is not POSTed and a `denied` blocked row is sent, as before

#### Scenario: Stale not-required cookie after Consent mode is enabled again

- **WHEN** a visitor still carries a `not-required` / `consent_mode_disabled` consent cookie, the
  site configuration reports `honorConsent` true, and the visitor's WP Consent API answer is a
  refusal
- **THEN** the event is not POSTed and a `denied` blocked row is sent, as before

#### Scenario: not-required claimed under a banner's name

- **WHEN** a consent-state cookie carries state `not-required` with any source other than
  `consent_mode_disabled`
- **THEN** the cookie is rejected as untrustworthy and supplies no decision

### Requirement: The plugin learns the Site's Consent mode from PixelFlow

The plugin SHALL read `honorConsent` from the PixelFlow site configuration with the site's API
key and keep the answer for at most 5 minutes, so that turning Consent mode on or off in the
dashboard reaches server events within that time. When no unexpired answer is available and the
configuration cannot be read (a network error, a timeout, a non-success response, a missing
field), the plugin SHALL honour consent as before; a `not-required` consent cookie still
applies. A site without stored credentials SHALL make no request.

#### Scenario: The switch is turned off in the dashboard

- **WHEN** Consent mode is disabled for the Site and the kept answer is older than 5 minutes
- **THEN** the next event that consent would block is sent

#### Scenario: PixelFlow cannot be reached

- **WHEN** the configuration request fails and no unexpired answer is kept
- **THEN** an event that consent blocks is not POSTed, as before

#### Scenario: Unconfigured site

- **WHEN** the site has no stored site id or API key
- **THEN** no configuration request is made
