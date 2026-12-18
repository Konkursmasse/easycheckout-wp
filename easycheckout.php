<?php
/**
 * Plugin Name: Obloo Checkout
 * Plugin URI: https://easycheckout.io/handbuch/woocommerce
 * Description: Checkout pages and payment links with cards, wallets and local payment methods across Europe. Works standalone or with WooCommerce.
 * Version: 1.0.96
 * Author: lokal werbung GmbH
 * Author URI: https://easycheckout.io/impressum
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: obloo-checkout
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * WC requires at least: 7.0
 * WC tested up to: 10.9
 */

defined('ABSPATH') || exit;

// Plugin constants
define('EASYCHECKOUT_VERSION', '1.0.96');
define('EASYCHECKOUT_PLUGIN_FILE', __FILE__);
define('EASYCHECKOUT_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('EASYCHECKOUT_PLUGIN_URL', plugin_dir_url(__FILE__));
define('EASYCHECKOUT_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Autoloader for plugin classes
 */
spl_autoload_register(function ($class) {
    $prefix = 'EasyCheckout\\';
    $base_dir = EASYCHECKOUT_PLUGIN_DIR . 'includes/';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relative_class = substr($class, $len);

    // Map namespace to directory
    $class_map = [
        'WooCommerce\\' => 'woocommerce/',
        'CheckoutBuilder\\' => 'checkout-builder/',
    ];

    foreach ($class_map as $ns => $dir) {
        if (strncmp($ns, $relative_class, strlen($ns)) === 0) {
            $relative_class = substr($relative_class, strlen($ns));
            $base_dir = EASYCHECKOUT_PLUGIN_DIR . $dir;
            break;
        }
    }

    // Convert class name to file name
    $file = $base_dir . 'class-' . strtolower(str_replace(['_', '\\'], ['-', '/'], $relative_class)) . '.php';

    if (file_exists($file)) {
        require $file;
    }
});

// Bereinigung von JSON-Daten aus Anfragen (easycheckout_post_json() u. a.).
require_once EASYCHECKOUT_PLUGIN_DIR . 'includes/functions-sanitize.php';
// Kundenseitige Checkout-Übersetzungen (Funktionsdatei, kein Autoload).
require_once EASYCHECKOUT_PLUGIN_DIR . 'includes/checkout-i18n.php';
// Merchant-Dashboard-Übersetzungen (nutzt easycheckout_checkout_locale()).
require_once EASYCHECKOUT_PLUGIN_DIR . 'includes/dashboard-i18n.php';

/**
 * Plugin activation hook
 */
function easycheckout_activate() {
    global $wpdb;

    $table_name = $wpdb->prefix . 'easycheckout_transactions';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE IF NOT EXISTS $table_name (
        id BIGINT PRIMARY KEY AUTO_INCREMENT,
        order_id BIGINT,
        wc_order_id BIGINT,
        ec_order_id VARCHAR(255),
        ec_checkout_slug VARCHAR(255),
        status VARCHAR(50),
        amount DECIMAL(10,2),
        currency VARCHAR(3) DEFAULT 'CHF',
        payment_method VARCHAR(50),
        customer_email VARCHAR(255),
        customer_name VARCHAR(255),
        webhook_received TINYINT(1) DEFAULT 0,
        metadata LONGTEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_ec_order_id (ec_order_id),
        INDEX idx_wc_order_id (wc_order_id),
        INDEX idx_status (status)
    ) $charset_collate;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);

    // Set default options
    $defaults = [
        'easycheckout_api_url' => 'https://www.easycheckout.ch',
        'easycheckout_test_mode' => 'yes',
        'easycheckout_payment_methods' => ['card', 'twint'],
        'easycheckout_debug_mode' => 'no',
    ];

    foreach ($defaults as $key => $value) {
        if (get_option($key) === false) {
            add_option($key, $value);
        }
    }

    // Flush rewrite rules for custom post type
    flush_rewrite_rules();
}
register_activation_hook(__FILE__, 'easycheckout_activate');

/**
 * Plugin deactivation hook
 */
function easycheckout_deactivate() {
    wp_clear_scheduled_hook('easycheckout_ensure_webhook');
    flush_rewrite_rules();
}
register_deactivation_hook(__FILE__, 'easycheckout_deactivate');

/**
 * Initialize the plugin
 */
function easycheckout_init() {
    // Übersetzungen: WordPress.org lädt sie automatisch; die Self-Hosting-
    // Fassung lädt die mitgelieferten in Updater::__construct().

    // Initialize core plugin
    EasyCheckout\EasyCheckout::instance();
}
add_action('plugins_loaded', 'easycheckout_init', 10);

/**
 * Präfix-Umstellung ab 1.0.90: Checkout-Beiträge hiessen bis dahin
 * „ec_checkout" mit Meta-Feldern „_ec_*". WordPress.org verlangt ein
 * eindeutiges Präfix; bestehende Einträge werden einmalig umbenannt, damit
 * vorhandene Checkouts und ihre Einstellungen erhalten bleiben.
 */
function easycheckout_migrate_prefixes() {
    if (get_option('easycheckout_prefix_version') === '2') {
        return;
    }
    global $wpdb;
    // phpcs:disable WordPress.DB.DirectDatabaseQuery -- einmalige Umbenennung, kein Cache betroffen.
    $wpdb->update($wpdb->posts, ['post_type' => 'easycheckout_page'], ['post_type' => 'ec_checkout']);
    $keys = ['checkout_slug', 'description', 'currency', 'vat_rate', 'success_url', 'cancel_url',
        'terms_url', 'logo', 'primary_color', 'payment_methods', 'products', 'email_notifications'];
    foreach ($keys as $key) {
        $wpdb->update($wpdb->postmeta, ['meta_key' => '_easycheckout_' . $key], ['meta_key' => '_ec_' . $key]);
    }
    // phpcs:enable
    wp_cache_flush();
    update_option('easycheckout_prefix_version', '2');
}
add_action('init', 'easycheckout_migrate_prefixes', 1);

/**
 * Rewrite-Rules nach Plugin-Updates automatisch neu schreiben: Auto-Updates
 * durchlaufen KEINEN Activation-Hook, Rewrite-Aenderungen (z.B. CPT-Slug
 * checkout -> ec-checkout) griffen sonst erst nach manuellem Speichern der
 * Permalinks. Laeuft einmal pro Versionswechsel, spaet auf init (nach der
 * CPT-/Endpoint-Registrierung).
 */
add_action('init', function() {
    if (get_option('easycheckout_rewrite_version') !== EASYCHECKOUT_VERSION) {
        flush_rewrite_rules();
        update_option('easycheckout_rewrite_version', EASYCHECKOUT_VERSION);
    }
}, 99);

/**
 * Declare WooCommerce HPOS compatibility
 */
add_action('before_woocommerce_init', function() {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

/**
 * Add settings link to plugins page
 */
add_filter('plugin_action_links_' . EASYCHECKOUT_PLUGIN_BASENAME, function($links) {
    $settings_link = '<a href="' . admin_url('admin.php?page=easycheckout-settings') . '">' . __('Settings', 'obloo-checkout') . '</a>';
    array_unshift($links, $settings_link);
    return $links;
});
