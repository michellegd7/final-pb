<?php
session_name('admin');
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: admin_login.php');
    exit();
}

$admin_name = $_SESSION['user'] ?? 'Admin';
$admin_initial = strtoupper(substr($admin_name, 0, 1));

include 'database.php';

$tracking_data = [];
$error_message = "";
$success_message = "";
$search_performed = false;
$order_info = null;

// Check if is_customized column exists
$columnsCheck = mysqli_query($conn, "SHOW COLUMNS FROM orders LIKE 'is_customized'");
$hasCustomizedColumn = mysqli_num_rows($columnsCheck) > 0;

// Handle tracking search for specific order
if (isset($_GET['order_id']) && !empty($_GET['order_id'])) {
    $search_performed = true;
    $order_id = intval($_GET['order_id']);

    // Get order info with customization status
    if ($hasCustomizedColumn) {
        $order_sql = "SELECT o.*, CONCAT(c.first_name, ' ', c.last_name) as customer_name, c.contact_number
                      FROM orders o
                      JOIN customer c ON o.customer_id = c.customer_id
                      WHERE o.order_id = ?";
    } else {
        $order_sql = "SELECT o.*, CONCAT(c.first_name, ' ', c.last_name) as customer_name, c.contact_number,
                      0 as is_customized
                      FROM orders o
                      JOIN customer c ON o.customer_id = c.customer_id
                      WHERE o.order_id = ?";
    }

    $stmt = $conn->prepare($order_sql);
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $order_info = $result->fetch_assoc();
    $stmt->close();

    if ($order_info) {
        // Get tracking data
        $sql = "SELECT 
                    t.tracking_id,
                    t.stage,
                    t.update_date,
                    t.staff_id,
                    oi.order_item_id,
                    oi.item_type,
                    oi.quantity,
                    oi.measurement,
                    s.full_name as staff_name
                FROM tracking t
                JOIN order_item oi ON t.order_item_id = oi.order_item_id
                LEFT JOIN staff s ON t.staff_id = s.staff_id
                WHERE oi.order_id = ?
                ORDER BY t.update_date DESC";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $order_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $tracking_data[] = $row;
            }
        }
        $stmt->close();
    } else {
        $error_message = "Order ID: $order_id not found";
    }
}

// Handle manual tracking update by Admin
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_tracking'])) {
    $order_id = intval($_POST['order_id']);
    $stage = trim($_POST['stage']);
    $staff_id = intval($_SESSION['user_id'] ?? 0);

    // Start transaction
    $conn->begin_transaction();

    try {
        // 1. Update main order status
        $update_order = "UPDATE orders SET status = ? WHERE order_id = ?";
        $update_stmt = $conn->prepare($update_order);
        $update_stmt->bind_param("si", $stage, $order_id);
        $update_stmt->execute();
        $update_stmt->close();

        // 2. Update all order_item statuses to keep them in sync
        $update_items = "UPDATE order_item SET status = ? WHERE order_id = ?";
        $update_items_stmt = $conn->prepare($update_items);
        $update_items_stmt->bind_param("si", $stage, $order_id);
        $update_items_stmt->execute();
        $update_items_stmt->close();

        // 3. Insert tracking entries for all order items
        $items_sql = "SELECT order_item_id FROM order_item WHERE order_id = ?";
        $stmt = $conn->prepare($items_sql);
        $stmt->bind_param("i", $order_id);
        $stmt->execute();
        $items_result = $stmt->get_result();

        if ($items_result && $items_result->num_rows > 0) {
            while ($item = $items_result->fetch_assoc()) {
                $insert_tracking = "INSERT INTO tracking (order_item_id, stage, update_date, staff_id) 
                                   VALUES (?, ?, NOW(), ?)";
                $insert_stmt = $conn->prepare($insert_tracking);
                $insert_stmt->bind_param("isi", $item['order_item_id'], $stage, $staff_id);
                $insert_stmt->execute();
                $insert_stmt->close();
            }
        }
        $stmt->close();

        // Commit transaction
        $conn->commit();

        $success_message = "Order status and tracking updated successfully to: " . htmlspecialchars($stage);

        // Redirect to prevent form resubmission
        header("Location: ?order_id=$order_id&success=1");
        exit();
    } catch (Exception $e) {
        $conn->rollback();
        $error_message = "Error updating tracking: " . $e->getMessage();
    }
}

