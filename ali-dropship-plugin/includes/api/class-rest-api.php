<?php
/**
 * REST API Class
 *
 * @package AliDropship
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AliDropship_REST_API
 */
class AliDropship_REST_API {

    /**
     * Namespace
     *
     * @var string
     */
    private $namespace = 'ali-dropship/v1';

    /**
     * Constructor
     */
    public function __construct() {
        add_action('rest_api_init', array($this, 'register_routes'));
    }

    /**
     * Register REST routes
     */
    public function register_routes() {
        // Products
        register_rest_route($this->namespace, '/products', array(
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array($this, 'get_products'),
                'permission_callback' => array($this, 'check_permission'),
            ),
        ));

        register_rest_route($this->namespace, '/products/(?P<id>\d+)', array(
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array($this, 'get_product'),
                'permission_callback' => array($this, 'check_permission'),
            ),
            array(
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => array($this, 'update_product'),
                'permission_callback' => array($this, 'check_permission'),
            ),
            array(
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => array($this, 'delete_product'),
                'permission_callback' => array($this, 'check_permission'),
            ),
        ));

        // Import
        register_rest_route($this->namespace, '/import', array(
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array($this, 'import_product'),
                'permission_callback' => array($this, 'check_import_permission'),
            ),
        ));

        register_rest_route($this->namespace, '/import/preview', array(
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array($this, 'preview_product'),
                'permission_callback' => array($this, 'check_import_permission'),
            ),
        ));

        register_rest_route($this->namespace, '/import/bulk', array(
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array($this, 'bulk_import'),
                'permission_callback' => array($this, 'check_import_permission'),
            ),
        ));

        // Import Queue
        register_rest_route($this->namespace, '/queue', array(
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array($this, 'get_queue'),
                'permission_callback' => array($this, 'check_permission'),
            ),
        ));

        register_rest_route($this->namespace, '/queue/(?P<id>\d+)', array(
            array(
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => array($this, 'delete_queue_item'),
                'permission_callback' => array($this, 'check_permission'),
            ),
        ));

        // Sync
        register_rest_route($this->namespace, '/sync/(?P<id>\d+)', array(
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array($this, 'sync_product'),
                'permission_callback' => array($this, 'check_permission'),
            ),
        ));

        register_rest_route($this->namespace, '/sync/all', array(
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array($this, 'sync_all_products'),
                'permission_callback' => array($this, 'check_permission'),
            ),
        ));

        // Pricing Rules
        register_rest_route($this->namespace, '/pricing-rules', array(
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array($this, 'get_pricing_rules'),
                'permission_callback' => array($this, 'check_permission'),
            ),
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array($this, 'create_pricing_rule'),
                'permission_callback' => array($this, 'check_settings_permission'),
            ),
        ));

        register_rest_route($this->namespace, '/pricing-rules/(?P<id>\d+)', array(
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array($this, 'get_pricing_rule'),
                'permission_callback' => array($this, 'check_permission'),
            ),
            array(
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => array($this, 'update_pricing_rule'),
                'permission_callback' => array($this, 'check_settings_permission'),
            ),
            array(
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => array($this, 'delete_pricing_rule'),
                'permission_callback' => array($this, 'check_settings_permission'),
            ),
        ));

        // Orders
        register_rest_route($this->namespace, '/orders', array(
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array($this, 'get_orders'),
                'permission_callback' => array($this, 'check_order_permission'),
            ),
        ));

        register_rest_route($this->namespace, '/orders/(?P<id>\d+)/fulfill', array(
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array($this, 'fulfill_order'),
                'permission_callback' => array($this, 'check_order_permission'),
            ),
        ));

        register_rest_route($this->namespace, '/orders/(?P<id>\d+)/tracking', array(
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array($this, 'update_tracking'),
                'permission_callback' => array($this, 'check_order_permission'),
            ),
        ));

        // Reviews
        register_rest_route($this->namespace, '/reviews/import/(?P<id>\d+)', array(
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array($this, 'import_reviews'),
                'permission_callback' => array($this, 'check_permission'),
            ),
        ));

        // Settings
        register_rest_route($this->namespace, '/settings', array(
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array($this, 'get_settings'),
                'permission_callback' => array($this, 'check_settings_permission'),
            ),
            array(
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => array($this, 'update_settings'),
                'permission_callback' => array($this, 'check_settings_permission'),
            ),
        ));

        // Statistics
        register_rest_route($this->namespace, '/statistics', array(
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array($this, 'get_statistics'),
                'permission_callback' => array($this, 'check_permission'),
            ),
        ));

        // Search AliExpress
        register_rest_route($this->namespace, '/search', array(
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array($this, 'search_aliexpress'),
                'permission_callback' => array($this, 'check_import_permission'),
            ),
        ));

        // Categories
        register_rest_route($this->namespace, '/categories', array(
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array($this, 'get_categories'),
                'permission_callback' => array($this, 'check_permission'),
            ),
        ));

        // Chrome Extension endpoints
        register_rest_route($this->namespace, '/extension/import', array(
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array($this, 'extension_import'),
                'permission_callback' => array($this, 'check_extension_permission'),
            ),
        ));

        register_rest_route($this->namespace, '/extension/status', array(
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array($this, 'extension_status'),
                'permission_callback' => array($this, 'check_extension_permission'),
            ),
        ));

        // Sync Logs
        register_rest_route($this->namespace, '/logs', array(
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array($this, 'get_logs'),
                'permission_callback' => array($this, 'check_permission'),
            ),
        ));

        // Suppliers
        register_rest_route($this->namespace, '/suppliers', array(
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array($this, 'get_suppliers'),
                'permission_callback' => array($this, 'check_permission'),
            ),
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array($this, 'add_supplier'),
                'permission_callback' => array($this, 'check_permission'),
            ),
        ));

        register_rest_route($this->namespace, '/suppliers/(?P<id>\d+)', array(
            array(
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => array($this, 'update_supplier'),
                'permission_callback' => array($this, 'check_permission'),
            ),
            array(
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => array($this, 'delete_supplier'),
                'permission_callback' => array($this, 'check_permission'),
            ),
        ));
    }

    /**
     * Check basic permission
     *
     * @return bool
     */
    public function check_permission() {
        return current_user_can('manage_ali_dropship');
    }

    /**
     * Check import permission
     *
     * @return bool
     */
    public function check_import_permission() {
        return current_user_can('import_ali_products');
    }

    /**
     * Check settings permission
     *
     * @return bool
     */
    public function check_settings_permission() {
        return current_user_can('edit_ali_settings');
    }

    /**
     * Check order permission
     *
     * @return bool
     */
    public function check_order_permission() {
        return current_user_can('fulfill_ali_orders');
    }

    /**
     * Check extension permission
     *
     * @param WP_REST_Request $request Request object
     * @return bool
     */
    public function check_extension_permission($request) {
        $api_key = $request->get_header('X-Ali-Dropship-Key');

        if (empty($api_key)) {
            $api_key = $request->get_param('api_key');
        }

        $stored_key = AliDropship_Core::get_setting('chrome_api_key', '');

        return !empty($api_key) && $api_key === $stored_key;
    }

    /**
     * Get products
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function get_products($request) {
        global $wpdb;

        $page = $request->get_param('page') ?: 1;
        $per_page = $request->get_param('per_page') ?: 20;
        $search = $request->get_param('search');
        $status = $request->get_param('status');
        $sync_status = $request->get_param('sync_status');

        $map_table = $wpdb->prefix . 'ali_product_map';

        $where = array('1=1');
        $values = array();

        if ($sync_status) {
            $where[] = 'pm.sync_status = %s';
            $values[] = $sync_status;
        }

        // Build query
        $sql = "SELECT pm.*, p.post_title, p.post_status
                FROM $map_table pm
                LEFT JOIN {$wpdb->posts} p ON pm.woo_product_id = p.ID
                WHERE " . implode(' AND ', $where);

        if ($status) {
            $sql .= $wpdb->prepare(' AND p.post_status = %s', $status);
        }

        if ($search) {
            $sql .= $wpdb->prepare(' AND p.post_title LIKE %s', '%' . $wpdb->esc_like($search) . '%');
        }

        // Get total
        $count_sql = "SELECT COUNT(*) FROM ($sql) as count_query";
        if (!empty($values)) {
            $total = $wpdb->get_var($wpdb->prepare($count_sql, $values));
        } else {
            $total = $wpdb->get_var($count_sql);
        }

        // Add pagination
        $sql .= ' ORDER BY pm.import_date DESC';
        $sql .= $wpdb->prepare(' LIMIT %d OFFSET %d', $per_page, ($page - 1) * $per_page);

        if (!empty($values)) {
            $products = $wpdb->get_results($wpdb->prepare($sql, $values));
        } else {
            $products = $wpdb->get_results($sql);
        }

        // Enrich with WooCommerce data
        foreach ($products as &$product) {
            $wc_product = wc_get_product($product->woo_product_id);
            if ($wc_product) {
                $product->price = $wc_product->get_price();
                $product->regular_price = $wc_product->get_regular_price();
                $product->thumbnail = get_the_post_thumbnail_url($product->woo_product_id, 'thumbnail');
                $product->edit_link = get_edit_post_link($product->woo_product_id, 'raw');
                $product->view_link = get_permalink($product->woo_product_id);
            }
        }

        return new WP_REST_Response(array(
            'products' => $products,
            'total' => (int) $total,
            'page' => (int) $page,
            'per_page' => (int) $per_page,
            'total_pages' => ceil($total / $per_page),
        ), 200);
    }

    /**
     * Get single product
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function get_product($request) {
        $id = $request->get_param('id');

        $mapping = AliDropship_Core::get_mapped_product($id);

        if (!$mapping) {
            return new WP_Error('not_found', __('Product not found.', 'ali-dropship'), array('status' => 404));
        }

        $wc_product = wc_get_product($id);
        if (!$wc_product) {
            return new WP_Error('not_found', __('WooCommerce product not found.', 'ali-dropship'), array('status' => 404));
        }

        $data = (array) $mapping;
        $data['title'] = $wc_product->get_name();
        $data['price'] = $wc_product->get_price();
        $data['regular_price'] = $wc_product->get_regular_price();
        $data['sale_price'] = $wc_product->get_sale_price();
        $data['description'] = $wc_product->get_description();
        $data['short_description'] = $wc_product->get_short_description();
        $data['status'] = $wc_product->get_status();
        $data['stock_status'] = $wc_product->get_stock_status();
        $data['stock_quantity'] = $wc_product->get_stock_quantity();
        $data['thumbnail'] = get_the_post_thumbnail_url($id, 'full');
        $data['gallery'] = array();

        $gallery_ids = $wc_product->get_gallery_image_ids();
        foreach ($gallery_ids as $gallery_id) {
            $data['gallery'][] = wp_get_attachment_url($gallery_id);
        }

        return new WP_REST_Response($data, 200);
    }

    /**
     * Update product
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function update_product($request) {
        $id = $request->get_param('id');
        $params = $request->get_json_params();

        $wc_product = wc_get_product($id);
        if (!$wc_product) {
            return new WP_Error('not_found', __('Product not found.', 'ali-dropship'), array('status' => 404));
        }

        // Update WooCommerce product
        if (isset($params['title'])) {
            $wc_product->set_name(sanitize_text_field($params['title']));
        }
        if (isset($params['price'])) {
            $wc_product->set_regular_price(floatval($params['price']));
        }
        if (isset($params['sale_price'])) {
            $wc_product->set_sale_price(floatval($params['sale_price']));
        }
        if (isset($params['description'])) {
            $wc_product->set_description(wp_kses_post($params['description']));
        }
        if (isset($params['status'])) {
            $wc_product->set_status(sanitize_text_field($params['status']));
        }

        $wc_product->save();

        return new WP_REST_Response(array(
            'success' => true,
            'message' => __('Product updated successfully.', 'ali-dropship'),
        ), 200);
    }

    /**
     * Delete product
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function delete_product($request) {
        global $wpdb;

        $id = $request->get_param('id');
        $force = $request->get_param('force');

        $wc_product = wc_get_product($id);
        if (!$wc_product) {
            return new WP_Error('not_found', __('Product not found.', 'ali-dropship'), array('status' => 404));
        }

        // Delete mapping
        $wpdb->delete(
            $wpdb->prefix . 'ali_product_map',
            array('woo_product_id' => $id),
            array('%d')
        );

        // Delete variations mapping
        $wpdb->delete(
            $wpdb->prefix . 'ali_variation_map',
            array('woo_product_id' => $id),
            array('%d')
        );

        // Delete WooCommerce product
        $wc_product->delete($force);

        return new WP_REST_Response(array(
            'success' => true,
            'message' => __('Product deleted successfully.', 'ali-dropship'),
        ), 200);
    }

    /**
     * Import product
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function import_product($request) {
        $url = $request->get_param('url');
        $settings = $request->get_param('settings') ?: array();

        if (empty($url)) {
            return new WP_Error('invalid_url', __('Please provide a valid AliExpress URL.', 'ali-dropship'), array('status' => 400));
        }

        if (!AliDropship_Core::is_valid_aliexpress_url($url)) {
            return new WP_Error('invalid_url', __('Invalid AliExpress URL.', 'ali-dropship'), array('status' => 400));
        }

        $importer = new AliDropship_Product_Importer();
        $result = $importer->import($url, $settings);

        if (is_wp_error($result)) {
            return $result;
        }

        return new WP_REST_Response(array(
            'success' => true,
            'product_id' => $result,
            'edit_url' => get_edit_post_link($result, 'raw'),
            'message' => __('Product imported successfully.', 'ali-dropship'),
        ), 200);
    }

    /**
     * Preview product
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function preview_product($request) {
        $url = $request->get_param('url');

        if (empty($url) || !AliDropship_Core::is_valid_aliexpress_url($url)) {
            return new WP_Error('invalid_url', __('Invalid AliExpress URL.', 'ali-dropship'), array('status' => 400));
        }

        $api = new AliDropship_AliExpress_API();
        $product = $api->get_product_details($url);

        if (is_wp_error($product)) {
            return $product;
        }

        // Apply pricing preview
        $pricing = new AliDropship_Pricing_Rules();
        $product['calculated_price'] = $pricing->calculate_price($product['price']);

        // Check if already imported
        $product['is_imported'] = AliDropship_Core::is_product_imported($product['product_id']);

        return new WP_REST_Response($product, 200);
    }

    /**
     * Bulk import
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function bulk_import($request) {
        $urls = $request->get_param('urls');
        $settings = $request->get_param('settings') ?: array();

        if (empty($urls) || !is_array($urls)) {
            return new WP_Error('invalid_urls', __('Please provide valid URLs.', 'ali-dropship'), array('status' => 400));
        }

        $bulk_importer = new AliDropship_Bulk_Importer();
        $result = $bulk_importer->add_to_queue($urls, $settings);

        if (is_wp_error($result)) {
            return $result;
        }

        return new WP_REST_Response(array(
            'success' => true,
            'count' => $result,
            'message' => sprintf(__('%d products added to import queue.', 'ali-dropship'), $result),
        ), 200);
    }

    /**
     * Get import queue
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function get_queue($request) {
        global $wpdb;

        $page = $request->get_param('page') ?: 1;
        $per_page = $request->get_param('per_page') ?: 20;
        $status = $request->get_param('status');

        $table = $wpdb->prefix . 'ali_import_queue';

        $where = '1=1';
        if ($status) {
            $where .= $wpdb->prepare(' AND status = %s', $status);
        }

        $total = $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE $where");

        $items = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE $where ORDER BY created_at DESC LIMIT %d OFFSET %d",
            $per_page,
            ($page - 1) * $per_page
        ));

        return new WP_REST_Response(array(
            'items' => $items,
            'total' => (int) $total,
            'page' => (int) $page,
            'per_page' => (int) $per_page,
            'total_pages' => ceil($total / $per_page),
        ), 200);
    }

    /**
     * Delete queue item
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function delete_queue_item($request) {
        global $wpdb;

        $id = $request->get_param('id');

        $wpdb->delete(
            $wpdb->prefix . 'ali_import_queue',
            array('id' => $id),
            array('%d')
        );

        return new WP_REST_Response(array(
            'success' => true,
            'message' => __('Item deleted.', 'ali-dropship'),
        ), 200);
    }

    /**
     * Sync product
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function sync_product($request) {
        $id = $request->get_param('id');

        $sync_manager = new AliDropship_Sync_Manager();
        $result = $sync_manager->sync_product($id);

        if (is_wp_error($result)) {
            return $result;
        }

        return new WP_REST_Response(array(
            'success' => true,
            'message' => __('Product synced successfully.', 'ali-dropship'),
        ), 200);
    }

    /**
     * Sync all products
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function sync_all_products($request) {
        $sync_manager = new AliDropship_Sync_Manager();
        $result = $sync_manager->sync_all_products();

        return new WP_REST_Response(array(
            'success' => true,
            'synced' => $result['synced'],
            'errors' => $result['errors'],
            'message' => sprintf(__('Synced %d products.', 'ali-dropship'), $result['synced']),
        ), 200);
    }

    /**
     * Get pricing rules
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function get_pricing_rules($request) {
        global $wpdb;

        $rules = $wpdb->get_results(
            "SELECT * FROM {$wpdb->prefix}ali_price_rules ORDER BY priority ASC, id ASC"
        );

        foreach ($rules as &$rule) {
            $rule->rule_value = json_decode($rule->rule_value, true);
            $rule->categories = json_decode($rule->categories, true);
        }

        return new WP_REST_Response($rules, 200);
    }

    /**
     * Get single pricing rule
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function get_pricing_rule($request) {
        global $wpdb;

        $id = $request->get_param('id');

        $rule = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}ali_price_rules WHERE id = %d",
            $id
        ));

        if (!$rule) {
            return new WP_Error('not_found', __('Pricing rule not found.', 'ali-dropship'), array('status' => 404));
        }

        $rule->rule_value = json_decode($rule->rule_value, true);
        $rule->categories = json_decode($rule->categories, true);

        return new WP_REST_Response($rule, 200);
    }

    /**
     * Create pricing rule
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function create_pricing_rule($request) {
        global $wpdb;

        $params = $request->get_json_params();

        $data = array(
            'rule_name' => sanitize_text_field($params['rule_name']),
            'rule_type' => sanitize_text_field($params['rule_type']),
            'rule_value' => wp_json_encode($params['rule_value']),
            'categories' => isset($params['categories']) ? wp_json_encode($params['categories']) : null,
            'min_price' => isset($params['min_price']) ? floatval($params['min_price']) : null,
            'max_price' => isset($params['max_price']) ? floatval($params['max_price']) : null,
            'priority' => isset($params['priority']) ? intval($params['priority']) : 0,
            'is_active' => isset($params['is_active']) ? (int) $params['is_active'] : 1,
        );

        $wpdb->insert($wpdb->prefix . 'ali_price_rules', $data);

        return new WP_REST_Response(array(
            'success' => true,
            'id' => $wpdb->insert_id,
            'message' => __('Pricing rule created.', 'ali-dropship'),
        ), 201);
    }

    /**
     * Update pricing rule
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function update_pricing_rule($request) {
        global $wpdb;

        $id = $request->get_param('id');
        $params = $request->get_json_params();

        $data = array();

        if (isset($params['rule_name'])) {
            $data['rule_name'] = sanitize_text_field($params['rule_name']);
        }
        if (isset($params['rule_type'])) {
            $data['rule_type'] = sanitize_text_field($params['rule_type']);
        }
        if (isset($params['rule_value'])) {
            $data['rule_value'] = wp_json_encode($params['rule_value']);
        }
        if (isset($params['categories'])) {
            $data['categories'] = wp_json_encode($params['categories']);
        }
        if (isset($params['min_price'])) {
            $data['min_price'] = floatval($params['min_price']);
        }
        if (isset($params['max_price'])) {
            $data['max_price'] = floatval($params['max_price']);
        }
        if (isset($params['priority'])) {
            $data['priority'] = intval($params['priority']);
        }
        if (isset($params['is_active'])) {
            $data['is_active'] = (int) $params['is_active'];
        }

        $wpdb->update(
            $wpdb->prefix . 'ali_price_rules',
            $data,
            array('id' => $id)
        );

        return new WP_REST_Response(array(
            'success' => true,
            'message' => __('Pricing rule updated.', 'ali-dropship'),
        ), 200);
    }

    /**
     * Delete pricing rule
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function delete_pricing_rule($request) {
        global $wpdb;

        $id = $request->get_param('id');

        $wpdb->delete(
            $wpdb->prefix . 'ali_price_rules',
            array('id' => $id),
            array('%d')
        );

        return new WP_REST_Response(array(
            'success' => true,
            'message' => __('Pricing rule deleted.', 'ali-dropship'),
        ), 200);
    }

    /**
     * Get orders
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function get_orders($request) {
        $fulfillment = new AliDropship_Order_Fulfillment();
        $orders = $fulfillment->get_orders_to_fulfill();

        return new WP_REST_Response($orders, 200);
    }

    /**
     * Fulfill order
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function fulfill_order($request) {
        $id = $request->get_param('id');

        $fulfillment = new AliDropship_Order_Fulfillment();
        $result = $fulfillment->prepare_fulfillment($id);

        if (is_wp_error($result)) {
            return $result;
        }

        return new WP_REST_Response($result, 200);
    }

    /**
     * Update tracking
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function update_tracking($request) {
        $id = $request->get_param('id');
        $tracking_number = $request->get_param('tracking_number');
        $carrier = $request->get_param('carrier');

        $tracking_manager = new AliDropship_Tracking_Manager();
        $result = $tracking_manager->update_order_tracking($id, $tracking_number, $carrier);

        if (is_wp_error($result)) {
            return $result;
        }

        return new WP_REST_Response(array(
            'success' => true,
            'message' => __('Tracking updated.', 'ali-dropship'),
        ), 200);
    }

    /**
     * Import reviews
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function import_reviews($request) {
        $id = $request->get_param('id');

        $review_manager = new AliDropship_Review_Manager();
        $result = $review_manager->import_reviews($id);

        if (is_wp_error($result)) {
            return $result;
        }

        return new WP_REST_Response(array(
            'success' => true,
            'count' => $result,
            'message' => sprintf(__('%d reviews imported.', 'ali-dropship'), $result),
        ), 200);
    }

    /**
     * Get settings
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function get_settings($request) {
        $settings = AliDropship_Core::get_all_settings();

        // Hide sensitive data
        if (isset($settings['api_secret'])) {
            $settings['api_secret'] = !empty($settings['api_secret']) ? '********' : '';
        }

        return new WP_REST_Response($settings, 200);
    }

    /**
     * Update settings
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function update_settings($request) {
        $params = $request->get_json_params();

        // Don't update masked secret
        if (isset($params['api_secret']) && $params['api_secret'] === '********') {
            unset($params['api_secret']);
        }

        AliDropship_Core::update_settings($params);

        return new WP_REST_Response(array(
            'success' => true,
            'message' => __('Settings saved.', 'ali-dropship'),
        ), 200);
    }

    /**
     * Get statistics
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function get_statistics($request) {
        $stats = AliDropship_Core::get_import_stats();

        // Add order stats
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

        return new WP_REST_Response($stats, 200);
    }

    /**
     * Search AliExpress
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function search_aliexpress($request) {
        $query = $request->get_param('query');
        $page = $request->get_param('page') ?: 1;
        $filters = $request->get_param('filters') ?: array();

        if (empty($query)) {
            return new WP_Error('empty_query', __('Please enter a search query.', 'ali-dropship'), array('status' => 400));
        }

        $api = new AliDropship_AliExpress_API();
        $results = $api->search_products($query, $page, $filters);

        if (is_wp_error($results)) {
            return $results;
        }

        return new WP_REST_Response($results, 200);
    }

    /**
     * Get categories
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function get_categories($request) {
        $api = new AliDropship_AliExpress_API();
        $categories = $api->get_categories();

        if (is_wp_error($categories)) {
            return $categories;
        }

        return new WP_REST_Response($categories, 200);
    }

    /**
     * Chrome extension import
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function extension_import($request) {
        $url = $request->get_param('url');
        $product_data = $request->get_param('product_data');
        $settings = $request->get_param('settings') ?: array();

        if (empty($url) && empty($product_data)) {
            return new WP_Error('missing_data', __('Please provide URL or product data.', 'ali-dropship'), array('status' => 400));
        }

        $importer = new AliDropship_Product_Importer();

        if (!empty($product_data)) {
            // Import using provided data
            $result = $importer->import_from_data($product_data, $settings);
        } else {
            // Import using URL
            $result = $importer->import($url, $settings);
        }

        if (is_wp_error($result)) {
            return $result;
        }

        return new WP_REST_Response(array(
            'success' => true,
            'product_id' => $result,
            'edit_url' => get_edit_post_link($result, 'raw'),
            'message' => __('Product imported successfully.', 'ali-dropship'),
        ), 200);
    }

    /**
     * Chrome extension status
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function extension_status($request) {
        return new WP_REST_Response(array(
            'status' => 'connected',
            'site_name' => get_bloginfo('name'),
            'site_url' => home_url(),
            'version' => ALI_DROPSHIP_VERSION,
            'settings' => array(
                'default_status' => AliDropship_Core::get_setting('default_product_status', 'draft'),
            ),
        ), 200);
    }

    /**
     * Get logs
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function get_logs($request) {
        global $wpdb;

        $page = $request->get_param('page') ?: 1;
        $per_page = $request->get_param('per_page') ?: 50;
        $type = $request->get_param('type');

        $table = $wpdb->prefix . 'ali_sync_log';

        $where = '1=1';
        if ($type) {
            $where .= $wpdb->prepare(' AND sync_type = %s', $type);
        }

        $total = $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE $where");

        $logs = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE $where ORDER BY sync_date DESC LIMIT %d OFFSET %d",
            $per_page,
            ($page - 1) * $per_page
        ));

        return new WP_REST_Response(array(
            'logs' => $logs,
            'total' => (int) $total,
            'page' => (int) $page,
            'per_page' => (int) $per_page,
        ), 200);
    }

    /**
     * Get suppliers
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function get_suppliers($request) {
        global $wpdb;

        $suppliers = $wpdb->get_results(
            "SELECT * FROM {$wpdb->prefix}ali_suppliers ORDER BY shop_name ASC"
        );

        return new WP_REST_Response($suppliers, 200);
    }

    /**
     * Add supplier
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function add_supplier($request) {
        global $wpdb;

        $params = $request->get_json_params();

        $wpdb->insert($wpdb->prefix . 'ali_suppliers', array(
            'shop_id' => sanitize_text_field($params['shop_id']),
            'shop_name' => sanitize_text_field($params['shop_name']),
            'shop_url' => esc_url_raw($params['shop_url']),
            'notes' => isset($params['notes']) ? sanitize_textarea_field($params['notes']) : '',
            'is_blacklisted' => isset($params['is_blacklisted']) ? (int) $params['is_blacklisted'] : 0,
            'is_preferred' => isset($params['is_preferred']) ? (int) $params['is_preferred'] : 0,
        ));

        return new WP_REST_Response(array(
            'success' => true,
            'id' => $wpdb->insert_id,
        ), 201);
    }

    /**
     * Update supplier
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function update_supplier($request) {
        global $wpdb;

        $id = $request->get_param('id');
        $params = $request->get_json_params();

        $data = array();
        if (isset($params['notes'])) {
            $data['notes'] = sanitize_textarea_field($params['notes']);
        }
        if (isset($params['is_blacklisted'])) {
            $data['is_blacklisted'] = (int) $params['is_blacklisted'];
        }
        if (isset($params['is_preferred'])) {
            $data['is_preferred'] = (int) $params['is_preferred'];
        }

        $wpdb->update($wpdb->prefix . 'ali_suppliers', $data, array('id' => $id));

        return new WP_REST_Response(array(
            'success' => true,
        ), 200);
    }

    /**
     * Delete supplier
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function delete_supplier($request) {
        global $wpdb;

        $id = $request->get_param('id');

        $wpdb->delete($wpdb->prefix . 'ali_suppliers', array('id' => $id), array('%d'));

        return new WP_REST_Response(array(
            'success' => true,
        ), 200);
    }
}
