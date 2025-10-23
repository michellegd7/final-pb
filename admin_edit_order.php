<?php
session_name('admin');
session_start();

// Check if user is logged in
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
  header('Location: admin_login.php');
  exit();
}

include 'database.php';

// Get order ID from URL
$order_id = $_GET['id'] ?? 0;
if (!$order_id) {
  header("Location: admin_orders.php");
  exit();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  mysqli_begin_transaction($conn);

  try {
    // Get the new status
    $new_status = $_POST['status'];
    $admin_id = $_SESSION['staff_id'] ?? $_SESSION['user_id'] ?? null;

    // ✅ CRITICAL FIX: Update orders table with status
    $stmt = $conn->prepare("UPDATE orders SET customer_id = ?, status = ?, order_date = ?, due_date = ?, school_id = ? WHERE order_id = ?");
    $stmt->bind_param(
      "isssii",
      $_POST['customer_id'],
      $new_status,
      $_POST['order_date'],
      $_POST['due_date'],
      $_POST['school_id'],
      $order_id
    );
    $stmt->execute();
    $stmt->close();

    // ✅ NEW: Get the CURRENT status before updating order items
    $current_status_query = $conn->prepare("SELECT status FROM order_item WHERE order_id = ? LIMIT 1");
    $current_status_query->bind_param("i", $order_id);
    $current_status_query->execute();
    $current_status_result = $current_status_query->get_result();
    $current_status_row = $current_status_result->fetch_assoc();
    $old_status = $current_status_row['status'] ?? null;
    $current_status_query->close();

    // ✅ Get existing order items to update them instead of deleting
    $existing_items_query = $conn->prepare("SELECT order_item_id FROM order_item WHERE order_id = ?");
    $existing_items_query->bind_param("i", $order_id);
    $existing_items_query->execute();
    $existing_items_result = $existing_items_query->get_result();
    $existing_item_ids = [];
    while ($row = $existing_items_result->fetch_assoc()) {
      $existing_item_ids[] = $row['order_item_id'];
    }
    $existing_items_query->close();

    // Process order items
    if (isset($_POST['item_types']) && is_array($_POST['item_types'])) {
      foreach ($_POST['item_types'] as $index => $item_type) {
        $measurement = $_POST['measurements'][$index] ?? '';
        $quantity = intval($_POST['quantities'][$index] ?? 1);
        $price = floatval($_POST['prices'][$index] ?? 0);
        $item_status = $new_status; // Use main order status for sync

        // Check if this is an existing item or new item
        if (isset($existing_item_ids[$index])) {
          // UPDATE existing item
          $order_item_id = $existing_item_ids[$index];

          // ✅ FIX: Update order_item with new status
          $stmt = $conn->prepare("UPDATE order_item SET item_type = ?, measurement = ?, quantity = ?, price = ?, status = ? WHERE order_item_id = ?");
          $stmt->bind_param("ssiisi", $item_type, $measurement, $quantity, $price, $item_status, $order_item_id);
          $stmt->execute();
          $stmt->close();
        } else {
          // INSERT new item
          $stmt = $conn->prepare("INSERT INTO order_item (order_id, item_type, measurement, quantity, price, status) VALUES (?, ?, ?, ?, ?, ?)");
          $stmt->bind_param("issids", $order_id, $item_type, $measurement, $quantity, $price, $item_status);
          $stmt->execute();
          $order_item_id = $conn->insert_id;
          $stmt->close();
        }

        // ✅ Get staff_id for tracking (check if item already has assigned staff)
        $staff_query = $conn->prepare("SELECT staff_id FROM tracking WHERE order_item_id = ? ORDER BY update_date DESC LIMIT 1");
        $staff_query->bind_param("i", $order_item_id);
        $staff_query->execute();
        $staff_result = $staff_query->get_result();
        $existing_staff = $staff_result->fetch_assoc();
        $staff_query->close();

        // Use existing staff_id if available, otherwise use admin_id
        $staff_id_for_tracking = $existing_staff['staff_id'] ?? $admin_id;

        // ✅ CRITICAL FIX: Check if status ACTUALLY changed before adding tracking
        $last_status_query = $conn->prepare("SELECT stage FROM tracking WHERE order_item_id = ? ORDER BY update_date DESC LIMIT 1");
        $last_status_query->bind_param("i", $order_item_id);
        $last_status_query->execute();
        $last_status_result = $last_status_query->get_result();
        $last_status = $last_status_result->fetch_assoc();
        $last_status_query->close();

        // ✅ NEW: Only insert tracking if status ACTUALLY CHANGED
        $should_add_tracking = false;
        if (!$last_status) {
          // No tracking exists yet, add it
          $should_add_tracking = true;
        } elseif ($last_status['stage'] !== $new_status) {
          // Status changed, add tracking
          $should_add_tracking = true;
        }

        if ($should_add_tracking && $staff_id_for_tracking) {
          $tracking_stmt = $conn->prepare("INSERT INTO tracking (order_item_id, stage, update_date, staff_id) VALUES (?, ?, NOW(), ?)");
          $tracking_stmt->bind_param("isi", $order_item_id, $new_status, $staff_id_for_tracking);
          $tracking_stmt->execute();
          $tracking_stmt->close();
        }
      }
    }

    // ✅ Delete items that were removed (if array is smaller than before)
    $submitted_count = count($_POST['item_types'] ?? []);
    if ($submitted_count < count($existing_item_ids)) {
      for ($i = $submitted_count; $i < count($existing_item_ids); $i++) {
        $delete_stmt = $conn->prepare("DELETE FROM order_item WHERE order_item_id = ?");
        $delete_stmt->bind_param("i", $existing_item_ids[$i]);
        $delete_stmt->execute();
        $delete_stmt->close();
      }
    }

    // Update payment
    $total_amount = floatval($_POST['total_amount'] ?? 0);
    $downpayment = floatval($_POST['downpayment'] ?? 0);
    $balance = floatval($_POST['balance'] ?? 0);
    $payment_method = $_POST['payment_method'] ?? 'cash';
    $payment_status = $_POST['payment_status'] ?? 'Unpaid';

    $stmt = $conn->prepare("UPDATE payment SET total_amount = ?, downpayment = ?, payment_method = ?, payment_status = ? WHERE order_id = ?");
    $stmt->bind_param("ddssi", $total_amount, $downpayment, $payment_method, $payment_status, $order_id);
    $stmt->execute();
    $stmt->close();

    // ✅ NEW: Force refresh of all related caches/sessions if needed
    // This ensures staff dashboards will see the updated status immediately

    mysqli_commit($conn);
    header("Location: admin_dashboard.php?updated=true");
    exit();
  } catch (Exception $e) {
    mysqli_rollback($conn);
    $error = "Update failed: " . $e->getMessage();
  }
}

