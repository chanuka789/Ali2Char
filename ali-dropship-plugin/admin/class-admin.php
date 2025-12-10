<?php
/**
 * Admin Class
 *
 * @package AliDropship
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AliDropship_Admin
 */
class AliDropship_Admin {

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
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_styles'));

        // AJAX handlers
        add_action('wp_ajax_ali_dropship_import_product', array($this, 'ajax_import_product'));
        add_action('wp_ajax_ali_dropship_bulk_import', array($this, 'ajax_bulk_import'));
        add_action('wp_ajax_ali_dropship_get_product_preview', array($this, 'ajax_get_product_preview'));
        add_action('wp_ajax_ali_dropship_sync_product', array($this, 'ajax_sync_product'));
        add_action('wp_ajax_ali_dropship_save_settings', array($this, 'ajax_save_settings'));
        add_action('wp_ajax_ali_dropship_get_import_queue', array($this, 'ajax_get_import_queue'));
        add_action('wp_ajax_ali_dropship_delete_queue_item', array($this, 'ajax_delete_queue_item'));
        add_action('wp_ajax_ali_dropship_test_api', array($this, 'ajax_test_api'));
        add_action('wp_ajax_ali_dropship_search_products', array($this, 'ajax_search_products'));
        add_action('wp_ajax_ali_dropship_get_statistics', array($this, 'ajax_get_statistics'));
        add_action('wp_ajax_ali_dropship_regenerate_api_key', array($this, 'ajax_regenerate_api_key'));
        add_action('wp_ajax_ali_dropship_get_orders', array($this, 'ajax_get_orders'));
        add_action('wp_ajax_ali_dropship_fulfill_order', array($this, 'ajax_fulfill_order'));
        add_action('wp_ajax_ali_dropship_import_reviews', array($this, 'ajax_import_reviews'));

        // Add plugin action links
        add_filter('plugin_action_links_' . ALI_DROPSHIP_PLUGIN_BASENAME, array($this, 'add_action_links'));

        // Add WooCommerce product tab
        add_filter('woocommerce_product_data_tabs', array($this, 'add_product_tab'));
        add_action('woocommerce_product_data_panels', array($this, 'add_product_tab_content'));
        add_action('woocommerce_process_product_meta', array($this, 'save_product_meta'));

        // Add product list column
        add_filter('manage_edit-product_columns', array($this, 'add_product_column'));
        add_action('manage_product_posts_custom_column', array($this, 'render_product_column'), 10, 2);

