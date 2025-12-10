<?php
/**
 * AliExpress API Class
 *
 * @package AliDropship
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AliDropship_AliExpress_API
 * Handles communication with AliExpress API
 */
class AliDropship_AliExpress_API {

    /**
     * API base URL
     *
     * @var string
     */
    private $api_base = 'https://api-sg.aliexpress.com/sync';

    /**
     * App Key
     *
     * @var string
     */
    private $app_key;

    /**
     * App Secret
     *
     * @var string
     */
    private $app_secret;

    /**
     * Tracking ID
     *
     * @var string
     */
    private $tracking_id;

    /**
     * Access Token
     *
     * @var string
     */
    private $access_token;

    /**
     * Use scraper fallback
     *
     * @var bool
     */
    private $use_scraper = false;

    /**
     * Constructor
     */
    public function __construct() {
        $this->app_key = AliDropship_Core::get_setting('api_key', '');
        $this->app_secret = AliDropship_Core::get_setting('api_secret', '');
        $this->tracking_id = AliDropship_Core::get_setting('api_tracking_id', '');
        $this->access_token = AliDropship_Core::get_setting('api_access_token', '');

        // If no API credentials, use scraper
        if (empty($this->app_key) || empty($this->app_secret)) {
            $this->use_scraper = true;
        }
    }

    /**
     * Test API connection
     *
     * @return bool|WP_Error
     */
    public function test_connection() {
        if ($this->use_scraper) {
            // Test scraper by fetching a sample product
            $scraper = new AliDropship_Scraper();
            $result = $scraper->test_connection();
            return $result;
        }

        // Test official API
        $params = array(
            'method' => 'aliexpress.affiliate.category.get',
        );

        $response = $this->make_request($params);

        if (is_wp_error($response)) {
            return $response;
        }

        return true;
    }

    /**
     * Get product details
     *
     * @param string $url_or_id Product URL or ID
     * @return array|WP_Error
     */
    public function get_product_details($url_or_id) {
        // Extract product ID if URL provided
        $product_id = is_numeric($url_or_id) ? $url_or_id : AliDropship_Core::extract_product_id($url_or_id);

        if (!$product_id) {
            return new WP_Error('invalid_product', __('Could not extract product ID from URL.', 'ali-dropship'));
        }

        // Check cache
        $cache_key = 'ali_product_' . $product_id;
        $cached = get_transient($cache_key);

        if ($cached !== false) {
            return $cached;
        }

        // Use scraper if no API credentials
        if ($this->use_scraper) {
            $scraper = new AliDropship_Scraper();
            $product = $scraper->get_product($url_or_id);

            if (!is_wp_error($product)) {
                set_transient($cache_key, $product, 30 * MINUTE_IN_SECONDS);
            }

            return $product;
        }

        // Use official API
        $params = array(
            'method' => 'aliexpress.affiliate.productdetail.get',
            'product_ids' => $product_id,
            'fields' => 'product_id,product_title,product_main_image_url,product_small_image_urls,product_video_url,sale_price,original_price,discount,evaluate_rate,hot_product_commission_rate,second_level_category_id,second_level_category_name,first_level_category_id,first_level_category_name,shop_id,shop_url,target_app_sale_price,target_app_sale_price_currency,target_original_price,target_original_price_currency,target_sale_price,target_sale_price_currency,relevant_market_commission_rate,promo_code_info,lastest_volume',
            'tracking_id' => $this->tracking_id,
            'target_currency' => get_woocommerce_currency(),
            'target_language' => substr(get_locale(), 0, 2),
        );

        $response = $this->make_request($params);

        if (is_wp_error($response)) {
            // Fallback to scraper
            $scraper = new AliDropship_Scraper();
            $product = $scraper->get_product($url_or_id);

            if (!is_wp_error($product)) {
                set_transient($cache_key, $product, 30 * MINUTE_IN_SECONDS);
            }

            return $product;
        }

        // Parse response
        $product = $this->parse_product_response($response, $product_id);

        if (!is_wp_error($product)) {
            // Get additional details via scraper (description, variations, etc.)
            $scraper = new AliDropship_Scraper();
            $additional = $scraper->get_product_details_only($url_or_id);

            if (!is_wp_error($additional)) {
                $product = array_merge($product, $additional);
            }

            set_transient($cache_key, $product, 30 * MINUTE_IN_SECONDS);
        }

        return $product;
    }

