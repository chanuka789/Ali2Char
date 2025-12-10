/**
 * AliDropship Chrome Extension - Background Service Worker
 */

// Store configuration
let config = {
    storeUrl: '',
    apiKey: '',
    connected: false
};

// Load config from storage
chrome.storage.sync.get(['storeUrl', 'apiKey'], (result) => {
    if (result.storeUrl) config.storeUrl = result.storeUrl;
    if (result.apiKey) config.apiKey = result.apiKey;
    checkConnection();
});

// Check connection to store
async function checkConnection() {
    if (!config.storeUrl || !config.apiKey) {
        config.connected = false;
        updateBadge();
        return;
    }

    try {
        const response = await fetch(`${config.storeUrl}/wp-json/ali-dropship/v1/extension/status`, {
            headers: {
                'X-Ali-Dropship-Key': config.apiKey
            }
        });

        if (response.ok) {
            const data = await response.json();
            config.connected = true;
            config.siteName = data.site_name;
            updateBadge();
        } else {
            config.connected = false;
            updateBadge();
        }
    } catch (error) {
        console.error('Connection check failed:', error);
        config.connected = false;
        updateBadge();
    }
}

// Update extension badge
function updateBadge() {
    if (config.connected) {
        chrome.action.setBadgeText({ text: '' });
        chrome.action.setBadgeBackgroundColor({ color: '#4CAF50' });
    } else {
        chrome.action.setBadgeText({ text: '!' });
        chrome.action.setBadgeBackgroundColor({ color: '#f44336' });
    }
}

// Import product to store
async function importProduct(productData) {
    if (!config.connected) {
        return { success: false, error: 'Not connected to store' };
    }

    try {
        const response = await fetch(`${config.storeUrl}/wp-json/ali-dropship/v1/extension/import`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Ali-Dropship-Key': config.apiKey
            },
            body: JSON.stringify(productData)
        });

        const result = await response.json();

        if (response.ok) {
            return { success: true, data: result };
        } else {
            return { success: false, error: result.message || 'Import failed' };
        }
    } catch (error) {
        return { success: false, error: error.message };
    }
}

// Message handler
chrome.runtime.onMessage.addListener((request, sender, sendResponse) => {
    switch (request.action) {
        case 'getConfig':
            sendResponse(config);
            break;

        case 'saveConfig':
            config.storeUrl = request.storeUrl;
            config.apiKey = request.apiKey;
            chrome.storage.sync.set({
                storeUrl: request.storeUrl,
                apiKey: request.apiKey
            }, () => {
                checkConnection().then(() => {
                    sendResponse(config);
                });
            });
            return true; // Keep channel open for async response

        case 'checkConnection':
            checkConnection().then(() => {
                sendResponse(config);
            });
            return true;

        case 'importProduct':
            importProduct(request.data).then((result) => {
                sendResponse(result);
            });
            return true;

        default:
            sendResponse({ error: 'Unknown action' });
    }
});

// Listen for tab updates to inject button on AliExpress product pages
chrome.tabs.onUpdated.addListener((tabId, changeInfo, tab) => {
    if (changeInfo.status === 'complete' && tab.url) {
        if (tab.url.includes('aliexpress.com/item/') || tab.url.includes('aliexpress.us/item/')) {
            chrome.tabs.sendMessage(tabId, { action: 'injectButton' }).catch(() => {
                // Tab might not have content script yet
            });
        }
    }
});
