/**
 * AliDropship Admin Bundle
 * Modern React-like admin interface using vanilla JS with WordPress components
 */

(function() {
    'use strict';

    // Check if data is available
    if (typeof aliDropshipData === 'undefined') {
        console.error('AliDropship: Data not loaded');
        return;
    }

    const { ajaxUrl, restUrl, nonce, restNonce, currentPage, settings, strings } = aliDropshipData;

    // State management
    const state = {
        products: [],
        queue: [],
        orders: [],
        pricingRules: [],
        statistics: {},
        currentTab: 'dashboard',
        loading: false,
        notification: null
    };

    // API helpers
    const api = {
        async fetch(endpoint, options = {}) {
            const response = await fetch(restUrl + endpoint, {
                ...options,
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': restNonce,
                    ...options.headers
                }
            });
            return response.json();
        },

        async post(endpoint, data) {
            return this.fetch(endpoint, {
                method: 'POST',
                body: JSON.stringify(data)
            });
        },

        async ajax(action, data = {}) {
            const formData = new FormData();
            formData.append('action', action);
            formData.append('nonce', nonce);

            Object.keys(data).forEach(key => {
                formData.append(key, typeof data[key] === 'object' ? JSON.stringify(data[key]) : data[key]);
            });

            const response = await fetch(ajaxUrl, {
                method: 'POST',
                body: formData
            });
            return response.json();
        }
    };

    // UI Components
    const components = {
        // Notification component
        notification(message, type = 'success') {
            return `
                <div class="ali-alert ali-alert-${type}">
                    <span>${message}</span>
                    <button class="ali-alert-close" onclick="this.parentElement.remove()">&times;</button>
                </div>
            `;
        },

        // Stat card
        statCard(icon, value, label, color = 'blue') {
            return `
                <div class="ali-stat-card">
                    <div class="ali-stat-icon ${color}">${icon}</div>
                    <div class="ali-stat-content">
                        <h3>${value}</h3>
                        <p>${label}</p>
                    </div>
                </div>
            `;
        },

        // Status badge
        statusBadge(status) {
            const statusLabels = {
                pending: 'Pending',
                processing: 'Processing',
                completed: 'Completed',
                failed: 'Failed',
                synced: 'Synced',
                error: 'Error'
            };
            return `<span class="ali-status ali-status-${status}">${statusLabels[status] || status}</span>`;
        },

        // Button
        button(text, className = 'ali-btn-primary', attrs = '') {
            return `<button class="ali-btn ${className}" ${attrs}>${text}</button>`;
        },

        // Loading spinner
        spinner() {
            return '<div class="ali-dropship-spinner"></div>';
        },

        // Product row
        productRow(product) {
            return `
                <tr data-id="${product.woo_product_id}">
                    <td>
                        <img src="${product.thumbnail || ''}" class="ali-product-thumb" alt="">
                    </td>
                    <td>
                        <strong>${product.post_title || 'Untitled'}</strong>
                        <div class="row-actions">
                            <a href="${product.edit_link || '#'}">Edit</a> |
                            <a href="${product.view_link || '#'}" target="_blank">View</a> |
                            <a href="#" class="ali-sync-product" data-id="${product.woo_product_id}">Sync</a>
                        </div>
                    </td>
                    <td>${product.price ? '$' + parseFloat(product.price).toFixed(2) : '-'}</td>
                    <td>${product.original_price ? '$' + parseFloat(product.original_price).toFixed(2) : '-'}</td>
                    <td>${this.statusBadge(product.sync_status || 'pending')}</td>
                    <td>${product.last_sync || 'Never'}</td>
                    <td>
                        <a href="${product.ali_url}" target="_blank" class="ali-btn ali-btn-sm ali-btn-secondary">View on Ali</a>
                    </td>
                </tr>
            `;
        },

        // Order row
        orderRow(order) {
            return `
                <tr data-id="${order.order_id}">
                    <td>#${order.order_number}</td>
                    <td>${order.customer_name}</td>
                    <td>${order.items.length} item(s)</td>
                    <td>${order.currency} ${parseFloat(order.order_total).toFixed(2)}</td>
                    <td>${this.statusBadge(order.is_fulfilled ? 'completed' : 'pending')}</td>
                    <td>${order.order_date}</td>
                    <td>
                        <button class="ali-btn ali-btn-sm ali-btn-primary ali-fulfill-order" data-id="${order.order_id}">
                            Fulfill
                        </button>
                    </td>
                </tr>
            `;
        },

        // Queue item row
        queueRow(item) {
            return `
                <tr data-id="${item.id}">
                    <td>${item.ali_product_id}</td>
                    <td><a href="${item.product_url}" target="_blank">View</a></td>
                    <td>${this.statusBadge(item.status)}</td>
                    <td>${item.error_message || '-'}</td>
                    <td>${item.created_at}</td>
                    <td>
                        ${item.status === 'pending' ? `
                            <button class="ali-btn ali-btn-sm ali-btn-danger ali-delete-queue" data-id="${item.id}">
                                Delete
                            </button>
                        ` : ''}
                    </td>
                </tr>
            `;
        },

        // Pricing rule
        pricingRule(rule) {
            const typeLabels = {
                fixed: 'Fixed Amount',
                percentage: 'Percentage',
                multiplier: 'Multiplier',
                tiered: 'Tiered'
            };
            const value = JSON.parse(rule.rule_value || '{}');

            return `
                <div class="ali-pricing-rule" data-id="${rule.id}">
                    <div class="ali-pricing-rule-info">
                        <h4>${rule.rule_name}</h4>
                        <p>${typeLabels[rule.rule_type] || rule.rule_type}: ${value.value || ''}${rule.rule_type === 'percentage' ? '%' : ''}</p>
                    </div>
                    <div class="ali-pricing-rule-actions">
                        <button class="ali-btn ali-btn-sm ali-btn-secondary ali-edit-rule" data-id="${rule.id}">Edit</button>
                        <button class="ali-btn ali-btn-sm ali-btn-danger ali-delete-rule" data-id="${rule.id}">Delete</button>
                    </div>
                </div>
            `;
        }
    };

    // Pages
    const pages = {
        // Dashboard
        dashboard() {
            return `
                <div class="ali-page-header">
                    <h1>Dashboard</h1>
                </div>

                <div class="ali-dashboard" id="dashboard-stats">
                    ${components.spinner()}
                </div>

                <div class="ali-card">
                    <div class="ali-card-header">
                        <h2>Recent Activity</h2>
                    </div>
                    <div class="ali-card-body">
                        <div id="recent-activity">${components.spinner()}</div>
                    </div>
                </div>

                <div class="ali-card">
                    <div class="ali-card-header">
                        <h2>Quick Actions</h2>
                    </div>
                    <div class="ali-card-body">
                        <a href="admin.php?page=ali-dropship-import" class="ali-btn ali-btn-primary">Import Products</a>
                        <button class="ali-btn ali-btn-secondary" id="sync-all-btn">Sync All Products</button>
                    </div>
                </div>
            `;
        },

        // Import
        import() {
            return `
                <div class="ali-page-header">
                    <h1>Import Products</h1>
                </div>

                <div class="ali-card">
                    <div class="ali-card-header">
                        <h2>Import from AliExpress URL</h2>
                    </div>
                    <div class="ali-card-body">
                        <div class="ali-import-box">
                            <div class="ali-form-group">
                                <label for="import-urls">Enter AliExpress Product URLs (one per line)</label>
                                <textarea id="import-urls" placeholder="https://www.aliexpress.com/item/1234567890.html"></textarea>
                            </div>
                            <button class="ali-btn ali-btn-primary" id="preview-import-btn">Preview</button>
                            <button class="ali-btn ali-btn-success" id="start-import-btn">Import All</button>
                        </div>
                    </div>
                </div>

                <div class="ali-card" id="import-preview-card" style="display:none;">
                    <div class="ali-card-header">
                        <h2>Product Preview</h2>
                    </div>
                    <div class="ali-card-body" id="import-preview">
                    </div>
                </div>

                <div class="ali-card">
                    <div class="ali-card-header">
                        <h2>Import Queue</h2>
                        <button class="ali-btn ali-btn-sm ali-btn-secondary" id="refresh-queue-btn">Refresh</button>
                    </div>
                    <div class="ali-card-body">
                        <table class="ali-table">
                            <thead>
                                <tr>
                                    <th>Product ID</th>
                                    <th>URL</th>
                                    <th>Status</th>
                                    <th>Error</th>
                                    <th>Date</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="queue-list">
                                <tr><td colspan="6">${components.spinner()}</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            `;
        },

        // Products
        products() {
            return `
                <div class="ali-page-header">
                    <h1>Products</h1>
                    <div>
                        <button class="ali-btn ali-btn-secondary" id="sync-selected-btn">Sync Selected</button>
                        <a href="admin.php?page=ali-dropship-import" class="ali-btn ali-btn-primary">Import New</a>
                    </div>
                </div>

                <div class="ali-card">
                    <div class="ali-card-header">
                        <h2>Imported Products</h2>
                        <div>
                            <select id="filter-status" class="ali-select">
                                <option value="">All Status</option>
                                <option value="synced">Synced</option>
                                <option value="pending">Pending</option>
                                <option value="error">Error</option>
                            </select>
                            <input type="text" id="search-products" placeholder="Search products..." class="ali-input">
                        </div>
                    </div>
                    <div class="ali-card-body">
                        <table class="ali-table">
                            <thead>
                                <tr>
                                    <th width="60"><input type="checkbox" id="select-all-products"></th>
                                    <th>Product</th>
                                    <th>Price</th>
                                    <th>Cost</th>
                                    <th>Sync Status</th>
                                    <th>Last Sync</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="products-list">
                                <tr><td colspan="7">${components.spinner()}</td></tr>
                            </tbody>
                        </table>
                        <div id="products-pagination" class="ali-pagination"></div>
                    </div>
                </div>
            `;
        },

        // Orders
        orders() {
            return `
                <div class="ali-page-header">
                    <h1>Order Fulfillment</h1>
                </div>

                <div class="ali-dashboard">
                    <div class="ali-stat-card">
                        <div class="ali-stat-icon orange">
                            <span class="dashicons dashicons-clock"></span>
                        </div>
                        <div class="ali-stat-content">
                            <h3 id="pending-orders-count">-</h3>
                            <p>Pending Orders</p>
                        </div>
                    </div>
                    <div class="ali-stat-card">
                        <div class="ali-stat-icon green">
                            <span class="dashicons dashicons-yes-alt"></span>
                        </div>
                        <div class="ali-stat-content">
                            <h3 id="fulfilled-orders-count">-</h3>
                            <p>Fulfilled Orders</p>
                        </div>
                    </div>
                </div>

                <div class="ali-card">
                    <div class="ali-card-header">
                        <h2>Orders to Fulfill</h2>
                    </div>
                    <div class="ali-card-body">
                        <table class="ali-table">
                            <thead>
                                <tr>
                                    <th>Order</th>
                                    <th>Customer</th>
                                    <th>Items</th>
                                    <th>Total</th>
                                    <th>Status</th>
                                    <th>Date</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="orders-list">
                                <tr><td colspan="7">${components.spinner()}</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            `;
        },

        // Pricing
        pricing() {
            return `
                <div class="ali-page-header">
                    <h1>Pricing Rules</h1>
                    <button class="ali-btn ali-btn-primary" id="add-rule-btn">Add Rule</button>
                </div>

                <div class="ali-card">
                    <div class="ali-card-header">
                        <h2>Default Pricing</h2>
                    </div>
                    <div class="ali-card-body">
                        <div class="ali-form-row">
                            <div class="ali-form-group">
                                <label>Markup Type</label>
                                <select id="default-markup-type">
                                    <option value="percentage" ${settings.default_markup_type === 'percentage' ? 'selected' : ''}>Percentage</option>
                                    <option value="fixed" ${settings.default_markup_type === 'fixed' ? 'selected' : ''}>Fixed Amount</option>
                                </select>
                            </div>
                            <div class="ali-form-group">
                                <label>Markup Value</label>
                                <input type="number" id="default-markup-value" value="${settings.default_markup_value || 100}" min="0">
                            </div>
                        </div>
                        <div class="ali-form-group">
                            <label>
                                <input type="checkbox" id="round-prices" ${settings.round_prices ? 'checked' : ''}>
                                Round prices (e.g., $19.99)
                            </label>
                        </div>
                        <button class="ali-btn ali-btn-primary" id="save-default-pricing">Save Default Pricing</button>
                    </div>
                </div>

                <div class="ali-card">
                    <div class="ali-card-header">
                        <h2>Custom Rules</h2>
                    </div>
                    <div class="ali-card-body" id="pricing-rules-list">
                        ${components.spinner()}
                    </div>
                </div>

                <div class="ali-card">
                    <div class="ali-card-header">
                        <h2>Price Calculator</h2>
                    </div>
                    <div class="ali-card-body">
                        <div class="ali-form-row">
                            <div class="ali-form-group">
                                <label>Original Price (USD)</label>
                                <input type="number" id="calc-original-price" placeholder="10.00" step="0.01">
                            </div>
                            <div class="ali-form-group">
                                <label>Calculated Price</label>
                                <input type="text" id="calc-result" readonly>
                            </div>
                        </div>
                        <button class="ali-btn ali-btn-secondary" id="calculate-price-btn">Calculate</button>
                    </div>
                </div>
            `;
        },

        // Settings
        settings() {
            return `
                <div class="ali-page-header">
                    <h1>Settings</h1>
                </div>

                <div class="ali-tabs">
                    <button class="ali-tab active" data-tab="general">General</button>
                    <button class="ali-tab" data-tab="import">Import</button>
                    <button class="ali-tab" data-tab="sync">Sync</button>
                    <button class="ali-tab" data-tab="orders">Orders</button>
                    <button class="ali-tab" data-tab="chrome">Chrome Extension</button>
                </div>

                <form id="settings-form">
                    <div class="ali-settings-tab" data-tab="general">
                        <div class="ali-settings-section">
                            <h2>API Configuration</h2>
                            <p class="description">Enter your AliExpress API credentials. <a href="https://portals.aliexpress.com" target="_blank">Get API access</a></p>

                            <div class="ali-form-group">
                                <label>App Key</label>
                                <input type="text" name="api_key" value="${settings.api_key || ''}">
                            </div>
                            <div class="ali-form-group">
                                <label>App Secret</label>
                                <input type="password" name="api_secret" value="${settings.api_secret ? '********' : ''}">
                            </div>
                            <div class="ali-form-group">
                                <label>Tracking ID</label>
                                <input type="text" name="api_tracking_id" value="${settings.api_tracking_id || ''}">
                            </div>
                        </div>
                    </div>

                    <div class="ali-settings-tab" data-tab="import" style="display:none;">
                        <div class="ali-settings-section">
                            <h2>Import Settings</h2>

                            <div class="ali-form-group">
                                <label>Default Product Status</label>
                                <select name="default_product_status">
                                    <option value="draft" ${settings.default_product_status === 'draft' ? 'selected' : ''}>Draft</option>
                                    <option value="publish" ${settings.default_product_status === 'publish' ? 'selected' : ''}>Published</option>
                                    <option value="pending" ${settings.default_product_status === 'pending' ? 'selected' : ''}>Pending Review</option>
                                </select>
                            </div>

                            <div class="ali-form-group">
                                <label>
                                    <input type="checkbox" name="import_images" ${settings.import_images ? 'checked' : ''}>
                                    Import product images
                                </label>
                            </div>

                            <div class="ali-form-group">
                                <label>
                                    <input type="checkbox" name="import_description" ${settings.import_description ? 'checked' : ''}>
                                    Import product description
                                </label>
                            </div>

                            <div class="ali-form-group">
                                <label>
                                    <input type="checkbox" name="import_variations" ${settings.import_variations ? 'checked' : ''}>
                                    Import product variations
                                </label>
                            </div>

                            <div class="ali-form-group">
                                <label>Maximum Images</label>
                                <input type="number" name="max_images" value="${settings.max_images || 10}" min="1" max="50">
                            </div>
                        </div>
                    </div>

                    <div class="ali-settings-tab" data-tab="sync" style="display:none;">
                        <div class="ali-settings-section">
                            <h2>Synchronization Settings</h2>

                            <div class="ali-form-group">
                                <label>
                                    <input type="checkbox" name="auto_sync" ${settings.auto_sync ? 'checked' : ''}>
                                    Enable automatic synchronization
                                </label>
                            </div>

                            <div class="ali-form-group">
                                <label>Sync Interval</label>
                                <select name="sync_interval">
                                    <option value="hourly" ${settings.sync_interval === 'hourly' ? 'selected' : ''}>Hourly</option>
                                    <option value="twice_daily" ${settings.sync_interval === 'twice_daily' ? 'selected' : ''}>Twice Daily</option>
                                    <option value="daily" ${settings.sync_interval === 'daily' ? 'selected' : ''}>Daily</option>
                                    <option value="weekly" ${settings.sync_interval === 'weekly' ? 'selected' : ''}>Weekly</option>
                                </select>
                            </div>

                            <div class="ali-form-group">
                                <label>
                                    <input type="checkbox" name="sync_price" ${settings.sync_price ? 'checked' : ''}>
                                    Sync prices
                                </label>
                            </div>

                            <div class="ali-form-group">
                                <label>
                                    <input type="checkbox" name="sync_stock" ${settings.sync_stock ? 'checked' : ''}>
                                    Sync stock levels
                                </label>
                            </div>

                            <div class="ali-form-group">
                                <label>Out of Stock Action</label>
                                <select name="out_of_stock_action">
                                    <option value="draft" ${settings.out_of_stock_action === 'draft' ? 'selected' : ''}>Set to Draft</option>
                                    <option value="notify" ${settings.out_of_stock_action === 'notify' ? 'selected' : ''}>Send Notification</option>
                                    <option value="nothing" ${settings.out_of_stock_action === 'nothing' ? 'selected' : ''}>Do Nothing</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="ali-settings-tab" data-tab="orders" style="display:none;">
                        <div class="ali-settings-section">
                            <h2>Order Settings</h2>

                            <div class="ali-form-group">
                                <label>
                                    <input type="checkbox" name="tracking_email" ${settings.tracking_email ? 'checked' : ''}>
                                    Send tracking email to customers
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="ali-settings-tab" data-tab="chrome" style="display:none;">
                        <div class="ali-settings-section">
                            <h2>Chrome Extension</h2>

                            <div class="ali-form-group">
                                <label>API Key for Extension</label>
                                <div style="display:flex;gap:10px;">
                                    <input type="text" id="chrome-api-key" value="${settings.chrome_api_key || ''}" readonly>
                                    <button type="button" class="ali-btn ali-btn-secondary" id="regenerate-key-btn">Regenerate</button>
                                    <button type="button" class="ali-btn ali-btn-secondary" id="copy-key-btn">Copy</button>
                                </div>
                                <p class="description">Use this key to connect the Chrome extension to your store.</p>
                            </div>

                            <div class="ali-form-group">
                                <label>Your Store URL</label>
                                <input type="text" value="${window.location.origin}" readonly>
                                <p class="description">Enter this URL in the Chrome extension settings.</p>
                            </div>
                        </div>
                    </div>

                    <div class="ali-form-actions" style="margin-top:20px;">
                        <button type="submit" class="ali-btn ali-btn-primary">Save Settings</button>
                    </div>
                </form>
            `;
        },

        // Reviews
        reviews() {
            return `
                <div class="ali-page-header">
                    <h1>Reviews</h1>
                </div>

                <div class="ali-card">
                    <div class="ali-card-header">
                        <h2>Import Reviews</h2>
                    </div>
                    <div class="ali-card-body">
                        <p>Import customer reviews from AliExpress for your products.</p>
                        <div class="ali-form-group">
                            <label>Select Product</label>
                            <select id="review-product-select">
                                <option value="">Select a product...</option>
                            </select>
                        </div>
                        <div class="ali-form-row">
                            <div class="ali-form-group">
                                <label>Minimum Rating</label>
                                <select id="review-min-rating">
                                    <option value="5">5 Stars Only</option>
                                    <option value="4" selected>4+ Stars</option>
                                    <option value="3">3+ Stars</option>
                                    <option value="1">All Reviews</option>
                                </select>
                            </div>
                            <div class="ali-form-group">
                                <label>Maximum Reviews</label>
                                <input type="number" id="review-max" value="20" min="1" max="100">
                            </div>
                        </div>
                        <button class="ali-btn ali-btn-primary" id="import-reviews-btn">Import Reviews</button>
                    </div>
                </div>
            `;
        }
    };

    // Main App
    const App = {
        container: null,

        init() {
            this.container = document.getElementById('ali-dropship-admin');
            if (!this.container) return;

            this.detectPage();
            this.render();
            this.bindEvents();
        },

        detectPage() {
            const pageMap = {
                'ali-dropship': 'dashboard',
                'ali-dropship-import': 'import',
                'ali-dropship-products': 'products',
                'ali-dropship-orders': 'orders',
                'ali-dropship-pricing': 'pricing',
                'ali-dropship-reviews': 'reviews',
                'ali-dropship-settings': 'settings'
            };
            state.currentTab = pageMap[currentPage] || 'dashboard';
        },

        render() {
            const page = pages[state.currentTab];
            if (page) {
                this.container.innerHTML = page();
                this.loadPageData();
            }
        },

        async loadPageData() {
            switch (state.currentTab) {
                case 'dashboard':
                    await this.loadDashboard();
                    break;
                case 'import':
                    await this.loadQueue();
                    break;
                case 'products':
                    await this.loadProducts();
                    break;
                case 'orders':
                    await this.loadOrders();
                    break;
                case 'pricing':
                    await this.loadPricingRules();
                    break;
                case 'reviews':
                    await this.loadProductsForReviews();
                    break;
            }
        },

        async loadDashboard() {
            try {
                const stats = await api.fetch('statistics');

                const statsHtml = `
                    ${components.statCard('<span class="dashicons dashicons-products"></span>', stats.total_products || 0, 'Total Products', 'blue')}
                    ${components.statCard('<span class="dashicons dashicons-update"></span>', stats.synced_products || 0, 'Synced', 'green')}
                    ${components.statCard('<span class="dashicons dashicons-clock"></span>', stats.pending_sync || 0, 'Pending Sync', 'orange')}
                    ${components.statCard('<span class="dashicons dashicons-cart"></span>', stats.orders_pending || 0, 'Pending Orders', 'purple')}
                `;

                document.getElementById('dashboard-stats').innerHTML = statsHtml;
                document.getElementById('recent-activity').innerHTML = '<p>Recent sync and import activities will appear here.</p>';
            } catch (error) {
                console.error('Failed to load dashboard:', error);
            }
        },

        async loadQueue() {
            try {
                const data = await api.fetch('queue');
                const queueList = document.getElementById('queue-list');

                if (data.items && data.items.length > 0) {
                    queueList.innerHTML = data.items.map(item => components.queueRow(item)).join('');
                } else {
                    queueList.innerHTML = '<tr><td colspan="6">No items in queue</td></tr>';
                }
            } catch (error) {
                console.error('Failed to load queue:', error);
            }
        },

        async loadProducts() {
            try {
                const data = await api.fetch('products');
                const productsList = document.getElementById('products-list');

                if (data.products && data.products.length > 0) {
                    productsList.innerHTML = data.products.map(p => components.productRow(p)).join('');
                } else {
                    productsList.innerHTML = '<tr><td colspan="7">No products imported yet</td></tr>';
                }
            } catch (error) {
                console.error('Failed to load products:', error);
            }
        },

        async loadOrders() {
            try {
                const data = await api.fetch('orders');
                const ordersList = document.getElementById('orders-list');

                document.getElementById('pending-orders-count').textContent =
                    data.orders ? data.orders.filter(o => !o.is_fulfilled).length : 0;
                document.getElementById('fulfilled-orders-count').textContent =
                    data.orders ? data.orders.filter(o => o.is_fulfilled).length : 0;

                if (data.orders && data.orders.length > 0) {
                    ordersList.innerHTML = data.orders.map(o => components.orderRow(o)).join('');
                } else {
                    ordersList.innerHTML = '<tr><td colspan="7">No orders to fulfill</td></tr>';
                }
            } catch (error) {
                console.error('Failed to load orders:', error);
            }
        },

        async loadPricingRules() {
            try {
                const rules = await api.fetch('pricing-rules');
                const rulesList = document.getElementById('pricing-rules-list');

                if (rules && rules.length > 0) {
                    rulesList.innerHTML = rules.map(r => components.pricingRule(r)).join('');
                } else {
                    rulesList.innerHTML = '<p>No custom pricing rules. Products will use default markup.</p>';
                }
            } catch (error) {
                console.error('Failed to load pricing rules:', error);
            }
        },

        async loadProductsForReviews() {
            try {
                const data = await api.fetch('products?per_page=100');
                const select = document.getElementById('review-product-select');

                if (data.products) {
                    data.products.forEach(p => {
                        const option = document.createElement('option');
                        option.value = p.woo_product_id;
                        option.textContent = p.post_title;
                        select.appendChild(option);
                    });
                }
            } catch (error) {
                console.error('Failed to load products:', error);
            }
        },

        showNotification(message, type = 'success') {
            const existing = this.container.querySelector('.ali-alert');
            if (existing) existing.remove();

            this.container.insertAdjacentHTML('afterbegin', components.notification(message, type));

            setTimeout(() => {
                const alert = this.container.querySelector('.ali-alert');
                if (alert) alert.remove();
            }, 5000);
        },

        bindEvents() {
            // Import events
            document.addEventListener('click', async (e) => {
                // Preview import
                if (e.target.id === 'preview-import-btn') {
                    const urls = document.getElementById('import-urls').value.trim();
                    if (!urls) {
                        this.showNotification('Please enter at least one URL', 'error');
                        return;
                    }

                    const firstUrl = urls.split('\n')[0].trim();
                    e.target.disabled = true;
                    e.target.textContent = 'Loading...';

                    try {
                        const result = await api.post('import/preview', { url: firstUrl });

                        if (result.title) {
                            document.getElementById('import-preview-card').style.display = 'block';
                            document.getElementById('import-preview').innerHTML = `
                                <div class="ali-product-preview">
                                    <img src="${result.main_image || ''}" class="ali-product-preview-image" alt="">
                                    <div class="ali-product-preview-info">
                                        <h3 class="ali-product-preview-title">${result.title}</h3>
                                        <div class="ali-product-preview-price">
                                            $${result.calculated_price?.toFixed(2) || result.price?.toFixed(2) || '0.00'}
                                            <span class="ali-product-preview-original">$${result.price?.toFixed(2) || '0.00'}</span>
                                        </div>
                                        <div class="ali-product-preview-meta">
                                            <span>Rating: ${result.rating || 0}/5</span>
                                            <span>Orders: ${result.orders || 0}</span>
                                        </div>
                                        ${result.is_imported ? '<p style="color:#e65100;margin-top:10px;">This product has already been imported.</p>' : ''}
                                    </div>
                                </div>
                            `;
                        }
                    } catch (error) {
                        this.showNotification('Failed to preview product', 'error');
                    }

                    e.target.disabled = false;
                    e.target.textContent = 'Preview';
                }

                // Start import
                if (e.target.id === 'start-import-btn') {
                    const urls = document.getElementById('import-urls').value.trim().split('\n').filter(u => u.trim());
                    if (!urls.length) {
                        this.showNotification('Please enter at least one URL', 'error');
                        return;
                    }

                    e.target.disabled = true;
                    e.target.textContent = 'Importing...';

                    try {
                        const result = await api.post('import/bulk', { urls });
                        this.showNotification(result.message || 'Products added to queue', 'success');
                        document.getElementById('import-urls').value = '';
                        await this.loadQueue();
                    } catch (error) {
                        this.showNotification('Import failed', 'error');
                    }

                    e.target.disabled = false;
                    e.target.textContent = 'Import All';
                }

                // Sync product
                if (e.target.classList.contains('ali-sync-product')) {
                    e.preventDefault();
                    const id = e.target.dataset.id;

                    try {
                        await api.post(`sync/${id}`);
                        this.showNotification('Product synced successfully', 'success');
                        await this.loadProducts();
                    } catch (error) {
                        this.showNotification('Sync failed', 'error');
                    }
                }

                // Delete queue item
                if (e.target.classList.contains('ali-delete-queue')) {
                    const id = e.target.dataset.id;

                    try {
                        await api.fetch(`queue/${id}`, { method: 'DELETE' });
                        await this.loadQueue();
                    } catch (error) {
                        this.showNotification('Failed to delete item', 'error');
                    }
                }

                // Fulfill order
                if (e.target.classList.contains('ali-fulfill-order')) {
                    const id = e.target.dataset.id;

                    try {
                        const result = await api.post(`orders/${id}/fulfill`);

                        if (result.items) {
                            result.items.forEach(item => {
                                window.open(item.ali_url, '_blank');
                            });
                        }

                        this.showNotification('Fulfillment started', 'success');
                    } catch (error) {
                        this.showNotification('Fulfillment failed', 'error');
                    }
                }

                // Sync all
                if (e.target.id === 'sync-all-btn') {
                    e.target.disabled = true;
                    e.target.textContent = 'Syncing...';

                    try {
                        const result = await api.post('sync/all');
                        this.showNotification(`Synced ${result.synced} products`, 'success');
                    } catch (error) {
                        this.showNotification('Sync failed', 'error');
                    }

                    e.target.disabled = false;
                    e.target.textContent = 'Sync All Products';
                }

                // Refresh queue
                if (e.target.id === 'refresh-queue-btn') {
                    await this.loadQueue();
                }

                // Import reviews
                if (e.target.id === 'import-reviews-btn') {
                    const productId = document.getElementById('review-product-select').value;
                    if (!productId) {
                        this.showNotification('Please select a product', 'error');
                        return;
                    }

                    e.target.disabled = true;
                    e.target.textContent = 'Importing...';

                    try {
                        const result = await api.post(`reviews/import/${productId}`);
                        this.showNotification(result.message || 'Reviews imported', 'success');
                    } catch (error) {
                        this.showNotification('Import failed', 'error');
                    }

                    e.target.disabled = false;
                    e.target.textContent = 'Import Reviews';
                }

                // Regenerate API key
                if (e.target.id === 'regenerate-key-btn') {
                    try {
                        const result = await api.ajax('ali_dropship_regenerate_api_key');
                        if (result.success) {
                            document.getElementById('chrome-api-key').value = result.data.api_key;
                            this.showNotification('API key regenerated', 'success');
                        }
                    } catch (error) {
                        this.showNotification('Failed to regenerate key', 'error');
                    }
                }

                // Copy API key
                if (e.target.id === 'copy-key-btn') {
                    const key = document.getElementById('chrome-api-key').value;
                    navigator.clipboard.writeText(key);
                    this.showNotification('API key copied to clipboard', 'success');
                }
            });

            // Settings tabs
            document.addEventListener('click', (e) => {
                if (e.target.classList.contains('ali-tab')) {
                    const tab = e.target.dataset.tab;

                    document.querySelectorAll('.ali-tab').forEach(t => t.classList.remove('active'));
                    document.querySelectorAll('.ali-settings-tab').forEach(t => t.style.display = 'none');

                    e.target.classList.add('active');
                    document.querySelector(`.ali-settings-tab[data-tab="${tab}"]`).style.display = 'block';
                }
            });

            // Settings form
            const settingsForm = document.getElementById('settings-form');
            if (settingsForm) {
                settingsForm.addEventListener('submit', async (e) => {
                    e.preventDefault();

                    const formData = new FormData(settingsForm);
                    const data = {};

                    formData.forEach((value, key) => {
                        if (settingsForm.elements[key].type === 'checkbox') {
                            data[key] = settingsForm.elements[key].checked;
                        } else {
                            data[key] = value;
                        }
                    });

                    try {
                        await api.fetch('settings', {
                            method: 'PUT',
                            body: JSON.stringify(data)
                        });
                        this.showNotification('Settings saved', 'success');
                    } catch (error) {
                        this.showNotification('Failed to save settings', 'error');
                    }
                });
            }
        }
    };

    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => App.init());
    } else {
        App.init();
    }

})();
