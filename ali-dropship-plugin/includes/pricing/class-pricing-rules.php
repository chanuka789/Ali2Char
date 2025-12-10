<?php
/**
 * Pricing Rules Class
 *
 * @package AliDropship
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AliDropship_Pricing_Rules
 */
class AliDropship_Pricing_Rules {

    /**
     * Rules cache
     *
     * @var array
     */
    private $rules = null;

    /**
     * Constructor
     */
    public function __construct() {
        $this->load_rules();
    }

    /**
     * Load pricing rules
     */
    private function load_rules() {
        global $wpdb;

        $this->rules = $wpdb->get_results(
            "SELECT * FROM {$wpdb->prefix}ali_price_rules
            WHERE is_active = 1
            ORDER BY priority ASC, id ASC"
        );

        foreach ($this->rules as &$rule) {
            $rule->rule_value = json_decode($rule->rule_value, true);
            $rule->categories = json_decode($rule->categories, true);
        }
    }

    /**
     * Calculate price based on rules
     *
     * @param float $original_price Original price
     * @param array $product_data Product data (optional)
     * @return float Calculated price
     */
    public function calculate_price($original_price, $product_data = array()) {
        $price = (float) $original_price;

        // Find applicable rule
        $rule = $this->find_applicable_rule($price, $product_data);

        if ($rule) {
            $price = $this->apply_rule($price, $rule);
        } else {
            // Apply default markup from settings
            $price = $this->apply_default_markup($price);
        }

        // Apply rounding
        $price = $this->apply_rounding($price);

        return $price;
    }

    /**
     * Find applicable rule
     *
     * @param float $price Price
     * @param array $product_data Product data
     * @return object|null
     */
    private function find_applicable_rule($price, $product_data) {
        if (empty($this->rules)) {
            return null;
        }

        foreach ($this->rules as $rule) {
            // Check price range
            if (!empty($rule->min_price) && $price < $rule->min_price) {
                continue;
            }
            if (!empty($rule->max_price) && $price > $rule->max_price) {
                continue;
            }

            // Check category filter
            if (!empty($rule->categories) && !empty($product_data['category_id'])) {
                if (!in_array($product_data['category_id'], $rule->categories)) {
                    continue;
                }
            }

            // Rule matches
            return $rule;
        }

        return null;
    }

    /**
     * Apply pricing rule
     *
     * @param float $price Original price
     * @param object $rule Rule to apply
     * @return float
     */
    private function apply_rule($price, $rule) {
        switch ($rule->rule_type) {
            case 'fixed':
                // Add fixed amount
                $value = isset($rule->rule_value['value']) ? (float) $rule->rule_value['value'] : 0;
                return $price + $value;

            case 'percentage':
                // Add percentage markup
                $value = isset($rule->rule_value['value']) ? (float) $rule->rule_value['value'] : 0;
                return $price * (1 + ($value / 100));

            case 'multiplier':
                // Multiply by value
                $value = isset($rule->rule_value['value']) ? (float) $rule->rule_value['value'] : 1;
                return $price * $value;

            case 'tiered':
                // Apply tiered markup
                return $this->apply_tiered_markup($price, $rule->rule_value);

            case 'formula':
                // Apply custom formula
                return $this->apply_formula($price, $rule->rule_value);

            default:
                return $price;
        }
    }

    /**
     * Apply tiered markup
     *
     * @param float $price Original price
     * @param array $tiers Tier configuration
     * @return float
     */
    private function apply_tiered_markup($price, $tiers) {
        if (empty($tiers['tiers'])) {
            return $price;
        }

        // Sort tiers by min price
        usort($tiers['tiers'], function ($a, $b) {
            return ($a['min'] ?? 0) - ($b['min'] ?? 0);
        });

        // Find applicable tier
        $applicable_tier = null;

        foreach ($tiers['tiers'] as $tier) {
            $min = isset($tier['min']) ? (float) $tier['min'] : 0;
            $max = isset($tier['max']) ? (float) $tier['max'] : PHP_FLOAT_MAX;

            if ($price >= $min && $price <= $max) {
                $applicable_tier = $tier;
                break;
            }
        }

        if (!$applicable_tier) {
            return $price;
        }

        // Apply tier markup
        $type = isset($applicable_tier['type']) ? $applicable_tier['type'] : 'percentage';
        $value = isset($applicable_tier['value']) ? (float) $applicable_tier['value'] : 0;

        if ($type === 'fixed') {
            return $price + $value;
        } else {
            return $price * (1 + ($value / 100));
        }
    }

    /**
     * Apply formula-based pricing
     *
     * @param float $price Original price
     * @param array $config Formula configuration
     * @return float
     */
    private function apply_formula($price, $config) {
        if (empty($config['formula'])) {
            return $price;
        }

        // Simple formula support: {price} * X + Y
        $formula = $config['formula'];
        $formula = str_replace('{price}', $price, $formula);

        // Sanitize - only allow numbers, operators, parentheses, and decimal points
        $formula = preg_replace('/[^0-9\.\+\-\*\/\(\)\s]/', '', $formula);

        // Evaluate (simple evaluation, for complex formulas use proper math parser)
        try {
            // Using eval is generally not recommended, but this is sanitized input
            // In production, use a proper math expression parser
            $result = 0;
            eval('$result = ' . $formula . ';');
            return (float) $result;
        } catch (Exception $e) {
            return $price;
        }
    }

