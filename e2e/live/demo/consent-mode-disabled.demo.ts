/**
 * Demo video: with Consent mode switched off for the Site in the PixelFlow dashboard, a shopper
 * who declined the cookie banner still produces server events, including a Purchase confirmed
 * later without their browser.
 *
 * Needs the same state as tests/consent-mode-disabled.spec.ts: Consent mode OFF for the Site.
 * Run with PF_DEMO=1 through scripts/demo.sh, which stitches the clips into one mp4.
 */
import { writeFileSync } from 'node:fs';
import path from 'node:path';
import { test as base, expect, ADMIN_STATE } from '../fixtures';
import { ARTIFACTS_DIR } from '../playwright.config';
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
import { createPendingOrder } from '../helpers/order-meta';
import { wpEval } from '../helpers/ssh';
import { caption, clearOverlay, hideAdminNoise, highlight, INTRO_MS, logCard, titleCard, type LogRow } from '../../demo/overlay';


// The banner stays up so the video shows the shopper declining it. The suite's `undecided`
// baseline waits for the hold cookie, which the tracking script clears while Consent mode is
// off, so this demo replaces that baseline with a clean slate only.
const test = base.extend<{ consentBaseline: void }>({
  consentBaseline: [
    async ({ cleanSlate }, use) => {
      void cleanSlate;
      await use();
    },
    { auto: true },
  ],
});

test.skip(process.env.PF_DEMO !== '1', 'Demo recording; run through scripts/demo.sh with PF_DEMO=1.');

// Settings are applied before the recorded page exists, so the video does not open on a blank page.
test.beforeAll(async ({ browser }) => {
  const context = await browser.newContext({ storageState: ADMIN_STATE, ignoreHTTPSErrors: true });
  await applySettings(await context.newPage(), TRACK_EVERYTHING);
  await context.close();
});

const VIDEO_SIZE = { width: 1280, height: 900 };

function consentOf(record: EventRecord | undefined): string {
  const consent = record?.payload?.eventData?.consent as { state?: string; source?: string } | undefined;
  return consent ? `${consent.state ?? '?'} / ${consent.source ?? '?'}` : '(none)';
}

function rowFor(records: EventRecord[], name: string): LogRow {
  const sent = sentRecords(records, name);
  const blocked = blockedRecords(records, name);
  return sent.length > 0
    ? { event: name, outcome: 'Sent to PixelFlow', detail: consentOf(sent[0]), changed: true }
    : { event: name, outcome: blocked.length > 0 ? 'Blocked' : 'Not found', detail: '-' };
}

