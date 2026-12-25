<?php
/**
 * Global Utility Functions & Security Helpers
 */

/**
 * Quick Database Accessor
 */
function db(): PDO {
    return Database::getConnection();
}

/**
 * Return current PDO driver ('sqlite' or 'mysql')
 */
function db_driver(): string {
    return Database::getDriver();
}

/**
 * SQL FOR UPDATE clause (empty on SQLite, which does not support row-level FOR UPDATE)
 */
function sql_for_update(): string {
    return db_driver() === 'mysql' ? ' FOR UPDATE' : '';
}

/**
 * SQL expression that formats a datetime column as 'YYYY-MM'
 */
function sql_year_month(string $column): string {
    return db_driver() === 'mysql'
        ? "DATE_FORMAT({$column}, '%Y-%m')"
        : "strftime('%Y-%m', {$column})";
}

/**
 * SQL INSERT IGNORE prefix (MySQL vs SQLite)
 */
function sql_insert_ignore(): string {
    return db_driver() === 'mysql' ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
}

/**
 * HTML Output Escaping (XSS Prevention)
 */
function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Generate or retrieve CSRF token
 */
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Render Hidden CSRF Input Field
 */
function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Verify CSRF Token
 */
function verify_csrf_token(?string $token = null): bool {
    $token = $token ?? $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    return is_string($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Validate redirect URL stays within current app (prevents open redirects)
 */
function safe_redirect_url(?string $url, string $fallback): string {
    if (empty($url)) {
        return $fallback;
    }
    // Disallow scheme-relative URLs and CR/LF injection
    if (str_contains($url, "\r") || str_contains($url, "\n") || str_starts_with($url, '//')) {
        return $fallback;
    }
    // Allow root-relative paths
    if (str_starts_with($url, '/')) {
        return $url;
    }
    // Allow absolute URLs matching BASE_URL host
    $targetHost = parse_url($url, PHP_URL_HOST);
    $appHost = parse_url(BASE_URL, PHP_URL_HOST);
    if ($targetHost && $appHost && strcasecmp($targetHost, $appHost) === 0) {
        return $url;
    }
    return $fallback;
}

/**
 * Validate image URL (allows only http/https URLs or clean relative upload paths)
 */
function is_valid_image_ref(string $value): bool {
    if ($value === '') {
        return false;
    }
    if (filter_var($value, FILTER_VALIDATE_URL)) {
        $scheme = strtolower((string)parse_url($value, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true);
    }
    // Relative path under assets/uploads/
    return !str_contains($value, '..') && !str_contains($value, '\\') && preg_match('/^(products|categories)\/[a-zA-Z0-9._-]+$/', $value) === 1;
}

/**
 * Check if a user is authenticated
 */
function is_logged_in(): bool {
    return !empty($_SESSION['user_id']);
}

/**
 * Check if the authenticated user is an administrator
 */
function is_admin(): bool {
    return is_logged_in() && isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';
}

/**
 * Get current authenticated user data
 */
function current_user(): ?array {
    if (!is_logged_in()) {
        return null;
    }

    try {
        $stmt = db()->prepare("SELECT id, role, name, email, phone, address, city, state, zip_code, country, created_at FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$_SESSION['user_id']]);
        return $stmt->fetch() ?: null;
    } catch (Exception $e) {
        return null;
    }
}

/**
 * Enforce Customer Login
 */
function require_login(string $redirectUrl = null): void {
    if (!is_logged_in()) {
        $redirect = $redirectUrl ?? $_SERVER['REQUEST_URI'] ?? (BASE_URL . '/index.php');
        $_SESSION['redirect_after_login'] = safe_redirect_url($redirect, BASE_URL . '/account.php');
        set_flash('error', 'Please log in to continue.');
        header('Location: ' . BASE_URL . '/login.php');
        exit;
    }
}

/**
 * Enforce Admin Role
 */
function require_admin(): void {
    if (!is_admin()) {
        set_flash('error', 'Access denied. Administrator privileges required.');
        header('Location: ' . BASE_URL . '/login.php');
        exit;
    }
}

/**
 * Format Price with Currency Symbol
 */
function format_price($price): string {
    $num = (float)$price;
    $decimals = (abs($num - round($num)) < 0.005) ? 0 : 2;
    $sym = preg_match('/^\d+$/', trim(CURRENCY_SYMBOL)) ? 'Rs. ' : CURRENCY_SYMBOL;
    return $sym . number_format($num, $decimals);
}

/**
 * Generate URL-friendly slug
 */
function slugify(string $text): string {
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    $text = @iconv('utf-8', 'us-ascii//TRANSLIT', $text) ?: $text;
    $text = preg_replace('~[^-\w]+~', '', $text);
    $text = trim($text, '-');
    $text = preg_replace('~-+~', '-', $text);
    return strtolower($text ?: 'n-a');
}

/**
 * Flash Message Handler
 */
function set_flash(string $type, string $message): void {
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

function get_flash(): ?array {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * Get or create unique session identifier for guest cart
 */
function get_session_id(): string {
    if (empty($_SESSION['guest_cart_id'])) {
        $_SESSION['guest_cart_id'] = 'guest_' . bin2hex(random_bytes(16));
    }
    return $_SESSION['guest_cart_id'];
}

/**
 * Fetch all items in current cart (DB-backed)
 */
function get_cart_items(): array {
    $pdo = db();
    $userId = $_SESSION['user_id'] ?? null;
    $sessionId = get_session_id();

    if ($userId) {
        $stmt = $pdo->prepare("
            SELECT c.id as cart_id, c.quantity, p.id as product_id, p.name, p.slug, p.price, p.sale_price, p.stock_quantity, p.image, p.status, cat.name as category_name, cat.status as category_status
            FROM cart c
            JOIN products p ON c.product_id = p.id
            LEFT JOIN categories cat ON p.category_id = cat.id
            WHERE c.user_id = ?
            ORDER BY c.created_at DESC
        ");
        $stmt->execute([$userId]);
    } else {
        $stmt = $pdo->prepare("
            SELECT c.id as cart_id, c.quantity, p.id as product_id, p.name, p.slug, p.price, p.sale_price, p.stock_quantity, p.image, p.status, cat.name as category_name, cat.status as category_status
            FROM cart c
            JOIN products p ON c.product_id = p.id
            LEFT JOIN categories cat ON p.category_id = cat.id
            WHERE c.session_id = ? AND c.user_id IS NULL
            ORDER BY c.created_at DESC
        ");
        $stmt->execute([$sessionId]);
    }

    $items = $stmt->fetchAll();
    foreach ($items as &$item) {
        $effectivePrice = ($item['sale_price'] !== null && (float)$item['sale_price'] > 0 && (float)$item['sale_price'] < (float)$item['price'])
            ? (float)$item['sale_price']
            : (float)$item['price'];
        $item['effective_price'] = $effectivePrice;
        $item['subtotal'] = round($effectivePrice * (int)$item['quantity'], 2);
    }

    return $items;
}

/**
 * Get total number of items in cart
 */
function get_cart_count(): int {
    $pdo = db();
    $userId = $_SESSION['user_id'] ?? null;
    $sessionId = get_session_id();

    if ($userId) {
        $stmt = $pdo->prepare("SELECT SUM(quantity) as total_qty FROM cart WHERE user_id = ?");
        $stmt->execute([$userId]);
    } else {
        $stmt = $pdo->prepare("SELECT SUM(quantity) as total_qty FROM cart WHERE session_id = ? AND user_id IS NULL");
        $stmt->execute([$sessionId]);
    }

    $result = $stmt->fetch();
    return (int)($result['total_qty'] ?? 0);
}

/**
 * Validate a coupon code against the DB for a given subtotal
 */
function validate_coupon_code(string $code, float $subtotal): array {
    $code = strtoupper(trim($code));
    if ($code === '') {
        return ['valid' => false, 'message' => 'Please enter a promo code.'];
    }

    $stmt = db()->prepare("SELECT * FROM coupons WHERE UPPER(code) = ? LIMIT 1");
    $stmt->execute([$code]);
    $coupon = $stmt->fetch();

    if (!$coupon || !(int)$coupon['is_active']) {
        return ['valid' => false, 'message' => 'Invalid or inactive promo code.'];
    }
    if (!empty($coupon['expires_at']) && strtotime($coupon['expires_at']) < time()) {
        return ['valid' => false, 'message' => 'This promo code has expired.'];
    }
    if ($coupon['max_uses'] !== null && (int)$coupon['used_count'] >= (int)$coupon['max_uses']) {
        return ['valid' => false, 'message' => 'This promo code has reached its usage limit.'];
    }
    if ($subtotal < (float)$coupon['min_order_amount']) {
        return [
            'valid' => false,
            'message' => 'Minimum order of ' . format_price($coupon['min_order_amount']) . ' required for code ' . $coupon['code'] . '.'
        ];
    }

    if ($coupon['discount_type'] === 'percent') {
        $discount = round($subtotal * ((float)$coupon['discount_value'] / 100), 2);
    } else {
        $discount = round((float)$coupon['discount_value'], 2);
    }
    $discount = min($discount, $subtotal);

    return [
        'valid' => true,
        'coupon' => $coupon,
        'code' => $coupon['code'],
        'discount' => $discount,
        'message' => 'Promo code ' . $coupon['code'] . ' applied (' . format_price($discount) . ' off)!'
    ];
}

/**
 * Calculate Cart Totals (including optional validated coupon)
 */
function calculate_cart_summary(?array $itemsOverride = null): array {
    $items = $itemsOverride ?? get_cart_items();
    $subtotal = 0.0;
    $totalQty = 0;

    foreach ($items as $item) {
        $subtotal += (float)$item['subtotal'];
        $totalQty += (int)$item['quantity'];
    }
    $subtotal = round($subtotal, 2);

    $discount = 0.0;
    $appliedCoupon = null;
    if (!empty($_SESSION['applied_coupon']) && $subtotal > 0) {
        $check = validate_coupon_code((string)$_SESSION['applied_coupon'], $subtotal);
        if ($check['valid']) {
            $discount = $check['discount'];
            $appliedCoupon = $check['coupon'];
        } else {
            unset($_SESSION['applied_coupon']);
        }
    }

    $taxableSubtotal = max(0.0, round($subtotal - $discount, 2));
    $shipping = ($subtotal >= FREE_SHIPPING_THRESHOLD || $subtotal == 0) ? 0.00 : FLAT_SHIPPING_FEE;
    $tax = round($taxableSubtotal * TAX_RATE, 2);
    $grandTotal = round($taxableSubtotal + $shipping + $tax, 2);

    return [
        'items' => $items,
        'item_count' => count($items),
        'total_quantity' => $totalQty,
        'subtotal' => $subtotal,
        'discount' => $discount,
        'coupon_code' => $appliedCoupon['code'] ?? null,
        'coupon_id' => $appliedCoupon['id'] ?? null,
        'shipping' => $shipping,
        'tax' => $tax,
        'grand_total' => $grandTotal,
        'is_free_shipping' => ($subtotal >= FREE_SHIPPING_THRESHOLD && $subtotal > 0),
        'free_shipping_needed' => max(0, round(FREE_SHIPPING_THRESHOLD - $subtotal, 2))
    ];
}

/**
 * Migrate Guest Session Cart to Authenticated User (clamped to active stock)
 */
function migrate_session_cart_to_user(int $userId): void {
    $pdo = db();
    $sessionId = get_session_id();

    $stmt = $pdo->prepare("
        SELECT c.id, c.product_id, c.quantity, p.stock_quantity, p.status
        FROM cart c
        JOIN products p ON c.product_id = p.id
        WHERE c.session_id = ? AND c.user_id IS NULL
    ");
    $stmt->execute([$sessionId]);
    $guestItems = $stmt->fetchAll();

    foreach ($guestItems as $guestItem) {
        if ($guestItem['status'] !== 'active' || (int)$guestItem['stock_quantity'] <= 0) {
            $pdo->prepare("DELETE FROM cart WHERE id = ?")->execute([$guestItem['id']]);
            continue;
        }

        $check = $pdo->prepare("SELECT id, quantity FROM cart WHERE user_id = ? AND product_id = ?");
        $check->execute([$userId, $guestItem['product_id']]);
        $existing = $check->fetch();

        if ($existing) {
            $newQty = min((int)$guestItem['stock_quantity'], (int)$existing['quantity'] + (int)$guestItem['quantity']);
            $pdo->prepare("UPDATE cart SET quantity = ? WHERE id = ?")->execute([$newQty, $existing['id']]);
            $pdo->prepare("DELETE FROM cart WHERE id = ?")->execute([$guestItem['id']]);
        } else {
            $clampedQty = min((int)$guestItem['stock_quantity'], max(1, (int)$guestItem['quantity']));
            $pdo->prepare("UPDATE cart SET user_id = ?, quantity = ? WHERE id = ?")->execute([$userId, $clampedQty, $guestItem['id']]);
        }
    }
}

/**
 * Restore product stock when an order is cancelled (must be called inside a transaction)
 */
function restore_order_stock(PDO $pdo, int $orderId): void {
    $stmt = $pdo->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = ? AND product_id IS NOT NULL");
    $stmt->execute([$orderId]);
    $upd = $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ?");
    foreach ($stmt->fetchAll() as $item) {
        $upd->execute([(int)$item['quantity'], (int)$item['product_id']]);
    }
}

/**
 * Re-deduct product stock when un-cancelling an order (must be called inside a transaction)
 */
function deduct_order_stock(PDO $pdo, int $orderId): void {
    $stmt = $pdo->prepare("SELECT product_id, product_name, quantity FROM order_items WHERE order_id = ? AND product_id IS NOT NULL");
    $stmt->execute([$orderId]);
    $upd = $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ? AND stock_quantity >= (? + 0)");
    foreach ($stmt->fetchAll() as $item) {
        $upd->execute([(int)$item['quantity'], (int)$item['product_id'], (int)$item['quantity']]);
        if ($upd->rowCount() === 0) {
            throw new RuntimeException("Insufficient stock to reinstate \"{$item['product_name']}\".");
        }
    }
}

/**
 * Product & Category Image URL Resolver (http/https or safe local upload path only)
 */
function get_image_url(?string $imagePath, string $fallbackType = 'product'): string {
    $fallback = 'https://images.unsplash.com/photo-1560343090-f0409e92791a?w=600&auto=format&fit=crop&q=80';
    if (empty($imagePath)) {
        return $fallback;
    }

    if (filter_var($imagePath, FILTER_VALIDATE_URL)) {
        $scheme = strtolower((string)parse_url($imagePath, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true) ? $imagePath : $fallback;
    }

    $clean = ltrim(str_replace('\\', '/', $imagePath), '/');
    if (str_contains($clean, '..')) {
        return $fallback;
    }
    return BASE_URL . '/assets/uploads/' . $clean;
}

/**
 * Secure File Uploader
 */
function upload_image(array $file, string $subFolder = 'products'): array {
    $allowedFolders = ['products', 'categories'];
    if (!in_array($subFolder, $allowedFolders, true)) {
        return ['success' => false, 'error' => 'Invalid upload destination.'];
    }

    if (empty($file['name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'No file uploaded or upload error code: ' . ($file['error'] ?? 'unknown')];
    }

    $allowedMimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    $maxSize = 5 * 1024 * 1024; // 5MB

    if ((int)$file['size'] > $maxSize) {
        return ['success' => false, 'error' => 'File size exceeds maximum limit of 5MB.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $imgInfo = @getimagesize($file['tmp_name']);

    if (!array_key_exists($mime, $allowedMimes) || $imgInfo === false) {
        return ['success' => false, 'error' => 'Invalid image file. Only valid JPG, PNG, WEBP, and GIF images are allowed.'];
    }

    $ext = $allowedMimes[$mime];
    $targetDir = UPLOAD_DIR . $subFolder . DIRECTORY_SEPARATOR;

    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }

    $filename = $subFolder . '_' . time() . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    $destination = $targetDir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        return ['success' => false, 'error' => 'Failed to move uploaded file. Check folder permissions.'];
    }

    return [
        'success' => true,
        'filename' => $subFolder . '/' . $filename
    ];
}

/**
 * Safely delete an uploaded local image inside UPLOAD_DIR
 */
function delete_uploaded_image(?string $imagePath): void {
    if (empty($imagePath) || filter_var($imagePath, FILTER_VALIDATE_URL)) {
        return;
    }
    $uploadsReal = realpath(UPLOAD_DIR);
    if ($uploadsReal === false) {
        return;
    }
    $candidate = realpath(UPLOAD_DIR . ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $imagePath), DIRECTORY_SEPARATOR));
    if ($candidate !== false && str_starts_with($candidate, $uploadsReal . DIRECTORY_SEPARATOR) && is_file($candidate)) {
        @unlink($candidate);
    }
}

/**
 * Render Status Badges
 */
function render_order_status_badge(string $status): string {
    $status = strtolower($status);
    $colors = [
        'pending' => 'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-900/30 dark:text-amber-400',
        'processing' => 'bg-blue-100 text-blue-800 border-blue-200 dark:bg-blue-900/30 dark:text-blue-400',
        'shipped' => 'bg-purple-100 text-purple-800 border-purple-200 dark:bg-purple-900/30 dark:text-purple-400',
        'delivered' => 'bg-emerald-100 text-emerald-800 border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-400',
        'cancelled' => 'bg-rose-100 text-rose-800 border-rose-200 dark:bg-rose-900/30 dark:text-rose-400',
    ];

    $color = $colors[$status] ?? 'bg-slate-100 text-slate-800 border-slate-200';
    return '<span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold border ' . $color . '">' . e(ucfirst($status)) . '</span>';
}

function render_payment_status_badge(string $status): string {
    $status = strtolower($status);
    $colors = [
        'paid' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
        'pending' => 'bg-amber-100 text-amber-800 border-amber-200',
        'failed' => 'bg-rose-100 text-rose-800 border-rose-200',
    ];

    $color = $colors[$status] ?? 'bg-slate-100 text-slate-800 border-slate-200';
    return '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border ' . $color . '">' . e(ucfirst($status)) . '</span>';
}
