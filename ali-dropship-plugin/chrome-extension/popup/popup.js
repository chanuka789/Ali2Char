/**
 * AliDropship Chrome Extension - Popup Script
 */

document.addEventListener('DOMContentLoaded', () => {
    const elements = {
        setupView: document.getElementById('setup-view'),
        connectedView: document.getElementById('connected-view'),
        connectionStatus: document.getElementById('connection-status'),
        configForm: document.getElementById('config-form'),
        storeUrlInput: document.getElementById('store-url'),
        apiKeyInput: document.getElementById('api-key'),
        connectBtn: document.getElementById('connect-btn'),
        disconnectBtn: document.getElementById('disconnect-btn'),
        storeName: document.getElementById('store-name'),
        storeUrlDisplay: document.getElementById('store-url-display'),
        openDashboard: document.getElementById('open-dashboard'),
        openProducts: document.getElementById('open-products'),
        openOrders: document.getElementById('open-orders'),
        importSection: document.getElementById('import-section'),
        productImage: document.getElementById('product-image'),
        productTitle: document.getElementById('product-title'),
        productPrice: document.getElementById('product-price'),
        importBtn: document.getElementById('import-btn'),
        helpLink: document.getElementById('help-link')
    };

    let config = {};

    // Initialize
    async function init() {
        // Get current config
        config = await sendMessage({ action: 'getConfig' });
        updateUI();

        // Check if on product page
        checkCurrentTab();
    }

    // Update UI based on connection status
    function updateUI() {
        if (config.connected) {
            elements.setupView.style.display = 'none';
            elements.connectedView.style.display = 'block';
            elements.connectionStatus.className = 'status connected';
            elements.connectionStatus.querySelector('.status-text').textContent = 'Connected';

            elements.storeName.textContent = config.siteName || 'Your Store';
            elements.storeUrlDisplay.textContent = config.storeUrl;
        } else {
            elements.setupView.style.display = 'block';
            elements.connectedView.style.display = 'none';
            elements.connectionStatus.className = 'status disconnected';
            elements.connectionStatus.querySelector('.status-text').textContent = 'Disconnected';

            // Pre-fill if we have stored values
            if (config.storeUrl) {
                elements.storeUrlInput.value = config.storeUrl;
            }
            if (config.apiKey) {
                elements.apiKeyInput.value = config.apiKey;
            }
        }
    }

    // Check current tab for product page
    async function checkCurrentTab() {
        try {
            const [tab] = await chrome.tabs.query({ active: true, currentWindow: true });

            if (tab && tab.url && (tab.url.includes('aliexpress.com/item/') || tab.url.includes('aliexpress.us/item/'))) {
                // Get product data from content script
                chrome.tabs.sendMessage(tab.id, { action: 'getProductData' }, (response) => {
                    if (chrome.runtime.lastError) {
                        // Content script not loaded yet
                        elements.importSection.style.display = 'none';
                        return;
                    }

                    if (response && response.title) {
                        showProductPreview(response);
                    }
                });
            } else {
                elements.importSection.style.display = 'none';
            }
        } catch (error) {
            console.error('Failed to check tab:', error);
        }
    }

    // Show product preview
    function showProductPreview(product) {
        elements.importSection.style.display = 'block';
        elements.productImage.src = product.main_image || '';
        elements.productTitle.textContent = product.title || 'Unknown Product';
        elements.productPrice.textContent = `$${(product.price || 0).toFixed(2)}`;
    }

    // Connect to store
    async function connect(storeUrl, apiKey) {
        elements.connectBtn.disabled = true;
        elements.connectBtn.innerHTML = '<span class="loading"></span> Connecting...';

        try {
            config = await sendMessage({
                action: 'saveConfig',
                storeUrl: storeUrl,
                apiKey: apiKey
            });

            updateUI();

            if (!config.connected) {
                showNotification('Could not connect to store. Please check your credentials.', 'error');
            }
        } catch (error) {
            showNotification('Connection failed: ' + error.message, 'error');
        }

        elements.connectBtn.disabled = false;
        elements.connectBtn.innerHTML = 'Connect Store';
    }

    // Disconnect from store
    async function disconnect() {
        await sendMessage({
            action: 'saveConfig',
            storeUrl: '',
            apiKey: ''
        });

        config = { connected: false };
        updateUI();
    }

    // Import current product
    async function importProduct() {
        if (!config.connected) {
            showNotification('Please connect to your store first', 'error');
            return;
        }

        elements.importBtn.disabled = true;
        elements.importBtn.innerHTML = '<span class="loading"></span> Importing...';

        try {
            const [tab] = await chrome.tabs.query({ active: true, currentWindow: true });

            // Get product data from content script
            chrome.tabs.sendMessage(tab.id, { action: 'getProductData' }, async (productData) => {
                if (chrome.runtime.lastError || !productData) {
                    showNotification('Could not get product data', 'error');
                    elements.importBtn.disabled = false;
                    elements.importBtn.innerHTML = 'Import to Store';
                    return;
                }

                const result = await sendMessage({
                    action: 'importProduct',
                    data: {
                        url: tab.url,
                        product_data: productData
                    }
                });

                if (result.success) {
                    showNotification('Product imported successfully!', 'success');
                    elements.importBtn.innerHTML = '&#10003; Imported';
                } else {
                    showNotification(result.error || 'Import failed', 'error');
                    elements.importBtn.disabled = false;
                    elements.importBtn.innerHTML = 'Import to Store';
                }
            });
        } catch (error) {
            showNotification('Import failed: ' + error.message, 'error');
            elements.importBtn.disabled = false;
            elements.importBtn.innerHTML = 'Import to Store';
        }
    }

    // Show notification
    function showNotification(message, type) {
        // Remove existing notification
        const existing = document.querySelector('.notification');
        if (existing) existing.remove();

        const notification = document.createElement('div');
        notification.className = `notification notification-${type}`;
        notification.textContent = message;

        elements.setupView.style.display !== 'none'
            ? elements.setupView.insertBefore(notification, elements.setupView.firstChild)
            : elements.connectedView.insertBefore(notification, elements.connectedView.firstChild);

        setTimeout(() => notification.remove(), 5000);
    }

    // Send message to background script
    function sendMessage(message) {
        return new Promise((resolve, reject) => {
            chrome.runtime.sendMessage(message, (response) => {
                if (chrome.runtime.lastError) {
                    reject(new Error(chrome.runtime.lastError.message));
                } else {
                    resolve(response);
                }
            });
        });
    }

    // Event listeners
    elements.configForm.addEventListener('submit', (e) => {
        e.preventDefault();
        const storeUrl = elements.storeUrlInput.value.trim().replace(/\/$/, '');
        const apiKey = elements.apiKeyInput.value.trim();

        if (storeUrl && apiKey) {
            connect(storeUrl, apiKey);
        }
    });

    elements.disconnectBtn.addEventListener('click', disconnect);

    elements.importBtn.addEventListener('click', importProduct);

    elements.openDashboard.addEventListener('click', (e) => {
        e.preventDefault();
        if (config.storeUrl) {
            chrome.tabs.create({ url: config.storeUrl + '/wp-admin/admin.php?page=ali-dropship' });
        }
    });

    elements.openProducts.addEventListener('click', (e) => {
        e.preventDefault();
        if (config.storeUrl) {
            chrome.tabs.create({ url: config.storeUrl + '/wp-admin/admin.php?page=ali-dropship-products' });
        }
    });

    elements.openOrders.addEventListener('click', (e) => {
        e.preventDefault();
        if (config.storeUrl) {
            chrome.tabs.create({ url: config.storeUrl + '/wp-admin/admin.php?page=ali-dropship-orders' });
        }
    });

    elements.helpLink.addEventListener('click', (e) => {
        e.preventDefault();
        chrome.tabs.create({ url: 'https://ali2char.com/docs' });
    });

    // Initialize
    init();
});