    /**
     * Parse product response from API
     *
     * @param array $response API response
     * @param string $product_id Product ID
     * @return array|WP_Error
     */
    private function parse_product_response($response, $product_id) {
        if (!isset($response['aliexpress_affiliate_productdetail_get_response']['resp_result']['result']['products']['product'])) {
            return new WP_Error('no_product', __('Product not found.', 'ali-dropship'));
        }

        $data = $response['aliexpress_affiliate_productdetail_get_response']['resp_result']['result']['products']['product'][0];

        return array(
            'product_id' => $data['product_id'],
            'title' => $data['product_title'],
            'main_image' => $data['product_main_image_url'],
            'images' => isset($data['product_small_image_urls']['string']) ? $data['product_small_image_urls']['string'] : array(),
            'video_url' => isset($data['product_video_url']) ? $data['product_video_url'] : '',
            'price' => isset($data['target_sale_price']) ? (float) $data['target_sale_price'] : (float) $data['sale_price'],
            'original_price' => isset($data['target_original_price']) ? (float) $data['target_original_price'] : (float) $data['original_price'],
            'currency' => isset($data['target_sale_price_currency']) ? $data['target_sale_price_currency'] : 'USD',
            'discount' => isset($data['discount']) ? $data['discount'] : '',
            'rating' => isset($data['evaluate_rate']) ? (float) str_replace('%', '', $data['evaluate_rate']) / 20 : 0,
            'orders' => isset($data['lastest_volume']) ? (int) $data['lastest_volume'] : 0,
            'shop_id' => isset($data['shop_id']) ? $data['shop_id'] : '',
            'shop_url' => isset($data['shop_url']) ? $data['shop_url'] : '',
            'category_id' => isset($data['second_level_category_id']) ? $data['second_level_category_id'] : '',
            'category_name' => isset($data['second_level_category_name']) ? $data['second_level_category_name'] : '',
            'url' => 'https://www.aliexpress.com/item/' . $product_id . '.html',
        );
    }

    /**
     * Search products
     *
     * @param string $query Search query
     * @param int $page Page number
     * @param array $filters Search filters
     * @return array|WP_Error
     */
    public function search_products($query, $page = 1, $filters = array()) {
        if ($this->use_scraper) {
            $scraper = new AliDropship_Scraper();
            return $scraper->search_products($query, $page, $filters);
        }

        $params = array(
            'method' => 'aliexpress.affiliate.product.query',
            'keywords' => $query,
            'page_no' => $page,
            'page_size' => 20,
            'tracking_id' => $this->tracking_id,
            'target_currency' => get_woocommerce_currency(),
            'target_language' => substr(get_locale(), 0, 2),
            'sort' => isset($filters['sort']) ? $filters['sort'] : 'SALE_PRICE_ASC',
        );

        // Apply filters
        if (!empty($filters['min_price'])) {
            $params['min_sale_price'] = (float) $filters['min_price'];
        }
        if (!empty($filters['max_price'])) {
            $params['max_sale_price'] = (float) $filters['max_price'];
        }
        if (!empty($filters['category_id'])) {
            $params['category_ids'] = $filters['category_id'];
        }
        if (!empty($filters['ship_to_country'])) {
            $params['ship_to_country'] = $filters['ship_to_country'];
        }

        $response = $this->make_request($params);

        if (is_wp_error($response)) {
            // Fallback to scraper
            $scraper = new AliDropship_Scraper();
            return $scraper->search_products($query, $page, $filters);
        }

        return $this->parse_search_response($response);
    }

    /**
     * Parse search response
     *
     * @param array $response API response
     * @return array
     */
    private function parse_search_response($response) {
        if (!isset($response['aliexpress_affiliate_product_query_response']['resp_result']['result']['products']['product'])) {
            return array(
                'products' => array(),
                'total' => 0,
                'page' => 1,
            );
        }

        $data = $response['aliexpress_affiliate_product_query_response']['resp_result']['result'];
        $products = array();

        foreach ($data['products']['product'] as $item) {
            $products[] = array(
                'product_id' => $item['product_id'],
                'title' => $item['product_title'],
                'image' => $item['product_main_image_url'],
                'price' => isset($item['target_sale_price']) ? (float) $item['target_sale_price'] : (float) $item['sale_price'],
                'original_price' => isset($item['target_original_price']) ? (float) $item['target_original_price'] : (float) $item['original_price'],
                'currency' => isset($item['target_sale_price_currency']) ? $item['target_sale_price_currency'] : 'USD',
                'rating' => isset($item['evaluate_rate']) ? (float) str_replace('%', '', $item['evaluate_rate']) / 20 : 0,
                'orders' => isset($item['lastest_volume']) ? (int) $item['lastest_volume'] : 0,
                'url' => 'https://www.aliexpress.com/item/' . $item['product_id'] . '.html',
            );
        }

        return array(
            'products' => $products,
            'total' => isset($data['total_record_count']) ? (int) $data['total_record_count'] : count($products),
            'page' => isset($data['current_page_no']) ? (int) $data['current_page_no'] : 1,
        );
    }

