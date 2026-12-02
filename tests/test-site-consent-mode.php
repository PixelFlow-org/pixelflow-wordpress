<?php
/**
 * A Site whose Consent mode is disabled in PixelFlow sends its WooCommerce and form server events
 * without consent gating, and the plugin learns that from the PixelFlow site configuration.
 *
 * Covers the server path of openspec/changes/honor-consent-mode-disabled: the configuration is
 * read with GET {api_url}/site/config/{siteExternalId} (header api-key), kept for 5 minutes
 * (60 seconds after a failure), and read only on an event path: when consent would block the
 * event, or when the visitor carries a not-required cookie (a known honorConsent true outranks
 * it). A page view never makes the request.
 *
 * The cases drive the real entry points: the WooCommerce hooks (purchase, AddToCart,
 * InitiateCheckout, the held queue), the form dispatcher and its held flush. wp_remote_get()
 * records the configuration requests and returns scripted answers; wp_remote_post() records the
 * /event and /blocked-events POSTs; the transient stub honours $GLOBALS['__pf_now'].
 *
 * The client is also called directly where a case is about its answer alone. The names are the
 * design's: pixelflow_get_site_honor_consent(): ?bool, and pixelflow_reset_site_config_cache()
 * for the per-request copy the design keeps in memory (a test stands for several requests in one
 * process, so it must be able to forget that copy).
 *
 * Run: php tests/test-site-consent-mode.php
 */

declare(strict_types=1);

// These cases send events and read the configuration, which needs the API address a built plugin
// carries: https://api.example.test.
define('PIXELFLOW_CONFIG_FILE', __DIR__ . '/fixtures/config.php');

require_once __DIR__ . '/bootstrap-forms.php';

if (is_file(dirname(__DIR__) . '/includes/site-config.php')) {
    require_once dirname(__DIR__) . '/includes/site-config.php';
}
require_once dirname(__DIR__) . '/includes/woo/hooks/class-woocommerce-hooks.php';

// ---------------------------------------------------------------------
// Stand-ins this file needs on top of the form harness
// ---------------------------------------------------------------------

class WP_Error
{
    public function get_error_message()
    {
        return 'transport failure';
    }
}

function wp_remote_retrieve_response_code($response)
{
    return is_array($response) ? ($response['response']['code'] ?? '') : '';
}

function wp_remote_retrieve_response_message($response)
{
    return is_array($response) ? ($response['response']['message'] ?? '') : '';
}

function wp_remote_retrieve_body($response)
{
    return is_array($response) ? ($response['body'] ?? '') : '';
}

function add_option($option, $value = '', $deprecated = '', $autoload = 'yes')
{
    if (array_key_exists($option, $GLOBALS['__pf_options'])) {
        return false;
    }
    $GLOBALS['__pf_options'][$option] = $value;

    return true;
}

function delete_option($option)
{
    unset($GLOBALS['__pf_options'][$option]);

    return true;
}

function wp_schedule_single_event($timestamp, $hook, $args = [])
{
    return true;
}

function wp_next_scheduled($hook, $args = [])
{
    return false;
}

function wp_clear_scheduled_hook($hook, $args = [])
{
}

function get_current_user_id()
{
    return 0;
}

function wc_get_price_decimals()
{
    return 2;
}

function wc_format_decimal($number, $dp = false, $trim_zeros = false)
{
    return $dp === false ? (string) $number : number_format((float) $number, (int) $dp, '.', '');
}

function wc_get_price_to_display($product, $args = [])
{
    return 25.0;
}

function wc_get_price_excluding_tax($product, $args = [])
{
    return 25.0;
}

function get_woocommerce_currency()
{
    return 'USD';
}

function wc_get_order($order_id)
{
    return $GLOBALS['__pf_test_orders'][(int) $order_id] ?? false;
}

// WP Consent API, as the consent suites stub it.
if ( ! function_exists('wp_get_consent_type')) {
    function wp_get_consent_type(): string
    {
        return (string) ($GLOBALS['__pf_test_consent_type'] ?? '');
    }
}

if ( ! function_exists('wp_has_consent')) {
    function wp_has_consent(string $category, ?string $requested_by = null): bool
    {
        return $category === 'marketing' ? (bool) ($GLOBALS['__pf_test_marketing_consent'] ?? false) : false;
    }
}

class WC_Product
{
    public function get_id()
    {
        return 4242;
    }

    public function get_name()
    {
        return 'PF Test Product';
    }

    public function get_sku()
    {
        return 'PF-TEST';
    }

    public function get_price()
    {
        return 25.0;
    }
}

class WC_Order_Item_Product
{
    public function get_product()
    {
        return new WC_Product();
    }

    public function get_product_id()
    {
        return 4242;
    }

    public function get_variation_id()
    {
        return 0;
    }

    public function get_quantity()
    {
        return 1;
    }

    public function get_name()
    {
        return 'PF Test Product';
    }

    public function get_total()
    {
        return 25.0;
    }

    public function get_subtotal()
    {
        return 25.0;
    }
}

/** Minimal stand-in for WC_Order: meta, ids, totals and a billing address. */
class WC_Order
{
    /** @var array<string, string> */
    public $meta = [];

    /** @var array<int, WC_Order_Item_Product> */
    public $items = [];

    /** @var int */
    private $id;

    public function __construct(int $id)
    {
        $this->id = $id;
    }

    public function get_id(): int
    {
        return $this->id;
    }

    public function get_meta($key, $single = true)
    {
        return $this->meta[$key] ?? '';
    }

    public function update_meta_data($key, $value): void
    {
        $this->meta[$key] = $value;
    }

    public function delete_meta_data($key): void
    {
        unset($this->meta[$key]);
    }

    public function save(): void
    {
    }

    public function get_items($type = 'line_item'): array
    {
        return $this->items;
    }

    public function get_currency()
    {
        return 'USD';
    }

    public function get_total()
    {
        return 25.0;
    }

    public function get_shipping_total()
    {
        return 0.0;
    }

    public function get_total_tax()
    {
        return 0.0;
    }

    public function get_customer_id()
    {
        return 0;
    }

    public function get_billing_email()
    {
        return 'buyer@example.test';
    }

    public function get_billing_phone()
    {
        return '5415550123';
    }

    public function get_billing_first_name()
    {
        return 'Pixel';
    }

    public function get_billing_last_name()
    {
        return 'Flow';
    }

    public function get_billing_city()
    {
        return 'Springfield';
    }