    /**
     * Apply default markup from settings
     *
     * @param float $price Original price
     * @return float
     */
    private function apply_default_markup($price) {
        $markup_type = AliDropship_Core::get_setting('default_markup_type', 'percentage');
        $markup_value = AliDropship_Core::get_setting('default_markup_value', 100);

        if ($markup_type === 'fixed') {
            return $price + (float) $markup_value;
        } else {
            return $price * (1 + ((float) $markup_value / 100));
        }
    }

    /**
     * Apply rounding
     *
     * @param float $price Price
     * @return float
     */
    private function apply_rounding($price) {
        $round_prices = AliDropship_Core::get_setting('round_prices', true);

        if (!$round_prices) {
            return round($price, 2);
        }

        $round_to = AliDropship_Core::get_setting('round_to', 0.99);

        // Round to nearest integer and add decimal
        $rounded = floor($price) + $round_to;

        // Ensure price didn't decrease
        if ($rounded < $price) {
            $rounded += 1;
        }

        return $rounded;
    }

    /**
     * Get all rules
     *
     * @return array
     */
    public function get_rules() {
        return $this->rules;
    }

    /**
     * Create rule
     *
     * @param array $data Rule data
     * @return int|false Rule ID or false
     */
    public function create_rule($data) {
        global $wpdb;

        $result = $wpdb->insert(
            $wpdb->prefix . 'ali_price_rules',
            array(
                'rule_name' => sanitize_text_field($data['rule_name']),
                'rule_type' => sanitize_text_field($data['rule_type']),
                'rule_value' => wp_json_encode($data['rule_value']),
                'categories' => isset($data['categories']) ? wp_json_encode($data['categories']) : null,
                'min_price' => isset($data['min_price']) ? floatval($data['min_price']) : null,
                'max_price' => isset($data['max_price']) ? floatval($data['max_price']) : null,
                'priority' => isset($data['priority']) ? intval($data['priority']) : 0,
                'is_active' => isset($data['is_active']) ? (int) $data['is_active'] : 1,
            )
        );

        if ($result) {
            $this->load_rules(); // Refresh cache
            return $wpdb->insert_id;
        }

        return false;
    }

    /**
     * Update rule
     *
     * @param int $id Rule ID
     * @param array $data Rule data
     * @return bool
     */
    public function update_rule($id, $data) {
        global $wpdb;

        $update_data = array();

        if (isset($data['rule_name'])) {
            $update_data['rule_name'] = sanitize_text_field($data['rule_name']);
        }
        if (isset($data['rule_type'])) {
            $update_data['rule_type'] = sanitize_text_field($data['rule_type']);
        }
        if (isset($data['rule_value'])) {
            $update_data['rule_value'] = wp_json_encode($data['rule_value']);
        }
        if (isset($data['categories'])) {
            $update_data['categories'] = wp_json_encode($data['categories']);
        }
        if (isset($data['min_price'])) {
            $update_data['min_price'] = floatval($data['min_price']);
        }
        if (isset($data['max_price'])) {
            $update_data['max_price'] = floatval($data['max_price']);
        }
        if (isset($data['priority'])) {
            $update_data['priority'] = intval($data['priority']);
        }
        if (isset($data['is_active'])) {
            $update_data['is_active'] = (int) $data['is_active'];
        }

        $result = $wpdb->update(
            $wpdb->prefix . 'ali_price_rules',
            $update_data,
            array('id' => $id)
        );

        if ($result !== false) {
            $this->load_rules(); // Refresh cache
            return true;
        }

        return false;
    }

    /**
     * Delete rule
     *
     * @param int $id Rule ID
     * @return bool
     */
    public function delete_rule($id) {
        global $wpdb;

        $result = $wpdb->delete(
            $wpdb->prefix . 'ali_price_rules',
            array('id' => $id)
        );

        if ($result) {
            $this->load_rules(); // Refresh cache
            return true;
        }

        return false;
    }

    /**
     * Preview pricing
     *
     * @param float $original_price Original price
     * @param array $product_data Product data
     * @return array
     */
    public function preview_pricing($original_price, $product_data = array()) {
        $calculated = $this->calculate_price($original_price, $product_data);
        $rule = $this->find_applicable_rule($original_price, $product_data);

        return array(
            'original_price' => $original_price,
            'calculated_price' => $calculated,
            'profit' => $calculated - $original_price,
            'profit_margin' => $original_price > 0 ? (($calculated - $original_price) / $original_price) * 100 : 0,
            'applied_rule' => $rule ? $rule->rule_name : __('Default Markup', 'ali-dropship'),
            'rule_type' => $rule ? $rule->rule_type : AliDropship_Core::get_setting('default_markup_type', 'percentage'),
        );
    }

    /**
     * Bulk apply pricing to products
     *
     * @param array $product_ids Product IDs
     * @return int Number of updated products
     */
    public function bulk_apply_pricing($product_ids) {
        global $wpdb;

        $updated = 0;

        foreach ($product_ids as $product_id) {
            $mapping = AliDropship_Core::get_mapped_product($product_id);

            if (!$mapping || !$mapping->original_price) {
                continue;
            }

            $product_data = array(
                'category_id' => '', // Could fetch from WC product
            );

            $new_price = $this->calculate_price($mapping->original_price, $product_data);

            $product = wc_get_product($product_id);
            if ($product) {
                // Check if compare at price should be applied
                $compare_markup = AliDropship_Core::get_setting('compare_at_price_markup');

                if ($compare_markup) {
                    $compare_price = $new_price * (1 + ($compare_markup / 100));
                    $product->set_regular_price($compare_price);
                    $product->set_sale_price($new_price);
                } else {
                    $product->set_regular_price($new_price);
                }

                $product->save();
                $updated++;
            }
        }

        return $updated;
    }
}
