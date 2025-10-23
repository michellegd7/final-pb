<?php
session_name('admin');
session_start();

// Check if user is logged in
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: admin_login.php');
    exit();
}

// Get logged-in user's full name
$admin_name = $_SESSION['user'] ?? 'Admin';
$admin_initial = strtoupper(substr($admin_name, 0, 1));

include 'database.php';

// Get filter parameters
$report_type = isset($_GET['report_type']) ? $_GET['report_type'] : 'overview';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-01');
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';

// Initialize report data
$report_data = [];
$overview_stats = [];

// Overview Statistics
if ($report_type === 'overview') {
    // Total Orders
    $query = "SELECT COUNT(*) as total_orders FROM orders WHERE order_date BETWEEN ? AND ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $date_from, $date_to);
    $stmt->execute();
    $overview_stats['total_orders'] = $stmt->get_result()->fetch_assoc()['total_orders'];
    $stmt->close();

    // Total Revenue
    $query = "SELECT SUM(p.total_amount) as total_revenue FROM payment p 
              LEFT JOIN orders o ON p.order_id = o.order_id 
              WHERE o.order_date BETWEEN ?  AND ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $date_from, $date_to);
    $stmt->execute();
    $overview_stats['total_revenue'] = $stmt->get_result()->fetch_assoc()['total_revenue'] ?? 0;
    $stmt->close();

    // Total Customers
    $query = "SELECT COUNT(DISTINCT customer_id) as total_customers FROM customer";
    $overview_stats['total_customers'] = $conn->query($query)->fetch_assoc()['total_customers'];

    // Total Products
    $query = "SELECT COUNT(*) as total_products FROM uniform_options";
    $overview_stats['total_products'] = $conn->query($query)->fetch_assoc()['total_products'];

    // Pending Orders
    $query = "SELECT COUNT(*) as pending_orders FROM orders WHERE status = 'Pending' AND order_date BETWEEN ? AND ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $date_from, $date_to);
    $stmt->execute();
    $overview_stats['pending_orders'] = $stmt->get_result()->fetch_assoc()['pending_orders'];
    $stmt->close();

    // Completed Orders
    $query = "SELECT COUNT(*) as completed_orders FROM orders WHERE status = 'Completed' AND order_date BETWEEN ? AND ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $date_from, $date_to);
    $stmt->execute();
    $overview_stats['completed_orders'] = $stmt->get_result()->fetch_assoc()['completed_orders'];
    $stmt->close();

    // Unpaid Amount
    $query = "SELECT SUM(p.total_amount) as unpaid_amount FROM payment p 
              LEFT JOIN orders o ON p.order_id = o.order_id 
              WHERE p.payment_status = 'Unpaid' AND o.order_date BETWEEN ? AND ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $date_from, $date_to);
    $stmt->execute();
    $overview_stats['unpaid_amount'] = $stmt->get_result()->fetch_assoc()['unpaid_amount'] ?? 0;
    $stmt->close();

    // Average Order Value
    $overview_stats['avg_order_value'] = $overview_stats['total_orders'] > 0
        ? $overview_stats['total_revenue'] / $overview_stats['total_orders']
        : 0;

    // Recent Orders for Overview
    $query = "SELECT o.*, c.first_name, c.last_name, p.payment_status, p.total_amount
              FROM orders o
              LEFT JOIN customer c ON o.customer_id = c.customer_id
              LEFT JOIN payment p ON o.order_id = p.order_id
              WHERE o.order_date BETWEEN ? AND ?
              ORDER BY o.order_date DESC LIMIT 10";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $date_from, $date_to);
    $stmt->execute();
    $report_data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// Sales Report
