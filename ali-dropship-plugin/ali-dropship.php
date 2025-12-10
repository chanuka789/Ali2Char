<?php
/**
 * Plugin Name: AliExpress Dropshipping for WooCommerce
 * Plugin URI: https://ali2char.com
 * Description: Import products from AliExpress to WooCommerce with automated price sync, order fulfillment, and Chrome extension support.
 * Version: 1.0.0
 * Author: Ali2Char
 * Author URI: https://ali2char.com
 * License: GPL-2.0+
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain: ali-dropship
 * Domain Path: /languages
 * Requires at least: 5.8
 * Tested up to: 6.4
 * Requires PHP: 7.4
 * WC requires at least: 6.0
 * WC tested up to: 8.4
 *
 * @package AliDropship
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Plugin constants
define('ALI_DROPSHIP_VERSION', '1.0.0');
define('ALI_DROPSHIP_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('ALI_DROPSHIP_PLUGIN_URL', plugin_dir_url(__FILE__));
define('ALI_DROPSHIP_PLUGIN_BASENAME', plugin_basename(__FILE__));
define('ALI_DROPSHIP_DB_VERSION', '1.0.0');

// Autoloader
spl_autoload_register(function ($class) {
    $prefix = 'AliDropship\\';
    $base_dir = ALI_DROPSHIP_PLUGIN_DIR . 'includes/';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relative_class = substr($class, $len);
    $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';

    if (file_exists($file)) {
        require $file;
    }
});

/**
 * Main plugin class
 */
final class AliDropship {

    /**
     * Single instance
     *
     * @var AliDropship
     */
    private static $instance = null;

    /**
     * Plugin components
     */
    public $api;
    public $importer;
    public $sync;
    public $pricing;
    public $orders;
    public $reviews;
    public $admin;

    /**
     * Get single instance
     *
     * @return AliDropship
     */
    public static function instance() {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct() {
        $this->check_requirements();
        $this->init_hooks();
    }

    /**
     * Check plugin requirements
     */
    private function check_requirements() {
        if (!$this->meets_requirements()) {
            add_action('admin_notices', array($this, 'requirements_notice'));
            return;
        }
    }

    /**
     * Check if requirements are met
     *
     * @return bool
     */
    private function meets_requirements() {
        // Check PHP version
        if (version_compare(PHP_VERSION, '7.4', '<')) {
            return false;
        }

        // Check WordPress version
        if (version_compare(get_bloginfo('version'), '5.8', '<')) {
            return false;
        }

        return true;
    }

    /**
     * Display requirements notice
     */
    public function requirements_notice() {
        ?>
        <div class="notice notice-error">
            <p>
                <?php
                printf(
                    esc_html__('AliExpress Dropshipping requires PHP 7.4+ and WordPress 5.8+. Your environment: PHP %s, WordPress %s', 'ali-dropship'),
                    PHP_VERSION,
                    get_bloginfo('version')
                );
                ?>
            </p>
        </div>
        <?php
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));

