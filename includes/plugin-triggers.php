<?php
/**
 * The report of what the plugin tracks, sent to PixelFlow so the dashboard lists it as System
 * triggers and warns a merchant before they add a second trigger for an event the plugin
 * already sends.
 *
 * The report is a full statement, never a change list: each one replaces the previous one for
 * the Site, and an empty one clears it.
 *
 * @package PixelFlow
 */

// Prevent direct access
if ( ! defined('ABSPATH')) {
    exit;
}

/** The WooCommerce events the plugin sends, with the setting that switches each one off. */
const PIXELFLOW_PLUGIN_TRIGGERS_WOO_EVENTS = [
    'AddToCart'        => 'woo_disable_add_to_cart',
    'InitiateCheckout' => 'woo_disable_initiate_checkout',
    'Purchase'         => 'woo_disable_purchase',
];

/** Most forms one report carries; the API refuses more. */
const PIXELFLOW_PLUGIN_TRIGGERS_MAX_FORMS = 100;

/** Longest form title one report carries; the API cuts it there too. */
const PIXELFLOW_PLUGIN_TRIGGERS_MAX_TITLE = 120;

/** Longest a send waits for the API's answer. */
const PIXELFLOW_PLUGIN_TRIGGERS_TIMEOUT = 3;

/** The plugin version whose update already left the report owed (autoloaded). */
const PIXELFLOW_PLUGIN_TRIGGERS_VERSION_OPTION = 'pixelflow_plugin_triggers_version';

/** The single WP-Cron event that sends what is owed after a plugin update. */
const PIXELFLOW_PLUGIN_TRIGGERS_SEND_HOOK = 'pixelflow_plugin_triggers_send';

/**
 * Seconds a failed attempt to send what is owed waits before the next one. Without the wait an
 * API that is down or keeps refusing costs every WP admin request, heartbeats included, a send.
 */
const PIXELFLOW_PLUGIN_TRIGGERS_RETRY_WAIT = 300;

/**
 * Answers to an empty report that end it: the old Site is gone or refuses the key, so it has
 * nothing left to clear and asking again never succeeds.
 */
const PIXELFLOW_PLUGIN_TRIGGERS_FINAL_CODES = [401, 403, 404];

/**
 * Sends not yet confirmed by the API (autoloaded): `report` when the current Site's report is
 * owed, `clear`, the old Sites still owed an empty report, as site id => api key, and
 * `retry_after`, the time before which what is owed is not sent again.
 */
const PIXELFLOW_PLUGIN_TRIGGERS_PENDING_OPTION = 'pixelflow_plugin_triggers_pending';

/**
 * Registers the sends that are not tied to a save. Called once from the plugin bootstrap.
 *
 * @return void
 */
function pixelflow_plugin_triggers_bootstrap(): void
{
    // After the form plugins load and register their forms, so the listing sees them.
    add_action('init', 'pixelflow_plugin_triggers_after_update', 99);
    add_action('admin_init', 'pixelflow_plugin_triggers_retry');
    add_action(PIXELFLOW_PLUGIN_TRIGGERS_SEND_HOOK, 'pixelflow_plugin_triggers_send_owed');
}

/**
 * What this site sends right now: the WooCommerce events and every form the plugin would track
 * at submit time. Empty when the plugin's main toggle is off.
 *
 * @return array{plugin_version: string, woocommerce_events: string[], forms: array<int, array{form_plugin: string, title: string, event: string}>}
 */
