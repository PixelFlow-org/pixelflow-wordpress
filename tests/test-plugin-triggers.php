<?php
/**
 * The report of what the plugin tracks, and when it is sent.
 *
 * The report lists the WooCommerce events the plugin sends and every form it would track at
 * submit time. It is sent after each PixelFlow save, as an empty report on deactivation and to an
 * old Site before the credentials point elsewhere. An update only marks it owed and schedules one
 * background send, so no visitor's request builds or sends it. Every send waits for the answer and
 * an unconfirmed one is sent again on the next WP admin request.
 *
 * Covers: plugin-triggers-report.
 *
 * Run: php tests/test-plugin-triggers.php
 */

declare(strict_types=1);

// The report goes to the API origin of a built plugin.
define('PIXELFLOW_CONFIG_FILE', __DIR__ . '/fixtures/config.php');

require_once __DIR__ . '/bootstrap-activation.php';

$failures = [];
$passes   = 0;

const PF_PT_OTHER_SITE = 'other-site';
const PF_PT_OTHER_KEY  = 'other-key';

/** A connected site, signed in to WP admin, with the given general options. */
function pf_pt_site(array $general): void
{
    update_option('pixelflow_script_params', pf_act_credentials());
    update_option('pixelflow_general_options', $general);
    $GLOBALS['__pf_admin'] = true;
}

/** A storefront request by a visitor. */
function pf_pt_storefront(): void
{
    $GLOBALS['__pf_admin']        = false;
    $GLOBALS['__pf_capabilities'] = [];
}

/** The reports sent so far, each with the Site it went to and whether it waited for the answer. */
function pf_pt_sent(): array
{
    return array_map(static function (array $request): array {
        return [
            'site'   => rawurldecode((string) substr((string) $request['url'], strlen('https://api.example.test/site/plugin-triggers/'))),
            'key'    => $request['args']['headers']['api-key'] ?? null,
            'method' => $request['args']['method'] ?? null,
            'wait'   => ($request['args']['blocking'] ?? true) && ($request['args']['timeout'] ?? 0) === 3,
            'report' => json_decode((string) $request['args']['body'], true),
        ];
    }, $GLOBALS['__pf_requests']);
}

function pf_pt_last_report(): ?array
{
    $sent = pf_pt_sent();

    return $sent === [] ? null : end($sent)['report'];
}

function pf_pt_pending(): array
{
    return pixelflow_plugin_triggers_pending();
}

/** The API answers 500 to every report. */
function pf_pt_api_fails(): void
{
    $GLOBALS['__pf_request_response'] = ['response' => ['code' => 500, 'message' => 'Error'], 'body' => ''];
}

function pf_pt_api_works(): void
{
    $GLOBALS['__pf_request_response'] = null;
}

/** The API answers every report with the given status. */
function pf_pt_api_answers(int $code): void
{
    $GLOBALS['__pf_request_response'] = ['response' => ['code' => $code, 'message' => ''], 'body' => ''];
}

/** The wait after a failed retry is over. */
function pf_pt_wait_is_over(): void
{
    $pending                = pixelflow_plugin_triggers_pending();
    $pending['retry_after'] = time() - 1;
    update_option(PIXELFLOW_PLUGIN_TRIGGERS_PENDING_OPTION, $pending);
}

const PF_PT_NOTHING_OWED = ['report' => false, 'clear' => [], 'retry_after' => 0];

/** Runs what the plugin triggers report registered on a hook, as WordPress would. */
function pf_pt_fire(string $hook): void
{
    foreach ($GLOBALS['__pf_test_actions'][$hook] ?? [] as $registration) {
        $callback = $registration['callback'];
        if (is_string($callback) && strpos($callback, 'pixelflow_plugin_triggers_') === 0) {
            $callback();
        }
    }
}

/** How many background sends are scheduled. */
function pf_pt_scheduled(): int
{
    return count($GLOBALS['__pf_cron'][PIXELFLOW_PLUGIN_TRIGGERS_SEND_HOOK] ?? []);
}

/** WP-Cron takes the event off the schedule, then runs its hook. */
function pf_pt_run_cron(): void
{
    unset($GLOBALS['__pf_cron'][PIXELFLOW_PLUGIN_TRIGGERS_SEND_HOOK]);
    pf_pt_fire(PIXELFLOW_PLUGIN_TRIGGERS_SEND_HOOK);
}

/** A connected site with form tracking on, whose plugin was just updated. */
function pf_pt_updated(array $general = ['enabled' => 1, 'woo_enabled' => 1]): void
{
    pf_pt_site($general);
    update_option(PIXELFLOW_PLUGIN_TRIGGERS_VERSION_OPTION, '1.3.0');
}

