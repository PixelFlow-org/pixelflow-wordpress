<?php
/**
 * The PixelFlow site configuration, as far as the plugin needs it: whether the Site honours
 * consent (the dashboard's Consent mode switch).
 *
 * @package PixelFlow
 */

// Prevent direct access
if ( ! defined('ABSPATH')) {
    exit;
}

/** Transient name prefix; the Site's external id is hashed into the rest. */
const PIXELFLOW_SITE_CONSENT_MODE_TRANSIENT_PREFIX = 'pixelflow_site_consent_mode_';

/** Seconds a usable answer is kept: the longest a dashboard change takes to reach server events. */
const PIXELFLOW_SITE_CONSENT_MODE_TTL = 300;

/** Seconds a failed read is kept, so an outage is not hammered and a recovery is seen quickly. */
const PIXELFLOW_SITE_CONSENT_MODE_FAILURE_TTL = 60;

/** Longest the request may take: it runs inside a visitor's request. */
const PIXELFLOW_SITE_CONSENT_MODE_MAX_TIMEOUT = 3;

/**
 * The answers read during this request, by Site id.
 *
 * @return array<string, bool|null>
 */
function &pixelflow_site_config_memo(): array
{
    static $memo = [];

    return $memo;
}

/**
 * Forgets the copy kept for this request. Tests stand for several requests in one process.
 *
 * @return void
 */
function pixelflow_reset_site_config_cache(): void
{
    $memo = &pixelflow_site_config_memo();
    $memo = [];
}

/**
 * Drops what is kept for a Site, here and in the transient.
 *
 * @param string $site_id Site external id
 * @return void
 */
function pixelflow_forget_site_config(string $site_id): void
{
    if ($site_id === '') {
        return;
    }

    delete_transient(PIXELFLOW_SITE_CONSENT_MODE_TRANSIENT_PREFIX . md5($site_id));
    pixelflow_reset_site_config_cache();
}

/**
 * Reads honorConsent from the site configuration.
 *
 * @param string $api_url API origin
 * @param string $site_id Site external id
 * @param string $api_key Site API key
 * @return bool|null Null for anything but HTTP 200 with a JSON object whose honorConsent is a boolean
 */
function pixelflow_fetch_site_honor_consent(string $api_url, string $site_id, string $api_key): ?bool
{
    $timeout = (int) apply_filters('pixelflow_request_timeout', 5, $site_id);
    $timeout = $timeout > 0 ? min($timeout, PIXELFLOW_SITE_CONSENT_MODE_MAX_TIMEOUT) : PIXELFLOW_SITE_CONSENT_MODE_MAX_TIMEOUT;

    $response = wp_remote_get(
        rtrim($api_url, '/') . '/site/config/' . rawurlencode($site_id),
        [
            'timeout'     => $timeout,
            'sslverify'   => true,
            'redirection' => 0,
            'headers'     => ['api-key' => $api_key],
        ]
    );

    if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
        return null;
    }

    $body = json_decode((string) wp_remote_retrieve_body($response), true);

    return is_array($body) && isset($body['honorConsent']) && is_bool($body['honorConsent'])
        ? $body['honorConsent']
        : null;
}

/**
 * The Site id and API key stored by the plugin.
 *
 * @return array{site_id: string, api_key: string}|null Null when either is missing
 */
function pixelflow_site_config_credentials(): ?array
{
    $params  = get_option('pixelflow_script_params', []);
    $site_id = is_array($params) && isset($params['siteExternalId']) ? trim((string) $params['siteExternalId']) : '';
    $api_key = is_array($params) && isset($params['apiKey']) ? trim((string) $params['apiKey']) : '';
    if ($site_id === '' || $api_key === '') {
        return null;
    }

    return ['site_id' => $site_id, 'api_key' => $api_key];
}

/**
 * Whether the Site honours consent, per its PixelFlow configuration.
 *
 * With `$fetch` false it only reads an answer already kept (this request's copy, then the
 * transient) and never makes the request; with none kept it answers null. Page views ask this
 * way, so a remote read never stalls one.
 *
 * @param bool $fetch False to read only what is already kept
 * @return bool|null False when Consent mode is disabled; null when unknown (no credentials, no
 *                   usable answer, or, without `$fetch`, none kept), which callers treat as
 *                   "honour consent"
 */