    public function get_billing_state()
    {
        return 'OR';
    }

    public function get_billing_postcode()
    {
        return '97477';
    }

    public function get_billing_country()
    {
        return 'US';
    }

    public function get_checkout_order_received_url()
    {
        return 'https://example.test/order-received/' . $this->id;
    }
}

/** In-memory Woo session: the cross-request store the dedupe, the guard and the held queue live in. */
class PixelFlow_Test_Woo_Session
{
    /** @var array<string, mixed> */
    private $data = [];

    public function get(string $key)
    {
        return $this->data[$key] ?? null;
    }

    public function set(string $key, $value): void
    {
        $this->data[$key] = $value;
    }

    public function get_customer_id(): string
    {
        return 'test-customer';
    }

    public function save_data(): void
    {
    }
}

/** One-line cart, enough for InitiateCheckout and the per-cart guard. */
class PixelFlow_Test_Cart
{
    public function is_empty(): bool
    {
        return false;
    }

    public function get_cart(): array
    {
        return [
            'line-key' => [
                'product_id'   => 4242,
                'variation_id' => 0,
                'quantity'     => 1,
                'line_total'   => 25.0,
                'data'         => new WC_Product(),
            ],
        ];
    }

    public function get_cart_item($key)
    {
        return $this->get_cart()['line-key'];
    }

    public function get_cart_hash(): string
    {
        return 'cart-hash';
    }

    public function get_applied_coupons(): array
    {
        return [];
    }

    public function get_cart_contents_total(): float
    {
        return 25.0;
    }
}

// Defined after bootstrap-forms.php, which refuses a WC() at load. Without a session it is the
// "no WooCommerce state" the form cases ran under; the Woo cases give it a session and a cart.
// Declared conditionally on purpose: a plain top-level function is hoisted at compile time and
// would exist when bootstrap-forms.php runs its no-WC() guard.
if ( ! function_exists('WC')) {
    function WC()
    {
        return $GLOBALS['__pf_test_wc'];
    }
}

// ---------------------------------------------------------------------
// Fixtures and helpers
// ---------------------------------------------------------------------

const PF_API         = 'https://api.example.test';
const PF_API_KEY     = 'test-key';
const PF_CHROME      = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36';
const PF_HELD_TIME   = 1757000000;

$GLOBALS['__pf_site_seq'] = 0;
$GLOBALS['__pf_test_wc']  = (object) ['session' => new PixelFlow_Test_Woo_Session(), 'cart' => new PixelFlow_Test_Cart()];

/** A scripted answer of the site configuration endpoint. */
function pf_config_response(int $code, string $body): array
{
    return ['response' => ['code' => $code, 'message' => ''], 'body' => $body];
}

/** The dashboard's Consent mode switch: false = disabled (send all events), true = enabled. */
function pf_config_says(bool $honor_consent): void
{
    $GLOBALS['__pf_get_response'] = pf_config_response(
        200,
        (string) json_encode(['honorConsent' => $honor_consent, 'siteName' => 'Example', 'plan' => 'free'])
    );
}

/** Configuration requests the plugin made. */
function pf_config_requests(): array
{
    return $GLOBALS['__pf_http_get'];
}

/** Forgets the in-memory answer a request keeps, as the next request starts without it. */
function pf_new_request(): void
{
    PixelFlow_Form_Dispatcher::reset_request_state();
    if (function_exists('pixelflow_reset_site_config_cache')) {
        pixelflow_reset_site_config_cache();
    }
}

/** Forgets every kept answer, as a long-idle site does. */
function pf_drop_kept_answer(): void
{
    $GLOBALS['__pf_transients'] = [];
    pf_new_request();
}

/** Per-case setup, after pf_forms_reset(): credentials, WooCommerce state, request. */
function pf_site_setup(): void
{
    $id                          = 'site-test-' . ++$GLOBALS['__pf_site_seq'];
    $GLOBALS['__pf_site_id']     = $id;
    $GLOBALS['__pf_options']['pixelflow_script_params'] = ['siteExternalId' => $id, 'apiKey' => PF_API_KEY];
    $GLOBALS['__pf_http_get']      = [];
    $GLOBALS['__pf_get_response']  = null;
    $GLOBALS['__pf_test_orders']   = [];
    $GLOBALS['__pf_test_products'] = [4242 => new WC_Product()];
    $GLOBALS['__pf_test_wc']       = (object) [
        'session' => new PixelFlow_Test_Woo_Session(),
        'cart'    => new PixelFlow_Test_Cart(),
    ];
    $GLOBALS['__pf_test_consent_type']      = '';
    $GLOBALS['__pf_test_marketing_consent'] = true;

    $_SERVER['REQUEST_METHOD']  = 'POST';
    $_SERVER['HTTP_USER_AGENT'] = PF_CHROME;
    $_COOKIE['_pf_uid']         = 'visitor-1';

    pf_new_request();
}

/** One case of this file. */
function pf_site_case(string $label, callable $fn, array &$failures, int &$passes): void
{
    pf_forms_case($label, function () use ($fn) {
        pf_site_setup();

        return $fn();
    }, $failures, $passes);
}

/** WooCommerce hooks for the current site, standing for one request. */
function pf_woo(array $options = []): PixelFlow_WooCommerce_Cart_Hooks
{
    return new PixelFlow_WooCommerce_Cart_Hooks(PF_API, PF_API_KEY, $GLOBALS['__pf_site_id'], $options);
}

function pf_woo_add_to_cart(): void
{
    pf_woo()->pf_add_to_cart_hook('line-key', 4242, 1);
}

/** An order with one reportable line, checked out by a buyer whose browser is not this request. */
function pf_order(int $id, string $persisted_consent_cookie): WC_Order
{
    $order        = new WC_Order($id);
    $order->items = [new WC_Order_Item_Product()];
    $order->update_meta_data('_pf_cookie__pf_uid', 'buyer-visitor');
    $order->update_meta_data('_pf_cookie__pf_consent', $persisted_consent_cookie);
    $GLOBALS['__pf_test_orders'][$id] = $order;
    unset($_COOKIE['_pf_uid'], $_COOKIE['_pf_consent']);

    return $order;
}

/** `_pf_consent` cookie value for any state and source. */
function pf_consent_cookie_from(string $state, string $source): string
{
    return base64_encode((string) json_encode(['s' => $state, 't' => 1760000000, 'src' => $source, 'v' => 1]));
}

