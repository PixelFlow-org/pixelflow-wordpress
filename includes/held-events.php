<?php
/**
 * Woo session hold queue for storefront events waiting on an opt-in decision.
 *
 * @package PixelFlow
 */

// Prevent direct access
if ( ! defined('ABSPATH')) {
    exit;
}

/** WC session key for compact held-event recipes. */
const PIXELFLOW_HELD_WOO_EVENTS_SESSION_KEY = 'pf_held_woo_events';

/** Session cookie of event type names so the storefront script can flush on grant. */
const PIXELFLOW_HELD_WOO_EVENTS_COOKIE_NAME = '_pf_held_woo_events';

/** Oldest recipes are dropped past this cap so the Woo session stays small. */
const PIXELFLOW_HELD_WOO_EVENTS_CAP = 20;

/** Storefront events that can wait in the session. Purchase is never queued. */
const PIXELFLOW_HELD_WOO_EVENT_NAMES = [
    'AddToCart',
    'InitiateCheckout',
];

/** Hashed customer keys allowed on a recipe. IP and UA stay request-scoped. */
const PIXELFLOW_HELD_CUSTOMER_KEYS = [
    'em',
    'fn',
    'ln',
    'ph',
    'ct',
    'st',
    'zp',
    'country',
    'external_id',
];

/**
 * Live hold on AddToCart or InitiateCheckout waits in session; Purchase and
 * other reasons still beacon immediately.
 *
 * @param array|null $blocked    Row from pixelflow_resolve_blocked_event_reason()
 * @param string     $event_name Catalog event name
 * @return bool
 */
function pixelflow_should_queue_held_event(?array $blocked, string $event_name): bool
{
    if ($blocked === null || ($blocked['reason'] ?? '') !== 'no_decision') {
        return false;
    }

    return in_array($event_name, PIXELFLOW_HELD_WOO_EVENT_NAMES, true);
}

/**
 * Builds a compact recipe from a Woo payload. Value and hashed PII are kept;
 * identifiers and request-scoped fields are not.
 *
 * @param array $payload      Event payload about to be skipped
 * @param int   $product_id   Parent product id (AddToCart)
 * @param int   $variation_id Variation id when the line is a variation
 * @return array<string, mixed>|null
 */
function pixelflow_held_event_recipe_from_payload(array $payload, int $product_id = 0, int $variation_id = 0): ?array
{
    if ( ! isset($payload['eventData']) || ! is_array($payload['eventData'])) {
        return null;
    }

    $event_data = $payload['eventData'];
    $event_name = isset($event_data['eventName']) ? (string) $event_data['eventName'] : '';
    if ( ! in_array($event_name, PIXELFLOW_HELD_WOO_EVENT_NAMES, true)) {
        return null;
    }

    $event_id = isset($event_data['event_id']) ? trim((string) $event_data['event_id']) : '';
    if ($event_id === '') {
        return null;
    }

    $additional = isset($event_data['additionalData']) && is_array($event_data['additionalData'])
        ? $event_data['additionalData']
        : [];
    $customer = isset($event_data['customerData']) && is_array($event_data['customerData'])
        ? $event_data['customerData']
        : [];

    return [
        'eventName'    => $event_name,
        'event_id'     => $event_id,
        'eventTime'    => isset($event_data['eventTime']) ? (int) $event_data['eventTime'] : time(),
        'product_id'   => max(0, $product_id),
        'variation_id' => max(0, $variation_id),
        'qty'          => pixelflow_held_event_qty_from_additional($additional),
        'value'        => isset($additional['value']) ? (float) $additional['value'] : 0.0,
        'currency'     => pixelflow_held_event_currency_from_additional($additional),
        'contentName'  => isset($additional['contentName']) ? sanitize_text_field((string) $additional['contentName']) : '',
        'numItems'     => isset($additional['num_items']) ? max(0, (int) $additional['num_items']) : null,
        'contents'     => pixelflow_sanitize_held_contents($additional),
        'customerData' => pixelflow_sanitize_held_customer_data($customer),
    ];
}

/**
 * Quantity from contents[0] or InitiateCheckout num_items.
 *
 * @param array $additional additionalData block
 * @return int
 */
function pixelflow_held_event_qty_from_additional(array $additional): int
{
    $contents = isset($additional['contents'][0]) && is_array($additional['contents'][0])
        ? $additional['contents'][0]
        : [];
    if (isset($contents['quantity'])) {
        return max(0, (int) $contents['quantity']);
    }
    if (isset($additional['num_items'])) {
        return max(0, (int) $additional['num_items']);
    }

    return 0;
}

/**
 * Three-letter currency from additionalData, or empty when unknown.
 *
 * @param array $additional additionalData block
 * @return string
 */
