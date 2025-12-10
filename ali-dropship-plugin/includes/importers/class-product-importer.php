<?php
/**
 * Product Importer Class
 *
 * @package AliDropship
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AliDropship_Product_Importer
 */
class AliDropship_Product_Importer {

    /**
     * API instance
     *
     * @var AliDropship_AliExpress_API
     */
    private $api;

    /**
     * Image importer
     *
     * @var AliDropship_Image_Importer
     */
    private $image_importer;

    /**
     * Pricing rules
     *
     * @var AliDropship_Pricing_Rules
     */
    private $pricing;

    /**
     * Import settings
     *
     * @var array
     */
    private $settings;

    /**
     * Constructor
     */
    public function __construct() {
        $this->api = new AliDropship_AliExpress_API();
        $this->image_importer = new AliDropship_Image_Importer();
        $this->pricing = new AliDropship_Pricing_Rules();
        $this->settings = AliDropship_Core::get_all_settings();
    }

    /**
     * Import product from URL
     *
     * @param string $url AliExpress product URL
     * @param array $import_settings Override settings
     * @return int|WP_Error Product ID or error
     */
    public function import($url, $import_settings = array()) {
        // Merge settings
        $settings = array_merge($this->settings, $import_settings);

        // Get product data
        $product_data = $this->api->get_product_details($url);

        if (is_wp_error($product_data)) {
            return $product_data;
        }

        return $this->create_product($product_data, $settings);
    }

    /**
     * Import from pre-fetched data
     *
     * @param array $product_data Product data
     * @param array $import_settings Override settings
     * @return int|WP_Error Product ID or error
     */
    public function import_from_data($product_data, $import_settings = array()) {
        $settings = array_merge($this->settings, $import_settings);
        return $this->create_product($product_data, $settings);
    }

    /**
     * Create WooCommerce product
     *
     * @param array $data Product data from AliExpress
     * @param array $settings Import settings
     * @return int|WP_Error Product ID or error
     */
    private function create_product($data, $settings) {
        // Check if already imported
        if (AliDropship_Core::is_product_imported($data['product_id'])) {
            return new WP_Error(
                'already_imported',
                __('This product has already been imported.', 'ali-dropship')
            );
        }

        // Check supplier blacklist
        if (!empty($data['shop_id'])) {
            global $wpdb;
            $blacklisted = $wpdb->get_var($wpdb->prepare(
                "SELECT is_blacklisted FROM {$wpdb->prefix}ali_suppliers WHERE shop_id = %s",
                $data['shop_id']
            ));

            if ($blacklisted) {
                return new WP_Error(
                    'blacklisted_supplier',
                    __('This supplier is blacklisted.', 'ali-dropship')
                );
            }
        }

        // Determine product type
        $has_variations = !empty($data['variations']) && count($data['variations']) > 0;
        $product_type = $has_variations ? 'variable' : 'simple';

        // Create product
        if ($product_type === 'variable') {
            $product = new WC_Product_Variable();
        } else {
            $product = new WC_Product_Simple();
        }

        // Set basic data
        $title = $this->process_title($data['title'], $settings);
        $product->set_name($title);

        // Set description
        if (!empty($settings['import_description']) && !empty($data['description'])) {
            $description = $this->process_description($data['description'], $settings);
            $product->set_description($description);
        }

        // Set short description from specifications
        if (!empty($settings['import_specifications']) && !empty($data['specifications'])) {
            $short_desc = $this->format_specifications($data['specifications']);
            $product->set_short_description($short_desc);
        }

        // Set status
        $status = isset($settings['default_product_status']) ? $settings['default_product_status'] : 'draft';
        $product->set_status($status);

        // Generate SKU
        $sku = AliDropship_Core::generate_sku('ALI');
        $product->set_sku($sku);

        // Set category
        if (!empty($data['category_name'])) {
            $category_id = $this->get_or_create_category($data['category_name']);
            if ($category_id) {
                $product->set_category_ids(array($category_id));
            }
        }

        // Calculate and set price
        $original_price = isset($data['price']) ? (float) $data['price'] : 0;
        $calculated_price = $this->pricing->calculate_price($original_price, $data);

        if ($product_type === 'simple') {
            $product->set_regular_price($calculated_price);

            // Set compare at price if enabled
            if (!empty($settings['compare_at_price_markup'])) {
                $compare_price = $calculated_price * (1 + ($settings['compare_at_price_markup'] / 100));
                $product->set_regular_price($compare_price);
                $product->set_sale_price($calculated_price);
            }

            // Set stock
            if (isset($data['stock'])) {
                $product->set_manage_stock(true);
                $product->set_stock_quantity((int) $data['stock']);
                $product->set_stock_status($data['stock'] > 0 ? 'instock' : 'outofstock');
            }
        }

        // Save product first to get ID
        $product_id = $product->save();

        if (!$product_id) {
            return new WP_Error('create_failed', __('Failed to create product.', 'ali-dropship'));
        }

        // Import images
        if (!empty($settings['import_images'])) {
            $this->import_product_images($product_id, $data, $settings);
        }

        // Create variations if variable product
        if ($product_type === 'variable' && !empty($data['variations'])) {
            $this->create_variations($product_id, $data, $settings);
        }

        // Store mapping
        $this->store_product_mapping($product_id, $data);

        // Store supplier info
        $this->store_supplier_info($data);

        // Set custom meta
        update_post_meta($product_id, '_ali_product_id', $data['product_id']);
        update_post_meta($product_id, '_ali_original_price', $original_price);
        update_post_meta($product_id, '_ali_original_url', $data['url']);
        update_post_meta($product_id, '_ali_import_date', current_time('mysql'));

        // Log import
        AliDropship_Core::log(
            sprintf('Product imported: %s (ID: %d)', $title, $product_id),
            AliDropship_Core::LOG_INFO,
            array('ali_id' => $data['product_id'])
        );

        return $product_id;
    }