/** Event names that reached /event, in order. */
function pf_event_names(): array
{
    return array_map(static function ($call) {
        return (string) ($call['body']['eventData']['eventName'] ?? '');
    }, pf_sent_events());
}

/** Reasons of the rows that reached /blocked-events, in order. */
function pf_blocked_reasons(): array
{
    return array_map(static function ($row) {
        return (string) ($row['reason'] ?? '');
    }, pf_blocked_rows());
}

/** The consent block of the one event sent, or null. */
function pf_event_consent(): ?array
{
    $event = pf_only_event();

    return $event === null ? null : ($event['consent'] ?? []);
}

/**
 * True when exactly one event of $name was sent with the not-required block and nothing was
 * reported blocked; otherwise a message saying what was found.
 *
 * @return bool|string
 */
function pf_expect_bypass(string $name)
{
    if (pf_event_names() !== [$name] || pf_blocked_rows() !== []) {
        return 'events ' . json_encode(pf_event_names()) . ', blocked rows ' . json_encode(pf_blocked_rows());
    }
    $consent = pf_event_consent();
    if (($consent['state'] ?? null) !== 'not-required' || ($consent['source'] ?? null) !== 'consent_mode_disabled') {
        return 'consent block was ' . json_encode($consent);
    }

    return true;
}

/**
 * True when nothing was sent as an event and exactly one blocked row with $reason was reported.
 *
 * @return bool|string
 */
function pf_expect_blocked(string $reason)
{
    if (pf_event_names() !== [] || pf_blocked_reasons() !== [$reason]) {
        return 'events ' . json_encode(pf_event_names()) . ', blocked reasons ' . json_encode(pf_blocked_reasons());
    }

    return true;
}

/** Dispatches one contact form submission (a distinct form id avoids the repeat window). */
function pf_dispatch_form(string $form_id): string
{
    pf_new_request();

    return PixelFlow_Form_Dispatcher::dispatch(pf_contact_submission(['form_id' => $form_id]));
}

/** Queues one AddToCart recipe in the Woo session, as an unanswered banner leaves it. */
function pf_queue_woo_recipe(string $event_id): void
{
    $payload = [
        'siteId'    => 'site_1',
        'eventData' => [
            'event_id'       => $event_id,
            'eventName'      => 'AddToCart',
            'eventTime'      => PF_HELD_TIME,
            'additionalData' => [
                'currency'    => 'EUR',
                'value'       => 10.0,
                'contentType' => 'product',
                'contents'    => [['id' => '17', 'quantity' => 1, 'item_price' => 10.0]],
            ],
        ],
    ];

    pixelflow_enqueue_held_woo_event(pixelflow_held_event_recipe_from_payload($payload, 17, 0));
}

/** The first file under $dir whose contents include $needle, or null. */
function pf_file_containing(string $dir, string $needle): ?string
{
    if ( ! is_dir($dir)) {
        return null;
    }
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->isFile() && strpos((string) file_get_contents($file->getPathname()), $needle) !== false) {
            return $file->getPathname();
        }
    }

    return null;
}

/** The site configuration answers the plugin must treat as unknown, by name. */
function pf_unusable_config_answers(): array
{
    return [
        'a network error'            => new WP_Error(),
        'HTTP 401'                   => pf_config_response(401, '{"honorConsent":false}'),
        'HTTP 403'                   => pf_config_response(403, '{"honorConsent":false}'),
        'HTTP 404'                   => pf_config_response(404, '{"honorConsent":false}'),
        'HTTP 500'                   => pf_config_response(500, '{"honorConsent":false}'),
        'a body that is not JSON'    => pf_config_response(200, '<html>maintenance</html>'),
        'a JSON list'                => pf_config_response(200, '[false]'),
        'a missing honorConsent'     => pf_config_response(200, '{"siteName":"Example"}'),
        'a null honorConsent'        => pf_config_response(200, '{"honorConsent":null}'),
        'a string honorConsent'      => pf_config_response(200, '{"honorConsent":"false"}'),
        'a numeric honorConsent'     => pf_config_response(200, '{"honorConsent":0}'),
    ];
}

$failures = [];
$passes   = 0;

// ---------------------------------------------------------------------
// A Site with Consent mode disabled sends server events without consent gating
// ---------------------------------------------------------------------

pf_site_case('Purchase from the payment webhook after the buyer declined is POSTed with the not-required block and no blocked row', function () {
    pf_config_says(false);
    $order = pf_order(501, pf_consent_cookie_from('denied', 'cookieyes'));

    pf_woo()->pf_purchase_hook(501);

    $outcome = pf_expect_bypass('Purchase');
    if ($outcome !== true) {
        return $outcome;
    }

    return (string) $order->get_meta('_pf_purchase_sent', true) === '1' && (string) $order->get_meta('_pf_purchase_blocked', true) === ''
        ? true
        : 'the order was not recorded as delivered, or a deferred blocked report was left behind';
}, $failures, $passes);

pf_site_case('Consent mode enabled: the same webhook Purchase after a decline is not POSTed', function () {
    pf_config_says(true);
    $order = pf_order(502, pf_consent_cookie_from('denied', 'cookieyes'));

    pf_woo()->pf_purchase_hook(502);

    if (pf_event_names() !== []) {
        return 'a Purchase was sent for a buyer who declined: ' . json_encode(pf_event_names());
    }

    return (string) $order->get_meta('_pf_purchase_sent', true) === '' ? true : 'the declined order was marked as delivered';
}, $failures, $passes);

pf_site_case('A Purchase for an order checked out with Consent mode disabled is POSTed from a background request', function () {
    // PixelFlow cannot be reached: the order's own not-required cookie is what applies.
    $GLOBALS['__pf_get_response'] = pf_config_response(500, '');
    pf_order(503, pf_consent_cookie_from('not-required', 'consent_mode_disabled'));

    pf_woo()->pf_purchase_hook(503);

    return pf_expect_bypass('Purchase');
}, $failures, $passes);

pf_site_case('Storefront AddToCart after a banner decline is POSTed and no blocked row is sent', function () {
    pf_config_says(false);
    $_COOKIE['_pf_consent'] = pf_consent_cookie('denied');

    pf_woo_add_to_cart();

    return pf_expect_bypass('AddToCart');
}, $failures, $passes);

