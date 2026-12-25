<?php
/**
 * Order Success & Confirmation Page (with strict ownership authorization)
 */
require_once __DIR__ . '/config/config.php';
$pageTitle = 'Order Confirmed - ' . APP_NAME;

$orderNumber = trim($_GET['order'] ?? $_SESSION['last_order_number'] ?? '');

if ($orderNumber === '') {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$pdo = db();
$stmt = $pdo->prepare("SELECT * FROM orders WHERE order_number = ? LIMIT 1");
$stmt->execute([$orderNumber]);
$order = $stmt->fetch();

if (!$order) {
    set_flash('error', 'Order not found.');
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

// Enforce order ownership authorization (prevent IDOR / PII leak)
$isAuthorized = false;
if (is_admin()) {
    $isAuthorized = true;
} elseif (is_logged_in() && $order['user_id'] !== null && (int)$order['user_id'] === (int)$_SESSION['user_id']) {
    $isAuthorized = true;
} elseif (!empty($_SESSION['last_order_number']) && hash_equals((string)$_SESSION['last_order_number'], $order['order_number'])) {
    $isAuthorized = true;
} elseif (!empty($_SESSION['recent_order_numbers']) && in_array($order['order_number'], (array)$_SESSION['recent_order_numbers'], true)) {
    $isAuthorized = true;
}

if (!$isAuthorized) {
    http_response_code(403);
    require_once __DIR__ . '/includes/header.php';
    ?>
    <div class="max-w-lg mx-auto px-4 py-20 text-center">
        <div class="bg-white rounded-3xl border border-slate-200 p-10 shadow-sm space-y-4">
            <div class="w-16 h-16 rounded-full bg-rose-50 text-rose-600 flex items-center justify-center mx-auto text-2xl">
                <i class="fa-solid fa-shield-halved"></i>
            </div>
            <h1 class="text-2xl font-black text-slate-900">Access Denied</h1>
            <p class="text-sm text-slate-500">You are not authorized to view this order receipt. Please sign in to the account that placed this order.</p>
            <div class="pt-4 flex items-center justify-center gap-3">
                <a href="<?= BASE_URL ?>/login.php" class="px-6 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-500 text-white text-xs font-bold uppercase tracking-wider">Sign In</a>
                <a href="<?= BASE_URL ?>/index.php" class="px-6 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold uppercase tracking-wider">Home</a>
            </div>
        </div>
    </div>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

// Fetch order items
$itemStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?");
$itemStmt->execute([$order['id']]);
$orderItems = $itemStmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-16">

    <!-- Success Banner -->
    <div class="bg-white rounded-3xl border border-slate-200/80 p-6 sm:p-12 shadow-sm text-center mb-8 no-print">
        <div class="w-16 h-16 sm:w-20 sm:h-20 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto text-2xl sm:text-3xl mb-5 sm:mb-6 ring-8 ring-emerald-50/50">
            <i class="fa-solid fa-circle-check"></i>
        </div>

        <span class="text-xs font-bold text-emerald-600 uppercase tracking-widest">Order Confirmed</span>
        <h1 class="text-2xl sm:text-4xl font-black text-slate-900 tracking-tight mt-1">Thank You For Your Order!</h1>
        <p class="text-slate-500 text-sm sm:text-base mt-2 max-w-md mx-auto">
            Save your order reference below. You can print this receipt or check status in your account dashboard.
        </p>

        <div class="mt-6 inline-flex items-center gap-3 px-4 py-2 rounded-2xl bg-slate-100 text-slate-800 text-sm font-semibold">
            <span class="text-slate-500">Order Reference:</span>
            <span class="font-mono font-bold text-brand-600"><?= e($order['order_number']) ?></span>
        </div>

        <div class="mt-8 flex flex-wrap items-center justify-center gap-4">
            <button type="button" onclick="window.print()" class="px-6 py-3 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs uppercase tracking-wider flex items-center gap-2 transition-colors">
                <i class="fa-solid fa-print"></i>
                <span>Print Receipt</span>
            </button>
            <?php if (is_logged_in()): ?>
                <a href="<?= BASE_URL ?>/account.php?tab=orders" class="px-6 py-3 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs uppercase tracking-wider transition-colors">
                    View My Orders
                </a>
            <?php endif; ?>
            <a href="<?= BASE_URL ?>/products.php" class="px-6 py-3 rounded-xl bg-brand-600 hover:bg-brand-500 text-white font-bold text-xs uppercase tracking-wider transition-colors">
                Continue Shopping
            </a>
        </div>
    </div>

    <!-- Receipt Card Details (Printable Area) -->
    <div id="invoice-print-area" class="bg-white rounded-3xl border border-slate-200/80 p-5 sm:p-10 shadow-sm space-y-6 sm:space-y-8">

        <div class="flex flex-col sm:flex-row justify-between sm:items-center pb-6 border-b border-slate-100 gap-4">
            <div>
                <h3 class="text-xl font-bold text-slate-900">Receipt Details — <?= e($order['order_number']) ?></h3>
                <p class="text-xs text-slate-400 mt-0.5">Placed on <?= date('F j, Y, g:i a', strtotime($order['created_at'])) ?></p>
            </div>
            <div class="flex items-center gap-2">
                <?= render_order_status_badge($order['order_status']) ?>
                <?= render_payment_status_badge($order['payment_status']) ?>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-8 text-sm">
            <div>
                <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-2">Shipping Information</h4>
                <div class="space-y-1 text-slate-700 font-medium">
                    <p class="font-bold text-slate-900 text-base"><?= e($order['shipping_name']) ?></p>
                    <p><?= e($order['shipping_address']) ?></p>
                    <p><?= e($order['shipping_city']) ?>, <?= e($order['shipping_state']) ?> <?= e($order['shipping_zip']) ?></p>
                    <p><?= e($order['shipping_country'] ?? 'United States') ?></p>
                    <p class="text-slate-500"><i class="fa-solid fa-phone text-xs mr-1"></i> <?= e($order['shipping_phone']) ?></p>
                    <p class="text-slate-500"><i class="fa-solid fa-envelope text-xs mr-1"></i> <?= e($order['shipping_email']) ?></p>
                </div>
            </div>

            <div>
                <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-2">Payment Method</h4>
                <div class="space-y-2 text-slate-700 font-medium">
                    <p class="font-bold text-slate-900 capitalize flex items-center gap-2">
                        <?php if ($order['payment_method'] === 'cod'): ?>
                            <i class="fa-solid fa-money-bill-wave text-emerald-600"></i> Cash on Delivery (COD)
                        <?php else: ?>
                            <i class="fa-solid fa-credit-card text-brand-600"></i> Credit / Debit Card
                        <?php endif; ?>
                    </p>
                    <p class="text-xs text-slate-500">
                        Status: <span class="font-bold capitalize text-slate-800"><?= e($order['payment_status']) ?></span>
                    </p>
                    <?php if (!empty($order['order_notes'])): ?>
                        <div class="mt-3 p-3 rounded-xl bg-slate-50 border border-slate-100 text-xs">
                            <span class="font-bold text-slate-600">Delivery Notes:</span>
                            <p class="text-slate-500 mt-0.5"><?= e($order['order_notes']) ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="pt-4 border-t border-slate-100">
            <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-4">Purchased Items</h4>
            <div class="divide-y divide-slate-100">
                <?php foreach ($orderItems as $item): ?>
                    <div class="py-3 flex items-center justify-between gap-4">
                        <div class="flex items-center gap-3">
                            <?php if ($item['product_image']): ?>
                                <img src="<?= e(get_image_url($item['product_image'])) ?>" alt="" class="w-12 h-12 object-cover rounded-xl bg-slate-100 border border-slate-200/60 shrink-0">
                            <?php endif; ?>
                            <div>
                                <h5 class="text-sm font-bold text-slate-900"><?= e($item['product_name']) ?></h5>
                                <p class="text-xs text-slate-400">Qty: <?= (int)$item['quantity'] ?> × <?= format_price($item['price']) ?></p>
                            </div>
                        </div>
                        <span class="text-sm font-black text-slate-900"><?= format_price($item['total_price']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="pt-6 border-t border-slate-100 flex justify-end">
            <div class="w-full sm:w-72 space-y-2 text-sm">
                <div class="flex justify-between text-slate-600">
                    <span>Subtotal</span>
                    <span class="font-bold text-slate-900"><?= format_price($order['subtotal']) ?></span>
                </div>
                <?php if ((float)$order['discount_amount'] > 0): ?>
                    <div class="flex justify-between text-emerald-600">
                        <span>Discount<?= !empty($order['coupon_code']) ? ' (' . e($order['coupon_code']) . ')' : '' ?></span>
                        <span class="font-bold">-<?= format_price($order['discount_amount']) ?></span>
                    </div>
                <?php endif; ?>
                <div class="flex justify-between text-slate-600">
                    <span>Shipping</span>
                    <span class="font-bold text-slate-900"><?= (float)$order['shipping_fee'] == 0 ? 'FREE' : format_price($order['shipping_fee']) ?></span>
                </div>
                <div class="flex justify-between text-slate-600">
                    <span>Tax</span>
                    <span class="font-bold text-slate-900"><?= format_price($order['tax_amount']) ?></span>
                </div>
                <div class="pt-3 border-t border-slate-100 flex justify-between items-baseline">
                    <span class="text-base font-bold text-slate-900">Total <?= $order['payment_status'] === 'paid' ? 'Paid' : 'Due' ?></span>
                    <span class="text-2xl font-black text-brand-600"><?= format_price($order['total_amount']) ?></span>
                </div>
            </div>
        </div>

    </div>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
