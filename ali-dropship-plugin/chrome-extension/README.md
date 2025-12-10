# AliDropship Chrome Extension

Import products from AliExpress to your WooCommerce store with one click.

## Installation

### 1. Generate Icons

Before loading the extension, generate the icon files:

```bash
cd icons/
./generate-icons.sh
```

Alternatively, convert the `icon.svg` to PNG using:
- [CloudConvert](https://cloudconvert.com/svg-to-png)
- [Convertio](https://convertio.co/svg-png/)
- ImageMagick: `convert icon.svg -resize 128x128 icon128.png`

Create three sizes: 16x16, 48x48, and 128x128 pixels.

### 2. Load Extension in Chrome

1. Open Chrome and navigate to `chrome://extensions/`
2. Enable "Developer mode" (toggle in top right)
3. Click "Load unpacked"
4. Select this `chrome-extension` folder
5. The extension icon should appear in your toolbar

### 3. Connect to Your Store

1. Click the extension icon
2. Enter your WordPress site URL (e.g., `https://yourstore.com`)
3. Enter your API key (found in WordPress Admin > AliDropship > Settings)
4. Click "Connect Store"

## Usage

### Importing Products

1. Navigate to any AliExpress product page
2. You'll see an "Import to WooCommerce" button on the page
3. Click it to import the product
4. Or click the extension icon and use "Import to Store"

### Quick Actions

From the extension popup:
- **Dashboard**: Open WooCommerce AliDropship dashboard
- **Products**: View imported products
- **Orders**: Manage orders

## Files

```
chrome-extension/
├── manifest.json       # Extension configuration
├── background.js       # Service worker for API calls
├── content.js         # Script injected on AliExpress pages
├── content.css        # Styles for injected elements
├── popup/
│   ├── popup.html     # Extension popup UI
│   ├── popup.css      # Popup styles
│   └── popup.js       # Popup functionality
└── icons/
    ├── icon.svg       # Source icon
    ├── icon16.png     # Toolbar icon
    ├── icon48.png     # Extension page icon
    └── icon128.png    # Chrome Web Store icon
```

## Permissions

The extension requires:
- `storage`: Save configuration
- `activeTab`: Access current tab info
- `tabs`: Open new tabs
- `host_permissions`: Access AliExpress and your WooCommerce site

## Troubleshooting

### "Could not connect to store"
- Verify your WordPress URL is correct
- Ensure the AliDropship plugin is activated
- Check your API key in plugin settings

### Import button not showing
- Refresh the AliExpress page
- Check the extension is enabled in `chrome://extensions/`
- Ensure you're on a product page (URL contains `/item/`)

### "Import failed" error
- Check the product is still available
- Verify your store connection
- Check browser console for detailed errors

## Development

To modify the extension:

1. Make changes to the source files
2. Go to `chrome://extensions/`
3. Click the refresh icon on the extension card
4. Test your changes

### Building for Production

To publish to Chrome Web Store:

1. Ensure all icon sizes are present
2. Update version in `manifest.json`
3. Zip the extension folder
4. Upload to Chrome Web Store Developer Dashboard

## Security

- API keys are stored locally in Chrome's secure storage
- All API calls use HTTPS
- Never share your API key publicly
