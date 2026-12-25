<?php
/**
 * Checkout & Order Processing
 */
$pageTitle = 'Secure Checkout - ' . 'NovaStore';
require_once __DIR__ . '/config/config.php';
$pageTitle = 'Secure Checkout - ' . APP_NAME;

$summary = calculate_cart_summary();
$items = $summary['items'];

if (empty($items)) {
    set_flash('error', 'Your shopping cart is empty.');
    header('Location: ' . BASE_URL . '/cart.php');
    exit;
}

$currentUser = current_user();
$pdo = db();
$errors = [];

// Allowed payment methods: COD always; simulated card only when DEMO_MODE is true
$allowedPaymentMethods = DEMO_MODE ? ['cod', 'card'] : ['cod'];

// Handle Checkout Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        $errors[] = 'Invalid or expired security token. Please try again.';
    }

    $shippingName    = trim($_POST['shipping_name'] ?? '');
    $shippingEmail   = trim($_POST['shipping_email'] ?? '');
    $shippingPhone   = trim($_POST['shipping_phone'] ?? '');
    $shippingAddress = trim($_POST['shipping_address'] ?? '');
    $shippingCity    = trim($_POST['shipping_city'] ?? '');
    $shippingState   = trim($_POST['shipping_state'] ?? '');
    $shippingZip     = trim($_POST['shipping_zip'] ?? '');
    $shippingCountry = trim($_POST['shipping_country'] ?? ($currentUser['country'] ?? 'United States'));
    $paymentMethod   = trim($_POST['payment_method'] ?? 'cod');
    $orderNotes      = trim($_POST['order_notes'] ?? '');

    if ($shippingName === '') $errors[] = 'Full name is required.';
    if ($shippingEmail === '' || !filter_var($shippingEmail, FILTER_VALIDATE_EMAIL)) $errors[] = 'A valid email address is required.';
    if ($shippingPhone === '') $errors[] = 'Phone number is required.';
    if ($shippingAddress === '') $errors[] = 'Street address is required.';
    if ($shippingCity === '') $errors[] = 'City is required.';
    if ($shippingState === '') $errors[] = 'State / Province is required.';
    if ($shippingZip === '') $errors[] = 'Postal / Zip code is required.';
    if ($shippingCountry === '') $errors[] = 'Country is required.';

    if (!in_array($paymentMethod, $allowedPaymentMethods, true)) {
        $errors[] = 'The selected payment method is not currently available.';
    }

    if ($paymentMethod === 'card' && DEMO_MODE) {
        $cardNumber = preg_replace('/\D/', '', $_POST['card_number'] ?? '');
        $cardExpiry = trim($_POST['card_expiry'] ?? '');
        $cardCvv    = preg_replace('/\D/', '', $_POST['card_cvv'] ?? '');

        if (strlen($cardNumber) < 12 || $cardExpiry === '' || strlen($cardCvv) < 3) {
            $errors[] = 'Please provide valid demo card details.';
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $userId = $currentUser ? (int)$currentUser['id'] : null;
            $sessionId = get_session_id();

            // Re-fetch cart items inside transaction and lock product rows
            if ($userId) {
                $cartStmt = $pdo->prepare("SELECT c.product_id, c.quantity FROM cart c WHERE c.user_id = ?");
                $cartStmt->execute([$userId]);
            } else {
                $cartStmt = $pdo->prepare("SELECT c.product_id, c.quantity FROM cart c WHERE c.session_id = ? AND c.user_id IS NULL");
                $cartStmt->execute([$sessionId]);
            }
            $cartRows = $cartStmt->fetchAll();

            if (empty($cartRows)) {
                throw new RuntimeException('Your shopping cart is empty.');
            }

            $lockedItems = [];
            $subtotal = 0.0;

            $prodLockStmt = $pdo->prepare("
                SELECT p.id, p.name, p.image, p.price, p.sale_price, p.stock_quantity, p.status, c.status as category_status
                FROM products p
                JOIN categories c ON p.category_id = c.id
                WHERE p.id = ?" . sql_for_update() . "
            ");

            foreach ($cartRows as $cartRow) {
                $qty = (int)$cartRow['quantity'];
                $prodLockStmt->execute([(int)$cartRow['product_id']]);
                $prod = $prodLockStmt->fetch();

                if (!$prod || $prod['status'] !== 'active' || $prod['category_status'] !== 'active') {
                    throw new RuntimeException('One of the items in your cart is no longer available.');
                }
                if ($qty <= 0 || (int)$prod['stock_quantity'] < $qty) {
                    throw new RuntimeException("Sorry, \"{$prod['name']}\" has insufficient stock (Available: " . (int)$prod['stock_quantity'] . "). Please update your cart.");
                }

                $effectivePrice = ($prod['sale_price'] !== null && (float)$prod['sale_price'] > 0 && (float)$prod['sale_price'] < (float)$prod['price'])
                    ? (float)$prod['sale_price']
                    : (float)$prod['price'];
                $lineTotal = round($effectivePrice * $qty, 2);
                $subtotal += $lineTotal;

                $lockedItems[] = [
                    'product_id' => (int)$prod['id'],
                    'name' => $prod['name'],
                    'image' => $prod['image'],
                    'price' => $effectivePrice,
                    'quantity' => $qty,
                    'subtotal' => $lineTotal
                ];
            }

            $subtotal = round($subtotal, 2);

            // Re-validate coupon inside transaction and lock row
            $discountAmount = 0.0;
            $couponCode = null;
            $couponId = null;
            if (!empty($_SESSION['applied_coupon'])) {
                $cStmt = $pdo->prepare("SELECT * FROM coupons WHERE UPPER(code) = ?" . sql_for_update());
                $cStmt->execute([strtoupper(trim((string)$_SESSION['applied_coupon']))]);
                $coupon = $cStmt->fetch();

                if (
                    $coupon &&
                    (int)$coupon['is_active'] === 1 &&
                    (empty($coupon['expires_at']) || strtotime($coupon['expires_at']) >= time()) &&
                    ($coupon['max_uses'] === null || (int)$coupon['used_count'] < (int)$coupon['max_uses']) &&
                    $subtotal >= (float)$coupon['min_order_amount']
                ) {
                    $discountAmount = $coupon['discount_type'] === 'percent'
                        ? round($subtotal * ((float)$coupon['discount_value'] / 100), 2)
                        : round((float)$coupon['discount_value'], 2);
                    $discountAmount = min($discountAmount, $subtotal);
                    $couponCode = $coupon['code'];
                    $couponId = (int)$coupon['id'];
                }
            }

            $taxableSubtotal = max(0.0, round($subtotal - $discountAmount, 2));
            $shippingFee = ($subtotal >= FREE_SHIPPING_THRESHOLD || $subtotal == 0) ? 0.00 : FLAT_SHIPPING_FEE;
            $taxAmount = round($taxableSubtotal * TAX_RATE, 2);
            $grandTotal = round($taxableSubtotal + $shippingFee + $taxAmount, 2);

            // Generate unique Order Number
            $orderNumber = 'ORD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

            // Only mark simulated card as paid when DEMO_MODE is explicitly enabled
            $paymentStatus = ($paymentMethod === 'card' && DEMO_MODE) ? 'paid' : 'pending';
            $orderStatus = 'pending';

            $orderStmt = $pdo->prepare("
                INSERT INTO orders (
                    user_id, order_number, coupon_code, subtotal, tax_amount, shipping_fee, discount_amount,
                    total_amount, payment_method, payment_status, order_status,
                    shipping_name, shipping_email, shipping_phone, shipping_address,
                    shipping_city, shipping_state, shipping_zip, shipping_country, order_notes
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?, ?, ?, ?
                )
            ");

            $orderStmt->execute([
                $userId,
                $orderNumber,
                $couponCode,
                $subtotal,
                $taxAmount,
                $shippingFee,
                $discountAmount,
                $grandTotal,
                $paymentMethod,
                $paymentStatus,
                $orderStatus,
                $shippingName,
                $shippingEmail,
                $shippingPhone,
                $shippingAddress,
                $shippingCity,
                $shippingState,
                $shippingZip,
                $shippingCountry,
                $orderNotes
            ]);

            $orderId = (int)$pdo->lastInsertId();

            $itemStmt = $pdo->prepare("
                INSERT INTO order_items (order_id, product_id, product_name, product_image, price, quantity, total_price)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stockStmt = $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ? AND stock_quantity >= (? + 0)");

            foreach ($lockedItems as $item) {
                $itemStmt->execute([
                    $orderId,
                    $item['product_id'],
                    $item['name'],
                    $item['image'],
                    $item['price'],
                    $item['quantity'],
                    $item['subtotal']
                ]);

                $stockStmt->execute([$item['quantity'], $item['product_id'], $item['quantity']]);
                if ($stockStmt->rowCount() !== 1) {
                    throw new RuntimeException("Insufficient stock for \"{$item['name']}\".");
                }
            }

            if ($couponId !== null) {
                $pdo->prepare("UPDATE coupons SET used_count = used_count + 1 WHERE id = ?")->execute([$couponId]);
            }

            // Clear cart & coupon
            if ($userId) {
                $pdo->prepare("DELETE FROM cart WHERE user_id = ?")->execute([$userId]);
            } else {
                $pdo->prepare("DELETE FROM cart WHERE session_id = ? AND user_id IS NULL")->execute([$sessionId]);
            }
            unset($_SESSION['applied_coupon']);

            $pdo->commit();

            // Record order authorization for confirmation page access
            $_SESSION['last_order_id'] = $orderId;
            $_SESSION['last_order_number'] = $orderNumber;
            if (!isset($_SESSION['recent_order_numbers']) || !is_array($_SESSION['recent_order_numbers'])) {
                $_SESSION['recent_order_numbers'] = [];
            }
            $_SESSION['recent_order_numbers'][] = $orderNumber;

            header('Location: ' . BASE_URL . '/order-success.php?order=' . urlencode($orderNumber));
            exit;
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $e->getMessage();
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Checkout Error: ' . $e->getMessage());
            $errors[] = 'We could not process your order right now. Please try again.';
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="bg-slate-100/60 border-b border-slate-200/80 py-8">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <h1 class="text-3xl font-black text-slate-900 tracking-tight">Checkout</h1>
        <p class="text-slate-500 text-sm mt-1">Complete your delivery address and payment details</p>
    </div>
</div>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">

    <?php if (!empty($errors)): ?>
        <div class="mb-8 p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-sm">
            <div class="flex items-center gap-2 font-bold mb-1">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span>Please fix the following errors:</span>
            </div>
            <ul class="list-disc list-inside space-y-1 text-xs">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form action="<?= BASE_URL ?>/checkout.php" method="POST" id="checkout-form">
        <?= csrf_field() ?>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 items-start">

            <!-- Left Column: Shipping & Payment Details (7 cols) -->
            <div class="lg:col-span-7 space-y-8">

                <div class="bg-white rounded-3xl border border-slate-200/80 p-6 sm:p-8 shadow-sm space-y-6">
                    <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                        <div class="flex items-center gap-3">
                            <div class="w-8 h-8 rounded-xl bg-brand-50 text-brand-600 font-black flex items-center justify-center text-sm">1</div>
                            <h2 class="text-lg font-bold text-slate-900">Shipping & Contact Details</h2>
                        </div>
                        <?php if (!$currentUser): ?>
                            <a href="<?= BASE_URL ?>/login.php" class="text-xs font-semibold text-brand-600 hover:underline">Already have an account? Log in</a>
                        <?php endif; ?>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Full Name *</label>
                            <input type="text" name="shipping_name" value="<?= e($_POST['shipping_name'] ?? $currentUser['name'] ?? '') ?>" required placeholder="e.g. Alex Johnson" class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 text-sm outline-none">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Email Address *</label>
                            <input type="email" name="shipping_email" value="<?= e($_POST['shipping_email'] ?? $currentUser['email'] ?? '') ?>" required placeholder="your@email.com" class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 text-sm outline-none">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Phone Number *</label>
                            <input type="tel" name="shipping_phone" value="<?= e($_POST['shipping_phone'] ?? $currentUser['phone'] ?? '') ?>" required placeholder="03117857616" class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 text-sm outline-none">
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Street Address *</label>
                            <input type="text" name="shipping_address" value="<?= e($_POST['shipping_address'] ?? $currentUser['address'] ?? '') ?>" required placeholder="123 Main Street, Apt 4B" class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 text-sm outline-none">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">City *</label>
                            <input type="text" name="shipping_city" value="<?= e($_POST['shipping_city'] ?? $currentUser['city'] ?? '') ?>" required placeholder="New York" class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 text-sm outline-none">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">State / Region *</label>
                            <input type="text" name="shipping_state" value="<?= e($_POST['shipping_state'] ?? $currentUser['state'] ?? '') ?>" required placeholder="NY" class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 text-sm outline-none">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Postal / Zip Code *</label>
                            <input type="text" name="shipping_zip" value="<?= e($_POST['shipping_zip'] ?? $currentUser['zip_code'] ?? '') ?>" required placeholder="10001" class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 text-sm outline-none">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Country *</label>
                            <input type="text" name="shipping_country" value="<?= e($_POST['shipping_country'] ?? $currentUser['country'] ?? 'United States') ?>" required placeholder="United States" class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 text-sm outline-none">
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Delivery Instructions (Optional)</label>
                            <textarea name="order_notes" rows="2" placeholder="e.g. Leave package by the porch" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 text-sm outline-none"><?= e($_POST['order_notes'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>

                <!-- Section 2: Payment Method -->
                <div class="bg-white rounded-3xl border border-slate-200/80 p-6 sm:p-8 shadow-sm space-y-6">
                    <div class="flex items-center gap-3 pb-4 border-b border-slate-100">
                        <div class="w-8 h-8 rounded-xl bg-brand-50 text-brand-600 font-black flex items-center justify-center text-sm">2</div>
                        <h2 class="text-lg font-bold text-slate-900">Payment Selection</h2>
                    </div>

                    <div class="space-y-3">
                        <label class="payment-method-option flex items-start gap-4 p-4 rounded-2xl border-2 border-brand-500 bg-brand-50/30 cursor-pointer transition-all">
                            <input type="radio" name="payment_method" value="cod" checked onchange="togglePaymentInputs('cod')" class="mt-1 text-brand-600 focus:ring-brand-500">
                            <div class="flex-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-slate-900 text-sm">Cash on Delivery (COD)</span>
                                    <i class="fa-solid fa-money-bill-wave text-emerald-600 text-lg"></i>
                                </div>
                                <p class="text-xs text-slate-500 mt-1">Pay with cash upon receiving your package at your doorstep.</p>
                            </div>
                        </label>

                        <?php if (DEMO_MODE): ?>
                            <label class="payment-method-option flex items-start gap-4 p-4 rounded-2xl border-2 border-slate-200 hover:border-slate-300 cursor-pointer transition-all">
                                <input type="radio" name="payment_method" value="card" onchange="togglePaymentInputs('card')" class="mt-1 text-brand-600 focus:ring-brand-500">
                                <div class="flex-1">
                                    <div class="flex items-center justify-between">
                                        <span class="font-bold text-slate-900 text-sm">Credit / Debit Card (Demo Simulation)</span>
                                        <div class="flex items-center gap-2 text-slate-400 text-lg">
                                            <i class="fa-brands fa-cc-visa"></i>
                                            <i class="fa-brands fa-cc-mastercard"></i>
                                        </div>
                                    </div>
                                    <p class="text-xs text-amber-600 mt-1">Demo mode only — do not enter real card numbers.</p>
                                </div>
                            </label>
                        <?php endif; ?>
                    </div>

                    <?php if (DEMO_MODE): ?>
                        <div id="card-fields-box" class="hidden pt-4 space-y-4 bg-slate-50 p-4 rounded-2xl border border-slate-200">
                            <div>
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Test Card Number</label>
                                <input type="text" name="card_number" placeholder="4242 4242 4242 4242" maxlength="19" autocomplete="off" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm bg-white outline-none focus:ring-2 focus:ring-brand-500">
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Expiry Date</label>
                                    <input type="text" name="card_expiry" placeholder="12/30" maxlength="5" autocomplete="off" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm bg-white outline-none focus:ring-2 focus:ring-brand-500">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">CVC / CVV</label>
                                    <input type="password" name="card_cvv" placeholder="123" maxlength="4" autocomplete="off" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm bg-white outline-none focus:ring-2 focus:ring-brand-500">
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Right Column: Order Summary (5 cols) -->
            <div class="lg:col-span-5 space-y-6">
                <div class="bg-white rounded-3xl border border-slate-200/80 p-6 sm:p-8 shadow-sm space-y-6 sticky top-28">
                    <h2 class="text-lg font-bold text-slate-900 border-b border-slate-100 pb-4">Order Items (<?= $summary['total_quantity'] ?>)</h2>

                    <div class="max-h-72 overflow-y-auto divide-y divide-slate-100 pr-1 space-y-3">
                        <?php foreach ($items as $item): ?>
                            <div class="pt-3 first:pt-0 flex items-center justify-between gap-3">
                                <div class="flex items-center gap-3">
                                    <div class="relative">
                                        <img src="<?= e(get_image_url($item['image'])) ?>" alt="" class="w-12 h-12 object-cover rounded-xl bg-slate-100 border border-slate-200/60 shrink-0">
                                        <span class="absolute -top-1.5 -right-1.5 w-5 h-5 rounded-full bg-slate-800 text-white text-[10px] font-bold flex items-center justify-center">
                                            <?= (int)$item['quantity'] ?>
                                        </span>
                                    </div>
                                    <div>
                                        <h4 class="text-xs font-bold text-slate-900 leading-snug break-words"><?= e($item['name']) ?></h4>
                                        <p class="text-[11px] text-slate-400"><?= format_price($item['effective_price']) ?> each</p>
                                    </div>
                                </div>
                                <span class="text-xs font-black text-slate-900 shrink-0"><?= format_price($item['subtotal']) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="pt-4 border-t border-slate-100 space-y-2.5 text-sm">
                        <div class="flex justify-between text-slate-600">
                            <span>Subtotal</span>
                            <span class="font-bold text-slate-900"><?= format_price($summary['subtotal']) ?></span>
                        </div>
                        <?php if ($summary['discount'] > 0): ?>
                            <div class="flex justify-between text-emerald-600">
                                <span>Discount (<?= e($summary['coupon_code']) ?>)</span>
                                <span class="font-bold">-<?= format_price($summary['discount']) ?></span>
                            </div>
                        <?php endif; ?>
                        <div class="flex justify-between text-slate-600">
                            <span>Shipping</span>
                            <span class="font-bold text-slate-900">
                                <?= $summary['shipping'] == 0 ? '<span class="text-emerald-600 font-bold">FREE</span>' : format_price($summary['shipping']) ?>
                            </span>
                        </div>
                        <div class="flex justify-between text-slate-600">
                            <span>Tax (<?= (TAX_RATE * 100) ?>%)</span>
                            <span class="font-bold text-slate-900"><?= format_price($summary['tax']) ?></span>
                        </div>
                        <div class="pt-3 border-t border-slate-100 flex justify-between items-baseline">
                            <span class="text-base font-bold text-slate-900">Total Due</span>
                            <span class="text-2xl font-black text-brand-600"><?= format_price($summary['grand_total']) ?></span>
                        </div>
                    </div>

                    <button type="submit" class="w-full py-4 rounded-2xl bg-brand-600 hover:bg-brand-500 text-white font-bold text-base shadow-xl shadow-brand-600/20 hover:scale-[1.02] transition-all flex items-center justify-center gap-2">
                        <i class="fa-solid fa-lock text-sm"></i>
                        <span>Place Your Order</span>
                    </button>

                    <p class="text-center text-xs text-slate-400">Your order is protected with CSRF verification and transactional stock checks.</p>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
function togglePaymentInputs(method) {
    const cardBox = document.getElementById('card-fields-box');
    const options = document.querySelectorAll('.payment-method-option');

    options.forEach(opt => {
        opt.classList.remove('border-brand-500', 'bg-brand-50/30');
        opt.classList.add('border-slate-200');
    });

    const selectedInput = document.querySelector(`input[name="payment_method"][value="${method}"]`);
    if (selectedInput) {
        selectedInput.closest('.payment-method-option').classList.add('border-brand-500', 'bg-brand-50/30');
    }

    if (cardBox) {
        if (method === 'card') {
            cardBox.classList.remove('hidden');
        } else {
            cardBox.classList.add('hidden');
        }
    }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