/** Runs an AJAX route function and swallows the answer it sends. */
function pf_pt_run_route(callable $route): void
{
    try {
        $route();
    } catch (PF_Test_Json_Answer $e) {
        // The answer is in $GLOBALS['__pf_json'].
    }
}

const PF_PT_EMPTY = ['plugin_version' => PIXELFLOW_VERSION, 'woocommerce_events' => [], 'forms' => []];

// ---------------------------------------------------------------------
// The report
// ---------------------------------------------------------------------

pf_act_case('Without credentials nothing is sent', function () {
    update_option('pixelflow_general_options', ['enabled' => 1, 'woo_enabled' => 1]);
    $GLOBALS['__pf_admin'] = true;
    pixelflow_plugin_triggers_sync();

    return $GLOBALS['__pf_requests'] === [] && pf_pt_pending()['report'] === false ? true : json_encode(pf_pt_sent());
}, $failures, $passes);

pf_act_case('WooCommerce tracking on with WooCommerce inactive reports no WooCommerce event', function () {
    pf_pt_site(['enabled' => 1, 'woo_enabled' => 1]);

    return pixelflow_plugin_triggers_report()['woocommerce_events'] === []
        ? true
        : json_encode(pixelflow_plugin_triggers_report());
}, $failures, $passes);

// Contact Form 7 records whose plugin is inactive: a form enabled by hand is still not tracked.
pf_act_case('A form whose plugin is inactive is not reported', function () {
    pf_pt_site(['enabled' => 1, 'forms_enabled' => 1]);
    update_option(PIXELFLOW_FORM_SETTINGS_OPTION, ['cf7:9' => ['enabled' => 1, 'event' => 'Lead', 'title' => 'Old form']]);

    return pixelflow_plugin_triggers_report()['forms'] === [] ? true : json_encode(pixelflow_plugin_triggers_report());
}, $failures, $passes);

// WooCommerce and Contact Form 7 report themselves active once their main class exists. Declared
// inside a function so they do not exist until the cases above have run.
function pf_pt_activate_plugins(): void
{
    class WooCommerce
    {
    }

    class PF_Test_CF7_Tag
    {
        public $name;
        public $basetype;
        public $values = [];

        public function __construct(string $name, string $basetype)
        {
            $this->name     = $name;
            $this->basetype = $basetype;
        }
    }

    class WPCF7_ContactForm
    {
        private $id;
        private $title;
        private $tags;

        public function __construct(int $id, string $title, array $tags)
        {
            $this->id    = $id;
            $this->title = $title;
            $this->tags  = $tags;
        }

        public static function find($args = []): array
        {
            $GLOBALS['__pf_cf7_listings'] = ($GLOBALS['__pf_cf7_listings'] ?? 0) + 1;
            if ( ! empty($GLOBALS['__pf_cf7_throws'])) {
                throw new \Error('Contact Form 7 failed');
            }

            return $GLOBALS['__pf_cf7_forms'] ?? [];
        }

        public function id(): int
        {
            return $this->id;
        }

        public function title(): string
        {
            return $this->title;
        }

        public function scan_form_tags(): array
        {
            return $this->tags;
        }
    }
}
pf_pt_activate_plugins();

/**
 * A CF7 form with email and phone fields, which the plugin tracks automatically as Lead unless
 * its title excludes it.
 */
function pf_pt_email_form(int $id, string $title): WPCF7_ContactForm
{
    return new WPCF7_ContactForm($id, $title, [
        new PF_Test_CF7_Tag('your-email', 'email'),
        new PF_Test_CF7_Tag('your-phone', 'tel'),
    ]);
}

/** A CF7 form with only a message field, which the plugin tracks only when enabled by hand. */
function pf_pt_message_form(int $id, string $title): WPCF7_ContactForm
{
    return new WPCF7_ContactForm($id, $title, [new PF_Test_CF7_Tag('your-message', 'textarea')]);
}

// WooCommerce and Contact Form 7 are active and the form is tracked automatically, so only the
// main toggle can empty the report.
pf_act_case('With the main toggle off the report is empty', function () {
    pf_pt_site(['enabled' => 0, 'woo_enabled' => 1, 'forms_enabled' => 1]);
    $GLOBALS['__pf_cf7_forms'] = [pf_pt_email_form(1, 'Contact')];
    $report = pixelflow_plugin_triggers_report();

    return $report === PF_PT_EMPTY ? true : json_encode($report);
}, $failures, $passes);

pf_act_case('WooCommerce tracking on with WooCommerce active reports the three events', function () {
    pf_pt_site(['enabled' => 1, 'woo_enabled' => 1]);

    return pixelflow_plugin_triggers_report()['woocommerce_events'] === ['AddToCart', 'InitiateCheckout', 'Purchase']
        ? true
        : json_encode(pixelflow_plugin_triggers_report());
}, $failures, $passes);