pf_site_case('Consent mode enabled: AddToCart after a banner decline is not POSTed and a denied row is sent', function () {
    pf_config_says(true);
    $_COOKIE['_pf_consent'] = pf_consent_cookie('denied');

    pf_woo_add_to_cart();

    return pf_expect_blocked('denied');
}, $failures, $passes);

pf_site_case('Storefront InitiateCheckout after a banner decline is POSTed and no blocked row is sent', function () {
    pf_config_says(false);
    $_COOKIE['_pf_consent'] = pf_consent_cookie('denied');

    pf_woo()->pf_initiate_checkout_hook();

    return pf_expect_bypass('InitiateCheckout');
}, $failures, $passes);

pf_site_case('A WP Consent API refusal does not stop AddToCart when Consent mode is disabled', function () {
    pf_config_says(false);
    // The WP Consent API decides only for a request that carries a valid consent cookie.
    $_COOKIE['_pf_consent']                 = pf_consent_cookie('granted');
    $GLOBALS['__pf_test_consent_type']      = 'optin';
    $GLOBALS['__pf_test_marketing_consent'] = false;

    pf_woo_add_to_cart();

    return pf_expect_bypass('AddToCart');
}, $failures, $passes);

pf_site_case('Consent mode enabled: a WP Consent API refusal still stops AddToCart', function () {
    pf_config_says(true);
    // The WP Consent API decides only for a request that carries a valid consent cookie.
    $_COOKIE['_pf_consent']                 = pf_consent_cookie('granted');
    $GLOBALS['__pf_test_consent_type']      = 'optin';
    $GLOBALS['__pf_test_marketing_consent'] = false;

    pf_woo_add_to_cart();

    return pf_event_names() === [] && count(pf_blocked_rows()) === 1 ? true : 'events ' . json_encode(pf_event_names()) . ', rows ' . json_encode(pf_blocked_rows());
}, $failures, $passes);

pf_site_case('A bot is still filtered on a Site with Consent mode disabled: not POSTed, blocked row bot', function () {
    pf_config_says(false);
    $_COOKIE['_pf_consent']     = pf_consent_cookie('denied');
    $_SERVER['HTTP_USER_AGENT'] = 'httpx/0.27';

    pf_woo_add_to_cart();

    return pf_expect_blocked('bot');
}, $failures, $passes);

pf_site_case('The gate itself still answers bot first when Consent mode is disabled and the visitor declined', function () {
    pf_config_says(false);
    $_COOKIE['_pf_consent'] = pf_consent_cookie('denied');

    $row = pixelflow_resolve_blocked_event_reason(null, null, 'headless');

    return is_array($row) && ($row['reason'] ?? '') === 'bot' ? true : 'gate answered ' . json_encode($row);
}, $failures, $passes);

pf_site_case('A visitor who granted keeps the granted block and no configuration is requested', function () {
    pf_config_says(false);
    $_COOKIE['_pf_consent'] = pf_consent_cookie('granted');

    pf_woo_add_to_cart();

    $consent = pf_event_consent();
    if (pf_event_names() !== ['AddToCart'] || ($consent['state'] ?? null) !== 'granted') {
        return 'events ' . json_encode(pf_event_names()) . ', consent ' . json_encode($consent);
    }

    return pf_config_requests() === [] ? true : 'an event that consent did not block asked PixelFlow for the configuration';
}, $failures, $passes);

pf_site_case('A form submission after a banner decline is POSTed with the not-required block', function () {
    pf_config_says(false);
    $_COOKIE['_pf_consent'] = pf_consent_cookie('denied');

    $outcome = pf_dispatch_form('7');

    return $outcome === 'sent' ? pf_expect_bypass('Lead') : "outcome {$outcome}";
}, $failures, $passes);

pf_site_case('Consent mode enabled: a form submission after a banner decline is not POSTed and a denied row is sent', function () {
    pf_config_says(true);
    $_COOKIE['_pf_consent'] = pf_consent_cookie('denied');

    pf_dispatch_form('7');

    return pf_expect_blocked('denied');
}, $failures, $passes);

pf_site_case('A form submitted on an unanswered banner is sent at once and nothing is held', function () {
    pf_config_says(false);
    pf_banner_unanswered();

    $outcome = pf_dispatch_form('7');
    if ($outcome !== 'sent') {
        return "outcome {$outcome}";
    }
    $held = pf_held_recipes();
    if ($held !== []) {
        return 'a recipe was held: ' . count($held);
    }

    return pf_expect_bypass('Lead');
}, $failures, $passes);

pf_site_case('Held WooCommerce events are sent once with their original time when the visitor next finds Consent mode disabled', function () {
    pf_queue_woo_recipe('atc-1');
    pf_queue_woo_recipe('atc-2');
    pf_config_says(false);
    $_COOKIE['_pf_consent'] = pf_consent_cookie('denied');

    $hooks = pf_woo();
    $hooks->resolve_held_events_on_page_view();
    pf_new_request();
    $hooks->resolve_held_events_on_page_view();

    $events = pf_sent_events();
    if (count($events) !== 2 || pf_blocked_rows() !== []) {
        return 'events ' . json_encode(pf_event_names()) . ', blocked rows ' . json_encode(pf_blocked_rows());
    }
    $ids = [];
    foreach ($events as $call) {
        $data  = $call['body']['eventData'];
        $ids[] = $data['event_id'] ?? '';
        if (($data['eventTime'] ?? null) !== PF_HELD_TIME) {
            return 'eventTime was ' . json_encode($data['eventTime'] ?? null) . ', not the original';
        }
        if (($data['consent']['state'] ?? null) !== 'not-required' || ($data['consent']['source'] ?? null) !== 'consent_mode_disabled') {
            return 'consent block was ' . json_encode($data['consent'] ?? null);
        }
    }
    sort($ids);

    return $ids === ['atc-1', 'atc-2'] && pixelflow_get_held_woo_events() === [] ? true : 'event ids ' . json_encode($ids) . ' or the queue survived';
}, $failures, $passes);

pf_site_case('Held WooCommerce events on a still-unanswered banner are sent when Consent mode is disabled', function () {
    pf_queue_woo_recipe('atc-1');
    pf_config_says(false);
    $_COOKIE['_pf_no_consent_decision'] = 'true';
    $_COOKIE['_pf_consent_source']      = 'cookieyes';

    pf_woo()->resolve_held_events_on_page_view();

    $events = pf_sent_events();
    if (count($events) !== 1 || pf_blocked_rows() !== []) {
        return 'events ' . json_encode(pf_event_names()) . ', blocked rows ' . json_encode(pf_blocked_rows());
    }

    return ($events[0]['body']['eventData']['eventTime'] ?? null) === PF_HELD_TIME ? true : 'eventTime changed on replay';
}, $failures, $passes);

