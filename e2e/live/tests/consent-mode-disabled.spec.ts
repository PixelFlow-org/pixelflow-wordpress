/**
 * A declined shopper on a Site whose Consent mode is switched off in the PixelFlow dashboard:
 * the banner decision no longer gates server events. They are sent, and each carries the consent
 * block `not-required` / `consent_mode_disabled` instead of a blocked row.
 *
 * Opt-in only. It needs the Site's Consent mode to be OFF for the whole run, which the suite
 * cannot set itself, so the regular matrix skips it. Run it alone with PF_CONSENT_MODE_DISABLED=1
 * (see e2e/live/README.md), then switch Consent mode back on.
 *
 * The plugin keeps the dashboard answer for up to five minutes, so wait that long after the
 * switch before running if the plugin asked for it recently. The assertions hold whether the
 * visitor's `not-required` cookie (written by the tracking script) or the plugin's own
 * lookup of the Site configuration lets the event through; the cookie is only recorded.
 */
import { test, expect, withAdminPage } from '../fixtures';
import { CUSTOMER, PRODUCTS, URLS } from '../site';
import { applySettings, TRACK_EVERYTHING } from '../presets';
import {
  blockedRecords,
  readEventRecords,
  sentRecords,
  truncateDebugLog,
  waitForEvent,
  type EventRecord,
} from '../helpers/debug-log';
import { wpEval } from '../helpers/ssh';
import { createPendingOrder,hasScheduledReport, readOrderMeta } from '../helpers/order-meta';

test.skip(
  process.env.PF_CONSENT_MODE_DISABLED !== '1',
  'Needs Consent mode switched off for the Site in the PixelFlow dashboard; set PF_CONSENT_MODE_DISABLED=1 to run.'
);

test.use({ consent: 'declined' });

test.beforeAll(async ({ browser }) => {
  await withAdminPage(browser, (page) => applySettings(page, TRACK_EVERYTHING));
});

/** The consent block the plugin stamped on a sent event. */
function consentBlock(record: EventRecord): { state?: string; source?: string } | undefined {
  return (record.payload?.eventData as { consent?: { state?: string; source?: string } } | undefined)
    ?.consent;
}

function expectNotRequired(record: EventRecord, label: string): void {
  const block = consentBlock(record);
  expect(block?.state, `${label}: consent block state`).toBe('not-required');
  expect(block?.source, `${label}: consent block source`).toBe('consent_mode_disabled');
}

async function moveOrderInAdmin(
  browser: import('@playwright/test').Browser,
  orderId: number,
  status: string
): Promise<void> {
  await withAdminPage(browser, async (page) => {
    await page.goto(URLS.adminOrder(orderId), { waitUntil: 'domcontentloaded' });
    await page.selectOption('#order_status', `wc-${status}`);
    await page.locator('button.save_order').first().click();
    await page.waitForLoadState('domcontentloaded');
  });
}

