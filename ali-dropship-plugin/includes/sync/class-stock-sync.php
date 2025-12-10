<?php
/**
 * Stock Sync Class
 *
 * @package AliDropship
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AliDropship_Stock_Sync
 */
class AliDropship_Stock_Sync {

    /**
     * API instance
     *
     * @var AliDropship_AliExpress_API
     */
    private $api;

    /**
     * Constructor
     */
    public function __construct() {
        $this->api = new AliDropship_AliExpress_API();
    }

    /**
     * Sync stock for all products
     *
     * @param int $batch_size Batch size
     * @return array Results
     */
    public function sync_stock($batch_size = 100) {
        global $wpdb;

        $results = array(
            'checked' => 0,
            'updated' => 0,
            'out_of_stock' => 0,
            'errors' => 0,
        );

        // Get products
        $products = $wpdb->get_results($wpdb->prepare(
            "SELECT woo_product_id, ali_product_id, ali_url
            FROM {$wpdb->prefix}ali_product_map
            ORDER BY last_sync ASC
            LIMIT %d",
            $batch_size
        ));

        foreach ($products as $product) {
            $results['checked']++;

            try {
                $result = $this->sync_product_stock($product);

                if ($result === true) {
                    $results['updated']++;
                } elseif ($result === 'out_of_stock') {
                    $results['out_of_stock']++;
                }
            } catch (Exception $e) {
                $results['errors']++;
                AliDropship_Core::log(
                    'Stock sync error: ' . $e->getMessage(),
                    AliDropship_Core::LOG_ERROR,
                    array('product_id' => $product->woo_product_id)
                );
            }

            // Rate limiting
            usleep(100000); // 0.1 second
        }

        // Update last run
        update_option('ali_dropship_last_stock_sync', current_time('mysql'));

        return $results;
    }

    /**
     * Sync single product stock
     *
     * @param object $mapping Product mapping
     * @return bool|string True if updated, 'out_of_stock' if out of stock, false otherwise
     */
    public function sync_product_stock($mapping) {
        // Fetch current stock from AliExpress
        $ali_data = $this->api->get_product_details($mapping->ali_url);

        if (is_wp_error($ali_data)) {
            throw new Exception($ali_data->get_error_message());
        }

        // Get stock value
        $new_stock = isset($ali_data['stock']) ? (int) $ali_data['stock'] : null;

        if ($new_stock === null) {
            return false;
        }

        // Get WooCommerce product
        $product = wc_get_product($mapping->woo_product_id);

        if (!$product) {
            return false;
        }

        $old_stock = $product->get_stock_quantity();

        // Update stock
        $product->set_manage_stock(true);
        $product->set_stock_quantity($new_stock);

        // Determine stock status
        $low_threshold = AliDropship_Core::get_setting('low_stock_threshold', 5);

        if ($new_stock <= 0) {
            $product->set_stock_status('outofstock');
            $this->handle_out_of_stock($product, $mapping);
            $product->save();
            $this->log_stock_change($mapping->woo_product_id, $old_stock, $new_stock);
            return 'out_of_stock';
        } elseif ($new_stock <= $low_threshold) {
            $product->set_stock_status('onbackorder');
            $this->notify_low_stock($product, $new_stock);
        } else {
            $product->set_stock_status('instock');
        }

        $product->save();

        // Log if changed
        if ($old_stock !== $new_stock) {
            $this->log_stock_change($mapping->woo_product_id, $old_stock, $new_stock);
            return true;
        }

        return false;
    }