pf_site_case('Consent mode enabled: held WooCommerce events of a visitor who declined are reported denied, not sent', function () {
    pf_queue_woo_recipe('atc-1');
    pf_config_says(true);
    $_COOKIE['_pf_consent'] = pf_consent_cookie('denied');

    pf_woo()->resolve_held_events_on_page_view();

    return pf_expect_blocked('denied');
}, $failures, $passes);

foreach (['denied' => 'decline', 'unanswered' => 'unanswered banner', 'abandoned' => 'abandoned banner'] as $outcome_kind => $words) {
    pf_site_case("A held form submission is sent once with its original time after a {$words} when Consent mode is disabled", function () use ($outcome_kind) {
        pf_banner_unanswered();
        $held_outcome = PixelFlow_Form_Dispatcher::dispatch(pf_contact_submission());
        if ($held_outcome !== 'held') {
            return "the submission was not held: {$held_outcome}";
        }
        $recipe = pf_held_recipes()[0];

        pf_config_says(false);
        if ($outcome_kind === 'denied') {
            pf_decide('denied');
        } elseif ($outcome_kind === 'abandoned') {
            unset($_COOKIE['_pf_no_consent_decision']);
        }
        $GLOBALS['__pf_now'] += 600;
        pf_new_request();
        PixelFlow_Form_Dispatcher::resolve_held();
        PixelFlow_Form_Dispatcher::resolve_held();

        $event = pf_only_event();
        if ($event === null || pf_blocked_rows() !== []) {
            return 'events ' . json_encode(pf_event_names()) . ', blocked rows ' . json_encode(pf_blocked_rows());
        }
        if ($event['eventTime'] !== $recipe['eventTime'] || $event['event_id'] !== $recipe['event_id']) {
            return 'eventTime or event_id changed on replay';
        }
        if (($event['consent']['state'] ?? null) !== 'not-required' || ($event['consent']['source'] ?? null) !== 'consent_mode_disabled') {
            return 'consent block was ' . json_encode($event['consent'] ?? null);
        }

        return pf_held_recipes() === [] ? true : 'the recipe survived the send';
    }, $failures, $passes);
}

pf_site_case('Consent mode enabled: a held form submission of a visitor who declined is reported denied, not sent', function () {
    pf_banner_unanswered();
    PixelFlow_Form_Dispatcher::dispatch(pf_contact_submission());
    pf_config_says(true);
    pf_decide('denied');
    pf_new_request();

    PixelFlow_Form_Dispatcher::resolve_held();

    return pf_expect_blocked('denied');
}, $failures, $passes);

// ---------------------------------------------------------------------
// The plugin learns the Site's Consent mode from PixelFlow
// ---------------------------------------------------------------------

pf_site_case('The configuration request is a GET to the site config of this site with the api-key header', function () {
    pf_config_says(false);
    $_COOKIE['_pf_consent'] = pf_consent_cookie('denied');

    pf_dispatch_form('7');

    $requests = pf_config_requests();
    if (count($requests) !== 1) {
        return 'expected one configuration request, got ' . count($requests);
    }
    $expected = PF_API . '/site/config/' . rawurlencode($GLOBALS['__pf_site_id']);
    if (rtrim((string) $requests[0]['url'], '/') !== $expected) {
        return 'url was ' . $requests[0]['url'] . ', expected ' . $expected;
    }
    $headers = array_change_key_case((array) ($requests[0]['args']['headers'] ?? []), CASE_LOWER);

    return ($headers['api-key'] ?? null) === PF_API_KEY ? true : 'headers were ' . json_encode($requests[0]['args']['headers'] ?? null);
}, $failures, $passes);

pf_site_case('Two events that consent blocks within five minutes make one configuration request', function () {
    pf_config_says(false);
    $_COOKIE['_pf_consent'] = pf_consent_cookie('denied');

    pf_dispatch_form('1');
    $GLOBALS['__pf_now'] += 240;
    pf_dispatch_form('2');

    if (count(pf_config_requests()) !== 1) {
        return 'expected one configuration request, got ' . count(pf_config_requests());
    }

    return pf_event_names() === ['Lead', 'Lead'] ? true : 'events ' . json_encode(pf_event_names());
}, $failures, $passes);

pf_site_case('A kept answer older than five minutes is read again', function () {
    pf_config_says(false);
    $_COOKIE['_pf_consent'] = pf_consent_cookie('denied');

    pf_dispatch_form('1');
    $GLOBALS['__pf_now'] += 301;
    pf_dispatch_form('2');

    if (count(pf_config_requests()) !== 2) {
        return 'expected a second configuration request after 301 seconds, got ' . count(pf_config_requests());
    }

    return pf_event_names() === ['Lead', 'Lead'] ? true : 'events ' . json_encode(pf_event_names());
}, $failures, $passes);

pf_site_case('The switch turned off in the dashboard reaches the next blocked event after five minutes', function () {
    pf_config_says(true);
    $_COOKIE['_pf_consent'] = pf_consent_cookie('denied');

    pf_dispatch_form('1');
    if (pf_event_names() !== [] || pf_blocked_reasons() !== ['denied']) {
        return 'with Consent mode enabled the first event was not blocked as before';
    }

    pf_config_says(false);
    $GLOBALS['__pf_now'] += 301;
    pf_dispatch_form('2');

    return pf_event_names() === ['Lead'] ? true : 'after the switch was turned off events were ' . json_encode(pf_event_names());
}, $failures, $passes);

pf_site_case('The switch turned back on in the dashboard blocks again after five minutes', function () {
    pf_config_says(false);
    $_COOKIE['_pf_consent'] = pf_consent_cookie('denied');

    pf_dispatch_form('1');
    if (pf_event_names() !== ['Lead']) {
        return 'with Consent mode disabled the first event was not sent';
    }

    pf_config_says(true);
    $GLOBALS['__pf_now'] += 301;
    pf_dispatch_form('2');

    return pf_event_names() === ['Lead'] && pf_blocked_reasons() === ['denied']
        ? true
        : 'events ' . json_encode(pf_event_names()) . ', blocked reasons ' . json_encode(pf_blocked_reasons());
}, $failures, $passes);