    /**
     * Process product title
     *
     * @param string $title Original title
     * @param array $settings Settings
     * @return string
     */
    private function process_title($title, $settings) {
        // Clean title
        $title = AliDropship_Core::clean_product_title($title);

        // Apply template
        if (!empty($settings['title_template']) && $settings['title_template'] !== '{title}') {
            $title = AliDropship_Core::apply_title_template($title);
        }

        return $title;
    }

    /**
     * Process description
     *
     * @param string $description Original description
     * @param array $settings Settings
     * @return string
     */
    private function process_description($description, $settings) {
        // Clean description
        $description = AliDropship_Core::clean_description($description);

        // Remove external images if configured
        if (!empty($settings['remove_external_images'])) {
            $description = preg_replace('/<img[^>]+>/i', '', $description);
        }

        return $description;
    }

    /**
     * Format specifications as HTML
     *
     * @param array $specifications Specifications
     * @return string
     */
    private function format_specifications($specifications) {
        if (empty($specifications)) {
            return '';
        }

        $html = '<table class="ali-specifications">';
        $html .= '<tbody>';

        foreach ($specifications as $spec) {
            if (!empty($spec['name']) && !empty($spec['value'])) {
                $html .= sprintf(
                    '<tr><th>%s</th><td>%s</td></tr>',
                    esc_html($spec['name']),
                    esc_html($spec['value'])
                );
            }
        }

        $html .= '</tbody></table>';

        return $html;
    }

    /**
     * Get or create product category
     *
     * @param string $category_name Category name
     * @return int|false Category ID or false
     */
    private function get_or_create_category($category_name) {
        // Check if exists
        $term = get_term_by('name', $category_name, 'product_cat');

        if ($term) {
            return $term->term_id;
        }

        // Create category
        $result = wp_insert_term($category_name, 'product_cat');

        if (is_wp_error($result)) {
            return false;
        }

        return $result['term_id'];
    }

