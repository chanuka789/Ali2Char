<?php
/**
 * Sync Manager Class
 *
 * @package AliDropship
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AliDropship_Sync_Manager
 */
class AliDropship_Sync_Manager {

    /**
     * API instance
     *
     * @var AliDropship_AliExpress_API
     */
    private $api;

    /**
     * Pricing rules
     *
     * @var AliDropship_Pricing_Rules
     */
    private $pricing;

    /**
     * Constructor
     */
    public function __construct() {
        $this->api = new AliDropship_AliExpress_API();
        $this->pricing = new AliDropship_Pricing_Rules();

        $this->init_hooks();
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        add_action('ali_dropship_sync_products', array($this, 'sync_all_products'));
    }

    /**
     * Sync single product
     *
     * @param int $product_id WooCommerce product ID
     * @return bool|WP_Error
     */
    public function sync_product($product_id) {
        $mapping = AliDropship_Core::get_mapped_product($product_id);

        if (!$mapping) {
            return new WP_Error('not_mapped', __('Product is not linked to AliExpress.', 'ali-dropship'));
        }

        // Fetch latest data from AliExpress
        $ali_data = $this->api->get_product_details($mapping->ali_url);

        if (is_wp_error($ali_data)) {
            $this->update_sync_status($product_id, 'error', $ali_data->get_error_message());
            return $ali_data;
        }

        $product = wc_get_product($product_id);

        if (!$product) {
            return new WP_Error('product_not_found', __('WooCommerce product not found.', 'ali-dropship'));
        }

        $changes = array();

        // Sync price
        if (AliDropship_Core::get_setting('sync_price', true)) {
            $price_changed = $this->sync_price($product, $mapping, $ali_data);
            if ($price_changed) {
                $changes['price'] = true;
            }
        }

        // Sync stock
        if (AliDropship_Core::get_setting('sync_stock', true)) {
            $stock_changed = $this->sync_stock($product, $ali_data);
            if ($stock_changed) {
                $changes['stock'] = true;
            }
        }

        // Check availability
        if (AliDropship_Core::get_setting('sync_availability', true)) {
            $this->check_availability($product, $ali_data);
        }

        // Save product
        $product->save();

        // Update mapping
        $this->update_mapping($product_id, $ali_data);

        // Update sync status
        $this->update_sync_status($product_id, 'synced');

        // Log sync
        $this->log_sync($product_id, $changes, $ali_data);

        return true;
    }

    /**
     * Sync price
     *
     * @param WC_Product $product Product object
     * @param object $mapping Mapping data
     * @param array $ali_data AliExpress data
     * @return bool True if changed
     */
    private function sync_price($product, $mapping, $ali_data) {
        $old_price = (float) $product->get_regular_price();
        $new_ali_price = isset($ali_data['price']) ? (float) $ali_data['price'] : (float) $mapping->original_price;

        // Calculate new price
        $new_price = $this->pricing->calculate_price($new_ali_price);

        // Check if price changed significantly (more than 1% difference)
        $price_diff = abs($old_price - $new_price);
        $threshold = $old_price * 0.01;

        if ($price_diff > $threshold) {
            // Check for compare at price
            $compare_markup = AliDropship_Core::get_setting('compare_at_price_markup');

            if ($compare_markup) {
                $compare_price = $new_price * (1 + ($compare_markup / 100));
                $product->set_regular_price($compare_price);
                $product->set_sale_price($new_price);
            } else {
                $product->set_regular_price($new_price);
            }

            // Log price change
            $this->log_change($product->get_id(), 'price', $old_price, $new_price);

            return true;
        }

        return false;
    }