function pixelflow_get_site_honor_consent(bool $fetch = true): ?bool
{
    $credentials = pixelflow_site_config_credentials();
    if ($credentials === null) {
        return null;
    }
    $site_id = $credentials['site_id'];
    $api_key = $credentials['api_key'];

    $memo = &pixelflow_site_config_memo();
    if (array_key_exists($site_id, $memo)) {
        return $memo[$site_id];
    }

    $name = PIXELFLOW_SITE_CONSENT_MODE_TRANSIENT_PREFIX . md5($site_id);
    $kept = get_transient($name);
    if (is_array($kept) && array_key_exists('honor', $kept) && ($kept['honor'] === null || is_bool($kept['honor']))) {
        $memo[$site_id] = $kept['honor'];

        return $memo[$site_id];
    }

    if ( ! $fetch) {
        return null;
    }

    $api_url = pixelflow_config()['api_url'] ?? '';
    if ($api_url === '') {
        return null;
    }

    $honor = pixelflow_fetch_site_honor_consent($api_url, $site_id, $api_key);
    set_transient(
        $name,
        ['honor' => $honor],
        $honor === null ? PIXELFLOW_SITE_CONSENT_MODE_FAILURE_TTL : PIXELFLOW_SITE_CONSENT_MODE_TTL
    );
    $memo[$site_id] = $honor;

    return $honor;
}

/**
 * Whether this request has already asked for the site configuration and got no usable answer.
 *
 * Reads only what the request kept, so a debug-log call site can ask it without a request of its
 * own. The configuration client has no logger; the callers that know the event log this line.
 *
 * @return bool
 */
function pixelflow_site_config_was_unavailable(): bool
{
    $credentials = pixelflow_site_config_credentials();
    if ($credentials === null) {
        return false;
    }

    $memo = &pixelflow_site_config_memo();

    return array_key_exists($credentials['site_id'], $memo) && $memo[$credentials['site_id']] === null;
}

/**
 * Whether a not-required decision (the cookie, live or saved on the order) is in force.
 *
 * It is, unless the site configuration reports honorConsent true: a known true outranks the
 * cookie, which is then a leftover from a time Consent mode was off. A false or unknown answer
 * leaves the cookie standing.
 *
 * @param array|null $decision Resolved consent decision of the event
 * @param bool       $fetch    False to consult only a configuration answer already kept (page views)
 * @return bool
 */
function pixelflow_not_required_decision_applies(?array $decision, bool $fetch = true): bool
{
    return pixelflow_is_consent_not_required($decision) && pixelflow_get_site_honor_consent($fetch) !== true;
}

/**
 * Why consent does not gate server events, or null when it does. The one predicate the gates ask.
 *
 * Consent mode is disabled when the configuration reports honorConsent false, or when the
 * decision is not-required and the configuration does not report honorConsent true. Callers ask
 * only when a hold or a denial would block, so an event consent does not block costs no
 * configuration read of its own. (A not-required cookie makes the decision resolver read it
 * already; see pixelflow_decision_in_force().)
 *
 * @param array|null $decision Resolved consent decision of the event
 * @return string|null cookie|server
 */
function pixelflow_consent_mode_disabled_source(?array $decision): ?string
{
    if (pixelflow_not_required_decision_applies($decision)) {
        return 'cookie';
    }

    return pixelflow_get_site_honor_consent() === false ? 'server' : null;
}

/**
 * Stamps the consent block of an event the gate let through because Consent mode is disabled,
 * replacing a denied or unknown block: it records why the event was sent.
 *
 * @param array $payload Event payload
 * @return void
 */
function pixelflow_stamp_consent_mode_disabled(array &$payload): void
{
    if ( ! isset($payload['eventData']) || ! is_array($payload['eventData'])) {
        return;
    }

    $payload['eventData']['consent'] = [
        'state'     => PIXELFLOW_CONSENT_STATE_NOT_REQUIRED,
        'source'    => PIXELFLOW_CONSENT_SOURCE_MODE_DISABLED,
        'timestamp' => time(),
    ];
}
