<?php
/**
 * Image Importer Class
 *
 * @package AliDropship
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AliDropship_Image_Importer
 */
class AliDropship_Image_Importer {

    /**
     * Import image from URL
     *
     * @param string $url Image URL
     * @param int $post_id Post ID to attach to
     * @return int|WP_Error Attachment ID or error
     */
    public function import_image($url, $post_id = 0) {
        // Validate URL
        if (empty($url)) {
            return new WP_Error('empty_url', __('Image URL is empty.', 'ali-dropship'));
        }

        // Fix protocol
        if (strpos($url, '//') === 0) {
            $url = 'https:' . $url;
        }

        // Get optimal image size URL
        $url = $this->get_optimal_image_url($url);

        // Check if already imported
        $existing = $this->get_existing_attachment($url);
        if ($existing) {
            return $existing;
        }

        // Download image
        $temp_file = download_url($url, 30);

        if (is_wp_error($temp_file)) {
            return $temp_file;
        }

        // Get file info
        $file_info = wp_check_filetype(basename(parse_url($url, PHP_URL_PATH)));
        $file_name = $this->generate_filename($url, $file_info['ext']);

        $file_array = array(
            'name'     => $file_name,
            'tmp_name' => $temp_file,
        );

        // Upload to media library
        $attachment_id = media_handle_sideload($file_array, $post_id);

        // Clean up temp file
        @unlink($temp_file);

        if (is_wp_error($attachment_id)) {
            return $attachment_id;
        }

        // Store original URL in meta
        update_post_meta($attachment_id, '_ali_original_url', $url);

        // Optimize image if enabled
        $this->maybe_optimize_image($attachment_id);

        return $attachment_id;
    }

    /**
     * Get optimal image URL
     *
     * @param string $url Original URL
     * @return string
     */
    private function get_optimal_image_url($url) {
        $settings = AliDropship_Core::get_all_settings();
        $size = isset($settings['image_size']) ? $settings['image_size'] : 'large';

        // AliExpress image size suffixes
        $size_map = array(
            'small'    => '_100x100.jpg',
            'medium'   => '_350x350.jpg',
            'large'    => '_640x640.jpg',
            'original' => '',
        );

        // Remove existing size suffix
        $url = preg_replace('/_\d+x\d+\.(jpg|jpeg|png|webp)$/i', '.$1', $url);

        // Add desired size suffix
        if ($size !== 'original' && isset($size_map[$size])) {
            $url = preg_replace('/\.(jpg|jpeg|png|webp)$/i', $size_map[$size], $url);
        }

        return $url;
    }

    /**
     * Check for existing attachment
     *
     * @param string $url Image URL
     * @return int|false Attachment ID or false
     */
    private function get_existing_attachment($url) {
        global $wpdb;

        $attachment_id = $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta}
            WHERE meta_key = '_ali_original_url' AND meta_value = %s
            LIMIT 1",
            $url
        ));

        return $attachment_id ? (int) $attachment_id : false;
    }

    /**
     * Generate filename
     *
     * @param string $url Image URL
     * @param string $ext Extension
     * @return string
     */
    private function generate_filename($url, $ext) {
        // Extract product ID from URL if possible
        if (preg_match('/\/(\d+)_/', $url, $matches)) {
            $product_id = $matches[1];
        } else {
            $product_id = substr(md5($url), 0, 8);
        }

        // Generate unique filename
        $unique = substr(md5(uniqid()), 0, 6);
        $ext = $ext ?: 'jpg';

        return sprintf('ali-%s-%s.%s', $product_id, $unique, $ext);
    }

    /**
     * Maybe optimize image
     *
     * @param int $attachment_id Attachment ID
     */
    private function maybe_optimize_image($attachment_id) {
        $settings = AliDropship_Core::get_all_settings();

        // Add watermark if enabled
        if (!empty($settings['add_watermark'])) {
            $this->add_watermark($attachment_id);
        }
    }

    /**
     * Add watermark to image
     *
     * @param int $attachment_id Attachment ID
     * @return bool
     */
    private function add_watermark($attachment_id) {
        $settings = AliDropship_Core::get_all_settings();

        if (empty($settings['watermark_image'])) {
            return false;
        }

        $image_path = get_attached_file($attachment_id);
        $watermark_path = get_attached_file($settings['watermark_image']);

        if (!file_exists($image_path) || !file_exists($watermark_path)) {
            return false;
        }

        // Load images
        $image = wp_get_image_editor($image_path);

        if (is_wp_error($image)) {
            return false;
        }

        // This is a placeholder - full watermark implementation would require
        // GD or Imagick manipulation
        return true;
    }

    /**
     * Bulk import images
     *
     * @param array $urls Image URLs
     * @param int $post_id Post ID
     * @return array Array of attachment IDs
     */
    public function bulk_import($urls, $post_id = 0) {
        $attachment_ids = array();

        foreach ($urls as $url) {
            $result = $this->import_image($url, $post_id);

            if (!is_wp_error($result)) {
                $attachment_ids[] = $result;
            }
        }

        return $attachment_ids;
    }

    /**
     * Import variation images
     *
     * @param array $variations Variations data
     * @param int $product_id Product ID
     * @return array Map of value ID to attachment ID
     */
    public function import_variation_images($variations, $product_id) {
        $image_map = array();

        foreach ($variations as $variation) {
            if (empty($variation['values'])) {
                continue;
            }

            foreach ($variation['values'] as $value) {
                if (empty($value['image'])) {
                    continue;
                }

                $attachment_id = $this->import_image($value['image'], $product_id);

                if (!is_wp_error($attachment_id)) {
                    $image_map[$value['id']] = $attachment_id;
                }
            }
        }

        return $image_map;
    }

    /**
     * Delete imported images
     *
     * @param int $product_id Product ID
     * @return int Number of deleted images
     */
    public function delete_product_images($product_id) {
        $product = wc_get_product($product_id);

        if (!$product) {
            return 0;
        }

        $deleted = 0;

        // Delete featured image
        $thumbnail_id = $product->get_image_id();
        if ($thumbnail_id) {
            wp_delete_attachment($thumbnail_id, true);
            $deleted++;
        }

        // Delete gallery images
        $gallery_ids = $product->get_gallery_image_ids();
        foreach ($gallery_ids as $gallery_id) {
            wp_delete_attachment($gallery_id, true);
            $deleted++;
        }

        return $deleted;
    }
}
