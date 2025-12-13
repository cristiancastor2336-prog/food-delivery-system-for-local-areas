<?php

session_start();
include('../sellers/seller-php/conn.php'); // Adjust path as needed

if (!isset($_SESSION['user'])) {
  header('location: ../customers/customer_login.php');
  exit();
}

// Make sure user_id is set
if (!isset($_SESSION['user_id'])) {
  header('location: ../customers/customer_login.php');
  exit();
}

// Get driver_id from session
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

// Fetch only orders assigned to this driver (not pending orders anymore)
try {
  $order_stmt = $conn->prepare("
        SELECT 
            fo.*, 
            c.customerfirst, 
            c.customerlast, 
            c.customeremail, 
            m.food_name as menu_item_name,
            m.price,
            m.category,
            s.seller_first,
            s.seller_last,
            s.shop_name
        FROM food_orderr fo
        LEFT JOIN customerr c ON fo.customer_id = c.customer_id
        LEFT JOIN menu m ON fo.menu_id = m.menu_id
        LEFT JOIN seller s ON fo.seller_id = s.seller_id
        WHERE fo.driver_id = :driver_id
        ORDER BY 
            CASE 
                WHEN fo.status = 'pick-up' THEN 1
                WHEN fo.status = 'delivered' THEN 2
                ELSE 3
            END,
            fo.order_date DESC
    ");
  $order_stmt->bindParam(':driver_id', $driver_id, PDO::PARAM_INT);
  $order_stmt->execute();
  $orders = $order_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  $orders = [];
  $_SESSION['message'] = "Error fetching orders: " . $e->getMessage();
}

// Fetch total pending orders for notification count (only assigned to this driver)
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

// Process status update if form submitted
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_status'])) {
  $order_id = $_POST['order_id'];
  $new_status = $_POST['status'];
  $driver_id = $_SESSION['user_id'];

  // Validate that the driver can only update status from 'pick-up' to 'delivered', or from 'delivered' to 'completed'
  try {
    // First, check the current status and driver assignment
    $check_stmt = $conn->prepare("
            SELECT status, driver_id 
            FROM food_orderr 
            WHERE order_id = :order_id
        ");
    $check_stmt->bindParam(':order_id', $order_id, PDO::PARAM_INT);
    $check_stmt->execute();
    $order_check = $check_stmt->fetch(PDO::FETCH_ASSOC);

    if (!$order_check) {
      $_SESSION['message'] = "Order not found.";
      header("Location: " . $_SERVER['PHP_SELF']);
      exit();
    }

    // Check if driver is assigned to this order
    if ($order_check['driver_id'] != $driver_id) {
      $_SESSION['message'] = "You are not authorized to update this order.";
      header("Location: " . $_SERVER['PHP_SELF']);
      exit();
    }

    // Validate status transitions
    $current_status = strtolower($order_check['status']);
    $valid_transition = false;

    if ($current_status == 'pick-up' && $new_status == 'delivered') {
      $valid_transition = true;
    } elseif ($current_status == 'delivered' && $new_status == 'completed') {
      $valid_transition = true;
    }

    if (!$valid_transition) {
      $_SESSION['message'] = "Invalid status update. You can only update from 'Pick-up' to 'Delivered' or from 'Delivered' to 'Completed'.";
      header("Location: " . $_SERVER['PHP_SELF']);
      exit();
    }

    // Update order status
    $update_stmt = $conn->prepare("
            UPDATE food_orderr 
            SET status = :status
            WHERE order_id = :order_id
        ");
    $update_stmt->bindParam(':status', $new_status, PDO::PARAM_STR);
    $update_stmt->bindParam(':order_id', $order_id, PDO::PARAM_INT);

    if ($update_stmt->execute()) {
      header("Location: " . $_SERVER['PHP_SELF']);
      exit();
    }
  } catch (PDOException $e) {
    $_SESSION['message'] = "Error updating status: " . $e->getMessage();
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Driver | My Orders</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.4.1/dist/css/bootstrap.min.css" crossorigin="anonymous">
  <link rel='stylesheet' href='https://cdn-uicons.flaticon.com/3.0.0/uicons-solid-rounded/css/uicons-solid-rounded.css'>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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

    /* Table Styles - Updated to match the second code */
    .table {
      background-color: transparent !important;
    }

    .table th {
      font-weight: 600;
      color: #495057;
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

    /* Status Badges - Updated to match the second code */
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

    .badge-pick-up {
      background-color: #e8f4fd;
      color: #0a58ca;
      border: 1px solid #b6d4fe;
    }

    .badge-out-for-delivery {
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

    .badge-assigned {
      background-color: #e8f4fd;
      color: #0a58ca;
      border: 1px solid #b6d4fe;
    }

    .badge-completed {
      background-color: #d1e7dd;
      color: #0f5132;
      border: 1px solid #badbcc;
    }

    /* Action buttons - Updated to match the second code */
    .action-btn {
      padding: 6px 15px;
      font-size: 14px;
      border-radius: 5px;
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

    /* Order info in modal */
    .order-info {
      padding: 15px;
      border-radius: 8px;
      margin-bottom: 20px;
    }

    .order-info h6 {
      color: #495057;
      margin-bottom: 10px;
    }

    .order-info p {
      margin-bottom: 5px;
      font-size: 14px;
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

    .current-status-box {
      background-color: #f8f9fa;
      padding: 15px;
      border-radius: 8px;
      margin-bottom: 20px;
      border-left: 4px solid #e67e22;
    }

    .option-icon {
      margin-right: 10px;
      font-size: 18px;
    }

    .option-processing {
      color: #0d6efd;
    }

    .option-pick-up {
      color: #198754;
    }
  </style>
</head>

<body>

  <header class="main-header">
    <div class="header-left">
      <h1 class="page-title">Assign Orders</h1>
      <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
          <li class="breadcrumb-item"><a href="driver_dashboard.php">Dashboard</a></li>
          <li class="breadcrumb-item active">Assign</li>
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
        <a href="driver_dashboard.php">
          <i class="fi fi-sr-house-chimney"></i>
          <span>Dashboard</span>
        </a>
      </li>

      <li>
        <a href="#" class="active">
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

    <!-- Orders Table -->
    <div class="card">
      <div class="">
        <div class="table-responsive">
          <table class="table table-bordered text-center align-middle">
            <thead class="title-head">
              <tr>
                <th>Customer</th>
                <th>Restaurant</th>
                <th>Item</th>
                <th>Quantity</th>
                <th>Total Price</th>
                <th>Order Date</th>
                <th>Status</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!empty($orders)): ?>
                <?php foreach ($orders as $order): ?>
                  <?php
                  // Check if this order can be updated by the driver
                  $current_status = strtolower($order['status']);
                  $can_update = false;
                  $next_status = '';

                  // Driver can only update if:
                  // 1. Current status is 'pick-up' -> can update to 'delivered'
                  // 2. Current status is 'delivered' -> can update to 'completed'
                  if ($current_status == 'pick-up') {
                    $can_update = true;
                    $next_status = 'delivered';
                  } elseif ($current_status == 'delivered') {
                    $can_update = true;
                    $next_status = 'completed';
                  }
                  ?>
                  <tr>
                    <td>
                      <?= htmlspecialchars($order['customerfirst'] . ' ' . $order['customerlast']); ?><br>
                    </td>
                    <td>
                      <?= htmlspecialchars($order['shop_name'] ?? 'N/A'); ?><br>
                    </td>
                    <td><?= htmlspecialchars($order['menu_item_name']); ?></td>
                    <td><?= htmlspecialchars($order['quantity']); ?></td>
                    <td>₱<?= number_format($order['total_price'], 2); ?></td>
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
                        case 'pick-up':
                          $status_class .= 'pick-up';
                          break;
                        case 'out for delivery':
                          $status_class .= 'out-for-delivery';
                          break;
                        case 'delivered':
                          $status_class .= 'delivered';
                          break;
                        case 'cancelled':
                          $status_class .= 'cancelled';
                          break;
                        case 'assigned to driver':
                          $status_class .= 'assigned';
                          break;
                        case 'completed':
                          $status_class .= 'completed';
                          break;
                        default:
                          $status_class .= 'pending';
                      }
                      ?>
                      <span class="badge <?= $status_class; ?>">
                        <?= ucfirst(htmlspecialchars($order['status'])); ?>
                      </span>
                    </td>
                    <td>
                      <div class="action-buttons">
                        <?php if ($can_update): ?>
                          <button class="update-status-btn"
                            data-toggle="modal"
                            data-target="#updateStatusModal<?= $order['order_id']; ?>"
                            title="Update Status">
                            <i class="fas fa-edit"></i>
                          </button>
                        <?php else: ?>
                          <button class="update-status-btn" disabled title="No Action Available">
                            <i class="fas fa-edit"></i>
                          </button>
                        <?php endif; ?>
                      </div>
                    </td>
                  </tr>

                  <!-- Status Update Modal -->
                  <div class="modal fade" id="updateStatusModal<?= $order['order_id']; ?>" tabindex="-1" role="dialog" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered" role="document">
                      <div class="modal-content">
                        <form method="POST">
                          <div class="modal-header">
                            <h5 class="modal-title">Update Order Status</h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                              <span aria-hidden="true">&times;</span>
                            </button>
                          </div>
                          <div class="modal-body">


                            <div class="form-group">
                              <label for="statusSelect<?= $order['order_id']; ?>"><strong>Select New Status:</strong></label>
                              <select class="form-control status-select" id="statusSelect<?= $order['order_id']; ?>" name="status" required>
                                <option value="" selected disabled>-- Select Status --</option>
                                <?php if ($current_status == 'pick-up'): ?>
                                  <option value="delivered" class="status-option">
                                    <i class="fas fa-truck option-icon"></i> Mark as Delivered
                                  </option>
                                <?php elseif ($current_status == 'delivered'): ?>
                                  <option value="completed" class="status-option">
                                    <i class="fas fa-check-circle option-icon"></i> Mark as Completed
                                  </option>
                                <?php endif; ?>
                              </select>
                            </div>
                            <input type="hidden" name="order_id" value="<?= $order['order_id']; ?>">
                            <input type="hidden" name="update_status" value="1">
                          </div>
                          <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary">Update Status</button>
                          </div>
                        </form>
                      </div>
                    </div>
                  </div>
                <?php endforeach; ?>
              <?php else: ?>
                <tr>
                  <td colspan="8" class="text-center py-4">
                    <div class="text-muted">
                      <i class="fi fi-sr-shopping-cart" style="font-size: 48px;"></i>
                      <p class="mt-2">No orders assigned to you yet.</p>
                      <p class="small">When orders are assigned to you for delivery, they will appear here.</p>
                    </div>
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

  </div>

  <script src="https://code.jquery.com/jquery-3.4.1.slim.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/popper.js@1.16.0/dist/umd/popper.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.4.1/dist/js/bootstrap.min.js"></script>
  <script>
    // Toggle notification bell
    $('.notification-bell').click(function() {
      alert('You have <?= $pending_orders; ?> order(s) with status "Pick-up"');
    });

    // Add hover effect to user profile
    $('.user-profile').hover(
      function() {
        $(this).css('transform', 'translateY(-2px)');
      },
      function() {
        $(this).css('transform', 'translateY(0)');
      }
    );

    // Add hover effect to update status buttons
    $('.update-status-btn:not(:disabled)').hover(
      function() {
        $(this).css('transform', 'scale(1.1)');
      },
      function() {
        $(this).css('transform', 'scale(1)');
      }
    );

    // Auto-refresh page every 60 seconds
    setInterval(function() {
      location.reload();
    }, 60000);
  </script>
</body>

</html>