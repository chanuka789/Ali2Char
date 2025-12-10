<?php
/**
 * Tracking Manager Class
 *
 * @package AliDropship
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AliDropship_Tracking_Manager
 */
class AliDropship_Tracking_Manager {

    /**
     * Tracking carriers
     *
     * @var array
     */
    private $carriers = array(
        'cainiao' => array(
            'name' => 'Cainiao',
            'url' => 'https://global.cainiao.com/detail.htm?mailNoList=%s',
        ),
        '17track' => array(
            'name' => '17TRACK',
            'url' => 'https://t.17track.net/en#nums=%s',
        ),
        'yanwen' => array(
            'name' => 'Yanwen',
            'url' => 'http://track.yw56.com.cn/en-US?Query=%s',
        ),
        'china_post' => array(
            'name' => 'China Post',
            'url' => 'http://www.ems.com.cn/english/mailtracking/e_mailtracking.html?mailNum=%s',
        ),
        'singapore_post' => array(
            'name' => 'Singapore Post',
            'url' => 'https://www.singpost.com/track-items?trackingId=%s',
        ),
        'dhl_ecommerce' => array(
            'name' => 'DHL eCommerce',
            'url' => 'https://www.dhl.com/en/express/tracking.html?AWB=%s',
        ),
        'usps' => array(
            'name' => 'USPS',
            'url' => 'https://tools.usps.com/go/TrackConfirmAction?tLabels=%s',
        ),
        'ups' => array(
            'name' => 'UPS',
            'url' => 'https://www.ups.com/track?tracknum=%s',
        ),
        'fedex' => array(
            'name' => 'FedEx',
            'url' => 'https://www.fedex.com/fedextrack/?trknbr=%s',
        ),
        'other' => array(
            'name' => 'Other',
            'url' => '',
        ),
    );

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
        add_action('ali_dropship_update_tracking', array($this, 'update_tracking'));

