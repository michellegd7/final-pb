<?php
session_name('admin');
session_start();
require('fpdf.php');

// Check if user is logged in
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: admin_login.php');
    exit();
}

include 'database.php';

// Get filter parameters
$report_type = isset($_GET['report_type']) ? $_GET['report_type'] : 'overview';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-01');
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';

// Initialize PDF
class PDF extends FPDF
{
    function Header()
    {
        // Logo/Company Name
        $this->SetFont('Arial', 'B', 20);
        $this->SetTextColor(236, 72, 153); // Pink color
        $this->Cell(0, 10, 'Pink Blush Tailoring', 0, 1, 'C');

        $this->SetFont('Arial', '', 10);
        $this->SetTextColor(0, 0, 0);
        $this->Cell(0, 5, 'Business Reports & Analytics', 0, 1, 'C');

        $this->Ln(5);

        // Report info
        global $report_type, $date_from, $date_to;
        $this->SetFont('Arial', '', 9);
        $this->Cell(0, 5, 'Generated: ' . date('F d, Y g:i A'), 0, 1, 'R');
        $this->Cell(0, 5, 'Period: ' . date('M d, Y', strtotime($date_from)) . ' - ' . date('M d, Y', strtotime($date_to)), 0, 1, 'R');

        $this->Ln(5);
        $this->SetDrawColor(236, 72, 153);
        $this->SetLineWidth(0.5);
        $this->Line(10, $this->GetY(), 200, $this->GetY());
        $this->Ln(5);
    }

    function Footer()
    {
        $this->SetY(-15);
        $this->SetFont('Arial', 'I', 8);
        $this->SetTextColor(128, 128, 128);
        $this->Cell(0, 10, 'Page ' . $this->PageNo() . '/{nb}', 0, 0, 'C');
    }

    function ReportTitle($title)
    {
        $this->SetFont('Arial', 'B', 14);
        $this->SetTextColor(45, 55, 72);
        $this->Cell(0, 10, $title, 0, 1, 'L');
        $this->Ln(3);
    }

    function StatCard($label, $value, $color = [66, 153, 225])
    {
        $this->SetFillColor($color[0], $color[1], $color[2]);
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('Arial', 'B', 10);
        $this->Cell(45, 8, $label, 1, 0, 'C', true);
        $this->SetFont('Arial', 'B', 12);
        $this->Cell(45, 8, $value, 1, 1, 'C', true);
        $this->SetTextColor(0, 0, 0);
    }

    function TableHeader($headers, $widths)
    {
        $this->SetFillColor(236, 72, 153);
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('Arial', 'B', 9);

        for ($i = 0; $i < count($headers); $i++) {
            $this->Cell($widths[$i], 8, $headers[$i], 1, 0, 'C', true);
        }
        $this->Ln();
        $this->SetTextColor(0, 0, 0);
        $this->SetFont('Arial', '', 9);
    }
}

$pdf = new PDF();
$pdf->AliasNbPages();
$pdf->AddPage();

// Initialize report data
$report_data = [];