        // Add bulk actions
        add_filter('bulk_actions-edit-product', array($this, 'add_bulk_actions'));
        add_filter('handle_bulk_actions-edit-product', array($this, 'handle_bulk_actions'), 10, 3);
    }

    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        // Main menu
        add_menu_page(
            __('AliDropship', 'ali-dropship'),
            __('AliDropship', 'ali-dropship'),
            'manage_ali_dropship',
            'ali-dropship',
            array($this, 'render_main_page'),
            'dashicons-cart',
            56
        );

        // Dashboard
        add_submenu_page(
            'ali-dropship',
            __('Dashboard', 'ali-dropship'),
            __('Dashboard', 'ali-dropship'),
            'manage_ali_dropship',
            'ali-dropship',
            array($this, 'render_main_page')
        );

        // Import Products
        add_submenu_page(
            'ali-dropship',
            __('Import Products', 'ali-dropship'),
            __('Import Products', 'ali-dropship'),
            'import_ali_products',
            'ali-dropship-import',
            array($this, 'render_main_page')
        );

        // Products
        add_submenu_page(
            'ali-dropship',
            __('Products', 'ali-dropship'),
            __('Products', 'ali-dropship'),
            'manage_ali_dropship',
            'ali-dropship-products',
            array($this, 'render_main_page')
        );

        // Orders
        add_submenu_page(
            'ali-dropship',
            __('Orders', 'ali-dropship'),
            __('Orders', 'ali-dropship'),
            'fulfill_ali_orders',
            'ali-dropship-orders',
            array($this, 'render_main_page')
        );

        // Pricing Rules
        add_submenu_page(
            'ali-dropship',
            __('Pricing Rules', 'ali-dropship'),
            __('Pricing Rules', 'ali-dropship'),
            'edit_ali_settings',
            'ali-dropship-pricing',
            array($this, 'render_main_page')
        );

        // Reviews
        add_submenu_page(
            'ali-dropship',
            __('Reviews', 'ali-dropship'),
            __('Reviews', 'ali-dropship'),
            'manage_ali_dropship',
            'ali-dropship-reviews',
            array($this, 'render_main_page')
        );

        // Settings
        add_submenu_page(
            'ali-dropship',
            __('Settings', 'ali-dropship'),
            __('Settings', 'ali-dropship'),
            'edit_ali_settings',
            'ali-dropship-settings',
            array($this, 'render_main_page')
        );
    }

    /**
     * Render main admin page
     */
    public function render_main_page() {
        ?>
        <div id="ali-dropship-admin" class="wrap">
            <div class="ali-dropship-loading">
                <div class="ali-dropship-spinner"></div>
                <p><?php esc_html_e('Loading...', 'ali-dropship'); ?></p>
            </div>
        </div>
        <?php
    }

    /**
     * Enqueue admin scripts
     *
     * @param string $hook Current admin page
     */
    public function enqueue_scripts($hook) {
        // Only load on plugin pages
        if (strpos($hook, 'ali-dropship') === false && $hook !== 'post.php' && $hook !== 'edit.php') {
            return;
        }

        // Enqueue React app
        wp_enqueue_script(
            'ali-dropship-admin',
            ALI_DROPSHIP_PLUGIN_URL . 'admin/js/admin-bundle.js',
            array('wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n'),
            ALI_DROPSHIP_VERSION,
            true
        );

        // Localize script
        wp_localize_script('ali-dropship-admin', 'aliDropshipData', array(
            'ajaxUrl'      => admin_url('admin-ajax.php'),
            'restUrl'      => rest_url('ali-dropship/v1/'),
            'nonce'        => wp_create_nonce('ali_dropship_nonce'),
            'restNonce'    => wp_create_nonce('wp_rest'),
            'pluginUrl'    => ALI_DROPSHIP_PLUGIN_URL,
            'currentPage'  => isset($_GET['page']) ? sanitize_text_field($_GET['page']) : 'ali-dropship',
            'settings'     => AliDropship_Core::get_all_settings(),
            'currency'     => get_woocommerce_currency(),
            'currencySymbol' => get_woocommerce_currency_symbol(),
            'strings'      => array(
                'importSuccess' => __('Product imported successfully!', 'ali-dropship'),
                'importError'   => __('Failed to import product.', 'ali-dropship'),
                'syncSuccess'   => __('Product synced successfully!', 'ali-dropship'),
                'syncError'     => __('Failed to sync product.', 'ali-dropship'),
                'saveSuccess'   => __('Settings saved successfully!', 'ali-dropship'),
                'saveError'     => __('Failed to save settings.', 'ali-dropship'),
                'confirmDelete' => __('Are you sure you want to delete this item?', 'ali-dropship'),
                'loading'       => __('Loading...', 'ali-dropship'),
                'processing'    => __('Processing...', 'ali-dropship'),
            ),
        ));
    }

    /**
     * Enqueue admin styles
     *
     * @param string $hook Current admin page
     */
    public function enqueue_styles($hook) {
        // Only load on plugin pages
        if (strpos($hook, 'ali-dropship') === false && $hook !== 'post.php' && $hook !== 'edit.php') {
            return;
        }

        wp_enqueue_style(
            'ali-dropship-admin',
            ALI_DROPSHIP_PLUGIN_URL . 'admin/css/admin.css',
            array('wp-components'),
            ALI_DROPSHIP_VERSION
        );
    }

    /**
     * Add plugin action links
     *
     * @param array $links Existing links
     * @return array
     */
    public function add_action_links($links) {
        $plugin_links = array(
            '<a href="' . admin_url('admin.php?page=ali-dropship-settings') . '">' . __('Settings', 'ali-dropship') . '</a>',
            '<a href="' . admin_url('admin.php?page=ali-dropship-import') . '">' . __('Import', 'ali-dropship') . '</a>',
        );

        return array_merge($plugin_links, $links);
    }

    /**
     * AJAX: Import single product
     */
    public function ajax_import_product() {
        check_ajax_referer('ali_dropship_nonce', 'nonce');

        if (!current_user_can('import_ali_products')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ali-dropship')));
        }

        $url = isset($_POST['url']) ? esc_url_raw($_POST['url']) : '';
        $settings = isset($_POST['settings']) ? json_decode(stripslashes($_POST['settings']), true) : array();

        if (empty($url)) {
            wp_send_json_error(array('message' => __('Please provide a valid AliExpress URL.', 'ali-dropship')));
        }

        if (!AliDropship_Core::is_valid_aliexpress_url($url)) {
            wp_send_json_error(array('message' => __('Invalid AliExpress URL.', 'ali-dropship')));
        }

        $importer = new AliDropship_Product_Importer();
        $result = $importer->import($url, $settings);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        wp_send_json_success(array(
            'message'    => __('Product imported successfully!', 'ali-dropship'),
            'product_id' => $result,
            'edit_url'   => get_edit_post_link($result, 'raw'),
        ));
    }

    /**
     * AJAX: Bulk import products
     */
    public function ajax_bulk_import() {
        check_ajax_referer('ali_dropship_nonce', 'nonce');

        if (!current_user_can('import_ali_products')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ali-dropship')));
        }

        $urls = isset($_POST['urls']) ? array_map('esc_url_raw', $_POST['urls']) : array();
        $settings = isset($_POST['settings']) ? json_decode(stripslashes($_POST['settings']), true) : array();

        if (empty($urls)) {
            wp_send_json_error(array('message' => __('Please provide at least one AliExpress URL.', 'ali-dropship')));
        }

        $bulk_importer = new AliDropship_Bulk_Importer();
        $result = $bulk_importer->add_to_queue($urls, $settings);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        wp_send_json_success(array(
            'message' => sprintf(__('%d products added to import queue.', 'ali-dropship'), $result),
            'count'   => $result,
        ));
    }

    /**
     * AJAX: Get product preview
     */
    public function ajax_get_product_preview() {
        check_ajax_referer('ali_dropship_nonce', 'nonce');

        if (!current_user_can('import_ali_products')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ali-dropship')));
        }

        $url = isset($_POST['url']) ? esc_url_raw($_POST['url']) : '';

        if (empty($url) || !AliDropship_Core::is_valid_aliexpress_url($url)) {
            wp_send_json_error(array('message' => __('Invalid AliExpress URL.', 'ali-dropship')));
        }

        $api = new AliDropship_AliExpress_API();
        $product = $api->get_product_details($url);

        if (is_wp_error($product)) {
            wp_send_json_error(array('message' => $product->get_error_message()));
        }

        wp_send_json_success($product);
    }

    /**
     * AJAX: Sync product
     */
    public function ajax_sync_product() {
        check_ajax_referer('ali_dropship_nonce', 'nonce');

        if (!current_user_can('manage_ali_dropship')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ali-dropship')));
        }

        $product_id = isset($_POST['product_id']) ? intval($_POST['product_id']) : 0;

        if (empty($product_id)) {
            wp_send_json_error(array('message' => __('Invalid product ID.', 'ali-dropship')));
        }

        $sync_manager = new AliDropship_Sync_Manager();
        $result = $sync_manager->sync_product($product_id);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        wp_send_json_success(array('message' => __('Product synced successfully!', 'ali-dropship')));
    }

    /**
     * AJAX: Save settings
     */
    public function ajax_save_settings() {
        check_ajax_referer('ali_dropship_nonce', 'nonce');

        if (!current_user_can('edit_ali_settings')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ali-dropship')));
        }

        $settings = isset($_POST['settings']) ? json_decode(stripslashes($_POST['settings']), true) : array();

        if (empty($settings)) {
            wp_send_json_error(array('message' => __('No settings to save.', 'ali-dropship')));
        }

        // Sanitize settings
        $sanitized = $this->sanitize_settings($settings);
        AliDropship_Core::update_settings($sanitized);

        wp_send_json_success(array('message' => __('Settings saved successfully!', 'ali-dropship')));
    }

    /**
     * Sanitize settings
     *
     * @param array $settings Settings to sanitize
     * @return array
     */
    private function sanitize_settings($settings) {
        $sanitized = array();

        foreach ($settings as $key => $value) {
            switch ($key) {
                case 'api_key':
                case 'api_secret':
                case 'api_tracking_id':
                case 'chrome_api_key':
                    $sanitized[$key] = sanitize_text_field($value);
                    break;

                case 'default_markup_value':
                case 'compare_at_price_markup':
                case 'round_to':
                case 'rate_limit':
                case 'low_stock_threshold':
                case 'max_images':
                case 'min_review_rating':
                case 'max_reviews':
                case 'title_max_length':
                    $sanitized[$key] = floatval($value);
                    break;

                case 'import_images':
                case 'import_description':
                case 'import_specifications':
                case 'import_variations':
                case 'auto_sync':
                case 'sync_price':
                case 'sync_stock':
                case 'sync_availability':
                case 'round_prices':
                case 'include_shipping':
                case 'auto_fulfill':
                case 'tracking_email':
                case 'import_reviews':
                case 'translate_reviews':
                case 'debug_mode':
                case 'delete_data_on_uninstall':
                case 'remove_brand':
                case 'remove_special_chars':
                case 'remove_seller_info':
                case 'remove_shipping_info':
                    $sanitized[$key] = (bool) $value;
                    break;

                case 'title_template':
                case 'description_template':
                case 'tracking_email_template':
                    $sanitized[$key] = wp_kses_post($value);
                    break;

                case 'chrome_allowed_domains':
                    $sanitized[$key] = is_array($value) ? array_map('sanitize_text_field', $value) : array();
                    break;

                default:
                    $sanitized[$key] = sanitize_text_field($value);
            }
        }

        return $sanitized;
    }

    /**
     * AJAX: Get import queue
     */
    public function ajax_get_import_queue() {
        check_ajax_referer('ali_dropship_nonce', 'nonce');

        if (!current_user_can('import_ali_products')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ali-dropship')));
        }

        global $wpdb;
        $table = $wpdb->prefix . 'ali_import_queue';

        $page = isset($_POST['page']) ? max(1, intval($_POST['page'])) : 1;
        $per_page = isset($_POST['per_page']) ? max(1, intval($_POST['per_page'])) : 20;
        $offset = ($page - 1) * $per_page;

        $total = $wpdb->get_var("SELECT COUNT(*) FROM $table");
        $items = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table ORDER BY created_at DESC LIMIT %d OFFSET %d",
            $per_page,
            $offset
        ));

        wp_send_json_success(array(
            'items'      => $items,
            'total'      => (int) $total,
            'page'       => $page,
            'per_page'   => $per_page,
            'total_pages' => ceil($total / $per_page),
        ));
    }

    /**
     * AJAX: Delete queue item
     */
    public function ajax_delete_queue_item() {
        check_ajax_referer('ali_dropship_nonce', 'nonce');

        if (!current_user_can('import_ali_products')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ali-dropship')));
        }

        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;

        if (empty($id)) {
            wp_send_json_error(array('message' => __('Invalid item ID.', 'ali-dropship')));
        }

        global $wpdb;
        $table = $wpdb->prefix . 'ali_import_queue';
        $wpdb->delete($table, array('id' => $id), array('%d'));

        wp_send_json_success(array('message' => __('Item deleted.', 'ali-dropship')));
    }

    /**
     * AJAX: Test API connection
     */
    public function ajax_test_api() {
        check_ajax_referer('ali_dropship_nonce', 'nonce');

        if (!current_user_can('edit_ali_settings')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ali-dropship')));
        }

        $api = new AliDropship_AliExpress_API();
        $result = $api->test_connection();

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        wp_send_json_success(array('message' => __('API connection successful!', 'ali-dropship')));
    }

    /**
     * AJAX: Search products
     */
    public function ajax_search_products() {
        check_ajax_referer('ali_dropship_nonce', 'nonce');

        if (!current_user_can('import_ali_products')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ali-dropship')));
        }

        $query = isset($_POST['query']) ? sanitize_text_field($_POST['query']) : '';
        $page = isset($_POST['page']) ? max(1, intval($_POST['page'])) : 1;
        $filters = isset($_POST['filters']) ? json_decode(stripslashes($_POST['filters']), true) : array();

        if (empty($query)) {
            wp_send_json_error(array('message' => __('Please enter a search query.', 'ali-dropship')));
        }

        $api = new AliDropship_AliExpress_API();
        $results = $api->search_products($query, $page, $filters);

        if (is_wp_error($results)) {
            wp_send_json_error(array('message' => $results->get_error_message()));
        }

        wp_send_json_success($results);
    }

    /**
     * AJAX: Get statistics
     */
    public function ajax_get_statistics() {
        check_ajax_referer('ali_dropship_nonce', 'nonce');

        if (!current_user_can('view_ali_reports')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ali-dropship')));
        }

        $stats = AliDropship_Core::get_import_stats();

        // Get order statistics
        global $wpdb;
        $orders_table = $wpdb->prefix . 'ali_orders';

        $stats['orders_pending'] = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM $orders_table WHERE fulfillment_status = 'pending'"
        );
        $stats['orders_fulfilled'] = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM $orders_table WHERE fulfillment_status = 'fulfilled'"
        );
        $stats['orders_shipped'] = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM $orders_table WHERE fulfillment_status = 'shipped'"
        );

        // Calculate profit (simplified)
        $map_table = $wpdb->prefix . 'ali_product_map';
        $products = $wpdb->get_results(
            "SELECT pm.woo_product_id, pm.original_price
            FROM $map_table pm
            WHERE pm.original_price IS NOT NULL"
        );

        $total_profit = 0;
        foreach ($products as $product) {
            $wc_product = wc_get_product($product->woo_product_id);
            if ($wc_product) {
                $sell_price = (float) $wc_product->get_price();
                $cost = (float) $product->original_price;
                $total_profit += ($sell_price - $cost);
            }
        }

        $stats['total_profit_potential'] = $total_profit;

        wp_send_json_success($stats);
    }

    /**
     * AJAX: Regenerate Chrome extension API key
     */
    public function ajax_regenerate_api_key() {
        check_ajax_referer('ali_dropship_nonce', 'nonce');

        if (!current_user_can('edit_ali_settings')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ali-dropship')));
        }

        $new_key = wp_generate_password(32, false);
        AliDropship_Core::update_setting('chrome_api_key', $new_key);

        wp_send_json_success(array(
            'message' => __('API key regenerated successfully!', 'ali-dropship'),
            'api_key' => $new_key,
        ));
    }

    /**
     * AJAX: Get orders for fulfillment
     */
    public function ajax_get_orders() {
        check_ajax_referer('ali_dropship_nonce', 'nonce');

        if (!current_user_can('fulfill_ali_orders')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ali-dropship')));
        }

        $fulfillment = new AliDropship_Order_Fulfillment();
        $orders = $fulfillment->get_orders_to_fulfill();

        wp_send_json_success($orders);
    }

    /**
     * AJAX: Fulfill order
     */
    public function ajax_fulfill_order() {
        check_ajax_referer('ali_dropship_nonce', 'nonce');

        if (!current_user_can('fulfill_ali_orders')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ali-dropship')));
        }

        $order_id = isset($_POST['order_id']) ? intval($_POST['order_id']) : 0;

        if (empty($order_id)) {
            wp_send_json_error(array('message' => __('Invalid order ID.', 'ali-dropship')));
        }

        $fulfillment = new AliDropship_Order_Fulfillment();
        $result = $fulfillment->prepare_fulfillment($order_id);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        wp_send_json_success($result);
    }

    /**
     * AJAX: Import reviews
     */
    public function ajax_import_reviews() {
        check_ajax_referer('ali_dropship_nonce', 'nonce');

        if (!current_user_can('manage_ali_dropship')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ali-dropship')));
        }

        $product_id = isset($_POST['product_id']) ? intval($_POST['product_id']) : 0;

        if (empty($product_id)) {
            wp_send_json_error(array('message' => __('Invalid product ID.', 'ali-dropship')));
        }

        $review_manager = new AliDropship_Review_Manager();
        $result = $review_manager->import_reviews($product_id);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        wp_send_json_success(array(
            'message' => sprintf(__('%d reviews imported successfully!', 'ali-dropship'), $result),
            'count'   => $result,
        ));
    }

    /**
     * Add WooCommerce product tab
     *
     * @param array $tabs Product tabs
     * @return array
     */
    public function add_product_tab($tabs) {
        $tabs['ali_dropship'] = array(
            'label'    => __('AliExpress', 'ali-dropship'),
            'target'   => 'ali_dropship_product_data',
            'class'    => array(),
            'priority' => 80,
        );

        return $tabs;
    }

    /**
     * Add product tab content
     */
    public function add_product_tab_content() {
        global $post;

        $mapping = AliDropship_Core::get_mapped_product($post->ID);
        ?>
        <div id="ali_dropship_product_data" class="panel woocommerce_options_panel">
            <?php if ($mapping) : ?>
                <div class="options_group">
                    <p class="form-field">
                        <label><?php esc_html_e('AliExpress Product ID', 'ali-dropship'); ?></label>
                        <span class="description"><?php echo esc_html($mapping->ali_product_id); ?></span>
                    </p>
                    <p class="form-field">
                        <label><?php esc_html_e('AliExpress URL', 'ali-dropship'); ?></label>
                        <a href="<?php echo esc_url($mapping->ali_url); ?>" target="_blank" class="description">
                            <?php esc_html_e('View on AliExpress', 'ali-dropship'); ?>
                        </a>
                    </p>
                    <p class="form-field">
                        <label><?php esc_html_e('Original Price', 'ali-dropship'); ?></label>
                        <span class="description">
                            <?php echo esc_html($mapping->original_currency . ' ' . $mapping->original_price); ?>
                        </span>
                    </p>
                    <p class="form-field">
                        <label><?php esc_html_e('Last Sync', 'ali-dropship'); ?></label>
                        <span class="description">
                            <?php echo $mapping->last_sync ? esc_html($mapping->last_sync) : __('Never', 'ali-dropship'); ?>
                        </span>
                    </p>
                    <p class="form-field">
                        <label><?php esc_html_e('Sync Status', 'ali-dropship'); ?></label>
                        <span class="description ali-sync-status ali-sync-status-<?php echo esc_attr($mapping->sync_status); ?>">
                            <?php echo esc_html(ucfirst($mapping->sync_status)); ?>
                        </span>
                    </p>
                </div>
                <div class="options_group">
                    <p class="form-field">
                        <button type="button" class="button ali-sync-now" data-product-id="<?php echo esc_attr($post->ID); ?>">
                            <?php esc_html_e('Sync Now', 'ali-dropship'); ?>
                        </button>
                        <button type="button" class="button ali-import-reviews" data-product-id="<?php echo esc_attr($post->ID); ?>">
                            <?php esc_html_e('Import Reviews', 'ali-dropship'); ?>
                        </button>
                    </p>
                </div>
            <?php else : ?>
                <div class="options_group">
                    <p class="form-field">
                        <span class="description">
                            <?php esc_html_e('This product was not imported from AliExpress.', 'ali-dropship'); ?>
                        </span>
                    </p>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Save product meta
     *
     * @param int $post_id Product ID
     */
    public function save_product_meta($post_id) {
        // Product meta is managed by the import system
    }

    /**
     * Add product list column
     *
     * @param array $columns Columns
     * @return array
     */
    public function add_product_column($columns) {
        $new_columns = array();

        foreach ($columns as $key => $column) {
            $new_columns[$key] = $column;
            if ($key === 'price') {
                $new_columns['ali_dropship'] = __('AliExpress', 'ali-dropship');
            }
        }

        return $new_columns;
    }

    /**
     * Render product column
     *
     * @param string $column Column name
     * @param int $post_id Post ID
     */
    public function render_product_column($column, $post_id) {
        if ($column !== 'ali_dropship') {
            return;
        }

        $mapping = AliDropship_Core::get_mapped_product($post_id);

        if ($mapping) {
            $status_class = 'ali-status-' . $mapping->sync_status;
            echo '<span class="' . esc_attr($status_class) . '">';
            echo '<a href="' . esc_url($mapping->ali_url) . '" target="_blank" title="' . esc_attr__('View on AliExpress', 'ali-dropship') . '">';
            echo '<span class="dashicons dashicons-yes-alt"></span>';
            echo '</a>';
            echo '</span>';
        } else {
            echo '<span class="dashicons dashicons-minus" title="' . esc_attr__('Not from AliExpress', 'ali-dropship') . '"></span>';
        }
    }

    /**
     * Add bulk actions
     *
     * @param array $actions Bulk actions
     * @return array
     */
    public function add_bulk_actions($actions) {
        $actions['ali_sync'] = __('Sync with AliExpress', 'ali-dropship');
        $actions['ali_import_reviews'] = __('Import AliExpress Reviews', 'ali-dropship');
        return $actions;
    }

    /**
     * Handle bulk actions
     *
     * @param string $redirect Redirect URL
     * @param string $action Action name
     * @param array $post_ids Post IDs
     * @return string
     */
    public function handle_bulk_actions($redirect, $action, $post_ids) {
        if ($action === 'ali_sync') {
            $sync_manager = new AliDropship_Sync_Manager();
            $synced = 0;

            foreach ($post_ids as $post_id) {
                $result = $sync_manager->sync_product($post_id);
                if (!is_wp_error($result)) {
                    $synced++;
                }
            }

            $redirect = add_query_arg('ali_synced', $synced, $redirect);
        }

        if ($action === 'ali_import_reviews') {
            $review_manager = new AliDropship_Review_Manager();
            $imported = 0;

            foreach ($post_ids as $post_id) {
                $result = $review_manager->import_reviews($post_id);
                if (!is_wp_error($result)) {
                    $imported += $result;
                }
            }

            $redirect = add_query_arg('ali_reviews_imported', $imported, $redirect);
        }

        return $redirect;
    }
}
