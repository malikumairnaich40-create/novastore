<?php
/**
 * AJAX Coupon API Controller
 *
 * Validates promo codes against the coupons table and stores in session.
 */

header('Content-Type: application/json');
require_once __DIR__ . '/../config/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

if (!verify_csrf_token()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid or expired security token.']);
    exit;
}

$action = $_POST['action'] ?? 'apply';

try {
    if ($action === 'remove') {
        unset($_SESSION['applied_coupon']);
        $summary = calculate_cart_summary();
        echo json_encode([
            'success' => true,
            'message' => 'Promo code removed.',
            'summary' => [
                'subtotal' => $summary['subtotal'],
                'formatted_subtotal' => format_price($summary['subtotal']),
                'discount' => $summary['discount'],
                'formatted_discount' => format_price($summary['discount']),
                'coupon_code' => null,
                'shipping' => $summary['shipping'],
                'formatted_shipping' => format_price($summary['shipping']),
                'tax' => $summary['tax'],
                'formatted_tax' => format_price($summary['tax']),
                'grand_total' => $summary['grand_total'],
                'formatted_grand_total' => format_price($summary['grand_total']),
                'is_free_shipping' => $summary['is_free_shipping'],
                'free_shipping_needed' => $summary['free_shipping_needed']
            ]
        ]);
        exit;
    }

    $code = trim($_POST['code'] ?? '');
    $items = get_cart_items();
    $subtotal = 0.0;
    foreach ($items as $item) {
        $subtotal += (float)$item['subtotal'];
    }
    $subtotal = round($subtotal, 2);

    if ($subtotal <= 0) {
        echo json_encode(['success' => false, 'message' => 'Your cart is empty.']);
        exit;
    }

    $res = validate_coupon_code($code, $subtotal);
    if (!$res['valid']) {
        echo json_encode(['success' => false, 'message' => $res['message']]);
        exit;
    }

    $_SESSION['applied_coupon'] = $res['code'];
    $summary = calculate_cart_summary($items);

    echo json_encode([
        'success' => true,
        'message' => $res['message'],
        'summary' => [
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
        ]
    ]);
    exit;
} catch (Exception $e) {
    error_log('Coupon API Error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to apply promo code right now.']);
    exit;
}