test('Consent mode off: a declined shopper still produces server events', async ({
  page,
  browser,
  shop,
  cart,
  checkout,
  consentBanner,
}) => {
  test.setTimeout(10 * 60_000);
  const clips: string[] = [];

  await titleCard(
    page,
    'PixelFlow for WordPress 1.3.0',
    ['Consent mode off in the dashboard now reaches the plugin\'s server events.'],
    INTRO_MS
  );

  await page.goto(URLS.fixtureListing, { waitUntil: 'domcontentloaded' });
  await consentBanner.waitUntilVisible();
  await caption(page, 'A test store. Consent mode for this site is OFF in the PixelFlow dashboard.');
  await highlight(page, consentBanner.denyButton(), 'Deny');
  await caption(page, 'The visitor declines the cookie banner.');
  await clearOverlay(page);
  await consentBanner.deny();
  truncateDebugLog();

  await highlight(page, shop.addToCartButton(PRODUCTS.tshirt), 'Add to cart');
  await caption(page, 'They add a product to the cart.');
  await clearOverlay(page);
  await shop.addToCart(PRODUCTS.tshirt);

  await cart.open();
  await caption(page, 'They go to checkout and place an order.', 2_500);
  await clearOverlay(page);
  await cart.proceedToCheckout();
  await checkout.completeOrder();
  await caption(page, 'Order placed.', 2_000);
  // The storefront clip ends here (the fixture page's recording becomes video.webm in the test's
  // output dir); waiting for the log is not worth recording.
  clips.push(path.join(test.info().outputDir, 'video.webm'));
  await page.close();

  await waitForEvent('Purchase', 1, { timeoutMs: 60_000 });
  await new Promise((resolve) => setTimeout(resolve, 4_000));
  const storefront = readEventRecords();
  expect(sentRecords(storefront, 'Purchase')).toHaveLength(1);
  const storefrontCardContext = await browser.newContext({
    viewport: VIDEO_SIZE,
    recordVideo: { dir: path.join(test.info().outputDir, 'storefront-card'), size: VIDEO_SIZE },
  });
  const storefrontCard = await storefrontCardContext.newPage();
  await logCard(
    storefrontCard,
    'What the plugin sent for this visitor',
    ['AddToCart', 'InitiateCheckout', 'Purchase'].map((name) => rowFor(storefront, name)),
    'All three events reached PixelFlow, marked "not-required / consent_mode_disabled". ' +
      'Before 1.3.0 each of them was blocked as "denied", because the visitor declined the banner.'
  );
  const storefrontCardVideo = storefrontCard.video()!;
  await storefrontCardContext.close();
  clips.push(await storefrontCardVideo.path());

  // A payment confirmed later arrives without the shopper's browser. The status change below is
  // made from a separate browser session, the same shape of request.
  // Created before the admin session starts recording: the ssh round trips are not worth filming.
  const orderId = createPendingOrder(CUSTOMER.username, PRODUCTS.tshirt.id);
  // The buyer declined the banner at checkout: the order keeps that denial, as in the report.
  const persisted = wpEval(`
    $order = wc_get_order(${orderId});
    if (!$order) { echo "no order"; return; }
    $order->update_meta_data("_pf_cookie__pf_consent", base64_encode(wp_json_encode(["s" => "denied", "t" => time(), "src" => "cookieyes", "v" => 1])));
    $order->save();
    echo "ok";
  `).trim();
  expect(persisted).toBe('ok');
  truncateDebugLog();
  const videoDir = path.join(test.info().outputDir, 'admin-clip');
  const context = await browser.newContext({
    storageState: ADMIN_STATE,
    ignoreHTTPSErrors: true,
    viewport: VIDEO_SIZE,
    recordVideo: { dir: videoDir, size: VIDEO_SIZE },
  });
  const admin = await context.newPage();

  await titleCard(admin, 'A purchase confirmed later', [
    'This order\'s buyer declined the banner; the order keeps that denial.',
    'Payment is confirmed later by a server request, without the buyer\'s browser.',
  ], 5_000);
  await admin.goto(URLS.adminOrder(orderId), { waitUntil: 'domcontentloaded' });
  await hideAdminNoise(admin);
  const status = admin.locator('#order_status');
  await highlight(admin, admin.locator('#select2-order_status-container').or(status).first(), 'Order status');
  await caption(admin, 'The order moves from "Pending payment" to "Processing".');
  await clearOverlay(admin);
  await admin.selectOption('#order_status', 'wc-processing');
  await highlight(admin, admin.locator('button.save_order').first(), 'Update');
  await caption(admin, 'The administrator saves the order.', 2_000);
  await clearOverlay(admin);
  await admin.locator('button.save_order').first().click();
  await admin.waitForLoadState('domcontentloaded');
  await hideAdminNoise(admin);
  await caption(admin, 'Saved. The payment is confirmed.', 2_500);

  // The admin clip ends with the save; waiting for the log is not worth recording.
  const adminVideo = admin.video()!;
  await context.close();
  clips.push(await adminVideo.path());

  await waitForEvent('Purchase', 1, { timeoutMs: 60_000 });
  await new Promise((resolve) => setTimeout(resolve, 4_000));
  const background = readEventRecords();
  expect(sentRecords(background, 'Purchase')).toHaveLength(1);

  const cardsContext = await browser.newContext({
    viewport: VIDEO_SIZE,
    recordVideo: { dir: path.join(test.info().outputDir, 'cards-clip'), size: VIDEO_SIZE },
  });
  const cards = await cardsContext.newPage();
  await logCard(
    cards,
    'What the plugin sent for the order confirmed later',
    [rowFor(background, 'Purchase')],
    'The Purchase reached PixelFlow although the order holds the buyer\'s denial: ' +
      'the plugin read the site\'s Consent mode from PixelFlow.'
  );
  await titleCard(cards, 'Summary', [
    'Consent mode OFF: WooCommerce and form server events are sent for every visitor.',
    'Consent mode ON (the default): nothing changes; declined visitors stay blocked.',
    'Bots and excluded user roles are still filtered.',
  ]);
  const cardsVideo = cards.video()!;
  await cardsContext.close();
  clips.push(await cardsVideo.path());

  writeFileSync(path.join(ARTIFACTS_DIR, 'demo-clips.json'), JSON.stringify(clips));
});
