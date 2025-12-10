<?php
/**
 * Profit Calculator Class
 *
 * @package AliDropship
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AliDropship_Profit_Calculator
 */
class AliDropship_Profit_Calculator {

    /**
     * Calculate profit for a product
     *
     * @param int $product_id Product ID
     * @return array
     */
    public function calculate_product_profit($product_id) {
        $product = wc_get_product($product_id);

        if (!$product) {
            return array(
                'error' => __('Product not found.', 'ali-dropship'),
            );
        }

        $mapping = AliDropship_Core::get_mapped_product($product_id);

        if (!$mapping) {
            return array(
                'error' => __('Product is not linked to AliExpress.', 'ali-dropship'),
            );
        }

        $sell_price = (float) $product->get_price();
        $cost = (float) $mapping->original_price;

        // Estimate shipping cost
        $shipping_cost = $this->estimate_shipping_cost($mapping);

        // Calculate fees
        $transaction_fee = $this->calculate_transaction_fee($sell_price);

        // Calculate profit
        $total_cost = $cost + $shipping_cost + $transaction_fee;
        $profit = $sell_price - $total_cost;
        $profit_margin = $sell_price > 0 ? ($profit / $sell_price) * 100 : 0;

        return array(
            'sell_price' => $sell_price,
            'product_cost' => $cost,
            'shipping_cost' => $shipping_cost,
            'transaction_fee' => $transaction_fee,
            'total_cost' => $total_cost,
            'profit' => $profit,
            'profit_margin' => round($profit_margin, 2),
            'currency' => get_woocommerce_currency(),
        );
    }

    /**
     * Calculate profit for an order
     *
     * @param int $order_id Order ID
     * @return array
     */
    public function calculate_order_profit($order_id) {
        $order = wc_get_order($order_id);

        if (!$order) {
            return array(
                'error' => __('Order not found.', 'ali-dropship'),
            );
        }

        $total_revenue = 0;
        $total_cost = 0;
        $total_shipping = 0;
        $items_profit = array();

        foreach ($order->get_items() as $item) {
            $product_id = $item->get_product_id();
            $quantity = $item->get_quantity();
            $line_total = $item->get_total();

            $mapping = AliDropship_Core::get_mapped_product($product_id);

            if ($mapping) {
                $product_cost = (float) $mapping->original_price * $quantity;
                $shipping_cost = $this->estimate_shipping_cost($mapping) * $quantity;

                $total_cost += $product_cost;
                $total_shipping += $shipping_cost;

                $items_profit[] = array(
                    'product_id' => $product_id,
                    'name' => $item->get_name(),
                    'quantity' => $quantity,
                    'revenue' => $line_total,
                    'cost' => $product_cost,
                    'shipping' => $shipping_cost,
                    'profit' => $line_total - $product_cost - $shipping_cost,
                );
            }

            $total_revenue += $line_total;
        }

        // Transaction fee on total
        $transaction_fee = $this->calculate_transaction_fee($order->get_total());

        $total_profit = $total_revenue - $total_cost - $total_shipping - $transaction_fee;
        $profit_margin = $total_revenue > 0 ? ($total_profit / $total_revenue) * 100 : 0;

        return array(
            'order_id' => $order_id,
            'total_revenue' => $total_revenue,
            'total_cost' => $total_cost,
            'total_shipping' => $total_shipping,
            'transaction_fee' => $transaction_fee,
            'total_profit' => $total_profit,
            'profit_margin' => round($profit_margin, 2),
            'items' => $items_profit,
            'currency' => $order->get_currency(),
        );
    }

    /**
     * Calculate total profit for a period
     *
     * @param string $start_date Start date (Y-m-d)
     * @param string $end_date End date (Y-m-d)
     * @return array
     */
    public function calculate_period_profit($start_date, $end_date) {
        $orders = wc_get_orders(array(
            'date_created' => $start_date . '...' . $end_date,
            'status' => array('completed', 'processing'),
            'limit' => -1,
        ));

        $total_revenue = 0;
        $total_cost = 0;
        $total_shipping = 0;
        $total_fees = 0;
        $order_count = 0;

        foreach ($orders as $order) {
            $profit_data = $this->calculate_order_profit($order->get_id());

            if (!isset($profit_data['error'])) {
                $total_revenue += $profit_data['total_revenue'];
                $total_cost += $profit_data['total_cost'];
                $total_shipping += $profit_data['total_shipping'];
                $total_fees += $profit_data['transaction_fee'];
                $order_count++;
            }
        }

        $total_profit = $total_revenue - $total_cost - $total_shipping - $total_fees;
        $profit_margin = $total_revenue > 0 ? ($total_profit / $total_revenue) * 100 : 0;

        return array(
            'period' => array(
                'start' => $start_date,
                'end' => $end_date,
            ),
            'order_count' => $order_count,
            'total_revenue' => $total_revenue,
            'total_cost' => $total_cost,
            'total_shipping' => $total_shipping,
            'total_fees' => $total_fees,
            'total_profit' => $total_profit,
            'profit_margin' => round($profit_margin, 2),
            'average_order_value' => $order_count > 0 ? $total_revenue / $order_count : 0,
            'average_profit_per_order' => $order_count > 0 ? $total_profit / $order_count : 0,
            'currency' => get_woocommerce_currency(),
        );
    }

