<?php
/**
 * Review Importer Class
 *
 * @package AliDropship
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AliDropship_Review_Importer
 */
class AliDropship_Review_Importer {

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
     * Import reviews for product
     *
     * @param int $product_id WooCommerce product ID
     * @param array $options Import options
     * @return int|WP_Error Number of imported reviews or error
     */
    public function import($product_id, $options = array()) {
        // Get product mapping
        $mapping = AliDropship_Core::get_mapped_product($product_id);

        if (!$mapping) {
            return new WP_Error('not_mapped', __('Product is not linked to AliExpress.', 'ali-dropship'));
        }

        // Default options
        $defaults = array(
            'min_rating' => AliDropship_Core::get_setting('min_review_rating', 4),
            'max_reviews' => AliDropship_Core::get_setting('max_reviews', 20),
            'translate' => AliDropship_Core::get_setting('translate_reviews', false),
            'with_images' => true,
        );

        $options = wp_parse_args($options, $defaults);

        // Fetch reviews
        $reviews_data = $this->api->get_product_reviews($mapping->ali_product_id);

        if (is_wp_error($reviews_data)) {
            return $reviews_data;
        }

        if (empty($reviews_data['reviews'])) {
            return 0;
        }

        return $this->process_reviews($product_id, $mapping->ali_product_id, $reviews_data['reviews'], $options);
    }

    /**
     * Process and store reviews
     *
     * @param int $product_id WooCommerce product ID
     * @param string $ali_product_id AliExpress product ID
     * @param array $reviews Reviews data
     * @param array $options Options
     * @return int Number of imported reviews
     */
    private function process_reviews($product_id, $ali_product_id, $reviews, $options) {
        global $wpdb;

        $imported = 0;
        $reviews_table = $wpdb->prefix . 'ali_reviews';

        foreach ($reviews as $review) {
            // Check rating filter
            $rating = isset($review['rating']) ? (int) $review['rating'] : 5;

            if ($rating < $options['min_rating']) {
                continue;
            }

            // Check if already imported
            if (!empty($review['id'])) {
                $exists = $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM $reviews_table WHERE ali_review_id = %s",
                    $review['id']
                ));

                if ($exists) {
                    continue;
                }
            }

            // Process content
            $content = isset($review['content']) ? $review['content'] : '';

            // Translate if enabled
            if ($options['translate'] && !empty($content)) {
                $content = $this->translate_content($content);
            }

            // Generate reviewer name
            $reviewer_name = $this->generate_reviewer_name($review);

            // Store review
            $wpdb->insert($reviews_table, array(
                'woo_product_id' => $product_id,
                'ali_product_id' => $ali_product_id,
                'ali_review_id' => isset($review['id']) ? $review['id'] : '',
                'reviewer_name' => $reviewer_name,
                'reviewer_country' => isset($review['country']) ? $review['country'] : '',
                'rating' => $rating,
                'review_content' => $content,
                'review_images' => !empty($review['images']) ? wp_json_encode($review['images']) : null,
                'review_date' => isset($review['date']) ? $review['date'] : current_time('mysql'),
                'is_imported' => 0,
                'created_at' => current_time('mysql'),
            ));

            $imported++;

