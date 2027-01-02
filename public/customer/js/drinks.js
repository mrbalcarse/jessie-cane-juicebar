/* PURPOSE: Customer menu and cart logic — rendering products, cart management,
   checkout flow, modals and localStorage persistence (jessie_orders). This file
   handles user interactions on the drinks/menu pages. */

// Ensure showToast is always defined so calls never break order flow
// Ensure showToast is always defined so

const DEFAULT_IMAGE = 'pure-sugarcane.png'; // Fallback image
const CUSTOMER_ORDER_BRANCH_KEY = 'jessie_customer_order_branch';

function resolveCustomerBranchForStock() {
    try {
        const menuSel = document.getElementById('menu-branch-select');
        if (menuSel && menuSel.value) return menuSel.value;
        const stored = localStorage.getItem(CUSTOMER_ORDER_BRANCH_KEY) || '';
        if (stored) return stored;
        const a = document.getElementById('branch-select');
        const b = document.getElementById('branch-select-input');
        return (a && a.value) || (b && b.value) || '';
    } catch (_) {
        return '';
    }
}

// Get menu items from localStorage (synced from admin)
function getMenuItems() {
    try {
        let storedMenu = JSON.parse(localStorage.getItem("jessie_menu") || "[]");
        console.log('📋 getMenuItems - storedMenu from localStorage:', storedMenu.length, 'items');
        
        // If still empty, force initialization with defaults
        if (!Array.isArray(storedMenu) || storedMenu.length === 0) {
            console.log('⚠️ Menu is empty, initializing defaults...');
            storedMenu = DEFAULT_MENU_ITEMS.map(i => Object.assign({}, i));
            localStorage.setItem('jessie_menu', JSON.stringify(storedMenu));
            console.log('✅ Default menu forced initialization with', storedMenu.length, 'items');
        }
        
        // Try to sync from admin (but don't overwrite if we just initialized defaults)
        if (typeof window.syncFromAdmin === 'function') {
            const synced = window.syncFromAdmin();
            if (synced) {
                // Re-read after sync
                storedMenu = JSON.parse(localStorage.getItem("jessie_menu") || "[]");
                console.log('📋 After admin sync:', storedMenu.length, 'items');
            }
        }
        
        // Return only valid items
        // Migrate old price fields (priceSmall/priceMedium/priceLarge) to priceRegular/priceTall if needed
        const migrated = Array.isArray(storedMenu) ? storedMenu.map(item => {
            if (!item) return null;
            // If already has new fields, keep
            if (typeof item.priceRegular === 'number' && typeof item.priceTall === 'number') return item;

            // Migrate using reasonable mapping: Small -> Regular, Medium -> Tall, Large -> Tall (if present, prefer Medium->Tall else Large->Tall)
            const ps = parseFloat(item.priceSmall) || 0;
            const pm = parseFloat(item.priceMedium);
            const pl = parseFloat(item.priceLarge);

            const priceRegular = ps || 0;
            const priceTall = (!isNaN(pm) && pm > 0) ? pm : ( (!isNaN(pl) && pl > 0) ? pl : priceRegular );

            return Object.assign({}, item, { priceRegular, priceTall });
        }).filter(Boolean) : [];

        if (typeof DrinkStockStorage !== 'undefined') {
            DrinkStockStorage.migrateIfNeeded();
        }
        const branchForStock = resolveCustomerBranchForStock();
        let withStockState = migrated;
        if (typeof DrinkStockStorage !== 'undefined') {
            withStockState = DrinkStockStorage.applyBranchStockToMenu(migrated, branchForStock);
        } else {
            const stockMap = JSON.parse(localStorage.getItem('jessieDrinkStockStatus') || '{}');
            withStockState = migrated.map((item) => {
                const key = String(item && item.id);
                if (item && stockMap && Object.prototype.hasOwnProperty.call(stockMap, key)) {
                    return Object.assign({}, item, { isAvailable: !!stockMap[key] });
                }
                return item;
            });
        }

        let validItems = withStockState.filter(item => item && item.name && item.name.trim() !== "" && typeof item.priceRegular === 'number' && item.priceRegular > 0);
        
        // If no valid items after filtering, force initialize defaults again
        if (validItems.length === 0) {
            console.warn('⚠️ No valid items after filtering, re-initializing defaults...');
            const defaults = DEFAULT_MENU_ITEMS.map(i => Object.assign({}, i));
            localStorage.setItem('jessie_menu', JSON.stringify(defaults));
            validItems = defaults;
            console.log('✅ Re-initialized with', validItems.length, 'default items');
        }
        
        console.log('📋 getMenuItems - Valid items after filtering:', validItems.length);
        if (validItems.length > 0) {
            console.log('📋 Sample item:', validItems[0]);
        }
        return validItems;
    } catch (error) {
        console.error('Error parsing menu items:', error);
        // On error, return defaults
        console.log('⚠️ Error occurred, returning default menu items');
        const defaults = DEFAULT_MENU_ITEMS.map(i => Object.assign({}, i));
        localStorage.setItem('jessie_menu', JSON.stringify(defaults));
        return defaults;
    }
}

const DEFAULT_MENU_ITEMS = [
    { id: 1, name: 'Pure Sugarcane', desc: 'Freshly pressed sugarcane juice in its purest form — naturally sweet, refreshing, and energizing with no added sugar or preservatives.', priceRegular: 79, priceTall: 109, img: 'pure-sugarcane.png' },
    { id: 2, name: 'Calamansi Cane', desc: 'A zesty twist on classic sugarcane juice, blended with the tangy freshness of calamansi for a perfectly balanced sweet and citrusy drink.', priceRegular: 89, priceTall: 119, img: 'calamansi-cane.png' },
    { id: 3, name: 'Lemon Cane', desc: 'Freshly squeezed lemon combined with pure sugarcane juice, creating a crisp and revitalizing drink that awakens your senses.', priceRegular: 89, priceTall: 119, img: 'lemon-cane.png' },
    { id: 4, name: 'Yakult Cane', desc: 'A delightful mix of sugarcane juice and Yakult — smooth, creamy, and packed with probiotics for a unique sweet-tangy flavor.', priceRegular: 89, priceTall: 119, img: 'yakult-cane.png' },
    { id: 5, name: 'Calamansi Yakult Cane', desc: 'A refreshing blend of calamansi, Yakult, and sugarcane juice — the perfect harmony of sweet, sour, and creamy goodness.', priceRegular: 99, priceTall: 129, img: 'calamansi-yakult-cane.png' },
    { id: 6, name: 'Lemon Yakult Cane', desc: 'Experience a fusion of lemon\'s zesty tang with Yakult\'s smooth creaminess, all complemented by naturally sweet sugarcane.', priceRegular: 99, priceTall: 129, img: 'lemon-yakult-cane.png' },
    { id: 7, name: 'Lychee Cane', desc: 'A fragrant and fruity treat made with the exotic sweetness of lychee and the crisp freshness of sugarcane juice.', priceRegular: 99, priceTall: 129, img: 'lychee-cane.png' },
    { id: 8, name: 'Orange Cane', desc: 'Fresh orange juice blended with pure sugarcane extract for a bright, citrusy burst of sunshine in every sip.', priceRegular: 109, priceTall: 139, img: 'orange-cane.png' },
    { id: 9, name: 'Passion Fruit Cane', desc: 'A tropical blend of tangy passion fruit and naturally sweet sugarcane — vibrant, juicy, and irresistibly refreshing.', priceRegular: 109, priceTall: 139, img: 'passion-fruit-cane.png' },
    { id: 10, name: 'Watermelon Cane', desc: 'A hydrating fusion of freshly pressed watermelon and sugarcane juice, offering a light, cooling sweetness that\'s perfect for hot days.', priceRegular: 109, priceTall: 139, img: 'watermelon-cane.png' },
    { id: 11, name: 'Dragon Fruit Cane', desc: 'A vibrant blend of dragon fruit and pure sugarcane juice — visually stunning, naturally sweet, and loaded with antioxidants.', priceRegular: 119, priceTall: 149, img: 'dragon-fruit-cane.png' },
    { id: 12, name: 'Strawberry Yogurt Cane', desc: 'Creamy strawberry yogurt meets sweet sugarcane for a smooth, fruity, and indulgent drink that\'s both refreshing and satisfying.', priceRegular: 119, priceTall: 149, img: 'strawberry-yogurt-cane.png' }
];

// Normalize image path: allow data: URLs, absolute http(s) or already-relative '../../assets/images/...', otherwise prefix with ../../assets/images/
function normalizeImagePath(src) {
    if (!src) return '';
    try {
        if (typeof src !== 'string') return '';
        const s = src.trim();
        if (!s) return '';
        // If already has full path, return as-is
        if (s.startsWith('data:') || s.startsWith('http://') || s.startsWith('https://') || s.startsWith('../../assets/images/')) {
            return s;
        }
        // If already starts with ./ or ../, return as-is
        if (s.startsWith('./') || s.startsWith('../')) {
            return s;
        }
        // Otherwise, add the full path
        return '../../assets/images/' + s;
    } catch (err) {
        console.error('Error normalizing image path:', err);
        return '';
    }
}

// Small helper to escape HTML when injecting user-provided values into strings
function escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
}

// Global sync function that can be called from anywhere
window.syncFromAdmin = function() {
    try {
        const adminMenu = JSON.parse(localStorage.getItem('jessieCaneMenu') || '[]');
        const customerMenu = JSON.parse(localStorage.getItem('jessie_menu') || '[]');
        
        // If no customer menu exists but we have defaults, use them
        if ((!customerMenu || customerMenu.length === 0) && adminMenu.length === 0) {
            return false; // Let ensureDefaultMenuOnLoad handle it
        }
        
        // If admin menu has items, convert and save them
        if (adminMenu.length > 0) {
            const converted = adminMenu.map((item, index) => {
                // Get image from either image or img field, preserving data URLs
                let imagePath = item.image || item.img || '';
                // If it's a data URL, use it directly; otherwise normalize the path
                if (imagePath && imagePath.trim() !== '') {
                    // Data URLs should pass through normalizeImagePath unchanged
                    imagePath = normalizeImagePath(imagePath);
                } else {
                    imagePath = DEFAULT_IMAGE;
                }
                return {
                    id: item.id || index + 1,
                    name: item.name,
                    desc: item.description || item.desc || '',
                    priceRegular: parseFloat(item.priceRegular || item.priceSmall || 0),
                    priceTall: parseFloat(item.priceTall || item.priceMedium || item.priceLarge || 0),
                    img: imagePath,
                    image: imagePath, // Also store in image field for compatibility
                    isAvailable: item.isAvailable !== false && item.is_available !== false
                };
            });
            localStorage.setItem('jessie_menu', JSON.stringify(converted));
            console.log('✅ Synced menu from admin:', converted.length, 'items');
            return true;
        }
        return false;
    } catch (err) {
        console.error('Error syncing from admin:', err);
        return false;
    }
};

// Ensure default menu items exist even before DOMContentLoaded (so site shows items on first visit)
(function ensureDefaultMenuOnLoad() {
    try {
        console.log('🔍 ensureDefaultMenuOnLoad starting...');
        const existing = JSON.parse(localStorage.getItem('jessie_menu') || '[]');
        console.log('🔍 Existing menu in localStorage:', existing.length, 'items');
        if (Array.isArray(existing) && existing.length > 0) {
            console.log('✅ Menu already exists, skipping initialization');
            return;
        }

        // use canonical DEFAULT_MENU_ITEMS and ensure they appear in storage with new price fields
        console.log('🔍 DEFAULT_MENU_ITEMS length:', DEFAULT_MENU_ITEMS.length);
        const defaults = DEFAULT_MENU_ITEMS.map(i => Object.assign({}, i));
        // If storage empty, set defaults
        localStorage.setItem('jessie_menu', JSON.stringify(defaults));
        console.log('✅ Default menu items initialized with', defaults.length, 'items');
    } catch (err) {
        console.error('Failed to initialize default menu:', err);
    }
})();

