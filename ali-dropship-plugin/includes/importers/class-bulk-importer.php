<?php
/**
 * Bulk Importer Class
 *
 * @package AliDropship
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AliDropship_Bulk_Importer
 */
class AliDropship_Bulk_Importer {

    /**
     * Items per batch
     *
     * @var int
     */
    private $batch_size = 5;

    /**
     * Constructor
     */
    public function __construct() {
        $batch_size = AliDropship_Core::get_setting('import_batch_size', 5);
        $this->batch_size = max(1, min(20, (int) $batch_size));
    }

    /**
     * Add items to import queue
     *
     * @param array $urls Array of AliExpress URLs
     * @param array $settings Import settings
     * @return int|WP_Error Number of items added or error
     */
    public function add_to_queue($urls, $settings = array()) {
        global $wpdb;

        if (empty($urls) || !is_array($urls)) {
            return new WP_Error('invalid_urls', __('Please provide valid URLs.', 'ali-dropship'));
        }

        $added = 0;
        $table = $wpdb->prefix . 'ali_import_queue';

        foreach ($urls as $url) {
            // Validate URL
            if (!AliDropship_Core::is_valid_aliexpress_url($url)) {
                continue;
            }

            // Extract product ID
            $product_id = AliDropship_Core::extract_product_id($url);

            if (!$product_id) {
                continue;
            }

            // Check if already imported
            if (AliDropship_Core::is_product_imported($product_id)) {
                continue;
            }

            // Check if already in queue
            $exists = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM $table WHERE ali_product_id = %s AND status IN ('pending', 'processing')",
                $product_id
            ));

            if ($exists) {
                continue;
            }

            // Add to queue
            $result = $wpdb->insert($table, array(
                'product_url' => $url,
                'ali_product_id' => $product_id,
                'status' => 'pending',
                'import_settings' => wp_json_encode($settings),
                'created_at' => current_time('mysql'),
                'updated_at' => current_time('mysql'),
            ));

