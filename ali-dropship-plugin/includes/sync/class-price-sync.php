<?php
/**
 * Price Sync Class
 *
 * @package AliDropship
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AliDropship_Price_Sync
 */
class AliDropship_Price_Sync {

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
    }

    /**
     * Sync prices for all products
     *
     * @param int $batch_size Batch size
     * @return array Results
     */
    public function sync_prices($batch_size = 100) {
        global $wpdb;

        $results = array(
            'checked' => 0,
            'updated' => 0,
            'errors' => 0,
        );

        // Get products
        $products = $wpdb->get_results($wpdb->prepare(
            "SELECT woo_product_id, ali_product_id, ali_url, original_price
            FROM {$wpdb->prefix}ali_product_map
            ORDER BY last_sync ASC
            LIMIT %d",
            $batch_size
        ));

        foreach ($products as $product) {
            $results['checked']++;

            try {
                $result = $this->sync_product_price($product);

                if ($result === true) {
                    $results['updated']++;
                }
            } catch (Exception $e) {
                $results['errors']++;
                AliDropship_Core::log(
                    'Price sync error: ' . $e->getMessage(),
                    AliDropship_Core::LOG_ERROR,
                    array('product_id' => $product->woo_product_id)
                );
            }

            // Rate limiting
            usleep(100000); // 0.1 second
        }

        // Update last run
        update_option('ali_dropship_last_price_sync', current_time('mysql'));

        return $results;
    }

    /**
     * Sync single product price
     *
     * @param object $mapping Product mapping
     * @return bool True if price was updated
     */
    public function sync_product_price($mapping) {
        // Fetch current price from AliExpress
        $ali_data = $this->api->get_product_details($mapping->ali_url);

        if (is_wp_error($ali_data)) {
            throw new Exception($ali_data->get_error_message());
        }

        $new_ali_price = isset($ali_data['price']) ? (float) $ali_data['price'] : null;

        if ($new_ali_price === null) {
            return false;
        }

        $old_ali_price = (float) $mapping->original_price;

        // Check if AliExpress price changed
        if (abs($new_ali_price - $old_ali_price) < 0.01) {
            return false;
        }

        // Get WooCommerce product
        $product = wc_get_product($mapping->woo_product_id);

        if (!$product) {
            return false;
        }

        // Calculate new price
        $new_price = $this->pricing->calculate_price($new_ali_price);

        // Apply compare at price if enabled
        $compare_markup = AliDropship_Core::get_setting('compare_at_price_markup');

        if ($compare_markup) {
            $compare_price = $new_price * (1 + ($compare_markup / 100));
            $product->set_regular_price($compare_price);
            $product->set_sale_price($new_price);
        } else {
            $product->set_regular_price($new_price);
        }

        $product->save();

        // Update mapping
        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . 'ali_product_map',
            array(
                'original_price' => $new_ali_price,
                'last_sync' => current_time('mysql'),
            ),
            array('woo_product_id' => $mapping->woo_product_id)
        );

        // Log change
        $this->log_price_change($mapping->woo_product_id, $old_ali_price, $new_ali_price);

        return true;
    }

    /**
     * Log price change
     *
     * @param int $product_id Product ID
     * @param float $old_price Old price
     * @param float $new_price New price
     */
    private function log_price_change($product_id, $old_price, $new_price) {
        global $wpdb;

        $wpdb->insert(
            $wpdb->prefix . 'ali_sync_log',
            array(
                'product_id' => $product_id,
                'sync_type' => 'price',
                'old_value' => $old_price,
                'new_value' => $new_price,
                'status' => 'success',
                'sync_date' => current_time('mysql'),
            )
        );
    }

    /**
     * Get products with price changes
     *
     * @param int $days Days to look back
     * @return array
     */
    public function get_price_changes($days = 7) {
        global $wpdb;

        $date_from = date('Y-m-d H:i:s', strtotime("-{$days} days"));

        return $wpdb->get_results($wpdb->prepare(
            "SELECT l.*, p.post_title as product_name
            FROM {$wpdb->prefix}ali_sync_log l
            LEFT JOIN {$wpdb->posts} p ON l.product_id = p.ID
            WHERE l.sync_type = 'price'
            AND l.sync_date >= %s
            ORDER BY l.sync_date DESC",
            $date_from
        ));
    }

    /**
     * Get price change statistics
     *
     * @return array
     */
    public function get_price_stats() {
        global $wpdb;

        $log_table = $wpdb->prefix . 'ali_sync_log';

        // Changes today
        $today_start = date('Y-m-d 00:00:00');
        $today_changes = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $log_table
            WHERE sync_type = 'price' AND sync_date >= %s",
            $today_start
        ));

        // Changes this week
        $week_start = date('Y-m-d 00:00:00', strtotime('monday this week'));
        $week_changes = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $log_table
            WHERE sync_type = 'price' AND sync_date >= %s",
            $week_start
        ));

        // Average price increase
        $avg_increase = $wpdb->get_var(
            "SELECT AVG(CAST(new_value AS DECIMAL(10,2)) - CAST(old_value AS DECIMAL(10,2)))
            FROM $log_table
            WHERE sync_type = 'price'
            AND CAST(new_value AS DECIMAL(10,2)) > CAST(old_value AS DECIMAL(10,2))"
        );

        // Average price decrease
        $avg_decrease = $wpdb->get_var(
            "SELECT AVG(CAST(old_value AS DECIMAL(10,2)) - CAST(new_value AS DECIMAL(10,2)))
            FROM $log_table
            WHERE sync_type = 'price'
            AND CAST(new_value AS DECIMAL(10,2)) < CAST(old_value AS DECIMAL(10,2))"
        );

        return array(
            'today_changes' => (int) $today_changes,
            'week_changes' => (int) $week_changes,
            'avg_increase' => $avg_increase ? round((float) $avg_increase, 2) : 0,
            'avg_decrease' => $avg_decrease ? round((float) $avg_decrease, 2) : 0,
            'last_sync' => get_option('ali_dropship_last_price_sync'),
        );
    }
}
