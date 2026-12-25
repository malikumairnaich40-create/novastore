<?php
/**
 * Admin Panel - Delete Product Handler (CSRF + safe upload cleanup)
 */
require_once __DIR__ . '/includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        set_flash('error', 'Invalid security token.');
        header('Location: ' . BASE_URL . '/admin/products.php');
        exit;
    }

    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if ($id) {
        $pdo = db();

        $stmt = $pdo->prepare("SELECT image, gallery_images, name FROM products WHERE id = ?");
        $stmt->execute([$id]);
        $product = $stmt->fetch();

        if ($product) {
            delete_uploaded_image($product['image'] ?? null);
            if (!empty($product['gallery_images'])) {
                $gallery = json_decode($product['gallery_images'], true);
                if (is_array($gallery)) {
                    foreach ($gallery as $img) {
                        delete_uploaded_image(is_string($img) ? $img : null);
                    }
                }
            }

            $pdo->prepare("DELETE FROM products WHERE id = ?")->execute([$id]);
            set_flash('success', "Product \"{$product['name']}\" was deleted successfully.");
        }
    }
}

header('Location: ' . BASE_URL . '/admin/products.php');
exit;