pf_act_case('WooCommerce tracking off reports no WooCommerce event', function () {
    pf_pt_site(['enabled' => 1, 'woo_enabled' => 0]);

    return pixelflow_plugin_triggers_report()['woocommerce_events'] === [] ? true : json_encode(pixelflow_plugin_triggers_report());
}, $failures, $passes);

foreach ([
    'woo_disable_add_to_cart'       => ['InitiateCheckout', 'Purchase'],
    'woo_disable_initiate_checkout' => ['AddToCart', 'Purchase'],
    'woo_disable_purchase'          => ['AddToCart', 'InitiateCheckout'],
] as $disable_key => $expected) {
    pf_act_case("An event disabled by {$disable_key} is left out", function () use ($disable_key, $expected) {
        pf_pt_site(['enabled' => 1, 'woo_enabled' => 1, $disable_key => 1]);

        return pixelflow_plugin_triggers_report()['woocommerce_events'] === $expected
            ? true
            : json_encode(pixelflow_plugin_triggers_report());
    }, $failures, $passes);
}

pf_act_case('A form tracked automatically is reported with its suggested event', function () {
    pf_pt_site(['enabled' => 1, 'forms_enabled' => 1]);
    $GLOBALS['__pf_cf7_forms'] = [pf_pt_email_form(1, 'Contact')];

    return pixelflow_plugin_triggers_report()['forms'] === [['form_plugin' => 'cf7', 'title' => 'Contact', 'event' => 'Lead']]
        ? true
        : json_encode(pixelflow_plugin_triggers_report());
}, $failures, $passes);

pf_act_case('A form enabled by hand is reported with its chosen event', function () {
    pf_pt_site(['enabled' => 1, 'forms_enabled' => 1]);
    $GLOBALS['__pf_cf7_forms'] = [pf_pt_message_form(2, 'Feedback')];
    update_option(PIXELFLOW_FORM_SETTINGS_OPTION, ['cf7:2' => ['enabled' => 1, 'event' => 'Contact']]);

    return pixelflow_plugin_triggers_report()['forms'] === [['form_plugin' => 'cf7', 'title' => 'Feedback', 'event' => 'Contact']]
        ? true
        : json_encode(pixelflow_plugin_triggers_report());
}, $failures, $passes);

pf_act_case('A form that is not enabled and not tracked automatically is not reported', function () {
    pf_pt_site(['enabled' => 1, 'forms_enabled' => 1]);
    $GLOBALS['__pf_cf7_forms'] = [pf_pt_message_form(2, 'Feedback')];

    return pixelflow_plugin_triggers_report()['forms'] === [] ? true : json_encode(pixelflow_plugin_triggers_report());
}, $failures, $passes);

pf_act_case('A form switched off is not reported', function () {
    pf_pt_site(['enabled' => 1, 'forms_enabled' => 1]);
    $GLOBALS['__pf_cf7_forms'] = [pf_pt_email_form(1, 'Contact')];
    update_option(PIXELFLOW_FORM_SETTINGS_OPTION, ['cf7:1' => ['enabled' => 0]]);

    return pixelflow_plugin_triggers_report()['forms'] === [] ? true : json_encode(pixelflow_plugin_triggers_report());
}, $failures, $passes);

pf_act_case('A configured form its plugin no longer lists is not reported', function () {
    pf_pt_site(['enabled' => 1, 'forms_enabled' => 1]);
    $GLOBALS['__pf_cf7_forms'] = [];
    update_option(PIXELFLOW_FORM_SETTINGS_OPTION, ['cf7:7' => ['enabled' => 1, 'title' => 'Deleted']]);

    return pixelflow_plugin_triggers_report()['forms'] === [] ? true : json_encode(pixelflow_plugin_triggers_report());
}, $failures, $passes);

pf_act_case('Form tracking off reports no form', function () {
    pf_pt_site(['enabled' => 1, 'forms_enabled' => 0, 'woo_enabled' => 1]);
    $GLOBALS['__pf_cf7_forms'] = [pf_pt_email_form(1, 'Contact')];
    $report = pixelflow_plugin_triggers_report();

    return $report['forms'] === [] && count($report['woocommerce_events']) === 3 ? true : json_encode($report);
}, $failures, $passes);

