<?php
/**
 * Plugin Deactivator
 *
 * @package AliDropship
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AliDropship_Deactivator
 */
class AliDropship_Deactivator {

    /**
     * Deactivation handler
     */
    public static function deactivate() {
        self::clear_scheduled_events();
        self::clear_transients();

        // Flush rewrite rules
        flush_rewrite_rules();
    }

    /**
     * Clear scheduled events
     */
    private static function clear_scheduled_events() {
        $events = array(
            'ali_dropship_sync_products',
            'ali_dropship_sync_prices',
            'ali_dropship_sync_stock',
            'ali_dropship_update_tracking',
            'ali_dropship_process_import_queue',
            'ali_dropship_cleanup_logs',
        );

        foreach ($events as $event) {
            $timestamp = wp_next_scheduled($event);
            if ($timestamp) {
                wp_unschedule_event($timestamp, $event);
            }
        }

        // Clear all events
        wp_clear_scheduled_hook('ali_dropship_sync_products');
        wp_clear_scheduled_hook('ali_dropship_sync_prices');
        wp_clear_scheduled_hook('ali_dropship_sync_stock');
        wp_clear_scheduled_hook('ali_dropship_update_tracking');
        wp_clear_scheduled_hook('ali_dropship_process_import_queue');
        wp_clear_scheduled_hook('ali_dropship_cleanup_logs');
    }

    /**
     * Clear transients
     */
    private static function clear_transients() {
        global $wpdb;

        // Delete all plugin transients
        $wpdb->query(
            "DELETE FROM {$wpdb->options}
            WHERE option_name LIKE '%_transient_ali_dropship_%'
            OR option_name LIKE '%_transient_timeout_ali_dropship_%'"
        );
    }
}
