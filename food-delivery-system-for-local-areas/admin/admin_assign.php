<?php
session_start();
include('../sellers/seller-php/conn.php'); // Adjust path as needed

// Get admin_id from session (assuming admin_id is stored in session)
$admin_id = $_SESSION['admin_id'] ?? null;

// Fetch all orders that need driver assignment (pending/processing orders without driver)
try {
    $order_stmt = $conn->prepare("
        SELECT o.*, 
               c.customerfirst, c.customerlast, c.customeremail,
               m.food_name as menu_item_name,
               s.seller_first, s.seller_last, s.shop_name,
               d.driver_first, d.driver_last
        FROM food_orderr o
        LEFT JOIN customerr c ON o.customer_id = c.customer_id
        LEFT JOIN menu m ON o.menu_id = m.menu_id
        LEFT JOIN seller s ON o.seller_id = s.seller_id
        LEFT JOIN driver d ON o.driver_id = d.driver_id
        WHERE o.status IN ('pending', 'processing', 'preparing')
        ORDER BY o.order_date DESC
    ");
    $order_stmt->execute();
    $orders = $order_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $orders = [];
    $_SESSION['message'] = "Error fetching orders: " . $e->getMessage();
}

// Fetch all registered drivers
try {
    $driver_stmt = $conn->prepare("
        SELECT driver_id, driver_first, driver_last, driver_email
        FROM driver 
        ORDER BY driver_first ASC
    ");
    $driver_stmt->execute();
    $drivers = $driver_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $drivers = [];
    $_SESSION['message'] = "Error fetching drivers: " . $e->getMessage();
}

// Process assign driver if form submitted
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['assign_driver'])) {
    $order_id = $_POST['order_id'];
    $driver_id = $_POST['driver_id'];
    
    // Validate inputs
    if (empty($order_id) || empty($driver_id)) {
        $_SESSION['message'] = "Please select both order and driver.";
    } else {
        try {
            // Check if driver already assigned to another active order
            $check_driver_stmt = $conn->prepare("
                SELECT COUNT(*) as active_assignments 
                FROM food_orderr 
                WHERE driver_id = :driver_id 
                AND status IN ('pending', 'processing', 'preparing', 'pick-up')
                AND order_id != :order_id
            ");
            $check_driver_stmt->bindParam(':driver_id', $driver_id, PDO::PARAM_INT);
            $check_driver_stmt->bindParam(':order_id', $order_id, PDO::PARAM_INT);
            $check_driver_stmt->execute();
            $driver_check = $check_driver_stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($driver_check['active_assignments'] > 0) {
                $_SESSION['message'] = "This driver is already assigned to an active order. Please select another driver.";
            } else {
                // Start transaction
                $conn->beginTransaction();
                
                // Get current status before update
                $status_stmt = $conn->prepare("SELECT status FROM food_orderr WHERE order_id = :order_id");
                $status_stmt->bindParam(':order_id', $order_id, PDO::PARAM_INT);
                $status_stmt->execute();
                $current_status = $status_stmt->fetchColumn();
                
                // Update order with driver assignment WITHOUT changing status
                $assign_stmt = $conn->prepare("
                    UPDATE food_orderr 
                    SET driver_id = :driver_id
                    WHERE order_id = :order_id
                ");
                $assign_stmt->bindParam(':driver_id', $driver_id, PDO::PARAM_INT);
                $assign_stmt->bindParam(':order_id', $order_id, PDO::PARAM_INT);
                
                if ($assign_stmt->execute()) {
                    $conn->commit();
                    $_SESSION['message'] = "Driver assigned successfully! Order status remains as '" . ucfirst($current_status) . "'.";
                    
                    // Log the assignment
                    if ($admin_id) {
                        try {
                            $log_stmt = $conn->prepare("
                                INSERT INTO assignment_logs (order_id, driver_id, admin_id, assigned_time)
                                VALUES (?, ?, ?, NOW())
                            ");
                            $log_stmt->execute([$order_id, $driver_id, $admin_id]);
                        } catch (PDOException $e) {
                            // Log error but don't stop the process
                            error_log("Error logging assignment: " . $e->getMessage());
                        }
                    }
                    
                    // Refresh page to show updated data
                    header("Location: " . $_SERVER['PHP_SELF']);
                    exit();
                } else {
                    $conn->rollBack();
                    $_SESSION['message'] = "Error assigning driver. Please try again.";
                }
            }
        } catch (PDOException $e) {
            $conn->rollBack();
            $_SESSION['message'] = "Error assigning driver: " . $e->getMessage();
        }
    }
}

// Process unassign driver if form submitted
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['unassign_driver'])) {
    $order_id = $_POST['order_id'];
    $driver_id = $_POST['driver_id'];
    
    try {
        $conn->beginTransaction();
        
        // Remove driver from order
        $unassign_stmt = $conn->prepare("
            UPDATE food_orderr 
            SET driver_id = NULL
            WHERE order_id = :order_id AND driver_id = :driver_id
        ");
        $unassign_stmt->bindParam(':order_id', $order_id, PDO::PARAM_INT);
        $unassign_stmt->bindParam(':driver_id', $driver_id, PDO::PARAM_INT);
        
        if ($unassign_stmt->execute()) {
            $conn->commit();
            $_SESSION['message'] = "Driver unassigned successfully!";
            
            // Log the unassignment
            if ($admin_id) {
                try {
                    $log_stmt = $conn->prepare("
                        INSERT INTO assignment_logs (order_id, driver_id, admin_id, action, assigned_time)
                        VALUES (?, ?, ?, 'unassigned', NOW())
                    ");
                    $log_stmt->execute([$order_id, $driver_id, $admin_id]);
                } catch (PDOException $e) {
                    error_log("Error logging unassignment: " . $e->getMessage());
                }
            }
            
            header("Location: " . $_SERVER['PHP_SELF']);
            exit();
        } else {
            $conn->rollBack();
            $_SESSION['message'] = "Error unassigning driver. Please try again.";
        }
    } catch (PDOException $e) {
        $conn->rollBack();
        $_SESSION['message'] = "Error unassigning driver: " . $e->getMessage();
    }
}

// Fetch statistics for dashboard
try {
    $stats_stmt = $conn->prepare("
        SELECT 
            COUNT(*) as total_orders,
            SUM(CASE WHEN status IN ('pending', 'processing', 'preparing') AND driver_id IS NULL THEN 1 ELSE 0 END) as orders_needing_driver,
            SUM(CASE WHEN status IN ('pick-up') THEN 1 ELSE 0 END) as orders_in_transit,
            SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered_orders
        FROM food_orderr 
    ");
    $stats_stmt->execute();
    $stats_result = $stats_stmt->fetch(PDO::FETCH_ASSOC);
    
    $total_orders = $stats_result['total_orders'] ?? 0;
    $orders_needing_driver = $stats_result['orders_needing_driver'] ?? 0;
    $orders_in_transit = $stats_result['orders_in_transit'] ?? 0;
    $delivered_orders = $stats_result['delivered_orders'] ?? 0;
    
    // Count total drivers
    $driver_count_stmt = $conn->prepare("SELECT COUNT(*) as total_drivers FROM driver");
    $driver_count_stmt->execute();
    $driver_count = $driver_count_stmt->fetch(PDO::FETCH_ASSOC);
    $total_drivers = $driver_count['total_drivers'] ?? 0;
    
} catch (PDOException $e) {
    $total_orders = $orders_needing_driver = $orders_in_transit = $delivered_orders = $total_drivers = 0;
    error_log("Error fetching stats: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin | Driver Assignment</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.4.1/dist/css/bootstrap.min.css" crossorigin="anonymous">
    <link rel='stylesheet' href='https://cdn-uicons.flaticon.com/3.0.0/uicons-solid-rounded/css/uicons-solid-rounded.css'>
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/jquery.dataTables.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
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

        /* Table Styles */
        .table {
            background-color: transparent !important;
        }

        .table th {
            font-weight: 600;
            color: #495057;
            padding: 15px;
        }

        .table td {
            padding: 15px;
            vertical-align: middle;
        }

        .table-bordered {
            border: 1px solid #dee2e6;
        }

        .table-bordered th,
        .table-bordered td {
            border: 1px solid #dee2e6;
        }

        .text-center {
            text-align: center !important;
        }

        .align-middle {
            vertical-align: middle !important;
        }

        .title-head {
            background-color: #F2F2F2 !important;
        }

        /* Status Badges */
        .badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .badge-pending {
            background-color: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }

        .badge-processing {
            background-color: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }

        .badge-preparing {
            background-color: #e8f4fd;
            color: #0a58ca;
            border: 1px solid #b6d4fe;
        }

        .badge-pick-up {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .badge-delivered {
            background-color: #d1e7dd;
            color: #0f5132;
            border: 1px solid #badbcc;
        }

        .badge-cancelled {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        /* Action buttons */
        .action-btn {
            padding: 6px 15px;
            font-size: 14px;
            border-radius: 5px;
        }

        .btn-assign {
            background-color: #28a745;
            color: white;
            border: none;
        }

        .btn-assign:hover {
            background-color: #218838;
            color: white;
        }

        .btn-unassign {
            background-color: #dc3545;
            color: white;
            border: none;
        }

        .btn-unassign:hover {
            background-color: #c82333;
            color: white;
        }

        .btn-outline-primary {
            color: #007bff;
            border-color: #007bff;
        }

        .btn-outline-primary:hover {
            color: #fff;
            background-color: #007bff;
            border-color: #007bff;
        }

        /* Modal Styles */
        .modal-content {
            border-radius: 10px;
            border: none;
        }

        .modal-header {
            background-color: #f8f9fa;
            border-bottom: 1px solid #e9ecef;
            border-radius: 10px 10px 0 0;
            padding: 15px 20px;
        }

        .modal-body {
            padding: 20px;
        }

        .modal-footer {
            border-top: 1px solid #e9ecef;
            padding: 15px 20px;
        }

        .status-select {
            width: 100%;
            border: 2px solid #ddd;
            border-radius: 8px;
            background: white;
            font-size: 16px;
            transition: border-color 0.3s;
            margin-bottom: 15px;
        }

        .status-select:focus {
            border-color: #e67e22;
            outline: none;
            box-shadow: 0 0 0 0.2rem rgba(230, 126, 34, 0.25);
        }

        /* Alert Styles */
        .alert {
            margin: 10px 0;
            padding: 10px;
            border-radius: 5px;
        }

        .alert-info {
            background-color: #d1ecf1;
            border-color: #bee5eb;
            color: #0c5460;
        }

        .alert-error {
            background-color: #f8d7da;
            border-color: #f5c6cb;
            color: #721c24;
        }

        /* Card Styles */
        .card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.08);
        }

        .card-header {
            background-color: transparent;
            border-bottom: 1px solid #e9ecef;
            padding: 15px 0;
            margin-bottom: 20px;
        }

        .card-title {
            font-size: 18px;
            font-weight: 600;
            color: #2c3e50;
            margin: 0;
        }

        /* Update Status Icon Button */
        .update-status-btn {
            background: none;
            border: none;
            color: #6c757d;
            font-size: 18px;
            cursor: pointer;
            padding: 5px 10px;
            transition: all 0.3s ease;
            border-radius: 4px;
        }

        .update-status-btn:hover {
            color: #e67e22;
            background-color: #f8f9fa;
        }

        .update-status-btn:disabled {
            color: #ccc;
            cursor: not-allowed;
        }

        .update-status-btn:disabled:hover {
            background: none;
            color: #ccc;
        }
    </style>
</head>

<body>

    <header class="main-header">
        <div class="header-left">
            <h1 class="page-title">Driver Assignment</h1>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="admin_dashboard.php">Dashboard</a></li>
                    <li class="breadcrumb-item active">Driver Assignment</li>
                </ol>
            </nav>
        </div>

        <div class="header-right">
            <div class="notification-bell" onclick="window.location.href='admin_dashboard.php'">
                <i class="fi fi-sr-bell"></i>
                <span class="notification-count"><?= $orders_needing_driver > 0 ? $orders_needing_driver : '0'; ?></span>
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
                <a href="admin_dashboard.php">
                    <i class="fi fi-sr-house-chimney"></i>
                    <span>Dashboard</span>
                </a>
            </li>

            <li>
                <a href="" class="active">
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
                <?php
                echo $_SESSION['message'];
                unset($_SESSION['message']);
                ?>
                <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
        <?php endif; ?>

        <!-- Orders Needing Driver Assignment -->
        <div class="card">
            <div class="table-responsive">
                <table class="table table-bordered text-center align-middle">
                    <thead class="title-head">
                        <tr>
                            <th>Order ID</th>
                            <th>Customer</th>
                            <th>Food Item</th>
                            <th>Seller/Shop</th>
                            <th>Order Date</th>
                            <th>Status</th>
                            <th>Current Driver</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($orders)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-4">
                                    <div class="text-muted">
                                        <i class="fi fi-sr-shopping-cart" style="font-size: 48px;"></i>
                                        <p class="mt-2">No orders need driver assignment at the moment.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($orders as $order): ?>
                                <tr>
                                    <td><?= htmlspecialchars($order['order_id']); ?></td>
                                    <td>
                                        <strong><?= htmlspecialchars($order['customerfirst'] . ' ' . $order['customerlast']); ?></strong><br>
                                    </td>
                                    <td><?= htmlspecialchars($order['menu_item_name']); ?></td>
                                    <td>
                                        <?= htmlspecialchars($order['seller_first'] . ' ' . $order['seller_last']); ?><br>
                                    </td>
                                    <td><?= date('M d, Y h:i A', strtotime($order['order_date'])); ?></td>
                                    <td>
                                        <?php
                                        $status_class = 'badge-';
                                        switch (strtolower($order['status'])) {
                                            case 'pending':
                                                $status_class .= 'pending';
                                                break;
                                            case 'processing':
                                                $status_class .= 'processing';
                                                break;
                                            case 'preparing':
                                                $status_class .= 'preparing';
                                                break;
                                            case 'pick-up':
                                                $status_class .= 'pick-up';
                                                break;
                                            case 'delivered':
                                                $status_class .= 'delivered';
                                                break;
                                            case 'cancelled':
                                                $status_class .= 'cancelled';
                                                break;
                                            default:
                                                $status_class .= 'pending';
                                        }
                                        ?>
                                        <span class="badge <?= $status_class; ?>">
                                            <?= ucfirst($order['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if (!empty($order['driver_first'])): ?>
                                            <?= htmlspecialchars($order['driver_first'] . ' ' . $order['driver_last']); ?>
                                        <?php else: ?>
                                            <span class="text-danger">Not Assigned</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (empty($order['driver_id'])): ?>
                                            <button type="button" class="btn btn-assign action-btn" data-toggle="modal" data-target="#assignDriverModal" 
                                                    data-order-id="<?= $order['order_id']; ?>"
                                                    data-customer-name="<?= htmlspecialchars($order['customerfirst'] . ' ' . $order['customerlast']); ?>"
                                                    data-food-item="<?= htmlspecialchars($order['menu_item_name']); ?>"
                                                    data-order-status="<?= htmlspecialchars($order['status']); ?>">
                                                <i class="fas fa-user-plus"></i> Assign Driver
                                            </button>
                                        <?php else: ?>
                                            <form method="POST" style="display: inline-block;">
                                                <input type="hidden" name="order_id" value="<?= $order['order_id']; ?>">
                                                <input type="hidden" name="driver_id" value="<?= $order['driver_id']; ?>">
                                                <button type="submit" name="unassign_driver" class="btn btn-unassign action-btn" 
                                                        onclick="return confirm('Are you sure you want to unassign this driver?')">
                                                    <i class="fas fa-user-times"></i> Unassign
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Registered Drivers -->
        <div class="card">
            <div class="table-responsive">
                <table class="table table-bordered text-center align-middle">
                    <thead class="title-head">
                        <tr>
                            <th>Driver ID</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Assigned Orders</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($drivers)): ?>
                            <tr>
                                <td colspan="4" class="text-center py-4">
                                    <div class="text-muted">
                                        <i class="fi fi-sr-users" style="font-size: 48px;"></i>
                                        <p class="mt-2">No registered drivers found.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($drivers as $driver): ?>
                                <?php
                                // Count assigned orders for this driver
                                $assigned_stmt = $conn->prepare("SELECT COUNT(*) as assigned_count FROM food_orderr WHERE driver_id = ? AND status IN ('pending', 'processing', 'preparing', 'pick-up')");
                                $assigned_stmt->execute([$driver['driver_id']]);
                                $assigned_count = $assigned_stmt->fetch(PDO::FETCH_ASSOC)['assigned_count'];
                                ?>
                                <tr>
                                    <td><?= htmlspecialchars($driver['driver_id']); ?></td>
                                    <td>
                                        <strong><?= htmlspecialchars($driver['driver_first'] . ' ' . $driver['driver_last']); ?></strong><br>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars($driver['driver_email']); ?><br>
                                    </td>
                                    <td>
                                        <?php if ($assigned_count > 0): ?>
                                            <span class="badge badge-warning"><?= $assigned_count; ?> active</span>
                                        <?php else: ?>
                                            <span class="badge badge-success">Available</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <!-- Assign Driver Modal -->
    <div class="modal fade" id="assignDriverModal" tabindex="-1" role="dialog" aria-labelledby="assignDriverModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="assignDriverModalLabel">
                        Assign Driver to Order
                    </h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form method="POST" id="assignDriverForm">
                    <div class="modal-body">
                        <div class="form-group">
                            <label>Order Details</label>
                            <div class="alert alert-info">
                                <strong>Order ID:</strong> <span id="modalOrderIdDisplay"></span><br>
                                <strong>Customer:</strong> <span id="modalCustomerName"></span><br>
                                <strong>Food Item:</strong> <span id="modalFoodItem"></span><br>
                                <strong>Current Status:</strong> <span id="modalOrderStatus"></span>
                            </div>
                        </div>
                        <input type="hidden" name="order_id" id="modalOrderId">
                        
                        <div class="form-group">
                            <label for="driver_id">Select Driver *</label>
                            <select class="form-control" id="driver_id" name="driver_id" required>
                                <option value="">-- Choose a Driver --</option>
                                <?php foreach ($drivers as $driver): 
                                    // Check if driver is available
                                    $check_availability = $conn->prepare("SELECT COUNT(*) as active_count FROM food_orderr WHERE driver_id = ? AND status IN ('pending', 'processing', 'preparing', 'pick-up')");
                                    $check_availability->execute([$driver['driver_id']]);
                                    $is_available = $check_availability->fetchColumn() == 0;
                                ?>
                                    <option value="<?= $driver['driver_id']; ?>" <?= !$is_available ? 'disabled style="color:#ccc;"' : ''; ?>>
                                        <?= htmlspecialchars($driver['driver_first'] . ' ' . $driver['driver_last']); ?>
                                        (<?= htmlspecialchars($driver['driver_email']); ?>)
                                        <?= !$is_available ? ' - Currently Assigned' : ' - Available'; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            
                        </div>
                        
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle"></i>
                            <strong>Note:</strong> Assigning a driver will NOT change the order status. The order will remain as "<span id="modalStatusText"></span>".
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                        <button type="submit" name="assign_driver" class="btn btn-primary">
                            <i class="fas fa-check-circle"></i> Assign Driver
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/popper.js@1.16.0/dist/umd/popper.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.4.1/dist/js/bootstrap.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
    <script>
        $(document).ready(function() {
            // Auto-dismiss alerts after 5 seconds
            setTimeout(function() {
                $('.alert').alert('close');
            }, 5000);

            // Assign Driver Modal
            $('#assignDriverModal').on('show.bs.modal', function (event) {
                var button = $(event.relatedTarget);
                var orderId = button.data('order-id');
                var customerName = button.data('customer-name');
                var foodItem = button.data('food-item');
                var orderStatus = button.data('order-status');
                
                var modal = $(this);
                modal.find('#modalOrderId').val(orderId);
                modal.find('#modalOrderIdDisplay').text('#' + orderId);
                modal.find('#modalCustomerName').text(customerName);
                modal.find('#modalFoodItem').text(foodItem);
                modal.find('#modalOrderStatus').text(orderStatus.charAt(0).toUpperCase() + orderStatus.slice(1));
                modal.find('#modalStatusText').text(orderStatus);
                
                // Update modal title
                modal.find('.modal-title').html('<i class="fas fa-user-plus"></i> Assign Driver to Order #' + orderId);
                
                // Reset select
                modal.find('#driver_id').val('');
            });

            // Form validation for assign driver
            $('#assignDriverForm').on('submit', function(e) {
                var driverId = $('#driver_id').val();
                var selectedOption = $('#driver_id option:selected');
                
                if (!driverId) {
                    e.preventDefault();
                    alert('Please select a driver from the list.');
                    return false;
                }
                
                if (selectedOption.is(':disabled')) {
                    e.preventDefault();
                    alert('This driver is currently assigned to another order. Please select an available driver.');
                    return false;
                }
                
                return true;
            });

            // Refresh page every 30 seconds to update status
            setInterval(function() {
                location.reload();
            }, 30000);
        });
    </script>
</body>
</html>