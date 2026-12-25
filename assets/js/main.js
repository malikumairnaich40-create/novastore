/**
 * NovaStore Frontend Interactive JavaScript & AJAX Cart Engine
 */

document.addEventListener('DOMContentLoaded', () => {
    initQuantitySelectors();
    initAddToCartButtons();
    initCartQuantityUpdaters();
    initImageGallery();
    initMobileMenu();
    initDropdowns();
    initFlashCountdown();
    initNewsletterForm();
});

/**
 * Retrieve CSRF Token from meta tag
 */
function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
}

/**
 * Helper for CSRF-protected POST requests
 */
function apiPost(path, formData) {
    const token = getCsrfToken();
    if (token && !formData.has('csrf_token')) {
        formData.append('csrf_token', token);
    }
    return fetch((window.APP_URL || '') + path, {
        method: 'POST',
        headers: token ? { 'X-CSRF-Token': token } : {},
        body: formData
    });
}

/**
 * Toast Notification System (XSS-safe: uses textContent)
 */
function showToast(message, type = 'success') {
    let container = document.getElementById('toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toast-container';
        container.className = 'fixed bottom-5 right-4 left-4 sm:left-auto z-[60] flex flex-col gap-2 sm:max-w-sm w-auto sm:w-full pointer-events-none';
        document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    const isSuccess = type === 'success';
    const isError = type === 'error';
    const isInfo = type === 'info';

    const bgClass = isSuccess ? 'bg-slate-900 text-white' : (isError ? 'bg-rose-600 text-white' : (isInfo ? 'bg-brand-600 text-white' : 'bg-amber-600 text-white'));
    const iconClass = isSuccess ? 'fa-circle-check text-emerald-400' : (isError ? 'fa-circle-xmark text-rose-200' : (isInfo ? 'fa-circle-info text-brand-100' : 'fa-triangle-exclamation text-amber-200'));

    toast.className = `toast-animate pointer-events-auto flex items-center gap-3 px-4 py-3.5 rounded-xl shadow-2xl ${bgClass} text-sm font-medium border border-white/10`;

    const icon = document.createElement('i');
    icon.className = `fa-solid ${iconClass} text-lg shrink-0`;

    const text = document.createElement('div');
    text.className = 'flex-1';
    text.textContent = String(message ?? '');

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'text-white/60 hover:text-white shrink-0 ml-2';
    closeBtn.setAttribute('aria-label', 'Dismiss notification');
    closeBtn.innerHTML = '<i class="fa-solid fa-xmark"></i>';
    closeBtn.addEventListener('click', () => toast.remove());

    toast.appendChild(icon);
    toast.appendChild(text);
    toast.appendChild(closeBtn);
    container.appendChild(toast);

    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transform = 'translateY(10px)';
        toast.style.transition = 'all 0.3s ease';
        setTimeout(() => toast.remove(), 300);
    }, 4000);
}

/**
 * Update Cart Badge in Navigation
 */
function updateCartBadge(count) {
    const badges = document.querySelectorAll('.cart-badge-count');
    badges.forEach(badge => {
        badge.textContent = count;
        if (count > 0) {
            badge.classList.remove('hidden');
            badge.classList.add('inline-flex');
        } else {
            badge.classList.add('hidden');
            badge.classList.remove('inline-flex');
        }
    });
}

/**
 * AJAX Add to Cart
 */
function initAddToCartButtons() {
    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('.btn-add-to-cart');
        if (!btn) return;

        e.preventDefault();
        const productId = btn.dataset.productId;
        // Only match quantity input belonging to THIS specific product ID
        const qtyInput = document.querySelector(`input[data-product-qty="${productId}"]`);
        const quantity = qtyInput ? Math.max(1, parseInt(qtyInput.value, 10) || 1) : 1;

        const originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i>';

        try {
            const formData = new FormData();
            formData.append('action', 'add');
            formData.append('product_id', productId);
            formData.append('quantity', quantity);

            const response = await apiPost('/api/cart.php', formData);
            const data = await response.json();

            if (data.success) {
                showToast(data.message, 'success');
                updateCartBadge(data.cart_count);
            } else {
                showToast(data.message || 'Could not add product to cart', 'error');
            }
        } catch (err) {
            console.error(err);
            showToast('Network error while updating cart', 'error');
        } finally {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        }
    });
}

/**
 * AJAX Cart Page Live Quantity Updater & Deletion
 */
