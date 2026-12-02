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
 * Whether the Site honours consent, per its PixelFlow configuration.
 *
 * @return bool|null False when Consent mode is disabled; null when unknown (no credentials, or
 *                   no usable answer), which callers treat as "honour consent"
 */
function pixelflow_get_site_honor_consent(): ?bool
{
    $params  = get_option('pixelflow_script_params', []);
    $site_id = is_array($params) && isset($params['siteExternalId']) ? trim((string) $params['siteExternalId']) : '';
    $api_key = is_array($params) && isset($params['apiKey']) ? trim((string) $params['apiKey']) : '';
    if ($site_id === '' || $api_key === '') {
        return null;
    }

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
 * Why consent does not gate server events, or null when it does.
 *
 * A not-required decision (the cookie, live or saved on the order) answers without a request;
 * otherwise the site configuration is asked. Callers ask only when a hold or a denial would
 * block, so events consent does not block never cost a request.
 *
 * @param array|null $decision Resolved consent decision of the event
 * @return string|null cookie|server
 */
function pixelflow_consent_mode_disabled_source(?array $decision): ?string
{
    if (pixelflow_is_consent_not_required($decision)) {
        return 'cookie';
    }

    return pixelflow_get_site_honor_consent() === false ? 'server' : null;
}

/**
 * Whether the Site's Consent mode is disabled: the single question every gate asks.
 *
 * @param array|null $decision Resolved consent decision of the event
 * @return bool
 */
function pixelflow_consent_mode_disabled(?array $decision): bool
{
    return pixelflow_consent_mode_disabled_source($decision) !== null;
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