pf_act_case('At most 100 forms are reported, titles cut at 120 characters', function () {
    pf_pt_site(['enabled' => 1, 'forms_enabled' => 1]);
    $long  = str_repeat('é', 130);
    $forms = [];
    for ($i = 1; $i <= 105; $i++) {
        $forms[] = pf_pt_email_form($i, $i === 1 ? $long : "Contact {$i}");
    }
    $GLOBALS['__pf_cf7_forms'] = $forms;
    $report = pixelflow_plugin_triggers_report();

    return count($report['forms']) === 100
        && $report['forms'][0]['title'] === str_repeat('é', 120)
        && $report['forms'][99]['title'] === 'Contact 100'
        ? true
        : count($report['forms']) . ' ' . $report['forms'][0]['title'];
}, $failures, $passes);

// ---------------------------------------------------------------------
// When it is sent
// ---------------------------------------------------------------------

pf_act_case('A general settings save sends the new report and waits for the answer', function () {
    pf_pt_site(['enabled' => 1, 'enabled_decided' => 1]);
    pf_act_post_settings(['enabled' => '1', 'enabled_decided' => '1', 'woo_enabled' => '1']);
    $sent = pf_pt_sent();

    return count($sent) === 1
        && $sent[0]['site'] === PF_ACT_SITE
        && $sent[0]['key'] === PF_ACT_KEY
        && $sent[0]['method'] === 'PUT'
        && $sent[0]['wait'] === true
        && $sent[0]['report']['woocommerce_events'] === ['AddToCart', 'InitiateCheckout', 'Purchase']
        ? true
        : json_encode($sent);
}, $failures, $passes);

pf_act_case('A form settings save sends the new report', function () {
    pf_pt_site(['enabled' => 1, 'forms_enabled' => 1]);
    $GLOBALS['__pf_cf7_forms'] = [pf_pt_email_form(1, 'Contact')];
    $_POST = ['forms' => json_encode(['cf7:1' => ['event' => 'CompleteRegistration']])];
    pf_pt_run_route('pixelflow_forms_ajax_save');

    return pf_pt_last_report()['forms'] === [['form_plugin' => 'cf7', 'title' => 'Contact', 'event' => 'CompleteRegistration']]
        ? true
        : json_encode(pf_pt_sent());
}, $failures, $passes);

pf_act_case('Connecting a site sends its report', function () {
    $GLOBALS['__pf_admin'] = true;
    pf_act_post_credentials();
    $sent = pf_pt_sent();

    return count($sent) === 1 && $sent[0]['site'] === PF_ACT_SITE && $sent[0]['wait'] === true ? true : json_encode($sent);
}, $failures, $passes);

pf_act_case('Saving the same Site again sends no empty report', function () {
    pf_pt_site(['enabled' => 1, 'enabled_decided' => 1, 'woo_enabled' => 1]);
    pf_act_post_credentials();
    $sent = pf_pt_sent();

    return count($sent) === 1 && $sent[0]['report']['woocommerce_events'] !== [] ? true : json_encode($sent);
}, $failures, $passes);

pf_act_case('Connecting to another Site sends an empty report to the old Site first', function () {
    pf_pt_site(['enabled' => 1, 'enabled_decided' => 1, 'woo_enabled' => 1]);
    pf_act_post_credentials(['siteExternalId' => PF_PT_OTHER_SITE, 'apiKey' => PF_PT_OTHER_KEY] + pf_act_credentials());
    $sent = pf_pt_sent();

    return count($sent) === 2
        && $sent[0]['site'] === PF_ACT_SITE && $sent[0]['key'] === PF_ACT_KEY && $sent[0]['report'] === PF_PT_EMPTY
        && $sent[1]['site'] === PF_PT_OTHER_SITE && $sent[1]['report']['woocommerce_events'] !== []
        ? true
        : json_encode($sent);
}, $failures, $passes);

pf_act_case('Removing the credentials sends an empty report to the old Site', function () {
    pf_pt_site(['enabled' => 1, 'woo_enabled' => 1]);
    pf_act_run('ajax_remove_script_params');
    $sent = pf_pt_sent();

    return count($sent) === 1 && $sent[0]['site'] === PF_ACT_SITE && $sent[0]['report'] === PF_PT_EMPTY
        ? true
        : json_encode($sent);
}, $failures, $passes);

pf_act_case('Deactivation sends an empty report and waits for the answer', function () {
    pf_pt_site(['enabled' => 1, 'woo_enabled' => 1]);
    ($GLOBALS['__pf_lifecycle_hooks']['deactivation'])();
    $sent = pf_pt_sent();

    return count($sent) === 1 && $sent[0]['report'] === PF_PT_EMPTY && $sent[0]['wait'] === true ? true : json_encode($sent);
}, $failures, $passes);

