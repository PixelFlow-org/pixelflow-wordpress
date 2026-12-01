/**
 * Location on events.
 *
 * A signed-in customer's own stored address is sent, whether or not the browser
 * carries a pf_loc cookie, which the plugin does not read; its values are hashed.
 * An anonymous visitor's location is resolved by PixelFlow from the IP address and
 * is not part of the plugin's payload. In the logged payload these are the
 * ct/st/zp/country keys of customerData.
 */
import { createHash } from 'node:crypto';
import { test, expect, withAdminPage, CUSTOMER_STATE } from '../fixtures';
import { CUSTOMER, PRODUCTS, URLS } from '../site';
import { applySettings, TRACK_EVERYTHING } from '../presets';
import { customerData, recordsNamed, waitForEvent } from '../helpers/debug-log';

test.beforeAll(async ({ browser }) => {
  await withAdminPage(browser, (page) => applySettings(page, TRACK_EVERYTHING));
});

/** How the plugin hashes a signed-in customer's personal fields. */
function hashed(value: string): string {
  return createHash('sha256').update(value.toLowerCase()).digest('hex');
}

test.describe('Location data — customer', () => {
  test.use({ storageState: CUSTOMER_STATE });

  test('location survives the pf_loc cookie being removed', async ({ page, context, shop }) => {
    await shop.open();
    await context.clearCookies({ name: 'pf_loc' });
    expect((await context.cookies()).some((c) => c.name === 'pf_loc')).toBe(false);

    // A full page load, so the cookie stays absent for the request that carries
    // the event.
    await page.goto(URLS.product(PRODUCTS.tshirt.slug), { waitUntil: 'domcontentloaded' });
    await page.click('form.cart button.single_add_to_cart_button');

    const events = recordsNamed(await waitForEvent('AddToCart'), 'AddToCart');
    const location = customerData(events[0]);

    expect(location.ct, 'city missing without the pf_loc cookie').toBe(
      hashed(CUSTOMER.billing.city)
    );
    expect(location.zp, 'postcode missing without the pf_loc cookie').toBe(
      hashed(CUSTOMER.billing.postcode)
    );
    expect(location.country, 'country missing without the pf_loc cookie').toBe(
      hashed(CUSTOMER.billing.country)
    );
  });
});