function pixelflow_held_event_currency_from_additional(array $additional): string
{
    $currency = isset($additional['currency']) ? strtoupper(trim((string) $additional['currency'])) : '';
    if ($currency === '' || strlen($currency) > 8) {
        return '';
    }

    return $currency;
}

/**
 * Keeps only hashed match keys so a recipe cannot grow into a PII dump.
 *
 * @param array $customer customerData from the skipped payload
 * @return array<string, string>
 */
function pixelflow_sanitize_held_customer_data(array $customer): array
{
    $clean = [];
    foreach (PIXELFLOW_HELD_CUSTOMER_KEYS as $key) {
        if ( ! isset($customer[$key]) || ! is_scalar($customer[$key])) {
            continue;
        }
        $value = sanitize_text_field((string) $customer[$key]);
        if ($value === '' || strlen($value) > 128) {
            continue;
        }
        $clean[$key] = $value;
    }

    return $clean;
}

/**
 * Cap on stored recipes per shopper, adjustable by the site.
 *
 * @return int
 */
function pixelflow_held_woo_events_cap(): int
{
    $cap = (int) apply_filters('pixelflow_held_events_cap', PIXELFLOW_HELD_WOO_EVENTS_CAP);

    return $cap > 0 ? $cap : PIXELFLOW_HELD_WOO_EVENTS_CAP;
}

/**
 * Copies the event's line items onto the recipe.
 *
 * Stored in full: a truncated recipe would silently under-report a wholesale cart,
 * and the flush has no other source for what the shopper had at the time.
 *
 * @param array $additional additionalData of the event being held
 * @return array<int, array<string, mixed>>
 */
function pixelflow_sanitize_held_contents(array $additional): array
{
    if ( ! isset($additional['contents']) || ! is_array($additional['contents'])) {
        return [];
    }

    $lines = [];
    foreach ($additional['contents'] as $line) {
        if ( ! is_array($line) || ! isset($line['id'])) {
            continue;
        }
        $lines[] = [
            'id'         => sanitize_text_field((string) $line['id']),
            'quantity'   => isset($line['quantity']) ? max(0, (int) $line['quantity']) : 0,
            'item_price' => isset($line['item_price']) ? (float) $line['item_price'] : 0.0,
        ];
    }

    return $lines;
}

/**
 * Rebuilds additionalData from a stored recipe alone.
 *
 * The cart and the catalogue are deliberately not consulted: the flushed event
 * replays the recipe's own `event_id` and `eventTime`, so its contents have to
 * describe that same moment rather than the state at flush time.
 *
 * @param array $recipe Stored recipe
 * @return array
 */
function pixelflow_held_recipe_additional_data(array $recipe): array
{
    $additional = [
        'contentType' => 'product',
        'currency'    => (string) ($recipe['currency'] ?? '') !== '' ? (string) $recipe['currency'] : 'USD',
        'value'       => (float) ($recipe['value'] ?? 0),
    ];

    $content_name = isset($recipe['contentName']) ? (string) $recipe['contentName'] : '';
    if ($content_name !== '') {
        $additional['contentName'] = $content_name;
    }

    if (isset($recipe['numItems']) && $recipe['numItems'] !== null) {
        $additional['num_items'] = max(0, (int) $recipe['numItems']);
    }

    $contents = isset($recipe['contents']) && is_array($recipe['contents']) ? $recipe['contents'] : [];
    if ($contents !== []) {
        $additional['contents'] = $contents;
    }

    return $additional;
}

/**
 * What to do with a non-empty hold queue given the current cookies.
 *
 * Where the cookies say keep, deny or abandon, a Site whose Consent mode is disabled sends.
 *
 * @param string|null $consent_cookie_raw Saved `_pf_consent` when resolving off-request
 * @param string|null $no_decision_raw    Saved hold cookie when resolving off-request
 * @param string|null $bypass_source      Out: cookie|server when the queue is sent only because the
 *                                        Site's Consent mode is disabled, else null
 * @return string keep|send|deny|abandon
 */
function pixelflow_held_events_disposition(?string $consent_cookie_raw = null, ?string $no_decision_raw = null, ?string &$bypass_source = null): string
{
    $bypass_source = null;
    $consent       = pixelflow_resolve_event_consent_block($consent_cookie_raw);

    if (pixelflow_has_no_consent_decision_hold($no_decision_raw)) {
        $disposition = 'keep';
    } elseif ($consent !== null && ($consent['state'] ?? '') === 'denied') {
        $disposition = 'deny';
    } elseif ($consent !== null && (($consent['state'] ?? '') === 'granted' || pixelflow_is_consent_not_required($consent))) {
        return 'send';
    } else {
        $disposition = 'abandon';
    }

    $bypass_source = pixelflow_consent_mode_disabled_source($consent);

    return $bypass_source !== null ? 'send' : $disposition;
}