pf_act_case('Activation leaves the report owed to the next WP admin request', function () {
    pf_pt_site(['enabled' => 1, 'woo_enabled' => 1]);
    ($GLOBALS['__pf_lifecycle_hooks']['activation'])();
    $owed = pf_pt_pending()['report'];
    pixelflow_plugin_triggers_retry();
    $sent = pf_pt_sent();

    return $owed && count($sent) === 1 && $sent[0]['report']['woocommerce_events'] !== [] && ! pf_pt_pending()['report']
        ? true
        : json_encode($sent);
}, $failures, $passes);

pf_act_case('Activation ends a wait left by a failed resend, so the next WP admin request sends the report', function () {
    pf_pt_site(['enabled' => 1, 'woo_enabled' => 1]);
    pf_pt_api_fails();
    pixelflow_plugin_triggers_sync();
    pf_pt_fire('admin_init');
    $wait = pf_pt_pending()['retry_after'] - time();

    pf_pt_api_works();
    ($GLOBALS['__pf_lifecycle_hooks']['deactivation'])();
    ($GLOBALS['__pf_lifecycle_hooks']['activation'])();
    $GLOBALS['__pf_requests'] = [];
    pf_pt_fire('admin_init');
    $sent = pf_pt_sent();

    return $wait > 290
        && count($sent) === 1 && $sent[0]['report']['woocommerce_events'] !== []
        && pf_pt_pending() === PF_PT_NOTHING_OWED
        ? true
        : json_encode([$wait, $sent, pf_pt_pending()]);
}, $failures, $passes);

pf_act_case('The plugin bootstrap registers the update check, the resend and the background send', function () {
    $missing = [];
    foreach ([
        'init'                                => 'pixelflow_plugin_triggers_after_update',
        'admin_init'                          => 'pixelflow_plugin_triggers_retry',
        'pixelflow_plugin_triggers_send'      => 'pixelflow_plugin_triggers_send_owed',
    ] as $hook => $callback) {
        if ( ! in_array($callback, array_column($GLOBALS['__pf_test_actions'][$hook] ?? [], 'callback'), true)) {
            $missing[] = "{$hook}: {$callback}";
        }
    }

    return $missing === [] ? true : json_encode($missing);
}, $failures, $passes);

pf_act_case('After an update storefront requests build and send nothing, owe the report and schedule one background send', function () {
    pf_pt_updated(['enabled' => 1, 'woo_enabled' => 1, 'forms_enabled' => 1]);
    pf_pt_storefront();
    $GLOBALS['__pf_cf7_listings'] = 0;
    pf_pt_fire('init');
    pf_pt_fire('init');
    // A request that read the old version before the first one stored the new one.
    update_option(PIXELFLOW_PLUGIN_TRIGGERS_VERSION_OPTION, '1.3.0');
    pf_pt_fire('init');

    return $GLOBALS['__pf_cf7_listings'] === 0
        && pf_pt_sent() === []
        && pf_pt_pending()['report'] === true
        && pf_pt_scheduled() === 1
        && get_option(PIXELFLOW_PLUGIN_TRIGGERS_VERSION_OPTION) === PIXELFLOW_VERSION
        ? true
        : json_encode([$GLOBALS['__pf_cf7_listings'], pf_pt_sent(), pf_pt_pending(), pf_pt_scheduled()]);
}, $failures, $passes);

pf_act_case('The background run sends the owed report once, waits for the answer, and nothing sends it again', function () {
    pf_pt_updated();
    pf_pt_storefront();
    pf_pt_fire('init');
    pf_pt_run_cron();
    $sent = pf_pt_sent();

    pf_pt_fire('init');
    pf_pt_run_cron();
    $GLOBALS['__pf_admin']        = true;
    $GLOBALS['__pf_capabilities'] = ['manage_options'];
    pf_pt_fire('admin_init');

    return count($sent) === 1
        && $sent[0]['wait'] === true
        && $sent[0]['report']['woocommerce_events'] !== []
        && count(pf_pt_sent()) === 1
        && pf_pt_pending() === PF_PT_NOTHING_OWED
        ? true
        : json_encode([pf_pt_sent(), pf_pt_pending()]);
}, $failures, $passes);

pf_act_case("A visitor's admin-ajax request sends nothing while the report is owed", function () {
    pf_pt_updated();
    pf_pt_storefront();
    pf_pt_fire('init');

    // admin-ajax is a WP admin request to WordPress, whoever makes it.
    $GLOBALS['__pf_admin'] = true;
    pf_pt_fire('admin_init');
    $after_visitor = count(pf_pt_sent());

    $GLOBALS['__pf_capabilities'] = ['manage_options'];
    pf_pt_fire('admin_init');
    $sent = pf_pt_sent();

    return $after_visitor === 0 && count($sent) === 1 && $sent[0]['wait'] === true && ! pf_pt_pending()['report']
        ? true
        : json_encode([$after_visitor, $sent]);
}, $failures, $passes);