pf_site_case('An event that consent does not block makes no configuration request', function () {
    pf_config_says(false);

    $_COOKIE['_pf_consent'] = pf_consent_cookie('granted');
    pf_dispatch_form('1');
    unset($_COOKIE['_pf_consent']);
    pf_dispatch_form('2');

    if (pf_event_names() !== ['Lead', 'Lead']) {
        return 'events ' . json_encode(pf_event_names());
    }

    return pf_config_requests() === [] ? true : 'the configuration was requested ' . count(pf_config_requests()) . ' time(s)';
}, $failures, $passes);

foreach (pf_unusable_config_answers() as $what => $answer) {
    pf_site_case("PixelFlow cannot be reached ({$what}) and nothing is kept: the event consent blocks is not POSTed, as before", function () use ($answer) {
        $GLOBALS['__pf_get_response'] = $answer;
        $_COOKIE['_pf_consent']       = pf_consent_cookie('denied');

        pf_dispatch_form('7');

        return pf_expect_blocked('denied');
    }, $failures, $passes);
}

pf_site_case('A not-required cookie still applies when PixelFlow cannot be reached', function () {
    $GLOBALS['__pf_get_response'] = new WP_Error();
    $_COOKIE['_pf_consent']       = pf_consent_cookie_from('not-required', 'consent_mode_disabled');

    $outcome = pf_dispatch_form('7');

    return $outcome === 'sent' ? pf_expect_bypass('Lead') : "outcome {$outcome}";
}, $failures, $passes);

// ---------------------------------------------------------------------
// A known honorConsent true outranks a stale not-required cookie
// ---------------------------------------------------------------------

/** True when no event was sent with the not-required block (and none was reported blocked as such). */
function pf_no_not_required_stamp(): bool
{
    foreach (pf_sent_events() as $call) {
        if (($call['body']['eventData']['consent']['state'] ?? null) === 'not-required') {
            return false;
        }
    }

    return true;
}

pf_site_case('Stale not-required cookie after Consent mode is enabled again: a WP Consent API refusal still stops AddToCart', function () {
    pf_config_says(true);
    $_COOKIE['_pf_consent']                 = pf_consent_cookie_from('not-required', 'consent_mode_disabled');
    $GLOBALS['__pf_test_consent_type']      = 'optin';
    $GLOBALS['__pf_test_marketing_consent'] = false;

    pf_woo_add_to_cart();

    return pf_expect_blocked('denied');
}, $failures, $passes);

pf_site_case('Stale not-required cookie with Consent mode enabled and no CMP supplies no decision: sent without the not-required block', function () {
    pf_config_says(true);
    $_COOKIE['_pf_consent'] = pf_consent_cookie_from('not-required', 'consent_mode_disabled');

    pf_woo_add_to_cart();

    if (pf_event_names() !== ['AddToCart'] || pf_blocked_rows() !== []) {
        return 'events ' . json_encode(pf_event_names()) . ', blocked rows ' . json_encode(pf_blocked_rows());
    }
    $consent = pf_event_consent();

    return ($consent['state'] ?? null) !== 'not-required' ? true : 'the stale cookie still stamped the event: ' . json_encode($consent);
}, $failures, $passes);

pf_site_case('Stale not-required order snapshot with Consent mode enabled does not stamp a background Purchase', function () {
    pf_config_says(true);
    pf_order(504, pf_consent_cookie_from('not-required', 'consent_mode_disabled'));

    pf_woo()->pf_purchase_hook(504);

    if (pf_event_names() !== ['Purchase'] || pf_blocked_rows() !== []) {
        return 'events ' . json_encode(pf_event_names()) . ', blocked rows ' . json_encode(pf_blocked_rows());
    }
    $consent = pf_event_consent();

    return ($consent['state'] ?? null) !== 'not-required' ? true : 'the stale snapshot still stamped the Purchase: ' . json_encode($consent);
}, $failures, $passes);

pf_site_case('Stale not-required order snapshot with Consent mode enabled does not bypass a background request the WP Consent API cannot answer', function () {
    pf_config_says(true);
    $GLOBALS['__pf_test_consent_type']      = 'optin';
    $GLOBALS['__pf_test_marketing_consent'] = false;
    pf_order(505, pf_consent_cookie_from('not-required', 'consent_mode_disabled'));

    pf_woo()->pf_purchase_hook(505);

    return pf_no_not_required_stamp() ? true : 'a Purchase was stamped not-required: ' . json_encode(pf_sent_events());
}, $failures, $passes);

pf_site_case('A not-required cookie with Consent mode disabled sends the event with the not-required block', function () {
    pf_config_says(false);
    $_COOKIE['_pf_consent'] = pf_consent_cookie_from('not-required', 'consent_mode_disabled');

    pf_woo_add_to_cart();

    return pf_expect_bypass('AddToCart');
}, $failures, $passes);

pf_site_case('A not-required cookie with an unreachable configuration and nothing kept still sends the AddToCart with the not-required block', function () {
    $GLOBALS['__pf_get_response'] = new WP_Error();
    $_COOKIE['_pf_consent']       = pf_consent_cookie_from('not-required', 'consent_mode_disabled');

    pf_woo_add_to_cart();

    return pf_expect_bypass('AddToCart');
}, $failures, $passes);

pf_site_case('With a not-required cookie the configuration is requested once for two events within five minutes', function () {
    pf_config_says(true);
    $_COOKIE['_pf_consent'] = pf_consent_cookie_from('not-required', 'consent_mode_disabled');

    pf_dispatch_form('1');
    $GLOBALS['__pf_now'] += 240;
    pf_dispatch_form('2');

    return count(pf_config_requests()) === 1 ? true : 'expected one configuration request, got ' . count(pf_config_requests());
}, $failures, $passes);

pf_site_case('A failed configuration request is not repeated for a minute and is retried after it', function () {
    $GLOBALS['__pf_get_response'] = pf_config_response(500, '');
    $_COOKIE['_pf_consent']       = pf_consent_cookie('denied');

    pf_dispatch_form('1');
    $GLOBALS['__pf_now'] += 30;
    pf_dispatch_form('2');

    if (count(pf_config_requests()) !== 1) {
        return 'a failed request was repeated within a minute: ' . count(pf_config_requests()) . ' requests';
    }
    if (pf_event_names() !== []) {
        return 'an event was sent while the configuration was unknown';
    }

    pf_config_says(false);
    $GLOBALS['__pf_now'] += 31;
    pf_dispatch_form('3');

    if (count(pf_config_requests()) !== 2) {
        return 'the request was not retried after a minute: ' . count(pf_config_requests()) . ' requests';
    }

    return pf_event_names() === ['Lead'] ? true : 'after recovery events were ' . json_encode(pf_event_names());
}, $failures, $passes);