/**
 * Appends a recipe to the Woo session and mirrors event names to a JS-readable cookie.
 *
 * @param array $recipe Compact recipe from pixelflow_held_event_recipe_from_payload()
 * @return bool True when the recipe was stored; false when no Woo session exists
 */
function pixelflow_enqueue_held_woo_event(array $recipe): bool
{
    $session = pixelflow_woo_session();
    if ($session === null) {
        return false;
    }

    $cap     = pixelflow_held_woo_events_cap();
    $queue   = pixelflow_get_held_woo_events();
    $queue[] = $recipe;
    if (count($queue) > $cap) {
        $queue = array_slice($queue, -1 * $cap);
    }

    $session->set(PIXELFLOW_HELD_WOO_EVENTS_SESSION_KEY, array_values($queue));
    pixelflow_sync_held_events_cookie($queue);

    return true;
}

/**
 * Recipes waiting in the Woo session.
 *
 * @return array<int, array<string, mixed>>
 */
function pixelflow_get_held_woo_events(): array
{
    $session = pixelflow_woo_session();
    if ($session === null) {
        return [];
    }

    $raw = $session->get(PIXELFLOW_HELD_WOO_EVENTS_SESSION_KEY);
    if ( ! is_array($raw)) {
        return [];
    }

    $queue = [];
    foreach ($raw as $row) {
        if (is_array($row) && isset($row['eventName'], $row['event_id'])) {
            $queue[] = $row;
        }
    }

    return $queue;
}

/**
 * Drops the session queue and the event-name cookie.
 *
 * @return void
 */
function pixelflow_clear_held_woo_events(): void
{
    $session = pixelflow_woo_session();
    if ($session !== null) {
        $session->set(PIXELFLOW_HELD_WOO_EVENTS_SESSION_KEY, []);
        // Persisted here rather than left to WooCommerce's `shutdown` save. The
        // caller clears the queue and only then dispatches it, so waiting for
        // shutdown leaves the whole dispatch inside a window where another request
        // still reads the old queue and sends the same recipes again — and where a
        // fatal error mid-dispatch would resurrect all of them.
        if (method_exists($session, 'save_data')) {
            $session->save_data();
        }
    }
    pixelflow_sync_held_events_cookie([]);
}

/**
 * Event type names currently queued, for anonymous blocked-event rows.
 *
 * @param array<int, array<string, mixed>> $queue Held recipes
 * @return array<int, string>
 */
function pixelflow_held_event_names(array $queue): array
{
    $names = [];
    foreach ($queue as $row) {
        $name = isset($row['eventName']) ? (string) $row['eventName'] : '';
        if ($name !== '') {
            $names[] = $name;
        }
    }

    return $names;
}

/**
 * Woo session handler when cart session is available.
 *
 * @return object|null Object with get() and set()
 */
function pixelflow_woo_session(): ?object
{
    if ( ! function_exists('WC')) {
        return null;
    }

    $wc = WC();
    if ( ! is_object($wc) || ! isset($wc->session) || ! is_object($wc->session)) {
        return null;
    }
    if ( ! method_exists($wc->session, 'get') || ! method_exists($wc->session, 'set')) {
        return null;
    }

    return $wc->session;
}

/**
 * Writes the anonymous event-name cookie the storefront script polls.
 *
 * @param array<int, array<string, mixed>> $queue Held recipes
 * @return void
 */
function pixelflow_sync_held_events_cookie(array $queue): void
{
    $names = pixelflow_held_event_names($queue);
    $value = $names === [] ? '' : (string) wp_json_encode($names);
    $path  = defined('COOKIEPATH') && COOKIEPATH !== '' ? COOKIEPATH : '/';
    $secure = function_exists('is_ssl') ? is_ssl() : false;
    $expires = $value === '' ? time() - 3600 : 0;

    if ( ! headers_sent()) {
        setcookie(
            PIXELFLOW_HELD_WOO_EVENTS_COOKIE_NAME,
            $value,
            [
                'expires'  => $expires,
                'path'     => $path,
                'secure'   => $secure,
                'httponly' => false,
                'samesite' => 'Lax',
            ]
        );
    }

    if ($value === '') {
        unset($_COOKIE[PIXELFLOW_HELD_WOO_EVENTS_COOKIE_NAME]);
        return;
    }

    $_COOKIE[PIXELFLOW_HELD_WOO_EVENTS_COOKIE_NAME] = $value;
}
