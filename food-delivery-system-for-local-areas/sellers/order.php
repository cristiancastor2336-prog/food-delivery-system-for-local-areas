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
        header('location: customer_login.php');
        exit();
    }
} catch (PDOException $e) {
    header('location: ../customers/customer_login.php');
    exit();
}

// Fetch customer orders from food_orderr table for this specific seller
try {
    $order_stmt = $conn->prepare("
        SELECT o.*, c.customerfirst, c.customerlast, c.customeremail, m.food_name as menu_item_name
        FROM food_orderr o
        LEFT JOIN customerr c ON o.customer_id = c.customer_id
        LEFT JOIN menu m ON o.menu_id = m.menu_id
        WHERE o.seller_id = :seller_id
        ORDER BY o.order_date DESC
    ");
    $order_stmt->bindParam(':seller_id', $seller_id, PDO::PARAM_INT);
    $order_stmt->execute();
    $orders = $order_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $orders = [];
    $_SESSION['message'] = "Error fetching orders: " . $e->getMessage();
}

// Fetch total pending orders for notification count
try {
    $order_count_stmt = $conn->prepare("
        SELECT 
            COUNT(*) as total_orders,
            SUM(CASE WHEN status IN ('pending', 'processing') THEN 1 ELSE 0 END) as pending_orders
        FROM food_orderr 
        WHERE seller_id = :seller_id
    ");
    $order_count_stmt->bindParam(':seller_id', $seller_id, PDO::PARAM_INT);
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
    
    // Check if order exists and is either pending or processing
    try {
        $check_stmt = $conn->prepare("SELECT status FROM food_orderr WHERE order_id = :order_id AND seller_id = :seller_id");
        $check_stmt->bindParam(':order_id', $order_id, PDO::PARAM_INT);
        $check_stmt->bindParam(':seller_id', $seller_id, PDO::PARAM_INT);
        $check_stmt->execute();
        $order_check = $check_stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$order_check) {
            $_SESSION['message'] = "Order not found!";
        } elseif (!in_array($order_check['status'], ['pending', 'processing'])) {
            $_SESSION['message'] = "Only pending or processing orders can be updated!";
        } else {
            // Check if the status transition is valid
            $current_status = $order_check['status'];
            
            // If current status is 'pending', can change to 'processing' or 'pick-up'
            // If current status is 'processing', can only change to 'pick-up'
            if ($current_status == 'pending' && !in_array($new_status, ['processing', 'pick-up'])) {
                $_SESSION['message'] = "Invalid status transition from pending!";
            } elseif ($current_status == 'processing' && $new_status != 'pick-up') {
                $_SESSION['message'] = "Processing orders can only be changed to pick-up!";
            } else {
                // Update the status
                $update_stmt = $conn->prepare("UPDATE food_orderr SET status = :status WHERE order_id = :order_id AND seller_id = :seller_id");
                $update_stmt->bindParam(':status', $new_status, PDO::PARAM_STR);
                $update_stmt->bindParam(':order_id', $order_id, PDO::PARAM_INT);
                $update_stmt->bindParam(':seller_id', $seller_id, PDO::PARAM_INT);
                
                if ($update_stmt->execute()) {
                    header("Location: " . $_SERVER['PHP_SELF']);
                    exit();
                }
            }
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
  <title>Seller | Customer Orders</title>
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

    .logout a:hover {
      background-color: red;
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

    .topbar {
      margin-top: 30px;
      margin-bottom: 20px;
    }

    .topbar h4 {
      margin: 0;
      font-weight: 600;
    }

    .topbar button {
      border: none;
      border-radius: 8px;
      background-color: orange;
      color: white;
      font-size: 15px;
      padding: 8px 20px;
      transition: 0.3s;
    }

    .topbar button:hover {
      background-color: #e69500;
      color: white;
    }

    .search-bar {
      flex: 1;
      margin: 0 20px;
      position: relative;
    }

    .profile-pic {
      width: 40px;
      height: 40px;
      border-radius: 50%;
      background-color: gray;
    }

    .title-head {
      background-color: #F2F2F2;
    }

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

    .order-summary-card {
        background: white;
        border-radius: 12px;
        padding: 20px;
        margin-bottom: 25px;
        box-shadow: 0 3px 10px rgba(0,0,0,0.08);
    }
    
    .summary-title {
        font-size: 18px;
        font-weight: 600;
        color: #2c3e50;
        margin-bottom: 20px;
        padding-bottom: 10px;
        border-bottom: 1px solid #eee;
    }
    
    .summary-stats {
        display: flex;
        gap: 20px;
        flex-wrap: wrap;
    }
    
    .summary-stat {
        flex: 1;
        min-width: 150px;
        background: #f8f9fa;
        padding: 15px;
        border-radius: 8px;
        text-align: center;
    }
    
    .summary-value {
        font-size: 28px;
        font-weight: 700;
        color: #e67e22;
        margin-bottom: 5px;
    }
    
    .summary-label {
        font-size: 14px;
        color: #7f8c8d;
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
    
    .badge-pick-up {
        background-color: #e8f4fd;
        color: #0a58ca;
        border: 1px solid #b6d4fe;
    }

    /* Loading Spinner Styles */
    .loading-overlay {
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background-color: rgba(0, 0, 0, 0.5);
      display: flex;
      justify-content: center;
      align-items: center;
      z-index: 9999;
      display: none;
    }

    .spinner-border {
      width: 3rem;
      height: 3rem;
      color: orange;
    }

    .description-btn {
      background: none;
      border: none;
      color: #007bff;
      cursor: pointer;
      padding: 5px;
    }
    
    .description-btn:hover {
      color: #0056b3;
    }

    .description-text {
      max-width: 200px;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .order-details-modal .modal-body {
        max-height: 70vh;
        overflow-y: auto;
    }
    
    .order-info-item {
        margin-bottom: 15px;
        padding-bottom: 15px;
        border-bottom: 1px solid #eee;
    }
    
    .order-info-label {
        font-weight: 600;
        color: #495057;
        margin-bottom: 5px;
    }
    
    .order-info-value {
        color: #6c757d;
    }

    .action-buttons {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
        justify-content: center;
    }

    .btn-status {
        min-width: 120px;
    }

    .status-dropdown {
        min-width: 150px;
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

    /* Status Update Modal Styles */
    .status-select {
        width: 100%;
        border: 2px solid #ddd;
        border-radius: 8px;
        font-size: 16px;
        margin-bottom: 15px;
        transition: border-color 0.3s;
    }
    
    .status-select:focus {
        border-color: #e67e22;
        outline: none;
        box-shadow: 0 0 0 0.2rem rgba(230, 126, 34, 0.25);
    }
    
    .status-option {
        padding: 10px;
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
        <h1 class="page-title">Customer Orders</h1>
        <nav aria-label="breadcrumb">
          <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="seller_dashboard.php">Dashboard</a></li>
            <li class="breadcrumb-item active">Orders</li>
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
            <a href="seller_dashboard.php">
                <i class="fi fi-sr-house-chimney"></i>
                <span>Dashboard</span>
            </a>
        </li>

        <li>
            <a href="#" class="active">
              <i class="fi fi-sr-order-history"></i>
              <span>Orders</span>
            </a>
        </li>

        <li>
            <a href="menu.php">
              <i class="fi fi-sr-menu-food"></i>
              <span>Menu</span>
            </a>
        </li>
        <li>
            <a href="seller_profile.php">
              <i class="fi fi-sr-user"></i>
              <span>Profile</span>
            </a>
        </li>

        <li class="logout">
            <a href="../logout.php">
            <i class="fi fi-sr-user-logout"></i>
            <span>Logout</span>
            </a>
        </li>
        </ul>
    </aside>

    <div class="main-content">
      
      <!-- Display Messages -->
      <?php if (isset($_SESSION['message'])): ?>
        <div class="alert alert-info">
          <?php 
          echo $_SESSION['message']; 
          unset($_SESSION['message']);
          ?>
        </div>
      <?php endif; ?>

      <!-- Orders Table -->
      <div class="card">
        <!-- <div class="card-body"> -->
          <div class="table-responsive">
            <table class="table table-bordered text-center align-middle">
              <thead class="title-head">
                <tr>
                  <th>Customer</th>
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
                    <tr>
                      <td>
                        <?= htmlspecialchars($order['customerfirst'] . ' ' . $order['customerlast']); ?><br>
                      </td>
                      <td><?= htmlspecialchars($order['item_name'] ?: $order['menu_item_name']); ?></td>
                      <td><?= htmlspecialchars($order['quantity']); ?></td>
                      <td>₱<?= number_format($order['total_price'], 2); ?></td>
                      <td><?= date('M d, Y h:i A', strtotime($order['order_date'])); ?></td>
                      <td>
                        <?php 
                        $status_class = 'badge-';
                        switch($order['status']) {
                            case 'pending': $status_class .= 'pending'; break;
                            case 'processing': $status_class .= 'processing'; break;
                            case 'out for delivery': $status_class .= 'out-for-delivery'; break;
                            case 'delivered': $status_class .= 'delivered'; break;
                            case 'cancelled': $status_class .= 'cancelled'; break;
                            case 'pick-up': $status_class .= 'pick-up'; break;
                            default: $status_class .= 'pending';
                        }
                        ?>
                        <span class="badge <?= $status_class; ?>">
                          <?= ucfirst(htmlspecialchars($order['status'])); ?>
                        </span>
                      </td>
                      <td>
                        <div class="action-buttons">
                          <!-- Update Status Button - Only show if order is pending or processing -->
                          <button class="update-status-btn" 
                                  data-toggle="modal" 
                                  data-target="#updateStatusModal"
                                  data-order-id="<?= $order['order_id']; ?>"
                                  data-current-status="<?= $order['status']; ?>"
                                  <?= !in_array($order['status'], ['pending', 'processing']) ? 'disabled' : ''; ?>
                                  title="<?= !in_array($order['status'], ['pending', 'processing']) ? 'Only pending or processing orders can be updated' : 'Update Status'; ?>">
                            <i class="fas fa-edit"></i>
                          </button>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php else: ?>
                  <tr>
                    <td colspan="8" class="text-center py-4">
                      <div class="text-muted">
                        <i class="fi fi-sr-shopping-cart" style="font-size: 48px;"></i>
                        <p class="mt-2">No orders yet.</p>
                        <p class="small">When customers order from your menu, they will appear here.</p>
                      </div>
                    </td>
                  </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- Update Status Modal -->
      <div class="modal fade" id="updateStatusModal" tabindex="-1" role="dialog" aria-labelledby="updateStatusModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
          <div class="modal-content">
            <div class="modal-header">
              <h5 class="modal-title" id="updateStatusModalLabel">Update Order Status</h5>
              <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
              </button>
            </div>
            <form method="POST" id="statusUpdateForm">
              <div class="modal-body">
                <input type="hidden" name="order_id" id="modalOrderIdInput">
                <input type="hidden" name="update_status" value="1">
                
                <div class="form-group">
                  <label for="statusSelect"><strong>Select New Status:</strong></label>
                  <select name="status" id="statusSelect" class="form-control status-select" required>
                    <option value="" selected disabled>-- Select Status --</option>
                    <!-- Options will be populated dynamically based on current status -->
                  </select>
                </div>
                
              </div>
              <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="confirmUpdateBtn">Update Status</button>
              </div>
            </form>
          </div>
        </div>
      </div>

    </div>

    <script src="https://code.jquery.com/jquery-3.4.1.slim.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/popper.js@1.16.0/dist/umd/popper.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.4.1/dist/js/bootstrap.min.js"></script>
    <script>
    $(document).ready(function() {
        // Handle update status modal opening
        $('#updateStatusModal').on('show.bs.modal', function (event) {
            var button = $(event.relatedTarget);
            var orderId = button.data('order-id');
            var currentStatus = button.data('current-status');
            
            // Set the order ID in the form
            $('#modalOrderIdInput').val(orderId);
            $('#currentOrderId').text(orderId);
            $('#currentStatusText').text(currentStatus.charAt(0).toUpperCase() + currentStatus.slice(1));
            
            // Update badge class based on current status
            var badgeClass = 'badge-';
            switch(currentStatus) {
                case 'pending': badgeClass += 'pending'; break;
                case 'processing': badgeClass += 'processing'; break;
                case 'out for delivery': badgeClass += 'out-for-delivery'; break;
                case 'delivered': badgeClass += 'delivered'; break;
                case 'cancelled': badgeClass += 'cancelled'; break;
                case 'pick-up': badgeClass += 'pick-up'; break;
                default: badgeClass += 'pending';
            }
            
            $('#currentStatusText').removeClass().addClass('badge ' + badgeClass);
            
            // Dynamically populate options based on current status
            var statusSelect = $('#statusSelect');
            statusSelect.empty();
            statusSelect.append('<option value="" selected disabled>-- Select Status --</option>');
            
            if (currentStatus === 'pending') {
                // For pending orders: can change to processing or pick-up
                statusSelect.append('<option value="processing" class="status-option"><i class="fas fa-cogs option-icon option-processing"></i> Processing</option>');
                statusSelect.append('<option value="pick-up" class="status-option"><i class="fas fa-box option-icon option-pick-up"></i> Ready for Pick-up</option>');
            } else if (currentStatus === 'processing') {
                // For processing orders: can only change to pick-up
                statusSelect.append('<option value="pick-up" class="status-option"><i class="fas fa-box option-icon option-pick-up"></i> Ready for Pick-up</option>');
            }
            
            // Reset description
            $('#statusDescriptionText').text('Please select a status to see description...');
        });
        
        // Handle status selection change
        $('#statusSelect').change(function() {
            var selectedStatus = $(this).val();
            var description = '';
            
            switch(selectedStatus) {
                case 'processing':
                    description = 'Order is being prepared. The customer will be notified that their order is being processed.';
                    break;
                case 'pick-up':
                    description = 'Order is ready for pick-up. The customer will be notified that their order is ready to be collected.';
                    break;
                default:
                    description = 'Please select a status to see description...';
            }
            
            $('#statusDescriptionText').text(description);
        });
        
        // Handle form submission
        $('#statusUpdateForm').submit(function(e) {
            if (!$('#statusSelect').val()) {
                e.preventDefault();
                alert('Please select a status first.');
                return false;
            }
            
            // Show loading state
            $('#confirmUpdateBtn').html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Updating...');
            $('#confirmUpdateBtn').prop('disabled', true);
            
            return true;
        });
        
        // Toggle notification bell
        $('.notification-bell').click(function() {
          alert('You have <?= $pending_orders; ?> pending order(s)');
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
        
        // Auto-refresh orders every 30 seconds (optional)
        // setInterval(function() {
        //     location.reload();
        // }, 30000);
    });
    </script>
</body>
</html>