            // Check max limit
            if ($imported >= $options['max_reviews']) {
                break;
            }
        }

        return $imported;
    }

    /**
     * Publish stored reviews as WooCommerce comments
     *
     * @param int $product_id Product ID
     * @param int $limit Number of reviews to publish
     * @return int Number of published reviews
     */
    public function publish_reviews($product_id, $limit = 10) {
        global $wpdb;

        $reviews_table = $wpdb->prefix . 'ali_reviews';

        $reviews = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $reviews_table
            WHERE woo_product_id = %d AND is_imported = 0
            ORDER BY review_date DESC
            LIMIT %d",
            $product_id,
            $limit
        ));

        if (empty($reviews)) {
            return 0;
        }

        $published = 0;

        foreach ($reviews as $review) {
            $comment_id = $this->create_wc_review($product_id, $review);

            if ($comment_id) {
                // Mark as imported
                $wpdb->update(
                    $reviews_table,
                    array(
                        'is_imported' => 1,
                        'woo_comment_id' => $comment_id,
                    ),
                    array('id' => $review->id)
                );

                $published++;
            }
        }

        return $published;
    }

    /**
     * Create WooCommerce product review
     *
     * @param int $product_id Product ID
     * @param object $review Review data
     * @return int|false Comment ID or false
     */
    private function create_wc_review($product_id, $review) {
        // Generate email
        $email = $this->generate_email($review->reviewer_name);

        $comment_data = array(
            'comment_post_ID' => $product_id,
            'comment_author' => $review->reviewer_name,
            'comment_author_email' => $email,
            'comment_author_url' => '',
            'comment_content' => $review->review_content,
            'comment_type' => 'review',
            'comment_parent' => 0,
            'user_id' => 0,
            'comment_date' => $review->review_date,
            'comment_date_gmt' => get_gmt_from_date($review->review_date),
            'comment_approved' => 1,
        );

        $comment_id = wp_insert_comment($comment_data);

        if ($comment_id) {
            // Add rating meta
            update_comment_meta($comment_id, 'rating', $review->rating);

            // Mark as verified if needed
            update_comment_meta($comment_id, 'verified', 0);

            // Store reference to AliExpress
            update_comment_meta($comment_id, '_ali_review_id', $review->ali_review_id);

            // Handle review images
            if (!empty($review->review_images)) {
                $images = json_decode($review->review_images, true);
                if (!empty($images)) {
                    update_comment_meta($comment_id, '_ali_review_images', $images);
                }
            }

            // Update product review count and rating
            $this->update_product_rating($product_id);
        }

        return $comment_id;
    }

    /**
     * Generate reviewer name
     *
     * @param array $review Review data
     * @return string
     */
    private function generate_reviewer_name($review) {
        if (!empty($review['reviewer'])) {
            // Anonymize name
            $name = $review['reviewer'];

            // Replace middle characters with asterisks
            if (strlen($name) > 3) {
                $visible = min(2, floor(strlen($name) / 3));
                $stars = str_repeat('*', strlen($name) - ($visible * 2));
                $name = substr($name, 0, $visible) . $stars . substr($name, -$visible);
            }

            return $name;
        }

        // Generate random name
        $names = array('John', 'Sarah', 'Mike', 'Emily', 'David', 'Lisa', 'James', 'Anna', 'Chris', 'Maria');
        $last_initials = array('S.', 'M.', 'W.', 'B.', 'T.', 'J.', 'R.', 'L.', 'K.', 'D.');

        return $names[array_rand($names)] . ' ' . $last_initials[array_rand($last_initials)];
    }

    /**
     * Generate fake email
     *
     * @param string $name Reviewer name
     * @return string
     */
    private function generate_email($name) {
        $clean_name = sanitize_title($name);
        $random = substr(md5(uniqid()), 0, 6);

        return $clean_name . $random . '@customer.local';
    }

    /**
     * Translate content
     *
     * @param string $content Content to translate
     * @return string
     */
    private function translate_content($content) {
        // This would integrate with Google Translate API or similar
        // For now, return original content
        return $content;
    }

    /**
     * Update product rating
     *
     * @param int $product_id Product ID
     */
    private function update_product_rating($product_id) {
        global $wpdb;

        // Count reviews
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->comments}
            WHERE comment_post_ID = %d
            AND comment_approved = 1
            AND comment_type = 'review'",
            $product_id
        ));

        // Calculate average rating
        $avg = $wpdb->get_var($wpdb->prepare(
            "SELECT AVG(meta_value) FROM {$wpdb->commentmeta} cm
            INNER JOIN {$wpdb->comments} c ON cm.comment_id = c.comment_ID
            WHERE c.comment_post_ID = %d
            AND c.comment_approved = 1
            AND c.comment_type = 'review'
            AND cm.meta_key = 'rating'",
            $product_id
        ));

        // Update product meta
        update_post_meta($product_id, '_wc_review_count', $count);
        update_post_meta($product_id, '_wc_average_rating', $avg ? round($avg, 2) : 0);

        // Clear transients
        delete_transient('wc_review_count_' . $product_id);
        delete_transient('wc_rating_count_' . $product_id);
    }

    /**
     * Get stored reviews
     *
     * @param int $product_id Product ID
     * @param array $args Arguments
     * @return array
     */
    public function get_stored_reviews($product_id, $args = array()) {
        global $wpdb;

        $defaults = array(
            'page' => 1,
            'per_page' => 20,
            'is_imported' => null,
        );

        $args = wp_parse_args($args, $defaults);
        $table = $wpdb->prefix . 'ali_reviews';

        $where = $wpdb->prepare('woo_product_id = %d', $product_id);

        if ($args['is_imported'] !== null) {
            $where .= $wpdb->prepare(' AND is_imported = %d', $args['is_imported']);
        }

        $offset = ($args['page'] - 1) * $args['per_page'];

        $reviews = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE $where ORDER BY review_date DESC LIMIT %d OFFSET %d",
            $args['per_page'],
            $offset
        ));

        $total = $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE $where");

        return array(
            'reviews' => $reviews,
            'total' => (int) $total,
            'page' => (int) $args['page'],
            'per_page' => (int) $args['per_page'],
        );
    }

    /**
     * Delete stored reviews
     *
     * @param int $product_id Product ID
     * @return int Number of deleted reviews
     */
    public function delete_stored_reviews($product_id) {
        global $wpdb;

        return $wpdb->delete(
            $wpdb->prefix . 'ali_reviews',
            array('woo_product_id' => $product_id),
            array('%d')
        );
    }
}