    /**
     * Import product images
     *
     * @param int $product_id Product ID
     * @param array $data Product data
     * @param array $settings Settings
     */
    private function import_product_images($product_id, $data, $settings) {
        $images = array();

        // Add main image
        if (!empty($data['main_image'])) {
            $images[] = $data['main_image'];
        }

        // Add gallery images
        if (!empty($data['images'])) {
            $images = array_merge($images, $data['images']);
        }

        // Remove duplicates
        $images = array_unique($images);

        // Apply max images limit
        $max_images = isset($settings['max_images']) ? (int) $settings['max_images'] : 10;
        $images = array_slice($images, 0, $max_images);

        if (empty($images)) {
            return;
        }

        // Determine storage method
        $storage = isset($settings['image_storage']) ? $settings['image_storage'] : 'local';

        $attachment_ids = array();

        foreach ($images as $index => $image_url) {
            // Fix protocol
            if (strpos($image_url, '//') === 0) {
                $image_url = 'https:' . $image_url;
            }

            if ($storage === 'local') {
                // Download and store locally
                $attachment_id = $this->image_importer->import_image($image_url, $product_id);

                if ($attachment_id && !is_wp_error($attachment_id)) {
                    $attachment_ids[] = $attachment_id;
                }
            } else {
                // Store as external image (use plugin to handle external images)
                $attachment_ids[] = $image_url;
            }
        }

        if (empty($attachment_ids)) {
            return;
        }

        // Set featured image
        if ($storage === 'local') {
            set_post_thumbnail($product_id, $attachment_ids[0]);

            // Set gallery
            if (count($attachment_ids) > 1) {
                $gallery_ids = array_slice($attachment_ids, 1);
                $product = wc_get_product($product_id);
                $product->set_gallery_image_ids($gallery_ids);
                $product->save();
            }
        }
    }

    /**
     * Create product variations
     *
     * @param int $product_id Product ID
     * @param array $data Product data
     * @param array $settings Settings
     */
    private function create_variations($product_id, $data, $settings) {
        $product = wc_get_product($product_id);

        if (!$product || !$product->is_type('variable')) {
            return;
        }

        // Create attributes
        $attributes = array();

        foreach ($data['variations'] as $variation) {
            $attr_name = wc_sanitize_taxonomy_name($variation['name']);
            $attr_slug = 'pa_' . $attr_name;

            // Check if attribute exists
            $attribute_id = wc_attribute_taxonomy_id_by_name($attr_name);

            if (!$attribute_id) {
                // Create attribute taxonomy
                $attribute_id = wc_create_attribute(array(
                    'name' => $variation['name'],
                    'slug' => $attr_name,
                    'type' => 'select',
                    'order_by' => 'menu_order',
                    'has_archives' => false,
                ));

                // Register taxonomy
                register_taxonomy($attr_slug, 'product', array(
                    'hierarchical' => false,
                    'label' => $variation['name'],
                    'query_var' => true,
                    'rewrite' => array('slug' => $attr_name),
                ));
            }

            // Create terms for values
            $term_ids = array();
            $term_names = array();

            foreach ($variation['values'] as $value) {
                $term_name = $value['name'];
                $term = term_exists($term_name, $attr_slug);

                if (!$term) {
                    $term = wp_insert_term($term_name, $attr_slug);
                }

                if (!is_wp_error($term)) {
                    $term_id = is_array($term) ? $term['term_id'] : $term;
                    $term_ids[] = $term_id;
                    $term_names[] = $term_name;
                }
            }

            // Set product terms
            wp_set_object_terms($product_id, $term_ids, $attr_slug);

            // Create attribute object
            $attribute = new WC_Product_Attribute();
            $attribute->set_id($attribute_id);
            $attribute->set_name($attr_slug);
            $attribute->set_options($term_names);
            $attribute->set_position(count($attributes));
            $attribute->set_visible(true);
            $attribute->set_variation(true);

            $attributes[] = $attribute;
        }

        // Set product attributes
        $product->set_attributes($attributes);
        $product->save();

        // Create variation products
        if (!empty($data['sku_data'])) {
            $this->create_variation_products($product_id, $data, $settings);
        }
    }