function initCartQuantityUpdaters() {
    document.addEventListener('change', async (e) => {
        if (!e.target.classList.contains('cart-item-qty-input')) return;
        updateCartItem(e.target);
    });

    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('.btn-remove-cart-item');
        if (!btn) return;

        e.preventDefault();
        const cartId = btn.dataset.cartId;
        const row = document.getElementById(`cart-row-${cartId}`);

        if (row) {
            row.style.opacity = '0.4';
        }

        try {
            const formData = new FormData();
            formData.append('action', 'remove');
            formData.append('cart_id', cartId);

            const response = await apiPost('/api/cart.php', formData);
            const data = await response.json();

            if (data.success) {
                if (row) row.remove();
                showToast(data.message, 'success');
                updateCartBadge(data.cart_count);
                refreshCartSummaryDOM(data.summary);

                if (data.cart_count === 0) {
                    location.reload();
                }
            } else {
                if (row) row.style.opacity = '1';
                showToast(data.message || 'Error removing item', 'error');
            }
        } catch (err) {
            console.error(err);
            if (row) row.style.opacity = '1';
            showToast('Network error', 'error');
        }
    });
}

async function updateCartItem(input) {
    const cartId = input.dataset.cartId;
    const prevValue = parseInt(input.dataset.prevQty || input.defaultValue || '1', 10);
    const quantity = Math.max(1, parseInt(input.value, 10) || 1);
    input.value = quantity;

    try {
        const formData = new FormData();
        formData.append('action', 'update');
        formData.append('cart_id', cartId);
        formData.append('quantity', quantity);

        const response = await apiPost('/api/cart.php', formData);
        const data = await response.json();

        if (data.success) {
            input.dataset.prevQty = String(quantity);
            const lineSubtotal = document.getElementById(`item-subtotal-${cartId}`);
            if (lineSubtotal && data.item_subtotal) {
                lineSubtotal.textContent = data.item_subtotal;
            }

            updateCartBadge(data.cart_count);
            refreshCartSummaryDOM(data.summary);
            showToast('Cart updated', 'success');
        } else {
            input.value = data.previous_quantity ?? prevValue;
            showToast(data.message || 'Error updating cart', 'error');
        }
    } catch (err) {
        console.error(err);
        input.value = prevValue;
        showToast('Network error', 'error');
    }
}

function formatMoney(amount) {
    let currency = window.CURRENCY_SYMBOL || 'Rs. ';
    if (/^\d+$/.test(String(currency).trim())) currency = 'Rs. ';
    const num = Number(amount) || 0;
    const isWhole = Math.abs(num - Math.round(num)) < 0.005;
    return currency + num.toLocaleString('en-US', {
        minimumFractionDigits: isWhole ? 0 : 2,
        maximumFractionDigits: isWhole ? 0 : 2
    });
}

function refreshCartSummaryDOM(summary) {
    if (!summary) return;
    const subtotalEl = document.getElementById('cart-subtotal-val');
    const shippingEl = document.getElementById('cart-shipping-val');
    const taxEl = document.getElementById('cart-tax-val');
    const discountRow = document.getElementById('cart-discount-row');
    const discountVal = document.getElementById('cart-discount-val');
    const discountCode = document.getElementById('cart-discount-code');
    const grandTotalEl = document.getElementById('cart-grand-total-val');
    const freeShippingBanner = document.getElementById('free-shipping-progress-banner');

    if (subtotalEl) subtotalEl.textContent = summary.formatted_subtotal;
    if (shippingEl) {
        shippingEl.innerHTML = summary.shipping === 0
            ? '<span class="text-emerald-600 font-bold">FREE</span>'
            : summary.formatted_shipping;
    }
    if (taxEl) taxEl.textContent = summary.formatted_tax;
    if (discountRow && discountVal) {
        if (summary.discount && summary.discount > 0) {
            discountRow.classList.remove('hidden');
            discountVal.textContent = '-' + summary.formatted_discount;
            if (discountCode && summary.coupon_code) {
                discountCode.textContent = summary.coupon_code;
            }
        } else {
            discountRow.classList.add('hidden');
        }
    }
    if (grandTotalEl) grandTotalEl.textContent = summary.formatted_grand_total;

    if (freeShippingBanner) {
        if (summary.is_free_shipping) {
            freeShippingBanner.innerHTML = '<span class="text-emerald-600 font-bold"><i class="fa-solid fa-circle-check mr-1"></i> You unlocked Free Express Shipping!</span>';
        } else {
            freeShippingBanner.innerHTML = `Add <span class="font-bold text-slate-900">${formatMoney(summary.free_shipping_needed)}</span> more to your cart to qualify for <strong>Free Shipping</strong>!`;
        }
    }
}

/**
 * Plus / Minus Quantity Controls
 */
