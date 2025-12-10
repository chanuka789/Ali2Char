<?php
/**
 * Plugin Activator
 *
 * @package AliDropship
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AliDropship_Activator
 */
class AliDropship_Activator {

    /**
     * Activation handler
     */
    public static function activate() {
        self::create_tables();
        self::create_options();
        self::schedule_events();
        self::create_capabilities();

        // Flush rewrite rules
        flush_rewrite_rules();

        // Store version
        update_option('ali_dropship_version', ALI_DROPSHIP_VERSION);
        update_option('ali_dropship_db_version', ALI_DROPSHIP_DB_VERSION);
    }

    /**
     * Create database tables
     */
    private static function create_tables() {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        // Import queue table
        $table_import_queue = $wpdb->prefix . 'ali_import_queue';
        $sql_import_queue = "CREATE TABLE $table_import_queue (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            product_url varchar(500) NOT NULL,
            ali_product_id varchar(50) NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            import_settings longtext,
            error_message text,
            retry_count int(11) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY ali_product_id (ali_product_id),
            KEY status (status)
        ) $charset_collate;";

        // Product mapping table
        $table_product_map = $wpdb->prefix . 'ali_product_map';
        $sql_product_map = "CREATE TABLE $table_product_map (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            woo_product_id bigint(20) unsigned NOT NULL,
            ali_product_id varchar(50) NOT NULL,
            ali_url varchar(500) NOT NULL,
            ali_shop_id varchar(50),
            ali_shop_name varchar(255),
            original_price decimal(10,2),
            original_currency varchar(10) DEFAULT 'USD',
            last_sync datetime,
            sync_status varchar(20) DEFAULT 'pending',
            sync_errors text,
            import_date datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            product_data longtext,
            PRIMARY KEY (id),
            UNIQUE KEY woo_product_id (woo_product_id),
            KEY ali_product_id (ali_product_id),
            KEY sync_status (sync_status)
        ) $charset_collate;";

        // Variation mapping table
        $table_variation_map = $wpdb->prefix . 'ali_variation_map';
        $sql_variation_map = "CREATE TABLE $table_variation_map (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            woo_variation_id bigint(20) unsigned NOT NULL,
            woo_product_id bigint(20) unsigned NOT NULL,
            ali_sku_id varchar(100) NOT NULL,
            ali_product_id varchar(50) NOT NULL,
            ali_sku_attr text,
            original_price decimal(10,2),
            last_sync datetime,
            PRIMARY KEY (id),
            UNIQUE KEY woo_variation_id (woo_variation_id),
            KEY ali_sku_id (ali_sku_id),
            KEY woo_product_id (woo_product_id)
        ) $charset_collate;";

        // Price rules table
        $table_price_rules = $wpdb->prefix . 'ali_price_rules';
        $sql_price_rules = "CREATE TABLE $table_price_rules (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            rule_name varchar(255) NOT NULL,
            rule_type varchar(50) NOT NULL,
            rule_value longtext NOT NULL,
            categories longtext,
            min_price decimal(10,2),
            max_price decimal(10,2),
            priority int(11) NOT NULL DEFAULT 0,
            is_active tinyint(1) NOT NULL DEFAULT 1,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY is_active (is_active),
            KEY priority (priority)
        ) $charset_collate;";

        // Orders table
        $table_orders = $wpdb->prefix . 'ali_orders';
        $sql_orders = "CREATE TABLE $table_orders (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            woo_order_id bigint(20) unsigned NOT NULL,
            woo_order_item_id bigint(20) unsigned,
            ali_order_id varchar(50),
            ali_product_id varchar(50),
            fulfillment_status varchar(50) NOT NULL DEFAULT 'pending',
            tracking_number varchar(100),
            tracking_url varchar(500),
            shipping_carrier varchar(100),
            fulfillment_date datetime,
            shipped_date datetime,
            delivered_date datetime,
            notes text,
            error_message text,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY woo_order_id (woo_order_id),
            KEY ali_order_id (ali_order_id),
            KEY fulfillment_status (fulfillment_status)
        ) $charset_collate;";

        // Sync log table
        $table_sync_log = $wpdb->prefix . 'ali_sync_log';
        $sql_sync_log = "CREATE TABLE $table_sync_log (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            product_id bigint(20) unsigned NOT NULL,
            sync_type varchar(50) NOT NULL,
            old_value text,
            new_value text,
            status varchar(20) NOT NULL DEFAULT 'success',
            message text,
            sync_date datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY product_id (product_id),
            KEY sync_type (sync_type),
            KEY sync_date (sync_date)
        ) $charset_collate;";

        // Reviews table
        $table_reviews = $wpdb->prefix . 'ali_reviews';
        $sql_reviews = "CREATE TABLE $table_reviews (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            woo_product_id bigint(20) unsigned NOT NULL,
            ali_product_id varchar(50) NOT NULL,
            ali_review_id varchar(100),
            reviewer_name varchar(255),
            reviewer_country varchar(100),
            rating int(11) NOT NULL,
            review_content text,
            review_images longtext,
            review_date datetime,
            is_imported tinyint(1) NOT NULL DEFAULT 0,
            woo_comment_id bigint(20) unsigned,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY woo_product_id (woo_product_id),
            KEY ali_product_id (ali_product_id),
            KEY is_imported (is_imported)
        ) $charset_collate;";

        // Suppliers table
        $table_suppliers = $wpdb->prefix . 'ali_suppliers';
        $sql_suppliers = "CREATE TABLE $table_suppliers (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            shop_id varchar(50) NOT NULL,
            shop_name varchar(255) NOT NULL,
            shop_url varchar(500),
            rating decimal(3,2),
            feedback_score int(11),
            positive_feedback decimal(5,2),
            status varchar(20) NOT NULL DEFAULT 'active',
            notes text,
            is_blacklisted tinyint(1) NOT NULL DEFAULT 0,
            is_preferred tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY shop_id (shop_id),
            KEY status (status)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql_import_queue);
        dbDelta($sql_product_map);
        dbDelta($sql_variation_map);
        dbDelta($sql_price_rules);
        dbDelta($sql_orders);
        dbDelta($sql_sync_log);
        dbDelta($sql_reviews);
        dbDelta($sql_suppliers);
    }

    /**
     * Create default options
     */
    private static function create_options() {
        $default_settings = array(
            // General settings
            'api_key' => '',
            'api_secret' => '',
            'api_tracking_id' => '',
            'default_language' => 'en',
            'default_currency' => 'USD',

            // Import settings
            'default_product_status' => 'draft',
            'import_images' => true,
            'image_storage' => 'local', // local or external
            'import_description' => true,
            'import_specifications' => true,
            'import_variations' => true,
            'max_images' => 10,
            'image_size' => 'large', // small, medium, large, original

            // Title settings
            'title_template' => '{title}',
            'remove_brand' => true,
            'title_max_length' => 200,
            'remove_special_chars' => true,

            // Description settings
            'description_template' => '{description}',
            'remove_seller_info' => true,
            'remove_shipping_info' => true,

            // Pricing settings
            'default_markup_type' => 'percentage',
            'default_markup_value' => 100,
            'round_prices' => true,
            'round_to' => 0.99,
            'include_shipping' => false,
            'compare_at_price_markup' => 50,

            // Sync settings
            'auto_sync' => true,
            'sync_interval' => 'daily', // hourly, twice_daily, daily, weekly
            'sync_price' => true,
            'sync_stock' => true,
            'sync_availability' => true,
            'low_stock_threshold' => 5,
            'out_of_stock_action' => 'draft', // draft, delete, notify

            // Order settings
            'auto_fulfill' => false,
            'tracking_email' => true,
            'tracking_email_template' => '',

            // Review settings
            'import_reviews' => true,
            'min_review_rating' => 4,
            'max_reviews' => 20,
            'translate_reviews' => false,

            // Chrome extension
            'chrome_api_key' => wp_generate_password(32, false),
            'chrome_allowed_domains' => array(),

            // Advanced
            'rate_limit' => 10, // requests per minute
            'debug_mode' => false,
            'delete_data_on_uninstall' => false,
        );

        add_option('ali_dropship_settings', $default_settings);

        // Create default price rule
        self::create_default_price_rule();
    }

    /**
     * Create default price rule
     */
    private static function create_default_price_rule() {
        global $wpdb;

        $table = $wpdb->prefix . 'ali_price_rules';
        $existing = $wpdb->get_var("SELECT COUNT(*) FROM $table");

        if ($existing == 0) {
            $wpdb->insert($table, array(
                'rule_name' => 'Default Markup',
                'rule_type' => 'percentage',
                'rule_value' => json_encode(array('value' => 100)),
                'priority' => 0,
                'is_active' => 1,
            ));
        }
    }

    /**
     * Schedule cron events
     */
    private static function schedule_events() {
        // Product sync
        if (!wp_next_scheduled('ali_dropship_sync_products')) {
            wp_schedule_event(time(), 'daily', 'ali_dropship_sync_products');
        }

        // Price sync
        if (!wp_next_scheduled('ali_dropship_sync_prices')) {
            wp_schedule_event(time(), 'twicedaily', 'ali_dropship_sync_prices');
        }

        // Stock sync
        if (!wp_next_scheduled('ali_dropship_sync_stock')) {
            wp_schedule_event(time(), 'hourly', 'ali_dropship_sync_stock');
        }

        // Order tracking update
        if (!wp_next_scheduled('ali_dropship_update_tracking')) {
            wp_schedule_event(time(), 'hourly', 'ali_dropship_update_tracking');
        }

        // Import queue processor
        if (!wp_next_scheduled('ali_dropship_process_import_queue')) {
            wp_schedule_event(time(), 'every_five_minutes', 'ali_dropship_process_import_queue');
        }

        // Cleanup old logs
        if (!wp_next_scheduled('ali_dropship_cleanup_logs')) {
            wp_schedule_event(time(), 'daily', 'ali_dropship_cleanup_logs');
        }
    }

    /**
     * Create custom capabilities
     */
    private static function create_capabilities() {
        $admin_role = get_role('administrator');

        if ($admin_role) {
            $admin_role->add_cap('manage_ali_dropship');
            $admin_role->add_cap('import_ali_products');
            $admin_role->add_cap('edit_ali_settings');
            $admin_role->add_cap('view_ali_reports');
            $admin_role->add_cap('fulfill_ali_orders');
        }

        // Create shop manager capabilities
        $shop_manager = get_role('shop_manager');

        if ($shop_manager) {
            $shop_manager->add_cap('manage_ali_dropship');
            $shop_manager->add_cap('import_ali_products');
            $shop_manager->add_cap('view_ali_reports');
            $shop_manager->add_cap('fulfill_ali_orders');
        }
    }
}
