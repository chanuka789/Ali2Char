<?php
/**
 * Uninstall AliExpress Dropshipping
 *
 * @package AliDropship
 */

// If uninstall not called from WordPress, exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Check if we should delete data
$settings = get_option('ali_dropship_settings', array());
$delete_data = isset($settings['delete_data_on_uninstall']) && $settings['delete_data_on_uninstall'];

if ($delete_data) {
    global $wpdb;

    // Delete custom tables
    $tables = array(
        $wpdb->prefix . 'ali_import_queue',
        $wpdb->prefix . 'ali_product_map',
        $wpdb->prefix . 'ali_variation_map',
        $wpdb->prefix . 'ali_price_rules',
        $wpdb->prefix . 'ali_orders',
        $wpdb->prefix . 'ali_sync_log',
        $wpdb->prefix . 'ali_reviews',
        $wpdb->prefix . 'ali_suppliers',
    );

    foreach ($tables as $table) {
        $wpdb->query("DROP TABLE IF EXISTS $table");
    }

    // Delete options
    delete_option('ali_dropship_settings');
    delete_option('ali_dropship_version');
    delete_option('ali_dropship_db_version');

    // Delete transients
    $wpdb->query(
        "DELETE FROM {$wpdb->options}
        WHERE option_name LIKE '%ali_dropship%'"
    );

    // Delete post meta
    $wpdb->query(
        "DELETE FROM {$wpdb->postmeta}
        WHERE meta_key LIKE '_ali_dropship%'
        OR meta_key LIKE '_aliexpress%'"
    );

    // Remove capabilities
    $roles = array('administrator', 'shop_manager');
    $caps = array(
        'manage_ali_dropship',
        'import_ali_products',
        'edit_ali_settings',
        'view_ali_reports',
        'fulfill_ali_orders',
    );

    foreach ($roles as $role_name) {
        $role = get_role($role_name);
        if ($role) {
            foreach ($caps as $cap) {
                $role->remove_cap($cap);
            }
        }
    }

    // Clear scheduled events
    wp_clear_scheduled_hook('ali_dropship_sync_products');
    wp_clear_scheduled_hook('ali_dropship_sync_prices');
    wp_clear_scheduled_hook('ali_dropship_sync_stock');
    wp_clear_scheduled_hook('ali_dropship_update_tracking');
    wp_clear_scheduled_hook('ali_dropship_process_import_queue');
    wp_clear_scheduled_hook('ali_dropship_cleanup_logs');
}