// If running pages via file:// the browser may isolate localStorage per file.
// That causes orders placed from the customer pages to not appear in the
// cashier page. Recommend running a local HTTP server so pages share the
// same origin (http://localhost).
if (typeof window !== 'undefined' && window.location && window.location.protocol === 'file:') {
    console.warn('Running via file:// — localStorage may be isolated between files. Start a local server (e.g. python -m http.server) and open pages via http://localhost to persist orders across pages.');
    document.addEventListener('DOMContentLoaded', () => {
        try {
            if (typeof showPopup === 'function') {
                showPopup('warning', {
                    title: 'Run a local server',
                    message: 'You are viewing the app with file:// protocol. Orders may not persist across pages. Run a local server (e.g. `python -m http.server`) and open pages via http://localhost to ensure persistence.',
                    actions: [ { text: 'OK', type: 'primary', handler: hidePopup } ]
                });
            } else {
                alert('Note: you are running the app via file://. Orders may not persist across pages. Run a local server (for example: `python -m http.server`) and open via http://localhost to persist orders.');
            }
        } catch (e) { /* ignore */ }
    });
}

// Track QR modal payment state for polling and 'I've Paid' handler
let _qrOrderId = null;
let _qrPollingInterval = null;

// Show PayMongo QR Code Modal
function showSimulation(data) {
    const modal = document.getElementById('simulation');
    const status = modal.querySelector('[role=status]');
    const code = document.getElementById('sim-code');
    const buttons = modal.querySelectorAll('button');
    status.textContent = '';
    document.getElementById('sim-ref').textContent = data.order_id + ' · ₱' + Number(data.amount).toFixed(2);
    code.replaceChildren();
    modal.showModal();
    modal.oncancel = event => event.preventDefault();
    for (const button of buttons) {
        button.disabled = false;
        button.onclick = async () => {
            buttons.forEach(b => b.disabled = true);
            status.textContent = 'Saving demo result…';
            try {
                const response = await fetch('../../api/api/payments/simulate.php', {
                    method:'POST', headers:{'Content-Type':'application/json'},
                    body:JSON.stringify({id:data.id,token:data.token,result:button.dataset.result,
                        wallet:document.getElementById('sim-wallet').value})
                });
                const result = await response.json();
                if (!response.ok || !result.success) throw Error();
                location.assign('thank-you.php?order=' + encodeURIComponent(data.order_id));
            } catch {
                status.textContent = 'Could not confirm the result. Check order history before retrying.';
                buttons.forEach(b => b.disabled = false);
                modal.oncancel = null;
            }
        };
    }
    if (window.QRCode) {
        try { new QRCode(code,{text:'DEMO ONLY / ' + data.order_id,width:132,height:132}); }
        catch { code.replaceChildren(); }
    }
}

function showPayMongoQRCode(paymentData) {
    const modal = document.getElementById('qrCodeModal');
    const qrClose = document.getElementById('qr-close');
    const qrcodeContainer = document.getElementById('qrcode');
    const qrOrderId = document.getElementById('qr-order-id');
    const qrAmount = document.getElementById('qr-amount');
    const qrPaymentLink = document.getElementById('qr-payment-link');
    
    if (!modal || !paymentData || !paymentData.checkout_url) {
        console.error('QR Code modal or payment data missing');
        return;
    }
    
    // Clear existing QR code
    if (qrcodeContainer) {
        qrcodeContainer.innerHTML = '';
    }
    
    // Set order info
    if (qrOrderId) {
        qrOrderId.textContent = paymentData.order_id || 'N/A';
    }
    if (qrAmount) {
        qrAmount.textContent = '₱' + (paymentData.amount || 0).toFixed(2);
    }
    if (qrPaymentLink && paymentData.checkout_url) {
        qrPaymentLink.href = paymentData.checkout_url;
    }
    
    // Generate QR code with responsive size
    if (typeof QRCode !== 'undefined' && qrcodeContainer) {
        try {
            // Determine QR code size based on screen width
            const screenWidth = window.innerWidth;
            let qrSize = 256; // Default size
            if (screenWidth <= 400) {
                qrSize = 200; // Smaller for very small screens
            } else if (screenWidth <= 600) {
                qrSize = 220; // Medium for small screens
            }
            
            new QRCode(qrcodeContainer, {
                text: paymentData.checkout_url,
                width: qrSize,
                height: qrSize,
                colorDark: '#000000',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.H
            });
        } catch (error) {
            console.error('Error generating QR code:', error);
            qrcodeContainer.innerHTML = `
                <div style="padding: 20px; background: #f5f5f5; border-radius: 8px; text-align: center;">
                    <p style="color: #666; margin: 0;">QR Code generation failed. Please use the link below to pay.</p>
                </div>
            `;
        }
    } else {
        // Fallback if QRCode library not loaded
        qrcodeContainer.innerHTML = `
            <div style="padding: 20px; background: #f5f5f5; border-radius: 8px; text-align: center;">
                <p style="color: #666; margin: 0;">QR Code library not loaded. Please use the link below to pay.</p>
            </div>
        `;
    }
    
    // Hide any other modals and popups first
    try {
        // Hide product modal if open
        const productModal = document.getElementById('product-modal');
        if (productModal) {
            productModal.classList.add('hidden');
            productModal.style.display = 'none';
        }
        
        // Hide checkout modal if open
        const checkoutModal = document.getElementById('checkout-modal');
        if (checkoutModal) {
            checkoutModal.style.display = 'none';
        }
        
        if (typeof hidePopup === 'function') {
            hidePopup();
        }
    } catch (e) {
        console.warn('Could not hide popup:', e);
    }
    
    // Store order id for polling and 'I've Paid' handler
    _qrOrderId = paymentData.order_id || null;

    // Reset status message
    const statusEl = document.getElementById('qr-payment-status');
    if (statusEl) { statusEl.style.display = 'none'; statusEl.textContent = ''; }

    // Show modal with high z-index and prevent body scroll
    modal.classList.remove('hidden');
    modal.style.display = 'flex';
    modal.style.zIndex = '10000';
    modal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('modal-open');
    
    // Ensure backdrop covers everything
    modal.style.position = 'fixed';
    modal.style.top = '0';
    modal.style.left = '0';
    modal.style.width = '100%';
    modal.style.height = '100%';
    
    // Close button handler
    if (qrClose) {
        qrClose.onclick = closeQRCodeModal;
    }
    
    // Close on backdrop click
    modal.onclick = function(e) {
        if (e.target === modal) {
            closeQRCodeModal();
        }
    };

    // Start auto-polling every 5 seconds
    if (_qrPollingInterval) clearInterval(_qrPollingInterval);
    _qrPollingInterval = setInterval(async () => {
        if (!_qrOrderId) return;
        try {
            const paid = await verifyPayMongoPayment(_qrOrderId, false);
            if (paid) {
                clearInterval(_qrPollingInterval);
                _qrPollingInterval = null;
                // Redirect to thank-you/receipt page
                const basePath = window.location.pathname.split('/public/')[0];
                window.location.href = basePath + '/public/customer/thank-you.php?order=' + encodeURIComponent(_qrOrderId);
            }
        } catch (e) { /* silent poll failure */ }
    }, 5000);
}

// Close QR Code Modal
function closeQRCodeModal() {
    // Stop polling
    if (_qrPollingInterval) { clearInterval(_qrPollingInterval); _qrPollingInterval = null; }
    _qrOrderId = null;
    const modal = document.getElementById('qrCodeModal');
    if (modal) {
        modal.classList.add('hidden');
        modal.style.display = 'none';
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('modal-open');
        // Clear QR code
        const qrcodeContainer = document.getElementById('qrcode');
        if (qrcodeContainer) {
            qrcodeContainer.innerHTML = '';
        }
    }
}

/**
 * Verify PayMongo payment status via gcash-verify.php.
 * @param {string} orderId - The human-readable order ID (e.g. ORD-20240101-0001)
 * @param {boolean} showStatus - Whether to update the #qr-payment-status element
 * @returns {Promise<boolean>} true if payment is confirmed paid
 */
async function verifyPayMongoPayment(orderId, showStatus = true) {
    const statusEl = document.getElementById('qr-payment-status');
    try {
        const apiBaseUrl = (typeof getAPIBaseURL === 'function') ? getAPIBaseURL() : (window.API_BASE_URL || '');
        const verifyUrl = apiBaseUrl + '/payments/gcash-verify.php?order_id=' + encodeURIComponent(orderId);
        const response = await fetch(verifyUrl);
        const data = await response.json();

        if (data && data.success && data.data && data.data.status === 'Paid') {
            if (showStatus && statusEl) {
                statusEl.style.display = 'block';
                statusEl.style.background = '#d4edda';
                statusEl.style.color = '#155724';
                statusEl.style.border = '1px solid #c3e6cb';
                statusEl.textContent = '✅ Payment confirmed! Redirecting to your receipt...';
            }
            return true;
        } else {
            if (showStatus && statusEl) {
                statusEl.style.display = 'block';
                statusEl.style.background = '#fff3cd';
                statusEl.style.color = '#856404';
                statusEl.style.border = '1px solid #ffeeba';
                statusEl.textContent = '⏳ Payment not yet confirmed. Please complete your payment and try again.';
            }
            return false;
        }
    } catch (err) {
        if (showStatus && statusEl) {
            statusEl.style.display = 'block';
            statusEl.style.background = '#f8d7da';
            statusEl.style.color = '#721c24';
            statusEl.style.border = '1px solid #f5c6cb';
            statusEl.textContent = '❌ Could not verify payment. Please try again.';
        }
        return false;
    }
}

/**
 * Called by the "I've Paid" button in the QR modal.
 * Verifies payment then redirects to the receipt/thank-you page.
 */
async function handleIvePaid() {
    const btn = document.getElementById('ive-paid-btn');
    if (btn) { btn.disabled = true; btn.textContent = 'Verifying...'; }

    const orderId = _qrOrderId;
    if (!orderId) {
        const statusEl = document.getElementById('qr-payment-status');
        if (statusEl) {
            statusEl.style.display = 'block';
            statusEl.style.background = '#f8d7da';
            statusEl.style.color = '#721c24';
            statusEl.style.border = '1px solid #f5c6cb';
            statusEl.textContent = '❌ Order ID not found. Please refresh and try again.';
        }
        if (btn) { btn.disabled = false; btn.textContent = "✅ I've Paid — Show My Receipt"; }
        return;
    }

    const paid = await verifyPayMongoPayment(orderId, true);

    if (paid) {
        // Stop polling and redirect to receipt
        if (_qrPollingInterval) { clearInterval(_qrPollingInterval); _qrPollingInterval = null; }
        const basePath = window.location.pathname.split('/public/')[0];
        window.location.href = basePath + '/public/customer/thank-you.php?order=' + encodeURIComponent(orderId);
    } else {
        if (btn) { btn.disabled = false; btn.textContent = "✅ I've Paid — Show My Receipt"; }
    }
}

// Expose to global scope for inline onclick in drinks.php
window.handleIvePaid = handleIvePaid;

