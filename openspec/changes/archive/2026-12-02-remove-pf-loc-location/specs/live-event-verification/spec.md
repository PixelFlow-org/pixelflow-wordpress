## REMOVED Requirements

### Requirement: User location data is populated

**Reason**: Replaced in full by "A signed-in customer's stored address is sent as location": its scenarios about the `pf_loc` cookie no longer apply, because the plugin no longer reads that cookie.

**Migration**: None; the signed-in customer's stored address is still sent.

## ADDED Requirements

### Requirement: A signed-in customer's stored address is sent as location

Events SHALL carry the location the shopper entered — city, state, postcode and country.
For a signed-in customer it is the address stored on the account, sent whether or not the
browser carries a `pf_loc` cookie, which the plugin does not read. An anonymous visitor's
location is resolved by PixelFlow from the IP address and is not part of the plugin's
payload. In the logged payload these fields are the `ct`, `st`, `zp` and `country` keys of
`eventData.customerData`, and a signed-in customer's values are hashed.

#### Scenario: A signed-in customer's own address is sent

- **WHEN** a signed-in customer with a filled billing address and no `pf_loc` cookie adds a
  product to the cart
- **THEN** the record's `customerData` carries the account's city, postcode and country,
  hashed