elseif ($report_type === 'sales') {
    $query = "SELECT 
                DATE(o.order_date) as date,
                COUNT(DISTINCT o.order_id) as total_orders,
                SUM(p.total_amount) as total_sales,
                AVG(p.total_amount) as avg_order_value
              FROM orders o
              LEFT JOIN payment p ON o.order_id = p.order_id
              WHERE o.order_date BETWEEN ? AND ?";

    if ($status_filter) {
        $query .= " AND o.status = ?";
    }

    $query .= " GROUP BY DATE(o.order_date) ORDER BY date DESC";

    $stmt = $conn->prepare($query);
    if ($status_filter) {
        $stmt->bind_param("sss", $date_from, $date_to, $status_filter);
    } else {
        $stmt->bind_param("ss", $date_from, $date_to);
    }
    $stmt->execute();
    $report_data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// Orders Report
elseif ($report_type === 'orders') {
    $query = "SELECT 
                o.order_id,
                CONCAT(c.first_name, ' ', c.last_name) as customer_name,
                c.contact_number,
                o.order_date,
                o.status,
                o.due_date,
                p.payment_status,
                p.payment_method,
                p.total_amount
              FROM orders o
              LEFT JOIN customer c ON o.customer_id = c.customer_id
              LEFT JOIN payment p ON o.order_id = p.order_id
              WHERE o.order_date BETWEEN ? AND ?";

    if ($status_filter) {
        $query .= " AND o.status = ?";
    }

    $query .= " ORDER BY o.order_date DESC";

    $stmt = $conn->prepare($query);
    if ($status_filter) {
        $stmt->bind_param("sss", $date_from, $date_to, $status_filter);
    } else {
        $stmt->bind_param("ss", $date_from, $date_to);
    }
    $stmt->execute();
    $report_data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// Products Report
elseif ($report_type === 'products') {
    $query = "SELECT 
                u.uniform_name as product_name,
                u.uniform_type,
                u.available_sizes,
                u.price_xs, u.price_s, u.price_m, u.price_l, u.price_xl,
                COALESCE(SUM(oi.quantity), 0) as total_sold,
                COALESCE(SUM(oi.price * oi.quantity), 0) as total_revenue,
                COUNT(DISTINCT oi.order_id) as order_count
              FROM uniform_options u
              LEFT JOIN order_item oi ON u.uniform_name = oi.item_type
              LEFT JOIN orders o ON oi.order_id = o.order_id AND o.order_date BETWEEN ? AND ?
              GROUP BY u.id
              ORDER BY total_sold DESC";

    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $date_from, $date_to);
    $stmt->execute();
    $report_data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// Customers Report
elseif ($report_type === 'customers') {
    $query = "SELECT 
                c.customer_id,
                CONCAT(c.first_name, ' ', c.last_name) as customer_name,
                c.contact_number,
                c.address,
                COUNT(o.order_id) as total_orders,
                SUM(p.total_amount) as total_spent,
                MAX(o.order_date) as last_order_date
              FROM customer c
              LEFT JOIN orders o ON c.customer_id = o.customer_id AND o.order_date BETWEEN ? AND ?
              LEFT JOIN payment p ON o.order_id = p.order_id
              GROUP BY c.customer_id
              HAVING total_orders > 0
              ORDER BY total_spent DESC";

    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $date_from, $date_to);
    $stmt->execute();
    $report_data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// Payment Report
elseif ($report_type === 'payment') {
    $query = "SELECT 
                p.payment_method,
                p.payment_status,
                COUNT(*) as transaction_count,
                SUM(p.total_amount) as total_amount
              FROM payment p
              LEFT JOIN orders o ON p.order_id = o.order_id
              WHERE o.order_date BETWEEN ? AND ?
              GROUP BY p.payment_method, p.payment_status
              ORDER BY total_amount DESC";

    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $date_from, $date_to);
    $stmt->execute();
    $report_data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - Admin Dashboard</title>
    <link rel="stylesheet" href="admin_dashboard.css" />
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
                <li class="nav-item"><a href="tracking.php">Tracking</a></li>
                <li class="nav-item"><a href="admin_stocks.php">Stocks</a></li>
                <li class="nav-item active">Reports</li>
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
            <h1 class="page-title">Business Reports</h1>
        </div>

        <div class="table-container">
            <!-- Filter Form -->
            <form method="GET" action="" class="search-container" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
                <div style="display: flex; flex-direction: column;">
                    <label style="font-size: 0.875rem; font-weight: 500; color: #4a5568; margin-bottom: 0.5rem;">Report Type</label>
                    <select name="report_type" class="search-input" style="padding: 0.625rem;">
                        <option value="overview" <?php echo $report_type === 'overview' ? 'selected' : ''; ?>>Overview</option>
                        <option value="sales" <?php echo $report_type === 'sales' ? 'selected' : ''; ?>>Sales Report</option>
                        <option value="orders" <?php echo $report_type === 'orders' ? 'selected' : ''; ?>>Orders Report</option>
                        <option value="products" <?php echo $report_type === 'products' ? 'selected' : ''; ?>>Products Report</option>
                        <option value="customers" <?php echo $report_type === 'customers' ? 'selected' : ''; ?>>Customers Report</option>
                        <option value="payment" <?php echo $report_type === 'payment' ? 'selected' : ''; ?>>Payment Report</option>
                    </select>
                </div>

                <div style="display: flex; flex-direction: column;">
                    <label style="font-size: 0.875rem; font-weight: 500; color: #4a5568; margin-bottom: 0.5rem;">From Date</label>
                    <input type="date" name="date_from" class="search-input" value="<?php echo $date_from; ?>">
                </div>

                <div style="display: flex; flex-direction: column;">
                    <label style="font-size: 0.875rem; font-weight: 500; color: #4a5568; margin-bottom: 0.5rem;">To Date</label>
                    <input type="date" name="date_to" class="search-input" value="<?php echo $date_to; ?>">
                </div>

                <?php if ($report_type === 'sales' || $report_type === 'orders'): ?>
                    <div style="display: flex; flex-direction: column;">
                        <label style="font-size: 0.875rem; font-weight: 500; color: #4a5568; margin-bottom: 0.5rem;">Status</label>
                        <select name="status" class="search-input" style="padding: 0.625rem;">
                            <option value="">All Status</option>
                            <option value="Pending" <?php echo $status_filter === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="Processing" <?php echo $status_filter === 'Processing' ? 'selected' : ''; ?>>Processing</option>
                            <option value="Completed" <?php echo $status_filter === 'Completed' ? 'selected' : ''; ?>>Completed</option>
                            <option value="Cancelled" <?php echo $status_filter === 'Cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                        </select>
                    </div>
                <?php endif; ?>

                <div style="display: flex; align-items: flex-end; gap: 0.5rem;">
                    <button type="submit" class="search-btn">Generate Report</button>
                    <a href="admin_reports.php" class="clear-btn">Reset</a>
                </div>
            </form>

            <!-- Overview Statistics Cards -->
            <?php if ($report_type === 'overview'): ?>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem; margin-bottom: 2rem;">
                    <div style="background: #f7fafc; padding: 1.5rem; border-radius: 8px; border-left: 4px solid #4299e1;">
                        <div style="font-size: 0.875rem; color: #718096; margin-bottom: 0.5rem;">Total Orders</div>
                        <div style="font-size: 1.875rem; font-weight: 700; color: #2d3748;"><?php echo number_format($overview_stats['total_orders']); ?></div>
                        <div style="font-size: 0.75rem; color: #a0aec0; margin-top: 0.25rem;">In selected period</div>
                    </div>
                    <div style="background: #f7fafc; padding: 1.5rem; border-radius: 8px; border-left: 4px solid #48bb78;">
                        <div style="font-size: 0.875rem; color: #718096; margin-bottom: 0.5rem;">Total Revenue</div>
                        <div style="font-size: 1.875rem; font-weight: 700; color: #2d3748;">₱<?php echo number_format($overview_stats['total_revenue'], 2); ?></div>
                        <div style="font-size: 0.75rem; color: #a0aec0; margin-top: 0.25rem;">Gross sales</div>
                    </div>
                    <div style="background: #f7fafc; padding: 1.5rem; border-radius: 8px; border-left: 4px solid #ed8936;">
                        <div style="font-size: 0.875rem; color: #718096; margin-bottom: 0.5rem;">Average Order</div>
                        <div style="font-size: 1.875rem; font-weight: 700; color: #2d3748;">₱<?php echo number_format($overview_stats['avg_order_value'], 2); ?></div>
                        <div style="font-size: 0.75rem; color: #a0aec0; margin-top: 0.25rem;">Per transaction</div>
                    </div>
                    <div style="background: #f7fafc; padding: 1.5rem; border-radius: 8px; border-left: 4px solid #9f7aea;">
                        <div style="font-size: 0.875rem; color: #718096; margin-bottom: 0.5rem;">Total Customers</div>
                        <div style="font-size: 1.875rem; font-weight: 700; color: #2d3748;"><?php echo number_format($overview_stats['total_customers']); ?></div>
                        <div style="font-size: 0.75rem; color: #a0aec0; margin-top: 0.25rem;">Registered</div>
                    </div>
                    <div style="background: #f7fafc; padding: 1.5rem; border-radius: 8px; border-left: 4px solid #667eea;">
                        <div style="font-size: 0.875rem; color: #718096; margin-bottom: 0.5rem;">Total Products</div>
                        <div style="font-size: 1.875rem; font-weight: 700; color: #2d3748;"><?php echo number_format($overview_stats['total_products']); ?></div>
                        <div style="font-size: 0.75rem; color: #a0aec0; margin-top: 0.25rem;">Available items</div>
                    </div>
                    <div style="background: #f7fafc; padding: 1.5rem; border-radius: 8px; border-left: 4px solid #f6ad55;">
                        <div style="font-size: 0.875rem; color: #718096; margin-bottom: 0.5rem;">Pending Orders</div>
                        <div style="font-size: 1.875rem; font-weight: 700; color: #2d3748;"><?php echo number_format($overview_stats['pending_orders']); ?></div>
                        <div style="font-size: 0.75rem; color: #a0aec0; margin-top: 0.25rem;">Needs attention</div>
                    </div>
                    <div style="background: #f7fafc; padding: 1.5rem; border-radius: 8px; border-left: 4px solid #68d391;">
                        <div style="font-size: 0.875rem; color: #718096; margin-bottom: 0.5rem;">Completed Orders</div>
                        <div style="font-size: 1.875rem; font-weight: 700; color: #2d3748;"><?php echo number_format($overview_stats['completed_orders']); ?></div>
                        <div style="font-size: 0.75rem; color: #a0aec0; margin-top: 0.25rem;">Successfully done</div>
                    </div>
                    <div style="background: #f7fafc; padding: 1.5rem; border-radius: 8px; border-left: 4px solid #f56565;">
                        <div style="font-size: 0.875rem; color: #718096; margin-bottom: 0.5rem;">Unpaid Amount</div>
                        <div style="font-size: 1.875rem; font-weight: 700; color: #2d3748;">₱<?php echo number_format($overview_stats['unpaid_amount'], 2); ?></div>
                        <div style="font-size: 0.75rem; color: #a0aec0; margin-top: 0.25rem;">Outstanding balance</div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="table-header">
                <h3 class="card-title">
                    <?php
                    $titles = [
                        'overview' => 'Recent Orders',
                        'sales' => 'Daily Sales Report',
                        'orders' => 'All Orders',
                        'products' => 'Product Performance',
                        'customers' => 'Customer Analysis',
                        'payment' => 'Payment Summary'
                    ];
                    echo $titles[$report_type];
                    ?>
                </h3>
                <div style="display: flex; gap: 0.5rem;">
                    <a href="generate_pdf_reports.php?report_type=<?php echo $report_type; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&status=<?php echo $status_filter; ?>" class="btn" style="background: #48bb78; text-decoration: none;">Download PDF</a>
                    <button onclick="window.print()" class="btn">Print</button>
                </div>
            </div>

            <table>
                <thead>
                    <tr>
                        <?php if ($report_type === 'overview'): ?>
                            <th>Order ID</th>
                            <th>Customer</th>
                            <th>Order Date</th>
                            <th>Status</th>
                            <th>Payment Status</th>
                            <th>Total Amount</th>
                        <?php elseif ($report_type === 'sales'): ?>
                            <th>Date</th>
                            <th>Total Orders</th>
                            <th>Total Sales</th>
                            <th>Average Order Value</th>
                        <?php elseif ($report_type === 'orders'): ?>
                            <th>Order ID</th>
                            <th>Customer</th>
                            <th>Contact</th>
                            <th>Order Date</th>
                            <th>Status</th>
                            <th>Payment</th>
                            <th>Total Amount</th>
                            <th>Due Date</th>
                        <?php elseif ($report_type === 'products'): ?>
                            <th>Product Name</th>
                            <th>Type</th>
                            <th>Available Sizes</th>
                            <th>Quantity Sold</th>
                            <th>Total Revenue</th>
                            <th>Orders Count</th>
                        <?php elseif ($report_type === 'customers'): ?>
                            <th>Customer ID</th>
                            <th>Name</th>
                            <th>Contact</th>
                            <th>Address</th>
                            <th>Total Orders</th>
                            <th>Total Spent</th>
                            <th>Last Order</th>
                        <?php elseif ($report_type === 'payment'): ?>
                            <th>Payment Method</th>
                            <th>Payment Status</th>
                            <th>Transactions</th>
                            <th>Total Amount</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($report_data)): ?>
                        <?php foreach ($report_data as $row): ?>
                            <tr>
                                <?php if ($report_type === 'overview'): ?>
                                    <td>#<?php echo str_pad($row['order_id'], 4, '0', STR_PAD_LEFT); ?></td>
                                    <td class="customer-info">
                                        <?php echo htmlspecialchars($row['first_name'] . ' ' . $row['last_name']); ?>
                                    </td>
                                    <td><?php echo date('M d, Y', strtotime($row['order_date'])); ?></td>
                                    <td>
                                        <span class="status status-<?php echo strtolower($row['status']); ?>">
                                            <?php echo htmlspecialchars($row['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="status payment-<?php echo strtolower($row['payment_status'] ?? 'unpaid'); ?>">
                                            <?php echo htmlspecialchars(ucfirst($row['payment_status'] ?? 'Unpaid')); ?>
                                        </span>
                                    </td>
                                    <td class="payment-info"><span class="amount">₱<?php echo number_format($row['total_amount'] ?? 0, 2); ?></span></td>
                                <?php elseif ($report_type === 'sales'): ?>
                                    <td><?php echo date('M d, Y', strtotime($row['date'])); ?></td>
                                    <td><?php echo number_format($row['total_orders']); ?></td>
                                    <td class="payment-info"><span class="amount">₱<?php echo number_format($row['total_sales'] ?? 0, 2); ?></span></td>
                                    <td class="payment-info"><span class="amount">₱<?php echo number_format($row['avg_order_value'] ?? 0, 2); ?></span></td>
                                <?php elseif ($report_type === 'orders'): ?>
                                    <td>#<?php echo str_pad($row['order_id'], 4, '0', STR_PAD_LEFT); ?></td>
                                    <td><?php echo htmlspecialchars($row['customer_name']); ?></td>
                                    <td><small><?php echo htmlspecialchars($row['contact_number'] ?? 'N/A'); ?></small></td>
                                    <td><?php echo date('M d, Y', strtotime($row['order_date'])); ?></td>
                                    <td>
                                        <span class="status status-<?php echo strtolower($row['status']); ?>">
                                            <?php echo htmlspecialchars($row['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="status payment-<?php echo strtolower($row['payment_status'] ?? 'unpaid'); ?>">
                                            <?php echo htmlspecialchars(ucfirst($row['payment_status'] ?? 'Unpaid')); ?>
                                        </span>
                                    </td>
                                    <td class="payment-info"><span class="amount">₱<?php echo number_format($row['total_amount'] ?? 0, 2); ?></span></td>
                                    <td><?php echo $row['due_date'] && $row['due_date'] != '0000-00-00' ? date('M d, Y', strtotime($row['due_date'])) : '<span style="color: #a0aec0;">Not set</span>'; ?></td>
                                <?php elseif ($report_type === 'products'): ?>
                                    <td><?php echo htmlspecialchars($row['product_name']); ?></td>
                                    <td><?php echo htmlspecialchars($row['uniform_type']); ?></td>
                                    <td><?php echo htmlspecialchars($row['available_sizes']); ?></td>
                                    <td><?php echo number_format($row['total_sold']); ?></td>
                                    <td class="payment-info"><span class="amount">₱<?php echo number_format($row['total_revenue'], 2); ?></span></td>
                                    <td><?php echo number_format($row['order_count']); ?></td>
                                <?php elseif ($report_type === 'customers'): ?>
                                    <td>#<?php echo str_pad($row['customer_id'], 4, '0', STR_PAD_LEFT); ?></td>
                                    <td><?php echo htmlspecialchars($row['customer_name']); ?></td>
                                    <td><small><?php echo htmlspecialchars($row['contact_number']); ?></small></td>
                                    <td><small><?php echo htmlspecialchars($row['address']); ?></small></td>
                                    <td><?php echo number_format($row['total_orders']); ?></td>
                                    <td class="payment-info"><span class="amount">₱<?php echo number_format($row['total_spent'] ?? 0, 2); ?></span></td>
                                    <td><?php echo $row['last_order_date'] ? date('M d, Y', strtotime($row['last_order_date'])) : 'N/A'; ?></td>
                                <?php elseif ($report_type === 'payment'): ?>
                                    <td><?php echo htmlspecialchars(ucfirst($row['payment_method'] ?? 'N/A')); ?></td>
                                    <td>
                                        <span class="status payment-<?php echo strtolower($row['payment_status']); ?>">
                                            <?php echo htmlspecialchars(ucfirst($row['payment_status'])); ?>
                                        </span>
                                    </td>
                                    <td><?php echo number_format($row['transaction_count']); ?></td>
                                    <td class="payment-info"><span class="amount">₱<?php echo number_format($row['total_amount'] ?? 0, 2); ?></span></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" style="text-align: center; color: #718096; font-style: italic; padding: 2rem;">
                                No data available for the selected period
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script>
        // Print functionality
        window.onbeforeprint = function() {
            document.querySelector('.top-nav').style.display = 'none';
            document.querySelector('.search-container').style.display = 'none';
        };

        window.onafterprint = function() {
            document.querySelector('.top-nav').style.display = 'block';
            document.querySelector('.search-container').style.display = 'grid';
        };
    </script>
</body>

</html>