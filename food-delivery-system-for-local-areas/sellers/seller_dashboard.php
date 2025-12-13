<?php
session_start();
include('seller-php/conn.php'); // Adjust path as needed

if (!isset($_SESSION['user'])) {
    header('location: ../customers/customer_login.php');
    exit();
}

// Make sure user_id is set (you mentioned checking both user and user_id)
if (!isset($_SESSION['user_id'])) {
    header('location: ../customers/customer_login.php');
    exit();
}

// Get seller_id from session (assuming seller_id is stored in session)
$seller_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 0;

// Fetch seller data
try {
    $sql = $conn->prepare("SELECT * FROM `seller` WHERE `seller_id` = ?");
    $sql->execute([$seller_id]);
    $fetch = $sql->fetch(PDO::FETCH_ASSOC);
    
    if (!$fetch) {
        $_SESSION['message'] = "Seller not found. Please login again.";
        header('location: customer_login.php');
        exit();
    }
} catch (PDOException $e) {
    $_SESSION['message'] = "Error fetching seller data: " . $e->getMessage();
    header('location: ../customers/customer_login.php');
    exit();
}

// Fetch menu items from database for this specific seller only
try {
    $stmt = $conn->prepare("SELECT * FROM menu WHERE seller_id = :seller_id ORDER BY menu_id DESC");
    $stmt->bindParam(':seller_id', $seller_id, PDO::PARAM_INT);
    $stmt->execute();
    $menu_items = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $menu_items = [];
    $_SESSION['message'] = "Error fetching menu items: " . $e->getMessage();
}

// Fetch total pending orders for notification count
try {
    $order_stmt = $conn->prepare("SELECT COUNT(*) as total_orders FROM food_orderr WHERE seller_id = :seller_id AND status IN ('pending', 'processing')");
    $order_stmt->bindParam(':seller_id', $seller_id, PDO::PARAM_INT);
    $order_stmt->execute();
    $order_result = $order_stmt->fetch(PDO::FETCH_ASSOC);
    $total_orders = $order_result['total_orders'] ?? 0;
} catch (PDOException $e) {
    $total_orders = 0;
    error_log("Error fetching order count: " . $e->getMessage());
}