    /**
     * Handle out of stock product
     *
     * @param WC_Product $product Product object
     * @param object $mapping Product mapping
     */
    private function handle_out_of_stock($product, $mapping) {
        $action = AliDropship_Core::get_setting('out_of_stock_action', 'draft');

        switch ($action) {
            case 'draft':
                $product->set_status('draft');
                break;
            case 'hide':
                $product->set_catalog_visibility('hidden');
                break;
            case 'notify':
                $this->notify_out_of_stock($product);
                break;
        }

        // Update mapping status
        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . 'ali_product_map',
            array('sync_status' => 'out_of_stock'),
            array('woo_product_id' => $product->get_id())
        );
    }

    /**
     * Notify about out of stock
     *
     * @param WC_Product $product Product
     */
    private function notify_out_of_stock($product) {
        $admin_email = get_option('admin_email');

        wp_mail(
            $admin_email,
            sprintf(__('[AliDropship] Product Out of Stock: %s', 'ali-dropship'), $product->get_name()),
            sprintf(
                __("The following product is now out of stock:\n\n%s\nProduct ID: %d\n\nThe product has been handled according to your settings.", 'ali-dropship'),
                $product->get_name(),
                $product->get_id()
            )
        );
    }

    /**
     * Notify about low stock
     *
     * @param WC_Product $product Product
     * @param int $stock Current stock
     */
    private function notify_low_stock($product, $stock) {
        $admin_email = get_option('admin_email');
        $threshold = AliDropship_Core::get_setting('low_stock_threshold', 5);

        wp_mail(
            $admin_email,
            sprintf(__('[AliDropship] Low Stock Alert: %s', 'ali-dropship'), $product->get_name()),
            sprintf(
                __("The following product is running low on stock:\n\n%s\nProduct ID: %d\nCurrent Stock: %d (threshold: %d)", 'ali-dropship'),
                $product->get_name(),
                $product->get_id(),
                $stock,
                $threshold
            )
        );
    }

    /**
     * Log stock change
     *
     * @param int $product_id Product ID
     * @param int $old_stock Old stock
     * @param int $new_stock New stock
     */
    private function log_stock_change($product_id, $old_stock, $new_stock) {
        global $wpdb;

        $wpdb->insert(
            $wpdb->prefix . 'ali_sync_log',
            array(
                'product_id' => $product_id,
                'sync_type' => 'stock',
                'old_value' => $old_stock,
                'new_value' => $new_stock,
                'status' => 'success',
                'sync_date' => current_time('mysql'),
            )
        );
    }

    /**
     * Get stock changes
     *
     * @param int $days Days to look back
     * @return array
     */
    public function get_stock_changes($days = 7) {
        global $wpdb;

        $date_from = date('Y-m-d H:i:s', strtotime("-{$days} days"));

        return $wpdb->get_results($wpdb->prepare(
            "SELECT l.*, p.post_title as product_name
            FROM {$wpdb->prefix}ali_sync_log l
            LEFT JOIN {$wpdb->posts} p ON l.product_id = p.ID
            WHERE l.sync_type = 'stock'
            AND l.sync_date >= %s
            ORDER BY l.sync_date DESC",
            $date_from
        ));
    }

    /**
     * Get out of stock products
     *
     * @return array
     */
    public function get_out_of_stock_products() {
        global $wpdb;

        return $wpdb->get_results(
            "SELECT pm.*, p.post_title as product_name, p.post_status
            FROM {$wpdb->prefix}ali_product_map pm
            LEFT JOIN {$wpdb->posts} p ON pm.woo_product_id = p.ID
            LEFT JOIN {$wpdb->postmeta} pms ON pm.woo_product_id = pms.post_id AND pms.meta_key = '_stock_status'
            WHERE pms.meta_value = 'outofstock'
            OR pm.sync_status = 'out_of_stock'"
        );
    }

    /**
     * Get stock statistics
     *
     * @return array
     */
    public function get_stock_stats() {
        global $wpdb;

        $map_table = $wpdb->prefix . 'ali_product_map';
        $threshold = AliDropship_Core::get_setting('low_stock_threshold', 5);

        // Get counts by stock status
        $in_stock = $wpdb->get_var(
            "SELECT COUNT(*)
            FROM $map_table pm
            LEFT JOIN {$wpdb->postmeta} pms ON pm.woo_product_id = pms.post_id AND pms.meta_key = '_stock_status'
            WHERE pms.meta_value = 'instock'"
        );

        $out_of_stock = $wpdb->get_var(
            "SELECT COUNT(*)
            FROM $map_table pm
            LEFT JOIN {$wpdb->postmeta} pms ON pm.woo_product_id = pms.post_id AND pms.meta_key = '_stock_status'
            WHERE pms.meta_value = 'outofstock'"
        );

        $low_stock = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*)
            FROM $map_table pm
            LEFT JOIN {$wpdb->postmeta} pmq ON pm.woo_product_id = pmq.post_id AND pmq.meta_key = '_stock'
            LEFT JOIN {$wpdb->postmeta} pms ON pm.woo_product_id = pms.post_id AND pms.meta_key = '_stock_status'
            WHERE pms.meta_value = 'instock'
            AND CAST(pmq.meta_value AS SIGNED) <= %d
            AND CAST(pmq.meta_value AS SIGNED) > 0",
            $threshold
        ));

        return array(
            'in_stock' => (int) $in_stock,
            'out_of_stock' => (int) $out_of_stock,
            'low_stock' => (int) $low_stock,
            'last_sync' => get_option('ali_dropship_last_stock_sync'),
        );
    }
}