// Overview Report
if ($report_type === 'overview') {
    // Get statistics
    $query = "SELECT COUNT(*) as total_orders FROM orders WHERE order_date BETWEEN ? AND ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $date_from, $date_to);
    $stmt->execute();
    $total_orders = $stmt->get_result()->fetch_assoc()['total_orders'];
    $stmt->close();

    $query = "SELECT SUM(p.total_amount) as total_revenue FROM payment p 
              LEFT JOIN orders o ON p.order_id = o.order_id 
              WHERE o.order_date BETWEEN ? AND ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $date_from, $date_to);
    $stmt->execute();
    $total_revenue = $stmt->get_result()->fetch_assoc()['total_revenue'] ?? 0;
    $stmt->close();

    $query = "SELECT COUNT(DISTINCT customer_id) as total_customers FROM customer";
    $total_customers = $conn->query($query)->fetch_assoc()['total_customers'];

    $query = "SELECT COUNT(*) as pending_orders FROM orders WHERE status = 'Pending' AND order_date BETWEEN ? AND ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $date_from, $date_to);
    $stmt->execute();
    $pending_orders = $stmt->get_result()->fetch_assoc()['pending_orders'];
    $stmt->close();

    $pdf->ReportTitle('Overview Statistics');

    // Statistics in a grid
    $pdf->StatCard('Total Orders', number_format($total_orders), [66, 153, 225]);
    $pdf->Ln(2);
    $pdf->StatCard('Total Revenue', 'P' . number_format($total_revenue, 2), [72, 187, 120]);
    $pdf->Ln(2);
    $pdf->StatCard('Customers', number_format($total_customers), [159, 122, 234]);
    $pdf->Ln(2);
    $pdf->StatCard('Pending', number_format($pending_orders), [237, 137, 54]);
    $pdf->Ln(10);

    // Get recent orders
    $query = "SELECT o.*, c.first_name, c.last_name, p.payment_status, p.total_amount
              FROM orders o
              LEFT JOIN customer c ON o.customer_id = c.customer_id
              LEFT JOIN payment p ON o.order_id = p.order_id
              WHERE o.order_date BETWEEN ? AND ?
              ORDER BY o.order_date DESC LIMIT 20";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $date_from, $date_to);
    $stmt->execute();
    $report_data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $pdf->ReportTitle('Recent Orders');
    $pdf->TableHeader(
        ['Order ID', 'Customer', 'Date', 'Status', 'Payment', 'Amount'],
        [20, 50, 30, 25, 25, 30]
    );

    foreach ($report_data as $row) {
        $pdf->Cell(20, 7, '#' . str_pad($row['order_id'], 4, '0', STR_PAD_LEFT), 1);
        $pdf->Cell(50, 7, substr($row['first_name'] . ' ' . $row['last_name'], 0, 22), 1);
        $pdf->Cell(30, 7, date('M d, Y', strtotime($row['order_date'])), 1);
        $pdf->Cell(25, 7, $row['status'], 1);
        $pdf->Cell(25, 7, $row['payment_status'] ?? 'Unpaid', 1);
        $pdf->Cell(30, 7, 'P' . number_format($row['total_amount'] ?? 0, 2), 1);
        $pdf->Ln();
    }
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

    $pdf->ReportTitle('Daily Sales Report');
    if ($status_filter) {
        $pdf->SetFont('Arial', 'I', 9);
        $pdf->Cell(0, 5, 'Filtered by Status: ' . $status_filter, 0, 1);
        $pdf->Ln(3);
    }

    $pdf->TableHeader(
        ['Date', 'Orders', 'Total Sales', 'Avg Order Value'],
        [50, 40, 50, 50]
    );

    $total_orders = 0;
    $total_sales = 0;

    foreach ($report_data as $row) {
        $pdf->Cell(50, 7, date('M d, Y', strtotime($row['date'])), 1);
        $pdf->Cell(40, 7, number_format($row['total_orders']), 1, 0, 'C');
        $pdf->Cell(50, 7, 'P' . number_format($row['total_sales'] ?? 0, 2), 1, 0, 'R');
        $pdf->Cell(50, 7, 'P' . number_format($row['avg_order_value'] ?? 0, 2), 1, 0, 'R');
        $pdf->Ln();

        $total_orders += $row['total_orders'];
        $total_sales += $row['total_sales'] ?? 0;
    }

    // Summary row
    $pdf->SetFont('Arial', 'B', 9);
    $pdf->Cell(50, 7, 'TOTAL', 1, 0, 'C');
    $pdf->Cell(40, 7, number_format($total_orders), 1, 0, 'C');
    $pdf->Cell(50, 7, 'P' . number_format($total_sales, 2), 1, 0, 'R');
    $pdf->Cell(50, 7, 'P' . number_format($total_orders > 0 ? $total_sales / $total_orders : 0, 2), 1, 0, 'R');
    $pdf->Ln();
}

// Orders Report
elseif ($report_type === 'orders') {
    $query = "SELECT 
                o.order_id,
                CONCAT(c.first_name, ' ', c.last_name) as customer_name,
                c.contact_number,
                o.order_date,
                o.status,
                p.payment_status,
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

    $pdf->ReportTitle('Orders Report');
    if ($status_filter) {
        $pdf->SetFont('Arial', 'I', 9);
        $pdf->Cell(0, 5, 'Filtered by Status: ' . $status_filter, 0, 1);
        $pdf->Ln(3);
    }

    $pdf->TableHeader(
        ['ID', 'Customer', 'Date', 'Status', 'Payment', 'Amount'],
        [15, 50, 30, 25, 25, 35]
    );

    $total_amount = 0;

    foreach ($report_data as $row) {
        $pdf->Cell(15, 7, '#' . str_pad($row['order_id'], 4, '0', STR_PAD_LEFT), 1);
        $pdf->Cell(50, 7, substr($row['customer_name'], 0, 22), 1);
        $pdf->Cell(30, 7, date('M d, Y', strtotime($row['order_date'])), 1);
        $pdf->Cell(25, 7, substr($row['status'], 0, 10), 1);
        $pdf->Cell(25, 7, substr($row['payment_status'] ?? 'Unpaid', 0, 10), 1);
        $pdf->Cell(35, 7, 'P' . number_format($row['total_amount'] ?? 0, 2), 1, 0, 'R');
        $pdf->Ln();

        $total_amount += $row['total_amount'] ?? 0;
    }

    // Summary
    $pdf->SetFont('Arial', 'B', 9);
    $pdf->Cell(145, 7, 'TOTAL AMOUNT', 1, 0, 'R');
    $pdf->Cell(35, 7, 'P' . number_format($total_amount, 2), 1, 0, 'R');
    $pdf->Ln();
}

