## REMOVED Requirements

### Requirement: A form event carries hashed identifiers, the form title and nothing else from the form

**Reason**: Replaced in full by "A form event carries hashed identifiers and the form title, with location only from the form": its four scenarios about the `pf_loc` cookie no longer apply, because the plugin no longer reads that cookie.

**Migration**: None; location the visitor entered in the form is still sent.

## ADDED Requirements

### Requirement: A form event carries hashed identifiers and the form title, with location only from the form

A form event SHALL be sent to the existing event endpoint in the same payload shape
WooCommerce events use, carrying the event name, a server-generated event id, the time
of the submission, the website action source and the site URL. Its `additionalData`
SHALL carry the form title as `contentName`, and a value only when the form has a
static value set. Its `customerData` SHALL carry the mapped identifiers — email,
phone, first name, last name, city, state, postcode and country — normalised and
hashed by the same rules WooCommerce events use, together with the visitor identifier,
the public client IP address and the user agent of the submitting request. City (`ct`),
state (`st`), postcode (`zp`) and country (`country`) SHALL come only from the form's own
fields; the plugin SHALL NOT read the `pf_loc` cookie, and a key the form did not provide
SHALL be left out. Its `eventData` SHALL carry the browser and click identifiers and the attribution that the
same helpers read from the submitting request's cookies for WooCommerce events — Meta's
`fbp` and `fbc`, TikTok's `ttp` and `ttclid` — each omitted when its cookie is absent.
No other field from the form SHALL appear in the event.

#### Scenario: Browser and click identifiers come from the request's cookies

- **WHEN** a form is submitted on a request carrying `_fbp`, `_ttp` and
  `_pf_click_ids=ttclid=E_C_P_abc&gclid=other`
- **THEN** the event's `eventData` carries `fbp`, `ttp` and `ttclid` `E_C_P_abc`, and no
  `gclid`

#### Scenario: Contact form submission payload

- **WHEN** a form titled `Contact us` is submitted with an email address, a phone
  number and a message, and its event is `Lead`
- **THEN** the event's name is `Lead`, its `additionalData.contentName` is
  `Contact us`, its `customerData` carries the hashed email and hashed phone, and the
  message text appears nowhere in the payload

#### Scenario: A form without location fields sends no location

- **WHEN** a form with only an email field is submitted on a request whose `pf_loc` cookie
  holds `ct`, `st`, `zp` and `country`
- **THEN** the event's `customerData` carries the hashed email and no `ct`, `st`, `zp` or
  `country`

#### Scenario: A location field of the form is sent

- **WHEN** a form with an email field and a mapped city field is submitted on a request whose
  `pf_loc` cookie holds all four location keys
- **THEN** `ct` is the hashed city the visitor typed, and `st`, `zp` and `country` are absent

#### Scenario: Visitor identity matches WooCommerce events

- **WHEN** a form event is sent for a visitor who carries the plugin's visitor cookie
- **THEN** the event's visitor identifier is the one the same visitor's WooCommerce
  events would carry, derived by the same formula

#### Scenario: Visitor identifier cannot be resolved

- **WHEN** a form is submitted by a visitor carrying no visitor cookie, for instance
  because an ad blocker prevented it from being written
- **THEN** the event is still sent, the visitor identifier is omitted rather than
  substituted, and the hashed identifiers are present

#### Scenario: Credentials are missing

- **WHEN** a form submission would be sent on a site whose site identifier or API key
  is empty
- **THEN** nothing is sent
