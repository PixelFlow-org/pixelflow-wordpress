<?php
/**
 * Consent resolution for server-side WooCommerce events (WP Consent API + cookie fallback).
 *
 * @package PixelFlow
 */

// Prevent direct access
if ( ! defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/site-config.php';

/** First-party consent-state cookie name (matches script CONSENT_COOKIE_NAME). */
const PIXELFLOW_CONSENT_COOKIE_NAME = '_pf_consent';

/** Session hold cookie the script writes while an opt-in banner is unanswered. */
const PIXELFLOW_NO_CONSENT_DECISION_COOKIE_NAME = '_pf_no_consent_decision';

/** Session cookie: detected CMP/GCM/API source while no grant/deny exists yet. */
const PIXELFLOW_CONSENT_SOURCE_COOKIE_NAME = '_pf_consent_source';

/** Literal value that means "do not send server events yet". Any other value is ignored. */
const PIXELFLOW_NO_CONSENT_DECISION_COOKIE_VALUE = 'true';

/** Cookie state the script writes while the Site's Consent mode is disabled. */
const PIXELFLOW_CONSENT_STATE_NOT_REQUIRED = 'not-required';

/** The only source a not-required state may carry. */
const PIXELFLOW_CONSENT_SOURCE_MODE_DISABLED = 'consent_mode_disabled';

/** Consent sources accepted by the PixelFlow API ingest contract. */
const PIXELFLOW_CONSENT_SOURCES = [
    'gcm',
    'cookieyes',
    'cookiebot',
    'complianz',
    'squarespace',
    'onetrust',
    'api',
    'gpc',
    'cache',
    'consent_mode_disabled',
];

/**
 * Registers PixelFlow as a WP Consent API consumer on plugins_loaded.
 *
 * @return void
 */
function pixelflow_register_wp_consent_api_consumer(): void
{
    $plugin = PIXELFLOW_PLUGIN_BASENAME;
    add_filter("wp_consent_api_registered_{$plugin}", '__return_true');
}

/**
 * Declares the consent-state cookie to the WP Consent API cookie register.
 *
 * Runs on init, not on plugins_loaded: the strings below are translated, and
 * WordPress 6.7+ reports translation loading before init as _doing_it_wrong.
 *
 * @return void
 */
function pixelflow_register_consent_cookie_info(): void
{
    if (function_exists('wp_add_cookie_info')) {
        wp_add_cookie_info(
            PIXELFLOW_CONSENT_COOKIE_NAME,
            'PixelFlow',
            'marketing',
            __('183 days', 'pixelflow'),
            __('Stores the visitor consent decision for PixelFlow tracking (no visitor identifiers).', 'pixelflow'),
            '',
            false,
            false,
            'HTTP'
        );
        wp_add_cookie_info(
            PIXELFLOW_NO_CONSENT_DECISION_COOKIE_NAME,
            'PixelFlow',
            'functional',
            __('Session', 'pixelflow'),
            __('Coordinates a hold on server-side events while a consent banner is unanswered (no visitor identifiers).', 'pixelflow'),
            '',
            false,
            false,
            'HTTP'
        );
        wp_add_cookie_info(
            PIXELFLOW_CONSENT_SOURCE_COOKIE_NAME,
            'PixelFlow',
            'functional',
            __('Session', 'pixelflow'),
            __('Names the consent banner PixelFlow detected while no accept/decline exists yet (source only, no visitor identifiers).', 'pixelflow'),
            '',
            false,
            false,
            'HTTP'
        );
        if (defined('PIXELFLOW_HELD_FORM_EVENTS_COOKIE_NAME')) {
            wp_add_cookie_info(
                PIXELFLOW_HELD_FORM_EVENTS_COOKIE_NAME,
                'PixelFlow',
                'functional',
                __('48 hours', 'pixelflow'),
                __('Keeps form submissions made before a consent decision until the visitor decides (a random token, no visitor identifiers).', 'pixelflow'),
                '',
                false,
                false,
                'HTTP'
            );
        }
        if (defined('PIXELFLOW_HELD_WOO_EVENTS_COOKIE_NAME')) {
            wp_add_cookie_info(
                PIXELFLOW_HELD_WOO_EVENTS_COOKIE_NAME,
                'PixelFlow',
                'functional',
                __('Session', 'pixelflow'),
                __('Lists WooCommerce event types waiting for a consent decision (event names only, no visitor identifiers).', 'pixelflow'),
                '',
                false,
                false,
                'HTTP'
            );
        }
    }
}

/**
 * Returns the visitor's consent decision from the live cookie on this request.
 *
 * Its presence is what tells a server-side event that the visitor is actually
 * here: background requests (cron, order-status changes, gateway callbacks)
 * carry no cookies at all.
 *
 * @return array{state: string, source: string, timestamp: int}|null
 */
function pixelflow_get_live_consent_cookie_decision(): ?array
{
    if ( ! isset($_COOKIE[PIXELFLOW_CONSENT_COOKIE_NAME]) || ! is_string($_COOKIE[PIXELFLOW_CONSENT_COOKIE_NAME])) {
        return null;
    }

    $raw = wp_unslash($_COOKIE[PIXELFLOW_CONSENT_COOKIE_NAME]); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded and field-sanitized in pixelflow_decode_consent_cookie()

    return pixelflow_decode_consent_cookie($raw);
}

/**
 * Encodes a decision back into the `_pf_consent` cookie format the order meta carries.
 *
 * The decision a request resolves and the raw cookie it arrived with are not always
 * the same value: the WP Consent API answers from the CMP's own cookie, which the
 * tracking script mirrors into `_pf_consent` a moment later. Persisting the decision
 * rather than the cookie is what keeps a withdrawal from being recorded as the grant
 * it replaced.
 *
 * @param array{state: string, source: string, timestamp: int} $decision Resolved decision
 * @return string Base64 cookie value, or '' when the decision cannot be represented
 */
function pixelflow_encode_consent_cookie(array $decision): string
{
    $state  = isset($decision['state']) ? (string) $decision['state'] : '';
    $source = isset($decision['source']) ? (string) $decision['source'] : '';
    if ( ! pixelflow_is_recordable_consent_state($state, $source)) {
        return '';
    }

    $encoded = wp_json_encode([
        's'   => $state,
        't'   => isset($decision['timestamp']) ? (int) $decision['timestamp'] : 0,
        'src' => $source,
        'v'   => 1,
    ]);

    return is_string($encoded) ? base64_encode($encoded) : '';
}

/**
 * Whether a CMP has registered a consent type via the WP Consent API.
 *
 * @return bool
 */
function pixelflow_is_wp_consent_api_active(): bool
{
    return function_exists('wp_get_consent_type') && wp_get_consent_type() !== '';
}

/**
 * Maps WP Consent API marketing category to the ingest consent block.
 *
 * @param bool $fetch False to consult only a site configuration answer already kept (page views)
 * @return array{state: string, source: string, timestamp: int}|null
 */
function pixelflow_get_consent_from_wp_api(bool $fetch = true): ?array
{
    if ( ! function_exists('wp_has_consent') || ! pixelflow_is_wp_consent_api_active()) {
        return null;
    }

    // wp_has_consent() answers from the current request's cookies and has no
    // "unknown" return: with an opt-in consent type and no visitor present it
    // reports false, which is absence of data rather than a refusal. Only speak
    // for a visitor whose own decision is on this request.
    $live = pixelflow_get_live_consent_cookie_decision();
    if ($live === null) {
        return null;
    }

    // A Site with Consent mode disabled ignores every CMP answer, this one included. A not-required
    // cookie the configuration contradicts (honorConsent true) is only a leftover: the CMP speaks.
    if (pixelflow_not_required_decision_applies($live, $fetch)) {
        return null;
    }

    $granted = wp_has_consent('marketing');

    return [
        'state'     => $granted ? 'granted' : 'denied',
        'source'    => 'api',
        'timestamp' => $live['timestamp'],
    ];
}

/**
 * Validates a consent source string against the API ingest enum.
 *
 * @param string $source Wire source value
 * @return bool
 */
function pixelflow_is_valid_consent_source(string $source): bool
{
    return in_array($source, PIXELFLOW_CONSENT_SOURCES, true);
}

/**
 * Whether a state/source pair may live in the consent cookie or the order meta.
 *
 * A not-required state is accepted only from the Consent mode switch, so a
 * hand-made cookie cannot claim it under a CMP's name.
 *
 * @param string $state  Decision state
 * @param string $source Decision source
 * @return bool
 */
function pixelflow_is_recordable_consent_state(string $state, string $source): bool
{
    if ( ! pixelflow_is_valid_consent_source($source)) {
        return false;
    }
    if ($state === PIXELFLOW_CONSENT_STATE_NOT_REQUIRED) {
        return $source === PIXELFLOW_CONSENT_SOURCE_MODE_DISABLED;
    }

    return $state === 'granted' || $state === 'denied';
}

/**
 * Whether a decision says the Site has Consent mode disabled, so nothing waits on consent.
 *
 * @param array|null $decision Decoded decision, or null
 * @return bool
 */
function pixelflow_is_consent_not_required(?array $decision): bool
{
    return $decision !== null && ($decision['state'] ?? '') === PIXELFLOW_CONSENT_STATE_NOT_REQUIRED;
}

/**
 * Decodes a consent-state cookie value; rejects payloads carrying visitor identifiers.
 *
 * @param string $value Raw cookie value (base64 JSON)
 * @return array{state: string, source: string, timestamp: int}|null
 */
function pixelflow_decode_consent_cookie(string $value): ?array
{
    $value = trim($value);
    if ($value === '') {
        return null;
    }

    $decoded_json = base64_decode($value, true);
    if ($decoded_json === false) {
        return null;
    }

    $parsed = json_decode($decoded_json, true);
    if ( ! is_array($parsed)) {
        return null;
    }

    $visitor_id_keys = ['visitorId', 'visitor_id', 'uid', 'userId', 'user_id'];
    foreach ($visitor_id_keys as $key) {
        if (array_key_exists($key, $parsed)) {
            return null;
        }
    }

    $state           = $parsed['s'] ?? $parsed['state'] ?? null;
    $timestamp       = $parsed['t'] ?? $parsed['timestamp'] ?? null;
    $source          = $parsed['src'] ?? $parsed['source'] ?? null;
    $policy_version  = $parsed['v'] ?? $parsed['policyVersion'] ?? null;

    if ( ! is_string($state) || ! is_string($source) || ! pixelflow_is_recordable_consent_state($state, $source)) {
        return null;
    }
    if ( ! is_numeric($timestamp) || ! is_finite((float) $timestamp)) {
        return null;
    }
    if ( ! is_numeric($policy_version) || ! is_finite((float) $policy_version)) {
        return null;
    }

    return [
        'state'     => $state,
        'source'    => $source,
        'timestamp' => (int) $timestamp,
    ];
}

/**
 * A decision as the gates see it: a not-required one the site configuration contradicts
 * (honorConsent true) supplies no decision, and the visitor's other signals apply as before.
 *
 * Only a not-required decision asks the site configuration (cached; see site-config.php), so
 * it is the one decision that costs a read on a cold cache.
 *
 * @param array|null $decision Decoded decision, or null
 * @param bool       $fetch    False to consult only a configuration answer already kept (page views)
 * @return array|null
 */
function pixelflow_decision_in_force(?array $decision, bool $fetch = true): ?array
{
    if (pixelflow_is_consent_not_required($decision) && ! pixelflow_not_required_decision_applies($decision, $fetch)) {
        return null;
    }

    return $decision;
}

/**
 * Live marketing decision on this request (WP Consent API, then the consent cookie).
 *
 * A not-required cookie makes this ask the site configuration, which can mean a request on a cold
 * cache. Page views pass `$fetch` false: they read only an answer already kept, and with none
 * kept the cookie stands.
 *
 * @param bool $fetch False to consult only a configuration answer already kept (page views)
 * @return array{state: string, source: string, timestamp: int}|null
 */
function pixelflow_live_consent_decision(bool $fetch = true): ?array
{
    $from_wp = pixelflow_get_consent_from_wp_api($fetch);
    if ($from_wp !== null) {
        return $from_wp;
    }

    return pixelflow_decision_in_force(pixelflow_get_live_consent_cookie_decision(), $fetch);
}

/**
 * Resolves consent for a server-side event: live request first, then order-meta override.
 *
 * The buyer's own decision on this request wins in both directions, so a grant on
 * the thank-you page sends a held purchase and a withdrawal there stops one. When
 * the request is not the buyer's, `$allow_live` is false and only the decision
 * persisted with the order is consulted.
 *
 * @param string|null $cookie_raw_override Saved cookie from order meta for async purchase hooks
 * @param bool        $allow_live          False for an order-scoped event in a request that is not the buyer's
 * @return array{state: string, source: string, timestamp: int}|null
 */
function pixelflow_resolve_event_consent_block(?string $cookie_raw_override = null, bool $allow_live = true): ?array
{
    if ($allow_live) {
        $live = pixelflow_live_consent_decision();
        if ($live !== null) {
            return $live;
        }
    }

    if ($cookie_raw_override !== null && $cookie_raw_override !== '') {
        return pixelflow_decision_in_force(pixelflow_decode_consent_cookie($cookie_raw_override));
    }

    return null;
}

/**
 * Reads the session CMP-source cookie (live or persisted on the order).
 *
 * @param string|null $raw_override Saved `_pf_consent_source` from order meta
 * @return string|null Allow-listed source, or null when absent
 */
function pixelflow_get_consent_source_from_cookie(?string $raw_override = null): ?string
{
    $raw = null;
    if ($raw_override !== null && $raw_override !== '') {
        $raw = $raw_override;
    } elseif (isset($_COOKIE[PIXELFLOW_CONSENT_SOURCE_COOKIE_NAME]) && is_string($_COOKIE[PIXELFLOW_CONSENT_SOURCE_COOKIE_NAME])) {
        $raw = sanitize_text_field(wp_unslash($_COOKIE[PIXELFLOW_CONSENT_SOURCE_COOKIE_NAME]));
    }

    if ( ! is_string($raw)) {
        return null;
    }

    $source = sanitize_text_field($raw);
    if ($source === '' || ! pixelflow_is_valid_consent_source($source)) {
        return null;
    }

    return $source;
}

/**
 * Unknown consent block when a CMP was detected but no grant/deny exists yet.
 *
 * @param string|null $source_raw_override Saved `_pf_consent_source` from order meta
 * @return array{state: string, source: string}|null
 */
function pixelflow_unknown_consent_block_from_source(?string $source_raw_override = null): ?array
{
    $source = pixelflow_get_consent_source_from_cookie($source_raw_override);
    if ($source === null) {
        return null;
    }

    return [
        'state'  => 'unknown',
        'source' => $source,
    ];
}

/**
 * Appends the optional consent block to an event payload when a decision is knowable,
 * or when a detected CMP source is present without a grant/deny yet.
 *
 * @param array       $payload              Event payload passed by reference
 * @param string|null $cookie_raw_override  Saved consent cookie from order meta
 * @param string|null $source_raw_override  Saved `_pf_consent_source` from order meta
 * @param bool        $allow_live           False for an order-scoped event in a request that is not the buyer's
 * @return void
 */
function pixelflow_append_consent_to_payload(array &$payload, ?string $cookie_raw_override = null, ?string $source_raw_override = null, bool $allow_live = true): void
{
    if ( ! isset($payload['eventData']) || ! is_array($payload['eventData'])) {
        return;
    }

    $consent = pixelflow_resolve_event_consent_block($cookie_raw_override, $allow_live);
    if ($consent === null) {
        $consent = pixelflow_unknown_consent_block_from_source($source_raw_override);
    }
    if ($consent === null) {
        return;
    }

    $payload['eventData']['consent'] = $consent;
}

/**
 * Whether the hold cookie (live or persisted on the order) is the literal true value.
 * A live grant on this request wins so thank-you can send after a held checkout. A live
 * not-required wins too: a Site with Consent mode disabled never waits on consent.
 *
 * @param string|null $raw_override Saved `_pf_no_consent_decision` from order meta
 * @param bool        $allow_live   False for an order-scoped event in a request that is not the buyer's
 * @return bool
 */
function pixelflow_has_no_consent_decision_hold(?string $raw_override = null, bool $allow_live = true): bool
{
    if ($allow_live) {
        $live = pixelflow_live_consent_decision();
        if ($live !== null && (($live['state'] ?? '') === 'granted' || pixelflow_is_consent_not_required($live))) {
            return false;
        }
    }

    $raw = null;
    if ($raw_override !== null && $raw_override !== '') {
        $raw = $raw_override;
    } elseif (isset($_COOKIE[PIXELFLOW_NO_CONSENT_DECISION_COOKIE_NAME]) && is_string($_COOKIE[PIXELFLOW_NO_CONSENT_DECISION_COOKIE_NAME])) {
        $raw = wp_unslash($_COOKIE[PIXELFLOW_NO_CONSENT_DECISION_COOKIE_NAME]); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared byte-exact to a literal below; sanitizing first would widen what counts as a match
    }

    if ( ! is_string($raw)) {
        return false;
    }

    return $raw === PIXELFLOW_NO_CONSENT_DECISION_COOKIE_VALUE;
}

/**
 * Whether the current request belongs to the shopper who placed this order.
 *
 * Any one signal is enough. `_pf_uid` carries most of the weight: it survives a
 * gateway redirect, a session regeneration and a login, and it is already stored
 * on every order, so the predicate also answers for orders that predate it. A
 * request matching nothing is a stranger's, and the order's own decision stands.
 *
 * @param WC_Order|object $order Order to test the current request against
 * @return bool
 */
function pixelflow_request_owns_order($order): bool
{
    if ( ! is_object($order) || ! method_exists($order, 'get_meta')) {
        return false;
    }

    $order_uid = $order->get_meta('_pf_cookie__pf_uid', true);
    if (is_string($order_uid) && $order_uid !== ''
        && isset($_COOKIE['_pf_uid']) && is_string($_COOKIE['_pf_uid'])) {
        $live_uid = sanitize_text_field(wp_unslash($_COOKIE['_pf_uid']));
        if ($live_uid !== '' && hash_equals($order_uid, $live_uid)) {
            return true;
        }
    }

    if (method_exists($order, 'get_customer_id') && function_exists('get_current_user_id')) {
        $customer_id = (int) $order->get_customer_id();
        if ($customer_id > 0 && $customer_id === (int) get_current_user_id()) {
            return true;
        }
    }

    $session = function_exists('pixelflow_woo_session') ? pixelflow_woo_session() : null;
    if ($session === null) {
        return false;
    }

    $order_id = method_exists($order, 'get_id') ? (int) $order->get_id() : 0;
    if ($order_id > 0 && (int) $session->get('order_awaiting_payment') === $order_id) {
        return true;
    }

    $stored = $order->get_meta('_pf_session_customer_id', true);
    if (is_string($stored) && $stored !== '' && method_exists($session, 'get_customer_id')) {
        $current = (string) $session->get_customer_id();
        if ($current !== '' && hash_equals($stored, $current)) {
            return true;
        }
    }

    return false;
}