        // WooCommerce order tracking
        add_action('woocommerce_order_details_after_order_table', array($this, 'display_tracking_info'));
        add_action('woocommerce_email_order_meta', array($this, 'add_tracking_to_email'), 10, 3);
    }

    /**
     * Update tracking for order
     *
     * @param int $order_id Order ID
     * @param string $tracking_number Tracking number
     * @param string $carrier Carrier code
     * @param string $tracking_url Custom tracking URL (optional)
     * @return bool|WP_Error
     */
    public function update_order_tracking($order_id, $tracking_number, $carrier = 'cainiao', $tracking_url = '') {
        global $wpdb;

        $order = wc_get_order($order_id);

        if (!$order) {
            return new WP_Error('invalid_order', __('Order not found.', 'ali-dropship'));
        }

        // Sanitize
        $tracking_number = sanitize_text_field($tracking_number);
        $carrier = sanitize_text_field($carrier);

        // Generate tracking URL
        if (empty($tracking_url) && isset($this->carriers[$carrier])) {
            $tracking_url = sprintf($this->carriers[$carrier]['url'], $tracking_number);
        }

        // Update or insert tracking record
        $table = $wpdb->prefix . 'ali_orders';

        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table WHERE woo_order_id = %d",
            $order_id
        ));

        $data = array(
            'tracking_number' => $tracking_number,
            'tracking_url' => $tracking_url,
            'shipping_carrier' => $carrier,
            'fulfillment_status' => 'shipped',
            'shipped_date' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        );

        if ($exists) {
            $wpdb->update($table, $data, array('woo_order_id' => $order_id));
        } else {
            $data['woo_order_id'] = $order_id;
            $data['created_at'] = current_time('mysql');
            $wpdb->insert($table, $data);
        }

        // Update WooCommerce order meta
        $order->update_meta_data('_ali_tracking_number', $tracking_number);
        $order->update_meta_data('_ali_tracking_url', $tracking_url);
        $order->update_meta_data('_ali_shipping_carrier', $carrier);
        $order->save();

        // Add order note
        $carrier_name = isset($this->carriers[$carrier]) ? $this->carriers[$carrier]['name'] : $carrier;
        $order->add_order_note(sprintf(
            __('Tracking number added: %s (%s)', 'ali-dropship'),
            $tracking_number,
            $carrier_name
        ));

        // Send notification email
        if (AliDropship_Core::get_setting('tracking_email', true)) {
            $this->send_tracking_email($order, $tracking_number, $tracking_url, $carrier);
        }

        return true;
    }

    /**
     * Send tracking email to customer
     *
     * @param WC_Order $order Order object
     * @param string $tracking_number Tracking number
     * @param string $tracking_url Tracking URL
     * @param string $carrier Carrier code
     */
    private function send_tracking_email($order, $tracking_number, $tracking_url, $carrier) {
        $to = $order->get_billing_email();
        $customer_name = $order->get_billing_first_name();
        $carrier_name = isset($this->carriers[$carrier]) ? $this->carriers[$carrier]['name'] : $carrier;

        $subject = sprintf(
            __('Your order #%s has been shipped!', 'ali-dropship'),
            $order->get_order_number()
        );

        // Get custom template or use default
        $template = AliDropship_Core::get_setting('tracking_email_template');

        if (empty($template)) {
            $template = $this->get_default_email_template();
        }

        // Replace placeholders
        $replacements = array(
            '{customer_name}' => $customer_name,
            '{order_number}' => $order->get_order_number(),
            '{tracking_number}' => $tracking_number,
            '{tracking_url}' => $tracking_url,
            '{carrier}' => $carrier_name,
            '{site_name}' => get_bloginfo('name'),
        );

        $message = str_replace(array_keys($replacements), array_values($replacements), $template);

        // Send email
        $headers = array('Content-Type: text/html; charset=UTF-8');

        wp_mail($to, $subject, $message, $headers);
    }

    /**
     * Get default email template
     *
     * @return string
     */
    private function get_default_email_template() {
        return '
        <p>Hi {customer_name},</p>

        <p>Great news! Your order #{order_number} has been shipped.</p>

        <p><strong>Tracking Information:</strong></p>
        <ul>
            <li>Carrier: {carrier}</li>
            <li>Tracking Number: {tracking_number}</li>
        </ul>

        <p><a href="{tracking_url}" style="display: inline-block; padding: 10px 20px; background-color: #0073aa; color: #fff; text-decoration: none; border-radius: 3px;">Track Your Package</a></p>

        <p>Please note that tracking information may take 24-48 hours to update after the shipment has been dispatched.</p>

        <p>Thank you for shopping with us!</p>

        <p>Best regards,<br>{site_name}</p>
        ';
    }

    /**
     * Display tracking info on order page
     *
     * @param WC_Order $order Order object
     */
    public function display_tracking_info($order) {
        $tracking_number = $order->get_meta('_ali_tracking_number');
        $tracking_url = $order->get_meta('_ali_tracking_url');
        $carrier = $order->get_meta('_ali_shipping_carrier');

        if (empty($tracking_number)) {
            return;
        }

        $carrier_name = isset($this->carriers[$carrier]) ? $this->carriers[$carrier]['name'] : $carrier;
        ?>
        <section class="woocommerce-tracking-info">
            <h2><?php esc_html_e('Tracking Information', 'ali-dropship'); ?></h2>
            <table class="woocommerce-table">
                <tr>
                    <th><?php esc_html_e('Carrier', 'ali-dropship'); ?></th>
                    <td><?php echo esc_html($carrier_name); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e('Tracking Number', 'ali-dropship'); ?></th>
                    <td>
                        <?php if ($tracking_url) : ?>
                            <a href="<?php echo esc_url($tracking_url); ?>" target="_blank">
                                <?php echo esc_html($tracking_number); ?>
                            </a>
                        <?php else : ?>
                            <?php echo esc_html($tracking_number); ?>
                        <?php endif; ?>
                    </td>
                </tr>
            </table>
        </section>
        <?php
    }

    /**
     * Add tracking to email
     *
     * @param WC_Order $order Order object
     * @param bool $sent_to_admin Sent to admin
     * @param bool $plain_text Plain text
     */
    public function add_tracking_to_email($order, $sent_to_admin, $plain_text) {
        $tracking_number = $order->get_meta('_ali_tracking_number');
        $tracking_url = $order->get_meta('_ali_tracking_url');
        $carrier = $order->get_meta('_ali_shipping_carrier');

        if (empty($tracking_number)) {
            return;
        }

        $carrier_name = isset($this->carriers[$carrier]) ? $this->carriers[$carrier]['name'] : $carrier;

        if ($plain_text) {
            echo "\n" . __('Tracking Information', 'ali-dropship') . "\n";
            echo __('Carrier', 'ali-dropship') . ': ' . $carrier_name . "\n";
            echo __('Tracking Number', 'ali-dropship') . ': ' . $tracking_number . "\n";
            if ($tracking_url) {
                echo __('Track', 'ali-dropship') . ': ' . $tracking_url . "\n";
            }
        } else {
            ?>
            <h2><?php esc_html_e('Tracking Information', 'ali-dropship'); ?></h2>
            <p>
                <strong><?php esc_html_e('Carrier', 'ali-dropship'); ?>:</strong> <?php echo esc_html($carrier_name); ?><br>
                <strong><?php esc_html_e('Tracking Number', 'ali-dropship'); ?>:</strong>
                <?php if ($tracking_url) : ?>
                    <a href="<?php echo esc_url($tracking_url); ?>"><?php echo esc_html($tracking_number); ?></a>
                <?php else : ?>
                    <?php echo esc_html($tracking_number); ?>
                <?php endif; ?>
            </p>
            <?php
        }
    }

    /**
     * Get tracking info for order
     *
     * @param int $order_id Order ID
     * @return array|null
     */
    public function get_tracking($order_id) {
        global $wpdb;

        $record = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}ali_orders WHERE woo_order_id = %d",
            $order_id
        ));

        if (!$record) {
            return null;
        }

        $carrier_name = isset($this->carriers[$record->shipping_carrier])
            ? $this->carriers[$record->shipping_carrier]['name']
            : $record->shipping_carrier;

        return array(
            'tracking_number' => $record->tracking_number,
            'tracking_url' => $record->tracking_url,
            'carrier' => $record->shipping_carrier,
            'carrier_name' => $carrier_name,
            'shipped_date' => $record->shipped_date,
            'status' => $record->fulfillment_status,
        );
    }

    /**
     * Get available carriers
     *
     * @return array
     */
    public function get_carriers() {
        return $this->carriers;
    }

    /**
     * Auto-detect carrier from tracking number
     *
     * @param string $tracking_number Tracking number
     * @return string Carrier code
     */
    public function detect_carrier($tracking_number) {
        $tracking_number = strtoupper(trim($tracking_number));

        // Cainiao/AliExpress Standard
        if (preg_match('/^LP\d{14,}$/', $tracking_number) ||
            preg_match('/^CAINIAO\d+$/', $tracking_number)) {
            return 'cainiao';
        }

        // Yanwen
        if (preg_match('/^YT\d{16}$/', $tracking_number)) {
            return 'yanwen';
        }

        // China Post EMS
        if (preg_match('/^E[A-Z]\d{9}CN$/', $tracking_number)) {
            return 'china_post';
        }

        // USPS
        if (preg_match('/^\d{20,22}$/', $tracking_number) ||
            preg_match('/^9\d{15,21}$/', $tracking_number)) {
            return 'usps';
        }

        // UPS
        if (preg_match('/^1Z[A-Z0-9]{16}$/', $tracking_number)) {
            return 'ups';
        }

        // FedEx
        if (preg_match('/^\d{12,15}$/', $tracking_number) ||
            preg_match('/^\d{20}$/', $tracking_number)) {
            return 'fedex';
        }

        // Default to 17track (universal)
        return '17track';
    }

    /**
     * Bulk update tracking
     *
     * @param array $tracking_data Array of tracking data
     * @return array Results
     */
    public function bulk_update_tracking($tracking_data) {
        $results = array(
            'success' => 0,
            'errors' => 0,
        );

        foreach ($tracking_data as $data) {
            if (empty($data['order_id']) || empty($data['tracking_number'])) {
                $results['errors']++;
                continue;
            }

            $carrier = !empty($data['carrier'])
                ? $data['carrier']
                : $this->detect_carrier($data['tracking_number']);

            $result = $this->update_order_tracking(
                $data['order_id'],
                $data['tracking_number'],
                $carrier,
                isset($data['tracking_url']) ? $data['tracking_url'] : ''
            );

            if (is_wp_error($result)) {
                $results['errors']++;
            } else {
                $results['success']++;
            }
        }

        return $results;
    }

    /**
     * Update tracking statuses (cron job)
     */
    public function update_tracking() {
        // This would fetch tracking status updates from carrier APIs
        // For now, just log that it ran
        AliDropship_Core::log('Tracking update cron ran', AliDropship_Core::LOG_INFO);
    }
}