// Products Report
elseif ($report_type === 'products') {
    $query = "SELECT 
                u.uniform_name as product_name,
                u.uniform_type,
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

    $pdf->ReportTitle('Product Performance Report');
    $pdf->TableHeader(
        ['Product Name', 'Type', 'Qty Sold', 'Revenue', 'Orders'],
        [60, 40, 25, 35, 20]
    );

    $total_qty = 0;
    $total_revenue = 0;

    foreach ($report_data as $row) {
        $pdf->Cell(60, 7, substr($row['product_name'], 0, 28), 1);
        $pdf->Cell(40, 7, substr($row['uniform_type'], 0, 18), 1);
        $pdf->Cell(25, 7, number_format($row['total_sold']), 1, 0, 'C');
        $pdf->Cell(35, 7, 'P' . number_format($row['total_revenue'], 2), 1, 0, 'R');
        $pdf->Cell(20, 7, number_format($row['order_count']), 1, 0, 'C');
        $pdf->Ln();

        $total_qty += $row['total_sold'];
        $total_revenue += $row['total_revenue'];
    }

    // Summary
    $pdf->SetFont('Arial', 'B', 9);
    $pdf->Cell(100, 7, 'TOTAL', 1, 0, 'R');
    $pdf->Cell(25, 7, number_format($total_qty), 1, 0, 'C');
    $pdf->Cell(35, 7, 'P' . number_format($total_revenue, 2), 1, 0, 'R');
    $pdf->Cell(20, 7, '', 1, 0, 'C');
    $pdf->Ln();
}

// Customers Report
elseif ($report_type === 'customers') {
    $query = "SELECT 
                c.customer_id,
                CONCAT(c.first_name, ' ', c.last_name) as customer_name,
                c.contact_number,
                COUNT(o.order_id) as total_orders,
                SUM(p.total_amount) as total_spent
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

    $pdf->ReportTitle('Customer Analysis Report');
    $pdf->TableHeader(
        ['ID', 'Customer Name', 'Contact', 'Orders', 'Total Spent'],
        [15, 60, 40, 25, 40]
    );

    $total_orders = 0;
    $total_spent = 0;

    foreach ($report_data as $row) {
        $pdf->Cell(15, 7, '#' . str_pad($row['customer_id'], 4, '0', STR_PAD_LEFT), 1);
        $pdf->Cell(60, 7, substr($row['customer_name'], 0, 28), 1);
        $pdf->Cell(40, 7, $row['contact_number'], 1);
        $pdf->Cell(25, 7, number_format($row['total_orders']), 1, 0, 'C');
        $pdf->Cell(40, 7, 'P' . number_format($row['total_spent'] ?? 0, 2), 1, 0, 'R');
        $pdf->Ln();

        $total_orders += $row['total_orders'];
        $total_spent += $row['total_spent'] ?? 0;
    }

    // Summary
    $pdf->SetFont('Arial', 'B', 9);
    $pdf->Cell(115, 7, 'TOTAL', 1, 0, 'R');
    $pdf->Cell(25, 7, number_format($total_orders), 1, 0, 'C');
    $pdf->Cell(40, 7, 'P' . number_format($total_spent, 2), 1, 0, 'R');
    $pdf->Ln();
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

    $pdf->ReportTitle('Payment Summary Report');
    $pdf->TableHeader(
        ['Payment Method', 'Status', 'Transactions', 'Total Amount'],
        [60, 40, 35, 45]
    );

    $total_transactions = 0;
    $total_amount = 0;

    foreach ($report_data as $row) {
        $pdf->Cell(60, 7, ucfirst($row['payment_method'] ?? 'N/A'), 1);
        $pdf->Cell(40, 7, ucfirst($row['payment_status']), 1);
        $pdf->Cell(35, 7, number_format($row['transaction_count']), 1, 0, 'C');
        $pdf->Cell(45, 7, 'P' . number_format($row['total_amount'] ?? 0, 2), 1, 0, 'R');
        $pdf->Ln();

        $total_transactions += $row['transaction_count'];
        $total_amount += $row['total_amount'] ?? 0;
    }

    // Summary
    $pdf->SetFont('Arial', 'B', 9);
    $pdf->Cell(100, 7, 'TOTAL', 1, 0, 'R');
    $pdf->Cell(35, 7, number_format($total_transactions), 1, 0, 'C');
    $pdf->Cell(45, 7, 'P' . number_format($total_amount, 2), 1, 0, 'R');
    $pdf->Ln();
}

// Output PDF
$filename = 'Pink_Blush_' . ucfirst($report_type) . '_Report_' . date('Ymd') . '.pdf';
$pdf->Output('D', $filename);
exit();
