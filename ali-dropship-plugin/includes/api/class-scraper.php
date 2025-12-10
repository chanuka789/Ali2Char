<?php
/**
 * AliExpress Scraper Class
 * Fallback when API is not available
 *
 * @package AliDropship
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AliDropship_Scraper
 */
class AliDropship_Scraper {

    /**
     * User agents for requests
     *
     * @var array
     */
    private $user_agents = array(
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:121.0) Gecko/20100101 Firefox/121.0',
    );

    /**
     * Rate limiting
     *
     * @var int
     */
    private $request_delay = 2;

    /**
     * Constructor
     */
    public function __construct() {
        $rate_limit = AliDropship_Core::get_setting('rate_limit', 10);
        $this->request_delay = max(1, 60 / $rate_limit);
    }

    /**
     * Test connection
     *
     * @return bool|WP_Error
     */
    public function test_connection() {
        $response = $this->fetch_page('https://www.aliexpress.com/');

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
    public function get_product($url_or_id) {
        $product_id = is_numeric($url_or_id) ? $url_or_id : AliDropship_Core::extract_product_id($url_or_id);

        if (!$product_id) {
            return new WP_Error('invalid_url', __('Could not extract product ID.', 'ali-dropship'));
        }

        $url = 'https://www.aliexpress.com/item/' . $product_id . '.html';
        $html = $this->fetch_page($url);

        if (is_wp_error($html)) {
            return $html;
        }

        return $this->parse_product_page($html, $product_id, $url);
    }

    /**
     * Get only additional product details
     *
     * @param string $url_or_id Product URL or ID
     * @return array|WP_Error
     */
    public function get_product_details_only($url_or_id) {
        $product = $this->get_product($url_or_id);

        if (is_wp_error($product)) {
            return $product;
        }

        // Return only additional details not in API
        return array(
            'description' => isset($product['description']) ? $product['description'] : '',
            'specifications' => isset($product['specifications']) ? $product['specifications'] : array(),
            'variations' => isset($product['variations']) ? $product['variations'] : array(),
            'sku_data' => isset($product['sku_data']) ? $product['sku_data'] : array(),
            'shipping' => isset($product['shipping']) ? $product['shipping'] : array(),
        );
    }

    /**
     * Parse product page
     *
     * @param string $html Page HTML
     * @param string $product_id Product ID
     * @param string $url Product URL
     * @return array|WP_Error
     */
    private function parse_product_page($html, $product_id, $url) {
        // Try to extract JSON data from page
        $data = $this->extract_product_json($html);

        if (is_wp_error($data)) {
            // Fallback to HTML parsing
            return $this->parse_product_html($html, $product_id, $url);
        }

        return $data;
    }

    /**
     * Extract product JSON from page
     *
     * @param string $html Page HTML
     * @return array|WP_Error
     */
    private function extract_product_json($html) {
        // Look for window.runParams or similar data
        $patterns = array(
            '/window\.runParams\s*=\s*({.+?});/s',
            '/data:\s*({.+?}),\s*csrfToken/s',
            '/"pageModule":\s*({.+?})}\s*</s',
            '/window\.__INIT_DATA__\s*=\s*({.+?});/s',
        );

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $html, $matches)) {
                $json = $matches[1];
                $data = json_decode($json, true);

                if ($data && isset($data['data'])) {
                    return $this->normalize_product_data($data['data']);
                }

                if ($data && isset($data['pageModule'])) {
                    return $this->normalize_product_data($data);
                }
            }
        }

        // Try to find JSON-LD structured data
        if (preg_match('/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.+?)<\/script>/s', $html, $matches)) {
            $data = json_decode($matches[1], true);
            if ($data && isset($data['@type']) && $data['@type'] === 'Product') {
                return $this->normalize_jsonld_data($data);
            }
        }

        return new WP_Error('no_json', __('Could not extract product data.', 'ali-dropship'));
    }

    /**
     * Normalize product data from various formats
     *
     * @param array $data Raw data
     * @return array
     */
    private function normalize_product_data($data) {
        $product = array(
            'product_id' => '',
            'title' => '',
            'description' => '',
            'main_image' => '',
            'images' => array(),
            'video_url' => '',
            'price' => 0,
            'original_price' => 0,
            'currency' => 'USD',
            'discount' => '',
            'rating' => 0,
            'review_count' => 0,
            'orders' => 0,
            'stock' => 0,
            'shop_id' => '',
            'shop_name' => '',
            'shop_url' => '',
            'category_name' => '',
            'specifications' => array(),
            'variations' => array(),
            'sku_data' => array(),
            'shipping' => array(),
            'url' => '',
        );

        // Extract from pageModule format
        if (isset($data['pageModule'])) {
            $pm = $data['pageModule'];

            if (isset($pm['title'])) {
                $product['title'] = $pm['title'];
            }

            if (isset($pm['description'])) {
                $product['description'] = $pm['description'];
            }
        }

        // Extract from actionModule (pricing)
        if (isset($data['actionModule'])) {
            $am = $data['actionModule'];

            if (isset($am['totalStock'])) {
                $product['stock'] = (int) $am['totalStock'];
            }
        }

        // Extract from priceModule
        if (isset($data['priceModule'])) {
            $pm = $data['priceModule'];

            if (isset($pm['minAmount']['value'])) {
                $product['price'] = (float) $pm['minAmount']['value'];
            }
            if (isset($pm['minActivityAmount']['value'])) {
                $product['price'] = (float) $pm['minActivityAmount']['value'];
            }
            if (isset($pm['maxAmount']['value'])) {
                $product['original_price'] = (float) $pm['maxAmount']['value'];
            }
        }

        // Extract from imageModule
        if (isset($data['imageModule'])) {
            $im = $data['imageModule'];

            if (isset($im['imagePathList'])) {
                $product['images'] = $im['imagePathList'];
                if (!empty($product['images'])) {
                    $product['main_image'] = $product['images'][0];
                }
            }

            if (isset($im['videoUrl'])) {
                $product['video_url'] = $im['videoUrl'];
            }
        }

        // Extract from titleModule
        if (isset($data['titleModule'])) {
            $tm = $data['titleModule'];

            if (isset($tm['subject'])) {
                $product['title'] = $tm['subject'];
            }

            if (isset($tm['feedbackRating']['averageStar'])) {
                $product['rating'] = (float) $tm['feedbackRating']['averageStar'];
            }

            if (isset($tm['feedbackRating']['totalValidNum'])) {
                $product['review_count'] = (int) $tm['feedbackRating']['totalValidNum'];
            }

            if (isset($tm['tradeCount'])) {
                $product['orders'] = (int) preg_replace('/[^0-9]/', '', $tm['tradeCount']);
            }
        }

        // Extract from storeModule
        if (isset($data['storeModule'])) {
            $sm = $data['storeModule'];

            if (isset($sm['storeNum'])) {
                $product['shop_id'] = $sm['storeNum'];
            }

            if (isset($sm['storeName'])) {
                $product['shop_name'] = $sm['storeName'];
            }

            if (isset($sm['storeURL'])) {
                $product['shop_url'] = $sm['storeURL'];
            }
        }

        // Extract from skuModule
        if (isset($data['skuModule'])) {
            $skm = $data['skuModule'];

            if (isset($skm['productSKUPropertyList'])) {
                foreach ($skm['productSKUPropertyList'] as $prop) {
                    $variation = array(
                        'name' => isset($prop['skuPropertyName']) ? $prop['skuPropertyName'] : '',
                        'id' => isset($prop['skuPropertyId']) ? $prop['skuPropertyId'] : '',
                        'values' => array(),
                    );

                    if (isset($prop['skuPropertyValues'])) {
                        foreach ($prop['skuPropertyValues'] as $val) {
                            $variation['values'][] = array(
                                'id' => isset($val['propertyValueId']) ? $val['propertyValueId'] : '',
                                'name' => isset($val['propertyValueDisplayName']) ? $val['propertyValueDisplayName'] : '',
                                'image' => isset($val['skuPropertyImagePath']) ? $val['skuPropertyImagePath'] : '',
                            );
                        }
                    }

                    $product['variations'][] = $variation;
                }
            }

            if (isset($skm['skuPriceList'])) {
                foreach ($skm['skuPriceList'] as $sku) {
                    $product['sku_data'][] = array(
                        'sku_id' => isset($sku['skuId']) ? $sku['skuId'] : '',
                        'sku_attr' => isset($sku['skuAttr']) ? $sku['skuAttr'] : '',
                        'price' => isset($sku['skuVal']['skuActivityAmount']['value']) ? (float) $sku['skuVal']['skuActivityAmount']['value'] : (isset($sku['skuVal']['skuAmount']['value']) ? (float) $sku['skuVal']['skuAmount']['value'] : 0),
                        'stock' => isset($sku['skuVal']['availQuantity']) ? (int) $sku['skuVal']['availQuantity'] : 0,
                    );
                }
            }
        }

        // Extract from specsModule
        if (isset($data['specsModule']['props'])) {
            foreach ($data['specsModule']['props'] as $spec) {
                $product['specifications'][] = array(
                    'name' => isset($spec['attrName']) ? $spec['attrName'] : '',
                    'value' => isset($spec['attrValue']) ? $spec['attrValue'] : '',
                );
            }
        }

        // Extract from descriptionModule
        if (isset($data['descriptionModule']['descriptionUrl'])) {
            $desc_html = $this->fetch_page($data['descriptionModule']['descriptionUrl']);
            if (!is_wp_error($desc_html)) {
                $product['description'] = $desc_html;
            }
        }

        // Extract product ID
        if (isset($data['actionModule']['productId'])) {
            $product['product_id'] = $data['actionModule']['productId'];
        }

        return $product;
    }

    /**
     * Normalize JSON-LD data
     *
     * @param array $data JSON-LD data
     * @return array
     */
    private function normalize_jsonld_data($data) {
        $product = array(
            'product_id' => '',
            'title' => isset($data['name']) ? $data['name'] : '',
            'description' => isset($data['description']) ? $data['description'] : '',
            'main_image' => isset($data['image']) ? (is_array($data['image']) ? $data['image'][0] : $data['image']) : '',
            'images' => isset($data['image']) ? (is_array($data['image']) ? $data['image'] : array($data['image'])) : array(),
            'video_url' => '',
            'price' => 0,
            'original_price' => 0,
            'currency' => 'USD',
            'discount' => '',
            'rating' => 0,
            'review_count' => 0,
            'orders' => 0,
            'stock' => 0,
            'shop_id' => '',
            'shop_name' => '',
            'shop_url' => '',
            'category_name' => '',
            'specifications' => array(),
            'variations' => array(),
            'sku_data' => array(),
            'shipping' => array(),
            'url' => isset($data['url']) ? $data['url'] : '',
        );

        // Extract price
        if (isset($data['offers'])) {
            $offers = is_array($data['offers']) && isset($data['offers'][0]) ? $data['offers'][0] : $data['offers'];

            if (isset($offers['price'])) {
                $product['price'] = (float) $offers['price'];
            }
            if (isset($offers['priceCurrency'])) {
                $product['currency'] = $offers['priceCurrency'];
            }
        }

        // Extract rating
        if (isset($data['aggregateRating'])) {
            if (isset($data['aggregateRating']['ratingValue'])) {
                $product['rating'] = (float) $data['aggregateRating']['ratingValue'];
            }
            if (isset($data['aggregateRating']['reviewCount'])) {
                $product['review_count'] = (int) $data['aggregateRating']['reviewCount'];
            }
        }

        // Extract SKU/ID
        if (isset($data['sku'])) {
            $product['product_id'] = $data['sku'];
        }

        return $product;
    }

    /**
     * Parse product from HTML (fallback)
     *
     * @param string $html Page HTML
     * @param string $product_id Product ID
     * @param string $url Product URL
     * @return array
     */
    private function parse_product_html($html, $product_id, $url) {
        $product = array(
            'product_id' => $product_id,
            'title' => '',
            'description' => '',
            'main_image' => '',
            'images' => array(),
            'video_url' => '',
            'price' => 0,
            'original_price' => 0,
            'currency' => 'USD',
            'discount' => '',
            'rating' => 0,
            'review_count' => 0,
            'orders' => 0,
            'stock' => 0,
            'shop_id' => '',
            'shop_name' => '',
            'shop_url' => '',
            'category_name' => '',
            'specifications' => array(),
            'variations' => array(),
            'sku_data' => array(),
            'shipping' => array(),
            'url' => $url,
        );

        // Extract title
        if (preg_match('/<h1[^>]*class="[^"]*product-title[^"]*"[^>]*>([^<]+)<\/h1>/i', $html, $matches)) {
            $product['title'] = trim($matches[1]);
        } elseif (preg_match('/<title>([^<]+)<\/title>/i', $html, $matches)) {
            $product['title'] = trim(preg_replace('/\s*-\s*AliExpress.*$/i', '', $matches[1]));
        }

        // Extract price
        if (preg_match('/US\s*\$\s*([\d.]+)/i', $html, $matches)) {
            $product['price'] = (float) $matches[1];
        }

        // Extract images
        if (preg_match_all('/https:\/\/[^"\']+\.alicdn\.com\/[^"\']+\.(?:jpg|jpeg|png|webp)/i', $html, $matches)) {
            $product['images'] = array_unique($matches[0]);
            if (!empty($product['images'])) {
                $product['main_image'] = $product['images'][0];
            }
        }

        // Extract rating
        if (preg_match('/(\d+\.?\d*)\s*(?:out of 5|stars?)/i', $html, $matches)) {
            $product['rating'] = (float) $matches[1];
        }

        // Extract orders
        if (preg_match('/([\d,]+)\s*(?:orders?|sold)/i', $html, $matches)) {
            $product['orders'] = (int) str_replace(',', '', $matches[1]);
        }

        return $product;
    }

    /**
     * Search products
     *
     * @param string $query Search query
     * @param int $page Page number
     * @param array $filters Filters
     * @return array|WP_Error
     */
    public function search_products($query, $page = 1, $filters = array()) {
        $url = 'https://www.aliexpress.com/wholesale?' . http_build_query(array(
            'SearchText' => $query,
            'page' => $page,
            'SortType' => isset($filters['sort']) ? $filters['sort'] : 'default',
        ));

        $html = $this->fetch_page($url);

        if (is_wp_error($html)) {
            return $html;
        }

        return $this->parse_search_results($html);
    }

    /**
     * Parse search results
     *
     * @param string $html Page HTML
     * @return array
     */
    private function parse_search_results($html) {
        $products = array();

        // Try to extract JSON data
        if (preg_match('/window\._dida_config_\s*=\s*({.+?});\s*<\/script>/s', $html, $matches)) {
            $data = json_decode($matches[1], true);

            if ($data && isset($data['data']['data']['items'])) {
                foreach ($data['data']['data']['items'] as $item) {
                    $products[] = array(
                        'product_id' => isset($item['productId']) ? $item['productId'] : '',
                        'title' => isset($item['title']['seoTitle']) ? $item['title']['seoTitle'] : '',
                        'image' => isset($item['image']['imgUrl']) ? 'https:' . $item['image']['imgUrl'] : '',
                        'price' => isset($item['prices']['salePrice']['minPrice']) ? (float) $item['prices']['salePrice']['minPrice'] : 0,
                        'original_price' => isset($item['prices']['originalPrice']['minPrice']) ? (float) $item['prices']['originalPrice']['minPrice'] : 0,
                        'currency' => 'USD',
                        'rating' => isset($item['evaluation']['starRating']) ? (float) $item['evaluation']['starRating'] : 0,
                        'orders' => isset($item['trade']['tradeDesc']) ? (int) preg_replace('/[^0-9]/', '', $item['trade']['tradeDesc']) : 0,
                        'url' => 'https://www.aliexpress.com/item/' . (isset($item['productId']) ? $item['productId'] : '') . '.html',
                    );
                }
            }
        }

        // Fallback to HTML parsing
        if (empty($products)) {
            preg_match_all('/<a[^>]+href="[^"]*\/item\/(\d+)\.html[^"]*"[^>]*>.*?<\/a>/s', $html, $matches);

            // Simple extraction
            foreach ($matches[1] as $product_id) {
                $products[] = array(
                    'product_id' => $product_id,
                    'url' => 'https://www.aliexpress.com/item/' . $product_id . '.html',
                );
            }
        }

        return array(
            'products' => $products,
            'total' => count($products),
            'page' => 1,
        );
    }

    /**
     * Get product reviews
     *
     * @param string $product_id Product ID
     * @param int $page Page number
     * @return array|WP_Error
     */
    public function get_reviews($product_id, $page = 1) {
        $url = 'https://feedback.aliexpress.com/display/productEvaluation.htm?' . http_build_query(array(
            'productId' => $product_id,
            'page' => $page,
            'withPictures' => 'false',
            'withAdditionalFeedback' => 'false',
        ));

        $html = $this->fetch_page($url);

        if (is_wp_error($html)) {
            return $html;
        }

        return $this->parse_reviews($html);
    }

    /**
     * Parse reviews HTML
     *
     * @param string $html HTML content
     * @return array
     */
    private function parse_reviews($html) {
        $reviews = array();

        // Try JSON extraction first
        if (preg_match('/var\s+data\s*=\s*({.+?});/s', $html, $matches)) {
            $data = json_decode($matches[1], true);

            if ($data && isset($data['data']['evaViewList'])) {
                foreach ($data['data']['evaViewList'] as $review) {
                    $reviews[] = array(
                        'id' => isset($review['evaluationId']) ? $review['evaluationId'] : '',
                        'rating' => isset($review['buyerEval']) ? (int) $review['buyerEval'] : 5,
                        'content' => isset($review['buyerFeedback']) ? $review['buyerFeedback'] : '',
                        'date' => isset($review['evalDate']) ? $review['evalDate'] : '',
                        'reviewer' => isset($review['buyerName']) ? $review['buyerName'] : '',
                        'country' => isset($review['buyerCountry']) ? $review['buyerCountry'] : '',
                        'images' => isset($review['images']) ? $review['images'] : array(),
                    );
                }
            }
        }

        return array(
            'reviews' => $reviews,
            'total' => count($reviews),
            'page' => 1,
        );
    }

    /**
     * Get shipping info
     *
     * @param string $product_id Product ID
     * @param string $country Country code
     * @return array|WP_Error
     */
    public function get_shipping_info($product_id, $country) {
        // Shipping info requires authenticated API access
        // Return empty for now
        return array(
            'methods' => array(),
            'country' => $country,
        );
    }

    /**
     * Fetch page content
     *
     * @param string $url URL to fetch
     * @return string|WP_Error
     */
    private function fetch_page($url) {
        // Rate limiting
        $last_request = get_transient('ali_last_request');
        if ($last_request) {
            $elapsed = time() - $last_request;
            if ($elapsed < $this->request_delay) {
                sleep($this->request_delay - $elapsed);
            }
        }

        // Make request
        $response = wp_remote_get($url, array(
            'timeout' => 30,
            'headers' => array(
                'User-Agent' => $this->user_agents[array_rand($this->user_agents)],
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/webp,*/*;q=0.8',
                'Accept-Language' => 'en-US,en;q=0.5',
                'Accept-Encoding' => 'gzip, deflate',
                'Connection' => 'keep-alive',
                'Upgrade-Insecure-Requests' => '1',
            ),
        ));

        set_transient('ali_last_request', time(), 60);

        if (is_wp_error($response)) {
            AliDropship_Core::log('Scraper request failed: ' . $response->get_error_message(), AliDropship_Core::LOG_ERROR);
            return $response;
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            return new WP_Error('http_error', sprintf(__('HTTP error: %d', 'ali-dropship'), $code));
        }

        return wp_remote_retrieve_body($response);
    }
}
