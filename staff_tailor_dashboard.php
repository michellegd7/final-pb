<?php
// ============================================
// CORRECTED: staff_tailor_dashboard.php
// Status Update Handler with Proper Tracking
// ============================================

session_start();
include 'database.php';

// Check if user is logged in and is staff
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'staff') {
    header('Location: staff_login.php');
    exit();
}

$staff_id = $_SESSION['staff_id'];
$staff_name = $_SESSION['user'];
$staff_role = $_SESSION['staff_role'];
$success = '';
$error = '';

// ✅ FIXED: Handle status update with proper tracking
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $order_id = intval($_POST['order_id']);
    $new_status = $_POST['status'];

    // Start transaction for atomic updates
    $conn->begin_transaction();

    try {
        // 1. Update main order status
        $stmt = $conn->prepare("UPDATE orders SET status = ?, staff_id = ? WHERE order_id = ?");
        $stmt->bind_param("sii", $new_status, $staff_id, $order_id);
        $stmt->execute();
        $stmt->close();

        // 2. Update all order_item statuses for this order to keep them in sync
        $stmt = $conn->prepare("UPDATE order_item SET status = ? WHERE order_id = ?");
        $stmt->bind_param("si", $new_status, $order_id);
        $stmt->execute();
        $stmt->close();

        // 3. ✅ CRITICAL FIX: Add tracking entries for each order item
        // Get all order_item_ids for this order
        $item_query = "SELECT order_item_id FROM order_item WHERE order_id = ?";
        $stmt = $conn->prepare($item_query);
        $stmt->bind_param("i", $order_id);
        $stmt->execute();
        $result = $stmt->get_result();

        // ✅ FIX: Check if status actually changed before adding tracking
        while ($item = $result->fetch_assoc()) {
            $order_item_id = $item['order_item_id']; // ✅ FIXED: Define the variable properly

            // Check last status for this item
            $last_status_query = $conn->prepare("SELECT stage FROM tracking WHERE order_item_id = ? ORDER BY update_date DESC LIMIT 1");
            $last_status_query->bind_param("i", $order_item_id);
            $last_status_query->execute();
            $last_status_result = $last_status_query->get_result();
            $last_status = $last_status_result->fetch_assoc();
            $last_status_query->close();

            // Only insert tracking if status changed OR if no tracking exists
            if (!$last_status || $last_status['stage'] !== $new_status) {
                $tracking_stmt = $conn->prepare("INSERT INTO tracking (order_item_id, stage, update_date, staff_id) VALUES (?, ?, NOW(), ?)");
                $tracking_stmt->bind_param("isi", $order_item_id, $new_status, $staff_id);
                $tracking_stmt->execute();
                $tracking_stmt->close();
            }
        }
        $stmt->close();

        $conn->commit();
        $success = "Order #$order_id status updated to $new_status! All items and tracking synced.";
    } catch (Exception $e) {
        $conn->rollback();
        $error = "Error updating order status: " . $e->getMessage();
    }
}

// ✅ Handle order completion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['complete_order'])) {
    $order_id = intval($_POST['order_id']);

    $conn->begin_transaction();

    try {
        // Mark main order as completed
        $stmt = $conn->prepare("UPDATE orders SET status = 'Completed', staff_id = ? WHERE order_id = ?");
        $stmt->bind_param("ii", $staff_id, $order_id);
        $stmt->execute();
        $stmt->close();

        // Mark all order items as completed
        $stmt = $conn->prepare("UPDATE order_item SET status = 'Completed' WHERE order_id = ?");
        $stmt->bind_param("i", $order_id);
        $stmt->execute();
        $stmt->close();

        // Add tracking entry for completion
        $item_query = "SELECT order_item_id FROM order_item WHERE order_id = ?";
        $stmt = $conn->prepare($item_query);
        $stmt->bind_param("i", $order_id);
        $stmt->execute();
        $result = $stmt->get_result();

        $completed_status = "Completed";
        while ($item = $result->fetch_assoc()) {
            $order_item_id = $item['order_item_id'];

            // Check if already marked as completed in tracking
            $last_status_query = $conn->prepare("SELECT stage FROM tracking WHERE order_item_id = ? ORDER BY update_date DESC LIMIT 1");
            $last_status_query->bind_param("i", $order_item_id);
            $last_status_query->execute();
            $last_status_result = $last_status_query->get_result();
            $last_status = $last_status_result->fetch_assoc();
            $last_status_query->close();

            // Only insert if not already completed
            if (!$last_status || $last_status['stage'] !== 'Completed') {
                $tracking_stmt = $conn->prepare("INSERT INTO tracking (order_item_id, stage, update_date, staff_id) VALUES (?, ?, NOW(), ?)");
                $tracking_stmt->bind_param("isi", $order_item_id, $completed_status, $staff_id);
                $tracking_stmt->execute();
                $tracking_stmt->close();
            }
        }
        $stmt->close();

        $conn->commit();
        $success = "Order #$order_id marked as completed! All items and tracking completed.";
    } catch (Exception $e) {
        $conn->rollback();
        $error = "Error completing order: " . $e->getMessage();
    }
}

