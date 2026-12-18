<?php
/**
 * Automatische Webhook-Einrichtung
 *
 * Bezahlt markiert eine Bestellung nur der signierte order.paid-Webhook. Shops,
 * die zwar einen API-Schluessel, aber kein Webhook-Secret haben (Einrichtung vor
 * der automatischen Registrierung, frueher im Testmodus ohne Secret moeglich),
 * wuerden sonst bezahlte Bestellungen auf „Zahlung ausstehend" behalten. Diese
 * Klasse registriert den Webhook in dem Fall selbst und warnt, falls es scheitert.
 *
 * @package EasyCheckout
 */

namespace EasyCheckout;

defined('ABSPATH') || exit;

class Webhook_Setup {

    /** Ereignisse, die der Shop verarbeitet. */
    const EVENTS = ['order.paid', 'order.failed', 'order.refunded', 'order.created'];

    /** Cron-Hook fuer die Einrichtung im Hintergrund. */
    const CRON_HOOK = 'easycheckout_ensure_webhook';

    /** Sperre: hoechstens ein automatischer Versuch pro Zeitfenster. */
    const LOCK_KEY = 'easycheckout_webhook_attempt';

    /** Letzte Fehlermeldung der Einrichtung (leer = kein Fehler). */
    const ERROR_OPTION = 'easycheckout_webhook_error';

    public function __construct() {
        // Auto-Updates durchlaufen keinen Activation-Hook, daher auf init pruefen.
        add_action('init', [$this, 'maybe_schedule']);
        add_action(self::CRON_HOOK, [self::class, 'ensure']);
        add_action('admin_notices', [$this, 'maybe_show_notice']);
    }

    /** Im Hintergrund einrichten, damit kein Seitenaufruf auf die API wartet. */
    public function maybe_schedule() {
        if (!self::is_missing() || get_transient(self::LOCK_KEY) || wp_next_scheduled(self::CRON_HOOK)) {
            return;
        }
        wp_schedule_single_event(time(), self::CRON_HOOK);
    }

    /** Schluessel vorhanden, aber kein Webhook-Secret? */
    public static function is_missing() {
        return get_option('easycheckout_api_key', '') && !get_option('easycheckout_webhook_secret', '');
    }

    /**
     * Richtet den Webhook ein, falls er fehlt. Wird im Hintergrund und direkt vor
     * jeder neuen Zahlung aufgerufen. Blockiert die Zahlung nie.
     */
    public static function ensure() {
        if (!self::is_missing() || get_transient(self::LOCK_KEY)) {
            return;
        }
        set_transient(self::LOCK_KEY, 1, 15 * MINUTE_IN_SECONDS);
        self::register();
    }

    /**
     * Registriert die Webhook-URL dieser Website und speichert das Secret.
     *
     * @return string|\WP_Error Signing-Secret oder Fehler.
     */
    public static function register() {
        $api = new API_Client();
        if (!$api->is_configured()) {
            $result = new \WP_Error('easycheckout_no_key', __('Bitte zuerst den API-Schlüssel speichern.', 'obloo-checkout'));
        } else {
            $result = $api->create_webhook_endpoint(Webhook_Handler::get_webhook_url(), self::EVENTS);
        }

        if (!is_wp_error($result)) {
            $data   = isset($result['data']) && is_array($result['data']) ? $result['data'] : $result;
            $secret = is_array($data) && !empty($data['secret']) ? (string) $data['secret'] : '';
            if ($secret !== '') {
                update_option('easycheckout_webhook_secret', $secret);
                delete_option(self::ERROR_OPTION);
                return $secret;
            }
            $result = new \WP_Error('easycheckout_no_secret', __('EasyCheckout hat kein Webhook-Secret geliefert.', 'obloo-checkout'));
        }

        update_option(self::ERROR_OPTION, $result->get_error_message());
        return $result;
    }

    /** Warnung, solange der Webhook fehlt und die Einrichtung gescheitert ist. */
    public function maybe_show_notice() {
        $error = get_option(self::ERROR_OPTION, '');
        if (!$error || !self::is_missing()
            || (!current_user_can('manage_woocommerce') && !current_user_can('manage_options'))) {
            return;
        }
        // Nur dort zeigen, wo es um Plugins, Bestellungen oder Zahlungen geht.
        $screen    = function_exists('get_current_screen') ? get_current_screen() : null;
        $screen_id = $screen ? (string) $screen->id : '';
        $screens   = ['dashboard', 'plugins', 'edit-shop_order', 'woocommerce_page_wc-orders', 'woocommerce_page_wc-settings'];
        if (!in_array($screen_id, $screens, true) && strpos($screen_id, 'easycheckout') === false) {
            return;
        }

        printf(
            '<div class="notice notice-error"><p><strong>EasyCheckout:</strong> %s</p><p>%s</p>',
            esc_html__('Der Webhook fehlt. Bezahlte Bestellungen bleiben deshalb auf „Zahlung ausstehend“. Bitte prüfe offene Bestellungen in deinem EasyCheckout-Konto.', 'obloo-checkout'),
            /* translators: %s: error message */
            esc_html(sprintf(__('Automatische Einrichtung fehlgeschlagen: %s', 'obloo-checkout'), $error))
        );
        if (current_user_can('manage_options')) {
            printf(
                '<p><a class="button button-primary" href="%s">%s</a></p>',
                esc_url(admin_url('options-general.php?page=easycheckout-settings&tab=webhooks')),
                esc_html__('Webhook einrichten', 'obloo-checkout')
            );
        }
        echo '</div>';
    }
}
