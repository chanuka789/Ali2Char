<?php
/**
 * Order Fulfillment Class
 *
 * @package AliDropship
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AliDropship_Order_Fulfillment
 */
class AliDropship_Order_Fulfillment {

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
        // Add order item meta box
        add_action('woocommerce_admin_order_item_headers', array($this, 'add_order_item_header'));
        add_action('woocommerce_admin_order_item_values', array($this, 'add_order_item_values'), 10, 3);

        // Add order actions
        add_filter('woocommerce_order_actions', array($this, 'add_order_actions'));
        add_action('woocommerce_order_action_ali_fulfill', array($this, 'process_fulfill_action'));

        // Track order status changes
        add_action('woocommerce_order_status_processing', array($this, 'on_order_processing'));
    }

    /**
     * Get orders ready for fulfillment
     *
     * @param array $args Query arguments
     * @return array
     */
    public function get_orders_to_fulfill($args = array()) {
        global $wpdb;

        $defaults = array(
            'status' => 'pending',
            'page' => 1,
            'per_page' => 20,
        );

        $args = wp_parse_args($args, $defaults);

        // Get WooCommerce orders with AliExpress products
        $orders = wc_get_orders(array(
            'status' => array('processing', 'on-hold'),
            'limit' => -1,
        ));

        $fulfillment_orders = array();

        foreach ($orders as $order) {
            $items = $this->get_ali_order_items($order);

            if (empty($items)) {
                continue;
            }

            // Check fulfillment status
            $fulfillment_data = $this->get_order_fulfillment_data($order->get_id());

            $order_data = array(
                'order_id' => $order->get_id(),
                'order_number' => $order->get_order_number(),
                'order_date' => $order->get_date_created()->format('Y-m-d H:i:s'),
                'order_status' => $order->get_status(),
                'order_total' => $order->get_total(),
                'currency' => $order->get_currency(),
                'customer_name' => $order->get_formatted_billing_full_name(),
                'shipping_address' => $order->get_formatted_shipping_address(),
                'items' => $items,
                'fulfillment' => $fulfillment_data,
                'is_fulfilled' => $this->is_order_fulfilled($order->get_id()),
            );

            // Filter by status
            if ($args['status'] === 'pending' && $order_data['is_fulfilled']) {
                continue;
            }
            if ($args['status'] === 'fulfilled' && !$order_data['is_fulfilled']) {
                continue;
            }

            $fulfillment_orders[] = $order_data;
        }

        // Sort by date
        usort($fulfillment_orders, function ($a, $b) {
            return strtotime($b['order_date']) - strtotime($a['order_date']);
        });

        // Paginate
        $total = count($fulfillment_orders);
        $offset = ($args['page'] - 1) * $args['per_page'];
        $fulfillment_orders = array_slice($fulfillment_orders, $offset, $args['per_page']);

        return array(
            'orders' => $fulfillment_orders,
            'total' => $total,
            'page' => $args['page'],
            'per_page' => $args['per_page'],
            'total_pages' => ceil($total / $args['per_page']),
        );
    }

    /**
     * Get AliExpress items from order
     *
     * @param WC_Order $order Order object
     * @return array
     */
    private function get_ali_order_items($order) {
        $items = array();

        foreach ($order->get_items() as $item_id => $item) {
            $product_id = $item->get_product_id();
            $variation_id = $item->get_variation_id();

            $mapping = AliDropship_Core::get_mapped_product($product_id);

            if (!$mapping) {
                continue;
            }

            // Get variation mapping if applicable
            $variation_mapping = null;
            if ($variation_id) {
                global $wpdb;
                $variation_mapping = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}ali_variation_map WHERE woo_variation_id = %d",
                    $variation_id
                ));
            }

            $items[] = array(
                'item_id' => $item_id,
                'product_id' => $product_id,
                'variation_id' => $variation_id,
                'name' => $item->get_name(),
                'quantity' => $item->get_quantity(),
                'total' => $item->get_total(),
                'ali_product_id' => $mapping->ali_product_id,
                'ali_url' => $mapping->ali_url,
                'ali_sku_id' => $variation_mapping ? $variation_mapping->ali_sku_id : null,
                'ali_cost' => $mapping->original_price,
                'thumbnail' => get_the_post_thumbnail_url($product_id, 'thumbnail'),
            );
        }

        return $items;
    }

    /**
     * Get order fulfillment data
     *
     * @param int $order_id Order ID
     * @return array
     */
    private function get_order_fulfillment_data($order_id) {
        global $wpdb;

        $records = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}ali_orders WHERE woo_order_id = %d",
            $order_id
        ));

        $data = array();
        foreach ($records as $record) {
            $data[$record->woo_order_item_id ?: 'main'] = array(
                'ali_order_id' => $record->ali_order_id,
                'fulfillment_status' => $record->fulfillment_status,
                'tracking_number' => $record->tracking_number,
                'tracking_url' => $record->tracking_url,
                'shipping_carrier' => $record->shipping_carrier,
                'fulfillment_date' => $record->fulfillment_date,
                'shipped_date' => $record->shipped_date,
            );
        }

        return $data;
    }

    /**
     * Check if order is fulfilled
     *
     * @param int $order_id Order ID
     * @return bool
     */
    public function is_order_fulfilled($order_id) {
        global $wpdb;

        $pending = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}ali_orders
            WHERE woo_order_id = %d AND fulfillment_status = 'pending'",
            $order_id
        ));

        // If no records, order is not in our system yet
        $total = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}ali_orders WHERE woo_order_id = %d",
            $order_id
        ));

        if ($total === '0') {
            return false;
        }

        return $pending === '0';
    }

    /**
     * Prepare fulfillment data
     *
     * @param int $order_id Order ID
     * @return array|WP_Error
     */
    public function prepare_fulfillment($order_id) {
        $order = wc_get_order($order_id);

        if (!$order) {
            return new WP_Error('invalid_order', __('Order not found.', 'ali-dropship'));
        }

        $items = $this->get_ali_order_items($order);

        if (empty($items)) {
            return new WP_Error('no_ali_items', __('No AliExpress items in this order.', 'ali-dropship'));
        }

        $fulfillment_data = array();

        foreach ($items as $item) {
            // Build AliExpress URL with pre-filled quantity
            $ali_url = $this->build_cart_url($item);

            $fulfillment_data[] = array(
                'item_id' => $item['item_id'],
                'product_id' => $item['product_id'],
                'name' => $item['name'],
                'quantity' => $item['quantity'],
                'ali_url' => $ali_url,
                'ali_product_id' => $item['ali_product_id'],
            );
        }

        // Prepare shipping info
        $shipping = array(
            'name' => $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name(),
            'address_1' => $order->get_shipping_address_1(),
            'address_2' => $order->get_shipping_address_2(),
            'city' => $order->get_shipping_city(),
            'state' => $order->get_shipping_state(),
            'postcode' => $order->get_shipping_postcode(),
            'country' => $order->get_shipping_country(),
            'phone' => $order->get_billing_phone(),
        );

        return array(
            'order_id' => $order_id,
            'order_number' => $order->get_order_number(),
            'items' => $fulfillment_data,
            'shipping' => $shipping,
            'notes' => $order->get_customer_note(),
        );
    }

    /**
     * Build AliExpress cart URL
     *
     * @param array $item Item data
     * @return string
     */
    private function build_cart_url($item) {
        $base_url = $item['ali_url'];

        // Add quantity parameter
        $url = add_query_arg('quantity', $item['quantity'], $base_url);

        // Add SKU if available
        if (!empty($item['ali_sku_id'])) {
            $url = add_query_arg('skuId', $item['ali_sku_id'], $url);
        }

        return $url;
    }

    /**
     * Mark order item as fulfilled
     *
     * @param int $order_id WooCommerce order ID
     * @param int $item_id Order item ID (optional)
     * @param array $data Fulfillment data
     * @return bool
     */
    public function mark_fulfilled($order_id, $item_id = null, $data = array()) {
        global $wpdb;

        $insert_data = array(
            'woo_order_id' => $order_id,
            'woo_order_item_id' => $item_id,
            'fulfillment_status' => 'fulfilled',
            'fulfillment_date' => current_time('mysql'),
        );

        if (!empty($data['ali_order_id'])) {
            $insert_data['ali_order_id'] = sanitize_text_field($data['ali_order_id']);
        }

        // Check if record exists
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}ali_orders
            WHERE woo_order_id = %d AND (woo_order_item_id = %d OR woo_order_item_id IS NULL)",
            $order_id,
            $item_id
        ));

        if ($exists) {
            $wpdb->update(
                $wpdb->prefix . 'ali_orders',
                $insert_data,
                array('id' => $exists)
            );
        } else {
            $wpdb->insert($wpdb->prefix . 'ali_orders', $insert_data);
        }

        // Add order note
        $order = wc_get_order($order_id);
        if ($order) {
            $note = __('Order fulfilled on AliExpress.', 'ali-dropship');
            if (!empty($data['ali_order_id'])) {
                $note .= ' ' . sprintf(__('AliExpress Order ID: %s', 'ali-dropship'), $data['ali_order_id']);
            }
            $order->add_order_note($note);
        }

        return true;
    }

    /**
     * Add order item header
     *
     * @param WC_Order $order Order object
     */
    public function add_order_item_header($order) {
        echo '<th class="ali-dropship-column">' . esc_html__('AliExpress', 'ali-dropship') . '</th>';
    }

    /**
     * Add order item values
     *
     * @param WC_Product $product Product object
     * @param WC_Order_Item $item Order item
     * @param int $item_id Item ID
     */
    public function add_order_item_values($product, $item, $item_id) {
        if (!$product) {
            echo '<td class="ali-dropship-column">-</td>';
            return;
        }

        $mapping = AliDropship_Core::get_mapped_product($product->get_id());

        if (!$mapping) {
            echo '<td class="ali-dropship-column">-</td>';
            return;
        }

        printf(
            '<td class="ali-dropship-column"><a href="%s" target="_blank" class="button button-small">%s</a></td>',
            esc_url($mapping->ali_url),
            esc_html__('View on Ali', 'ali-dropship')
        );
    }

    /**
     * Add order actions
     *
     * @param array $actions Order actions
     * @return array
     */
    public function add_order_actions($actions) {
        $actions['ali_fulfill'] = __('Fulfill on AliExpress', 'ali-dropship');
        return $actions;
    }

    /**
     * Process fulfill action
     *
     * @param WC_Order $order Order object
     */
    public function process_fulfill_action($order) {
        $fulfillment = $this->prepare_fulfillment($order->get_id());

        if (is_wp_error($fulfillment)) {
            $order->add_order_note($fulfillment->get_error_message());
            return;
        }

        // Open AliExpress URLs in admin notice
        set_transient(
            'ali_dropship_fulfill_' . $order->get_id(),
            $fulfillment,
            300 // 5 minutes
        );

        $order->add_order_note(__('Fulfillment data prepared. Check admin notices.', 'ali-dropship'));
    }

    /**
     * On order processing
     *
     * @param int $order_id Order ID
     */
    public function on_order_processing($order_id) {
        // Initialize fulfillment records for new orders
        $order = wc_get_order($order_id);

        if (!$order) {
            return;
        }

        $items = $this->get_ali_order_items($order);

        if (empty($items)) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'ali_orders';

        foreach ($items as $item) {
            // Check if record exists
            $exists = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM $table WHERE woo_order_id = %d AND woo_order_item_id = %d",
                $order_id,
                $item['item_id']
            ));

            if (!$exists) {
                $wpdb->insert($table, array(
                    'woo_order_id' => $order_id,
                    'woo_order_item_id' => $item['item_id'],
                    'ali_product_id' => $item['ali_product_id'],
                    'fulfillment_status' => 'pending',
                    'created_at' => current_time('mysql'),
                ));
            }
        }
    }

    /**
     * Get fulfillment statistics
     *
     * @return array
     */
    public function get_fulfillment_stats() {
        global $wpdb;

        $table = $wpdb->prefix . 'ali_orders';

        return array(
            'pending' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE fulfillment_status = 'pending'"),
            'fulfilled' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE fulfillment_status = 'fulfilled'"),
            'shipped' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE fulfillment_status = 'shipped'"),
            'delivered' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE fulfillment_status = 'delivered'"),
        );
    }
}
