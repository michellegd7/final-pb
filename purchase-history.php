<?php
session_name('customer');

include 'database.php';
session_start();
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

$user = $_SESSION['username'];

// Fetch customer profile
$profileQuery = "SELECT * FROM customer WHERE username = ?";
$profileStmt = mysqli_prepare($conn, $profileQuery);
mysqli_stmt_bind_param($profileStmt, "s", $user);
mysqli_stmt_execute($profileStmt);
$profileResult = mysqli_stmt_get_result($profileStmt);
$profile = mysqli_fetch_assoc($profileResult);

if (!$profile) {
    echo "Profile not found!";
    exit();
}

$customer_id = $profile['customer_id'];

// Check if is_customized column exists
$columnsCheck = mysqli_query($conn, "SHOW COLUMNS FROM orders LIKE 'is_customized'");
$hasCustomizedColumn = mysqli_num_rows($columnsCheck) > 0;

// Build query based on column existence
if ($hasCustomizedColumn) {
    $orderQuery = "SELECT 
      o.order_id,
      o.order_date,
      o.due_date,
      o.status as order_status,
      o.is_customized,
      p.payment_method,
      p.payment_status,
      p.downpayment,
      p.total_amount,
      p.payment_date,
      oi.order_item_id,
      oi.item_type,
      oi.measurement,
      oi.quantity,
      oi.price as item_price,
      oi.status as item_status
  FROM orders o 
  LEFT JOIN payment p ON o.order_id = p.order_id 
  LEFT JOIN order_item oi ON o.order_id = oi.order_id
  WHERE o.customer_id = ? 
  ORDER BY o.order_date DESC, o.order_id DESC";
} else {
    $orderQuery = "SELECT 
      o.order_id,
      o.order_date,
      o.due_date,
      o.status as order_status,
      0 as is_customized,
      p.payment_method,
      p.payment_status,
      p.downpayment,
      p.total_amount,
      p.payment_date,
      oi.order_item_id,
      oi.item_type,
      oi.measurement,
      oi.quantity,
      oi.price as item_price,
      oi.status as item_status
  FROM orders o 
  LEFT JOIN payment p ON o.order_id = p.order_id 
  LEFT JOIN order_item oi ON o.order_id = oi.order_id
  WHERE o.customer_id = ? 
  ORDER BY o.order_date DESC, o.order_id DESC";
}

$orderStmt = mysqli_prepare($conn, $orderQuery);
mysqli_stmt_bind_param($orderStmt, "i", $customer_id);
mysqli_stmt_execute($orderStmt);
$orderResult = mysqli_stmt_get_result($orderStmt);

// Group orders with their items and calculate totals
$ordersData = [];
while ($row = mysqli_fetch_assoc($orderResult)) {
    $order_id = $row['order_id'];

    if (!isset($ordersData[$order_id])) {
        $ordersData[$order_id] = [
            'order_id' => $row['order_id'],
            'order_date' => $row['order_date'],
            'due_date' => $row['due_date'],
            'order_status' => $row['order_status'],
            'is_customized' => intval($row['is_customized']),
            'payment_method' => $row['payment_method'],
            'payment_status' => $row['payment_status'],
            'downpayment' => floatval($row['downpayment'] ?? 0),
            'total_amount' => floatval($row['total_amount'] ?? 0),
            'payment_date' => $row['payment_date'],
            'items' => [],
            'calculated_total' => 0
        ];
    }

    if ($row['order_item_id']) {
        $item_subtotal = floatval($row['item_price']) * intval($row['quantity']);
        $ordersData[$order_id]['calculated_total'] += $item_subtotal;

        $ordersData[$order_id]['items'][] = [
            'order_item_id' => $row['order_item_id'],
            'item_type' => $row['item_type'],
            'measurement' => $row['measurement'],
            'quantity' => $row['quantity'],
            'item_price' => floatval($row['item_price']),
            'item_status' => $row['item_status'],
            'item_subtotal' => $item_subtotal
        ];
    }
}

// Use payment table total if available, otherwise use calculated total
foreach ($ordersData as $order_id => &$order) {
    if ($order['total_amount'] == 0 && $order['calculated_total'] > 0) {
        $order['total_amount'] = $order['calculated_total'];
    }
    $order['balance'] = max(0, $order['total_amount'] - $order['downpayment']);
}

// Separate active and completed orders
$activeOrders = [];
$completedOrders = [];