window.addEventListener("DOMContentLoaded", () => {
    // Public page: allow visiting the menu without logging in.
    // No informational popup is displayed for guests — page loads silently.
    // Keep a light debug trace for diagnostics.
    console.debug('drinks.js: visitor isLoggedIn=', sessionStorage.getItem('isLoggedIn'));

    // DOM references
    const productsContainer = document.getElementById("products");
    const cartItemsEl = document.getElementById("cart-items");
    const totalDisplay = document.getElementById("total");
    const checkoutBtn = document.getElementById("checkout-btn");
    const clearOrderBtn = document.getElementById("clear-order");

    // Modal references
    const modalBackdrop = document.getElementById("modal-backdrop");
    const modalClose = document.getElementById("modal-close");
    const modalImg = document.getElementById("modal-img");
    const modalName = document.getElementById("modal-name");
    const modalDesc = document.getElementById("modal-desc");
    const sizeButtons = [...document.querySelectorAll(".size-btn")];
    const specialButtons = [...document.querySelectorAll(".special-btn")];
    const qtyDisplay = document.getElementById("qty-display");
    const qtyIncrease = document.getElementById("qty-increase");
    const qtyDecrease = document.getElementById("qty-decrease");
    const notesInput = document.getElementById("notes");
    const modalPriceEl = document.getElementById("modal-price");
    let addConfirmBtn = document.getElementById("add-confirm-btn");
    let isProcessingAdd = false; // guard to avoid duplicate handling when multiple listeners fire
    const modalCancelBtn = document.getElementById('modal-cancel-btn');

    // State
    let cart = [];
    let modalState = { productId: null, size: "Regular", qty: 1, special: "None", notes: "" };

    // Load saved cart from localStorage (for re-order functionality)
    function loadSavedCart() {
        try {
            // Get current user info
            const currentUser = JSON.parse(sessionStorage.getItem('currentUser') || localStorage.getItem('currentUser') || '{}');
            const userKey = encodeURIComponent(((currentUser && (currentUser.email || currentUser.username)) || 'guest').toLowerCase());
            const savedCartKey = `saved_cart_${userKey}`;
            
            // Try to load saved cart
            const savedCartStr = localStorage.getItem(savedCartKey);
            if (savedCartStr) {
                const savedCart = JSON.parse(savedCartStr);
                if (Array.isArray(savedCart) && savedCart.length > 0) {
                    // Restore cart with saved items
                    cart = savedCart.map(item => ({
                        cartId: item.cartId || Date.now() + Math.random(),
                        productId: item.productId || 0,
                        name: item.name || '',
                        img: item.img || '',
                        size: item.size || 'Regular',
                        special: item.special || 'None',
                        notes: item.notes || '',
                        qty: item.qty || 1,
                        unitPrice: item.unitPrice || parseFloat(item.price || 0)
                    }));
                    
                    // Update cart UI immediately
                    updateCartUI();
                    
                    // Clear the saved cart after loading (one-time restore)
                    localStorage.removeItem(savedCartKey);
                    
                    // Show notification if cart was restored
                    if (typeof showToast === 'function') {
                        showToast('success', 'Cart Restored', `Restored ${cart.length} item(s) from your previous order`);
                    }
                    
                    console.log('✅ Cart restored from saved order:', cart.length, 'items');
                }
            }
        } catch (error) {
            console.warn('Failed to load saved cart:', error);
        }
    }

    // No-op: default menu behavior handled by ensureDefaultMenuOnLoad and DEFAULT_MENU_ITEMS
    function initializeDefaultMenuItems() { }

    // Ensure modal is hidden on load
    if (modalBackdrop) {
        modalBackdrop.style.display = "none";
        modalBackdrop.classList.add("hidden");
        modalBackdrop.setAttribute("aria-hidden", "true");
    }

            // Inline login modal helpers (shown on Checkout when visitor not logged in)
            function showLoginModal() {
                console.debug('showLoginModal called');
                const modal = document.getElementById('login-modal');
                if (!modal) { console.warn('login-modal not found'); return; }
                modal.classList.remove('hidden');
                modal.style.display = 'flex';
                modal.setAttribute('aria-hidden', 'false');
                document.body.classList.add('modal-open');

                // wire once
                if (modal.dataset.wired === 'true') return;
                modal.dataset.wired = 'true';

                const closeBtn = document.getElementById('login-close');
                const cancelBtn = document.getElementById('login-cancel');
                const submitBtn = document.getElementById('login-submit');
                const guestBtn = document.getElementById('guest-checkout');
                const userEl = document.getElementById('inline-username');
                const passEl = document.getElementById('inline-password');

                function hide() { hideLoginModal(); }
                if (closeBtn) closeBtn.addEventListener('click', hide);
                if (cancelBtn) cancelBtn.addEventListener('click', hide);

                // Guest checkout button handler
                if (guestBtn) guestBtn.addEventListener('click', () => {
                    hideLoginModal();
                    // Proceed directly to checkout without authentication
                    setTimeout(() => { proceedToCheckout(); }, 120);
                });

                if (submitBtn) submitBtn.addEventListener('click', () => {
                    const ident = (userEl?.value || '').trim();
                    const pass = (passEl?.value || '');
                    if (!ident || !pass) { alert('Please enter username/email and password'); return; }
                    const users = JSON.parse(localStorage.getItem('jessie_users') || '[]');
                    const found = users.find(u => (u.email === ident || u.username === ident) && u.password === pass);
                    if (!found) { alert('Incorrect username/email or password'); return; }
                    sessionStorage.setItem('isLoggedIn', 'true');
                    sessionStorage.setItem('currentUser', JSON.stringify(found));
                    hideLoginModal();
                    setTimeout(() => { const cb = document.getElementById('checkout-btn'); if (cb) cb.click(); }, 120);
                });
            }

            function hideLoginModal() {
                const modal = document.getElementById('login-modal');
                if (!modal) return;
                modal.classList.add('hidden');
                modal.style.display = 'none';
                modal.setAttribute('aria-hidden', 'true');
                document.body.classList.remove('modal-open');
        }

    // Render product cards using synced menu
    function renderProducts() {
        if (!productsContainer) {
            console.error('❌ renderProducts - productsContainer not found');
            console.error('❌ Looking for element with id="products"');
            return;
        }
        console.log('✅ productsContainer found');
        
        const PRODUCTS = getMenuItems();
        console.log('🎨 renderProducts - Got', PRODUCTS.length, 'menu items');
        console.log('🎨 Full products array:', PRODUCTS);
        
        // Debug: Check localStorage
        const storedMenu = JSON.parse(localStorage.getItem("jessie_menu") || "[]");
        console.log('🔍 Stored menu in localStorage:', storedMenu.length, 'items');
        console.log('🔍 Sample stored item:', storedMenu[0]);
        
        productsContainer.innerHTML = "";
        if (PRODUCTS.length === 0) {
            console.warn('⚠️ No products to render, showing empty state');
            // Try to force initialize one more time
            const defaults = DEFAULT_MENU_ITEMS.map(i => Object.assign({}, i));
            localStorage.setItem('jessie_menu', JSON.stringify(defaults));
            console.log('✅ Forced re-initialization with', defaults.length, 'default items');
            
            productsContainer.innerHTML = `
                <div class="empty-state">
                    <i class="fas fa-glass-water"></i>
                    <h3>Menu Coming Soon!</h3>
                    <p>Our delicious sugarcane drinks are being prepared. Please check back later for our refreshing menu!</p>
                    <p style="margin-top: 10px; font-size: 12px; color: #999;">If you see this message, please refresh the page.</p>
                </div>
            `;
            
            // Try to render again after a short delay
            setTimeout(() => {
                const retryProducts = getMenuItems();
                if (retryProducts.length > 0) {
                    console.log('✅ Retry successful, rendering', retryProducts.length, 'items');
                    renderProducts();
                }
            }, 500);
            return;
        }

        PRODUCTS.forEach(p => {
            const isAvailable = p.isAvailable !== false && p.is_available !== false;
            const card = document.createElement("div");
            card.className = `product ${isAvailable ? '' : 'product-out-of-stock'}`;
            // Get image from both img and image fields, prioritize data URLs
            let imgSrc = p.img || p.image || '';
            if (imgSrc && imgSrc.trim() !== '') {
                imgSrc = normalizeImagePath(imgSrc);
            }
            console.log('🖼️ Image for', p.name, ':', imgSrc ? (imgSrc.substring(0, 80) + (imgSrc.length > 80 ? '...' : '')) : 'EMPTY', '| Raw:', p.img || p.image || 'none');
            
            // Use image if available, otherwise show placeholder
            const defaultSvg = 'data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect width="100" height="100" fill="%23FFD966"/><text x="50" y="55" font-size="30" fill="%23146B33" text-anchor="middle">🥤</text></svg>';
            
            // Build card HTML - set image src directly to avoid escaping issues with data URLs
            card.innerHTML = `
                <div class="product-image-container"></div>
                <h3>${escapeHtml(p.name)}</h3>
                <p>${escapeHtml(p.desc || '')}</p>
                <div class="price">
                    <div class="price-pill"><span class="price-label">Regular</span> <span class="price-amt">₱${(p.priceRegular || 0).toFixed(2)}</span></div>
                    <div class="price-pill"><span class="price-label">Tall</span> <span class="price-amt">₱${(p.priceTall || p.priceRegular || 0).toFixed(2)}</span></div>
                </div>
                ${isAvailable ? '' : '<div class="stock-status-text">Out of Stock</div>'}
                <div class="add-btn-container">
                    <button class="add-btn" data-id="${p.id}" ${isAvailable ? '' : 'disabled'}>${isAvailable ? 'Add to Cart' : 'Out of Stock'}</button>
                </div>
            `;
            
            // Set image src after creating the element to avoid HTML escaping issues with data URLs
            const imgContainer = card.querySelector('.product-image-container');
            // Show image if we have a valid source (data URL, http/https, or file path)
            if (imgSrc && imgSrc.trim() !== '') {
                const img = document.createElement('img');
                img.src = imgSrc;
                img.alt = p.name || 'Product image';
                img.style.display = 'block';
                img.style.width = '190px';
                img.style.height = '190px';
                img.style.objectFit = 'cover';
                img.style.borderRadius = '12px';
                img.onerror = function() {
                    console.error('❌ Image failed to load for', p.name, ':', imgSrc.substring(0, 50));
                    this.onerror = null;
                    // Replace with placeholder div
                    const placeholder = document.createElement('div');
                    placeholder.className = 'no-image-placeholder';
                    placeholder.textContent = '🥤';
                    imgContainer.innerHTML = '';
                    imgContainer.appendChild(placeholder);
                };
                img.onload = function() {
                    console.log('✅ Image loaded successfully for', p.name);
                };
                imgContainer.appendChild(img);
            } else {
                console.warn('⚠️ No image source for', p.name);
                const placeholder = document.createElement('div');
                placeholder.className = 'no-image-placeholder';
                placeholder.textContent = '🥤';
                imgContainer.appendChild(placeholder);
            }

            const btn = card.querySelector(".add-btn");
            if (btn) {
                btn.addEventListener("click", (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    if (!isAvailable) {
                        alert(`${p.name} is currently out of stock.`);
                        return;
                    }
                    openModal(p.id);
                });
            }
            productsContainer.appendChild(card);
        });
    }

    // Get minimum quantity based on price and cart contents
    // If drink is below ₱100 AND cart is empty, require 2 pieces
    // If drink is below ₱100 BUT cart has ANY items, allow 1 piece
    // If drink is ₱100 or above, allow 1 piece
    function getMinQuantity(product, size, cartItems = []) {
        let basePrice = 0;
        switch(size) {
            case "Regular":
                basePrice = product.priceRegular || 0;
                break;
            case "Tall":
                basePrice = (product.priceTall || product.priceRegular) || 0;
                break;
            default:
                basePrice = product.priceRegular || 0;
        }
        
        // If price is 100 or above, no minimum restriction
        if (basePrice >= 100) {
            console.debug(`[getMinQuantity] ${product.name} (${size}) - Price ₱${basePrice} >= ₱100 → MIN QTY = 1`);
            return 1;
        }
        
        // Price is below 100 - check if cart has any items
        // If cart is empty, require 2 pieces minimum
        // If cart has any items (regardless of product type or size), allow 1 piece
        const cartHasItems = cartItems && Array.isArray(cartItems) && cartItems.length > 0;
        const minQty = cartHasItems ? 1 : 2;
        console.debug(`[getMinQuantity] ${product.name} (${size}) - Price ₱${basePrice} < ₱100, Cart items: ${cartItems.length} → MIN QTY = ${minQty}`);
        return minQty;
    }

    // Open modal (for Add/Edit)
    function openModal(productId) {
        const PRODUCTS = getMenuItems();
        const product = PRODUCTS.find(x => String(x.id) === String(productId));
        if (!product || !modalBackdrop) return;
        if (product.isAvailable === false || product.is_available === false) {
            alert(`${product.name} is currently out of stock.`);
            return;
        }

        // Set initial quantity based on minimum requirement
        const minQty = getMinQuantity(product, "Regular", cart);
        modalState = { productId, size: "Regular", qty: minQty, special: "None", notes: "" };
        if (modalImg) modalImg.src = normalizeImagePath(product.img) || "";
        if (modalName) modalName.textContent = product.name || "";
        if (modalDesc) modalDesc.textContent = product.desc || "";
        if (notesInput) notesInput.value = "";
        // If qtyDisplay is an input (made editable), set its value; otherwise fallback to textContent
        if (qtyDisplay) {
            try {
                if (typeof qtyDisplay.value !== 'undefined') {
                    qtyDisplay.value = String(modalState.qty);
                    // Set min attribute
                    if (qtyDisplay.setAttribute) {
                        qtyDisplay.setAttribute('min', minQty);
                    }
                } else {
                    qtyDisplay.textContent = String(modalState.qty);
                }
            } catch (err) { 
                try { 
                    qtyDisplay.textContent = String(modalState.qty);
                    if (qtyDisplay.setAttribute) {
                        qtyDisplay.setAttribute('min', minQty);
                    }
                } catch (e) {} 
            }
        }
        
        // Show minimum quantity notice if applicable
        updateMinQuantityNotice(product, "Regular");

        sizeButtons.forEach(b => {
            const ds = (b.dataset && b.dataset.size) || b.getAttribute && b.getAttribute('data-size') || '';
            b.classList.toggle('active', ds === 'Regular');
        });
        specialButtons.forEach(b => b.classList.toggle("active", b.dataset.special === "None"));
        updateModalPrice();

        modalBackdrop.classList.remove("hidden");
        modalBackdrop.style.display = "flex";
        modalBackdrop.setAttribute("aria-hidden", "false");
        document.body.classList.add("modal-open");

        // Ensure the confirm button gets its handler after modal is inserted into DOM
        // (the modal may be rendered or moved by other code, so query it each time)
        try {
            addConfirmBtn = document.getElementById('add-confirm-btn');
            if (addConfirmBtn) {
                // remove first to avoid duplicate listeners
                addConfirmBtn.removeEventListener('click', handleAddConfirm);
                addConfirmBtn.addEventListener('click', handleAddConfirm);
                // mark the button so delegated click handler knows a direct listener exists
                try { addConfirmBtn.dataset.handlerAttached = 'true'; } catch (err) { /* ignore */ }
            }
        } catch (err) {
            // non-fatal
            console.error('Failed to attach add-confirm handler:', err);
        }
    }

    function closeModal() {
        if (!modalBackdrop) return;
        modalBackdrop.classList.add("hidden");
        modalBackdrop.style.display = "none";
        modalBackdrop.setAttribute("aria-hidden", "true");
        document.body.classList.remove("modal-open");
        // clear handler flag to ensure delegated handler can work correctly next time
        try {
            if (addConfirmBtn && addConfirmBtn.dataset) delete addConfirmBtn.dataset.handlerAttached;
        } catch (err) { /* ignore */ }
    }

    // Quick-add: add a product to cart as Regular size, qty 1 (used by Add to Cart buttons)
    function addToCartQuick(productId) {
        const PRODUCTS = getMenuItems();
        const product = PRODUCTS.find(x => String(x.id) === String(productId));
        if (!product) return;
        if (product.isAvailable === false || product.is_available === false) {
            alert(`${product.name} is currently out of stock.`);
            return;
        }

        const basePrice = Number(product.priceRegular || 0);
        const unitPrice = basePrice; // no extras when quick-adding

        const existingIndex = cart.findIndex(item =>
            item.productId === productId &&
            item.size === 'Regular' &&
            item.special === 'None' &&
            (item.notes || '') === ''
        );

        if (existingIndex > -1) {
            cart[existingIndex].qty += 1;
            showToast && showToast('success', 'Cart Updated', `Added 1 more ${product.name} to cart`);
        } else {
            cart.push({
                cartId: Date.now() + Math.random(),
                productId: productId,
                name: product.name,
                img: normalizeImagePath(product.img),
                size: 'Regular',
                special: 'None',
                notes: '',
                qty: 1,
                unitPrice: unitPrice
            });
            showToast && showToast('success', 'Added to Cart', `${product.name} added to your order!`);
        }

        updateCartUI();
    }

    // Update minimum quantity notice
    function updateMinQuantityNotice(product, size) {
        const minQty = getMinQuantity(product, size, cart);
        let noticeEl = document.getElementById('min-qty-notice');
        if (!noticeEl) {
            // Create notice element if it doesn't exist
            noticeEl = document.createElement('div');
            noticeEl.id = 'min-qty-notice';
            noticeEl.style.cssText = 'margin-top: 10px; padding: 8px; background: #fff3cd; border: 1px solid #ffc107; border-radius: 4px; font-size: 12px; color: #856404;';
            const modalRight = document.querySelector('.modal-right');
            if (modalRight) {
                const pricePreview = document.querySelector('.price-preview');
                if (pricePreview && pricePreview.parentNode) {
                    pricePreview.parentNode.insertBefore(noticeEl, pricePreview);
                } else {
                    modalRight.appendChild(noticeEl);
                }
            }
        }
        
        if (minQty > 1) {
            // Get base price to provide context
            let basePrice = 0;
            switch(size) {
                case "Regular":
                    basePrice = product.priceRegular || 0;
                    break;
                case "Tall":
                    basePrice = (product.priceTall || product.priceRegular) || 0;
                    break;
                default:
                    basePrice = product.priceRegular || 0;
            }
            const cartEmpty = !cart || cart.length === 0;
            noticeEl.textContent = cartEmpty 
                ? `⚠️ Minimum order: ${minQty} pieces for drinks below ₱100 (when ordering alone)`
                : `✓ You can order 1 piece with other items in cart`;
            noticeEl.style.display = 'block';
        } else {
            noticeEl.style.display = 'none';
        }
    }

    // Update price preview inside modal
function updateModalPrice() {
    const PRODUCTS = getMenuItems();
    const product = PRODUCTS.find(p => p.id === modalState.productId);
    if (!product) {
        modalPriceEl.textContent = `₱0.00`;
        return;
    }

    // Get base price based on selected size - FIXED
    let basePrice = 0;
    switch(modalState.size) {
        case "Regular":
            basePrice = product.priceRegular || 0;
            break;
        case "Tall":
            basePrice = (product.priceTall || product.priceRegular) || 0;
            break;
        default:
            basePrice = product.priceRegular || 0; // Default to regular
    }
    
    // Update minimum quantity notice when size changes
    updateMinQuantityNotice(product, modalState.size);
    
    // Enforce minimum quantity
    const minQty = getMinQuantity(product, modalState.size, cart);
    if (modalState.qty < minQty) {
        modalState.qty = minQty;
        writeQtyToDisplay(modalState.qty);
    }
    
    const extra = modalState.special === "No Ice" ? 20 : 0;
    const total = (basePrice + extra) * modalState.qty;
    modalPriceEl.textContent = `₱${total.toFixed(2)}`;
}
    

    // Modal controls wiring (size, special, qty, notes)
    sizeButtons.forEach(btn => {
        btn.addEventListener("click", () => {
            sizeButtons.forEach(b => b.classList.remove("active"));
            btn.classList.add("active");
            // dataset.size should already be "Regular" or "Tall"
            modalState.size = btn.dataset.size || btn.getAttribute('data-size') || "Regular";
            
            // Update quantity to meet minimum requirement for new size
            const PRODUCTS = getMenuItems();
            const product = PRODUCTS.find(p => p.id === modalState.productId);
            if (product) {
                const minQty = getMinQuantity(product, modalState.size, cart);
                if (modalState.qty < minQty) {
                    modalState.qty = minQty;
                    writeQtyToDisplay(modalState.qty);
                }
            }
            
            updateModalPrice();
        });
    });

    specialButtons.forEach(btn => {
        btn.addEventListener("click", () => {
            specialButtons.forEach(b => b.classList.remove("active"));
            btn.classList.add("active");
            modalState.special = btn.dataset.special || "None";
            updateModalPrice();
        });
    });

    // Helper to read and normalize quantity from the display/input
    function readQtyFromDisplay() {
        try {
            if (!qtyDisplay) {
                const PRODUCTS = getMenuItems();
                const product = PRODUCTS.find(p => p.id === modalState.productId);
                return product ? getMinQuantity(product, modalState.size, cart) : 1;
            }
            // If input element, use valueAsNumber where available
            if (typeof qtyDisplay.value !== 'undefined') {
                const n = Number(qtyDisplay.value);
                const PRODUCTS = getMenuItems();
                const product = PRODUCTS.find(p => p.id === modalState.productId);
                const minQty = product ? getMinQuantity(product, modalState.size, cart) : 1;
                if (!Number.isFinite(n) || n < minQty) return minQty;
                return Math.max(minQty, Math.floor(n));
            }
            const n = parseInt(qtyDisplay.textContent || qtyDisplay.innerText || '1', 10);
            const PRODUCTS = getMenuItems();
            const product = PRODUCTS.find(p => p.id === modalState.productId);
            const minQty = product ? getMinQuantity(product, modalState.size, cart) : 1;
            if (isNaN(n) || n < minQty) return minQty;
            return Math.max(minQty, n);
        } catch (err) {
            const PRODUCTS = getMenuItems();
            const product = PRODUCTS.find(p => p.id === modalState.productId);
            return product ? getMinQuantity(product, modalState.size, cart) : 1;
        }
    }

    function writeQtyToDisplay(val) {
        if (!qtyDisplay) return;
        try {
            const PRODUCTS = getMenuItems();
            const product = PRODUCTS.find(p => p.id === modalState.productId);
            const minQty = product ? getMinQuantity(product, modalState.size, cart) : 1;
            const s = String(Math.max(minQty, Math.floor(Number(val) || minQty)));
            if (typeof qtyDisplay.value !== 'undefined') {
                qtyDisplay.value = s;
                // Set min attribute on input
                if (qtyDisplay.setAttribute) {
                    qtyDisplay.setAttribute('min', minQty);
                }
            } else {
                qtyDisplay.textContent = s;
            }
        } catch (err) {
            try { 
                const PRODUCTS = getMenuItems();
                const product = PRODUCTS.find(p => p.id === modalState.productId);
                const minQty = product ? getMinQuantity(product, modalState.size, cart) : 1;
                qtyDisplay.textContent = String(Math.max(minQty, val)); 
            } catch (e) { }
        }
    }

    qtyIncrease && qtyIncrease.addEventListener("click", () => {
        modalState.qty = (modalState.qty || 1) + 1;
        writeQtyToDisplay(modalState.qty);
        updateModalPrice();
    });

    qtyDecrease && qtyDecrease.addEventListener("click", () => {
        const PRODUCTS = getMenuItems();
        const product = PRODUCTS.find(p => p.id === modalState.productId);
        const minQty = product ? getMinQuantity(product, modalState.size, cart) : 1;
        modalState.qty = Math.max(minQty, (modalState.qty || minQty) - 1);
        writeQtyToDisplay(modalState.qty);
        updateModalPrice();
    });

    // Allow typing directly into the quantity input (if present)
    if (qtyDisplay && typeof qtyDisplay.addEventListener === 'function') {
        qtyDisplay.addEventListener('input', (e) => {
            const v = readQtyFromDisplay();
            // update state and price live; keep minimum of 1
            modalState.qty = v;
            updateModalPrice();
        });

        // On blur ensure a valid value is present
        qtyDisplay.addEventListener('blur', (e) => {
            const v = readQtyFromDisplay();
            modalState.qty = v;
            writeQtyToDisplay(modalState.qty);
            updateModalPrice();
        });
        
        // Set min attribute on input element
        const PRODUCTS = getMenuItems();
        const product = PRODUCTS.find(p => p.id === modalState.productId);
        if (product && qtyDisplay.setAttribute) {
            const minQty = getMinQuantity(product, modalState.size, cart);
            qtyDisplay.setAttribute('min', minQty);
        }
    }

    notesInput && notesInput.addEventListener("input", (e) => {
        modalState.notes = e.target.value || "";
    });

    // Modal cancel button closes the modal without adding to cart
    if (modalCancelBtn) {
        modalCancelBtn.addEventListener('click', (e) => {
            e.preventDefault();
            closeModal();
        });
    }

    // Add to cart confirm handler
    function handleAddConfirm(e) {
        // Prevent duplicate execution from multiple handlers or rapid clicks.
        // Time-based throttle: ignore calls within 600ms of the last call.
        const now = Date.now();
        if (handleAddConfirm._lastCall && (now - handleAddConfirm._lastCall) < 600) {
            console.debug && console.debug('handleAddConfirm: ignored due to rapid repeat');
            return;
        }
        handleAddConfirm._lastCall = now;

        // Re-entrancy guard shared across delegated and direct handlers
        if (isProcessingAdd) {
            console.debug && console.debug('handleAddConfirm: already processing, ignoring');
            return;
        }
        isProcessingAdd = true;

        // Prevent duplicate execution: if the button is disabled, bail out.
        if (addConfirmBtn && addConfirmBtn.disabled) {
            console.debug && console.debug('handleAddConfirm: ignored because button is disabled');
            isProcessingAdd = false;
            return;
        }

        // disable immediately to guard against duplicate handlers/clicks
        try { if (addConfirmBtn) addConfirmBtn.disabled = true; } catch (err) { /* ignore */ }
        // re-enable after short delay
        setTimeout(() => { try { if (addConfirmBtn) addConfirmBtn.disabled = false; } catch (err) { } }, 400);
        console.debug && console.debug('handleAddConfirm invoked, qty=', modalState.qty);

        try {
            const PRODUCTS = getMenuItems();
            const product = PRODUCTS.find(p => p.id === modalState.productId);
            if (!product) return;
            if (product.isAvailable === false || product.is_available === false) {
                alert(`${product.name} is currently out of stock.`);
                closeModal();
                return;
            }

            // Get base price based on selected size - now Regular/Tall
            let basePrice = 0;
            switch(modalState.size) {
                case "Regular":
                    basePrice = product.priceRegular || 0;
                    break;
                case "Tall":
                    basePrice = (product.priceTall || product.priceRegular) || 0;
                    break;
                default:
                    basePrice = product.priceRegular || 0;
            }
            const noIceExtra = modalState.special === "No Ice" ? 20 : 0;
            const unitPrice = basePrice + noIceExtra;
            
            // Validate minimum quantity - pass cart to check if this is the only drink type
            const minQty = getMinQuantity(product, modalState.size, cart);
            if (modalState.qty < minQty) {
                const cartEmpty = !cart || cart.length === 0;
                const message = cartEmpty 
                    ? `Drinks below ₱100 require minimum ${minQty} pieces when ordering alone.\n\nYou can order just 1 piece if you add another item to your cart.`
                    : `Minimum order quantity is ${minQty} pieces.\n\nPlease increase the quantity to at least ${minQty}.`;
                alert(message);
                modalState.qty = minQty;
                writeQtyToDisplay(modalState.qty);
                updateModalPrice();
                isProcessingAdd = false;
                return;
            }

            // merge identical (product+size+special+notes)
            const existingIndex = cart.findIndex(item =>
                item.productId === modalState.productId &&
                item.size === modalState.size &&
                item.special === modalState.special &&
                item.notes === modalState.notes
            );

            // If editing an existing cart item, update it instead of adding new
            if (modalState && modalState.editingCartId) {
                const editId = String(modalState.editingCartId);
                const idxToEdit = cart.findIndex(i => String(i.cartId) === editId);
                if (idxToEdit > -1) {
                    cart[idxToEdit].productId = modalState.productId;
                    cart[idxToEdit].size = modalState.size;
                    cart[idxToEdit].special = modalState.special;
                    cart[idxToEdit].notes = modalState.notes;
                    cart[idxToEdit].qty = modalState.qty;
                    cart[idxToEdit].unitPrice = unitPrice;
                    if (typeof showToast === 'function') showToast('success', 'Cart Updated', `${product.name} updated in your cart`);
                } else {
                    // fallback to add new if the original item no longer exists
                    cart.push({
                        cartId: Date.now() + Math.random(),
                        productId: modalState.productId,
                        name: product.name,
                        img: normalizeImagePath(product.img),
                        size: modalState.size,
                        special: modalState.special,
                        notes: modalState.notes,
                        qty: modalState.qty,
                        unitPrice: unitPrice
                    });
                    if (typeof showToast === 'function') showToast('success', 'Added to Cart', `${product.name} added to your order!`);
                }
                // clear editing flag after applying
                try { delete modalState.editingCartId; } catch (err) { modalState.editingCartId = null; }
            } else if (existingIndex > -1) {
                cart[existingIndex].qty += modalState.qty;
                if (typeof showToast === 'function') showToast('success', 'Cart Updated', `Added ${modalState.qty} more ${product.name} to cart!`);
            } else {
                cart.push({
                    cartId: Date.now() + Math.random(),
                    productId: modalState.productId,
                    name: product.name,
                    img: normalizeImagePath(product.img),
                    size: modalState.size,
                    special: modalState.special,
                    notes: modalState.notes,
                    qty: modalState.qty,
                    unitPrice: unitPrice
                });
                if (typeof showToast === 'function') showToast('success', 'Added to Cart', `${product.name} added to your order!`);
            }

            updateCartUI();
            closeModal();
        } catch (err) {
            console.error('Failed to add to cart:', err);
        } finally {
            // ensure processing flag is cleared after a short delay to avoid races
            setTimeout(() => { try { isProcessingAdd = false; } catch (err) {} }, 300);
        }
    }

    // Fallback: delegate click events for dynamically rendered buttons
    document.addEventListener('click', function (ev) {
        const target = ev.target.closest && ev.target.closest('#add-confirm-btn');
        if (!target) return;
        ev.preventDefault();

        // If this button already has a direct handler attached (we set dataset.handlerAttached),
        // skip the delegated invocation to avoid double-handling.
        try {
            if (target.dataset && target.dataset.handlerAttached === 'true') return;
        } catch (err) {
            // ignore dataset access errors
        }

        // guard against re-entrancy or duplicate handlers
        if (isProcessingAdd) return;
        try {
            isProcessingAdd = true;
            handleAddConfirm(ev);
        } finally {
            // small timeout to prevent accidental double-taps from UI
            setTimeout(() => { isProcessingAdd = false; }, 250);
        }
    });

    // Discounts disabled: always return no discounts and zero reduction
    function calculateDiscounts(cartItems) {
        return { discounts: [], discountAmount: 0 };
    }

    // Update cart UI
    function updateCartUI() {
    cartItemsEl.innerHTML = "";
    let total = 0;

    if (cart.length === 0) {
        const emptyMessage = document.createElement('li');
        emptyMessage.className = 'cart-item';
        emptyMessage.innerHTML = `
            <div style="text-align: center; color: #666; font-style: italic; padding: 20px;">
                <i class="fas fa-shopping-cart" style="font-size: 2em; margin-bottom: 10px; display: block;"></i>
                Your cart is empty. Please add items from the menu.
            </div>
        `;
        cartItemsEl.appendChild(emptyMessage);
    } else {
            cart.forEach(item => {
                const subtotal = item.unitPrice * item.qty;
                total += subtotal;

                const li = document.createElement("li");
                li.className = "cart-item";
                li.innerHTML = `
                    <div class="meta">
                        <div class="name">${item.name} <span style="font-weight:600;">(${item.size})</span></div>
                        <div class="sub">${item.special}${item.notes ? " • " + item.notes : ""}</div>
                        <div class="item-price">₱${subtotal}</div>
                    </div>
                    <div class="actions">
                        <div class="qty-mini">
                            <button class="mini-decrease" data-id="${item.cartId}">−</button>
                            <div class="mini-qty">${item.qty}</div>
                            <button class="mini-increase" data-id="${item.cartId}">+</button>
                        </div>
                        <div class="action-buttons">
                            <button class="edit-item" data-id="${item.cartId}" title="Edit">Edit</button>
                            <button class="remove-item" data-id="${item.cartId}" title="Remove">Remove</button>
                        </div>
                    </div>
                `;
                cartItemsEl.appendChild(li);
            });
        }

        // Calculate discounts
        const { discounts, discountAmount } = calculateDiscounts(cart);
        const finalTotal = Math.max(0, total - discountAmount);
        
        // Display total with discount if applicable
        if (discountAmount > 0 && discounts.length > 0) {
            const discountText = discounts.map(d => d.label).join(', ');
            totalDisplay.innerHTML = `<div style="text-decoration: line-through; color: #999; font-size: 0.9em;">₱${total.toFixed(2)}</div><div style="color: #2E5D47; font-weight: bold;">₱${finalTotal.toFixed(2)}</div><div style="color: #10b981; font-size: 0.85em; margin-top: 4px;">Discount Applied: ${discountText}</div>`;
        } else {
            totalDisplay.textContent = `₱${finalTotal.toFixed(2)}`;
        }
        
        const jump = document.querySelector('.cart-jump');
        if (jump) {
            const count = cart.reduce((n, item) => n + Number(item.qty), 0);
            jump.textContent = count ? 'View cart (' + count + ') · ₱' + finalTotal.toFixed(2) + ' ↓' : 'View cart ↓';
        }

        // Store discount info in cart
        window.currentDiscount = { discountAmount, discounts, finalTotal };
        
        attachCartListeners();
    }

    // Attach dynamic cart listeners
    function attachCartListeners() {
        document.querySelectorAll(".mini-increase").forEach(btn => {
            btn.onclick = () => {
                const id = btn.dataset.id;
                const item = cart.find(i => `${i.cartId}` === id);
                if (item) {
                    item.qty++;
                    updateCartUI();
                    if (typeof showToast === 'function') showToast('info', 'Quantity Updated', `Increased ${item.name} to ${item.qty}`);
                }
            };
        });

        document.querySelectorAll(".mini-decrease").forEach(btn => {
            btn.onclick = () => {
                const id = btn.dataset.id;
                const idx = cart.findIndex(i => `${i.cartId}` === id);
                if (idx > -1) {
                    const item = cart[idx];
                    const PRODUCTS = getMenuItems();
                    const product = PRODUCTS.find(p => p.id === item.productId);
                    const minQty = product ? getMinQuantity(product, item.size, cart) : 1;
                    
                    if (item.qty > minQty) {
                        item.qty--;
                        updateCartUI();
                        if (typeof showToast === 'function') showToast('info', 'Quantity Updated', `Decreased ${item.name} to ${item.qty}`);
                    } else if (item.qty === minQty && minQty > 1) {
                        // Show message that minimum is reached
                        if (typeof showToast === 'function') showToast('warning', 'Minimum Quantity', `Minimum order is ${minQty} pieces for drinks below ₱100. Remove item to delete.`);
                    } else {
                        // minQty is 1, allow removal
                        const itemName = item.name;
                        cart.splice(idx, 1);
                        updateCartUI();
                        if (typeof showToast === 'function') showToast('warning', 'Item Removed', `${itemName} removed from cart`);
                    }
                }
            };
        });

        document.querySelectorAll(".remove-item").forEach(btn => {
            btn.onclick = () => {
                const id = btn.dataset.id;
                const idx = cart.findIndex(i => `${i.cartId}` === id);
                if (idx > -1) {
                    const itemName = cart[idx].name;
                    showPopup('warning', {
                        title: 'Remove Item',
                        message: `Are you sure you want to remove "${itemName}" from your cart?`,
                        actions: [
                            {
                                text: 'Cancel',
                                type: 'secondary',
                                handler: hidePopup
                            },
                            {
                                text: 'Remove',
                                type: 'primary',
                                handler: () => {
                                    // Remove the item, update UI and hide the confirmation
                                    cart.splice(idx, 1);
                                    updateCartUI();
                                    hidePopup();
                                    
                                    // Show toast notification instead of popup to avoid any redirect issues
                                    if (typeof showToast === 'function') {
                                        showToast('success', 'Item Removed', `${itemName} has been removed from your cart.`);
                                    }
                                    
                                    // Ensure we stay on the menu page - no redirects
                                    try { 
                                        if (typeof closeModal === 'function') {
                                            closeModal(); 
                                        }
                                    } catch (err) { 
                                        // ignore 
                                    }
                                }
                            }
                        ]
                    });
                }
            };
        });

        document.querySelectorAll(".edit-item").forEach(btn => {
            btn.onclick = () => {
                const id = btn.dataset.id;
                const item = cart.find(i => `${i.cartId}` === id);
                if (!item) return;
                // Open modal and populate it for editing the existing cart item
                // Set editingCartId so confirm handler knows to update instead of adding
                modalState.editingCartId = item.cartId;
                modalState.productId = item.productId;
                modalState.size = item.size;
                modalState.qty = item.qty;
                modalState.special = item.special;
                modalState.notes = item.notes || '';

                // Populate modal UI (reuse the same fields as openModal)
                const PRODUCTS = getMenuItems(); // Get synced menu
                const product = PRODUCTS.find(p => p.id === item.productId);
                if (modalImg) modalImg.src = item.img || (product && product.img) || '';
                if (modalName) modalName.textContent = item.name || (product && product.name) || '';
                if (modalDesc) modalDesc.textContent = (product && product.desc) || '';
                if (notesInput) notesInput.value = modalState.notes;
                if (qtyDisplay) {
                    try {
                        if (typeof qtyDisplay.value !== 'undefined') qtyDisplay.value = String(modalState.qty || 1);
                        else qtyDisplay.textContent = String(modalState.qty || 1);
                    } catch (err) { try { qtyDisplay.textContent = String(modalState.qty || 1); } catch (e) {} }
                }

                sizeButtons.forEach(b => b.classList.toggle('active', (b.dataset.size || b.getAttribute('data-size')) === modalState.size));
                specialButtons.forEach(b => b.classList.toggle('active', b.dataset.special === modalState.special));
                updateModalPrice();

                // Show modal using same approach as openModal
                if (modalBackdrop) {
                    modalBackdrop.classList.remove('hidden');
                    modalBackdrop.style.display = 'flex';
                    modalBackdrop.setAttribute('aria-hidden', 'false');
                    document.body.classList.add('modal-open');
                }
            };
        });
    }

    // Clear order with popup confirmation
    clearOrderBtn && clearOrderBtn.addEventListener("click", () => {
        if (cart.length === 0) {
            showPopup('info', {
                message: 'Your cart is already empty.'
            });
            return;
        }

        showPopup('warning', {
            title: 'Clear Cart',
            message: 'Are you sure you want to remove all items from your cart?',
            actions: [
                {
                    text: 'Cancel',
                    type: 'secondary',
                    handler: hidePopup
                },
                {
                    text: 'Clear All',
                    type: 'primary',
                    handler: () => {
                        cart = [];
                        updateCartUI();
                        showToast('success', 'Cart Cleared', 'All items removed from cart');
                    }
                }
            ]
        });
    });

    // Helper function to show order confirmation popup
    function showPaymentPending(orderId) {
        showPopup('warning', {
            title: 'Payment pending',
            message: 'Order ' + orderId + ' was saved, but the payment link is unavailable. This is a school demo. No payment was taken.'
        });
    }

    function showOrderConfirmationPopup(total, itemCount) {
        // Prefer logged-in user info when available
        const currentUser = JSON.parse(sessionStorage.getItem('currentUser') || '{}');

        showPopup('success', {
            title: 'Order Confirmation',
            message: currentUser && currentUser.name ? `School demo. Use fictional order details.` : `School demo. Enter fictional details to try ordering.`,
            actions: [
                {
                    text: 'Cancel',
                    type: 'secondary',
                    handler: hidePopup
                },
                {
                    text: 'Place Order',
                    type: 'primary',
                    handler: async () => {
                        // Prefer currentUser values when present, otherwise read from inputs
                        const storedUser = JSON.parse(sessionStorage.getItem('currentUser') || '{}');
                        const customerName = (storedUser && storedUser.name) ? storedUser.name : (document.getElementById('customer-name-input')?.value || 'Guest Customer');
                        const customerUsername = (storedUser && storedUser.username) ? storedUser.username : (document.getElementById('customer-username-input')?.value || '');
                        const customerEmail = (storedUser && storedUser.email) ? storedUser.email : (document.getElementById('customer-email-input')?.value || 'N/A');
                        const phoneInputValue = document.getElementById('customer-phone-input')?.value || '';
                        const customerPhone = phoneInputValue || (storedUser && storedUser.phone ? storedUser.phone : 'N/A');
                        const customerNotes = document.getElementById('customer-notes-input')?.value || '';
                        const branch = document.getElementById('branch-select-input')?.value || '';
                        const simulate = document.getElementById('checkout-mode')?.value === 'simulator';

                        if (!customerName || !customerName.trim()) {
                            alert('Please enter your name to place the order.');
                            return;
                        }

                        if (!branch) {
                            alert('Please select a branch to place the order.');
                            return;
                        }

                        hidePopup();
                        
                        // Discounts removed: total is sum of items
                        const finalTotal = parseFloat((total).toFixed(2));

                        // Build payload for backend
                        const payload = {
                            items: cart.map(item => ({
                                name: item.name,
                                size: item.size,
                                special: item.special,
                                notes: item.notes,
                                qty: item.qty,
                                price: item.unitPrice
                            })),
                            customer_name: customerName.trim(),
                            customer_username: customerUsername || '',
                            customer_email: customerEmail || '',
                            customer_phone: customerPhone.trim() || 'N/A',
                            customer_notes: customerNotes,
                            branch: branch,
                            subtotal: total,
                            tax: 0,
                            total: finalTotal,
                            payment_method: 'paymongo',
                            order_type: 'Digital',
                            user_id: (storedUser && storedUser.id) ? storedUser.id : null
                        };

                        let apiResult = null;
                        try {
                            if (typeof OrdersAPI !== 'undefined' && OrdersAPI && typeof OrdersAPI.create === 'function') {
                                apiResult = await OrdersAPI.create(payload);
                                console.log('[drinks.js] Order saved to backend:', apiResult);
                                
                                // If order created successfully, create PayMongo payment link
                                if (apiResult && apiResult.success && apiResult.data && apiResult.data.order_db_id) {
                                    try {
                                        if (typeof PaymentsAPI !== 'undefined' && PaymentsAPI && typeof PaymentsAPI.createPayMongo === 'function') {
                                            const paymentResult = await PaymentsAPI.createPayMongo(
                                                apiResult.data.order_db_id,
                                                finalTotal, simulate
                                            );
                                            
                                            if (paymentResult && paymentResult.success && paymentResult.data) {
                                                // Show QR code modal directly
                                                if (paymentResult.data.mode === 'simulator' || paymentResult.data.checkout_url) {
                                                    if (paymentResult.data.mode === 'simulator') showSimulation(paymentResult.data);
                                                    else showPayMongoQRCode({
                                                        checkout_url: paymentResult.data.checkout_url,
                                                        order_id: apiResult.data.order_id,
                                                        amount: finalTotal
                                                    });
                                                    
                                                    // Clear cart after QR code is generated
                                                    cart = [];
                                                    updateCartUI();
                                                    
                                                    // Clear any saved cart from localStorage for current user
                                                    try {
                                                        const currentUser = JSON.parse(sessionStorage.getItem('currentUser') || localStorage.getItem('currentUser') || '{}');
                                                        const userKey = encodeURIComponent(((currentUser && (currentUser.email || currentUser.username)) || 'guest').toLowerCase());
                                                        const savedCartKey = `saved_cart_${userKey}`;
                                                        localStorage.removeItem(savedCartKey);
                                                        // Also clear guest pending checkout if exists
                                                        localStorage.removeItem('guest_pending_checkout');
                                                    } catch (e) {
                                                        console.warn('Failed to clear saved cart from localStorage:', e);
                                                    }
                                                    
                                                    return; // Exit early, QR modal is shown
                                                } else {
                                                    console.error('[drinks.js] No checkout URL in payment response:', paymentResult);
                                                    showPaymentPending(apiResult.data.order_id);
                                                }
                                            } else {
                                                console.error('[drinks.js] Failed to create payment link:', paymentResult);
                                                showPaymentPending(apiResult.data.order_id);
                                            }
                                        } else {
                                            console.warn('[drinks.js] PaymentsAPI.createPayMongo not available');
                                            showPaymentPending(apiResult.data.order_id);
                                        }
                                    } catch (paymentErr) {
                                        console.error('[drinks.js] Payment creation error:', paymentErr);
                                        showPaymentPending(apiResult.data.order_id);
                                    }
                                }
                            } else {
                                console.warn('[drinks.js] OrdersAPI not available, skipping backend save');
                            }
                        } catch (err) {
                            console.error('[drinks.js] Failed to create order via API:', err);
                            const errorMessage = err.message || 'Unknown error occurred';
                            alert('Failed to create order: ' + errorMessage + '\n\nPlease check the browser console for more details.');
                            return; // Don't continue if order creation failed
                        }

                        // Local copy for dashboards/localStorage (only if payment QR code wasn't shown)
                        if (apiResult && apiResult.success && apiResult.data) {
                            const order = {
                                id: apiResult.data.order_id || generateOrderId(),
                                order_db_id: apiResult.data.order_db_id || null,
                                customerName: payload.customer_name,
                                customerUsername: payload.customer_username,
                                customerEmail: payload.customer_email,
                                customerPhone: payload.customer_phone,
                                customerNotes: payload.customer_notes,
                                branch: payload.branch,
                                items: payload.items,
                                subtotal: payload.subtotal,
                                tax: payload.tax,
                                total: payload.total,
                                status: 'Pending',
                                timestamp: Date.now(),
                                date: new Date().toLocaleDateString(),
                                time: new Date().toLocaleTimeString(),
                                isGuest: sessionStorage.getItem('isLoggedIn') !== 'true',
                                orderType: 'Digital',
                                paymentMethod: 'paymongo'
                            };

                            saveOrder(order);
                            cart = [];
                            updateCartUI();
                        }
                    } 
                }
            ],
            // Add form fields for customer information; if logged-in, show their details and allow editing
            customContent: `
                <div class="customer-info-form" style="margin: 15px 0;">
                    <div style="margin-bottom: 10px;">
                        <label style="display: block; margin-bottom: 5px; font-weight: bold;">Your Name *</label>
                        <input type="text" id="customer-name-input" placeholder="Enter your name" required 
                               value="${currentUser && currentUser.name ? escapeHtml(currentUser.name) : ''}"
                               style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                    </div>
                    <div style="margin-bottom: 10px;">
                        <label style="display: block; margin-bottom: 5px; font-weight: bold;">Email (optional)</label>
                        <input type="email" id="customer-email-input" placeholder="Enter your email" 
                               value="${currentUser && currentUser.email ? escapeHtml(currentUser.email) : ''}"
                               style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                    </div>
                    <div style="margin-bottom: 10px;">
                        <label style="display: block; margin-bottom: 5px; font-weight: bold;">Phone (optional)</label>
                        <input type="tel" id="customer-phone-input" placeholder="Enter your phone number" 
                               value="${currentUser && currentUser.phone ? escapeHtml(currentUser.phone) : ''}"
                               style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                    </div>
                    <div style="margin-bottom: 10px;color:#234;">
                        <strong>Demo payment</strong> · No real charges or pickup.
                        ${document.body.dataset.checkout === 'auto'
                            ? '<select id="checkout-mode" aria-label="Demo payment"><option value="paymongo">PayMongo test with simulator backup</option><option value="simulator">Payment simulator</option></select>'
                            : document.body.dataset.checkout === 'simulator' ? 'Payment simulator' : 'PayMongo test mode'}
                    </div>
                    <div style="margin-bottom: 10px;">
                        <label style="display: block; margin-bottom: 5px; font-weight: bold;">Select Branch *</label>
                        <select id="branch-select-input" required>
                            <option value="">Select Branch</option>
                            <option value="SM San Jose del Monte">SM San Jose del Monte</option>
                            <option value="SM Fairview">SM Fairview</option>
                        </select>
                    </div>
                </div>
                                <div style="background: #f8f5e9; padding: 10px; border-radius: 5px; margin-top: 10px;">
                    <strong>Order Summary:</strong><br>
                    Items: ${itemCount}<br>
                    <strong>Total: ₱${total.toFixed(2)}</strong>
                </div>
            `
        });
        setTimeout(function () {
            const sel = document.getElementById('branch-select-input');
            const v = resolveCustomerBranchForStock();
            if (sel && v) sel.value = v;
        }, 0);
    }

    // Helper function to proceed with checkout (used by both regular checkout and guest checkout)
    function proceedToCheckout() {
        if (cart.length === 0) {
            showPopup('warning', {
                title: 'Empty Cart',
                message: 'Your cart is empty. Please add items to your cart before proceeding to checkout.'
            });
            return;
        }

        // Compute totals and item count early
        const total = cart.reduce((sum, item) => sum + (item.unitPrice * item.qty), 0);
        const itemCount = cart.reduce((sum, item) => sum + item.qty, 0);

        // Check for large orders
        if (itemCount >= 30) {
            if (sessionStorage.getItem('isLoggedIn') !== 'true') {
                try {
                    const pending = {
                        cart: cart || [],
                        subtotal: total,
                        itemCount: itemCount,
                        createdAt: Date.now()
                    };
                    localStorage.setItem('guest_pending_checkout', JSON.stringify(pending));
                } catch (err) { console.warn('Failed to save guest_pending_checkout', err); }
            }

            showPopup('warning', {
                title: "Large Order Detected",
                message: "You're placing too many items. Would you like to send an inquiry form instead?",
                actions: [
                    {
                        text: 'No, thank you',
                        type: 'secondary',
                        handler: () => {
                            console.log('[drinks.js] Large order - No thank you clicked, proceeding to checkout');
                            hidePopup();
                            // Continue with checkout - proceed to order confirmation
                            setTimeout(() => {
                                console.log('[drinks.js] Showing order confirmation popup with total:', total, 'itemCount:', itemCount);
                                showOrderConfirmationPopup(total, itemCount);
                            }, 100);
                        }
                    },
                    {
                        text: 'Yes please',
                        type: 'primary',
                        handler: () => {
                            console.log('[drinks.js] Large order - Yes please clicked, opening inquiry form');
                            hidePopup();
                            try { window.open('inquiry.php', '_blank'); } catch (e) { window.location.href = 'inquiry.php'; }
                        }
                    }
                ]
            });
            return;
        }

        // For normal orders (< 30 items), show order confirmation
        console.log('[drinks.js] Normal order - showing confirmation popup');
        showOrderConfirmationPopup(total, itemCount);
    }

    // Checkout with popup confirmation
    checkoutBtn && checkoutBtn.addEventListener("click", () => {
        // If not logged in, show inline login modal before continuing to checkout
        if (sessionStorage.getItem('isLoggedIn') !== 'true') {
            // Compute totals and item count early
            const total = cart.reduce((sum, item) => sum + (item.unitPrice * item.qty), 0);
            const itemCount = cart.reduce((sum, item) => sum + item.qty, 0);
            
            // Save the pending cart so it can be restored after the user registers/logs in
            try {
                const pending = {
                    cart: cart || [],
                    subtotal: total,
                    itemCount: itemCount,
                    createdAt: Date.now()
                };
                localStorage.setItem('guest_pending_checkout', JSON.stringify(pending));
            } catch (err) { console.warn('Failed to save guest_pending_checkout', err); }

            // Show the inline login dialog which resumes checkout after successful login
            showLoginModal();
            return;
        }
        
        // For logged-in users, proceed directly to checkout
        proceedToCheckout();
    });

    function generateOrderId() {
        // Generate a simple incremental order id starting at 001.
        try {
            const orders = JSON.parse(localStorage.getItem('jessie_orders') || '[]');
            let maxNum = 0;
            orders.forEach(o => {
                if (!o || !o.id) return;
                const id = String(o.id).trim();
                // If id is purely numeric, use it
                if (/^\d+$/.test(id)) {
                    maxNum = Math.max(maxNum, parseInt(id, 10));
                    return;
                }
                // Try to extract trailing number from other formats (e.g., ORD-123)
                const m = id.match(/(\d+)$/);
                if (m) maxNum = Math.max(maxNum, parseInt(m[1], 10));
            });
            const next = maxNum + 1;
            return 'ORD-' + String(next).padStart(3, '0');
        } catch (err) {
            // Fallback to timestamp-based id if anything goes wrong
            return 'ORD-' + String(1).padStart(3, '0');
        }
    }

    function saveOrder(order) {
        // Save order to orders list
        const orders = JSON.parse(localStorage.getItem("jessie_orders") || "[]");
        console.log('[drinks.js] saveOrder() current orders count:', orders.length, 'saving order id:', order.id);
        orders.push(order);
        localStorage.setItem("jessie_orders", JSON.stringify(orders));
        console.log('[drinks.js] saveOrder() saved. new orders count:', orders.length);

        // Ensure sales summary reflects the new pending order count so cashier metrics stay up-to-date
        const sales = JSON.parse(localStorage.getItem("jessie_sales") || "{}");
        sales.totalSales = sales.totalSales || 0;
        sales.totalOrders = (sales.totalOrders || 0) + 1;
        sales.pendingOrders = (sales.pendingOrders || 0) + 1;
        // approvedOrders remains unchanged here
        localStorage.setItem("jessie_sales", JSON.stringify(sales));

        // order saved (silent) - no verbose logging in production
}

    // Modal close events (close button and backdrop click)
    modalClose && modalClose.addEventListener("click", closeModal);
    modalBackdrop && modalBackdrop.addEventListener("click", (e) => {
        // if backdrop itself clicked (not the inner modal), close
        if (e.target === modalBackdrop) closeModal();
    });

    // Initialize UI
    initializeDefaultMenuItems();
    
    // Force ensure menu exists before rendering
    const menuItems = getMenuItems();
    if (menuItems.length === 0) {
        console.warn('⚠️ Menu is still empty after initialization, forcing defaults...');
        const defaults = DEFAULT_MENU_ITEMS.map(i => Object.assign({}, i));
        localStorage.setItem('jessie_menu', JSON.stringify(defaults));
        console.log('✅ Forced default menu initialization with', defaults.length, 'items');
    }
    
    const menuBranchSelInit = document.getElementById('menu-branch-select');
    if (menuBranchSelInit) {
        try {
            const savedBr = localStorage.getItem(CUSTOMER_ORDER_BRANCH_KEY) || '';
            if (savedBr) menuBranchSelInit.value = savedBr;
        } catch (_) {}
    }

    renderProducts();

    document.addEventListener('change', function (e) {
        const t = e.target;
        if (!t) return;
        if (t.id === 'branch-select' || t.id === 'branch-select-input' || t.id === 'menu-branch-select') {
            if (t.id === 'menu-branch-select') {
                try {
                    localStorage.setItem(CUSTOMER_ORDER_BRANCH_KEY, t.value || '');
                } catch (_) {}
                const bs = document.getElementById('branch-select');
                if (bs && t.value) bs.value = t.value;
                const bi = document.getElementById('branch-select-input');
                if (bi && t.value) bi.value = t.value;
            }
            if (t.id === 'branch-select' || t.id === 'branch-select-input') {
                try {
                    if (t.value) localStorage.setItem(CUSTOMER_ORDER_BRANCH_KEY, t.value);
                } catch (_) {}
                const menuSel = document.getElementById('menu-branch-select');
                if (menuSel && t.value) menuSel.value = t.value;
            }
            renderProducts();
        }
    });
    if (typeof DrinkStockStorage !== 'undefined') {
        DrinkStockStorage.subscribe(function () {
            renderProducts();
        });
    }

    // Load saved cart if available (for re-order functionality)
    // This allows users to restore items from a previous order when clicking "Re-order"
    loadSavedCart();
    // If no saved cart was loaded, start with empty cart
    if (cart.length === 0) {
        updateCartUI();
    }

    updateCartUI();

    // Helper: open the checkout modal and populate items/summary from current cart
    function openCheckoutModal() {
        try {
            const checkoutModal = document.getElementById('checkout-modal');
            const checkoutItemsEl = document.getElementById('checkout-items');
            const subtotalEl = document.getElementById('checkout-subtotal');
            const taxEl = document.getElementById('checkout-tax');
            const totalEl = document.getElementById('checkout-total');

            if (!checkoutModal || !checkoutItemsEl || !subtotalEl || !taxEl || !totalEl) return;

            const menuBranch = document.getElementById('menu-branch-select');
            const checkoutBranch = document.getElementById('branch-select');
            const v = (menuBranch && menuBranch.value) || localStorage.getItem(CUSTOMER_ORDER_BRANCH_KEY) || '';
            if (checkoutBranch && v) checkoutBranch.value = v;

            // Populate items
            checkoutItemsEl.innerHTML = '';
            if (!cart || cart.length === 0) {
                checkoutItemsEl.innerHTML = '<div style="text-align:center;color:#666;padding:12px;">Your cart is empty.</div>';
            } else {
                cart.forEach(item => {
                    const row = document.createElement('div');
                    row.className = 'checkout-item';
                    const price = Number(item.unitPrice || item.price || 0) * (Number(item.qty) || 0);
                    row.innerHTML = `
                        <div style="flex:1;">
                            <div style="font-weight:800;color:#2E5D47;font-size:15px;">${escapeHtml(item.name || '')} <small style="font-weight:600;color:#3c6b55;">(${escapeHtml(item.size || '')})</small></div>
                            <div style="color:#6a8b7b;font-size:13px;margin-top:4px;">${escapeHtml(item.special || '')}${item.notes ? ' • ' + escapeHtml(item.notes) : ''}</div>
                        </div>
                        <div style="margin-left:16px; font-weight:800;color:#2E5D47;font-size:15px;">₱${price.toFixed(2)}</div>
                    `;
                    checkoutItemsEl.appendChild(row);
                });
            }

            const subtotal = cart.reduce((s, it) => s + ((Number(it.unitPrice || it.price) || 0) * (Number(it.qty) || 0)), 0);
            const { discountAmount, discounts } = calculateDiscounts(cart);
            const discountedSubtotal = Math.max(0, subtotal - discountAmount);
            const total = parseFloat((discountedSubtotal).toFixed(2));

            subtotalEl.textContent = `₱${subtotal.toFixed(2)}`;
            if (discountAmount > 0) {
                const discountText = discounts.map(d => d.label).join(', ');
                taxEl.innerHTML = `<div>Discount: <span style="color:#10b981;">-₱${discountAmount.toFixed(2)}</span><br>${discountText}</div>`;
            } else {
                taxEl.textContent = `₱0.00`;
            }
            totalEl.textContent = `₱${total.toFixed(2)}`;

            // show modal
            checkoutModal.style.display = 'block';
            document.body.classList.add('modal-open');

            // Auto-focus the customer name field for quicker checkout input
            try {
                const customerNameEl = document.getElementById('customer-name');
                if (customerNameEl) {
                    // small timeout to ensure element is visible and focusable
                    setTimeout(() => {
                        try { customerNameEl.focus(); if (customerNameEl.select) customerNameEl.select(); } catch (e) {}
                    }, 50);
                }
            } catch (e) { /* ignore focus errors */ }
        } catch (err) { console.warn('openCheckoutModal failed', err); }
    }

    // If we were redirected here after registration/login and requested to open checkout, do so
    try {
        if (localStorage.getItem('open_checkout_after_login') === 'true') {
            // remove flag so it doesn't reopen repeatedly
            localStorage.removeItem('open_checkout_after_login');
            // open checkout modal and populate it
            openCheckoutModal();
        }
    } catch (err) { /* ignore */ }

    // Delegated fallback: if per-card add-btn listeners fail to attach, this will still open the modal
    document.addEventListener('click', function delegatedAddBtn(e) {
        try {
            const btn = e.target.closest && e.target.closest('.add-btn');
            if (!btn) return;
            e.preventDefault();
            e.stopPropagation();
            const id = btn.getAttribute('data-id') || btn.dataset.id;
            if (id) openModal(id);
        } catch (err) {
            // keep silent but report critical errors
            console.error('delegatedAddBtn error:', err);
        }
    });

// Merge admin menu updates with existing default layout when localStorage changes (cross-tab)  
window.addEventListener('storage', (e) => {
    if (e.key !== 'jessie_menu') return;
    try {
        const incoming = JSON.parse(e.newValue || '[]');

        // If incoming is not array or empty, just re-render (no change)
        if (!Array.isArray(incoming) || incoming.length === 0) {
            renderProducts();
            return;
        }

        // Merge strategy: start from DEFAULT_MENU_ITEMS (ensure ids), overlay incoming items by id first then name, append new items
        const merged = DEFAULT_MENU_ITEMS.slice().map((it, idx) => Object.assign({}, it, { id: it.id || idx + 1 }));
        const byId = {};
        const byName = {};
        merged.forEach(it => {
            if (it.id) byId[it.id] = it;
            if (it.name) byName[(it.name || '').toLowerCase()] = it;
        });

        let maxId = merged.reduce((m, it) => Math.max(m, (it.id || 0)), 0);

        incoming.forEach(aItem => {
            const finalImage = aItem.image || aItem.img || normalizeImagePath(aItem.img) || '';
            const migratedRegular = (typeof aItem.priceRegular === 'number') ? aItem.priceRegular : (parseFloat(aItem.priceRegular) || parseFloat(aItem.priceSmall) || 0);
            const migratedTall = (typeof aItem.priceTall === 'number') ? aItem.priceTall : (parseFloat(aItem.priceTall) || parseFloat(aItem.priceMedium) || parseFloat(aItem.priceLarge) || migratedRegular);

            const normalized = {
                name: aItem.name || 'Unnamed',
                desc: aItem.description || aItem.desc || '',
                priceRegular: Number(migratedRegular || 0),
                priceTall: Number(migratedTall || migratedRegular || 0),
                img: finalImage
            };

            if (aItem.id && byId[aItem.id]) {
                Object.assign(byId[aItem.id], normalized);
            } else if (aItem.id) {
                normalized.id = aItem.id;
                merged.push(normalized);
                byId[normalized.id] = normalized;
                byName[(normalized.name||'').toLowerCase()] = normalized;
                maxId = Math.max(maxId, normalized.id || 0);
            } else if (aItem.name && byName[(aItem.name||'').toLowerCase()]) {
                Object.assign(byName[(aItem.name||'').toLowerCase()], normalized);
            } else {
                maxId++;
                normalized.id = maxId;
                merged.push(normalized);
                byId[normalized.id] = normalized;
                byName[(normalized.name||'').toLowerCase()] = normalized;
            }
        });

        const final = merged.map(it => Object.assign({}, it, { id: Number(it.id) }));
        localStorage.setItem('jessie_menu', JSON.stringify(final));
        renderProducts();
    } catch (err) {
        console.error('Failed to process jessie_menu storage event:', err);
    }
});

// Note: menu rendering is handled by renderProducts() above.


// Helper function to validate images
// utility functions retained elsewhere in the app; removed duplicate helpers here to reduce noise

// NOTE: Initialization (login guard, logout wiring, and UI setup) is handled
// inside the primary DOMContentLoaded listener earlier in this file. The
// duplicate initialization block that referenced undefined helpers was removed
// to avoid cross-scope errors and prevent the modal/add-to-cart flow from
// breaking.

// Debug and sync functions
// Removed debug/test utilities (checkDrinksSync, forceRefreshMenu, clearAllMenuData)
    // Enhanced showPopup function to support custom content with cashier-style design
function showPopup(type, options) {
    const popup = document.createElement('div');
    popup.className = 'popup-overlay';

    const inner = document.createElement('div');
    inner.className = `popup popup-${type}`;
    inner.setAttribute('role', 'dialog');
    inner.setAttribute('aria-modal', 'true');
    inner.setAttribute('aria-label', options.title || 'Order details');

    // Header section
    const header = document.createElement('div');
    header.className = 'popup-header';
    
    const headerContent = document.createElement('div');
    headerContent.style.display = 'flex';
    headerContent.style.alignItems = 'center';
    headerContent.style.gap = '10px';
    
    // No icons - professional text-only headers
    if (options.title) {
        const h = document.createElement('h3');
        h.style.margin = '0';
        h.textContent = options.title;
        headerContent.appendChild(h);
    }
    
    header.appendChild(headerContent);
    inner.appendChild(header);

    // Body section
    const body = document.createElement('div');
    body.className = 'popup-body';

    // Message
    if (options.message) {
        const p = document.createElement('p');
        p.textContent = options.message;
        body.appendChild(p);
    }

    // Custom content (may be HTML string)
    if (options.customContent) {
        const wrapper = document.createElement('div');
        wrapper.innerHTML = options.customContent;
        body.appendChild(wrapper);
    }

    // Actions container
    const actionsContainer = document.createElement('div');
    actionsContainer.className = 'popup-actions';

    if (Array.isArray(options.actions)) {
        options.actions.forEach(action => {
            const btn = document.createElement('button');
            btn.className = `btn btn-${action.type || 'primary'}`;
            btn.textContent = action.text || 'Action';
            // Attach handler directly (preserves closure scope)
            if (typeof action.handler === 'function') {
                btn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    action.handler(e);
                });
            }
            actionsContainer.appendChild(btn);
        });
    } else {
        // Default OK button if no actions provided
        const btn = document.createElement('button');
        btn.className = 'btn btn-primary';
        btn.textContent = 'OK';
        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            hidePopup();
        });
        actionsContainer.appendChild(btn);
    }

    body.appendChild(actionsContainer);
    inner.appendChild(body);
    popup.appendChild(inner);
    document.body.appendChild(popup);
    const firstControl = popup.querySelector('input, select, button');
    firstControl?.focus({preventScroll: true});
    popup.addEventListener('keydown', event => {
        if (event.key === 'Escape') hidePopup();
    });

    // Add click handler for backdrop to close when clicking outside the popup
    popup.addEventListener('click', function(e) {
        if (e.target === popup) {
            hidePopup();
        }
    });
}