function initQuantitySelectors() {
    document.addEventListener('click', (e) => {
        const btnMinus = e.target.closest('.qty-btn-minus');
        const btnPlus = e.target.closest('.qty-btn-plus');

        if (btnMinus) {
            const input = btnMinus.parentElement.querySelector('input[type="number"]');
            if (input) {
                const val = parseInt(input.value, 10) || 1;
                if (val > 1) {
                    input.value = val - 1;
                    input.dispatchEvent(new Event('change'));
                }
            }
        }

        if (btnPlus) {
            const input = btnPlus.parentElement.querySelector('input[type="number"]');
            if (input) {
                const max = parseInt(input.getAttribute('max'), 10) || 999;
                const val = parseInt(input.value, 10) || 1;
                if (val < max) {
                    input.value = val + 1;
                    input.dispatchEvent(new Event('change'));
                } else {
                    showToast(`Maximum stock limit of ${max} reached`, 'warning');
                }
            }
        }
    });
}

/**
 * Product Details Multi-Image Gallery Switcher
 */
function initImageGallery() {
    const mainImg = document.getElementById('main-product-image');
    const thumbnails = document.querySelectorAll('.gallery-thumbnail');

    if (!mainImg || !thumbnails.length) return;

    thumbnails.forEach(thumb => {
        thumb.addEventListener('click', () => {
            thumbnails.forEach(t => {
                t.classList.remove('border-brand-600', 'ring-2', 'ring-brand-600/30');
                t.classList.add('border-slate-200');
            });
            thumb.classList.remove('border-slate-200');
            thumb.classList.add('border-brand-600', 'ring-2', 'ring-brand-600/30');

            const newSrc = thumb.dataset.src;
            if (newSrc) {
                mainImg.style.opacity = '0.5';
                mainImg.src = newSrc;
                setTimeout(() => { mainImg.style.opacity = '1'; }, 150);
            }
        });
    });
}

/**
 * Live Flash Sale Countdown (counts down to end of current day)
 */
function initFlashCountdown() {
    const hEl = document.getElementById('flash-hours');
    const mEl = document.getElementById('flash-mins');
    const sEl = document.getElementById('flash-secs');
    if (!hEl || !mEl || !sEl) return;

    function tick() {
        const now = new Date();
        const end = new Date(now);
        end.setHours(23, 59, 59, 999);
        const diff = Math.max(0, Math.floor((end - now) / 1000));
        const h = String(Math.floor(diff / 3600)).padStart(2, '0');
        const m = String(Math.floor((diff % 3600) / 60)).padStart(2, '0');
        const s = String(diff % 60).padStart(2, '0');
        hEl.textContent = h;
        mEl.textContent = m;
        sEl.textContent = s;
    }
    tick();
    setInterval(tick, 1000);
}

/**
 * Newsletter Subscription Handler (real backend endpoint)
 */
function initNewsletterForm() {
    const form = document.getElementById('newsletter-form');
    if (!form) return;

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const input = form.querySelector('input[name="email"]');
        const email = input ? input.value.trim() : '';
        if (!email) return;

        const btn = form.querySelector('button[type="submit"]');
        if (btn) btn.disabled = true;

        try {
            const fd = new FormData();
            fd.append('email', email);
            const res = await apiPost('/api/newsletter.php', fd);
            const data = await res.json();
            showToast(data.message || 'Subscribed!', data.success ? 'success' : 'error');
            if (data.success) form.reset();
        } catch (err) {
            console.error(err);
            showToast('Network error while subscribing.', 'error');
        } finally {
            if (btn) btn.disabled = false;
        }
    });
}

/**
 * Mobile Navigation Toggle
 */
function initMobileMenu() {
    const toggleBtn = document.getElementById('mobile-menu-btn');
    const mobileMenu = document.getElementById('mobile-menu-drawer');
    const closeBtn = document.getElementById('mobile-menu-close');

    if (toggleBtn && mobileMenu) {
        toggleBtn.addEventListener('click', () => {
            mobileMenu.classList.toggle('hidden');
        });
    }

    if (closeBtn && mobileMenu) {
        closeBtn.addEventListener('click', () => {
            mobileMenu.classList.add('hidden');
        });
    }
}

/**
 * User & Category Dropdowns
 */
function initDropdowns() {
    const dropdownTriggers = document.querySelectorAll('[data-dropdown-toggle]');

    dropdownTriggers.forEach(trigger => {
        const targetId = trigger.getAttribute('data-dropdown-toggle');
        const target = document.getElementById(targetId);

        if (!target) return;

        trigger.addEventListener('click', (e) => {
            e.stopPropagation();
            target.classList.toggle('hidden');
        });
    });

    document.addEventListener('click', () => {
        document.querySelectorAll('.dropdown-menu').forEach(menu => {
            menu.classList.add('hidden');
        });
    });
}