    /**
     * Sync stock
     *
     * @param WC_Product $product Product object
     * @param array $ali_data AliExpress data
     * @return bool True if changed
     */
    private function sync_stock($product, $ali_data) {
        if (!isset($ali_data['stock'])) {
            return false;
        }

        $old_stock = $product->get_stock_quantity();
        $new_stock = (int) $ali_data['stock'];

        if ($old_stock !== $new_stock) {
            $product->set_manage_stock(true);
            $product->set_stock_quantity($new_stock);

            // Update stock status
            $low_threshold = AliDropship_Core::get_setting('low_stock_threshold', 5);

            if ($new_stock <= 0) {
                $product->set_stock_status('outofstock');

                // Handle out of stock action
                $this->handle_out_of_stock($product);
            } elseif ($new_stock <= $low_threshold) {
                $product->set_stock_status('onbackorder');
            } else {
                $product->set_stock_status('instock');
            }

            // Log stock change
            $this->log_change($product->get_id(), 'stock', $old_stock, $new_stock);

            return true;
        }

        return false;
    }

    /**
     * Check product availability
     *
     * @param WC_Product $product Product object
     * @param array $ali_data AliExpress data
     */
    private function check_availability($product, $ali_data) {
        // Check if product is discontinued (empty data or specific flags)
        $is_available = !empty($ali_data['product_id']);

        if (!$is_available) {
            $action = AliDropship_Core::get_setting('out_of_stock_action', 'draft');

            switch ($action) {
                case 'draft':
                    $product->set_status('draft');
                    break;
                case 'trash':
                    $product->set_status('trash');
                    break;
                case 'notify':
                    $this->notify_unavailable($product);
                    break;
            }

            $this->log_change($product->get_id(), 'availability', 'available', 'unavailable');
        }
    }

    /**
     * Handle out of stock product
     *
     * @param WC_Product $product Product object
     */
    private function handle_out_of_stock($product) {
        $action = AliDropship_Core::get_setting('out_of_stock_action', 'draft');

        switch ($action) {
            case 'draft':
                $product->set_status('draft');
                break;
            case 'notify':
                $this->notify_out_of_stock($product);
                break;
        }
    }

    /**
     * Notify about unavailable product
     *
     * @param WC_Product $product Product object
     */
    private function notify_unavailable($product) {
        $admin_email = get_option('admin_email');

        wp_mail(
            $admin_email,
            sprintf(__('[AliDropship] Product Unavailable: %s', 'ali-dropship'), $product->get_name()),
            sprintf(
                __("The following product appears to be unavailable on AliExpress:\n\n%s\n\nProduct ID: %d\n\nPlease check and take appropriate action.", 'ali-dropship'),
                $product->get_name(),
                $product->get_id()
            )
        );
    }

    /**
     * Notify about out of stock product
     *
     * @param WC_Product $product Product object
     */
    private function notify_out_of_stock($product) {
        $admin_email = get_option('admin_email');

        wp_mail(
            $admin_email,
            sprintf(__('[AliDropship] Product Out of Stock: %s', 'ali-dropship'), $product->get_name()),
            sprintf(
                __("The following product is now out of stock on AliExpress:\n\n%s\n\nProduct ID: %d", 'ali-dropship'),
                $product->get_name(),
                $product->get_id()
            )
        );
    }

    /**
     * Update product mapping
     *
     * @param int $product_id Product ID
     * @param array $ali_data AliExpress data
     */
    private function update_mapping($product_id, $ali_data) {
        global $wpdb;

        $wpdb->update(
            $wpdb->prefix . 'ali_product_map',
            array(
                'original_price' => isset($ali_data['price']) ? (float) $ali_data['price'] : null,
                'last_sync' => current_time('mysql'),
                'product_data' => wp_json_encode($ali_data),
            ),
            array('woo_product_id' => $product_id)
        );
    }

    /**
     * Update sync status
     *
     * @param int $product_id Product ID
     * @param string $status Status
     * @param string $error Error message (optional)
     */
    private function update_sync_status($product_id, $status, $error = null) {
        global $wpdb;

        $data = array(
            'sync_status' => $status,
            'last_sync' => current_time('mysql'),
        );

        if ($error) {
            $data['sync_errors'] = $error;
        }

        $wpdb->update(
            $wpdb->prefix . 'ali_product_map',
            $data,
            array('woo_product_id' => $product_id)
        );
    }