    /**
     * Get top profitable products
     *
     * @param int $limit Number of products
     * @param string $period Period (7days, 30days, all)
     * @return array
     */
    public function get_top_profitable_products($limit = 10, $period = '30days') {
        global $wpdb;

        // Get date range
        switch ($period) {
            case '7days':
                $date_from = date('Y-m-d', strtotime('-7 days'));
                break;
            case '30days':
                $date_from = date('Y-m-d', strtotime('-30 days'));
                break;
            default:
                $date_from = '2000-01-01';
        }

        // Get orders
        $orders = wc_get_orders(array(
            'date_created' => '>' . $date_from,
            'status' => array('completed', 'processing'),
            'limit' => -1,
        ));

        $product_profits = array();

        foreach ($orders as $order) {
            foreach ($order->get_items() as $item) {
                $product_id = $item->get_product_id();

                if (!isset($product_profits[$product_id])) {
                    $product_profits[$product_id] = array(
                        'product_id' => $product_id,
                        'name' => $item->get_name(),
                        'total_revenue' => 0,
                        'total_cost' => 0,
                        'total_profit' => 0,
                        'units_sold' => 0,
                    );
                }

                $mapping = AliDropship_Core::get_mapped_product($product_id);
                $cost = $mapping ? (float) $mapping->original_price : 0;

                $quantity = $item->get_quantity();
                $revenue = $item->get_total();
                $profit = $revenue - ($cost * $quantity);

                $product_profits[$product_id]['total_revenue'] += $revenue;
                $product_profits[$product_id]['total_cost'] += $cost * $quantity;
                $product_profits[$product_id]['total_profit'] += $profit;
                $product_profits[$product_id]['units_sold'] += $quantity;
            }
        }

        // Sort by profit
        usort($product_profits, function ($a, $b) {
            return $b['total_profit'] - $a['total_profit'];
        });

        // Limit results
        return array_slice($product_profits, 0, $limit);
    }

    /**
     * Estimate shipping cost
     *
     * @param object $mapping Product mapping
     * @return float
     */
    private function estimate_shipping_cost($mapping) {
        // This would ideally fetch actual shipping costs
        // For now, use a default estimate
        $default_shipping = AliDropship_Core::get_setting('default_shipping_cost', 0);

        if ($default_shipping) {
            return (float) $default_shipping;
        }

        // Estimate based on product price (rough approximation)
        $price = (float) $mapping->original_price;

        if ($price < 5) {
            return 1.5;
        } elseif ($price < 20) {
            return 3;
        } elseif ($price < 50) {
            return 5;
        } else {
            return 0; // Free shipping for expensive items
        }
    }

    /**
     * Calculate transaction fee
     *
     * @param float $amount Transaction amount
     * @return float
     */
    private function calculate_transaction_fee($amount) {
        // Default PayPal/Stripe fees: 2.9% + $0.30
        $percentage_fee = AliDropship_Core::get_setting('transaction_fee_percent', 2.9);
        $fixed_fee = AliDropship_Core::get_setting('transaction_fee_fixed', 0.30);

        return ($amount * ($percentage_fee / 100)) + $fixed_fee;
    }

    /**
     * Get profit summary
     *
     * @return array
     */
    public function get_profit_summary() {
        // Today
        $today = $this->calculate_period_profit(
            date('Y-m-d'),
            date('Y-m-d')
        );

        // This week
        $this_week = $this->calculate_period_profit(
            date('Y-m-d', strtotime('monday this week')),
            date('Y-m-d')
        );

        // This month
        $this_month = $this->calculate_period_profit(
            date('Y-m-01'),
            date('Y-m-d')
        );

        // All time
        $all_time = $this->calculate_period_profit(
            '2000-01-01',
            date('Y-m-d')
        );

        return array(
            'today' => $today,
            'this_week' => $this_week,
            'this_month' => $this_month,
            'all_time' => $all_time,
        );
    }
}
