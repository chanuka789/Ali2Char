<?php
/**
 * Core Plugin Class
 *
 * @package AliDropship
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AliDropship_Core
 * Core functionality and utilities
 */
class AliDropship_Core {

    /**
     * Log levels
     */
    const LOG_ERROR = 'error';
    const LOG_WARNING = 'warning';
    const LOG_INFO = 'info';
    const LOG_DEBUG = 'debug';

    /**
     * Constructor
     */
    public function __construct() {
        $this->init_hooks();
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        // Add custom cron intervals
        add_filter('cron_schedules', array($this, 'add_cron_intervals'));

        // Cron event handlers
        add_action('ali_dropship_sync_products', array($this, 'handle_product_sync'));
        add_action('ali_dropship_sync_prices', array($this, 'handle_price_sync'));
        add_action('ali_dropship_sync_stock', array($this, 'handle_stock_sync'));
        add_action('ali_dropship_update_tracking', array($this, 'handle_tracking_update'));
        add_action('ali_dropship_process_import_queue', array($this, 'handle_import_queue'));
        add_action('ali_dropship_cleanup_logs', array($this, 'handle_log_cleanup'));
    }

    /**
     * Add custom cron intervals
     *
     * @param array $schedules Existing schedules
     * @return array
     */
    public function add_cron_intervals($schedules) {
        $schedules['every_five_minutes'] = array(
            'interval' => 300,
            'display'  => __('Every Five Minutes', 'ali-dropship'),
        );

        $schedules['every_ten_minutes'] = array(
            'interval' => 600,
            'display'  => __('Every Ten Minutes', 'ali-dropship'),
        );

        $schedules['every_thirty_minutes'] = array(
            'interval' => 1800,
            'display'  => __('Every Thirty Minutes', 'ali-dropship'),
        );

        return $schedules;
    }

    /**
     * Handle product sync cron
     */
    public function handle_product_sync() {
        if (class_exists('AliDropship_Sync_Manager')) {
            $sync = new AliDropship_Sync_Manager();
            $sync->sync_all_products();
        }
    }

    /**
     * Handle price sync cron
     */
    public function handle_price_sync() {
        if (class_exists('AliDropship_Price_Sync')) {
            $sync = new AliDropship_Price_Sync();
            $sync->sync_prices();
        }
    }

    /**
     * Handle stock sync cron
     */
    public function handle_stock_sync() {
        if (class_exists('AliDropship_Stock_Sync')) {
            $sync = new AliDropship_Stock_Sync();
            $sync->sync_stock();
        }
    }

    /**
     * Handle tracking update cron
     */
    public function handle_tracking_update() {
        if (class_exists('AliDropship_Tracking_Manager')) {
            $tracking = new AliDropship_Tracking_Manager();
            $tracking->update_tracking();
        }
    }

    /**
     * Handle import queue processing
     */
    public function handle_import_queue() {
        if (class_exists('AliDropship_Bulk_Importer')) {
            $importer = new AliDropship_Bulk_Importer();
            $importer->process_queue();
        }
    }