    /**
     * Log sync change
     *
     * @param int $product_id Product ID
     * @param string $type Change type
     * @param mixed $old_value Old value
     * @param mixed $new_value New value
     */
    private function log_change($product_id, $type, $old_value, $new_value) {
        global $wpdb;

        $wpdb->insert(
            $wpdb->prefix . 'ali_sync_log',
            array(
                'product_id' => $product_id,
                'sync_type' => $type,
                'old_value' => is_array($old_value) ? wp_json_encode($old_value) : $old_value,
                'new_value' => is_array($new_value) ? wp_json_encode($new_value) : $new_value,
                'status' => 'success',
                'sync_date' => current_time('mysql'),
            )
        );
    }

    /**
     * Log sync operation
     *
     * @param int $product_id Product ID
     * @param array $changes Changes made
     * @param array $ali_data AliExpress data
     */
    private function log_sync($product_id, $changes, $ali_data) {
        AliDropship_Core::log(
            sprintf('Product synced: ID %d', $product_id),
            AliDropship_Core::LOG_INFO,
            array(
                'changes' => $changes,
                'ali_price' => isset($ali_data['price']) ? $ali_data['price'] : null,
                'ali_stock' => isset($ali_data['stock']) ? $ali_data['stock'] : null,
            )
        );
    }

    /**
     * Sync all products
     *
     * @param int $batch_size Batch size
     * @return array Results
     */
    public function sync_all_products($batch_size = 50) {
        global $wpdb;

        $results = array(
            'synced' => 0,
            'errors' => 0,
            'skipped' => 0,
        );

        // Get products due for sync
        $products = $wpdb->get_results($wpdb->prepare(
            "SELECT woo_product_id, ali_product_id, ali_url, last_sync
            FROM {$wpdb->prefix}ali_product_map
            WHERE sync_status != 'error'
            ORDER BY last_sync ASC
            LIMIT %d",
            $batch_size
        ));

        foreach ($products as $product) {
            // Skip recently synced (within last hour)
            if ($product->last_sync) {
                $last_sync = strtotime($product->last_sync);
                if ((time() - $last_sync) < 3600) {
                    $results['skipped']++;
                    continue;
                }
            }

            $result = $this->sync_product($product->woo_product_id);

            if (is_wp_error($result)) {
                $results['errors']++;
            } else {
                $results['synced']++;
            }

            // Small delay to avoid rate limiting
            usleep(500000); // 0.5 second
        }

        return $results;
    }

    /**
     * Get products needing sync
     *
     * @return array
     */
    public function get_products_needing_sync() {
        global $wpdb;

        $interval = AliDropship_Core::get_setting('sync_interval', 'daily');

        switch ($interval) {
            case 'hourly':
                $threshold = '1 HOUR';
                break;
            case 'twice_daily':
                $threshold = '12 HOUR';
                break;
            case 'weekly':
                $threshold = '7 DAY';
                break;
            default:
                $threshold = '1 DAY';
        }

        return $wpdb->get_results(
            "SELECT woo_product_id, ali_product_id, last_sync
            FROM {$wpdb->prefix}ali_product_map
            WHERE last_sync IS NULL
            OR last_sync < DATE_SUB(NOW(), INTERVAL $threshold)"
        );
    }

    /**
     * Get sync statistics
     *
     * @return array
     */
    public function get_sync_stats() {
        global $wpdb;

        $table = $wpdb->prefix . 'ali_product_map';

        return array(
            'total_products' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $table"),
            'synced' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE sync_status = 'synced'"),
            'pending' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE sync_status = 'pending'"),
            'errors' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE sync_status = 'error'"),
            'never_synced' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE last_sync IS NULL"),
            'last_sync_run' => get_option('ali_dropship_last_sync_run'),
        );
    }

    /**
     * Reset sync status for all products
     *
     * @return int Number of products reset
     */
    public function reset_sync_status() {
        global $wpdb;

        return $wpdb->update(
            $wpdb->prefix . 'ali_product_map',
            array(
                'sync_status' => 'pending',
                'sync_errors' => null,
            ),
            array('1' => '1')
        );
    }
}