    /**
     * Get product reviews
     *
     * @param string $product_id Product ID
     * @param int $page Page number
     * @return array|WP_Error
     */
    public function get_product_reviews($product_id, $page = 1) {
        // Reviews are only available via scraper
        $scraper = new AliDropship_Scraper();
        return $scraper->get_reviews($product_id, $page);
    }

    /**
     * Get product shipping info
     *
     * @param string $product_id Product ID
     * @param string $country Country code
     * @return array|WP_Error
     */
    public function get_shipping_info($product_id, $country = '') {
        if (empty($country)) {
            $country = WC()->countries->get_base_country();
        }

        $scraper = new AliDropship_Scraper();
        return $scraper->get_shipping_info($product_id, $country);
    }

    /**
     * Get categories
     *
     * @return array|WP_Error
     */
    public function get_categories() {
        $cache_key = 'ali_categories';
        $cached = get_transient($cache_key);

        if ($cached !== false) {
            return $cached;
        }

        if ($this->use_scraper) {
            return new WP_Error('no_api', __('Categories require API access.', 'ali-dropship'));
        }

        $params = array(
            'method' => 'aliexpress.affiliate.category.get',
        );

        $response = $this->make_request($params);

        if (is_wp_error($response)) {
            return $response;
        }

        if (!isset($response['aliexpress_affiliate_category_get_response']['resp_result']['result']['categories']['category'])) {
            return new WP_Error('no_categories', __('Could not retrieve categories.', 'ali-dropship'));
        }

        $categories = $response['aliexpress_affiliate_category_get_response']['resp_result']['result']['categories']['category'];

        set_transient($cache_key, $categories, 24 * HOUR_IN_SECONDS);

        return $categories;
    }

    /**
     * Generate affiliate link
     *
     * @param string $url Original URL
     * @return string|WP_Error
     */
    public function generate_affiliate_link($url) {
        if ($this->use_scraper || empty($this->tracking_id)) {
            return $url;
        }

        $params = array(
            'method' => 'aliexpress.affiliate.link.generate',
            'promotion_link_type' => 0,
            'source_values' => $url,
            'tracking_id' => $this->tracking_id,
        );

        $response = $this->make_request($params);

        if (is_wp_error($response)) {
            return $url;
        }

        if (isset($response['aliexpress_affiliate_link_generate_response']['resp_result']['result']['promotion_links']['promotion_link'][0]['promotion_link'])) {
            return $response['aliexpress_affiliate_link_generate_response']['resp_result']['result']['promotion_links']['promotion_link'][0]['promotion_link'];
        }

        return $url;
    }

    /**
     * Make API request
     *
     * @param array $params Request parameters
     * @return array|WP_Error
     */
    private function make_request($params) {
        // Add common parameters
        $params['app_key'] = $this->app_key;
        $params['timestamp'] = gmdate('Y-m-d H:i:s');
        $params['sign_method'] = 'sha256';
        $params['v'] = '2.0';

        // Generate signature
        $params['sign'] = $this->generate_signature($params);

        // Make request
        $url = $this->api_base;
        $response = wp_remote_post($url, array(
            'timeout' => 30,
            'body' => $params,
        ));

        if (is_wp_error($response)) {
            AliDropship_Core::log('API request failed: ' . $response->get_error_message(), AliDropship_Core::LOG_ERROR);
            return $response;
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return new WP_Error('json_error', __('Invalid API response.', 'ali-dropship'));
        }

        // Check for API errors
        if (isset($data['error_response'])) {
            return new WP_Error(
                'api_error',
                isset($data['error_response']['msg']) ? $data['error_response']['msg'] : __('API error occurred.', 'ali-dropship')
            );
        }

        return $data;
    }

    /**
     * Generate API signature
     *
     * @param array $params Request parameters
     * @return string
     */
    private function generate_signature($params) {
        ksort($params);

        $string = '';
        foreach ($params as $key => $value) {
            if ($key !== 'sign') {
                $string .= $key . $value;
            }
        }

        return strtoupper(hash_hmac('sha256', $string, $this->app_secret));
    }

    /**
     * Check if using scraper
     *
     * @return bool
     */
    public function is_using_scraper() {
        return $this->use_scraper;
    }

    /**
     * Get API status
     *
     * @return array
     */
    public function get_status() {
        return array(
            'has_credentials' => !empty($this->app_key) && !empty($this->app_secret),
            'has_tracking_id' => !empty($this->tracking_id),
            'using_scraper' => $this->use_scraper,
        );
    }
}