    /**
     * Handle log cleanup
     */
    public function handle_log_cleanup() {
        global $wpdb;

        // Delete logs older than 30 days
        $table = $wpdb->prefix . 'ali_sync_log';
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM $table WHERE sync_date < %s",
                date('Y-m-d H:i:s', strtotime('-30 days'))
            )
        );
    }

    /**
     * Log message
     *
     * @param string $message Log message
     * @param string $level Log level
     * @param array $context Additional context
     */
    public static function log($message, $level = self::LOG_INFO, $context = array()) {
        $settings = get_option('ali_dropship_settings', array());

        // Only log in debug mode (except errors)
        if ($level !== self::LOG_ERROR && empty($settings['debug_mode'])) {
            return;
        }

        $log_entry = array(
            'timestamp' => current_time('mysql'),
            'level'     => $level,
            'message'   => $message,
            'context'   => $context,
        );

        // Log to file
        $log_file = ALI_DROPSHIP_PLUGIN_DIR . 'logs/debug.log';
        $log_dir = dirname($log_file);

        if (!file_exists($log_dir)) {
            wp_mkdir_p($log_dir);
        }

        $formatted = sprintf(
            "[%s] [%s] %s %s\n",
            $log_entry['timestamp'],
            strtoupper($level),
            $message,
            !empty($context) ? json_encode($context) : ''
        );

        error_log($formatted, 3, $log_file);

        // For errors, also use WordPress error log
        if ($level === self::LOG_ERROR) {
            error_log('AliDropship Error: ' . $message);
        }
    }

    /**
     * Get plugin setting
     *
     * @param string $key Setting key
     * @param mixed $default Default value
     * @return mixed
     */
    public static function get_setting($key, $default = null) {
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
    public static function update_setting($key, $value) {
        $settings = get_option('ali_dropship_settings', array());
        $settings[$key] = $value;
        return update_option('ali_dropship_settings', $settings);
    }

    /**
     * Get all settings
     *
     * @return array
     */
    public static function get_all_settings() {
        return get_option('ali_dropship_settings', array());
    }

    /**
     * Update multiple settings
     *
     * @param array $new_settings Settings to update
     * @return bool
     */
    public static function update_settings($new_settings) {
        $settings = get_option('ali_dropship_settings', array());
        $settings = array_merge($settings, $new_settings);
        return update_option('ali_dropship_settings', $settings);
    }

    /**
     * Convert currency
     *
     * @param float $amount Amount to convert
     * @param string $from From currency
     * @param string $to To currency
     * @return float
     */
    public static function convert_currency($amount, $from, $to) {
        if ($from === $to) {
            return $amount;
        }

        $rate = self::get_exchange_rate($from, $to);
        return $amount * $rate;
    }

    /**
     * Get exchange rate
     *
     * @param string $from From currency
     * @param string $to To currency
     * @return float
     */
    public static function get_exchange_rate($from, $to) {
        $cache_key = 'ali_dropship_rate_' . $from . '_' . $to;
        $rate = get_transient($cache_key);

        if ($rate !== false) {
            return (float) $rate;
        }

        // Try to get from API
        $rate = self::fetch_exchange_rate($from, $to);

        if ($rate) {
            set_transient($cache_key, $rate, 6 * HOUR_IN_SECONDS);
            return $rate;
        }

        // Default rate
        return 1.0;
    }

    /**
     * Fetch exchange rate from API
     *
     * @param string $from From currency
     * @param string $to To currency
     * @return float|false
     */
    private static function fetch_exchange_rate($from, $to) {
        // Using exchangerate.host API (free)
        $url = sprintf(
            'https://api.exchangerate.host/convert?from=%s&to=%s',
            strtoupper($from),
            strtoupper($to)
        );

        $response = wp_remote_get($url, array('timeout' => 10));

        if (is_wp_error($response)) {
            self::log('Exchange rate API error: ' . $response->get_error_message(), self::LOG_ERROR);
            return false;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (isset($body['result'])) {
            return (float) $body['result'];
        }

        return false;
    }

    /**
     * Format price
     *
     * @param float $price Price to format
     * @param string $currency Currency code
     * @return string
     */
    public static function format_price($price, $currency = null) {
        if (!$currency) {
            $currency = get_woocommerce_currency();
        }

        return wc_price($price, array('currency' => $currency));
    }

    /**
     * Sanitize HTML
     *
     * @param string $html HTML to sanitize
     * @return string
     */
    public static function sanitize_html($html) {
        $allowed_tags = array(
            'p'      => array('class' => array(), 'style' => array()),
            'br'     => array(),
            'strong' => array(),
            'b'      => array(),
            'em'     => array(),
            'i'      => array(),
            'ul'     => array('class' => array()),
            'ol'     => array('class' => array()),
            'li'     => array('class' => array()),
            'h1'     => array('class' => array()),
            'h2'     => array('class' => array()),
            'h3'     => array('class' => array()),
            'h4'     => array('class' => array()),
            'h5'     => array('class' => array()),
            'h6'     => array('class' => array()),
            'table'  => array('class' => array()),
            'thead'  => array(),
            'tbody'  => array(),
            'tr'     => array('class' => array()),
            'th'     => array('class' => array()),
            'td'     => array('class' => array()),
            'span'   => array('class' => array(), 'style' => array()),
            'div'    => array('class' => array(), 'style' => array()),
            'a'      => array('href' => array(), 'title' => array(), 'target' => array()),
            'img'    => array('src' => array(), 'alt' => array(), 'class' => array()),
        );

        return wp_kses($html, $allowed_tags);
    }

    /**
     * Generate unique SKU
     *
     * @param string $prefix SKU prefix
     * @return string
     */
    public static function generate_sku($prefix = 'ALI') {
        $unique = strtoupper(substr(md5(uniqid(mt_rand(), true)), 0, 8));
        return $prefix . '-' . $unique;
    }

    /**
     * Extract AliExpress product ID from URL
     *
     * @param string $url AliExpress URL
     * @return string|false
     */
    public static function extract_product_id($url) {
        // Pattern: /item/PRODUCT_ID.html or /item/title/PRODUCT_ID.html
        if (preg_match('/\/item\/(?:[^\/]+\/)?(\d+)\.html/', $url, $matches)) {
            return $matches[1];
        }

        // Pattern: product/PRODUCT_ID
        if (preg_match('/product\/(\d+)/', $url, $matches)) {
            return $matches[1];
        }

        // Pattern: productId=PRODUCT_ID
        if (preg_match('/productId=(\d+)/', $url, $matches)) {
            return $matches[1];
        }

        return false;
    }

    /**
     * Validate AliExpress URL
     *
     * @param string $url URL to validate
     * @return bool
     */
    public static function is_valid_aliexpress_url($url) {
        $parsed = parse_url($url);

        if (!$parsed || !isset($parsed['host'])) {
            return false;
        }

        $valid_hosts = array(
            'aliexpress.com',
            'www.aliexpress.com',
            'aliexpress.ru',
            'www.aliexpress.ru',
            'm.aliexpress.com',
            'aliexpress.us',
            'www.aliexpress.us',
        );

        return in_array($parsed['host'], $valid_hosts);
    }

    /**
     * Get mapped product
     *
     * @param int $woo_product_id WooCommerce product ID
     * @return object|null
     */
    public static function get_mapped_product($woo_product_id) {
        global $wpdb;

        $table = $wpdb->prefix . 'ali_product_map';
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE woo_product_id = %d",
            $woo_product_id
        ));
    }

    /**
     * Get product by AliExpress ID
     *
     * @param string $ali_product_id AliExpress product ID
     * @return object|null
     */
    public static function get_product_by_ali_id($ali_product_id) {
        global $wpdb;

        $table = $wpdb->prefix . 'ali_product_map';
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE ali_product_id = %s",
            $ali_product_id
        ));
    }

    /**
     * Check if product is imported
     *
     * @param string $ali_product_id AliExpress product ID
     * @return bool
     */
    public static function is_product_imported($ali_product_id) {
        return self::get_product_by_ali_id($ali_product_id) !== null;
    }

    /**
     * Get import statistics
     *
     * @return array
     */
    public static function get_import_stats() {
        global $wpdb;

        $map_table = $wpdb->prefix . 'ali_product_map';
        $queue_table = $wpdb->prefix . 'ali_import_queue';

        return array(
            'total_products' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $map_table"),
            'synced_products' => (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM $map_table WHERE sync_status = 'synced'"
            ),
            'pending_sync' => (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM $map_table WHERE sync_status = 'pending'"
            ),
            'sync_errors' => (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM $map_table WHERE sync_status = 'error'"
            ),
            'queue_pending' => (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM $queue_table WHERE status = 'pending'"
            ),
            'queue_processing' => (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM $queue_table WHERE status = 'processing'"
            ),
            'queue_completed' => (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM $queue_table WHERE status = 'completed'"
            ),
            'queue_failed' => (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM $queue_table WHERE status = 'failed'"
            ),
        );
    }

    /**
     * Clean product title
     *
     * @param string $title Original title
     * @return string
     */
    public static function clean_product_title($title) {
        $settings = self::get_all_settings();

        // Remove extra whitespace
        $title = preg_replace('/\s+/', ' ', trim($title));

        // Remove special characters if enabled
        if (!empty($settings['remove_special_chars'])) {
            $title = preg_replace('/[^\p{L}\p{N}\s\-\_\.]/u', '', $title);
        }

        // Apply max length
        $max_length = isset($settings['title_max_length']) ? (int) $settings['title_max_length'] : 200;
        if (strlen($title) > $max_length) {
            $title = substr($title, 0, $max_length);
            // Cut at last space
            $title = substr($title, 0, strrpos($title, ' '));
        }

        return $title;
    }

    /**
     * Apply title template
     *
     * @param string $title Original title
     * @param array $data Product data
     * @return string
     */
    public static function apply_title_template($title, $data = array()) {
        $settings = self::get_all_settings();
        $template = isset($settings['title_template']) ? $settings['title_template'] : '{title}';

        $replacements = array(
            '{title}' => $title,
            '{brand}' => isset($data['brand']) ? $data['brand'] : '',
            '{category}' => isset($data['category']) ? $data['category'] : '',
            '{sku}' => isset($data['sku']) ? $data['sku'] : '',
        );

        return str_replace(array_keys($replacements), array_values($replacements), $template);
    }

    /**
     * Clean product description
     *
     * @param string $description Original description
     * @return string
     */
    public static function clean_description($description) {
        $settings = self::get_all_settings();

        // Remove seller info if enabled
        if (!empty($settings['remove_seller_info'])) {
            $patterns = array(
                '/<div[^>]*class="[^"]*seller[^"]*"[^>]*>.*?<\/div>/is',
                '/<p[^>]*>.*?(contact|seller|store|shop).*?<\/p>/is',
                '/dear\s+(buyer|customer|friend)/i',
            );
            $description = preg_replace($patterns, '', $description);
        }

        // Remove shipping info if enabled
        if (!empty($settings['remove_shipping_info'])) {
            $patterns = array(
                '/<div[^>]*class="[^"]*shipping[^"]*"[^>]*>.*?<\/div>/is',
                '/<p[^>]*>.*?(shipping|delivery|dispatch).*?<\/p>/is',
            );
            $description = preg_replace($patterns, '', $description);
        }

        // Clean HTML
        $description = self::sanitize_html($description);

        return $description;
    }
}

// Initialize
new AliDropship_Core();
