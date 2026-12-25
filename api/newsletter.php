<?php
/**
 * Newsletter Subscription API Controller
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

$email = strtolower(trim($_POST['email'] ?? ''));

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please enter a valid email address.']);
    exit;
}

try {
    $stmt = db()->prepare(sql_insert_ignore() . " INTO newsletter_subscribers (email) VALUES (?)");
    $stmt->execute([$email]);

    if ($stmt->rowCount() > 0) {
        echo json_encode(['success' => true, 'message' => 'Thank you for subscribing to ' . APP_NAME . ' updates!']);
    } else {
        echo json_encode(['success' => true, 'message' => 'You are already subscribed with this email address.']);
    }
} catch (Exception $e) {
    error_log('Newsletter API Error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to save subscription right now.']);
}
