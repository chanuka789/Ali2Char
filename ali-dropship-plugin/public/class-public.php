<?php
/**
 * Public Class
 *
 * @package AliDropship
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AliDropship_Public
 */
class AliDropship_Public {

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
        add_action('wp_enqueue_scripts', array($this, 'enqueue_styles'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));

        // Product page enhancements
        add_action('woocommerce_single_product_summary', array($this, 'display_delivery_estimate'), 25);
        add_filter('woocommerce_product_tabs', array($this, 'modify_product_tabs'));

        // Review display enhancements
        add_filter('woocommerce_review_before', array($this, 'review_country_badge'), 10, 2);
    }

    /**
     * Enqueue styles
     */
    public function enqueue_styles() {
        if (is_product() || is_shop() || is_product_category()) {
            wp_enqueue_style(
                'ali-dropship-public',
                ALI_DROPSHIP_PLUGIN_URL . 'public/css/public.css',
                array(),
                ALI_DROPSHIP_VERSION
            );
        }
    }

    /**
     * Enqueue scripts
     */
    public function enqueue_scripts() {
        if (is_product()) {
            wp_enqueue_script(
                'ali-dropship-public',
                ALI_DROPSHIP_PLUGIN_URL . 'public/js/public.js',
                array('jquery'),
                ALI_DROPSHIP_VERSION,
                true
            );
        }
    }

    /**
     * Display delivery estimate
     */
    public function display_delivery_estimate() {
        global $product;

        if (!$product) {
            return;
        }

        $mapping = AliDropship_Core::get_mapped_product($product->get_id());

        if (!$mapping) {
            return;
        }

        // Get delivery estimate from settings or default
        $min_days = AliDropship_Core::get_setting('delivery_min_days', 15);
        $max_days = AliDropship_Core::get_setting('delivery_max_days', 30);

        $delivery_from = date('M j', strtotime("+{$min_days} days"));
        $delivery_to = date('M j', strtotime("+{$max_days} days"));

        ?>
        <div class="ali-delivery-estimate">
            <span class="ali-delivery-icon">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M1 3h15v13H1z"></path>
                    <path d="M16 8h4l3 3v5h-7V8z"></path>
                    <circle cx="5.5" cy="18.5" r="2.5"></circle>
                    <circle cx="18.5" cy="18.5" r="2.5"></circle>
                </svg>
            </span>
            <span class="ali-delivery-text">
                <?php
                printf(
                    esc_html__('Estimated delivery: %s - %s', 'ali-dropship'),
                    $delivery_from,
                    $delivery_to
                );
                ?>
            </span>
        </div>
        <?php
    }

    /**
     * Modify product tabs
     *
     * @param array $tabs Product tabs
     * @return array
     */
    public function modify_product_tabs($tabs) {
        global $product;

        if (!$product) {
            return $tabs;
        }

        $mapping = AliDropship_Core::get_mapped_product($product->get_id());

        if (!$mapping) {
            return $tabs;
        }

        // Add specifications tab if product has specs
        $specs = get_post_meta($product->get_id(), '_ali_specifications', true);

        if (!empty($specs)) {
            $tabs['specifications'] = array(
                'title'    => __('Specifications', 'ali-dropship'),
                'priority' => 15,
                'callback' => array($this, 'specifications_tab_content'),
            );
        }

        // Add shipping info tab
        $tabs['shipping_info'] = array(
            'title'    => __('Shipping', 'ali-dropship'),
            'priority' => 25,
            'callback' => array($this, 'shipping_tab_content'),
        );

        return $tabs;
    }

    /**
     * Specifications tab content
     */
    public function specifications_tab_content() {
        global $product;

        $specs = get_post_meta($product->get_id(), '_ali_specifications', true);

        if (empty($specs)) {
            return;
        }

        echo '<table class="ali-specifications woocommerce-product-attributes">';
        echo '<tbody>';

        foreach ($specs as $spec) {
            printf(
                '<tr><th>%s</th><td>%s</td></tr>',
                esc_html($spec['name']),
                esc_html($spec['value'])
            );
        }

        echo '</tbody>';
        echo '</table>';
    }

    /**
     * Shipping tab content
     */
    public function shipping_tab_content() {
        $min_days = AliDropship_Core::get_setting('delivery_min_days', 15);
        $max_days = AliDropship_Core::get_setting('delivery_max_days', 30);

        ?>
        <h3><?php esc_html_e('Shipping Information', 'ali-dropship'); ?></h3>

        <div class="ali-shipping-info">
            <div class="ali-shipping-item">
                <strong><?php esc_html_e('Processing Time', 'ali-dropship'); ?></strong>
                <p><?php esc_html_e('Orders are processed within 1-3 business days.', 'ali-dropship'); ?></p>
            </div>

            <div class="ali-shipping-item">
                <strong><?php esc_html_e('Delivery Time', 'ali-dropship'); ?></strong>
                <p>
                    <?php
                    printf(
                        esc_html__('Estimated delivery time is %d-%d business days after shipment.', 'ali-dropship'),
                        $min_days,
                        $max_days
                    );
                    ?>
                </p>
            </div>

            <div class="ali-shipping-item">
                <strong><?php esc_html_e('Tracking', 'ali-dropship'); ?></strong>
                <p><?php esc_html_e('A tracking number will be provided once your order ships.', 'ali-dropship'); ?></p>
            </div>
        </div>
        <?php
    }

    /**
     * Display country badge on reviews
     *
     * @param string $comment_text Comment text
     * @param WP_Comment $comment Comment object
     */
    public function review_country_badge($comment_text, $comment) {
        $country = get_comment_meta($comment->comment_ID, '_ali_reviewer_country', true);

        if ($country) {
            printf(
                '<span class="ali-review-country">%s</span>',
                esc_html($country)
            );
        }
    }
}