function pixelflow_plugin_triggers_report(): array
{
    $report = pixelflow_plugin_triggers_empty_report();

    $general = get_option('pixelflow_general_options', []);
    $general = is_array($general) ? $general : [];
    if (empty($general['enabled'])) {
        return $report;
    }

    // WooCommerce: the same gates the integration applies before it hooks into the store.
    if ( ! empty($general['woo_enabled']) && class_exists('WooCommerce')) {
        foreach (PIXELFLOW_PLUGIN_TRIGGERS_WOO_EVENTS as $event => $disable_key) {
            if (empty($general[$disable_key])) {
                $report['woocommerce_events'][] = $event;
            }
        }
    }

    // Forms: the Forms tab's listing, which applies the rule a real submission applies.
    if (pixelflow_forms_tracking_active()) {
        foreach (pixelflow_forms_listing()['forms'] as $form) {
            if (empty($form['tracked'])) {
                continue;
            }
            if (count($report['forms']) >= PIXELFLOW_PLUGIN_TRIGGERS_MAX_FORMS) {
                break;
            }
            $report['forms'][] = [
                'form_plugin' => (string) $form['source'],
                'title'       => pixelflow_plugin_triggers_cut_title((string) $form['title']),
                'event'       => (string) $form['event'],
            ];
        }
    }

    return $report;
}

/**
 * The report that lists nothing, which clears a Site's rows: what a switched-off plugin
 * reports, and what a Site the plugin stops reporting to is sent.
 *
 * @return array{plugin_version: string, woocommerce_events: string[], forms: array<int, array{form_plugin: string, title: string, event: string}>}
 */
function pixelflow_plugin_triggers_empty_report(): array
{
    return [
        'plugin_version'     => PIXELFLOW_VERSION,
        'woocommerce_events' => [],
        'forms'              => [],
    ];
}

/**
 * Cuts a title to the length the API keeps, by characters so a multibyte title is not split
 * inside a character.
 *
 * @param string $title Form title
 * @return string
 */
function pixelflow_plugin_triggers_cut_title(string $title): string
{
    return function_exists('mb_substr')
        ? mb_substr($title, 0, PIXELFLOW_PLUGIN_TRIGGERS_MAX_TITLE, 'UTF-8')
        : substr($title, 0, PIXELFLOW_PLUGIN_TRIGGERS_MAX_TITLE);
}

/**
 * The stored Site credentials and the API origin, or null when any is missing: without them
 * there is nowhere to send a report.
 *
 * @return array{site_id: string, api_key: string}|null
 */
function pixelflow_plugin_triggers_credentials(): ?array
{
    return (string) (pixelflow_config()['api_url'] ?? '') === '' ? null : pixelflow_site_config_credentials();
}

/**
 * Posts a report for a Site.
 *
 * @param string $site_id Site external id
 * @param string $api_key Site API key
 * @param array  $report  Report, as pixelflow_plugin_triggers_report() builds it
 * @return int The API's HTTP status; 0 when it got no answer
 */
function pixelflow_plugin_triggers_post(string $site_id, string $api_key, array $report): int
{
    $api_url = (string) (pixelflow_config()['api_url'] ?? '');
    if ($api_url === '' || $site_id === '' || $api_key === '') {
        return 0;
    }

    $response = wp_remote_request(
        rtrim($api_url, '/') . '/site/plugin-triggers/' . rawurlencode($site_id),
        [
            'method'      => 'PUT',
            'timeout'     => PIXELFLOW_PLUGIN_TRIGGERS_TIMEOUT,
            'sslverify'   => true,
            'redirection' => 0,
            'headers'     => [
                'Content-Type' => 'application/json',
                'api-key'      => $api_key,
            ],
            'body'        => wp_json_encode($report),
            'data_format' => 'body',
        ]
    );

    if (is_wp_error($response)) {
        return 0;
    }

    return (int) wp_remote_retrieve_response_code($response);
}

/**
 * Whether a status is the API's confirmation that it stored the report.
 *
 * @param int $code HTTP status, as pixelflow_plugin_triggers_post() returns it
 * @return bool
 */
function pixelflow_plugin_triggers_is_confirmed(int $code): bool
{
    return $code >= 200 && $code < 300;
}

/**
 * The sends not yet confirmed.
 *
 * @return array{report: bool, clear: array<string, string>, retry_after: int}
 */