// Show success message
if (isset($_GET['success'])) {
    if ($_GET['success'] == 1) {
        $success_message = "Order status and tracking updated successfully!";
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

// Function to get current stage index
function getCurrentStageIndex($status, $isCustomized)
{
    $stages = getTrackingStages($isCustomized);
    $index = array_search($status, $stages);
    return $index !== false ? $index : 0;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Tracking - Pink Blush</title>
    <link rel="stylesheet" href="admin_dashboard.css" />
    <link rel="stylesheet" href="tracking.css" />
    <style>
        .tracking-timeline-admin {
            margin: 30px 0;
        }

        .tracking-step-admin {
            display: flex;
            margin-bottom: 20px;
            position: relative;
        }

        .tracking-step-admin:not(:last-child)::before {
            content: '';
            position: absolute;
            left: 20px;
            top: 45px;
            width: 2px;
            height: calc(100% - 20px);
            background: #e2e8f0;
        }

        .tracking-step-admin.completed::before {
            background: #48bb78;
        }

        .tracking-step-admin.current::before {
            background: #4299e1;
        }

        .tracking-icon-admin {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
            z-index: 1;
        }

        .tracking-step-admin.pending .tracking-icon-admin {
            background: #f7fafc;
            border: 2px solid #e2e8f0;
            color: #a0aec0;
        }

        .tracking-step-admin.current .tracking-icon-admin {
            background: #4299e1;
            color: white;
            border: 2px solid #4299e1;
        }

        .tracking-step-admin.completed .tracking-icon-admin {
            background: #48bb78;
            color: white;
            border: 2px solid #48bb78;
        }

        .tracking-content-admin {
            flex: 1;
            padding: 5px 0;
        }

        .tracking-content-admin h5 {
            margin: 0 0 5px 0;
            font-size: 16px;
            color: #2d3748;
        }

        .tracking-content-admin p {
            margin: 0;
            font-size: 14px;
            color: #718096;
        }

        .tracking-status-admin {
            display: inline-block;
            padding: 2px 10px;
            border-radius: 12px;
            font-size: 12px;
            margin-top: 5px;
        }

        .tracking-step-admin.pending .tracking-status-admin {
            background: #f7fafc;
            color: #718096;
        }

        .tracking-step-admin.current .tracking-status-admin {
            background: #bee3f8;
            color: #2c5282;
        }

        .tracking-step-admin.completed .tracking-status-admin {
            background: #c6f6d5;
            color: #22543d;
        }

        .add-tracking-form {
            background: #f7fafc;
            padding: 20px;
            border-radius: 8px;
            margin-top: 20px;
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
            color: #2d3748;
        }

        .form-group select {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid #cbd5e0;
            border-radius: 4px;
            font-size: 14px;
        }

        .order-type-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
            margin-left: 10px;
        }

        .order-type-badge.customized {
            background: #fed7d7;
            color: #c53030;
        }

        .order-type-badge.standard {
            background: #bee3f8;
            color: #2c5282;
        }

        .success-alert {
            background: #c6f6d5;
            border-left: 4px solid #48bb78;
            padding: 12px 16px;
            margin: 20px 0;
            border-radius: 4px;
            color: #22543d;
        }

        .alert {
            background: #fed7d7;
            border-left: 4px solid #fc8181;
            padding: 12px 16px;
            margin: 20px 0;
            border-radius: 4px;
            color: #c53030;
        }

        .tracking-info-note {
            background: #fef5e7;
            border-left: 4px solid #f39c12;
            padding: 12px 16px;
            margin: 20px 0;
            border-radius: 4px;
        }

        .tracking-info-note h4 {
            margin: 0 0 8px 0;
            color: #d68910;
            font-size: 14px;
        }

        .tracking-info-note ul {
            margin: 8px 0 0 20px;
            color: #d68910;
            font-size: 13px;
            line-height: 1.7;
        }

        .tracking-info-note li {
            margin-bottom: 5px;
        }
    </style>
</head>

<body>
    <nav class="top-nav">
        <div class="nav-container">
            <div class="logo">
                <span>ADMIN</span>
            </div>

            <ul class="nav-menu">
                <li class="nav-item"><a href="admin_dashboard.php">Dashboard</a></li>
                <li class="nav-item"><a href="admin_orders.php">Orders</a></li>
                <li class="nav-item"><a href="admin_staffmanage.php">Staff</a></li>
                <li class="nav-item"><a href="admin_customer.php">Customers</a></li>
                <li class="nav-item"><a href="admin_products.php">Products</a></li>
                <li class="nav-item active">Tracking</li>
                <li class="nav-item"><a href="admin_stocks.php">Stocks</a></li>
                <li class="nav-item"><a href="admin_reports.php">Reports</a></li>
            </ul>

            <div class="user-info">
                <a href="admin_profile.php"><?php echo htmlspecialchars($admin_name); ?></a>
                <a href="admin_logout.php">Logout</a>
                <div class="avatar"><?php echo $admin_initial; ?></div>
            </div>
        </div>
    </nav>

    <div class="main-content">
        <div class="page-header">
            <h1 class="page-title">Order Tracking Management</h1>
        </div>

        <div class="search-container">
            <form method="GET" class="search-form">
                <input type="text" name="order_id" class="search-input"
                    placeholder="Enter Order ID to view detailed tracking"
                    value="<?php echo isset($_GET['order_id']) ? htmlspecialchars($_GET['order_id']) : ''; ?>">
                <button type="submit" class="search-btn">Track Order</button>
                <?php if ($search_performed): ?>
                    <a href="?" class="clear-btn">Clear</a>
                <?php endif; ?>
            </form>
        </div>

        <?php if ($success_message): ?>
            <div class="success-alert">✅ <?php echo $success_message; ?></div>
        <?php endif; ?>

        <?php if ($error_message): ?>
            <div class="alert">❌ <?php echo $error_message; ?></div>
        <?php endif; ?>

        <?php if ($order_info):
            $isCustomized = intval($order_info['is_customized'] ?? 0);
            $trackingStages = getTrackingStages($isCustomized);
            $currentStageIndex = getCurrentStageIndex($order_info['status'], $isCustomized);
        ?>
            <div class="tracking-card">
                <div class="card-header">
                    <h2>
                        Order #<?php echo str_pad($order_info['order_id'], 4, '0', STR_PAD_LEFT); ?>
                        <?php if ($hasCustomizedColumn): ?>
                            <span class="order-type-badge <?= $isCustomized ? 'customized' : 'standard' ?>">
                                <?= $isCustomized ? '✂️ Customized Order' : '📦 Standard Order' ?>
                            </span>
                        <?php endif; ?>
                    </h2>
                    <div class="order-info">
                        <div class="info-item">
                            <div class="info-label">Customer</div>
                            <div class="info-value"><?php echo htmlspecialchars($order_info['customer_name']); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Contact</div>
                            <div class="info-value"><?php echo htmlspecialchars($order_info['contact_number']); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Order Date</div>
                            <div class="info-value"><?php echo date('M d, Y', strtotime($order_info['order_date'])); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Due Date</div>
                            <div class="info-value">
                                <?php
                                if ($order_info['due_date'] && $order_info['due_date'] != '0000-00-00') {
                                    echo date('M d, Y', strtotime($order_info['due_date']));
                                } else {
                                    echo 'Not set';
                                }
                                ?>
                            </div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Current Status</div>
                            <div class="info-value">
                                <span class="status-badge">
                                    <?php echo htmlspecialchars($order_info['status']); ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card-body">
                    <h3>Tracking Progress (<?= $isCustomized ? 'Customized' : 'Standard' ?> Order)</h3>
                    <div class="tracking-timeline-admin">
                        <?php foreach ($trackingStages as $stageIndex => $stageName):
                            $stepClass = 'pending';
                            $icon = $stageIndex + 1;
                            $statusText = 'Pending';

                            if ($stageIndex < $currentStageIndex) {
                                $stepClass = 'completed';
                                $icon = '✓';
                                $statusText = 'Completed';
                            } elseif ($stageIndex == $currentStageIndex) {
                                $stepClass = 'current';
                                $statusText = 'In Progress';
                            }
                        ?>
                            <div class="tracking-step-admin <?= $stepClass ?>">
                                <div class="tracking-icon-admin"><?= $icon ?></div>
                                <div class="tracking-content-admin">
                                    <h5><?= htmlspecialchars($stageName) ?></h5>
                                    <p>
                                        <?php
                                        $descriptions = [
                                            'Order Placed' => 'Order has been successfully placed',
                                            'Order Confirmation' => 'Order confirmed and accepted',
                                            'Go to Shop' => 'Customer needs to visit shop',
                                            'Measurement' => 'Taking measurements (Customized only)',
                                            'Payment Confirmation' => 'Downpayment received',
                                            'Material Preparation' => 'Preparing materials (Customized only)',
                                            'Cutting' => 'Cutting fabric (Customized only)',
                                            'Sewing' => 'Sewing in progress (Customized only)',
                                            'Finishing' => 'Adding final touches',
                                            'Quality Checking' => 'Quality inspection',
                                            'Final Pressing / Packaging' => 'Final preparation',
                                            'Ready for Pickup' => 'Ready for collection',
                                            'Final Payment' => 'Processing final payment',
                                            'Pickup by the Customer' => 'Being picked up',
                                            'Completed' => 'Order completed'
                                        ];
                                        echo $descriptions[$stageName] ?? '';
                                        ?>
                                    </p>
                                    <div class="tracking-status-admin"><?= $statusText ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Add Manual Tracking Update -->
                    <div class="add-tracking-form">
                        <h4>🔄 Update Order Status & Tracking</h4>
                        <p style="margin: 0 0 15px 0; color: #718096; font-size: 14px;">
                            Updating the status here will automatically:
                        </p>

                        <form method="POST">
                            <input type="hidden" name="order_id" value="<?php echo $order_info['order_id']; ?>">
                            <div class="form-group">
                                <label>Select New Status</label>
                                <select name="stage" required>
                                    <?php foreach ($trackingStages as $stage): ?>
                                        <option value="<?= $stage ?>" <?= $stage === $order_info['status'] ? 'selected' : '' ?>>
                                            <?= $stage ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button type="submit" name="add_tracking" class="btn-primary">✅ Update Status & Add Tracking Entry</button>
                        </form>
                    </div>

                    <?php if (!empty($tracking_data)): ?>
                        <h3>📜 Tracking History (<?= count($tracking_data) ?> entries)</h3>
                        <div class="timeline">
                            <?php foreach ($tracking_data as $track): ?>
                                <div class="timeline-item">
                                    <div class="timeline-content">
                                        <div class="stage-name"><?php echo htmlspecialchars($track['stage']); ?></div>
                                        <div class="timeline-meta">
                                            <span class="meta-item">
                                                📅 <?php echo date('M d, Y - h:i A', strtotime($track['update_date'])); ?>
                                            </span>
                                            <?php if ($track['staff_name']): ?>
                                                <span class="meta-item">
                                                    👤 <?php echo htmlspecialchars($track['staff_name']); ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="meta-item">
                                                    👤 System/Admin
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($track['item_type']): ?>
                                            <span class="item-badge">
                                                📦 <?php echo htmlspecialchars($track['item_type']); ?>
                                                <?php if ($track['measurement']): ?>
                                                    (<?php echo htmlspecialchars($track['measurement']); ?>)
                                                <?php endif; ?>
                                                × <?php echo $track['quantity']; ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div style="background: #fff3cd; border-left: 4px solid #ffc107; padding: 12px 16px; margin: 20px 0; border-radius: 4px; color: #856404;">
                            ⚠️ No tracking history found. Update the status above to create the first tracking entry.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!$search_performed): ?>
            <div class="tracking-card">
                <div class="empty-state">
                    <div class="empty-state-text">🔍 Enter an Order ID above to view and manage tracking details</div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</body>

</html>
<?php $conn->close(); ?>