foreach ($ordersData as $order) {
    $status = strtolower(trim($order['order_status']));
    if ($status === 'completed') {
        $completedOrders[] = $order;
    } else {
        $activeOrders[] = $order;
    }
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Purchase History - Pink Blush Tailoring</title>
    <link rel="stylesheet" href="profile.css" />
    <style>
        .page-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            border-radius: 12px;
            margin-bottom: 30px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .page-header h1 {
            margin: 0;
            font-size: 28px;
            font-weight: 600;
        }

        .page-header p {
            margin: 8px 0 0 0;
            opacity: 0.95;
            font-size: 14px;
        }

        .tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            border-bottom: 2px solid #e5e7eb;
        }

        .tab {
            padding: 12px 24px;
            background: none;
            border: none;
            cursor: pointer;
            font-size: 15px;
            font-weight: 500;
            color: #6b7280;
            position: relative;
            transition: all 0.3s;
        }

        .tab:hover {
            color: #3b82f6;
        }

        .tab.active {
            color: #3b82f6;
        }

        .tab.active::after {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 0;
            right: 0;
            height: 2px;
            background: #3b82f6;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            background: #f9fafb;
            border-radius: 12px;
        }

        .empty-state-icon {
            font-size: 48px;
            margin-bottom: 16px;
        }

        .empty-state h3 {
            color: #374151;
            margin: 0 0 8px 0;
        }

        .empty-state p {
            color: #6b7280;
            margin: 0;
        }

        .order-card {
            background: white;
            border-radius: 12px;
            padding: 24px;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            transition: all 0.3s;
        }

        .order-card:hover {
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        }

        .order-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 16px;
            padding-bottom: 16px;
            border-bottom: 2px solid #f3f4f6;
        }

        .order-number {
            font-size: 18px;
            font-weight: 600;
            color: #1f2937;
        }

        .order-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: capitalize;
        }

        .order-badge.pending,
        .order-badge.order-placed,
        .order-badge.order-confirmation {
            background: #fef3c7;
            color: #92400e;
        }

        .order-badge.processing,
        .order-badge.go-to-shop,
        .order-badge.measurement {
            background: #dbeafe;
            color: #1e40af;
        }

        .order-badge.completed {
            background: #d1fae5;
            color: #065f46;
        }

        .order-badge.cancelled {
            background: #fee2e2;
            color: #991b1b;
        }

        .order-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 16px;
        }

        .info-item {
            display: flex;
            flex-direction: column;
        }

        .info-label {
            font-size: 12px;
            color: #6b7280;
            margin-bottom: 4px;
        }

        .info-value {
            font-size: 14px;
            color: #1f2937;
            font-weight: 500;
        }

        .items-list {
            background: #f9fafb;
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 16px;
        }

        .items-list h4 {
            margin: 0 0 12px 0;
            font-size: 14px;
            color: #374151;
        }

        .item-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 0;
            border-bottom: 1px solid #e5e7eb;
        }

        .item-row:last-child {
            border-bottom: none;
        }

        .item-details {
            flex: 1;
        }

        .item-name {
            font-weight: 500;
            color: #1f2937;
            margin-bottom: 4px;
        }

        .item-meta {
            font-size: 12px;
            color: #6b7280;
        }

        .item-price {
            font-weight: 600;
            color: #1f2937;
        }

        .order-totals {
            display: flex;
            flex-direction: column;
            gap: 8px;
            padding: 16px;
            background: #f9fafb;
            border-radius: 8px;
        }

        .total-row {
            display: flex;
            justify-content: space-between;
            font-size: 14px;
        }

        .total-row.grand-total {
            font-size: 18px;
            font-weight: 700;
            color: #1f2937;
            padding-top: 8px;
            border-top: 2px solid #e5e7eb;
        }

        .customized-badge {
            display: inline-block;
            background: #dbeafe;
            color: #1e40af;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            margin-left: 8px;
        }

        .payment-badge {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
            text-transform: capitalize;
        }

        .payment-badge.paid {
            background: #d1fae5;
            color: #065f46;
        }

        .payment-badge.unpaid,
        .payment-badge.pending {
            background: #fef3c7;
            color: #92400e;
        }

        .payment-badge.partial {
            background: #e0e7ff;
            color: #3730a3;
        }
    </style>
</head>

