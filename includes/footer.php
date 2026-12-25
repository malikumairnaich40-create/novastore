    </main>

    <!-- Global Storefront Footer -->
    <footer class="bg-slate-900 text-slate-400 text-sm mt-20 border-t border-slate-800">

        <!-- Newsletter Section -->
        <div class="border-b border-slate-800">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
                <div class="bg-gradient-to-r from-brand-900/60 to-slate-800 p-6 sm:p-10 rounded-3xl border border-white/10 flex flex-col lg:flex-row items-center justify-between gap-6 sm:gap-8">
                    <div class="max-w-xl text-center lg:text-left">
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-brand-500/20 text-brand-300 mb-3 border border-brand-500/30">
                            <i class="fa-solid fa-envelope-open-text mr-1.5"></i> Subscribe & Save
                        </span>
                        <h3 class="text-2xl sm:text-3xl font-bold text-white tracking-tight">Get exclusive deals in your inbox</h3>
                        <p class="text-slate-300 mt-2 text-sm sm:text-base">Sign up for product drops, flash sales, and subscriber-only promo codes.</p>
                    </div>
                    <form id="newsletter-form" class="w-full lg:w-auto flex flex-col sm:flex-row gap-3">
                        <input type="email" name="email" required placeholder="Enter your email address" class="w-full sm:min-w-[280px] px-5 py-3.5 rounded-2xl bg-white/10 border border-white/20 text-white placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-brand-400">
                        <button type="submit" class="px-6 py-3.5 rounded-2xl bg-brand-500 hover:bg-brand-600 text-white font-bold transition-all shadow-lg shadow-brand-500/30 hover:scale-[1.02] shrink-0">
                            Subscribe Now
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Main Footer Links Grid -->
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-12 pb-20 sm:py-16">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-10">

                <!-- Brand Info -->
                <div class="lg:col-span-2 space-y-4">
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-xl bg-gradient-to-tr from-brand-600 to-indigo-500 flex items-center justify-center text-white shadow-md">
                            <i class="fa-solid fa-cube text-lg"></i>
                        </div>
                        <span class="text-2xl font-black tracking-tight text-white"><?= e(APP_NAME) ?></span>
                    </div>
                    <p class="text-slate-400 text-sm leading-relaxed max-w-sm">
                        <?= e(APP_NAME) ?> is a modern multi-category shopping platform crafted for speed, convenience, and curated quality products.
                    </p>
                    <p class="text-xs text-slate-500">
                        <i class="fa-solid fa-envelope mr-1.5 text-brand-400"></i>
                        <a href="mailto:<?= e(APP_BILLING_EMAIL) ?>" class="hover:text-white transition-colors"><?= e(APP_BILLING_EMAIL) ?></a>
                        <span class="mx-2">•</span>
                        <i class="fa-solid fa-phone mr-1 text-brand-400"></i><?= e(APP_SUPPORT_PHONE) ?>
                    </p>
                </div>

                <!-- Quick Links -->
                <div>
                    <h4 class="text-white font-bold text-sm tracking-wider uppercase mb-4">Quick Links</h4>
                    <ul class="space-y-2.5">
                        <li><a href="<?= BASE_URL ?>/index.php" class="hover:text-white transition-colors">Home Storefront</a></li>
                        <li><a href="<?= BASE_URL ?>/products.php" class="hover:text-white transition-colors">All Products</a></li>
                        <li><a href="<?= BASE_URL ?>/products.php?on_sale=1" class="hover:text-white transition-colors">Flash Deals</a></li>
                        <li><a href="<?= BASE_URL ?>/cart.php" class="hover:text-white transition-colors">Shopping Cart</a></li>
                        <li><a href="<?= BASE_URL ?>/account.php" class="hover:text-white transition-colors">My Account</a></li>
                    </ul>
                </div>

                <!-- Customer Care -->
                <div>
                    <h4 class="text-white font-bold text-sm tracking-wider uppercase mb-4">Customer Care</h4>
                    <ul class="space-y-2.5">
                        <li><a href="<?= BASE_URL ?>/account.php?tab=orders" class="hover:text-white transition-colors">Track Your Order</a></li>
                        <li><a href="<?= BASE_URL ?>/products.php?in_stock=1" class="hover:text-white transition-colors">In-Stock Items</a></li>
                        <li><a href="mailto:<?= e(APP_BILLING_EMAIL) ?>" class="hover:text-white transition-colors">Contact Support</a></li>
                        <li><a href="<?= BASE_URL ?>/account.php?tab=profile" class="hover:text-white transition-colors">Shipping Address</a></li>
                    </ul>
                </div>

                <!-- Account & Payments -->
                <div>
                    <h4 class="text-white font-bold text-sm tracking-wider uppercase mb-4">Account</h4>
                    <ul class="space-y-2.5">
                        <li><a href="<?= BASE_URL ?>/login.php" class="hover:text-white transition-colors">Sign In</a></li>
                        <li><a href="<?= BASE_URL ?>/register.php" class="hover:text-white transition-colors">Create Account</a></li>
                        <li><a href="<?= BASE_URL ?>/cart.php" class="hover:text-white transition-colors">View Cart</a></li>
                        <?php if (is_admin()): ?>
                            <li><a href="<?= BASE_URL ?>/admin/index.php" class="text-brand-400 hover:text-brand-300 font-medium flex items-center gap-1.5"><i class="fa-solid fa-lock text-xs"></i> Admin Panel</a></li>
                        <?php endif; ?>
                    </ul>
                    <div class="mt-6 pt-4 border-t border-slate-800">
                        <p class="text-xs text-slate-500 font-semibold uppercase mb-2">Payment Options</p>
                        <div class="flex items-center gap-2 text-slate-400 text-sm">
                            <i class="fa-solid fa-money-bill-wave text-emerald-400"></i>
                            <span>Cash on Delivery</span>
                        </div>
                        <?php if (DEMO_MODE): ?>
                            <div class="flex items-center gap-2 text-slate-500 text-xs mt-1">
                                <i class="fa-brands fa-cc-visa"></i>
                                <span>Simulated Card (Demo Mode)</span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            </div>

            <!-- Bottom Copyright Bar -->
            <div class="mt-12 pt-8 border-t border-slate-800 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-slate-500">
                <p>&copy; <?= date('Y') ?> <?= e(APP_NAME) ?>. All rights reserved.</p>
                <div class="flex items-center gap-4">
                    <span><?= e(APP_ADDRESS) ?></span>
                </div>
            </div>
        </div>
    </footer>

    <?php $salePart = 'floating'; require BASE_PATH . '/includes/for_sale_banner.php'; ?>

    <!-- Frontend Core Scripts -->
    <script src="<?= BASE_URL ?>/assets/js/main.js"></script>
</body>
</html>
