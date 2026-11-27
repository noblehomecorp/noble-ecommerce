<?php
// handler/check-qrph.php
// Polled by the frontend every 5 s to check whether a QR Ph payment was received.

header('Content-Type: application/json');

if (empty($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'error' => 'Not authenticated']);
    exit;
}

$userId  = intval($_SESSION['user_id']);
$orderId = intval($_GET['order_id'] ?? 0);

if (!$orderId) {
    echo json_encode(['status' => 'error', 'error' => 'Missing order_id']);
    exit;
}

include ROOT_PATH . '/network/connect.php';

$s = $conn->prepare("
    SELECT payment_status, final_order_id
    FROM noblependingorder
    WHERE id = ? AND user_id = ?
");
$s->bind_param("ii", $orderId, $userId);
$s->execute();
$row = $s->get_result()->fetch_assoc();
$s->close();

if (!$row) {
    echo json_encode(['status' => 'error', 'error' => 'Order not found']);
    exit;
}

switch ($row['payment_status']) {
    case 'paid':
        echo json_encode(['status' => 'paid', 'order_id' => intval($row['final_order_id'])]);
        break;

    case 'sold_out': // another customer paid first and the item ran out
        echo json_encode(['status' => 'sold_out', 'redirect' => BASE_URL . '/']);
        break;

    case 'cancelled':
    case 'expired':
        echo json_encode(['status' => 'failed']);
        break;

    default: // 'pending' — keep polling
        echo json_encode(['status' => 'pending']);
        break;
}
exit;