// ✅ FIXED: Get ACTIVE customized orders (exclude Sewing - tailor's final stage)
$available_orders_query = "
    SELECT DISTINCT o.*, 
           CONCAT(c.first_name, ' ', c.last_name) as customer_name, 
           c.contact_number,
           GROUP_CONCAT(DISTINCT CONCAT(oi.item_type, ' (', oi.measurement, ') - Qty: ', oi.quantity, ' - Status: ', oi.status) ORDER BY oi.item_type SEPARATOR ' | ') as order_items
    FROM orders o 
    LEFT JOIN customer c ON o.customer_id = c.customer_id 
    LEFT JOIN order_item oi ON o.order_id = oi.order_id
    WHERE o.status NOT IN ('Completed', 'Cancelled', 'Sewing')
    AND (oi.measurement LIKE '%custom%' OR o.is_customized = 1 OR o.status IN ('Material Preparation', 'Cutting'))
    GROUP BY o.order_id
    ORDER BY o.order_id DESC
    LIMIT 50
";
$available_orders = $conn->query($available_orders_query);

// ✅ FIXED: Get completed customized orders (Sewing status onwards)
$completed_orders_query = "
    SELECT o.*, 
           CONCAT(c.first_name, ' ', c.last_name) as customer_name, 
           c.contact_number,
           GROUP_CONCAT(DISTINCT CONCAT(oi.item_type, ' (', oi.measurement, ') - Qty: ', oi.quantity) ORDER BY oi.item_type SEPARATOR ', ') as order_items
    FROM orders o 
    LEFT JOIN customer c ON o.customer_id = c.customer_id 
    LEFT JOIN order_item oi ON o.order_id = oi.order_id
    WHERE o.status IN ('Sewing', 'Completed')
      AND (oi.measurement LIKE '%custom%' OR o.is_customized = 1)
    GROUP BY o.order_id
    ORDER BY o.order_id DESC
    LIMIT 20
";
$completed_orders = $conn->query($completed_orders_query);

// ✅ FIXED: Count statistics for customized orders only
$available_count_query = "SELECT COUNT(DISTINCT o.order_id) as count 
                          FROM orders o 
                          INNER JOIN order_item oi ON o.order_id = oi.order_id
                          WHERE o.status NOT IN ('Completed', 'Cancelled', 'Sewing')
                          AND (oi.measurement LIKE '%custom%' OR o.is_customized = 1)";
$result = $conn->query($available_count_query);
$available_count = $result->fetch_assoc()['count'];

$completed_count_query = "SELECT COUNT(DISTINCT o.order_id) as count 
                          FROM orders o
                          INNER JOIN order_item oi ON o.order_id = oi.order_id
                          WHERE o.status IN ('Sewing', 'Completed')
                          AND (oi.measurement LIKE '%custom%' OR o.is_customized = 1)";
$result = $conn->query($completed_count_query);
$completed_count = $result->fetch_assoc()['count'];
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tailor Dashbaord</title>
    <link rel="stylesheet" href="staff_tailor_dashboard.css" />