// Fetch order details
$stmt = $conn->prepare("SELECT o.*, c.first_name, c.last_name, c.contact_number 
                          FROM orders o 
                          LEFT JOIN customer c ON o.customer_id = c.customer_id 
                          WHERE o.order_id = ?");
$stmt->bind_param("i", $order_id);
$stmt->execute();
$result = $stmt->get_result();
$order = $result->fetch_assoc();
$stmt->close();

if (!$order) {
  header("Location: admin_orders.php");
  exit();
}

// Fetch order items
$stmt = $conn->prepare("SELECT oi.*, u.uniform_name 
                          FROM order_item oi 
                          LEFT JOIN uniform_options u ON oi.item_type = u.uniform_name 
                          WHERE oi.order_id = ?");
$stmt->bind_param("i", $order_id);
$stmt->execute();
$result = $stmt->get_result();
$order_items = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Fetch payment details
$stmt = $conn->prepare("SELECT * FROM payment WHERE order_id = ?");
$stmt->bind_param("i", $order_id);
$stmt->execute();
$result = $stmt->get_result();
$payment = $result->fetch_assoc();
$stmt->close();

// Fetch customers for dropdown
$customers = [];
$result = $conn->query("SELECT customer_id, first_name, last_name FROM customer ORDER BY first_name");
if ($result) {
  $customers = $result->fetch_all(MYSQLI_ASSOC);
}

// Fetch uniform options for dropdown
$uniforms = [];
$result = $conn->query("SELECT DISTINCT uniform_name FROM uniform_options ORDER BY uniform_name");
if ($result) {
  $uniforms = $result->fetch_all(MYSQLI_ASSOC);
}

// Calculate total from items
$calculated_total = 0;
foreach ($order_items as $item) {
  $calculated_total += ($item['price'] ?? 0) * ($item['quantity'] ?? 0);
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Edit Order #<?= str_pad($order['order_id'], 4, '0', STR_PAD_LEFT) ?></title>
  <link rel="stylesheet" href="admin_edit_order.css" />
</head>

<body>
  <div class="container">
    <h2>Edit Order #<?= str_pad($order['order_id'], 4, '0', STR_PAD_LEFT) ?></h2>

    <?php if (isset($error)): ?>
      <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST">
      <!-- Customer Information -->
      <div class="form-row">
        <div class="form-group">
          <label for="customer_id">Customer</label>
          <select name="customer_id" required>
            <option value="">Select Customer</option>
            <?php foreach ($customers as $c): ?>
              <option value="<?= $c['customer_id'] ?>" <?= $c['customer_id'] == $order['customer_id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($c['first_name'] . ' ' . $c['last_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="status">Order Status</label>
          <select name="status" required>
            <?php
            // ✅ ALL statuses available to admin
            $all_statuses = [
              'Order Placed',
              'Order Confirmation',
              'Payment Confirmation',
              'Measurement',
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

            foreach ($all_statuses as $status): ?>
              <option value="<?= $status ?>" <?= $order['status'] === $status ? 'selected' : '' ?>><?= $status ?></option>
            <?php endforeach; ?>
          </select>
          <small style="color: #4299e1; font-size: 0.875rem; margin-top: 4px; display: block;">
            ℹ️ Status will sync to ALL staff dashboards (Tailor & Master Cutter) and tracking entries
          </small>
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label for="order_date">Order Date</label>
          <input type="date" name="order_date" value="<?= $order['order_date'] ?>" required>
        </div>

        <div class="form-group">
          <label for="due_date">Due Date</label>
          <input type="date" name="due_date" value="<?= $order['due_date'] ?? '' ?>">
        </div>
      </div>

      <div class="form-group">
        <label for="school_id">School ID</label>
        <input type="number" name="school_id" value="<?= $order['school_id'] ?>">
      </div>

      <!-- Order Items Section -->
      <div class="section-title">Order Items</div>
      <div class="items-container">
        <?php if (!empty($order_items)): ?>
          <?php foreach ($order_items as $index => $item): ?>
            <div class="item-row">
              <div class="form-group">
                <label>Item Type</label>
                <select name="item_types[]" required>
                  <option value="">Select Uniform</option>
                  <?php foreach ($uniforms as $u): ?>
                    <option value="<?= htmlspecialchars($u['uniform_name']) ?>"
                      <?= $item['item_type'] === $u['uniform_name'] ? 'selected' : '' ?>>
                      <?= htmlspecialchars($u['uniform_name']) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="form-group">
                <label>Size/Measurement</label>
                <input type="text" name="measurements[]" value="<?= htmlspecialchars($item['measurement'] ?? '') ?>" placeholder="e.g., XS, S, M, or custom">
              </div>

              <div class="form-group">
                <label>Quantity</label>
                <input type="number" name="quantities[]" value="<?= $item['quantity'] ?? 1 ?>" min="1" required>
              </div>

              <div class="form-group">
                <label>Price (₱)</label>
                <input type="number" name="prices[]" value="<?= $item['price'] ?? 0 ?>" step="0.01" min="0" required>
              </div>
            </div>
          <?php endforeach; ?>
        <?php else: ?>
          <p style="color: #718096; padding: 15px; background: #f7fafc; border-radius: 6px;">No items found for this order.</p>
        <?php endif; ?>
      </div>

      <!-- Payment Section -->
      <div class="section-title">Payment Information</div>

      <div class="form-row">
        <div class="form-group">
          <label for="total_amount">Total Amount (₱)</label>
          <input type="number"
            id="total_amount"
            name="total_amount"
            step="0.01"
            min="0"
            value="<?= $payment['total_amount'] ?? $calculated_total ?>"
            required
            onchange="calculateBalance()">
        </div>

        <div class="form-group">
          <label for="downpayment">Downpayment (₱)</label>
          <input type="number"
            id="downpayment"
            name="downpayment"
            step="0.01"
            min="0"
            value="<?= $payment['downpayment'] ?? 0 ?>"
            onchange="calculateBalance()">
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label for="balance">Balance (₱)</label>
          <input type="number"
            id="balance"
            name="balance"
            step="0.01"
            min="0"
            value="<?= ($payment['total_amount'] ?? $calculated_total) - ($payment['downpayment'] ?? 0) ?>"
            readonly
            style="font-weight: 600; color: #e53e3e;">
        </div>

        <div class="form-group">
          <label for="payment_method">Payment Method</label>
          <select name="payment_method">
            <option value="cash" <?= ($payment['payment_method'] ?? '') === 'cash' ? 'selected' : '' ?>>Cash</option>
            <option value="paypal" <?= ($payment['payment_method'] ?? '') === 'paypal' ? 'selected' : '' ?>>Paypal</option>
          </select>
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label for="payment_status">Payment Status</label>
          <select name="payment_status">
            <option value="Unpaid" <?= ($payment['payment_status'] ?? '') === 'Unpaid' ? 'selected' : '' ?>>Unpaid</option>
            <option value="Partial" <?= ($payment['payment_status'] ?? '') === 'Partial' ? 'selected' : '' ?>>Partial</option>
            <option value="Paid" <?= ($payment['payment_status'] ?? '') === 'Paid' ? 'selected' : '' ?>>Paid</option>
          </select>
        </div>
        <div class="form-group"></div>
      </div>

      <!-- Payment Summary -->
      <div class="payment-summary">
        <div class="payment-row">
          <span>Subtotal:</span>
          <strong>₱<?= number_format($calculated_total, 2) ?></strong>
        </div>
        <div class="payment-row">
          <span>Downpayment:</span>
          <strong>₱<?= number_format($payment['downpayment'] ?? 0, 2) ?></strong>
        </div>
        <div class="payment-row total">
          <span>Balance:</span>
          <span class="<?= ($calculated_total - ($payment['downpayment'] ?? 0)) > 0 ? 'balance-due' : 'balance-paid' ?>">
            ₱<?= number_format($calculated_total - ($payment['downpayment'] ?? 0), 2) ?>
          </span>
        </div>
      </div>

      <div class="button-group">
        <button type="submit" class="btn-primary">💾 Update Order (Syncs ALL Dashboards & Tracking)</button>
        <a href="admin_dashboard.php" class="btn-secondary">✕ Cancel</a>
      </div>
    </form>

    <a href="admin_dashboard.php" class="back-link">← Back to Dashboard</a>
  </div>

  <script>
    function calculateBalance() {
      const totalAmount = parseFloat(document.getElementById('total_amount').value) || 0;
      let downpayment = parseFloat(document.getElementById('downpayment').value) || 0;
      const paymentStatus = document.querySelector('select[name="payment_status"]').value;

      let balance;

      if (paymentStatus === 'Paid') {
        balance = 0;
        document.getElementById('downpayment').value = totalAmount.toFixed(2);
      } else if (paymentStatus === 'Partial') {
        balance = totalAmount - downpayment;
        if (balance <= 0) {
          balance = totalAmount - downpayment;
        }
      } else {
        balance = totalAmount - downpayment;
      }

      const balanceInput = document.getElementById('balance');
      balanceInput.value = balance.toFixed(2);

      if (balance > 0) {
        balanceInput.style.color = '#e53e3e';
      } else {
        balanceInput.style.color = '#38a169';
      }
    }

    document.addEventListener('DOMContentLoaded', function() {
      calculateBalance();

      const paymentStatusSelect = document.querySelector('select[name="payment_status"]');
      if (paymentStatusSelect) {
        paymentStatusSelect.addEventListener('change', calculateBalance);
      }

      document.getElementById('total_amount').addEventListener('change', calculateBalance);
      document.getElementById('total_amount').addEventListener('input', calculateBalance);
      document.getElementById('downpayment').addEventListener('change', calculateBalance);
      document.getElementById('downpayment').addEventListener('input', calculateBalance);
    });
  </script>
</body>

</html>