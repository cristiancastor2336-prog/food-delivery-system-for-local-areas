<?php

session_start();
include('../sellers/seller-php/conn.php'); // Adjust path as needed

// Fetch statistics for admin dashboard
try {
    // Original statistics - ALL orders
    $stats_stmt = $conn->prepare("
        SELECT 
            COUNT(*) as total_orders,
            SUM(CASE WHEN status IN ('pending', 'processing') THEN 1 ELSE 0 END) as pending_orders,
            SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered_orders,
            SUM(total_price) as total_revenue
        FROM food_orderr 
    ");
    $stats_stmt->execute();
    $stats_result = $stats_stmt->fetch(PDO::FETCH_ASSOC);
    
    // New statistics for completed orders only
    $completed_stats_stmt = $conn->prepare("
        SELECT 
            COUNT(*) as total_completed_orders,
            SUM(total_price) as total_completed_revenue
        FROM food_orderr 
        WHERE status = 'completed'
    ");
    $completed_stats_stmt->execute();
    $completed_stats = $completed_stats_stmt->fetch(PDO::FETCH_ASSOC);
    
    // Today's stats
    $today_stats_stmt = $conn->prepare("
        SELECT 
            COUNT(*) as today_orders,
            SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as today_delivered,
            SUM(total_price) as today_revenue
        FROM food_orderr 
        WHERE DATE(order_date) = CURDATE()
    ");
    $today_stats_stmt->execute();
    $today_stats = $today_stats_stmt->fetch(PDO::FETCH_ASSOC);
    
    // Yesterday's stats for comparison
    $yesterday_stats_stmt = $conn->prepare("
        SELECT 
            COUNT(*) as yesterday_orders,
            SUM(total_price) as yesterday_revenue
        FROM food_orderr 
        WHERE DATE(order_date) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)
    ");
    $yesterday_stats_stmt->execute();
    $yesterday_stats = $yesterday_stats_stmt->fetch(PDO::FETCH_ASSOC);
    
    // Weekly statistics for orders by day (last 7 days)
    $weekly_stats_stmt = $conn->prepare("
        SELECT 
            DAYNAME(order_date) as day_name,
            DAYOFWEEK(order_date) as day_num,
            COUNT(*) as order_count,
            SUM(total_price) as day_revenue
        FROM food_orderr 
        WHERE order_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
        GROUP BY DAYOFWEEK(order_date), DAYNAME(order_date)
        ORDER BY day_num
    ");
    $weekly_stats_stmt->execute();
    $weekly_stats = $weekly_stats_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Monthly revenue trend (last 6 months)
    $monthly_revenue_stmt = $conn->prepare("
        SELECT 
            DATE_FORMAT(order_date, '%Y-%m') as month,
            DATE_FORMAT(order_date, '%b %Y') as month_name,
            COUNT(*) as order_count,
            SUM(total_price) as month_revenue
        FROM food_orderr 
        WHERE order_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
        GROUP BY DATE_FORMAT(order_date, '%Y-%m'), DATE_FORMAT(order_date, '%b %Y')
        ORDER BY month
    ");
    $monthly_revenue_stmt->execute();
    $monthly_revenue = $monthly_revenue_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Status distribution
    $status_dist_stmt = $conn->prepare("
        SELECT 
            status,
            COUNT(*) as count,
            ROUND(COUNT(*) * 100.0 / (SELECT COUNT(*) FROM food_orderr), 1) as percentage
        FROM food_orderr 
        GROUP BY status
        ORDER BY count DESC
    ");
    $status_dist_stmt->execute();
    $status_distribution = $status_dist_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Top sellers by revenue
    $top_sellers_stmt = $conn->prepare("
        SELECT 
            s.seller_first,
            s.seller_last,
            COUNT(o.order_id) as order_count,
            SUM(o.total_price) as total_revenue
        FROM food_orderr o
        JOIN seller s ON o.seller_id = s.seller_id
        GROUP BY s.seller_id, s.seller_first, s.seller_last
        ORDER BY total_revenue DESC
        LIMIT 5
    ");
    $top_sellers_stmt->execute();
    $top_sellers = $top_sellers_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Top customers
    $top_customers_stmt = $conn->prepare("
        SELECT 
            c.customerfirst,
            c.customerlast,
            COUNT(o.order_id) as order_count,
            SUM(o.total_price) as total_spent
        FROM food_orderr o
        JOIN customerr c ON o.customer_id = c.customer_id
        GROUP BY c.customer_id, c.customerfirst, c.customerlast
        ORDER BY total_spent DESC
        LIMIT 5
    ");
    $top_customers_stmt->execute();
    $top_customers = $top_customers_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Average order value
    $avg_order_stmt = $conn->prepare("
        SELECT 
            AVG(total_price) as avg_order_value,
            COUNT(*) as total_orders_avg
        FROM food_orderr 
        WHERE status = 'delivered'
    ");
    $avg_order_stmt->execute();
    $avg_order_data = $avg_order_stmt->fetch(PDO::FETCH_ASSOC);
    
    // Initialize arrays for the graph
    $days_of_week = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    $orders_by_day = array_fill_keys($days_of_week, 0);
    $revenue_by_day = array_fill_keys($days_of_week, 0);
    
    // Fill the arrays with actual data
    foreach ($weekly_stats as $stat) {
        $day_name = $stat['day_name'];
        if (isset($orders_by_day[$day_name])) {
            $orders_by_day[$day_name] = (int)$stat['order_count'];
            $revenue_by_day[$day_name] = (float)$stat['day_revenue'];
        }
    }
    
    // Prepare monthly data
    $monthly_labels = [];
    $monthly_orders = [];
    $monthly_revenues = [];
    
    foreach ($monthly_revenue as $month) {
        $monthly_labels[] = $month['month_name'];
        $monthly_orders[] = (int)$month['order_count'];
        $monthly_revenues[] = (float)$month['month_revenue'];
    }
    
    // Calculate trends
    $today_vs_yesterday_orders = 0;
    $today_vs_yesterday_revenue = 0;
    
    if ($yesterday_stats && $yesterday_stats['yesterday_orders'] > 0) {
        $today_vs_yesterday_orders = (($today_stats['today_orders'] - $yesterday_stats['yesterday_orders']) / $yesterday_stats['yesterday_orders']) * 100;
        $today_vs_yesterday_revenue = (($today_stats['today_revenue'] - $yesterday_stats['yesterday_revenue']) / $yesterday_stats['yesterday_revenue']) * 100;
    }
    
    // Convert to JSON for JavaScript
    $orders_by_day_json = json_encode(array_values($orders_by_day));
    $revenue_by_day_json = json_encode(array_values($revenue_by_day));
    $days_json = json_encode($days_of_week);
    $monthly_labels_json = json_encode($monthly_labels);
    $monthly_orders_json = json_encode($monthly_orders);
    $monthly_revenues_json = json_encode($monthly_revenues);
    $status_dist_json = json_encode($status_distribution);
    
    // Assign variables
    $total_orders = $stats_result['total_orders'] ?? 0;
    $pending_orders = $stats_result['pending_orders'] ?? 0;
    $delivered_orders = $stats_result['delivered_orders'] ?? 0;
    $total_revenue = $stats_result['total_revenue'] ?? 0;
    $total_completed_orders = $completed_stats['total_completed_orders'] ?? 0;
    $total_completed_revenue = $completed_stats['total_completed_revenue'] ?? 0;
    $today_orders = $today_stats['today_orders'] ?? 0;
    $today_delivered = $today_stats['today_delivered'] ?? 0;
    $today_revenue = $today_stats['today_revenue'] ?? 0;
    $avg_order_value = $avg_order_data['avg_order_value'] ?? 0;
    
} catch (PDOException $e) {
    $total_orders = 0;
    $pending_orders = 0;
    $delivered_orders = 0;
    $total_revenue = 0;
    $total_completed_orders = 0;
    $total_completed_revenue = 0;
    $today_orders = 0;
    $today_delivered = 0;
    $today_revenue = 0;
    $avg_order_value = 0;
    $today_vs_yesterday_orders = 0;
    $today_vs_yesterday_revenue = 0;
    $orders_by_day_json = json_encode(array_fill(0, 7, 0));
    $revenue_by_day_json = json_encode(array_fill(0, 7, 0));
    $days_json = json_encode(['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']);
    $monthly_labels_json = json_encode([]);
    $monthly_orders_json = json_encode([]);
    $monthly_revenues_json = json_encode([]);
    $status_dist_json = json_encode([]);
    $top_sellers = [];
    $top_customers = [];
    $status_distribution = [];
    error_log("Error fetching stats: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin | Dashboard</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.4.1/dist/css/bootstrap.min.css" crossorigin="anonymous">
    <link rel='stylesheet' href='https://cdn-uicons.flaticon.com/3.0.0/uicons-solid-rounded/css/uicons-solid-rounded.css'>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body {
            margin: 0;
            padding: 0;
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        /* Header Styles */
        .main-header {
            background: white;
            padding: 15px 30px;
            box-shadow: 0 2px 15px rgba(0, 0, 0, 0.08);
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: fixed;
            top: 0;
            left: 220px;
            right: 0;
            z-index: 997;
            height: 80px;
        }

        .header-left {
            display: flex;
            flex-direction: column;
        }

        .page-title {
            font-size: 24px;
            font-weight: 600;
            color: #2c3e50;
            margin: 0;
        }

        .breadcrumb {
            background: none;
            padding: 0;
            margin: 5px 0 0 0;
            font-size: 14px;
            color: #7f8c8d;
        }

        .breadcrumb-item+.breadcrumb-item::before {
            content: "›";
            color: #95a5a6;
        }

        .breadcrumb-item.active {
            color: #e67e22;
            font-weight: 500;
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 25px;
        }

        .user-profile {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 20px;
            border-radius: 25px;
            background: #f8f9fa;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .user-profile:hover {
            background: #f1f2f6;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #e67e22, #f39c12);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 16px;
            box-shadow: 0 3px 6px rgba(44, 62, 80, 0.2);
        }

        .user-info {
            display: flex;
            flex-direction: column;
        }

        .user-name {
            font-weight: 600;
            color: #2c3e50;
            font-size: 15px;
            line-height: 1.2;
        }

        .user-role {
            font-size: 12px;
            color: #7f8c8d;
            line-height: 1.2;
        }

        .notification-bell {
            position: relative;
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .notification-bell:hover {
            background: #f1f2f6;
        }

        .notification-bell i {
            font-size: 20px;
            color: #7f8c8d;
        }

        .notification-count {
            position: absolute;
            top: -5px;
            right: -5px;
            background: #e74c3c;
            color: white;
            font-size: 12px;
            font-weight: 600;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 220px;
            background-color: #050505ff;
            padding-top: 140px;
            height: 100vh;
            overflow-y: auto;
            display: block;
        }

        .logo {
            position: fixed;
            top: 10px;
            left: 25px;
            z-index: 1000;
        }

        .logo img {
            height: 120px;
            width: auto;
        }

        .menu {
            list-style: none;
            width: 100%;
            padding: 0;
            margin: 0;
            padding-top: 30px;
        }

        .menu li {
            width: 100%;
        }

        .menu a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 15px 25px;
            text-decoration: none;
            font-weight: 500;
            color: white;
            transition: 0.3s;
            border-radius: 8px;
            margin: 4px 10px;
        }

        .menu a i {
            font-size: 20px;
            transition: color 0.3s;
        }

        .menu a:hover {
            background-color: orange;
            color: white;
        }

        .menu a.active {
            background-color: orange;
            color: white;
        }

        .main-content {
            margin-left: 220px;
            padding: 25px;
            margin-top: 100px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.08);
            text-align: center;
            transition: transform 0.3s ease;
            position: relative;
            overflow: hidden;
            border: 1px solid #e9ecef;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.12);
        }

        .stat-icon {
            font-size: 40px;
            margin-bottom: 15px;
        }

        .stat-value {
            font-size: 32px;
            font-weight: 700;
            margin-bottom: 5px;
            color: #2c3e50;
        }

        .stat-label {
            font-size: 16px;
            color: #7f8c8d;
            font-weight: 500;
        }

        /* Card color schemes - REMOVED GRADIENT BACKGROUNDS */
        

        
        .trend-indicator {
            position: absolute;
            top: 15px;
            right: 15px;
            font-size: 14px;
            padding: 3px 8px;
            border-radius: 10px;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            gap: 5px;
            border: 1px solid #e9ecef;
        }

        .trend-up {
            color: #4caf50;
        }

        .trend-down {
            color: #f44336;
        }

        .trend-text {
            color: #7f8c8d;
            font-size: 12px;
        }

        .graph-container {
            background: white;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.08);
            margin-bottom: 30px;
            border: 1px solid #e9ecef;
        }

        .graph-title {
            font-size: 20px;
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #f1f2f6;
        }

        .chart-container {
            position: relative;
            height: 300px;
            width: 100%;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .summary-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.08);
            border: 1px solid #e9ecef;
        }

        .summary-title {
            font-size: 18px;
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 1px solid #f1f2f6;
        }

        .status-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 0;
            border-bottom: 1px dashed #eee;
        }

        .status-item:last-child {
            border-bottom: none;
        }

        .status-name {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .status-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
        }

        .status-count {
            font-weight: 600;
            color: #2c3e50;
        }

        .top-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px dashed #eee;
        }

        .top-item:last-child {
            border-bottom: none;
        }

        .top-info {
            display: flex;
            flex-direction: column;
        }

        .top-name {
            font-weight: 600;
            color: #2c3e50;
        }

        .top-meta {
            font-size: 12px;
            color: #7f8c8d;
        }

        .top-value {
            font-weight: 600;
            color: #27ae60;
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #7f8c8d;
        }

        .empty-icon {
            font-size: 48px;
            opacity: 0.3;
            margin-bottom: 15px;
        }
    </style>
</head>

<body>

    <header class="main-header">
        <div class="header-left">
            <h1 class="page-title">Admin Dashboard</h1>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item active">Dashboard Overview</li>
                </ol>
            </nav>
        </div>

        <div class="header-right">
            <div class="notification-bell">
                <i class="fi fi-sr-bell"></i>
                <span class="notification-count"><?= $pending_orders > 0 ? $pending_orders : '0'; ?></span>
            </div>

            <div class="user-profile">
                <div class="user-avatar">
                    A
                </div>
                <div class="user-info">
                    <span class="user-name">Admin</span>
                    <span class="user-role">Administrator</span>
                </div>
            </div>
        </div>
    </header>

    <aside class="sidebar">
        <div class="logo">
            <img src="../customers/img/localeats_logo.png" alt="Logo">
        </div>
        <ul class="menu">
            <li>
                <a href="admin_dashboard.php" class="active">
                    <i class="fi fi-sr-house-chimney"></i>
                    <span>Dashboard</span>
                </a>
            </li>

            <li>
                <a href="admin_assign.php">
                    <i class="fi fi-sr-order-history"></i>
                    <span>Driver Assign</span>
                </a>
            </li>

            <li>
                <a href="permit_approve.php">
                    <i class="fi fi-sr-chart-histogram"></i>
                    <span>Permit</span>
                </a>
            </li>

            <li class="logout">
                <a href="../logout.php">
                    <i class="fi fi-sr-sign-out-alt"></i>
                    <span>Logout</span>
                </a>
            </li>
        </ul>
    </aside>

    <div class="main-content">
        <!-- Display Messages -->
        <?php if (isset($_SESSION['message'])): ?>
            <div class="alert alert-info alert-dismissible fade show" role="alert">
                <?= $_SESSION['message']; ?>
                <?php unset($_SESSION['message']); ?>
                <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card total-orders-card">
                <div class="stat-value"><?= number_format($total_orders); ?></div>
                <div class="stat-label">Total Orders</div>
                
            </div>

            <div class="stat-card completed-orders-card">
                
                <div class="stat-value"><?= number_format($total_completed_orders); ?></div>
                <div class="stat-label">Completed Orders</div>
                
            </div>

            <div class="stat-card revenue-card">
                <div class="stat-value">₱<?= number_format($total_revenue, 2); ?></div>
                <div class="stat-label">Total Revenue</div>
                
            </div>

            <div class="stat-card pending-card">
                <div class="stat-value"><?= number_format($pending_orders); ?></div>
                <div class="stat-label">Pending Orders</div>
                
            </div>

           
        </div>


        <!-- Graphs Section -->
        <div class="row">
            <div class="col-md-6">
                <div class="graph-container">
                    <h3 class="graph-title">Weekly Orders by Day</h3>
                    <div class="chart-container">
                        <canvas id="ordersChart"></canvas>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="graph-container">
                    <h3 class="graph-title">Weekly Revenue by Day</h3>
                    <div class="chart-container">
                        <canvas id="revenueChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/popper.js@1.16.0/dist/umd/popper.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.4.1/dist/js/bootstrap.min.js"></script>
    <script>
        $(document).ready(function() {
            // Auto-dismiss alerts after 5 seconds
            setTimeout(function() {
                $('.alert').alert('close');
            }, 5000);

            // Chart.js configuration
            const days = <?php echo $days_json; ?>;
            const ordersData = <?php echo $orders_by_day_json; ?>;
            const revenueData = <?php echo $revenue_by_day_json; ?>;
            const monthlyLabels = <?php echo $monthly_labels_json; ?>;
            const monthlyOrders = <?php echo $monthly_orders_json; ?>;
            const monthlyRevenues = <?php echo $monthly_revenues_json; ?>;

            // Orders Chart
            const ordersCtx = document.getElementById('ordersChart').getContext('2d');
            const ordersChart = new Chart(ordersCtx, {
                type: 'bar',
                data: {
                    labels: days,
                    datasets: [{
                        label: 'Number of Orders',
                        data: ordersData,
                        backgroundColor: 'rgba(54, 162, 235, 0.7)',
                        borderColor: 'rgba(54, 162, 235, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true,
                            title: {
                                display: true,
                                text: 'Number of Orders'
                            },
                            ticks: {
                                stepSize: 1
                            }
                        },
                        x: {
                            title: {
                                display: true,
                                text: 'Days of the Week'
                            }
                        }
                    },
                    plugins: {
                        legend: {
                            display: true,
                            position: 'top'
                        }
                    }
                }
            });

            // Revenue Chart
            const revenueCtx = document.getElementById('revenueChart').getContext('2d');
            const revenueChart = new Chart(revenueCtx, {
                type: 'line',
                data: {
                    labels: days,
                    datasets: [{
                        label: 'Revenue (₱)',
                        data: revenueData,
                        backgroundColor: 'rgba(255, 99, 132, 0.2)',
                        borderColor: 'rgba(255, 99, 132, 1)',
                        borderWidth: 3,
                        fill: true,
                        tension: 0.4,
                        pointBackgroundColor: 'rgba(255, 99, 132, 1)',
                        pointBorderColor: '#fff',
                        pointBorderWidth: 2,
                        pointRadius: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true,
                            title: {
                                display: true,
                                text: 'Revenue (₱)'
                            },
                            ticks: {
                                callback: function(value) {
                                    return '₱' + value.toLocaleString();
                                }
                            }
                        },
                        x: {
                            title: {
                                display: true,
                                text: 'Days of the Week'
                            }
                        }
                    },
                    plugins: {
                        legend: {
                            display: true,
                            position: 'top'
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return '₱' + context.parsed.y.toLocaleString();
                                }
                            }
                        }
                    }
                }
            });

            // Monthly Chart
            const monthlyCtx = document.getElementById('monthlyChart').getContext('2d');
            const monthlyChart = new Chart(monthlyCtx, {
                type: 'bar',
                data: {
                    labels: monthlyLabels,
                    datasets: [
                        {
                            label: 'Orders',
                            data: monthlyOrders,
                            backgroundColor: 'rgba(54, 162, 235, 0.6)',
                            borderColor: 'rgba(54, 162, 235, 1)',
                            borderWidth: 1,
                            yAxisID: 'y'
                        },
                        {
                            label: 'Revenue',
                            data: monthlyRevenues,
                            backgroundColor: 'rgba(255, 159, 64, 0.6)',
                            borderColor: 'rgba(255, 159, 64, 1)',
                            borderWidth: 1,
                            yAxisID: 'y1'
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            type: 'linear',
                            display: true,
                            position: 'left',
                            title: {
                                display: true,
                                text: 'Number of Orders'
                            },
                            beginAtZero: true
                        },
                        y1: {
                            type: 'linear',
                            display: true,
                            position: 'right',
                            title: {
                                display: true,
                                text: 'Revenue (₱)'
                            },
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return '₱' + value.toLocaleString();
                                }
                            },
                            grid: {
                                drawOnChartArea: false
                            }
                        },
                        x: {
                            title: {
                                display: true,
                                text: 'Month'
                            }
                        }
                    },
                    plugins: {
                        legend: {
                            display: true,
                            position: 'top'
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    let label = context.dataset.label || '';
                                    if (label === 'Revenue') {
                                        label += ': ₱' + context.parsed.y.toLocaleString();
                                    } else {
                                        label += ': ' + context.parsed.y;
                                    }
                                    return label;
                                }
                            }
                        }
                    }
                }
            });
        });
    </script>
</body>
</html>