</head>

<body>
    <div class="header">
        <div class="header-left">
            <h1>Tailor Dashboard</h1>
        </div>
        <div class="header-right">
            <div class="user-info">
                <div class="user-name"><?php echo htmlspecialchars($staff_name); ?></div>
                <div class="user-role">Tailor Staff</div>
            </div>
            <a href="staff_logout.php" class="logout-btn">Logout</a>
        </div>
    </div>

    <div class="container">
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <!-- Available Customized Orders -->
        <div class="section">
            <div class="section-header">
                <div class="section-title">
                    Active Customized Orders (<?php echo $available_count; ?>)
                </div>
            </div>
            <div class="section-body">
                <?php if ($available_orders->num_rows > 0): ?>
                    <div class="orders-grid">
                        <?php while ($order = $available_orders->fetch_assoc()): ?>
                            <div class="order-card">
                                <div class="order-header">
                                    <div class="order-id">Order #<?php echo str_pad($order['order_id'], 4, '0', STR_PAD_LEFT); ?></div>
                                    <span class="status-badge status-<?php echo strtolower(str_replace([' ', '/'], ['-', '---'], $order['status'])); ?>">
                                        <?php echo htmlspecialchars($order['status']); ?>
                                    </span>
                                </div>
                                <div class="order-details">
                                    <div class="detail-item">
                                        <span class="detail-label">Customer</span>
                                        <span class="detail-value"><?php echo htmlspecialchars($order['customer_name'] ?: 'N/A'); ?></span>
                                    </div>
                                    <div class="detail-item">
                                        <span class="detail-label">Contact</span>
                                        <span class="detail-value"><?php echo htmlspecialchars($order['contact_number'] ?: 'N/A'); ?></span>
                                    </div>
                                    <div class="detail-item">
                                        <span class="detail-label">Order Date</span>
                                        <span class="detail-value"><?php echo date('M d, Y', strtotime($order['order_date'])); ?></span>
                                    </div>
                                    <div class="detail-item">
                                        <span class="detail-label">Due Date</span>
                                        <?php if ($order['due_date'] && $order['due_date'] != '0000-00-00'): ?>
                                            <span class="detail-value <?php echo (strtotime($order['due_date']) < strtotime('+3 days')) ? 'due-date-warning' : 'due-date-normal'; ?>">
                                                ⏰ <?php echo date('M d, Y', strtotime($order['due_date'])); ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="detail-value">Not set</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="detail-item full-width">
                                        <span class="detail-label">Order Items & Status</span>
                                        <div class="order-items-box">
                                            <span class="detail-value">
                                                <?php
                                                if (!empty($order['order_items'])) {
                                                    echo " " . htmlspecialchars($order['order_items']);
                                                } else {
                                                    echo "No items found";
                                                }
                                                ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <div class="order-actions">
                                    <form method="POST" style="flex: 1;">
                                        <input type="hidden" name="order_id" value="<?php echo $order['order_id']; ?>">
                                        <select name="status" class="status-select" required style="margin-bottom: 10px;">
                                            <option value="">Select Status</option>
                                            <!-- STAFF CAN ONLY UPDATE THESE STATUSES -->
                                            <option value="Material Preparation" <?php echo ($order['status'] == 'Material Preparation') ? 'selected' : ''; ?>>Material Preparation</option>
                                            <option value="Cutting" <?php echo ($order['status'] == 'Cutting') ? 'selected' : ''; ?>>Cutting</option>
                                            <option value="Sewing" <?php echo ($order['status'] == 'Sewing') ? 'selected' : ''; ?>>✅ Sewing (Final Stage)</option>

                                            <!-- READ-ONLY STATUSES (Managed by Admin) - Displayed but disabled -->
                                            <optgroup label="— Admin-Managed Statuses (View Only) —">
                                                <option value="Order Placed" <?php echo ($order['status'] == 'Order Placed') ? 'selected' : ''; ?> disabled>Order Placed (Admin)</option>
                                                <option value="Order Confirmation" <?php echo ($order['status'] == 'Order Confirmation') ? 'selected' : ''; ?> disabled>Order Confirmation (Admin)</option>
                                                <option value="Payment Confirmation" <?php echo ($order['status'] == 'Payment Confirmation') ? 'selected' : ''; ?> disabled>Payment Confirmation (Admin)</option>
                                                <option value="Finishing" <?php echo ($order['status'] == 'Finishing') ? 'selected' : ''; ?> disabled>Finishing (Admin)</option>
                                                <option value="Quality Checking" <?php echo ($order['status'] == 'Quality Checking') ? 'selected' : ''; ?> disabled>Quality Checking (Admin)</option>
                                                <option value="Final Pressing/Packaging" <?php echo ($order['status'] == 'Final Pressing/Packaging') ? 'selected' : ''; ?> disabled>Final Pressing/Packaging (Admin)</option>
                                                <option value="Ready for Pickup" <?php echo ($order['status'] == 'Ready for Pickup') ? 'selected' : ''; ?> disabled>Ready for Pickup (Admin)</option>
                                                <option value="Final Payment" <?php echo ($order['status'] == 'Final Payment') ? 'selected' : ''; ?> disabled>Final Payment (Admin)</option>
                                                <option value="Pickup by the Customer" <?php echo ($order['status'] == 'Pickup by the Customer') ? 'selected' : ''; ?> disabled>Pickup by Customer (Admin)</option>
                                                <option value="Completed" <?php echo ($order['status'] == 'Completed') ? 'selected' : ''; ?> disabled>Completed (Admin)</option>
                                            </optgroup>
                                        </select>
                                        <button type="submit" name="update_status" class="btn btn-primary" style="width: 100%;">
                                            💾 Update Status & Sync Tracking
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <div class="empty-state-text">No active customized orders</div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Completed Customized Orders (Sewing onwards) -->
        <div class="section">
            <div class="section-header">
                <div class="section-title">
                    Completed Tailor Work (<?php echo $completed_count; ?>)
                </div>
            </div>
            <div class="section-body">
                <?php if ($completed_orders->num_rows > 0): ?>
                    <div class="orders-grid">
                        <?php while ($order = $completed_orders->fetch_assoc()): ?>
                            <div class="order-card">
                                <div class="order-header">
                                    <div class="order-id">Order #<?php echo str_pad($order['order_id'], 4, '0', STR_PAD_LEFT); ?></div>
                                    <span class="status-badge status-<?php echo strtolower(str_replace([' ', '/'], ['-', '---'], $order['status'])); ?>">
                                        <?php
                                        if ($order['status'] == 'Sewing') {
                                            echo '✅ Tailor Work Done';
                                        } else {
                                            echo '✓ ' . htmlspecialchars($order['status']);
                                        }
                                        ?>
                                    </span>
                                </div>
                                <div class="order-details">
                                    <div class="detail-item">
                                        <span class="detail-label">Customer</span>
                                        <span class="detail-value"><?php echo htmlspecialchars($order['customer_name'] ?: 'N/A'); ?></span>
                                    </div>
                                    <div class="detail-item">
                                        <span class="detail-label">Contact</span>
                                        <span class="detail-value"><?php echo htmlspecialchars($order['contact_number'] ?: 'N/A'); ?></span>
                                    </div>
                                    <div class="detail-item">
                                        <span class="detail-label">Order Date</span>
                                        <span class="detail-value"><?php echo date('M d, Y', strtotime($order['order_date'])); ?></span>
                                    </div>
                                    <div class="detail-item">
                                        <span class="detail-label">Current Status</span>
                                        <span class="detail-value"><?php echo htmlspecialchars($order['status']); ?></span>
                                    </div>
                                    <div class="detail-item full-width">
                                        <span class="detail-label">Order Items & Measurements</span>
                                        <div class="order-items-box">
                                            <span class="detail-value">
                                                <?php
                                                if (!empty($order['order_items'])) {
                                                    echo "" . htmlspecialchars($order['order_items']);
                                                } else {
                                                    echo "No items found";
                                                }
                                                ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <div class="empty-state-text">No completed tailor work yet</div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>

</html>