pf_site_case('A site without stored credentials makes no configuration request and blocks as before', function () {
    pf_config_says(false);
    $GLOBALS['__pf_options']['pixelflow_script_params'] = [];
    $_COOKIE['_pf_consent'] = pf_consent_cookie('denied');

    pf_woo_add_to_cart();

    if (pf_event_names() !== []) {
        return 'an event was sent: ' . json_encode(pf_event_names());
    }

    return pf_config_requests() === [] ? true : 'the configuration was requested ' . count(pf_config_requests()) . ' time(s)';
}, $failures, $passes);

pf_site_case('Half the credentials is no credentials: no configuration request', function () {
    pf_config_says(false);
    $_COOKIE['_pf_consent'] = pf_consent_cookie('denied');

    foreach ([['siteExternalId' => 'site-test-x', 'apiKey' => ''], ['siteExternalId' => '', 'apiKey' => PF_API_KEY]] as $credentials) {
        $GLOBALS['__pf_options']['pixelflow_script_params'] = $credentials;
        pf_drop_kept_answer();
        pf_woo_add_to_cart();
        $GLOBALS['__pf_test_wc']->session = new PixelFlow_Test_Woo_Session();
    }

    return pf_config_requests() === [] ? true : 'the configuration was requested ' . count(pf_config_requests()) . ' time(s)';
}, $failures, $passes);

pf_site_case('The site configuration client answers null and requests nothing without credentials', function () {
    if ( ! function_exists('pixelflow_get_site_honor_consent')) {
        return 'pixelflow_get_site_honor_consent() does not exist';
    }
    pf_config_says(false);
    $GLOBALS['__pf_options']['pixelflow_script_params'] = [];

    $answer = pixelflow_get_site_honor_consent();

    return $answer === null && pf_config_requests() === [] ? true : 'answer ' . json_encode($answer) . ', requests ' . count(pf_config_requests());
}, $failures, $passes);

pf_site_case('The site configuration client reads a boolean honorConsent from HTTP 200', function () {
    if ( ! function_exists('pixelflow_get_site_honor_consent')) {
        return 'pixelflow_get_site_honor_consent() does not exist';
    }
    $seen = [];
    foreach ([false, true] as $honor) {
        pf_config_says($honor);
        pf_drop_kept_answer();
        $seen[] = pixelflow_get_site_honor_consent();
    }

    return $seen === [false, true] ? true : 'answers ' . json_encode($seen);
}, $failures, $passes);

pf_site_case('The site configuration client answers null for every unusable answer', function () {
    if ( ! function_exists('pixelflow_get_site_honor_consent')) {
        return 'pixelflow_get_site_honor_consent() does not exist';
    }
    foreach (pf_unusable_config_answers() as $what => $answer) {
        $GLOBALS['__pf_get_response'] = $answer;
        pf_drop_kept_answer();
        $got = pixelflow_get_site_honor_consent();
        if ($got !== null) {
            return "{$what} was read as " . json_encode($got) . ', not unknown';
        }
    }

    return true;
}, $failures, $passes);

pf_site_case('The api-key never reaches a log file', function () {
    pf_config_says(false);
    $GLOBALS['__pf_options']['pixelflow_debug_log_key'] = 'site-consent';
    $_COOKIE['_pf_consent'] = pf_consent_cookie('denied');

    pf_woo(['woo_debug_enabled' => 1])->pf_add_to_cart_hook('line-key', 4242, 1);
    pf_drop_kept_answer();
    $GLOBALS['__pf_get_response'] = pf_config_response(500, '');
    pf_dispatch_form('7');

    $leak = pf_file_containing(WP_CONTENT_DIR, PF_API_KEY);

    return $leak === null ? true : "the key was written to {$leak}";
}, $failures, $passes);

// ---------------------------------------------------------------------
// Debug-log lines: the bypass and an unusable configuration
// ---------------------------------------------------------------------

/** The text of the debug log of the key this case set, or '' when none exists. */
function pf_debug_log_text(): string
{
    $file = pixelflow_get_debug_log_path();

    return $file !== '' && is_file($file) ? (string) file_get_contents($file) : '';
}

pf_site_case('A bypassed form event is written to the debug log with its source', function () {
    pf_config_says(false);
    $GLOBALS['__pf_options']['pixelflow_debug_log_key'] = 'site-consent-forms';
    $GLOBALS['__pf_options']['pixelflow_general_options']['forms_debug_enabled'] = 1;
    $_COOKIE['_pf_consent'] = pf_consent_cookie('denied');

    pf_dispatch_form('7');
    $log = pf_debug_log_text();

    return strpos($log, 'CONSENT MODE DISABLED (server)') !== false ? true : "log: {$log}";
}, $failures, $passes);

pf_site_case('An unusable configuration is written to the Woo and form debug logs without the key', function () {
    $GLOBALS['__pf_get_response'] = new WP_Error();
    $GLOBALS['__pf_options']['pixelflow_debug_log_key'] = 'site-consent-unavailable';
    $GLOBALS['__pf_options']['pixelflow_general_options']['forms_debug_enabled'] = 1;
    $_COOKIE['_pf_consent'] = pf_consent_cookie('denied');

    pf_dispatch_form('7');
    $form_log = pf_debug_log_text();
    pf_drop_kept_answer();
    pf_woo(['woo_debug_enabled' => 1])->pf_add_to_cart_hook('line-key', 4242, 1);
    $log = pf_debug_log_text();

    if (substr_count($log, 'SITE CONFIG UNAVAILABLE') < 2) {
        return "log: {$log}";
    }

    return strpos($form_log . $log, PF_API_KEY) === false ? true : 'the key reached the log';
}, $failures, $passes);

// ---------------------------------------------------------------------
// Page views never fetch the configuration; a decision keeps its own source
// ---------------------------------------------------------------------

/** Order lookups the `wp` hook made, and the open orders it may find through the Woo session. */
$GLOBALS['__pf_test_order_lookups'] = 0;
function wc_get_orders($args = [])
{
    $GLOBALS['__pf_test_order_lookups']++;

    return [];
}

