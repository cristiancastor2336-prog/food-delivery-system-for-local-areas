<?php
session_start();
include('../sellers/seller-php/conn.php'); // Adjust path as needed

if (!isset($_SESSION['user'])) {
    header('location: ../customers/customer_login.php');
    exit();
}

// Make sure user_id is set (you mentioned checking both user and user_id)
if (!isset($_SESSION['user_id'])) {
    header('location: ../customers/customer_login.php');
    exit();
}

// Get driver_id from session (assuming driver_id is stored in session)
$driver_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 0;

// Fetch driver data
try {
    $sql = $conn->prepare("SELECT * FROM `driver` WHERE `driver_id` = ?");
    $sql->execute([$driver_id]);
    $fetch = $sql->fetch(PDO::FETCH_ASSOC);
    
    if (!$fetch) {
        $_SESSION['message'] = "Driver not found. Please login again.";
        header('location: customer_login.php');
        exit();
    }
} catch (PDOException $e) {
    $_SESSION['message'] = "Error fetching driver data: " . $e->getMessage();
    header('location: ../customers/customer_login.php');
    exit();
}

// Fetch statistics for dashboard
try {
    // Get assigned orders count
    $assigned_stmt = $conn->prepare("
        SELECT COUNT(*) as assigned_count 
        FROM food_orderr 
        WHERE driver_id = :driver_id 
        AND status IN ('assigned to driver', 'pick-up', 'out for delivery', 'delivered')
    ");
    $assigned_stmt->bindParam(':driver_id', $driver_id, PDO::PARAM_INT);
    $assigned_stmt->execute();
    $assigned_result = $assigned_stmt->fetch(PDO::FETCH_ASSOC);
    $assigned_orders = $assigned_result['assigned_count'] ?? 0;
    
    // Get completed orders count
    $completed_stmt = $conn->prepare("
        SELECT COUNT(*) as completed_count 
        FROM food_orderr 
        WHERE driver_id = :driver_id 
        AND status = 'completed'
    ");
    $completed_stmt->bindParam(':driver_id', $driver_id, PDO::PARAM_INT);
    $completed_stmt->execute();
    $completed_result = $completed_stmt->fetch(PDO::FETCH_ASSOC);
    $completed_orders = $completed_result['completed_count'] ?? 0;
    
    // Get total unique customers served
    $customers_stmt = $conn->prepare("
        SELECT COUNT(DISTINCT customer_id) as customer_count 
        FROM food_orderr 
        WHERE driver_id = :driver_id 
        AND status = 'completed'
    ");
    $customers_stmt->bindParam(':driver_id', $driver_id, PDO::PARAM_INT);
    $customers_stmt->execute();
    $customers_result = $customers_stmt->fetch(PDO::FETCH_ASSOC);
    $total_customers = $customers_result['customer_count'] ?? 0;
    
    // Get total earnings (if you have a commission or delivery fee system)
    $earnings_stmt = $conn->prepare("
        SELECT SUM(total_price * 0.1) as total_earnings 
        FROM food_orderr 
        WHERE driver_id = :driver_id 
        AND status = 'completed'
    ");
    $earnings_stmt->bindParam(':driver_id', $driver_id, PDO::PARAM_INT);
    $earnings_stmt->execute();
    $earnings_result = $earnings_stmt->fetch(PDO::FETCH_ASSOC);
    $total_earnings = $earnings_result['total_earnings'] ?? 0;
    
    // Get daily completed orders for the last 7 days
    $weekly_stmt = $conn->prepare("
        SELECT 
            DATE(order_date) as order_day,
            COUNT(*) as daily_completed
        FROM food_orderr 
        WHERE driver_id = :driver_id 
            AND status = 'completed'
            AND order_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
        GROUP BY DATE(order_date)
        ORDER BY order_day ASC
    ");
    $weekly_stmt->bindParam(':driver_id', $driver_id, PDO::PARAM_INT);
    $weekly_stmt->execute();
    $weekly_data = $weekly_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format data for chart
    $chart_labels = [];
    $chart_data = [];
    
    // Get last 7 days
    for ($i = 6; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $day_label = date('D', strtotime($date));
        $chart_labels[] = $day_label;
        
        $found = false;
        foreach ($weekly_data as $day) {
            if ($day['order_day'] == $date) {
                $chart_data[] = $day['daily_completed'];
                $found = true;
                break;
            }
        }
        
        if (!$found) {
            $chart_data[] = 0;
        }
    }
    
} catch (PDOException $e) {
    $_SESSION['message'] = "Error fetching dashboard statistics: " . $e->getMessage();
    $assigned_orders = 0;
    $completed_orders = 0;
    $total_customers = 0;
    $total_earnings = 0;
    $chart_labels = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    $chart_data = [0, 0, 0, 0, 0, 0, 0];
}

// Fetch total pending orders for notification count
try {
    $order_count_stmt = $conn->prepare("
        SELECT 
            COUNT(*) as total_orders,
            SUM(CASE WHEN status = 'pick-up' THEN 1 ELSE 0 END) as pending_orders
        FROM food_orderr 
        WHERE driver_id = :driver_id
    ");
    $order_count_stmt->bindParam(':driver_id', $driver_id, PDO::PARAM_INT);
    $order_count_stmt->execute();
    $order_count_result = $order_count_stmt->fetch(PDO::FETCH_ASSOC);
    $total_orders = $order_count_result['total_orders'] ?? 0;
    $pending_orders = $order_count_result['pending_orders'] ?? 0;
} catch (PDOException $e) {
    $total_orders = 0;
    $pending_orders = 0;
    error_log("Error fetching order count: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Driver | Dashboard</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.4.1/dist/css/bootstrap.min.css" crossorigin="anonymous">
  <link rel='stylesheet' href='https://cdn-uicons.flaticon.com/3.0.0/uicons-solid-rounded/css/uicons-solid-rounded.css'>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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

    .breadcrumb-item + .breadcrumb-item::before {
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
      box-shadow: 0 3px 6px rgba(230, 126, 34, 0.2);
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

    .logout a:hover {
      background-color: red;
    }

    /* Simplified Dashboard Cards */
    .dashboard-cards {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 20px;
        margin-bottom: 30px;
    }

    .stat-card {
        background: white;
        border-radius: 8px;
        padding: 20px;
        box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        border: 1px solid #dee2e6;
        text-align: center;
    }

    .stat-card-value {
        font-size: 36px;
        font-weight: 700;
        color: #2c3e50;
        margin: 0;
        line-height: 1;
    }

    .stat-card-label {
        font-size: 14px;
        color: #6c757d;
        margin-top: 8px;
        margin-bottom: 0;
    }

    /* Simple Chart Container */
    .chart-container {
        background: white;
        border-radius: 8px;
        padding: 20px;
        box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        margin-bottom: 30px;
        border: 1px solid #dee2e6;
    }

    .chart-title {
        font-size: 16px;
        font-weight: 600;
        color: #2c3e50;
        margin: 0 0 15px 0;
        padding-bottom: 10px;
        border-bottom: 1px solid #eee;
    }

    .chart-wrapper {
        position: relative;
        height: 250px;
        width: 100%;
    }

    /* Recent Orders */
    .recent-orders {
        background: white;
        border-radius: 8px;
        padding: 20px;
        box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        border: 1px solid #dee2e6;
    }

    .section-title {
        font-size: 16px;
        font-weight: 600;
        color: #2c3e50;
        margin: 0 0 15px 0;
        padding-bottom: 10px;
        border-bottom: 1px solid #eee;
    }

    /* Status Badges */
    .badge {
        padding: 5px 10px;
        border-radius: 4px;
        font-size: 12px;
        font-weight: 600;
    }

    .badge-pending {
        background-color: #fff3cd;
        color: #856404;
    }

    .badge-pick-up {
        background-color: #e8f4fd;
        color: #0a58ca;
    }

    .badge-delivered {
        background-color: #d1e7dd;
        color: #0f5132;
    }

    .badge-completed {
        background-color: #198754;
        color: white;
    }

    /* Table Styles */
    .table-responsive {
        border-radius: 4px;
        overflow: hidden;
        border: 1px solid #dee2e6;
    }

    .table th {
        background-color: #f8f9fa;
        border-bottom: 2px solid #dee2e6;
        font-weight: 600;
        color: #495057;
        font-size: 14px;
        padding: 12px 8px;
    }

    .table td {
        vertical-align: middle;
        border-color: #dee2e6;
        font-size: 14px;
        padding: 12px 8px;
    }

    /* Alert Styles */
    .alert {
        margin: 0 0 20px 0;
        padding: 12px 15px;
        border-radius: 4px;
        font-size: 14px;
    }

    .alert-info {
        background-color: #d1ecf1;
        border-color: #bee5eb;
        color: #0c5460;
    }

    /* Empty State */
    .empty-state {
        text-align: center;
        padding: 30px 15px;
        color: #6c757d;
    }

    .empty-state i {
        font-size: 36px;
        margin-bottom: 10px;
        color: #dee2e6;
    }

    /* Responsive */
    @media (max-width: 768px) {
        .dashboard-cards {
            grid-template-columns: 1fr;
        }
        
        .main-header {
            left: 0;
            padding: 15px;
        }
        
        .sidebar {
            transform: translateX(-100%);
        }
        
        .main-content {
            margin-left: 0;
            padding: 15px;
            margin-top: 80px;
        }
        
        .stat-card-value {
            font-size: 28px;
        }
        
        .chart-wrapper {
            height: 200px;
        }
    }
  </style>
</head>
<body>

    <header class="main-header">
      <div class="header-left">
        <h1 class="page-title">Driver Dashboard</h1>
        <nav aria-label="breadcrumb">
          <ol class="breadcrumb">
            <li class="breadcrumb-item active">Dashboard</li>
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
            <?php echo strtoupper(substr($fetch['driver_first'], 0, 1)); ?>
          </div>
          <div class="user-info">
            <span class="user-name"><?php echo htmlspecialchars($fetch['driver_first'] . ' ' . $fetch['driver_last']); ?></span>
            <span class="user-role">Driver</span>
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
            <a href="#" class="active">
                <i class="fi fi-sr-house-chimney"></i>
                <span>Dashboard</span>
            </a>
        </li>

        <li>
            <a href="driver_assign.php">
              <i class="fi fi-sr-order-history"></i>
              <span>Assign</span>
            </a>
        </li>

        <li>
            <a href="driver_profile.php">
              <i class="fi fi-sr-user"></i>
              <span>Profile</span>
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
                <?php
                echo $_SESSION['message'];
                unset($_SESSION['message']);
                ?>
                <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
        <?php endif; ?>

        <!-- Statistics Cards - Simple Design -->
        <div class="dashboard-cards">
            <!-- Assigned Orders Card -->
            <div class="stat-card">
                <div class="stat-card-value"><?php echo $assigned_orders; ?></div>
                <div class="stat-card-label">Assigned Orders</div>
            </div>

            <!-- Completed Orders Card -->
            <div class="stat-card">
                <div class="stat-card-value"><?php echo $completed_orders; ?></div>
                <div class="stat-card-label">Completed Orders</div>
            </div>

            <!-- Total Customers Card -->
            <div class="stat-card">
                <div class="stat-card-value"><?php echo $total_customers; ?></div>
                <div class="stat-card-label">Customers Served</div>
            </div>

            <!-- Total Earnings Card -->
            <!--  -->
        </div>

        <!-- Chart Section -->
        <div class="chart-container">
            <h3 class="chart-title">Weekly Completed Orders</h3>
            <div class="chart-wrapper">
                <canvas id="deliveryChart"></canvas>
            </div>
        </div>

        <!-- Recent Assigned Orders -->

    </div>

    <script src="https://code.jquery.com/jquery-3.4.1.slim.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/popper.js@1.16.0/dist/umd/popper.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.4.1/dist/js/bootstrap.min.js"></script>
    <script>
        // Chart.js Implementation
        document.addEventListener('DOMContentLoaded', function() {
            const ctx = document.getElementById('deliveryChart').getContext('2d');
            const deliveryChart = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: <?php echo json_encode($chart_labels); ?>,
                    datasets: [{
                        label: 'Completed Orders',
                        data: <?php echo json_encode($chart_data); ?>,
                        backgroundColor: 'rgba(230, 126, 34, 0.7)',
                        borderColor: 'rgba(230, 126, 34, 1)',
                        borderWidth: 1,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: {
                                color: 'rgba(0,0,0,0.05)'
                            },
                            ticks: {
                                stepSize: 1,
                                precision: 0
                            }
                        },
                        x: {
                            grid: {
                                display: false
                            }
                        }
                    }
                }
            });

            // Notification bell click
            $('.notification-bell').click(function() {
                alert('You have <?= $pending_orders; ?> order(s) with status "Pick-up"');
            });

            // Auto-refresh page every 30 seconds to update stats
            setInterval(function() {
                location.reload();
            }, 30000);
        });
    </script>
</body>
</html>