<body>
    <div class="profile-container">
        <div class="back-btn-container">
            <a href="profile.php" class="dashboard-btn">
                <span>←</span>
                <span>Back to Profile</span>
            </a>

            <a href="customer-dashboard.php" class="dashboard-btn" style="margin-left: 10px;">
                <span>Dashboard</span>
            </a>
        </div>

        <div class="page-header">
            <h1>Purchase History</h1>
            <p>View all your orders, track deliveries, and manage payments</p>
        </div>

        <!-- Tabs -->
        <div class="tabs">
            <button class="tab active" onclick="switchTab(event, 'all')">All Orders (<?= count($ordersData) ?>)</button>
            <button class="tab" onclick="switchTab(event, 'active')">Active Orders (<?= count($activeOrders) ?>)</button>
            <button class="tab" onclick="switchTab(event, 'completed')">Completed Orders (<?= count($completedOrders) ?>)</button>
        </div>

        <!-- All Orders Tab -->
        <div id="all-tab" class="tab-content active">
            <?php if (empty($ordersData)): ?>
                <div class="empty-state">
                    <div class="empty-state-icon">📦</div>
                    <h3>No Orders Yet</h3>
                    <p>You haven't placed any orders yet. Start shopping to see your order history here!</p>
                </div>
            <?php else: ?>
                <?php foreach ($ordersData as $order): ?>
                    <div class="order-card">
                        <div class="order-header">
                            <div>
                                <span class="order-number">Order #<?= str_pad($order['order_id'], 4, '0', STR_PAD_LEFT) ?></span>
                                <?php if ($order['is_customized']): ?>
                                    <span class="customized-badge">CUSTOMIZED</span>
                                <?php endif; ?>
                            </div>
                            <span class="order-badge <?= strtolower(str_replace(' ', '-', $order['order_status'])) ?>">
                                <?= htmlspecialchars($order['order_status']) ?>
                            </span>
                        </div>

                        <div class="order-info">
                            <div class="info-item">
                                <span class="info-label">Order Date</span>
                                <span class="info-value"><?= date('M d, Y', strtotime($order['order_date'])) ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Due Date</span>
                                <span class="info-value"><?= $order['due_date'] && $order['due_date'] != '0000-00-00' ? date('M d, Y', strtotime($order['due_date'])) : 'N/A' ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Payment Method</span>
                                <span class="info-value"><?= $order['payment_method'] ? ucfirst($order['payment_method']) : 'N/A' ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Payment Status</span>
                                <span class="payment-badge <?= strtolower($order['payment_status'] ?? 'unpaid') ?>">
                                    <?= htmlspecialchars($order['payment_status'] ?? 'Unpaid') ?>
                                </span>
                            </div>
                        </div>

                        <?php if (!empty($order['items'])): ?>
                            <div class="items-list">
                                <h4>Order Items</h4>
                                <?php foreach ($order['items'] as $item): ?>
                                    <div class="item-row">
                                        <div class="item-details">
                                            <div class="item-name"><?= htmlspecialchars($item['item_type']) ?></div>
                                            <div class="item-meta">
                                                Qty: <?= $item['quantity'] ?> |
                                                Size: <?= htmlspecialchars($item['measurement']) ?> |
                                                Unit Price: ₱<?= number_format($item['item_price'], 2) ?>
                                            </div>
                                        </div>
                                        <div class="item-price">₱<?= number_format($item['item_subtotal'], 2) ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div class="order-totals">
                            <div class="total-row">
                                <span>Subtotal</span>
                                <span>₱<?= number_format($order['total_amount'], 2) ?></span>
                            </div>
                            <?php if ($order['downpayment'] > 0): ?>
                                <div class="total-row">
                                    <span>Down Payment</span>
                                    <span style="color: #10b981;">-₱<?= number_format($order['downpayment'], 2) ?></span>
                                </div>
                                <div class="total-row">
                                    <span>Remaining Balance</span>
                                    <span style="color: <?= $order['balance'] > 0 ? '#dc2626' : '#10b981' ?>;">
                                        ₱<?= number_format($order['balance'], 2) ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                            <div class="total-row grand-total">
                                <span>Total Amount</span>
                                <span>₱<?= number_format($order['total_amount'], 2) ?></span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Active Orders Tab -->
        <div id="active-tab" class="tab-content">
            <?php if (empty($activeOrders)): ?>
                <div class="empty-state">
                    <div class="empty-state-icon">✅</div>
                    <h3>No Active Orders</h3>
                    <p>You don't have any active orders at the moment.</p>
                </div>
            <?php else: ?>
                <?php foreach ($activeOrders as $order): ?>
                    <div class="order-card">
                        <div class="order-header">
                            <div>
                                <span class="order-number">Order #<?= str_pad($order['order_id'], 4, '0', STR_PAD_LEFT) ?></span>
                                <?php if ($order['is_customized']): ?>
                                    <span class="customized-badge">CUSTOMIZED</span>
                                <?php endif; ?>
                            </div>
                            <span class="order-badge <?= strtolower(str_replace(' ', '-', $order['order_status'])) ?>">
                                <?= htmlspecialchars($order['order_status']) ?>
                            </span>
                        </div>

                        <div class="order-info">
                            <div class="info-item">
                                <span class="info-label">Order Date</span>
                                <span class="info-value"><?= date('M d, Y', strtotime($order['order_date'])) ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Due Date</span>
                                <span class="info-value"><?= $order['due_date'] && $order['due_date'] != '0000-00-00' ? date('M d, Y', strtotime($order['due_date'])) : 'N/A' ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Payment Method</span>
                                <span class="info-value"><?= $order['payment_method'] ? ucfirst($order['payment_method']) : 'N/A' ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Payment Status</span>
                                <span class="payment-badge <?= strtolower($order['payment_status'] ?? 'unpaid') ?>">
                                    <?= htmlspecialchars($order['payment_status'] ?? 'Unpaid') ?>
                                </span>
                            </div>
                        </div>

                        <?php if (!empty($order['items'])): ?>
                            <div class="items-list">
                                <h4>Order Items</h4>
                                <?php foreach ($order['items'] as $item): ?>
                                    <div class="item-row">
                                        <div class="item-details">
                                            <div class="item-name"><?= htmlspecialchars($item['item_type']) ?></div>
                                            <div class="item-meta">
                                                Qty: <?= $item['quantity'] ?> |
                                                Size: <?= htmlspecialchars($item['measurement']) ?> |
                                                Unit Price: ₱<?= number_format($item['item_price'], 2) ?>
                                            </div>
                                        </div>
                                        <div class="item-price">₱<?= number_format($item['item_subtotal'], 2) ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div class="order-totals">
                            <div class="total-row">
                                <span>Subtotal</span>
                                <span>₱<?= number_format($order['total_amount'], 2) ?></span>
                            </div>
                            <?php if ($order['downpayment'] > 0): ?>
                                <div class="total-row">
                                    <span>Down Payment</span>
                                    <span style="color: #10b981;">-₱<?= number_format($order['downpayment'], 2) ?></span>
                                </div>
                                <div class="total-row">
                                    <span>Remaining Balance</span>
                                    <span style="color: <?= $order['balance'] > 0 ? '#dc2626' : '#10b981' ?>;">
                                        ₱<?= number_format($order['balance'], 2) ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                            <div class="total-row grand-total">
                                <span>Total Amount</span>
                                <span>₱<?= number_format($order['total_amount'], 2) ?></span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Completed Orders Tab -->
        <div id="completed-tab" class="tab-content">
            <?php if (empty($completedOrders)): ?>
                <div class="empty-state">
                    <div class="empty-state-icon">🎉</div>
                    <h3>No Completed Orders</h3>
                    <p>Your completed orders will appear here.</p>
                </div>
            <?php else: ?>
                <?php foreach ($completedOrders as $order): ?>
                    <div class="order-card">
                        <div class="order-header">
                            <div>
                                <span class="order-number">Order #<?= str_pad($order['order_id'], 4, '0', STR_PAD_LEFT) ?></span>
                                <?php if ($order['is_customized']): ?>
                                    <span class="customized-badge">CUSTOMIZED</span>
                                <?php endif; ?>
                            </div>
                            <span class="order-badge completed">
                                <?= htmlspecialchars($order['order_status']) ?>
                            </span>
                        </div>

                        <div class="order-info">
                            <div class="info-item">
                                <span class="info-label">Order Date</span>
                                <span class="info-value"><?= date('M d, Y', strtotime($order['order_date'])) ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Completed Date</span>
                                <span class="info-value"><?= $order['payment_date'] ? date('M d, Y', strtotime($order['payment_date'])) : 'N/A' ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Payment Method</span>
                                <span class="info-value"><?= $order['payment_method'] ? ucfirst($order['payment_method']) : 'N/A' ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Payment Status</span>
                                <span class="payment-badge <?= strtolower($order['payment_status'] ?? 'paid') ?>">
                                    <?= htmlspecialchars($order['payment_status'] ?? 'Paid') ?>
                                </span>
                            </div>
                        </div>

                        <?php if (!empty($order['items'])): ?>
                            <div class="items-list">
                                <h4>Order Items</h4>
                                <?php foreach ($order['items'] as $item): ?>
                                    <div class="item-row">
                                        <div class="item-details">
                                            <div class="item-name"><?= htmlspecialchars($item['item_type']) ?></div>
                                            <div class="item-meta">
                                                Qty: <?= $item['quantity'] ?> |
                                                Size: <?= htmlspecialchars($item['measurement']) ?> |
                                                Unit Price: ₱<?= number_format($item['item_price'], 2) ?>
                                            </div>
                                        </div>
                                        <div class="item-price">₱<?= number_format($item['item_subtotal'], 2) ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div class="order-totals">
                            <div class="total-row grand-total">
                                <span>Total Paid</span>
                                <span>₱<?= number_format($order['total_amount'], 2) ?></span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <script>
        function switchTab(event, tabName) {
            // Remove active class from all tabs and contents
            document.querySelectorAll('.tab').forEach(tab => tab.classList.remove('active'));
            document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));

            // Add active class to clicked tab and corresponding content
            event.currentTarget.classList.add('active');
            document.getElementById(tabName + '-tab').classList.add('active');
        }
    </script>
</body>

</html>