<?php
/**
 * AJAX Cart API Controller
 *
 * Requires POST + valid CSRF token for all state-changing operations.
 */

header('Content-Type: application/json');
require_once __DIR__ . '/../config/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed. Use POST.']);
    exit;
}

if (!verify_csrf_token()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid or expired security token. Please refresh the page.']);
    exit;
}

$action = $_POST['action'] ?? '';
$pdo = db();
$userId = $_SESSION['user_id'] ?? null;
$sessionId = get_session_id();

function cart_summary_payload(array $summary): array {
    return [
        'subtotal' => $summary['subtotal'],
        'formatted_subtotal' => format_price($summary['subtotal']),
        'discount' => $summary['discount'],
        'formatted_discount' => format_price($summary['discount']),
        'coupon_code' => $summary['coupon_code'],
        'shipping' => $summary['shipping'],
        'formatted_shipping' => format_price($summary['shipping']),
        'tax' => $summary['tax'],
        'formatted_tax' => format_price($summary['tax']),
        'grand_total' => $summary['grand_total'],
        'formatted_grand_total' => format_price($summary['grand_total']),
        'is_free_shipping' => $summary['is_free_shipping'],
        'free_shipping_needed' => $summary['free_shipping_needed']
    ];
}

try {
    switch ($action) {
        case 'add':
            $productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
            $quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
            if ($quantity === null || $quantity === false) {
                $quantity = 1;
            }

            if (!$productId || $quantity <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Invalid product or quantity']);
                exit;
            }

            // Verify product & category are active and check stock
            $stmt = $pdo->prepare("
                SELECT p.id, p.name, p.price, p.sale_price, p.stock_quantity, p.status
                FROM products p
                JOIN categories c ON p.category_id = c.id
                WHERE p.id = ? AND c.status = 'active'
                LIMIT 1
            ");
            $stmt->execute([$productId]);
            $product = $stmt->fetch();

            if (!$product || $product['status'] !== 'active') {
                echo json_encode(['success' => false, 'message' => 'Product is currently unavailable']);
                exit;
            }

            if ((int)$product['stock_quantity'] < $quantity) {
                echo json_encode([
                    'success' => false,
                    'message' => "Only {$product['stock_quantity']} units available in stock"
                ]);
                exit;
            }

            if ($userId) {
                $check = $pdo->prepare("SELECT id, quantity FROM cart WHERE user_id = ? AND product_id = ?");
                $check->execute([$userId, $productId]);
            } else {
                $check = $pdo->prepare("SELECT id, quantity FROM cart WHERE session_id = ? AND user_id IS NULL AND product_id = ?");
                $check->execute([$sessionId, $productId]);
            }

            $existing = $check->fetch();

            if ($existing) {
                $newQuantity = (int)$existing['quantity'] + $quantity;
                if ($newQuantity > (int)$product['stock_quantity']) {
                    echo json_encode([
                        'success' => false,
                        'message' => "Cannot add more. You already have {$existing['quantity']} in cart (Stock limit: {$product['stock_quantity']})"
                    ]);
                    exit;
                }

                $pdo->prepare("UPDATE cart SET quantity = ? WHERE id = ?")->execute([$newQuantity, $existing['id']]);
            } else {
                if ($userId) {
                    $pdo->prepare("INSERT INTO cart (user_id, session_id, product_id, quantity) VALUES (?, ?, ?, ?)")
                        ->execute([$userId, $sessionId, $productId, $quantity]);
                } else {
                    $pdo->prepare("INSERT INTO cart (session_id, product_id, quantity) VALUES (?, ?, ?)")
                        ->execute([$sessionId, $productId, $quantity]);
                }
            }

            $summary = calculate_cart_summary();
            echo json_encode([
                'success' => true,
                'message' => "Added \"{$product['name']}\" to your cart!",
                'cart_count' => get_cart_count(),
                'summary' => cart_summary_payload($summary)
            ]);
            exit;

        case 'update':
            $cartId = filter_input(INPUT_POST, 'cart_id', FILTER_VALIDATE_INT);
            $quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);

            if (!$cartId || !$quantity || $quantity <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Invalid cart item or quantity']);
                exit;
            }

            if ($userId) {
                $stmt = $pdo->prepare("SELECT c.id, c.quantity as current_qty, c.product_id, p.stock_quantity, p.price, p.sale_price, p.status FROM cart c JOIN products p ON c.product_id = p.id WHERE c.id = ? AND c.user_id = ?");
                $stmt->execute([$cartId, $userId]);
            } else {
                $stmt = $pdo->prepare("SELECT c.id, c.quantity as current_qty, c.product_id, p.stock_quantity, p.price, p.sale_price, p.status FROM cart c JOIN products p ON c.product_id = p.id WHERE c.id = ? AND c.session_id = ? AND c.user_id IS NULL");
                $stmt->execute([$cartId, $sessionId]);
            }

            $cartItem = $stmt->fetch();

            if (!$cartItem) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Cart item not found']);
                exit;
            }

            if ($cartItem['status'] !== 'active' || (int)$cartItem['stock_quantity'] <= 0) {
                echo json_encode([
                    'success' => false,
                    'message' => 'This product is no longer available.',
                    'previous_quantity' => (int)$cartItem['current_qty']
                ]);
                exit;
            }

            if ($quantity > (int)$cartItem['stock_quantity']) {
                echo json_encode([
                    'success' => false,
                    'message' => "Stock limit exceeded. Only {$cartItem['stock_quantity']} available.",
                    'previous_quantity' => (int)$cartItem['current_qty']
                ]);
                exit;
            }

            $pdo->prepare("UPDATE cart SET quantity = ? WHERE id = ?")->execute([$quantity, $cartId]);

            $effectivePrice = ($cartItem['sale_price'] !== null && (float)$cartItem['sale_price'] > 0 && (float)$cartItem['sale_price'] < (float)$cartItem['price'])
                ? (float)$cartItem['sale_price']
                : (float)$cartItem['price'];
            $itemSubtotal = $effectivePrice * $quantity;

            $summary = calculate_cart_summary();
            echo json_encode([
                'success' => true,
                'message' => 'Cart quantity updated',
                'cart_count' => get_cart_count(),
                'item_subtotal' => format_price($itemSubtotal),
                'summary' => cart_summary_payload($summary)
            ]);
            exit;

        case 'remove':
            $cartId = filter_input(INPUT_POST, 'cart_id', FILTER_VALIDATE_INT);

            if (!$cartId) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Invalid cart item ID']);
                exit;
            }

            if ($userId) {
                $pdo->prepare("DELETE FROM cart WHERE id = ? AND user_id = ?")->execute([$cartId, $userId]);
            } else {
                $pdo->prepare("DELETE FROM cart WHERE id = ? AND session_id = ? AND user_id IS NULL")->execute([$cartId, $sessionId]);
            }

            $summary = calculate_cart_summary();
            echo json_encode([
                'success' => true,
                'message' => 'Item removed from your cart',
                'cart_count' => get_cart_count(),
                'summary' => cart_summary_payload($summary)
            ]);
            exit;

        case 'clear':
            if ($userId) {
                $pdo->prepare("DELETE FROM cart WHERE user_id = ?")->execute([$userId]);
            } else {
                $pdo->prepare("DELETE FROM cart WHERE session_id = ? AND user_id IS NULL")->execute([$sessionId]);
            }
            unset($_SESSION['applied_coupon']);

            echo json_encode(['success' => true, 'message' => 'Cart emptied successfully', 'cart_count' => 0]);
            exit;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Unknown cart action']);
            exit;
    }
} catch (Exception $e) {
    error_log('Cart API Error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to update your cart right now. Please try again.']);
    exit;
}