function pixelflow_plugin_triggers_pending(): array
{
    $stored = get_option(PIXELFLOW_PLUGIN_TRIGGERS_PENDING_OPTION, []);
    $stored = is_array($stored) ? $stored : [];

    return [
        'report'      => ! empty($stored['report']),
        'clear'       => isset($stored['clear']) && is_array($stored['clear']) ? $stored['clear'] : [],
        'retry_after' => isset($stored['retry_after']) ? (int) $stored['retry_after'] : 0,
    ];
}

/**
 * Stores the sends not yet confirmed, writing only when they changed. With nothing owed the
 * wait ends, so the next failed send is tried again on the next WP admin request.
 *
 * @param array{report: bool, clear: array<string, string>, retry_after: int} $pending
 * @return void
 */
function pixelflow_plugin_triggers_store_pending(array $pending): void
{
    if ( ! $pending['report'] && $pending['clear'] === []) {
        $pending['retry_after'] = 0;
    }

    if ($pending === pixelflow_plugin_triggers_pending()) {
        return;
    }

    update_option(PIXELFLOW_PLUGIN_TRIGGERS_PENDING_OPTION, $pending, true);
}

/**
 * Sends the current report to the connected Site. A send that is not confirmed is owed, and
 * a later WP admin request sends it again.
 *
 * @return void
 */
function pixelflow_plugin_triggers_sync(): void
{
    $pending     = pixelflow_plugin_triggers_pending();
    $credentials = pixelflow_plugin_triggers_credentials();
    if ($credentials === null) {
        $pending['report'] = false;
        pixelflow_plugin_triggers_store_pending($pending);

        return;
    }

    // An empty report still owed to this Site, from a time it was left, would wipe the rows this
    // report lists if it were confirmed afterwards.
    unset($pending['clear'][$credentials['site_id']]);

    try {
        $code = pixelflow_plugin_triggers_post(
            $credentials['site_id'],
            $credentials['api_key'],
            pixelflow_plugin_triggers_report()
        );
    } catch (\Throwable $e) {
        // The report lists third-party forms: one that fails leaves it owed, and the request goes on.
        $code = 0;
    }

    $pending['report'] = ! pixelflow_plugin_triggers_is_confirmed($code);
    pixelflow_plugin_triggers_store_pending($pending);
}

/**
 * Sends an empty report to a Site the plugin stops reporting to, so its dashboard stops
 * listing tracking that has stopped. An unconfirmed one is owed and sent again, unless the
 * Site is gone or refuses the key.
 *
 * @param string $site_id Site external id
 * @param string $api_key Site API key
 * @return void
 */
function pixelflow_plugin_triggers_clear(string $site_id, string $api_key): void
{
    if ($site_id === '' || $api_key === '') {
        return;
    }

    $code    = pixelflow_plugin_triggers_post($site_id, $api_key, pixelflow_plugin_triggers_empty_report());
    $pending = pixelflow_plugin_triggers_pending();
    if (
        pixelflow_plugin_triggers_is_confirmed($code)
        || in_array($code, PIXELFLOW_PLUGIN_TRIGGERS_FINAL_CODES, true)
    ) {
        unset($pending['clear'][$site_id]);
    } else {
        $pending['clear'][$site_id] = $api_key;
    }
    pixelflow_plugin_triggers_store_pending($pending);
}

/**
 * Called before the stored credentials change: an old Site that the new credentials do not
 * point at gets an empty report.
 *
 * @param string $new_site_id Site the new credentials point at; empty when they are removed
 * @return void
 */
function pixelflow_plugin_triggers_leave_site(string $new_site_id): void
{
    $credentials = pixelflow_plugin_triggers_credentials();
    if ($credentials === null || $credentials['site_id'] === trim($new_site_id)) {
        return;
    }

    pixelflow_plugin_triggers_clear($credentials['site_id'], $credentials['api_key']);
}

