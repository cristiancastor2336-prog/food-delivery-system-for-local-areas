<?php
require 'customers-php/customer-conn/login_conn.php';
include('../sellers/seller-php/conn.php');
session_start();

if (!isset($_SESSION['user'])) {
  header('location: customer_login.php');
  exit();
}

// Get the logged-in customer ID
$customer_id = $_SESSION['user'];

// Fetch customer details
try {
  $sql = $conn->prepare("SELECT * FROM `customerr` WHERE `customer_id` = ?");
  $sql->execute([$customer_id]);
  $fetch = $sql->fetch(PDO::FETCH_ASSOC);

  if (!$fetch) {
    $_SESSION['message'] = "Customer not found. Please login again.";
    header('location: customer_login.php');
    exit();
  }
} catch (PDOException $e) {
  $_SESSION['message'] = "Error fetching customer data: " . $e->getMessage();
  header('location: customer_login.php');
  exit();
}

// Handle update order status
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_order'])) {
  $order_id = $_POST['order_id'];
  $new_status = $_POST['status'];

  // Validate that the order belongs to this customer
  try {
    $check_stmt = $conn->prepare("SELECT * FROM food_orderr WHERE order_id = ? AND customer_id = ?");
    $check_stmt->execute([$order_id, $customer_id]);
    $order = $check_stmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
      $_SESSION['message'] = "Order not found or you don't have permission to update it.";
      exit();
    }

    // Check if current status is "Pending" before allowing cancellation
    if ($new_status == 'Cancelled' && $order['status'] != 'pending') {
      $_SESSION['message'] = "You can only cancel orders with 'Pending' status.";
      header("location: customer_my_orders.php");
      exit();
    }

    // Update the order status
    $update_stmt = $conn->prepare("UPDATE food_orderr SET status = ? WHERE order_id = ? AND customer_id = ?");
    $update_stmt->execute([$new_status, $order_id, $customer_id]);

    $_SESSION['message'] = "Order status updated successfully to " . htmlspecialchars($new_status) . ".";
    header("location: customer_my_orders.php");
    exit();
  } catch (PDOException $e) {
    $_SESSION['message'] = "Error updating order: " . $e->getMessage();
    header("location: customer_my_orders.php");
    exit();
  }
}

// Fetch menu items ONLY for this specific customer
try {
  $stmt = $conn->prepare("SELECT * FROM food_orderr WHERE customer_id = ? ORDER BY order_id DESC");
  $stmt->execute([$customer_id]);
  $menu_items = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  $menu_items = [];
  $_SESSION['message'] = "Error fetching your orders: " . $e->getMessage();
}