            if ($result) {
                $added++;
            }
        }

        if ($added === 0) {
            return new WP_Error('no_items', __('No valid items to add to queue.', 'ali-dropship'));
        }

        // Trigger immediate processing
        $this->maybe_trigger_processing();

        return $added;
    }

    /**
     * Process import queue
     *
     * @return array Results
     */
    public function process_queue() {
        global $wpdb;

        $table = $wpdb->prefix . 'ali_import_queue';

        // Get pending items
        $items = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table
            WHERE status = 'pending'
            ORDER BY created_at ASC
            LIMIT %d",
            $this->batch_size
        ));

        if (empty($items)) {
            return array(
                'processed' => 0,
                'success' => 0,
                'failed' => 0,
            );
        }

        $results = array(
            'processed' => 0,
            'success' => 0,
            'failed' => 0,
        );

        $importer = new AliDropship_Product_Importer();

        foreach ($items as $item) {
            // Mark as processing
            $wpdb->update(
                $table,
                array('status' => 'processing', 'updated_at' => current_time('mysql')),
                array('id' => $item->id)
            );

            // Parse settings
            $settings = !empty($item->import_settings) ? json_decode($item->import_settings, true) : array();

            // Import product
            $result = $importer->import($item->product_url, $settings);

            if (is_wp_error($result)) {
                // Handle retry logic
                $retry_count = (int) $item->retry_count + 1;

                if ($retry_count >= 3) {
                    // Mark as failed after 3 attempts
                    $wpdb->update(
                        $table,
                        array(
                            'status' => 'failed',
                            'error_message' => $result->get_error_message(),
                            'retry_count' => $retry_count,
                            'updated_at' => current_time('mysql'),
                        ),
                        array('id' => $item->id)
                    );
                    $results['failed']++;
                } else {
                    // Requeue for retry
                    $wpdb->update(
                        $table,
                        array(
                            'status' => 'pending',
                            'error_message' => $result->get_error_message(),
                            'retry_count' => $retry_count,
                            'updated_at' => current_time('mysql'),
                        ),
                        array('id' => $item->id)
                    );
                }

                AliDropship_Core::log(
                    sprintf('Import failed for %s: %s', $item->ali_product_id, $result->get_error_message()),
                    AliDropship_Core::LOG_ERROR
                );
            } else {
                // Mark as completed
                $wpdb->update(
                    $table,
                    array(
                        'status' => 'completed',
                        'updated_at' => current_time('mysql'),
                    ),
                    array('id' => $item->id)
                );
                $results['success']++;
            }

            $results['processed']++;

            // Small delay between imports
            sleep(1);
        }

        return $results;
    }

    /**
     * Maybe trigger background processing
     */
    private function maybe_trigger_processing() {
        // Check if processing is already scheduled
        if (!wp_next_scheduled('ali_dropship_process_import_queue')) {
            wp_schedule_single_event(time(), 'ali_dropship_process_import_queue');
        }
    }

    /**
     * Get queue status
     *
     * @return array
     */
    public function get_queue_status() {
        global $wpdb;

        $table = $wpdb->prefix . 'ali_import_queue';

        return array(
            'pending' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE status = 'pending'"),
            'processing' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE status = 'processing'"),
            'completed' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE status = 'completed'"),
            'failed' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE status = 'failed'"),
        );
    }

    /**
     * Clear completed items
     *
     * @return int Number of items cleared
     */
    public function clear_completed() {
        global $wpdb;

        $table = $wpdb->prefix . 'ali_import_queue';

        return $wpdb->query("DELETE FROM $table WHERE status = 'completed'");
    }

    /**
     * Clear failed items
     *
     * @return int Number of items cleared
     */
    public function clear_failed() {
        global $wpdb;

        $table = $wpdb->prefix . 'ali_import_queue';

        return $wpdb->query("DELETE FROM $table WHERE status = 'failed'");
    }

    /**
     * Retry failed items
     *
     * @return int Number of items retried
     */
    public function retry_failed() {
        global $wpdb;

        $table = $wpdb->prefix . 'ali_import_queue';

        $count = $wpdb->query(
            "UPDATE $table
            SET status = 'pending', retry_count = 0, error_message = NULL, updated_at = NOW()
            WHERE status = 'failed'"
        );

        if ($count > 0) {
            $this->maybe_trigger_processing();
        }

        return $count;
    }

    /**
     * Cancel pending items
     *
     * @param array $ids Item IDs to cancel
     * @return int Number of items cancelled
     */
    public function cancel_items($ids) {
        global $wpdb;

        if (empty($ids)) {
            return 0;
        }

        $table = $wpdb->prefix . 'ali_import_queue';
        $ids_placeholder = implode(',', array_map('intval', $ids));

        return $wpdb->query(
            "DELETE FROM $table WHERE id IN ($ids_placeholder) AND status = 'pending'"
        );
    }

    /**
     * Get queue items
     *
     * @param array $args Query arguments
     * @return array
     */
    public function get_items($args = array()) {
        global $wpdb;

        $defaults = array(
            'status' => '',
            'page' => 1,
            'per_page' => 20,
            'orderby' => 'created_at',
            'order' => 'DESC',
        );

        $args = wp_parse_args($args, $defaults);
        $table = $wpdb->prefix . 'ali_import_queue';

        $where = '1=1';
        if (!empty($args['status'])) {
            $where .= $wpdb->prepare(' AND status = %s', $args['status']);
        }

        $orderby = sanitize_sql_orderby($args['orderby'] . ' ' . $args['order']);
        $offset = ($args['page'] - 1) * $args['per_page'];

        $items = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE $where ORDER BY $orderby LIMIT %d OFFSET %d",
            $args['per_page'],
            $offset
        ));

        $total = $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE $where");

        return array(
            'items' => $items,
            'total' => (int) $total,
            'page' => (int) $args['page'],
            'per_page' => (int) $args['per_page'],
            'total_pages' => ceil($total / $args['per_page']),
        );
    }
}