    /**
     * Create variation products
     *
     * @param int $product_id Parent product ID
     * @param array $data Product data
     * @param array $settings Settings
     */
    private function create_variation_products($product_id, $data, $settings) {
        global $wpdb;

        foreach ($data['sku_data'] as $sku_item) {
            $variation = new WC_Product_Variation();
            $variation->set_parent_id($product_id);

            // Parse SKU attributes
            $attributes = $this->parse_sku_attributes($sku_item['sku_attr'], $data['variations']);

            if (!empty($attributes)) {
                $variation->set_attributes($attributes);
            }

            // Set price
            $original_price = isset($sku_item['price']) ? (float) $sku_item['price'] : (float) $data['price'];
            $calculated_price = $this->pricing->calculate_price($original_price, $data);

            $variation->set_regular_price($calculated_price);

            // Set compare at price
            if (!empty($settings['compare_at_price_markup'])) {
                $compare_price = $calculated_price * (1 + ($settings['compare_at_price_markup'] / 100));
                $variation->set_regular_price($compare_price);
                $variation->set_sale_price($calculated_price);
            }

            // Set stock
            if (isset($sku_item['stock'])) {
                $variation->set_manage_stock(true);
                $variation->set_stock_quantity((int) $sku_item['stock']);
                $variation->set_stock_status($sku_item['stock'] > 0 ? 'instock' : 'outofstock');
            }

            // Generate SKU
            $variation->set_sku(AliDropship_Core::generate_sku('ALI-V'));

            $variation_id = $variation->save();

            // Store variation mapping
            if ($variation_id) {
                $wpdb->insert(
                    $wpdb->prefix . 'ali_variation_map',
                    array(
                        'woo_variation_id' => $variation_id,
                        'woo_product_id' => $product_id,
                        'ali_sku_id' => $sku_item['sku_id'],
                        'ali_product_id' => $data['product_id'],
                        'ali_sku_attr' => $sku_item['sku_attr'],
                        'original_price' => $original_price,
                        'last_sync' => current_time('mysql'),
                    ),
                    array('%d', '%d', '%s', '%s', '%s', '%f', '%s')
                );

                // Store original price meta
                update_post_meta($variation_id, '_ali_original_price', $original_price);
                update_post_meta($variation_id, '_ali_sku_id', $sku_item['sku_id']);
            }
        }

        // Sync variable product
        WC_Product_Variable::sync($product_id);
    }

    /**
     * Parse SKU attributes
     *
     * @param string $sku_attr SKU attribute string
     * @param array $variations Variations data
     * @return array
     */
    private function parse_sku_attributes($sku_attr, $variations) {
        $attributes = array();

        // Parse format: "200000182:193;14:200004890"
        $parts = explode(';', $sku_attr);

        foreach ($parts as $part) {
            if (strpos($part, ':') === false) {
                continue;
            }

            list($prop_id, $value_id) = explode(':', $part);

            // Find matching variation and value
            foreach ($variations as $variation) {
                if (isset($variation['id']) && $variation['id'] == $prop_id) {
                    foreach ($variation['values'] as $value) {
                        if (isset($value['id']) && $value['id'] == $value_id) {
                            $attr_name = 'pa_' . wc_sanitize_taxonomy_name($variation['name']);
                            $attributes[$attr_name] = sanitize_title($value['name']);
                            break 2;
                        }
                    }
                }
            }
        }

        return $attributes;
    }

    /**
     * Store product mapping
     *
     * @param int $product_id WooCommerce product ID
     * @param array $data Product data
     */
    private function store_product_mapping($product_id, $data) {
        global $wpdb;

        $wpdb->insert(
            $wpdb->prefix . 'ali_product_map',
            array(
                'woo_product_id' => $product_id,
                'ali_product_id' => $data['product_id'],
                'ali_url' => $data['url'],
                'ali_shop_id' => isset($data['shop_id']) ? $data['shop_id'] : '',
                'ali_shop_name' => isset($data['shop_name']) ? $data['shop_name'] : '',
                'original_price' => isset($data['price']) ? (float) $data['price'] : 0,
                'original_currency' => isset($data['currency']) ? $data['currency'] : 'USD',
                'last_sync' => current_time('mysql'),
                'sync_status' => 'synced',
                'import_date' => current_time('mysql'),
                'product_data' => wp_json_encode($data),
            ),
            array('%d', '%s', '%s', '%s', '%s', '%f', '%s', '%s', '%s', '%s', '%s')
        );
    }

    /**
     * Store supplier info
     *
     * @param array $data Product data
     */
    private function store_supplier_info($data) {
        if (empty($data['shop_id'])) {
            return;
        }

        global $wpdb;

        // Check if supplier exists
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}ali_suppliers WHERE shop_id = %s",
            $data['shop_id']
        ));

        if ($exists) {
            return;
        }

        // Insert supplier
        $wpdb->insert(
            $wpdb->prefix . 'ali_suppliers',
            array(
                'shop_id' => $data['shop_id'],
                'shop_name' => isset($data['shop_name']) ? $data['shop_name'] : '',
                'shop_url' => isset($data['shop_url']) ? $data['shop_url'] : '',
                'rating' => isset($data['shop_rating']) ? (float) $data['shop_rating'] : null,
            ),
            array('%s', '%s', '%s', '%f')
        );
    }
}