// Calculate statistics for THIS CUSTOMER ONLY
$total_orders = count($menu_items);
$available_orders = count(array_filter($menu_items, function ($item) {
  return $item['status'] == 'Available';
}));
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Customer | My Orders</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.4.1/dist/css/bootstrap.min.css" crossorigin="anonymous">
  <link rel='stylesheet' href='https://cdn-uicons.flaticon.com/3.0.0/uicons-solid-rounded/css/uicons-solid-rounded.css'>
  <style>
    body {
      margin: 0;
      padding: 0;
      background-color: #f8f9fa;
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    }

    /* NEW HEADER STYLES - Professional Design */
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

    .header-stats {
      display: flex;
      gap: 20px;
    }

    .stat-item {
      display: flex;
      flex-direction: column;
      align-items: center;
      padding: 10px 20px;
      background: #f8f9fa;
      border-radius: 10px;
      min-width: 120px;
      border-left: 3px solid #e67e22;
    }

    .stat-value {
      font-size: 20px;
      font-weight: 700;
      color: #2c3e50;
    }

    .stat-label {
      font-size: 13px;
      color: #7f8c8d;
      margin-top: 3px;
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

    /* ORIGINAL SIDEBAR STYLES (unchanged) */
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
      transform: translateX(10%);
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

    .logout-container a {
      background-color: transparent !important;
    }

    .logout-container a:hover {
      background-color: #e61700ff !important;
      color: white !important;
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

    /* Adjust main content for new header */
    .main-content {
      margin-left: 220px;
      padding: 30px;
      margin-top: 80px;
      /* Account for header height */
    }

    /* ORIGINAL TABLE STYLES (unchanged) */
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

    .edit-delete a {
      text-decoration: none;
    }

    table td:not(:first-child) {
      padding-left: 20px !important;
      padding-right: 20px !important;
      vertical-align: middle;
    }

    button.btn-outline-primary {
      border: none;
      outline: none;
    }

    button.btn-outline-primary:active {
      border: none;
      outline: none;
    }

    button.btn-outline-primary:focus {
      border: none;
      outline: none;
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

    /* Success Modal Styles */
    .success-modal .modal-dialog {
      display: flex;
      align-items: center;
      min-height: calc(100% - 1rem);
    }

    .success-modal .modal-content {
      border-radius: 15px;
      box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
      border: none;
    }

    .success-modal .modal-header {
      border-bottom: none;
      padding-bottom: 0;
    }

    .success-modal .modal-body {
      text-align: center;
      padding-top: 0;
    }

    .success-icon {
      font-size: 4rem;
      color: #28a745;
      margin-bottom: 1rem;
    }

    /* Order Status Badges */
    .badge-available {
      background-color: #28a745;
      color: white;
    }

    .badge-pending {
      background-color: #ffc107;
      color: #212529;
    }

    .badge-preparing {
      background-color: #17a2b8;
      color: white;
    }

    .badge-out-for-delivery {
      background-color: #007bff;
      color: white;
    }

    .badge-delivered {
      background-color: #6c757d;
      color: white;
    }

    .badge-cancelled {
      background-color: #dc3545;
      color: white;
    }

    /* Scrollbar Styles */
    ::-webkit-scrollbar {
      width: 12px;
    }

    ::-webkit-scrollbar-track {
      background: transparent;
    }

    ::-webkit-scrollbar-thumb {
      background: rgba(0, 0, 0, 0.3);
      border-radius: 6px;
      border: 3px solid transparent;
      background-clip: content-box;
    }

    ::-webkit-scrollbar-thumb:hover {
      background: rgba(0, 0, 0, 0.5);
      border: 3px solid transparent;
      background-clip: content-box;
    }

    /* For Firefox */
    * {
      scrollbar-width: thin;
      scrollbar-color: rgba(0, 0, 0, 0.3) transparent;
    }

    /* Order Summary Card */
    .order-summary-card {
      background: white;
      border-radius: 10px;
      padding: 20px;
      box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
      margin-bottom: 20px;
    }

    .summary-title {
      font-size: 18px;
      font-weight: 600;
      color: #2c3e50;
      margin-bottom: 15px;
    }

    .summary-stats {
      display: flex;
      gap: 20px;
    }

    .summary-stat {
      flex: 1;
      text-align: center;
      padding: 15px;
      background: #f8f9fa;
      border-radius: 8px;
      border-left: 4px solid #e67e22;
    }

    .summary-value {
      font-size: 24px;
      font-weight: 700;
      color: #2c3e50;
    }

    .summary-label {
      font-size: 14px;
      color: #7f8c8d;
      margin-top: 5px;
    }

    /* Edit Button Styles */
    .btn-edit {
      background-color: #ffc107;
      border-color: #ffc107;
      color: #212529;
    }

    .btn-edit:hover {
      background-color: #e0a800;
      border-color: #d39e00;
      color: #212529;
    }

    /* Cancel Button Styles */
    .btn-cancel {
      background-color: #dc3545;
      border-color: #dc3545;
      color: white;
    }

    .btn-cancel:hover {
      background-color: #c82333;
      border-color: #bd2130;
      color: white;
    }

    /* Disabled Edit Button */
    .btn-edit-disabled {
      background-color: #6c757d;
      border-color: #6c757d;
      color: white;
      cursor: not-allowed;
      opacity: 0.65;
    }

    .btn-edit-disabled:hover {
      background-color: #6c757d;
      border-color: #6c757d;
      color: white;
    }

    /* Action Buttons Container */
    .action-buttons {
      display: flex;
      gap: 8px;
      justify-content: center;
    }
  </style>
</head>

<body>
  <!-- NEW PROFESSIONAL HEADER -->
  <header class="main-header">
    <div class="header-left">
      <h1 class="page-title">My Food Orders</h1>
      <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
          <li class="breadcrumb-item"><a href="customer_dashboard.php">Dashboard</a></li>
          <li class="breadcrumb-item active">My Orders</li>
        </ol>
      </nav>
    </div>

    <div class="header-right">
      <div class="notification-bell">
        <i class="fi fi-sr-bell"></i>
        <span class="notification-count"><?= $total_orders > 0 ? $total_orders : '0'; ?></span>
      </div>

      <div class="user-profile">
        <div class="user-avatar">
          <?php echo strtoupper(substr($fetch['customerfirst'], 0, 1)); ?>
        </div>
        <div class="user-info">
          <span class="user-name"><?php echo htmlspecialchars($fetch['customerfirst'] . ' ' . $fetch['customerlast']); ?></span>
          <span class="user-role">Customer</span>
        </div>
      </div>
    </div>
  </header>

  <!-- ORIGINAL SIDEBAR (unchanged) -->
  <aside class="sidebar">
    <div class="logo">
      <img src="../customers/img/localeats_logo.png" alt="Logo">
    </div>
    <ul class="menu">
      <li>
        <a href="customer_dashboard.php">
          <i class="fi fi-sr-house-chimney"></i>
          <span>Dashboard</span>
        </a>
      </li>

      <li>
        <a href="#" class="active">
          <i class="fi fi-sr-delivery-man"></i>
          <span>My Orders</span>
        </a>
      </li>

      <li>
        <a href="customer_profile.php">
          <i class="fi fi-sr-user"></i>
          <span>Profile</span>
        </a>
      </li>
      <li class="logout-container">
        <a href="../logout.php">
          <i class="fi fi-sr-sign-out-alt"></i>
          <span>Logout</span>
        </a>
      </li>
    </ul>
  </aside>

  <!-- ORIGINAL MAIN CONTENT -->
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

    <!-- ORIGINAL TABLE -->
    <table class="table table-bordered text-center align-middle mt-4">
      <thead class="title-head">
        <tr>
          <th>Food Name</th>
          <th>Category</th>
          <th>Quantity</th>
          <th>Description</th>
          <th>Price</th>
          <th>Status</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!empty($menu_items)): ?>
          <?php foreach ($menu_items as $item): ?>
            <tr>
              <td><?= htmlspecialchars($item['item_name']); ?></td>
              <td><?= htmlspecialchars($item['category']); ?></td>
              <td><?= htmlspecialchars($item['quantity']); ?></td>
              <td>
                <button class="btn btn-sm btn-outline-primary"
                  data-toggle="modal"
                  data-target="#descriptionModal"
                  data-description="<?= htmlspecialchars($item['special_instruction']); ?>">
                  <i class="fi fi-sr-overview"></i>
                </button>
              </td>
              <td>₱<?= number_format($item['total_price'], 2); ?></td>
              <td>
                <?php
                $status_class = 'badge-';
                switch ($item['status']) {
                  case 'Available':
                    $status_class .= 'available';
                    break;
                  case 'pending':
                    $status_class .= 'pending';
                    break;
                  case 'Preparing':
                    $status_class .= 'preparing';
                    break;
                  case 'Out for Delivery':
                    $status_class .= 'out-for-delivery';
                    break;
                  case 'Delivered':
                    $status_class .= 'delivered';
                    break;
                  case 'Cancelled':
                    $status_class .= 'cancelled';
                    break;
                  default:
                    $status_class .= 'pending';
                }
                ?>
                <span class="badge <?= $status_class; ?>">
                  <?= htmlspecialchars($item['status']); ?>
                </span>
              </td>
              <td>
                <div class="action-buttons">
                  <?php if ($item['status'] == 'pending'): ?>
                    <!-- Edit button - shows modal to cancel order -->
                    <button class="btn btn-sm btn-cancel"
                      data-toggle="modal"
                      data-target="#editOrderModal"
                      data-order-id="<?= $item['order_id']; ?>"
                      data-order-name="<?= htmlspecialchars($item['item_name']); ?>"
                      data-current-status="<?= htmlspecialchars($item['status']); ?>">
                      <i class="fi fi-sr-pencil"></i> Cancel
                    </button>

                    <!-- Delete button -->
                    <a href="customers-php/delete_order.php?id=<?= $item['order_id']; ?>"
                      class="btn btn-sm btn-danger"
                      title="Delete"
                      onclick="return confirm('Are you sure you want to delete this order?');">
                      <i class="fi fi-sr-trash"></i>
                    </a>
                  <?php else: ?>
                    <!-- Disabled edit button for non-pending orders -->
                    <button class="btn btn-sm btn-edit-disabled" disabled title="Editing only available for Pending orders">
                      <i class="fi fi-sr-pencil"></i> Edit
                    </button>

                    <!-- Disabled delete button for non-pending orders -->
                    <button class="btn btn-sm btn-edit-disabled" disabled title="Deletion only available for Pending orders">
                      <i class="fi fi-sr-trash"></i>
                    </button>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr>
            <td colspan="8" class="text-center py-4">
              <div class="text-muted">
                <i class="fi fi-sr-menu-food" style="font-size: 48px;"></i>
                <p class="mt-2">You haven't placed any orders yet.</p>
                <a href="customer_dashboard.php" class="btn btn-primary mt-2">
                  <i class="fi fi-sr-shopping-cart"></i> Order Now
                </a>
              </div>
            </td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>

    <!-- Edit Order Modal (for cancelling pending orders) -->
    <div class="modal fade" id="editOrderModal" tabindex="-1" role="dialog" aria-labelledby="editOrderModalLabel" aria-hidden="true">
      <div class="modal-dialog" role="document">
        <div class="modal-content">
          <form method="POST" action="">
            <div class="modal-header">
              <h5 class="modal-title" id="editOrderModalLabel">Cancel Order</h5>
              <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
              </button>
            </div>
            <div class="modal-body">
              <input type="hidden" name="order_id" id="editOrderId">

              <div class="form-group">
                <label for="editOrderName">Order Item</label>
                <input type="text" class="form-control" id="editOrderName" readonly>
              </div>

              <div class="form-group">
                <label for="editCurrentStatus">Current Status</label>
                <input type="text" class="form-control" id="editCurrentStatus" readonly>
              </div>

              <div class="form-group">
                <label for="status">Update Status to:</label>
                <select class="form-control" id="status" name="status" required>
                  <option value="Cancelled">Cancelled</option>
                  <!-- You can add more status options if needed -->
                </select>
                <small class="text-muted">Note: You can only cancel orders with "Pending" status.</small>
              </div>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
              <button type="submit" name="update_order" class="btn btn-primary">Update Order</button>
            </div>
          </form>
        </div>
      </div>
    </div>

    <!-- Description Modal -->
    <div class="modal fade" id="descriptionModal" tabindex="-1" role="dialog" aria-labelledby="descriptionModalLabel" aria-hidden="true">
      <div class="modal-dialog" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="descriptionModalLabel">Order Details</h5>
            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
              <span aria-hidden="true">&times;</span>
            </button>
          </div>
          <div class="modal-body">
            <div class="form-group">
              <label for="descriptionText">Special Instructions</label>
              <textarea class="form-control" id="descriptionText" rows="5" readonly></textarea>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
          </div>
        </div>
      </div>
    </div>

  </div>

  <script src="https://code.jquery.com/jquery-3.4.1.slim.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/popper.js@1.16.0/dist/umd/popper.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.4.1/dist/js/bootstrap.min.js"></script>
  <script>
    // Handle description modal
    $('#descriptionModal').on('show.bs.modal', function(event) {
      var button = $(event.relatedTarget);
      var description = button.data('description');
      var modal = $(this);
      modal.find('#descriptionText').val(description);
    });

    // Handle edit order modal
    $('#editOrderModal').on('show.bs.modal', function(event) {
      var button = $(event.relatedTarget);
      var orderId = button.data('order-id');
      var orderName = button.data('order-name');
      var currentStatus = button.data('current-status');

      var modal = $(this);
      modal.find('#editOrderId').val(orderId);
      modal.find('#editOrderName').val(orderName);
      modal.find('#editCurrentStatus').val(currentStatus);

      // If status is not "Pending", disable the cancel option
      if (currentStatus !== 'pending') {
        modal.find('#status').prop('disabled', true);
        modal.find('button[type="submit"]').prop('disabled', true);
        modal.find('.modal-title').text('Cannot Cancel Order');
        modal.find('#status').html('<option value="">Cannot cancel - Order is already ' + currentStatus + '</option>');
      } else {
        modal.find('#status').prop('disabled', false);
        modal.find('button[type="submit"]').prop('disabled', false);
        modal.find('.modal-title').text('Cancel Order');
        modal.find('#status').html('<option value="Cancelled">Cancelled</option>');
      }
    });

    // Toggle notification bell
    $('.notification-bell').click(function() {
      alert('You have <?= $total_orders; ?> order(s)');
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

    // Confirm before cancelling order
    $('form').submit(function() {
      var status = $('#status').val();
      if (status === 'Cancelled') {
        return confirm('Are you sure you want to cancel this order? This action cannot be undone.');
      }
      return true;
    });
  </script>
</body>

</html>