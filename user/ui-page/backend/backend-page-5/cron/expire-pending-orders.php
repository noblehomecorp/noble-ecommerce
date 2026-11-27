<?php
// cron/expire-pending-orders.php
// Run every few minutes via cron. Expires checkouts that were left open longer
// than NH_PENDING_ORDER_TTL_MINUTES (30 min): the PayMongo session is expired
// so it can no longer be paid, and the status becomes 'expired'.
include ROOT_PATH . '/network/connect.php';
require_once ROOT_PATH . '/user/ui-page/backend/backend-page-5/helper/stock-reserve-helper.php';

expireStalePendingOrders($conn, 100);

echo "Done.\n";