/**
 * After a plugin update, on any request: the report is owed and one background send is
 * scheduled, so a store nobody logs into still reports. It never builds or sends the report
 * itself, so no visitor waits for it.
 *
 * @return void
 */
function pixelflow_plugin_triggers_after_update(): void
{
    if (get_option(PIXELFLOW_PLUGIN_TRIGGERS_VERSION_OPTION, '') === PIXELFLOW_VERSION) {
        return;
    }

    // A wait left from before the update ends, so a WP admin request can send in this request.
    $pending                = pixelflow_plugin_triggers_pending();
    $pending['report']      = true;
    $pending['retry_after'] = 0;
    pixelflow_plugin_triggers_store_pending($pending);

    // Stored after the report is owed, so a request that dies in between loses nothing.
    update_option(PIXELFLOW_PLUGIN_TRIGGERS_VERSION_OPTION, PIXELFLOW_VERSION, true);

    if ( ! wp_next_scheduled(PIXELFLOW_PLUGIN_TRIGGERS_SEND_HOOK)) {
        wp_schedule_single_event(time(), PIXELFLOW_PLUGIN_TRIGGERS_SEND_HOOK);
    }
}

/**
 * Sends what the API has not confirmed: the empty reports to old Sites first, then the current
 * report, so the current Site ends on its full report. When something is still owed afterwards,
 * the next attempt waits.
 *
 * @return void
 */
function pixelflow_plugin_triggers_send_owed(): void
{
    $pending = pixelflow_plugin_triggers_pending();
    if (( ! $pending['report'] && $pending['clear'] === []) || time() < $pending['retry_after']) {
        return;
    }

    // The wait is stored before the sends: a failure PHP cannot catch then costs one request per
    // wait, and overlapping requests do not all send. It ends once nothing is owed.
    $pending['retry_after'] = time() + PIXELFLOW_PLUGIN_TRIGGERS_RETRY_WAIT;
    pixelflow_plugin_triggers_store_pending($pending);

    // The connected Site gets its full report in place of an empty one owed to it.
    $credentials = pixelflow_plugin_triggers_credentials();
    $connected   = $credentials === null ? '' : $credentials['site_id'];
    $report_owed = $pending['report'] || isset($pending['clear'][$connected]);

    foreach ($pending['clear'] as $site_id => $api_key) {
        if ((string) $site_id !== $connected) {
            pixelflow_plugin_triggers_clear((string) $site_id, (string) $api_key);
        }
    }

    if ($report_owed) {
        pixelflow_plugin_triggers_sync();
    }
}

/**
 * Sends what is owed on a WP admin request by someone who manages the plugin. A visitor's
 * request, admin-ajax included, sends nothing.
 *
 * @return void
 */
function pixelflow_plugin_triggers_retry(): void
{
    if (is_admin() && current_user_can('manage_options')) {
        pixelflow_plugin_triggers_send_owed();
    }
}

/**
 * Plugin deactivation: the Site gets an empty report, because the plugin stops sending, and
 * the background send is dropped.
 *
 * @return void
 */
function pixelflow_plugin_triggers_on_deactivation(): void
{
    wp_clear_scheduled_hook(PIXELFLOW_PLUGIN_TRIGGERS_SEND_HOOK);

    $credentials = pixelflow_plugin_triggers_credentials();
    if ($credentials === null) {
        return;
    }

    pixelflow_plugin_triggers_clear($credentials['site_id'], $credentials['api_key']);
}

/**
 * Plugin activation: the report is owed, so the next WP admin request sends it and the Site
 * lists what the plugin sends again after a deactivation.
 *
 * @return void
 */
function pixelflow_plugin_triggers_on_activation(): void
{
    // A wait left from before the deactivation ends, so the next WP admin request sends.
    $pending                = pixelflow_plugin_triggers_pending();
    $pending['report']      = true;
    $pending['retry_after'] = 0;
    pixelflow_plugin_triggers_store_pending($pending);
}
