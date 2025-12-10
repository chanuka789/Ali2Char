<?php
/**
 * Review Manager Class
 *
 * @package AliDropship
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AliDropship_Review_Manager
 */
class AliDropship_Review_Manager {

    /**
     * Review importer
     *
     * @var AliDropship_Review_Importer
     */
    private $importer;

    /**
     * Constructor
     */
    public function __construct() {
        $this->importer = new AliDropship_Review_Importer();
    }

    /**
     * Import reviews for product
     *
     * @param int $product_id Product ID
     * @param array $options Options
     * @return int|WP_Error Number of reviews or error
     */
    public function import_reviews($product_id, $options = array()) {
        // Import reviews to storage
        $imported = $this->importer->import($product_id, $options);

        if (is_wp_error($imported)) {
            return $imported;
        }

        // Auto-publish if enabled
        $auto_publish = isset($options['auto_publish']) ? $options['auto_publish'] : false;

        if ($auto_publish && $imported > 0) {
            $this->importer->publish_reviews($product_id, $imported);
        }

        return $imported;
    }

    /**
     * Publish pending reviews
     *
     * @param int $product_id Product ID
     * @param int $limit Number of reviews to publish
     * @return int Number of published reviews
     */
    public function publish_reviews($product_id, $limit = 10) {
        return $this->importer->publish_reviews($product_id, $limit);
    }

    /**
     * Get reviews for product
     *
     * @param int $product_id Product ID
     * @param array $args Arguments
     * @return array
     */
    public function get_reviews($product_id, $args = array()) {
        return $this->importer->get_stored_reviews($product_id, $args);
    }

    /**
     * Delete reviews
     *
     * @param int $product_id Product ID
     * @return int Number of deleted reviews
     */
    public function delete_reviews($product_id) {
        return $this->importer->delete_stored_reviews($product_id);
    }

    /**
     * Get review statistics
     *
     * @param int $product_id Product ID (optional)
     * @return array
     */
    public function get_review_stats($product_id = null) {
        global $wpdb;

        $table = $wpdb->prefix . 'ali_reviews';

        $where = '1=1';
        if ($product_id) {
            $where .= $wpdb->prepare(' AND woo_product_id = %d', $product_id);
        }

        return array(
            'total' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE $where"),
            'imported' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE $where AND is_imported = 1"),
            'pending' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE $where AND is_imported = 0"),
            'avg_rating' => round((float) $wpdb->get_var("SELECT AVG(rating) FROM $table WHERE $where"), 1),
            'with_images' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE $where AND review_images IS NOT NULL"),
        );
    }

    /**
     * Bulk import reviews for all products
     *
     * @param int $batch_size Batch size
     * @return array Results
     */
    public function bulk_import_reviews($batch_size = 10) {
        global $wpdb;

        $results = array(
            'products_processed' => 0,
            'reviews_imported' => 0,
            'errors' => 0,
        );

        // Get products without reviews
        $products = $wpdb->get_results($wpdb->prepare(
            "SELECT pm.woo_product_id
            FROM {$wpdb->prefix}ali_product_map pm
            LEFT JOIN {$wpdb->prefix}ali_reviews ar ON pm.woo_product_id = ar.woo_product_id
            WHERE ar.id IS NULL
            LIMIT %d",
            $batch_size
        ));

        foreach ($products as $product) {
            $result = $this->import_reviews($product->woo_product_id);

            if (is_wp_error($result)) {
                $results['errors']++;
            } else {
                $results['reviews_imported'] += $result;
            }

            $results['products_processed']++;

            // Rate limiting
            sleep(1);
        }

        return $results;
    }