pf_act_case("After an update a manager's WP admin request sends the report once", function () {
    pf_pt_updated();
    pf_pt_fire('init');
    pf_pt_fire('admin_init');
    $sent = pf_pt_sent();

    return count($sent) === 1 && $sent[0]['wait'] === true && pf_pt_pending() === PF_PT_NOTHING_OWED
        ? true
        : json_encode($sent);
}, $failures, $passes);

pf_act_case("After an update a manager's WP admin request sends exactly once while the API fails", function () {
    pf_pt_updated();
    // A wait left running by a failed resend before the update does not hold this send back.
    update_option(PIXELFLOW_PLUGIN_TRIGGERS_PENDING_OPTION, ['report' => true, 'clear' => [], 'retry_after' => time() + 100]);
    pf_pt_api_fails();
    pf_pt_fire('init');
    pf_pt_fire('admin_init');
    $sent = count(pf_pt_sent());
    pf_pt_run_cron();

    return $sent === 1 && count(pf_pt_sent()) === 1 && pf_pt_pending()['report'] === true
        && pf_pt_pending()['retry_after'] > time() + 290
        ? true
        : json_encode([$sent, pf_pt_sent(), pf_pt_pending()]);
}, $failures, $passes);

pf_act_case('Without an update no request sends or schedules', function () {
    pf_pt_site(['enabled' => 1, 'woo_enabled' => 1]);
    update_option(PIXELFLOW_PLUGIN_TRIGGERS_VERSION_OPTION, PIXELFLOW_VERSION);
    pf_pt_fire('init');
    pf_pt_fire('admin_init');

    return pf_pt_sent() === [] && pf_pt_scheduled() === 0 ? true : json_encode(pf_pt_sent());
}, $failures, $passes);

pf_act_case('Deactivation clears the scheduled background send', function () {
    pf_pt_updated();
    pf_pt_storefront();
    pf_pt_fire('init');
    $scheduled = pf_pt_scheduled();
    ($GLOBALS['__pf_lifecycle_hooks']['deactivation'])();

    return $scheduled === 1 && pf_pt_scheduled() === 0 ? true : json_encode([$scheduled, pf_pt_scheduled()]);
}, $failures, $passes);

// ---------------------------------------------------------------------
// Failed sends
// ---------------------------------------------------------------------

pf_act_case('A failed save send is retried on the next WP admin request and not repeated once confirmed', function () {
    pf_pt_site(['enabled' => 1, 'enabled_decided' => 1]);
    pf_pt_api_fails();
    pf_act_post_settings(['enabled' => '1', 'enabled_decided' => '1', 'woo_enabled' => '1']);
    $owed = pf_pt_pending()['report'];

    pf_pt_api_works();
    pixelflow_plugin_triggers_retry();
    pixelflow_plugin_triggers_retry();
    $sent = pf_pt_sent();

    return $owed && count($sent) === 2 && $sent[1]['report']['woocommerce_events'] !== [] && ! pf_pt_pending()['report']
        ? true
        : json_encode($sent);
}, $failures, $passes);

pf_act_case('A failed empty report to an old Site is retried before the current report', function () {
    pf_pt_site(['enabled' => 1, 'enabled_decided' => 1, 'woo_enabled' => 1]);
    pf_pt_api_fails();
    pf_act_post_credentials(['siteExternalId' => PF_PT_OTHER_SITE, 'apiKey' => PF_PT_OTHER_KEY] + pf_act_credentials());
    $owed = pf_pt_pending();

    pf_pt_api_works();
    $GLOBALS['__pf_requests'] = [];
    pixelflow_plugin_triggers_retry();
    $sent = pf_pt_sent();

    return $owed['clear'] === [PF_ACT_SITE => PF_ACT_KEY] && $owed['report'] === true
        && count($sent) === 2
        && $sent[0]['site'] === PF_ACT_SITE && $sent[0]['report'] === PF_PT_EMPTY
        && $sent[1]['site'] === PF_PT_OTHER_SITE && $sent[1]['report']['woocommerce_events'] !== []
        && pf_pt_pending() === PF_PT_NOTHING_OWED
        ? true
        : json_encode([$owed, $sent]);
}, $failures, $passes);

pf_act_case('A transport error counts as a failed send', function () {
    pf_pt_site(['enabled' => 1]);
    $GLOBALS['__pf_request_response'] = new stdClass();
    pixelflow_plugin_triggers_sync();

    return pf_pt_pending()['report'] === true ? true : json_encode(pf_pt_pending());
}, $failures, $passes);