// Fetch income data for the last 30 days (line chart) - Using food_orderr table
try {
    $income_stmt = $conn->prepare("
        SELECT 
            DATE(order_date) as date,
            SUM(total_price) as daily_income
        FROM food_orderr 
        WHERE seller_id = :seller_id 
            AND status = 'completed'
            AND order_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        GROUP BY DATE(order_date)
        ORDER BY date
    ");
    $income_stmt->bindParam(':seller_id', $seller_id, PDO::PARAM_INT);
    $income_stmt->execute();
    $income_data = $income_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Prepare data for chart
    $income_dates = [];
    $income_amounts = [];
    foreach ($income_data as $row) {
        $income_dates[] = date('M j', strtotime($row['date']));
        $income_amounts[] = (float)$row['daily_income'];
    }
    
    // If no data, create default empty arrays
    if (empty($income_dates)) {
        $income_dates = ['No data'];
        $income_amounts = [0];
    }
} catch (PDOException $e) {
    $income_dates = ['Error'];
    $income_amounts = [0];
    error_log("Error fetching income data: " . $e->getMessage());
}

// Fetch top ordered foods (bar chart) - Using food_orderr table
try {
    $top_foods_stmt = $conn->prepare("
        SELECT 
            item_name,
            SUM(quantity) as total_quantity
        FROM food_orderr 
        WHERE seller_id = :seller_id 
            AND status = 'completed'
            AND order_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        GROUP BY item_name
        ORDER BY total_quantity DESC
        LIMIT 10
    ");
    $top_foods_stmt->bindParam(':seller_id', $seller_id, PDO::PARAM_INT);
    $top_foods_stmt->execute();
    $top_foods_data = $top_foods_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Prepare data for chart
    $food_names = [];
    $food_quantities = [];
    foreach ($top_foods_data as $row) {
        $food_names[] = htmlspecialchars($row['item_name']);
        $food_quantities[] = (int)$row['total_quantity'];
    }
    
    // If no data, create default empty arrays
    if (empty($food_names)) {
        $food_names = ['No data'];
        $food_quantities = [0];
    }
} catch (PDOException $e) {
    $food_names = ['Error'];
    $food_quantities = [0];
    error_log("Error fetching top foods data: " . $e->getMessage());
}

// Fetch summary statistics - Using food_orderr table
try {
    $summary_stmt = $conn->prepare("
        SELECT 
            SUM(CASE WHEN status = 'completed' THEN total_price ELSE 0 END) as total_income,
            COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_orders,
            COUNT(CASE WHEN status = 'processing' THEN 1 END) as pending_orders2,
            COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_orders,
            COUNT(*) as total_orders_count
        FROM food_orderr
        WHERE seller_id = :seller_id
    ");
    $summary_stmt->bindParam(':seller_id', $seller_id, PDO::PARAM_INT);
    $summary_stmt->execute();
    $summary = $summary_stmt->fetch(PDO::FETCH_ASSOC);
    
    $total_income = $summary['total_income'] ?? 0;
    $pending_orders = ($summary['pending_orders'] ?? 0) + ($summary['pending_orders2'] ?? 0);
    $completed_orders = $summary['completed_orders'] ?? 0;
    $total_orders_count = $summary['total_orders_count'] ?? 0;
} catch (PDOException $e) {
    $total_income = 0;
    $pending_orders = 0;
    $completed_orders = 0;
    $total_orders_count = 0;
    error_log("Error fetching summary data: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Seller | Dashboard</title>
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

    .logout a:hover {
      background-color: red;
      color: white;
    }

    .main-content {
      margin-left: 220px;
      padding: 110px 25px 25px 25px;
    }

    .topbar {
      margin-bottom: 20px;
    }

    .topbar h4 {
      margin: 0;
      font-weight: 600;
    }

    /* Stats Cards */
    .stats-container {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
      gap: 20px;
      margin-bottom: 30px;
    }

    .stat-card {
      background: white;
      border-radius: 12px;
      padding: 25px;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
      transition: transform 0.3s ease, box-shadow 0.3s ease;
      display: flex;
      align-items: center;
      align-content: center;
      justify-content: center;
      text-align: center;
      gap: 20px;
    }

    .stat-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 6px 16px rgba(0, 0, 0, 0.12);
    }

    .stat-icon {
      width: 60px;
      height: 60px;
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 24px;
      color: white;
    }

    .stat-icon.income {
      background: linear-gradient(135deg, #4CAF50, #2E7D32);
    }

    .stat-icon.orders {
      background: linear-gradient(135deg, #2196F3, #0D47A1);
    }

    .stat-icon.pending {
      background: linear-gradient(135deg, #FF9800, #E65100);
    }

    .stat-icon.completed {
      background: linear-gradient(135deg, #9C27B0, #6A1B9A);
    }

    .stat-info {
      flex: 1;
    }

    .stat-title {
      font-size: 14px;
      color: #7f8c8d;
      margin-bottom: 5px;
    }

    .stat-value {
      font-size: 24px;
      font-weight: 700;
      color: #2c3e50;
    }

    .stat-change {
      font-size: 12px;
      color: #4CAF50;
      display: flex;
      align-items: center;
      text-align: center;
      justify-content: center;
      gap: 4px;
    }

    /* Charts Section */
    .charts-container {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 25px;
      margin-bottom: 30px;
    }

    @media (max-width: 1200px) {
      .charts-container {
        grid-template-columns: 1fr;
      }
    }

    .chart-card {
      background: white;
      border-radius: 12px;
      padding: 25px;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    }

    .chart-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 20px;
    }

    .chart-title {
      font-size: 18px;
      font-weight: 600;
      color: #2c3e50;
      margin: 0;
    }

    .chart-subtitle {
      font-size: 14px;
      color: #7f8c8d;
    }

    .chart-period {
      display: flex;
      gap: 10px;
      align-items: center;
    }

    .period-btn {
      padding: 6px 12px;
      border: 1px solid #e0e0e0;
      border-radius: 6px;
      background: white;
      color: #666;
      cursor: pointer;
      font-size: 13px;
      transition: all 0.3s ease;
    }

    .period-btn:hover {
      background: #f5f5f5;
    }

    .period-btn.active {
      background: #e67e22;
      color: white;
      border-color: #e67e22;
    }

    .chart-wrapper {
      position: relative;
      height: 300px;
      width: 100%;
    }

    /* Recent Orders */
    .recent-orders {
      background: white;
      border-radius: 12px;
      padding: 25px;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    }

    .section-title {
      font-size: 18px;
      font-weight: 600;
      color: #2c3e50;
      margin-bottom: 20px;
    }

    .orders-table {
      width: 100%;
      border-collapse: collapse;
    }

    .orders-table th {
      text-align: left;
      padding: 15px;
      border-bottom: 2px solid #f0f0f0;
      color: #7f8c8d;
      font-weight: 600;
      font-size: 14px;
    }

    .orders-table td {
      padding: 15px;
      border-bottom: 1px solid #f0f0f0;
      color: #2c3e50;
    }

    .status-badge {
      padding: 6px 12px;
      border-radius: 20px;
      font-size: 12px;
      font-weight: 600;
      display: inline-block;
    }

    .status-pending {
      background: #FFF3E0;
      color: #E65100;
    }

    .status-completed {
      background: #E8F5E9;
      color: #2E7D32;
    }

    .status-processing {
      background: #E3F2FD;
      color: #1565C0;
    }

    .no-data {
      text-align: center;
      padding: 40px;
      color: #7f8c8d;
      font-style: italic;
    }
  </style>
</head>
<body>
    <header class="main-header">
      <div class="header-left">
        <h1 class="page-title">Dashboard</h1>
        <nav aria-label="breadcrumb">
          <ol class="breadcrumb">
            <li class="breadcrumb-item active">Home</li>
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
            <?php echo strtoupper(substr($fetch['seller_first'], 0, 1)); ?>
          </div>
          <div class="user-info">
            <span class="user-name"><?php echo htmlspecialchars($fetch['seller_first'] . ' ' . $fetch['seller_last']); ?></span>
            <span class="user-role">Seller</span>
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
            <div class="menu-icon"><i class="fi fi-sr-house-chimney"></i></div>
            <div class="menu-text">Dashboard</div>
            </a>
        </li>

        <li>
            <a href="order.php">
            <div class="menu-icon"><i class="fi fi-sr-order-history"></i></div>
            <div class="menu-text">Orders</div>
            </a>
        </li>

        <li>
            <a href="menu.php">
            <div class="menu-icon"><i class="fi fi-sr-menu-food"></i></i></div>
            <div class="menu-text">Menu</div>
            </a>
        </li>
        <li>
            <a href="seller_profile.php">
            <div class="menu-icon"><i class="fi fi-sr-user"></i></div>
            <div class="menu-text">Profile</div>
            </a>
        </li>

        <li class="logout">
            <a href="../logout.php">
            <div class="menu-icon"><i class="fi fi-sr-user-logout"></i></div>
            <div class="menu-text">Logout</div>
            </a>
        </li>
        
        </ul>
    </aside>

    <div class="main-content">

        <!-- Stats Cards -->
        <div class="stats-container">
            <div class="stat-card">
                <div class="stat-info">
                    <div class="stat-title">Total Income</div>
                    <div class="stat-value">₱<?php echo number_format($total_income, 2); ?></div>
                    <div class="stat-change">
                    </div>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-info">
                    <div class="stat-title">Total Orders</div>
                    <div class="stat-value"><?php echo number_format($total_orders_count); ?></div>
                    <div class="stat-change">
                    </div>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-info">
                    <div class="stat-title">Pending Orders</div>
                    <div class="stat-value"><?php echo number_format($pending_orders); ?></div>
                    <div class="stat-change">
                        <i class="fi fi-sr-alert"></i>
                    </div>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-info">
                    <div class="stat-title">Completed Orders</div>
                    <div class="stat-value"><?php echo number_format($completed_orders); ?></div>
                    <div class="stat-change">
                        <i class="fi fi-sr-trend-up"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Section -->
        <div class="charts-container">
            <!-- Income Line Chart -->
            <div class="chart-card">
                <div class="chart-header">
                    <div>
                        <h3 class="chart-title">Income Overview</h3>
                        <div class="chart-subtitle">Last 30 days income trend</div>
                    </div>
                    <div class="chart-period">
                        <button class="period-btn active" onclick="changePeriod('30d')">30D</button>
                        <button class="period-btn" onclick="changePeriod('7d')">7D</button>
                        <button class="period-btn" onclick="changePeriod('90d')">90D</button>
                    </div>
                </div>
                <div class="chart-wrapper">
                    <canvas id="incomeChart"></canvas>
                </div>
            </div>

            <!-- Top Foods Bar Chart -->
            <div class="chart-card">
                <div class="chart-header">
                    <div>
                        <h3 class="chart-title">Top Ordered Foods</h3>
                        <div class="chart-subtitle">Most popular items (Last 30 days)</div>
                    </div>
                </div>
                <div class="chart-wrapper">
                    <canvas id="topFoodsChart"></canvas>
                </div>
            </div>
        </div>        
    </div>

    <script src="https://code.jquery.com/jquery-3.4.1.slim.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/popper.js@1.16.0/dist/umd/popper.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.4.1/dist/js/bootstrap.min.js"></script>
    
    <script>
        // Income Line Chart
        const incomeCtx = document.getElementById('incomeChart').getContext('2d');
        const incomeChart = new Chart(incomeCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode($income_dates); ?>,
                datasets: [{
                    label: 'Daily Income (₱)',
                    data: <?php echo json_encode($income_amounts); ?>,
                    borderColor: '#4CAF50',
                    backgroundColor: 'rgba(76, 175, 80, 0.1)',
                    borderWidth: 3,
                    fill: true,
                    tension: 0.4,
                    pointBackgroundColor: '#4CAF50',
                    pointBorderColor: '#ffffff',
                    pointBorderWidth: 2,
                    pointRadius: 4,
                    pointHoverRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top',
                    },
                    tooltip: {
                        mode: 'index',
                        intersect: false,
                        callbacks: {
                            label: function(context) {
                                return '₱' + context.parsed.y.toFixed(2);
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: {
                            color: 'rgba(0, 0, 0, 0.05)'
                        },
                        ticks: {
                            callback: function(value) {
                                return '₱' + value.toLocaleString();
                            }
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                },
                interaction: {
                    intersect: false,
                    mode: 'nearest'
                }
            }
        });

        // Top Foods Bar Chart
        const topFoodsCtx = document.getElementById('topFoodsChart').getContext('2d');
        const topFoodsChart = new Chart(topFoodsCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($food_names); ?>,
                datasets: [{
                    label: 'Quantity Ordered',
                    data: <?php echo json_encode($food_quantities); ?>,
                    backgroundColor: 'rgba(230, 126, 34, 0.8)',
                    borderColor: 'rgba(230, 126, 34, 1)',
                    borderWidth: 1,
                    borderRadius: 6,
                    hoverBackgroundColor: 'rgba(230, 126, 34, 1)'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top',
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: {
                            color: 'rgba(0, 0, 0, 0.05)'
                        },
                        ticks: {
                            precision: 0
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        },
                        ticks: {
                            maxRotation: 45,
                            minRotation: 0
                        }
                    }
                },
                indexAxis: 'x' // Vertical bars (default)
            }
        });

        // Period change function for income chart
        function changePeriod(period) {
            // Update active button
            document.querySelectorAll('.period-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            event.target.classList.add('active');
            
            // Here you would typically make an AJAX call to fetch new data
            // For now, we'll just show an alert with the selected period
            console.log('Period changed to:', period);
            
            // Example of what you could do:
            // fetch('get_income_data.php?period=' + period + '&seller_id=<?php echo $seller_id; ?>')
            // .then(response => response.json())
            // .then(data => {
            //     incomeChart.data.labels = data.dates;
            //     incomeChart.data.datasets[0].data = data.amounts;
            //     incomeChart.update();
            // });
        }

        // Auto-refresh charts every 5 minutes
        setInterval(() => {
            // You can implement auto-refresh logic here
            // incomeChart.update();
            // topFoodsChart.update();
        }, 300000);
    </script>
</body>
</html>