function hidePopup() {
    const popup = document.querySelector('.popup-overlay');
    if (popup) popup.remove();
}

// Removed test helpers (testModal, openModalForTest) and their global exposures

    // Expose placeOrder/closeCheckout into the main scope so they have access
    // to `cart`, `generateOrderId` and `saveOrder` defined above.
    function closeCheckout() {
        const modal = document.getElementById('checkout-modal');
        if (modal) modal.style.display = 'none';
    }

    async function placeOrder() {
        // Prefer inputs from popup (customer-name-input) but fallback to static modal inputs
        const nameInput = document.getElementById('customer-name-input') || document.getElementById('customer-name');
        const phoneInput = document.getElementById('customer-phone-input') || document.getElementById('customer-phone');
        const notesInputEl = document.getElementById('customer-notes-input') || document.getElementById('customer-notes');
        const branchSelect = document.getElementById('branch-select');

    const currentUser = JSON.parse(sessionStorage.getItem('currentUser') || '{}');
    const customerName = (currentUser && currentUser.name) ? currentUser.name : (nameInput ? nameInput.value : 'Walk-in Customer');
    const customerUsername = (currentUser && currentUser.username) ? currentUser.username : (document.getElementById('customer-username')?.value || '');
    const customerPhone = phoneInput ? phoneInput.value : (currentUser && currentUser.phone ? currentUser.phone : 'N/A');
    const customerNotes = notesInputEl ? notesInputEl.value : '';
    const branch = branchSelect ? branchSelect.value : '';

        if (!customerName || !customerName.trim()) {
            alert('Please enter your name to place the order.');
            return;
        }

        if (!branch) {
            alert('Please select a branch to place the order.');
            return;
        }

        const total = cart.reduce((sum, item) => sum + (item.unitPrice * item.qty), 0);

        // Build payload for backend API (php/create-order.php)
        const payload = {
            items: cart.map(item => ({
                name: item.name,
                size: item.size,
                special: item.special,
                notes: item.notes,
                qty: item.qty,
                price: item.unitPrice
            })),
            customer_name: customerName.trim(),
            customer_username: customerUsername || '',
            customer_email: (currentUser && currentUser.email) ? currentUser.email : 'N/A',
            customer_phone: customerPhone.trim() || 'N/A',
            customer_notes: (customerNotes || '').trim(),
            branch: branch,
            subtotal: total,
            tax: 0,
            total: total,
            payment_method: 'gcash',
            order_type: 'Digital',
            user_id: (currentUser && (currentUser.id || currentUser.user_id)) ? (currentUser.id || currentUser.user_id) : null
        };

        let apiResult = null;
        try {
            if (typeof OrdersAPI !== 'undefined' && OrdersAPI && typeof OrdersAPI.create === 'function') {
                apiResult = await OrdersAPI.create(payload);
                console.log('[drinks.js] Order saved to backend:', apiResult);
            } else {
                console.warn('[drinks.js] OrdersAPI not available, skipping backend save');
            }
        } catch (err) {
            console.error('[drinks.js] Failed to create order via API:', err);
            const message = (err && err.message) ? err.message : 'Unknown error';
            if (typeof showToast === 'function') {
                showToast('error', 'Error saving order', message);
            } else {
                alert('Error saving order: ' + message);
            }
            // Continue to local save so customer still sees success and cashier dashboards still work
        }

        // Keep localStorage in sync for dashboards/admin that read jessie_orders
        const now = new Date();
        const fallbackId = generateOrderId();
        const order = {
            id: (apiResult && apiResult.data && apiResult.data.order_id) || fallbackId,
            customerName: payload.customer_name,
            customerUsername: payload.customer_username,
            customerEmail: payload.customer_email,
            customerPhone: payload.customer_phone,
            customerNotes: payload.customer_notes,
            branch: payload.branch,
            items: payload.items,
            subtotal: payload.subtotal,
            tax: payload.tax,
            total: payload.total,
            status: 'Pending',
            timestamp: Date.now(),
            date: now.toLocaleDateString(),
            time: now.toLocaleTimeString(),
            orderType: 'Digital'
        };

        // Save and cleanup
        saveOrder(order);
        cart = [];
        updateCartUI();

        // Close either popup or static modal
        hidePopup();
        closeCheckout();

        if (typeof showToast === 'function') {
            showToast('success', 'Order Placed!', `Your order #${order.id} has been received!`);
        } else {
            alert(`Your order #${order.id} has been received!`);
        }
    }

    // Expose to global scope for inline onclick handlers
    window.placeOrder = placeOrder;
    window.closeCheckout = closeCheckout;
});