        add_action('plugins_loaded', array($this, 'init'));
        add_action('init', array($this, 'load_textdomain'));
    }

    /**
     * Plugin activation
     */
    public function activate() {
        require_once ALI_DROPSHIP_PLUGIN_DIR . 'includes/class-activator.php';
        AliDropship_Activator::activate();
    }

    /**
     * Plugin deactivation
     */
    public function deactivate() {
        require_once ALI_DROPSHIP_PLUGIN_DIR . 'includes/class-deactivator.php';
        AliDropship_Deactivator::deactivate();
    }

    /**
     * Initialize plugin
     */
    public function init() {
        // Check if WooCommerce is active
        if (!class_exists('WooCommerce')) {
            add_action('admin_notices', array($this, 'woocommerce_notice'));
            return;
        }

        $this->load_dependencies();
        $this->init_components();
    }

    /**
     * Display WooCommerce notice
     */
    public function woocommerce_notice() {
        ?>
        <div class="notice notice-error">
            <p>
                <?php esc_html_e('AliExpress Dropshipping requires WooCommerce to be installed and activated.', 'ali-dropship'); ?>
            </p>
        </div>
        <?php
    }

    /**
     * Load dependencies
     */
    private function load_dependencies() {
        // Core classes
        require_once ALI_DROPSHIP_PLUGIN_DIR . 'includes/class-loader.php';
        require_once ALI_DROPSHIP_PLUGIN_DIR . 'includes/class-core.php';

        // API classes
        require_once ALI_DROPSHIP_PLUGIN_DIR . 'includes/api/class-aliexpress-api.php';
        require_once ALI_DROPSHIP_PLUGIN_DIR . 'includes/api/class-rest-api.php';
        require_once ALI_DROPSHIP_PLUGIN_DIR . 'includes/api/class-scraper.php';

        // Importer classes
        require_once ALI_DROPSHIP_PLUGIN_DIR . 'includes/importers/class-product-importer.php';
        require_once ALI_DROPSHIP_PLUGIN_DIR . 'includes/importers/class-image-importer.php';
        require_once ALI_DROPSHIP_PLUGIN_DIR . 'includes/importers/class-review-importer.php';
        require_once ALI_DROPSHIP_PLUGIN_DIR . 'includes/importers/class-bulk-importer.php';

        // Sync classes
        require_once ALI_DROPSHIP_PLUGIN_DIR . 'includes/sync/class-price-sync.php';
        require_once ALI_DROPSHIP_PLUGIN_DIR . 'includes/sync/class-stock-sync.php';
        require_once ALI_DROPSHIP_PLUGIN_DIR . 'includes/sync/class-sync-manager.php';

        // Pricing classes
        require_once ALI_DROPSHIP_PLUGIN_DIR . 'includes/pricing/class-pricing-rules.php';
        require_once ALI_DROPSHIP_PLUGIN_DIR . 'includes/pricing/class-profit-calculator.php';

        // Order classes
        require_once ALI_DROPSHIP_PLUGIN_DIR . 'includes/orders/class-order-fulfillment.php';
        require_once ALI_DROPSHIP_PLUGIN_DIR . 'includes/orders/class-tracking-manager.php';

        // Review classes
        require_once ALI_DROPSHIP_PLUGIN_DIR . 'includes/reviews/class-review-manager.php';

        // Admin classes
        if (is_admin()) {
            require_once ALI_DROPSHIP_PLUGIN_DIR . 'admin/class-admin.php';
        }

        // Public classes
        require_once ALI_DROPSHIP_PLUGIN_DIR . 'public/class-public.php';
    }

    /**
     * Initialize components
     */
    private function init_components() {
        // Initialize API
        $this->api = new AliDropship_AliExpress_API();

        // Initialize REST API
        new AliDropship_REST_API();

        // Initialize importer
        $this->importer = new AliDropship_Product_Importer();

        // Initialize sync
        $this->sync = new AliDropship_Sync_Manager();

        // Initialize pricing
        $this->pricing = new AliDropship_Pricing_Rules();

        // Initialize orders
        $this->orders = new AliDropship_Order_Fulfillment();

        // Initialize reviews
        $this->reviews = new AliDropship_Review_Manager();

        // Initialize admin
        if (is_admin()) {
            $this->admin = new AliDropship_Admin();
        }

        // Initialize public
        new AliDropship_Public();
    }

    /**
     * Load text domain
     */
    public function load_textdomain() {
        load_plugin_textdomain(
            'ali-dropship',
            false,
            dirname(ALI_DROPSHIP_PLUGIN_BASENAME) . '/languages/'
        );
    }

    /**
     * Get plugin settings
     *
     * @param string $key Setting key
     * @param mixed $default Default value
     * @return mixed
     */
    public function get_setting($key, $default = null) {
        $settings = get_option('ali_dropship_settings', array());
        return isset($settings[$key]) ? $settings[$key] : $default;
    }

    /**
     * Update plugin setting
     *
     * @param string $key Setting key
     * @param mixed $value Setting value
     * @return bool
     */
    public function update_setting($key, $value) {
        $settings = get_option('ali_dropship_settings', array());
        $settings[$key] = $value;
        return update_option('ali_dropship_settings', $settings);
    }
}

/**
 * Main instance of AliDropship
 *
 * @return AliDropship
 */
function ali_dropship() {
    return AliDropship::instance();
}

// Initialize
ali_dropship();
