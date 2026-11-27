<?php
// checkout-cancel.php
// Hit when the user cancels/backs out of PayMongo's hosted checkout page.
// Expires the PayMongo session and marks the checkout cancelled.
// If another customer already bought the item (sold_out), go to the home page instead.

include ROOT_PATH . '/network/connect.php';
require_once ROOT_PATH . '/user/ui-page/backend/backend-page-5/helper/stock-reserve-helper.php';

if (empty($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/google');
    exit;
}

$userId         = intval($_SESSION['user_id']);
$pendingOrderId = intval($_GET['pending'] ?? 0);

if ($pendingOrderId > 0) {
    $s = $conn->prepare("SELECT id, payment_status FROM noblependingorder WHERE id = ? AND user_id = ? AND used = 0");
    $s->bind_param("ii", $pendingOrderId, $userId);
    $s->execute();
    $owned = $s->get_result()->fetch_assoc();
    $s->close();

    if ($owned && $owned['payment_status'] === 'sold_out') {
        $_SESSION['nh_flash'] = ['type' => 'warning', 'msg' => 'Sorry, an item in your order was just sold out to another customer. You were not charged.'];
        header('Location: ' . BASE_URL . '/');
        exit;
    }

    if ($owned) {
        cancelPendingOrder($conn, $pendingOrderId, 'cancelled');
    }
}

header('Location: ' . BASE_URL . '/checkout?cancelled=1');
exit;