/**
 * The buyer's open order, as a storefront page view finds it, and the request's cookies: the
 * visitor id that ties the request to the order and a stale not-required `_pf_consent`.
 */
function pf_open_order_for_page_view(int $id, string $persisted_consent_cookie, string $request_cookie): WC_Order
{
    $order = pf_order($id, $persisted_consent_cookie);
    $GLOBALS['__pf_test_wc']->session->set('order_awaiting_payment', $id);
    $GLOBALS['__pf_test_order_lookups'] = 0;
    $_COOKIE['_pf_uid']                 = 'buyer-visitor';
    $_COOKIE['_pf_consent']             = $request_cookie;

    return $order;
}

/** One storefront page view: a fresh request running the `wp` hook. */
function pf_page_view(): void
{
    pf_new_request();
    $GLOBALS['__pf_http_get'] = [];
    pf_woo()->record_consent_decision_on_open_orders();
}

/** Keeps an answer of the configuration, as an earlier request would have, and starts a new request. */
function pf_keep_config_answer(bool $honor_consent): void
{
    pf_config_says($honor_consent);
    pixelflow_get_site_honor_consent();
    $GLOBALS['__pf_http_get'] = [];
    pf_new_request();
}

/** The state and source recorded on an order's `_pf_cookie__pf_consent`, as "state/source". */
function pf_recorded_decision(WC_Order $order): string
{
    $recorded = pixelflow_decode_consent_cookie((string) $order->get_meta('_pf_cookie__pf_consent', true));

    return $recorded === null ? 'none' : $recorded['state'] . '/' . $recorded['source'];
}

pf_site_case('A page view with a not-required cookie and a cold cache makes no configuration request and records nothing on the open order', function () {
    pf_config_says(true);
    $order = pf_open_order_for_page_view(601, pf_consent_cookie_from('denied', 'cookieyes'), pf_consent_cookie_from('not-required', 'consent_mode_disabled'));

    pf_page_view();

    if (count(pf_config_requests()) !== 0) {
        return 'the page view made ' . count(pf_config_requests()) . ' configuration request(s)';
    }

    return pf_recorded_decision($order) === 'denied/cookieyes'
        ? true
        : 'the open order now records ' . pf_recorded_decision($order);
}, $failures, $passes);

pf_site_case('A page view with a not-required cookie, a WP Consent API refusal and a cold cache makes no configuration request', function () {
    pf_config_says(true);
    $GLOBALS['__pf_test_consent_type']      = 'optin';
    $GLOBALS['__pf_test_marketing_consent'] = false;
    $order = pf_open_order_for_page_view(602, pf_consent_cookie_from('granted', 'cookieyes'), pf_consent_cookie_from('not-required', 'consent_mode_disabled'));

    pf_page_view();

    if (count(pf_config_requests()) !== 0) {
        return 'the page view made ' . count(pf_config_requests()) . ' configuration request(s)';
    }

    // With no kept answer the not-required cookie stands, so there is no decision to record.
    return pf_recorded_decision($order) === 'granted/cookieyes'
        ? true
        : 'the open order now records ' . pf_recorded_decision($order);
}, $failures, $passes);

pf_site_case('A page view with a not-required cookie and a kept answer false makes no request and leaves the order to the purchase hook', function () {
    $order = pf_open_order_for_page_view(603, pf_consent_cookie_from('denied', 'cookieyes'), pf_consent_cookie_from('not-required', 'consent_mode_disabled'));
    pf_keep_config_answer(false);
    $GLOBALS['__pf_test_order_lookups'] = 0;

    pf_page_view();

    if (count(pf_config_requests()) !== 0) {
        return 'the page view made ' . count(pf_config_requests()) . ' configuration request(s)';
    }
    if ($GLOBALS['__pf_test_order_lookups'] !== 0) {
        return 'the page view looked up orders ' . $GLOBALS['__pf_test_order_lookups'] . ' time(s)';
    }

    return pf_recorded_decision($order) === 'denied/cookieyes'
        ? true
        : 'the open order now records ' . pf_recorded_decision($order);
}, $failures, $passes);

pf_site_case('A page view with a granted cookie and a cold cache still records the grant on the open order, without a configuration request', function () {
    pf_config_says(true);
    $order = pf_open_order_for_page_view(604, pf_consent_cookie_from('denied', 'cookieyes'), pf_consent_cookie_from('granted', 'cookieyes'));

    pf_page_view();

    if (count(pf_config_requests()) !== 0) {
        return 'the page view made ' . count(pf_config_requests()) . ' configuration request(s)';
    }

    return pf_recorded_decision($order) === 'granted/cookieyes'
        ? true
        : 'the open order now records ' . pf_recorded_decision($order);
}, $failures, $passes);

pf_site_case('A page view with a stale not-required cookie, a kept answer true and a WP Consent API refusal records the refusal under the API source', function () {
    $GLOBALS['__pf_test_consent_type']      = 'optin';
    $GLOBALS['__pf_test_marketing_consent'] = false;
    $order = pf_open_order_for_page_view(605, pf_consent_cookie_from('granted', 'cookieyes'), pf_consent_cookie_from('not-required', 'consent_mode_disabled'));
    pf_keep_config_answer(true);

    pf_page_view();

    if (count(pf_config_requests()) !== 0) {
        return 'the page view made ' . count(pf_config_requests()) . ' configuration request(s)';
    }

    return pf_recorded_decision($order) === 'denied/api'
        ? true
        : 'the open order now records ' . pf_recorded_decision($order);
}, $failures, $passes);

pf_site_case('A purchase request with a stale not-required cookie, honorConsent true and a WP Consent API refusal records the refusal under the API source', function () {
    pf_config_says(true);
    $GLOBALS['__pf_test_consent_type']      = 'optin';
    $GLOBALS['__pf_test_marketing_consent'] = false;
    $order = pf_open_order_for_page_view(606, pf_consent_cookie_from('granted', 'cookieyes'), pf_consent_cookie_from('not-required', 'consent_mode_disabled'));

    pf_new_request();
    pf_woo()->pf_purchase_hook(606);

    if (pf_event_names() !== []) {
        return 'a Purchase was sent for a buyer the WP Consent API reports as refusing: ' . json_encode(pf_event_names());
    }

    return pf_recorded_decision($order) === 'denied/api'
        ? true
        : 'the order now records ' . pf_recorded_decision($order);
}, $failures, $passes);

pf_forms_finish($failures, $passes);
