# AliDropship - WooCommerce Dropshipping Plugin

A comprehensive dropshipping solution for WooCommerce that enables easy product importing from AliExpress, automated synchronization, order fulfillment tracking, and review management.

## Features

### Product Import
- **Manual Import**: Import single products by URL
- **Bulk Import**: Queue-based batch importing
- **Chrome Extension**: One-click product import while browsing AliExpress
- **Image Import**: Automatic image download and optimization

### Product Management
- Title and description editing
- Variant management (colors, sizes, etc.)
- Category mapping
- Image gallery management
- SEO optimization

### Pricing & Profit
- Multiple pricing rule types:
  - Fixed markup
  - Percentage markup
  - Tiered pricing
  - Formula-based pricing
- Cost tracking and profit calculation
- Automatic price rounding
- Minimum/maximum price constraints

### Product Synchronization
- Automatic stock level updates
- Price change detection and alerts
- Availability monitoring
- Configurable sync frequency
- Low stock notifications

### Order Fulfillment
- Order tracking dashboard
- AliExpress order linking
- One-click order fulfillment (opens AliExpress with pre-filled cart)
- Fulfillment status tracking

### Tracking Management
- Multiple carrier support (Cainiao, 17TRACK, China Post, USPS, UPS, FedEx, etc.)
- Automatic carrier detection
- Customer email notifications
- Tracking info on order page

### Review Import
- Import reviews from AliExpress
- Filter by rating (e.g., only 4-5 stars)
- Image review support
- Scheduled review publication
- Review moderation

## Requirements

- WordPress 5.0 or higher
- WooCommerce 4.0 or higher
- PHP 7.4 or higher
- MySQL 5.7 or higher

## Installation

### Plugin Installation

1. Download the plugin ZIP file
2. Go to WordPress Admin > Plugins > Add New
3. Click "Upload Plugin" and select the ZIP file
4. Click "Install Now" and then "Activate"

### Initial Setup

1. Go to **AliDropship** in the WordPress admin menu
2. Navigate to **Settings**
3. Configure your preferences:
   - AliExpress API credentials (optional, for official API access)
   - Default pricing rules
   - Sync frequency
   - Email notification preferences

### Chrome Extension Setup

1. Navigate to `chrome-extension/icons/` directory
2. Run `./generate-icons.sh` to create icon files (requires ImageMagick)
3. Open Chrome and go to `chrome://extensions/`
4. Enable "Developer mode"
5. Click "Load unpacked" and select the `chrome-extension` folder
6. Click the extension icon and enter your WordPress site URL
7. Enter your API key (found in AliDropship > Settings)

## Usage

### Importing Products

#### Via Admin Panel
1. Go to **AliDropship > Import**
2. Paste an AliExpress product URL
3. Configure import options (images, variations, reviews)
4. Click "Import Product"

#### Via Chrome Extension
1. Browse to an AliExpress product page
2. Click the "Import to WooCommerce" button
3. The product will be imported to your connected store

#### Bulk Import
1. Go to **AliDropship > Import**
2. Click "Bulk Import"
3. Paste multiple URLs (one per line)
4. Configure batch options
5. Click "Add to Queue"

### Managing Pricing Rules

1. Go to **AliDropship > Pricing**
2. Create rules with conditions:
   - Price range (e.g., $0-10, $10-50)
   - Category
   - Supplier
3. Set markup type and value
4. Arrange rule priority

### Order Fulfillment

1. Go to **AliDropship > Orders**
2. View orders with AliExpress products
3. Click "Fulfill" to open AliExpress with cart pre-filled
4. Complete the order on AliExpress
5. Enter the AliExpress order ID to link the orders
6. Add tracking information when available

### Importing Reviews

1. Go to **AliDropship > Reviews**
2. Select a product
3. Configure import options:
   - Minimum rating
   - Include images
   - Auto-publish
4. Click "Import Reviews"

## REST API

The plugin provides a REST API for integration:

### Authentication
Include the API key in requests:
```
X-API-Key: your-api-key
```

### Endpoints

| Endpoint | Method | Description |
|----------|--------|-------------|
| `/wp-json/ali-dropship/v1/products` | GET | List imported products |
| `/wp-json/ali-dropship/v1/products/import` | POST | Import a product |
| `/wp-json/ali-dropship/v1/products/{id}/sync` | POST | Sync a product |
| `/wp-json/ali-dropship/v1/orders` | GET | List orders |
| `/wp-json/ali-dropship/v1/orders/{id}/tracking` | POST | Update tracking |
| `/wp-json/ali-dropship/v1/pricing/rules` | GET/POST | Manage pricing rules |
| `/wp-json/ali-dropship/v1/settings` | GET/POST | Plugin settings |

## Database Tables

The plugin creates the following tables:

- `wp_ali_import_queue` - Import queue for batch processing
- `wp_ali_product_map` - Product mapping (WooCommerce <-> AliExpress)
- `wp_ali_variation_map` - Variation mapping
- `wp_ali_price_rules` - Pricing rules
- `wp_ali_orders` - Order fulfillment tracking
- `wp_ali_sync_log` - Sync history log
- `wp_ali_reviews` - Imported reviews
- `wp_ali_suppliers` - Supplier information

## Hooks & Filters

### Actions

```php
// After product import
do_action('ali_dropship_product_imported', $product_id, $ali_product_id, $product_data);

// After sync
do_action('ali_dropship_product_synced', $product_id, $changes);

// After order fulfillment
do_action('ali_dropship_order_fulfilled', $order_id, $ali_order_id);
```

### Filters

```php
// Modify product data before import
apply_filters('ali_dropship_import_product_data', $product_data);

// Modify calculated price
apply_filters('ali_dropship_calculated_price', $price, $original_price, $product_id);

// Modify tracking email
apply_filters('ali_dropship_tracking_email_content', $content, $order, $tracking);
```

## Cron Jobs

The plugin registers the following scheduled tasks:

- `ali_dropship_sync_prices` - Price synchronization (default: every 6 hours)
- `ali_dropship_sync_stock` - Stock synchronization (default: every 3 hours)
- `ali_dropship_process_import_queue` - Process import queue (default: every 5 minutes)
- `ali_dropship_update_tracking` - Update tracking status (default: daily)

## Troubleshooting

### Products not importing
- Check AliExpress URL format
- Verify product is still available
- Check PHP error logs

### Sync not working
- Verify WP-Cron is functioning
- Check sync frequency settings
- Review sync logs in admin

### Chrome extension issues
- Ensure API key is correct
- Check store URL (include https://)
- Verify plugin is activated

## Changelog

### 1.0.0
- Initial release
- Product import system
- Pricing rules engine
- Stock and price synchronization
- Order fulfillment tracking
- Review import
- Chrome extension

## License

GPL v2 or later

## Support

For support, please open an issue on the plugin's repository or contact support@ali2char.com.