pf_act_case('After a failed retry the next one waits five minutes', function () {
    pf_pt_site(['enabled' => 1, 'enabled_decided' => 1]);
    pf_pt_api_fails();
    pf_act_post_settings(['enabled' => '1', 'enabled_decided' => '1', 'woo_enabled' => '1']);

    pixelflow_plugin_triggers_retry();
    $after_failed_retry = count(pf_pt_sent());
    pf_pt_api_works();
    pixelflow_plugin_triggers_retry();
    $while_waiting = count(pf_pt_sent());
    $wait          = pf_pt_pending()['retry_after'] - time();

    pf_pt_wait_is_over();
    pixelflow_plugin_triggers_retry();
    $sent = pf_pt_sent();

    return $after_failed_retry === 2 && $while_waiting === 2 && $wait > 290 && $wait <= 300
        && count($sent) === 3 && pf_pt_pending() === PF_PT_NOTHING_OWED
        ? true
        : json_encode([$after_failed_retry, $while_waiting, $wait, $sent]);
}, $failures, $passes);

// A failure PHP cannot catch (memory, time limit) ends the request inside the send.
pf_act_case('The five-minute wait is stored before a resend is made', function () {
    pf_pt_site(['enabled' => 1, 'woo_enabled' => 1]);
    update_option(PIXELFLOW_PLUGIN_TRIGGERS_PENDING_OPTION, ['report' => true, 'clear' => [], 'retry_after' => 0]);
    $stored = [];
    $GLOBALS['__pf_request_response'] = static function () use (&$stored) {
        $stored[] = pf_pt_pending()['retry_after'];

        return ['response' => ['code' => 204, 'message' => ''], 'body' => ''];
    };
    pixelflow_plugin_triggers_retry();

    return count($stored) === 1 && $stored[0] > time() + 290 && pf_pt_pending() === PF_PT_NOTHING_OWED
        ? true
        : json_encode([$stored, pf_pt_pending()]);
}, $failures, $passes);

foreach ([401, 403, 404] as $final_code) {
    pf_act_case("An empty report an old Site answers with {$final_code} is not owed", function () use ($final_code) {
        pf_pt_site(['enabled' => 1, 'enabled_decided' => 1, 'woo_enabled' => 1]);
        // The old Site was deleted in PixelFlow, or its key no longer works.
        $GLOBALS['__pf_request_response'] = static function ($url) use ($final_code) {
            $code = strpos($url, '/' . PF_ACT_SITE) !== false ? $final_code : 204;

            return ['response' => ['code' => $code, 'message' => ''], 'body' => ''];
        };
        pf_act_post_credentials(['siteExternalId' => PF_PT_OTHER_SITE, 'apiKey' => PF_PT_OTHER_KEY] + pf_act_credentials());
        $owed = pf_pt_pending();

        $GLOBALS['__pf_requests'] = [];
        pixelflow_plugin_triggers_retry();

        return $owed === PF_PT_NOTHING_OWED && pf_pt_sent() === [] ? true : json_encode([$owed, pf_pt_sent()]);
    }, $failures, $passes);
}

pf_act_case('The current report answered with 404 stays owed', function () {
    pf_pt_site(['enabled' => 1, 'woo_enabled' => 1]);
    // An API that does not have the endpoint yet.
    pf_pt_api_answers(404);
    pixelflow_plugin_triggers_sync();

    return pf_pt_pending()['report'] === true ? true : json_encode(pf_pt_pending());
}, $failures, $passes);

pf_act_case('Connecting a Site again drops the empty report owed to it', function () {
    pf_pt_site(['enabled' => 1, 'enabled_decided' => 1, 'woo_enabled' => 1]);
    pf_pt_api_fails();
    pf_act_run('ajax_remove_script_params');
    $owed = pf_pt_pending()['clear'];

    // The request that connects it again: the owed empty report fails once more, the report goes through.
    $GLOBALS['__pf_request_response'] = static function ($url, $args) {
        $empty = json_decode((string) $args['body'], true)['woocommerce_events'] === [];

        return ['response' => ['code' => $empty ? 500 : 204, 'message' => ''], 'body' => ''];
    };
    pixelflow_plugin_triggers_retry();
    pf_act_post_credentials();
    $connected = pf_pt_last_report();

    pf_pt_api_works();
    $GLOBALS['__pf_requests'] = [];
    pixelflow_plugin_triggers_retry();

    return $owed === [PF_ACT_SITE => PF_ACT_KEY]
        && $connected['woocommerce_events'] !== []
        && pf_pt_sent() === [] && pf_pt_pending() === PF_PT_NOTHING_OWED
        ? true
        : json_encode([$owed, $connected, pf_pt_sent(), pf_pt_pending()]);
}, $failures, $passes);

