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

  // Calculate balance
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

// Function to get tracking stages based on customization
function getTrackingStages($isCustomized)
{
  if ($isCustomized == 1) {
    return [
      'Order Placed',
      'Order Confirmation',
      'Go to Shop',
      'Measurement',
      'Payment Confirmation',
      'Material Preparation',
      'Cutting',
      'Sewing',
      'Finishing',
      'Quality Checking',
      'Final Pressing / Packaging',
      'Ready for Pickup',
      'Final Payment',
      'Pickup by the Customer',
      'Completed'
    ];
  } else {
    return [
      'Order Placed',
      'Order Confirmation',
      'Payment Confirmation',
      'Finishing',
      'Quality Checking',
      'Final Pressing / Packaging',
      'Ready for Pickup',
      'Final Payment',
      'Pickup by the Customer',
      'Completed'
    ];
  }
}

// Function to get current stage index based on customization
function getCurrentStageIndex($status, $isCustomized)
{
  $normalizedStatus = trim($status);

  if ($isCustomized == 1) {
    $statusMap = [
      'Order Placed' => 0,
      'Order Confirmation' => 1,
      'Go to Shop' => 2,
      'Measurement' => 3,
      'Payment Confirmation' => 4,
      'Material Preparation' => 5,
      'Cutting' => 6,
      'Sewing' => 7,
      'Finishing' => 8,
      'Quality Checking' => 9,
      'Final Pressing / Packaging' => 10,
      'Ready for Pickup' => 11,
      'Final Payment' => 12,
      'Pickup by the Customer' => 13,
      'Completed' => 14
    ];
  } else {
    $statusMap = [
      'Order Placed' => 0,
      'Order Confirmation' => 1,
      'Payment Confirmation' => 2,
      'Finishing' => 3,
      'Quality Checking' => 4,
      'Final Pressing / Packaging' => 5,
      'Ready for Pickup' => 6,
      'Final Payment' => 7,
      'Pickup by the Customer' => 8,
      'Completed' => 9
    ];
  }

  return $statusMap[$normalizedStatus] ?? 0;
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <title>Customer Profile</title>
  <link rel="stylesheet" href="profile.css" />
</head>

<body>
  <div class="profile-container">
    <div class="back-btn-container">
      <a href="customer-dashboard.php" class="dashboard-btn">
        <span>←</span>
        <span>Back to Menu</span>
      </a>

      <!-- Purchase History Button -->
      <a href="purchase-history.php" class="dashboard-btn" style="margin-left: 10px; background: #10b981; border-color: #10b981;">
        <span>Purchase History</span>
      </a>
    </div>

    <?php if (isset($_GET['order']) && $_GET['order'] === 'success'): ?>
      <div class="success-message">
        <span>Order placed successfully! Your order is now being processed.</span>
      </div>
    <?php endif; ?>

    <?php if (!$hasCustomizedColumn): ?>
      <div class="warning-message" style="background-color: #fff3cd; color: #856404; padding: 15px; border-radius: 8px; margin-bottom: 20px; border: 1px solid #ffeaa7;">
        <strong>⚠️ Database Update Required:</strong> To enable customized order tracking, please run this SQL command in phpMyAdmin:<br>
        <code style="display: block; margin-top: 10px; padding: 10px; background: #fff; border-radius: 4px;">
          ALTER TABLE orders ADD COLUMN is_customized TINYINT(1) DEFAULT 0;
        </code>
      </div>
    <?php endif; ?>

    <h2>Welcome, <?= htmlspecialchars($user) ?>!</h2>

    <div class="section profile-info">
      <h3>Your Profile</h3>
      <p><strong>Customer ID:</strong> #<?= str_pad($profile['customer_id'], 3, '0', STR_PAD_LEFT) ?></p>
      <p><strong>Full Name:</strong> <?= htmlspecialchars($profile['first_name'] . ' ' . $profile['last_name']) ?></p>
      <p><strong>Contact:</strong> <?= htmlspecialchars($profile['contact_number']) ?></p>
      <p><strong>Address:</strong> <?= htmlspecialchars($profile['address']) ?></p>
    </div>

    <!-- Active Order Tracking Section -->
    <?php if (!empty($activeOrders)): ?>
      <div class="section">
        <h3> Active Order Tracking (<?= count($activeOrders) ?>)</h3>

        <?php foreach ($activeOrders as $order):
          $trackingStages = getTrackingStages($order['is_customized']);
          $currentStageIndex = getCurrentStageIndex($order['order_status'], $order['is_customized']);
        ?>
          <div class="tracking-box">
            <div class="tracking-header">
              <h4>Order #<?= str_pad($order['order_id'], 4, '0', STR_PAD_LEFT) ?></h4>
              <div class="tracking-order-id">
                <?= count($order['items']) ?> Item<?= count($order['items']) != 1 ? 's' : '' ?>
                <?php if ($hasCustomizedColumn): ?>
                  <span class="order-type-badge <?= $order['is_customized'] ? 'customized' : 'standard' ?>">
                    <?= $order['is_customized'] ? 'Customized' : 'Standard' ?>
                  </span>
                <?php endif; ?>
              </div>
            </div>

            <?php if (!empty($order['items'])): ?>
              <div class="order-items-list">
                <h5>Order Items:</h5>
                <?php foreach ($order['items'] as $item): ?>
                  <div class="item-detail">
                    <div><strong><?= htmlspecialchars($item['item_type']) ?></strong></div>
                    <div>Size: <?= htmlspecialchars($item['measurement']) ?></div>
                    <div>Quantity: <?= htmlspecialchars($item['quantity']) ?></div>
                    <div>₱<?= number_format($item['item_subtotal'], 2) ?></div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>

            <div class="tracking-timeline">
              <?php
              foreach ($trackingStages as $stageIndex => $stageName):
                $stepClass = 'pending';
                $icon = $stageIndex + 1;
                $statusText = 'Pending';

                if ($stageIndex < $currentStageIndex) {
                  $stepClass = 'completed';
                  $icon = '✓';
                  $statusText = 'Completed';
                } elseif ($stageIndex == $currentStageIndex) {
                  $stepClass = 'current';
                  $icon = $stageIndex + 1;
                  $statusText = 'In Progress';
                }
              ?>
                <div class="tracking-step <?= $stepClass ?>">
                  <div class="tracking-icon"><?= $icon ?></div>
                  <div class="tracking-content">
                    <h5><?= htmlspecialchars($stageName) ?></h5>
                    <p>
                      <?php
                      switch ($stageName) {
                        case 'Order Placed':
                          echo 'Your order has been successfully placed';
                          break;
                        case 'Order Confirmation':
                          echo 'Order has been confirmed and accepted';
                          break;
                        case 'Go to Shop':
                          echo 'Time to visit the shop for measurements and fittings';
                          break;
                        case 'Measurement':
                          echo 'Taking precise measurements for custom fit';
                          break;
                        case 'Payment Confirmation':
                          echo 'Downpayment received and verified';
                          break;
                        case 'Material Preparation':
                          echo 'Gathering and preparing fabrics and materials';
                          break;
                        case 'Cutting':
                          echo 'Cutting fabric according to measurements';
                          break;
                        case 'Sewing':
                          echo 'Assembling and stitching the uniform';
                          break;
                        case 'Finishing':
                          echo 'Adding final details and touches';
                          break;
                        case 'Quality Checking':
                          echo 'Thorough inspection for defects and fit';
                          break;
                        case 'Final Pressing / Packaging':
                          echo 'Final pressing and packaging your order';
                          break;
                        case 'Ready for Pickup':
                          echo 'Order is ready for collection';
                          break;
                        case 'Final Payment':
                          echo 'Processing final payment';
                          break;
                        case 'Pickup by the Customer':
                          echo 'Order is being picked up';
                          break;
                        case 'Completed':
                          echo 'Order successfully completed and picked up';
                          break;
                      }
                      ?>
                    </p>
                    <div class="tracking-status"><?= $statusText ?></div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>

            <div class="tracking-summary">
              <div>
                <strong>Order Date</strong>
                <span><?= date('M j, Y', strtotime($order['order_date'])) ?></span>
              </div>

              <?php if ($hasCustomizedColumn): ?>
                <div>
                  <strong>Order Type</strong>
                  <span class="order-type-badge <?= $order['is_customized'] ? 'customized' : 'standard' ?>">
                    <?= $order['is_customized'] ? 'Customized' : 'Standard' ?>
                  </span>
                </div>
              <?php endif; ?>

              <div>
                <strong>Current Status</strong>
                <span class="status-badge status-<?= strtolower(str_replace(' ', '-', $order['order_status'])) ?>">
                  <?= htmlspecialchars($order['order_status']) ?>
                </span>
              </div>

              <div>
                <strong>Payment Status</strong>
                <span class="payment-status-badge payment-<?= strtolower($order['payment_status'] ?? 'unpaid') ?>">
                  <?= htmlspecialchars($order['payment_status'] ?? 'Unpaid') ?>
                </span>
              </div>

              <div>
                <strong>Payment Method</strong>
                <span><?= htmlspecialchars(ucfirst($order['payment_method'] ?? 'Not specified')) ?></span>
              </div>

              <div>
                <strong>Total Amount</strong>
                <span>₱<?= number_format($order['total_amount'], 2) ?></span>
              </div>

              <?php if ($order['downpayment'] > 0): ?>
                <div>
                  <strong>Downpayment</strong>
                  <span style="color: #2e7d32;">₱<?= number_format($order['downpayment'], 2) ?></span>
                </div>
                <div>
                  <strong>Balance</strong>
                  <span style="color: <?= $order['balance'] > 0 ? '#c05621' : '#2e7d32' ?>;">
                    ₱<?= number_format($order['balance'], 2) ?></span>
                </div>
              <?php endif; ?>

              <?php if (isset($order['due_date']) && $order['due_date'] && $order['due_date'] != '0000-00-00'): ?>
                <div>
                  <strong>Due Date</strong>
                  <span><?= date('F j, Y', strtotime($order['due_date'])) ?></span>
                </div>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="section">
        <h3>Active Order Tracking</h3>
        <div class="no-orders" style="text-align: center; padding: 30px; color: #718096;">
          <p style="font-size: 18px; margin-bottom: 10px;">📦 No active orders at the moment</p>
          <p style="font-size: 14px;">All your orders have been completed or you haven't placed any orders yet.</p>
        </div>
      </div>
    <?php endif; ?>

  </div>
</body>

</html>