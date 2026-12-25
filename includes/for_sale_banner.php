<?php
/**
 * "This Website Is For Sale" Banner & "Buy This Project" Button / Modal
 * Controlled by FOR_SALE_MODE constant in config/config.php (default: true).
 *
 * Usage:
 *   $salePart = 'banner';   require BASE_PATH . '/includes/for_sale_banner.php';
 *   $salePart = 'floating'; require BASE_PATH . '/includes/for_sale_banner.php';
 */
if (!defined('FOR_SALE_MODE') || !FOR_SALE_MODE) {
    return;
}

$salePart = $salePart ?? 'banner';
$waNumber = preg_replace('/\D/', '', APP_WHATSAPP_NUMBER);
$waText = rawurlencode('Hi! I am interested in buying the ' . APP_NAME . ' E-Commerce website project. Please share the price and details.');
$waUrl = "https://wa.me/{$waNumber}?text={$waText}";
$mailSubject = rawurlencode('Inquiry: Buy ' . APP_NAME . ' E-Commerce Project');
$mailBody = rawurlencode("Hi,\n\nI saw the live demo of " . APP_NAME . " and I am interested in buying this website project.\nPlease share the price and setup details.\n\nThank you.");
$mailUrl = 'mailto:' . APP_BILLING_EMAIL . "?subject={$mailSubject}&body={$mailBody}";
?>
<?php if ($salePart === 'banner'): ?>
<!-- Top "This Website Is For Sale" Banner -->
<div class="no-print bg-gradient-to-r from-emerald-600 via-teal-600 to-indigo-600 text-white py-2.5 px-4 shadow-md relative z-50">
    <div class="max-w-7xl mx-auto flex flex-wrap items-center justify-between gap-2 text-xs sm:text-sm">
        <div class="flex items-center gap-2 font-bold">
            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-black bg-amber-400 text-slate-950 uppercase tracking-wider shrink-0">
                For Sale
            </span>
            <span>This Website Is For Sale — Complete E-Commerce Store &amp; Admin Panel</span>
        </div>
        <div class="flex items-center gap-2">
            <a href="<?= e($waUrl) ?>" target="_blank" rel="noopener noreferrer" class="hidden sm:inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white/15 hover:bg-white/25 text-white font-semibold transition-colors">
                <i class="fa-brands fa-whatsapp text-emerald-200"></i>
                <span><?= e(APP_SUPPORT_PHONE) ?></span>
            </a>
            <a href="<?= e($mailUrl) ?>" class="hidden md:inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white/15 hover:bg-white/25 text-white font-semibold transition-colors">
                <i class="fa-solid fa-envelope text-sky-200"></i>
                <span><?= e(APP_BILLING_EMAIL) ?></span>
            </a>
            <button type="button" onclick="openBuyProjectModal()" class="inline-flex items-center gap-1.5 px-4 py-1.5 rounded-full bg-amber-400 hover:bg-amber-300 text-slate-950 font-black text-xs uppercase tracking-wider shadow transition-all hover:scale-105 cursor-pointer">
                <i class="fa-solid fa-cart-shopping"></i>
                <span>Buy This Project</span>
            </button>
        </div>
    </div>
</div>
<?php else: ?>
<!-- Floating "Buy This Project" Button (visible on every page) -->
<div class="no-print fixed bottom-5 left-5 z-50">
    <button type="button" onclick="openBuyProjectModal()" class="flex items-center gap-2.5 px-5 py-3 rounded-full bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 text-white font-black text-xs sm:text-sm uppercase tracking-wider shadow-2xl shadow-emerald-900/40 ring-2 ring-white/40 transition-all hover:scale-105 cursor-pointer">
        <i class="fa-brands fa-whatsapp text-lg"></i>
        <span>Buy This Project</span>
    </button>
</div>

<!-- Buy This Project Modal -->
<div id="buy-project-modal" class="no-print fixed inset-0 z-[100] hidden items-center justify-center bg-slate-950/75 backdrop-blur-sm p-4" role="dialog" aria-modal="true" aria-labelledby="buy-project-title">
    <div class="bg-white text-slate-900 rounded-3xl max-w-md w-full p-6 sm:p-8 shadow-2xl border border-slate-200 space-y-5 relative">
        <button type="button" onclick="closeBuyProjectModal()" class="absolute top-4 right-4 w-9 h-9 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-600 flex items-center justify-center transition-colors" aria-label="Close">
            <i class="fa-solid fa-xmark"></i>
        </button>

        <div class="text-center space-y-2">
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-black bg-emerald-100 text-emerald-800 uppercase tracking-wider">
                <i class="fa-solid fa-tag"></i> Available For Sale
            </span>
            <h3 id="buy-project-title" class="text-2xl font-black tracking-tight text-slate-900">Buy This Project</h3>
            <p class="text-xs sm:text-sm text-slate-500">
                Get the complete <strong><?= e(APP_NAME) ?></strong> source code, responsive storefront, admin panel, coupons, cart, checkout, and printable invoices.
            </p>
        </div>

        <ul class="text-xs text-slate-600 bg-slate-50 border border-slate-200/80 rounded-2xl p-4 space-y-2">
            <li class="flex items-center gap-2"><i class="fa-solid fa-circle-check text-emerald-600"></i> Full PHP 8 Source Code (No Database Setup Needed + MySQL Ready)</li>
            <li class="flex items-center gap-2"><i class="fa-solid fa-circle-check text-emerald-600"></i> Storefront, Cart, Coupons, Checkout &amp; Customer Dashboard</li>
            <li class="flex items-center gap-2"><i class="fa-solid fa-circle-check text-emerald-600"></i> Complete Admin Panel (Products, Categories, Orders, Invoices)</li>
            <li class="flex items-center gap-2"><i class="fa-solid fa-circle-check text-emerald-600"></i> Full Rebranding &amp; Deployment Support</li>
        </ul>

        <div class="space-y-2.5">
            <a href="<?= e($waUrl) ?>" target="_blank" rel="noopener noreferrer" class="w-full py-3.5 px-4 rounded-2xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-sm flex items-center justify-center gap-2.5 shadow-lg shadow-emerald-600/25 transition-all">
                <i class="fa-brands fa-whatsapp text-xl"></i>
                <span>WhatsApp: <?= e(APP_SUPPORT_PHONE) ?></span>
            </a>

            <a href="<?= e($mailUrl) ?>" class="w-full py-3.5 px-4 rounded-2xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold text-sm flex items-center justify-center gap-2.5 shadow-lg shadow-indigo-600/25 transition-all">
                <i class="fa-solid fa-envelope text-base"></i>
                <span>Email: <?= e(APP_BILLING_EMAIL) ?></span>
            </a>
        </div>

        <p class="text-[11px] text-center text-slate-400">
            Instant response on WhatsApp &amp; Email • Customizations available
        </p>
    </div>
</div>

<script>
function openBuyProjectModal() {
    const m = document.getElementById('buy-project-modal');
    if (m) {
        m.classList.remove('hidden');
        m.classList.add('flex');
    }
}
function closeBuyProjectModal() {
    const m = document.getElementById('buy-project-modal');
    if (m) {
        m.classList.add('hidden');
        m.classList.remove('flex');
    }
}
document.addEventListener('click', (e) => {
    const m = document.getElementById('buy-project-modal');
    if (m && e.target === m) closeBuyProjectModal();
});
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closeBuyProjectModal();
});
</script>
<?php endif; ?>
