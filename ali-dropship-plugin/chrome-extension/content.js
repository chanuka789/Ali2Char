/**
 * AliDropship Chrome Extension - Content Script
 */

(function() {
    'use strict';

    let buttonInjected = false;

    // Extract product data from page
    function extractProductData() {
        const data = {
            url: window.location.href,
            product_id: extractProductId(),
            title: '',
            price: 0,
            original_price: 0,
            currency: 'USD',
            images: [],
            main_image: '',
            description: '',
            variations: [],
            specifications: [],
            rating: 0,
            orders: 0,
            shop_name: '',
            shop_id: ''
        };

        // Try to extract from page JSON data
        const scripts = document.querySelectorAll('script');
        for (const script of scripts) {
            const content = script.textContent;

            // Look for runParams
            if (content.includes('window.runParams')) {
                try {
                    const match = content.match(/window\.runParams\s*=\s*({.+?});/s);
                    if (match) {
                        const runParams = JSON.parse(match[1]);
                        if (runParams.data) {
                            parseRunParams(runParams.data, data);
                        }
                    }
                } catch (e) {
                    console.log('Failed to parse runParams:', e);
                }
            }
        }

        // Fallback to DOM extraction
        if (!data.title) {
            data.title = extractFromDOM();
        }

        return data;
    }

    // Extract product ID from URL
    function extractProductId() {
        const match = window.location.href.match(/\/item\/(?:[^\/]+\/)?(\d+)\.html/);
        return match ? match[1] : '';
    }

    // Parse runParams data
    function parseRunParams(params, data) {
        // Title
        if (params.titleModule && params.titleModule.subject) {
            data.title = params.titleModule.subject;
        }

        // Price
        if (params.priceModule) {
            if (params.priceModule.minActivityAmount) {
                data.price = parseFloat(params.priceModule.minActivityAmount.value);
            } else if (params.priceModule.minAmount) {
                data.price = parseFloat(params.priceModule.minAmount.value);
            }

            if (params.priceModule.maxAmount) {
                data.original_price = parseFloat(params.priceModule.maxAmount.value);
            }
        }

        // Images
        if (params.imageModule && params.imageModule.imagePathList) {
            data.images = params.imageModule.imagePathList.map(img => {
                return img.startsWith('//') ? 'https:' + img : img;
            });
            if (data.images.length > 0) {
                data.main_image = data.images[0];
            }
        }

        // Rating
        if (params.titleModule && params.titleModule.feedbackRating) {
            data.rating = parseFloat(params.titleModule.feedbackRating.averageStar) || 0;
            data.review_count = parseInt(params.titleModule.feedbackRating.totalValidNum) || 0;
        }

        // Orders
        if (params.titleModule && params.titleModule.tradeCount) {
            data.orders = parseInt(params.titleModule.tradeCount.replace(/[^0-9]/g, '')) || 0;
        }

        // Store info
        if (params.storeModule) {
            data.shop_name = params.storeModule.storeName || '';
            data.shop_id = params.storeModule.storeNum || '';
        }

        // Variations
        if (params.skuModule && params.skuModule.productSKUPropertyList) {
            data.variations = params.skuModule.productSKUPropertyList.map(prop => ({
                name: prop.skuPropertyName,
                id: prop.skuPropertyId,
                values: (prop.skuPropertyValues || []).map(val => ({
                    id: val.propertyValueId,
                    name: val.propertyValueDisplayName,
                    image: val.skuPropertyImagePath ?
                        (val.skuPropertyImagePath.startsWith('//') ? 'https:' + val.skuPropertyImagePath : val.skuPropertyImagePath) : ''
                }))
            }));
        }

        // SKU data
        if (params.skuModule && params.skuModule.skuPriceList) {
            data.sku_data = params.skuModule.skuPriceList.map(sku => ({
                sku_id: sku.skuId,
                sku_attr: sku.skuAttr,
                price: sku.skuVal && sku.skuVal.skuActivityAmount ?
                    parseFloat(sku.skuVal.skuActivityAmount.value) :
                    (sku.skuVal && sku.skuVal.skuAmount ? parseFloat(sku.skuVal.skuAmount.value) : 0),
                stock: sku.skuVal ? parseInt(sku.skuVal.availQuantity) || 0 : 0
            }));
        }

        // Specifications
        if (params.specsModule && params.specsModule.props) {
            data.specifications = params.specsModule.props.map(prop => ({
                name: prop.attrName,
                value: prop.attrValue
            }));
        }
    }

    // Extract basic data from DOM (fallback)
    function extractFromDOM() {
        // Title
        let title = '';
        const titleEl = document.querySelector('h1[data-pl="product-title"]') ||
                       document.querySelector('.product-title-text') ||
                       document.querySelector('h1');
        if (titleEl) {
            title = titleEl.textContent.trim();
        }

        return title;
    }

    // Inject import button
    function injectImportButton() {
        if (buttonInjected) return;
        if (!isProductPage()) return;

        // Find a good location for the button
        const targetElements = [
            document.querySelector('.product-action'),
            document.querySelector('.product-action-main'),
            document.querySelector('[class*="action"]'),
            document.querySelector('.product-info')
        ];

        let target = null;
        for (const el of targetElements) {
            if (el) {
                target = el;
                break;
            }
        }

        if (!target) {
            // Create floating button instead
            const floatBtn = createFloatingButton();
            document.body.appendChild(floatBtn);
            buttonInjected = true;
            return;
        }

        const button = createImportButton();
        target.insertBefore(button, target.firstChild);
        buttonInjected = true;
    }

    // Check if on product page
    function isProductPage() {
        return window.location.href.includes('/item/') && extractProductId();
    }

    // Create import button
    function createImportButton() {
        const container = document.createElement('div');
        container.className = 'ali-dropship-import-container';
        container.innerHTML = `
            <button class="ali-dropship-import-btn" id="aliDropshipImportBtn">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                <span>Import to Store</span>
            </button>
        `;

        const btn = container.querySelector('#aliDropshipImportBtn');
        btn.addEventListener('click', handleImport);

        return container;
    }

    // Create floating button
    function createFloatingButton() {
        const container = document.createElement('div');
        container.className = 'ali-dropship-float-container';
        container.innerHTML = `
            <button class="ali-dropship-float-btn" id="aliDropshipFloatBtn" title="Import to Store">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
            </button>
        `;

        const btn = container.querySelector('#aliDropshipFloatBtn');
        btn.addEventListener('click', handleImport);

        return container;
    }

    // Handle import button click
    async function handleImport(e) {
        e.preventDefault();

        const btn = e.currentTarget;
        const originalContent = btn.innerHTML;

        // Show loading state
        btn.disabled = true;
        btn.innerHTML = `
            <svg class="ali-spinner" width="20" height="20" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="10" fill="none" stroke="currentColor" stroke-width="2" stroke-dasharray="40" stroke-linecap="round"/>
            </svg>
            <span>Importing...</span>
        `;

        try {
            // Check connection first
            const config = await sendMessage({ action: 'getConfig' });

            if (!config.connected) {
                showNotification('Please connect to your store first. Click the extension icon.', 'error');
                btn.disabled = false;
                btn.innerHTML = originalContent;
                return;
            }

            // Extract product data
            const productData = extractProductData();

            if (!productData.product_id || !productData.title) {
                showNotification('Could not extract product data from this page.', 'error');
                btn.disabled = false;
                btn.innerHTML = originalContent;
                return;
            }

            // Send to background script for import
            const result = await sendMessage({
                action: 'importProduct',
                data: {
                    url: productData.url,
                    product_data: productData
                }
            });

            if (result.success) {
                showNotification('Product imported successfully!', 'success');
                btn.innerHTML = `
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="20 6 9 17 4 12"></polyline>
                    </svg>
                    <span>Imported!</span>
                `;
                btn.classList.add('success');
            } else {
                showNotification(result.error || 'Import failed', 'error');
                btn.disabled = false;
                btn.innerHTML = originalContent;
            }
        } catch (error) {
            console.error('Import error:', error);
            showNotification('Import failed: ' + error.message, 'error');
            btn.disabled = false;
            btn.innerHTML = originalContent;
        }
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

    // Show notification
    function showNotification(message, type = 'info') {
        // Remove existing notifications
        const existing = document.querySelector('.ali-dropship-notification');
        if (existing) existing.remove();

        const notification = document.createElement('div');
        notification.className = `ali-dropship-notification ali-dropship-notification-${type}`;
        notification.innerHTML = `
            <span>${message}</span>
            <button class="ali-dropship-notification-close">&times;</button>
        `;

        document.body.appendChild(notification);

        // Auto remove after 5 seconds
        setTimeout(() => {
            notification.classList.add('fade-out');
            setTimeout(() => notification.remove(), 300);
        }, 5000);

        // Close button
        notification.querySelector('.ali-dropship-notification-close').addEventListener('click', () => {
            notification.remove();
        });
    }

    // Listen for messages from background
    chrome.runtime.onMessage.addListener((request, sender, sendResponse) => {
        if (request.action === 'injectButton') {
            injectImportButton();
            sendResponse({ success: true });
        }
    });

    // Initialize on page load
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => {
            setTimeout(injectImportButton, 1000);
        });
    } else {
        setTimeout(injectImportButton, 1000);
    }

    // Re-inject on SPA navigation
    let lastUrl = location.href;
    new MutationObserver(() => {
        if (location.href !== lastUrl) {
            lastUrl = location.href;
            buttonInjected = false;
            setTimeout(injectImportButton, 1500);
        }
    }).observe(document.body, { childList: true, subtree: true });

})();