    /**
     * Schedule review publication
     *
     * @param int $product_id Product ID
     * @param int $reviews_per_day Reviews per day
     * @return bool
     */
    public function schedule_publication($product_id, $reviews_per_day = 2) {
        $pending = $this->get_reviews($product_id, array('is_imported' => 0));

        if (empty($pending['reviews'])) {
            return false;
        }

        // Calculate intervals
        $interval = 24 / $reviews_per_day; // hours between posts
        $next_time = time();

        foreach ($pending['reviews'] as $index => $review) {
            // Schedule individual review publication
            wp_schedule_single_event(
                $next_time + ($index * $interval * HOUR_IN_SECONDS),
                'ali_dropship_publish_review',
                array($product_id, $review->id)
            );
        }

        return true;
    }

    /**
     * Moderate review
     *
     * @param int $review_id Review ID
     * @param string $action Action (approve, delete, edit)
     * @param array $data Edit data (optional)
     * @return bool
     */
    public function moderate_review($review_id, $action, $data = array()) {
        global $wpdb;

        $table = $wpdb->prefix . 'ali_reviews';

        switch ($action) {
            case 'approve':
                // Get review
                $review = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM $table WHERE id = %d",
                    $review_id
                ));

                if ($review) {
                    // Publish the review
                    return $this->publish_single_review($review);
                }
                break;

            case 'delete':
                return $wpdb->delete($table, array('id' => $review_id), array('%d')) !== false;

            case 'edit':
                $update_data = array();

                if (isset($data['review_content'])) {
                    $update_data['review_content'] = sanitize_textarea_field($data['review_content']);
                }
                if (isset($data['reviewer_name'])) {
                    $update_data['reviewer_name'] = sanitize_text_field($data['reviewer_name']);
                }
                if (isset($data['rating'])) {
                    $update_data['rating'] = min(5, max(1, intval($data['rating'])));
                }

                if (!empty($update_data)) {
                    return $wpdb->update($table, $update_data, array('id' => $review_id)) !== false;
                }
                break;
        }

        return false;
    }

    /**
     * Publish single review
     *
     * @param object $review Review data
     * @return bool
     */
    private function publish_single_review($review) {
        global $wpdb;

        // Generate email
        $clean_name = sanitize_title($review->reviewer_name);
        $random = substr(md5(uniqid()), 0, 6);
        $email = $clean_name . $random . '@customer.local';

        $comment_data = array(
            'comment_post_ID' => $review->woo_product_id,
            'comment_author' => $review->reviewer_name,
            'comment_author_email' => $email,
            'comment_content' => $review->review_content,
            'comment_type' => 'review',
            'comment_date' => $review->review_date,
            'comment_approved' => 1,
        );

        $comment_id = wp_insert_comment($comment_data);

        if ($comment_id) {
            update_comment_meta($comment_id, 'rating', $review->rating);
            update_comment_meta($comment_id, '_ali_review_id', $review->ali_review_id);

            // Update review record
            $wpdb->update(
                $wpdb->prefix . 'ali_reviews',
                array(
                    'is_imported' => 1,
                    'woo_comment_id' => $comment_id,
                ),
                array('id' => $review->id)
            );

            // Update product rating
            $this->update_product_rating($review->woo_product_id);

            return true;
        }

        return false;
    }

    /**
     * Update product rating
     *
     * @param int $product_id Product ID
     */
    private function update_product_rating($product_id) {
        global $wpdb;

        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->comments}
            WHERE comment_post_ID = %d AND comment_approved = 1 AND comment_type = 'review'",
            $product_id
        ));

        $avg = $wpdb->get_var($wpdb->prepare(
            "SELECT AVG(meta_value) FROM {$wpdb->commentmeta} cm
            INNER JOIN {$wpdb->comments} c ON cm.comment_id = c.comment_ID
            WHERE c.comment_post_ID = %d AND c.comment_approved = 1
            AND c.comment_type = 'review' AND cm.meta_key = 'rating'",
            $product_id
        ));

        update_post_meta($product_id, '_wc_review_count', $count);
        update_post_meta($product_id, '_wc_average_rating', $avg ? round($avg, 2) : 0);

        delete_transient('wc_review_count_' . $product_id);
        delete_transient('wc_rating_count_' . $product_id);
    }
}