test.describe('Events from a declined shopper with Consent mode disabled', () => {
  test('AddToCart is sent with the not-required consent block and no blocked row', async ({
    shop,
  }) => {
    await shop.open();
    await shop.addToCart(PRODUCTS.tshirt);

    const records = await waitForEvent('AddToCart', 1, { timeoutMs: 30_000 });
    const sent = sentRecords(records, 'AddToCart');
    expect(sent).toHaveLength(1);
    expectNotRequired(sent[0], 'AddToCart');
    expect(blockedRecords(records), 'a blocked row was sent although Consent mode is off').toHaveLength(0);
  });

  test('InitiateCheckout is sent with the not-required consent block and no blocked row', async ({
    shop,
    cart,
  }) => {
    await shop.open();
    await shop.addToCart(PRODUCTS.tshirt);
    await cart.open();
    await cart.proceedToCheckout();

    const records = await waitForEvent('InitiateCheckout', 1, { timeoutMs: 30_000 });
    const sent = sentRecords(records, 'InitiateCheckout');
    expect(sent).toHaveLength(1);
    expectNotRequired(sent[0], 'InitiateCheckout');
    expect(blockedRecords(records), 'a blocked row was sent although Consent mode is off').toHaveLength(0);
  });

  test('a placed order sends exactly one Purchase and defers no blocked report', async ({
    page,
    shop,
    cart,
    checkout,
  }) => {
    await shop.open();
    await shop.addToCart(PRODUCTS.tshirt);
    await cart.open();
    await cart.proceedToCheckout();
    await checkout.completeOrder();
    const orderId = checkout.orderId();

    const first = await waitForEvent('Purchase', 1, { timeoutMs: 30_000 });
    // Give a duplicate or a late blocked row time to appear before counting.
    await page.waitForTimeout(6_000);
    const records = readEventRecords();
    void first;

    const sent = sentRecords(records, 'Purchase');
    expect(sent, 'exactly one Purchase must be sent').toHaveLength(1);
    expectNotRequired(sent[0], 'Purchase');
    expect(blockedRecords(records), 'a blocked row was sent although Consent mode is off').toHaveLength(0);

    const meta = readOrderMeta(orderId);
    expect(meta.sent, 'the order does not record a delivered purchase').toBe(true);
    expect(meta.blocked, 'a blocked-report marker was left on the order').toBeNull();
    expect(meta.blockedReported).toBe(false);
    expect(hasScheduledReport(orderId), 'a deferred blocked report was scheduled').toBe(false);
  });

  test('a Purchase sent from a background request carries the not-required block', async ({
    page,
    browser,
  }) => {
    // An order created over wp-cli and left pending sends no Purchase; the status change made in
    // wp-admin is a separate HTTP request with no storefront cookies, which is the shape of a
    // payment-gateway callback. The order carries the denied decision checkout would have
    // persisted (the same snapshot meta and cookie format), so only the Site's Consent mode can
    // let the Purchase through; without a snapshot it would be sent unbypassed and carry no block.
    const orderId = createPendingOrder(CUSTOMER.username, PRODUCTS.tshirt.id);
    const persisted = wpEval(`
      $order = wc_get_order(${orderId});
      if (!$order) { echo "no order"; return; }
      $cookie = base64_encode(wp_json_encode(["s" => "denied", "t" => time(), "src" => "cookieyes", "v" => 1]));
      $order->update_meta_data("_pf_cookie__pf_consent", $cookie);
      $order->save();
      echo "ok";
    `).trim();
    expect(persisted, 'could not persist a denied consent snapshot on the order').toBe('ok');
    truncateDebugLog();

    await moveOrderInAdmin(browser, orderId, 'processing');

    await waitForEvent('Purchase', 1, { timeoutMs: 30_000 });
    await page.waitForTimeout(6_000);
    const records = readEventRecords();

    const sent = sentRecords(records, 'Purchase');
    expect(sent, 'exactly one Purchase must be sent').toHaveLength(1);
    expectNotRequired(sent[0], 'Purchase from a background request');
    expect(blockedRecords(records), 'a blocked row was sent although Consent mode is off').toHaveLength(0);
    expect(readOrderMeta(orderId).sent).toBe(true);
  });
});

test.describe('What the tracking script leaves behind', () => {
  test('records the _pf_consent cookie after a page view (informational)', async ({
    page,
    consentBanner,
  }) => {
    await page.goto(URLS.fixtureListing, { waitUntil: 'domcontentloaded' });
    // The script writes its cookies asynchronously; give it time to rewrite them.
    await page.waitForTimeout(5_000);

    const cookies = await consentBanner.pixelflowCookies();
    const decode = (raw: string | null): string => {
      if (raw === null) return '(absent)';
      let value = raw;
      try {
        value = decodeURIComponent(raw);
      } catch {
        // not URI-encoded
      }
      // The tracking script writes _pf_consent as base64 JSON.
      try {
        const decoded = Buffer.from(value, 'base64').toString('utf8');
        if (decoded.startsWith('{')) return decoded;
      } catch {
        // not base64
      }
      return value;
    };

    const state = decode(cookies.consent);
    const source = decode(cookies.source);
    const notRequiredCookie = state.includes('not-required') && source.includes('consent_mode_disabled');

    test.info().annotations.push(
      { type: '_pf_consent', description: state },
      { type: '_pf_consent_source', description: source },
      {
        type: 'not-required cookie deployed',
        description: notRequiredCookie
          ? 'yes: the tracking script writes the not-required cookie'
          : 'no: events pass through the plugin lookup of the Site configuration',
      }
    );
    // Informational: the cookie decides nothing the scenarios above do not already assert.
    expect(true).toBe(true);
  });
});