pf_act_case('An empty report owed to the connected Site is replaced by its report', function () {
    pf_pt_site(['enabled' => 1, 'woo_enabled' => 1]);
    pf_pt_api_fails();
    ($GLOBALS['__pf_lifecycle_hooks']['deactivation'])();
    $owed = pf_pt_pending()['clear'];

    pf_pt_api_works();
    ($GLOBALS['__pf_lifecycle_hooks']['activation'])();
    $GLOBALS['__pf_requests'] = [];
    pixelflow_plugin_triggers_retry();
    $sent = pf_pt_sent();

    return $owed === [PF_ACT_SITE => PF_ACT_KEY]
        && count($sent) === 1 && $sent[0]['site'] === PF_ACT_SITE && $sent[0]['report']['woocommerce_events'] !== []
        && pf_pt_pending() === PF_PT_NOTHING_OWED
        ? true
        : json_encode([$owed, $sent, pf_pt_pending()]);
}, $failures, $passes);

// ---------------------------------------------------------------------
// A form plugin that fails
// ---------------------------------------------------------------------

/** Contact Form 7 throws from now on when its forms are listed. */
function pf_pt_form_plugin_fails(): void
{
    $GLOBALS['__pf_cf7_throws']   = true;
    $GLOBALS['__pf_cf7_listings'] = 0;
}

function pf_pt_form_plugin_works(): void
{
    $GLOBALS['__pf_cf7_throws'] = false;
    $GLOBALS['__pf_cf7_forms']  = [pf_pt_email_form(1, 'Contact')];
}

pf_act_case('With a form plugin that throws, a settings save completes, sends nothing and owes the report', function () {
    pf_pt_site(['enabled' => 1, 'enabled_decided' => 1]);
    pf_pt_form_plugin_fails();
    $answer = pf_act_post_settings(['enabled' => '1', 'enabled_decided' => '1', 'forms_enabled' => '1']);
    $listings = $GLOBALS['__pf_cf7_listings'];
    pf_pt_form_plugin_works();

    return $answer['success'] === true && $listings === 1 && pf_pt_sent() === [] && pf_pt_pending()['report'] === true
        ? true
        : json_encode([$answer, $listings, pf_pt_sent(), pf_pt_pending()]);
}, $failures, $passes);

pf_act_case('With a form plugin that throws, a connection save completes, sends nothing and owes the report', function () {
    pf_pt_site(['enabled' => 1, 'enabled_decided' => 1, 'forms_enabled' => 1]);
    pf_pt_form_plugin_fails();
    $answer   = pf_act_post_credentials();
    $listings = $GLOBALS['__pf_cf7_listings'];
    pf_pt_form_plugin_works();

    return $answer['success'] === true && $listings === 1 && pf_pt_sent() === [] && pf_pt_pending()['report'] === true
        ? true
        : json_encode([$answer, $listings, pf_pt_sent(), pf_pt_pending()]);
}, $failures, $passes);

pf_act_case('With a form plugin that throws, the background run completes, sends nothing and owes the report', function () {
    pf_pt_updated(['enabled' => 1, 'forms_enabled' => 1]);
    pf_pt_storefront();
    pf_pt_fire('init');
    pf_pt_form_plugin_fails();
    pf_pt_run_cron();
    $listings = $GLOBALS['__pf_cf7_listings'];
    pf_pt_form_plugin_works();

    return $listings === 1 && pf_pt_sent() === [] && pf_pt_pending()['report'] === true
        ? true
        : json_encode([$listings, pf_pt_sent(), pf_pt_pending()]);
}, $failures, $passes);

pf_act_case('With a form plugin that throws, admin_init completes and does not rebuild inside the wait', function () {
    pf_pt_updated(['enabled' => 1, 'forms_enabled' => 1]);
    pf_pt_fire('init');
    pf_pt_form_plugin_fails();
    pf_pt_fire('admin_init');
    pf_pt_fire('admin_init');
    $listings = $GLOBALS['__pf_cf7_listings'];
    $sent     = count(pf_pt_sent());
    $owed     = pf_pt_pending();

    pf_pt_form_plugin_works();
    pf_pt_wait_is_over();
    pf_pt_fire('admin_init');

    return $listings === 1 && $sent === 0 && $owed['report'] === true && $owed['retry_after'] > time() + 290
        && count(pf_pt_sent()) === 1 && pf_pt_pending() === PF_PT_NOTHING_OWED
        ? true
        : json_encode([$listings, $sent, $owed, pf_pt_sent()]);
}, $failures, $passes);

echo "\n" . $passes . ' passed, ' . count($failures) . " failed\n";
exit($failures === [] ? 0 : 1);
