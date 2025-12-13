<?php
session_start();
include('customers-php/customer-conn/login_conn.php');
include('../sellers/seller-php/conn.php');

if (!isset($_SESSION['user'])) {
    header('location: customer_login.php');
    exit();
}

// Get the logged-in customer ID
$customer_id = $_SESSION['user'];

// Fetch customer details
$customer_id_session = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 0;
$message = '';
$error = '';

// Fetch customer data
try {
    $sql = $conn->prepare("SELECT * FROM `customerr` WHERE `customer_id` = ?");
    $sql->execute([$customer_id_session]);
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

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $first_name = trim($_POST['customerfirst']);
    $last_name = trim($_POST['customerlast']);
    $email = trim($_POST['customeremail']);
    $address = trim($_POST['customer_address']);
    $current_password = isset($_POST['current_password']) ? $_POST['current_password'] : '';
    $new_password = isset($_POST['new_password']) ? $_POST['new_password'] : '';
    $confirm_password = isset($_POST['confirm_password']) ? $_POST['confirm_password'] : '';
    
    // Basic validation
    if (empty($first_name) || empty($last_name) || empty($email) || empty($address)) {
        $error = "Please fill in all required fields.";
    } else {
        try {
            // Check if email already exists (excluding current customer)
            $check_email = $conn->prepare("SELECT customer_id FROM customerr WHERE customeremail = ? AND customer_id != ?");
            $check_email->execute([$email, $customer_id_session]);
            
            if ($check_email->rowCount() > 0) {

            } else {
                // Start building update query
                $update_fields = [];
                $params = [];
                
                // Add basic fields
                $update_fields[] = "customerfirst = ?";
                $params[] = $first_name;
                
                $update_fields[] = "customerlast = ?";
                $params[] = $last_name;
                
                $update_fields[] = "customeremail = ?";
                $params[] = $email;
                
                $update_fields[] = "customer_address = ?";
                $params[] = $address;
                
                // Handle password change if provided
                if (!empty($current_password) && !empty($new_password) && !empty($confirm_password)) {
                    // Verify current password
                    if (password_verify($current_password, $fetch['customerpass'])) {
                        if ($new_password === $confirm_password) {
                            // Validate password strength
                            if (strlen($new_password) >= 8) {
                                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                                $update_fields[] = "customerpass = ?";
                                $params[] = $hashed_password;
                            } else {
                                $error = "New password must be at least 8 characters long.";
                            }
                        } else {
                            $error = "New passwords do not match.";
                        }
                    } else {
                        $error = "Current password is incorrect.";
                    }
                } elseif (!empty($current_password) || !empty($new_password) || !empty($confirm_password)) {
                }
                
                // If no error, update the database
                if (empty($error)) {
                    $params[] = $customer_id_session; // For WHERE clause
                    
                    $update_query = "UPDATE customerr SET " . implode(", ", $update_fields) . " WHERE customer_id = ?";
                    $update_stmt = $conn->prepare($update_query);
                    
                    if ($update_stmt->execute($params)) {
                        
                        // Refresh customer data
                        $sql = $conn->prepare("SELECT * FROM `customerr` WHERE `customer_id` = ?");
                        $sql->execute([$customer_id_session]);
                        $fetch = $sql->fetch(PDO::FETCH_ASSOC);
                        
                        // Update session variables if needed
                        $_SESSION['user'] = $fetch['customeremail'];
                    } else {
                        $error = "Failed to update profile. Please try again.";
                    }
                }
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

// Get customer orders count for notification
try {
    $orders_sql = $conn->prepare("SELECT COUNT(*) as order_count FROM orders WHERE customer_id = ?");
    $orders_sql->execute([$customer_id_session]);
    $orders_data = $orders_sql->fetch(PDO::FETCH_ASSOC);
    $total_orders = $orders_data['order_count'] ?? 0;
} catch (PDOException $e) {
    $total_orders = 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Customer | My Profile</title>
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

    /* ORIGINAL SIDEBAR STYLES */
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
    }

    /* Profile Form Styles */
    .profile-container {
      max-width: 1200px;
      margin: 0 auto;
    }

    .profile-card {
      background: white;
      border-radius: 10px;
      box-shadow: 0 2px 10px rgba(0,0,0,0.1);
      padding: 30px;
    }

    .profile-header {
      display: flex;
      align-items: center;
      margin-bottom: 30px;
      padding-bottom: 20px;
      border-bottom: 1px solid #eee;
    }
    
    .profile-avatar {
      width: 80px;
      height: 80px;
      border-radius: 50%;
      background: linear-gradient(135deg, #e67e22, #f39c12);
      display: flex;
      align-items: center;
      justify-content: center;
      color: white;
      font-weight: 600;
      font-size: 32px;
      margin-right: 20px;
      box-shadow: 0 5px 15px rgba(230, 126, 34, 0.3);
    }
    
    .profile-info h3 {
      margin: 0;
      color: #2c3e50;
      font-weight: 600;
    }
    
    .profile-info p {
      margin: 5px 0 0 0;
      color: #7f8c8d;
    }

    .form-section {
      margin-bottom: 30px;
      padding-bottom: 20px;
      border-bottom: 1px solid #eee;
    }

    .form-section h5 {
      color: #2c3e50;
      font-weight: 600;
      margin-bottom: 20px;
      padding-bottom: 10px;
      display: inline-block;
    }

    label.required:after {
      content: " *";
      color: #e74c3c;
    }

    .password-toggle {
      cursor: pointer;
      background: #f8f9fa;
      border: 1px solid #ced4da;
      border-left: none;
      padding: 0 15px;
      display: flex;
      align-items: center;
      border-radius: 0 .25rem .25rem 0;
    }

    .input-group .form-control:focus {
      z-index: 1;
    }

    /* Alert Styles */
    .alert {
        margin: 10px 0 20px 0;
        padding: 15px;
        border-radius: 5px;
        border: 1px solid transparent;
    }
    
    .alert-info {
        background-color: #d1ecf1;
        border-color: #bee5eb;
        color: #0c5460;
    }
    
    .alert-danger {
        background-color: #f8d7da;
        border-color: #f5c6cb;
        color: #721c24;
    }

    .alert-success {
        background-color: #d4edda;
        border-color: #c3e6cb;
        color: #155724;
    }

    .form-control {
      border-radius: 8px;
      border: 1px solid #ddd;
      padding: 12px 15px;
      transition: all 0.3s;
    }
    
    .form-control:focus {
      border-color: #e67e22;
      box-shadow: 0 0 0 0.2rem rgba(230, 126, 34, 0.25);
    }
    
    .btn-primary {
      background-color: #e67e22;
      border-color: #e67e22;
      border-radius: 8px;
      padding: 12px 30px;
      font-weight: 500;
      transition: all 0.3s;
    }
    
    .btn-primary:hover, .btn-primary:focus {
      background-color: #d35400;
      border-color: #d35400;
      transform: translateY(-2px);
      box-shadow: 0 5px 15px rgba(230, 126, 34, 0.3);
    }
    
    .btn-secondary {
      border-radius: 8px;
      padding: 12px 30px;
      font-weight: 500;
    }

    .password-toggle {
      cursor: pointer;
      position: absolute;
      right: 15px;
      top: 50%;
      transform: translateY(-50%);
      color: #7f8c8d;
    }
    
    .input-group {
      position: relative;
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

    @media (max-width: 768px) {
      .main-header {
        left: 0;
        padding: 15px;
      }
      
      .sidebar {
        transform: translateX(-100%);
        transition: transform 0.3s ease;
      }
      
      .sidebar.active {
        transform: translateX(0);
      }
      
      .main-content {
        margin-left: 0;
      }
    }
  </style>
</head>
<body>
    <!-- NEW PROFESSIONAL HEADER -->
    <header class="main-header">
      <div class="header-left">
        <h1 class="page-title">My Profile</h1>
        <nav aria-label="breadcrumb">
          <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="customer_dashboard.php">Dashboard</a></li>
            <li class="breadcrumb-item active">Profile</li>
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

    <!-- ORIGINAL SIDEBAR -->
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
            <a href="customer_order.php">
              <i class="fi fi-sr-delivery-man"></i>
              <span>My Orders</span>
            </a>
        </li>

        <li>
            <a href="customer_profile.php" class="active">
              <i class="fi fi-sr-user"></i>
              <span>Profile</span>
            </a>
        </li>
         <li class="logout-container">
            <a href="customers-php/customer-logout.php">
              <i class="fi fi-sr-sign-out-alt"></i>
              <span>Logout</span>
            </a>
          </li>
        </ul>
    </aside>

    <!-- MAIN CONTENT -->
    <div class="main-content">
      <div class="profile-container">
        <?php if ($message): ?>
          <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($message); ?>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
              <span aria-hidden="true">&times;</span>
            </button>
          </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
          <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($error); ?>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
              <span aria-hidden="true">&times;</span>
            </button>
          </div>
        <?php endif; ?>
        
        <div class="profile-card">
          <div class="profile-header">
            <div class="profile-avatar">
              <?php echo strtoupper(substr($fetch['customerfirst'], 0, 1)); ?>
            </div>
            <div class="profile-info">
              <h3><?php echo htmlspecialchars($fetch['customerfirst'] . ' ' . $fetch['customerlast']); ?></h3>
              <p><?php echo htmlspecialchars($fetch['customeremail']); ?></p>
              <p>Customer ID: <?php echo $customer_id_session; ?></p>
            </div>
          </div>
          
          
          <form method="POST" action="">
            <div class="form-section">
              <h5>Personal Information</h5>
              <div class="row">
                <div class="col-md-6">
                  <div class="form-group">
                    <label for="customerfirst" class="required">First Name</label>
                    <input type="text" class="form-control" id="customerfirst" name="customerfirst" 
                           value="<?php echo htmlspecialchars($fetch['customerfirst']); ?>" required>
                  </div>
                </div>
                <div class="col-md-6">
                  <div class="form-group">
                    <label for="customerlast" class="required">Last Name</label>
                    <input type="text" class="form-control" id="customerlast" name="customerlast" 
                           value="<?php echo htmlspecialchars($fetch['customerlast']); ?>" required>
                  </div>
                </div>
              </div>
              
              <div class="row">
                <div class="col-md-6">
                  <div class="form-group">
                    <label for="customeremail" class="required">Email Address</label>
                    <input type="email" class="form-control" id="customeremail" name="customeremail" 
                           value="<?php echo htmlspecialchars($fetch['customeremail']); ?>" required>
                  </div>
                </div>
                <div class="col-md-6">
                  <div class="form-group">
                    <label for="customer_address" class="required">Address</label>
                    <input type="text" class="form-control" id="customer_address" name="customer_address" 
                           value="<?php echo htmlspecialchars($fetch['customer_address']); ?>" required>
                  </div>
                </div>
              </div>
            </div>
            
            <div class="form-section">
              <h5>Change Password</h5>
              <p class="text-muted small mb-3">Leave password fields empty if you don't want to change your password.</p>
              <div class="row mt-3">
                <div class="col-md-4">
                  <div class="form-group">
                    <label for="current_password">Current Password</label>
                    <div class="input-group">
                      <input type="password" class="form-control" id="current_password" name="current_password">
                      <div class="input-group-append">
                        <span class="input-group-text password-toggle" onclick="togglePassword('current_password')">
                          <i class="fi fi-sr-eye" id="eye-current_password"></i>
                        </span>
                      </div>
                    </div>
                  </div>
                </div>
                <div class="col-md-4">
                  <div class="form-group">
                    <label for="new_password">New Password</label>
                    <div class="input-group">
                      <input type="password" class="form-control" id="new_password" name="new_password">
                      <div class="input-group-append">
                        <span class="input-group-text password-toggle" onclick="togglePassword('new_password')">
                          <i class="fi fi-sr-eye" id="eye-new_password"></i>
                        </span>
                      </div>
                    </div>
                  </div>
                </div>
                <div class="col-md-4">
                  <div class="form-group">
                    <label for="confirm_password">Confirm New Password</label>
                    <div class="input-group">
                      <input type="password" class="form-control" id="confirm_password" name="confirm_password">
                      <div class="input-group-append">
                        <span class="input-group-text password-toggle" onclick="togglePassword('confirm_password')">
                          <i class="fi fi-sr-eye" id="eye-confirm_password"></i>
                        </span>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
            
            <div class="d-flex justify-content-end">
              <a href="customer_dashboard.php" class="btn btn-secondary mr-3">Cancel</a>
              <button type="submit" class="btn btn-primary">Update Profile</button>
            </div>
          </form>
        </div>
      </div>
    </div>

<script src="https://code.jquery.com/jquery-3.4.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/popper.js@1.16.0/dist/umd/popper.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.4.1/dist/js/bootstrap.min.js"></script>

<script>
// Toggle password visibility
function togglePassword(fieldId) {
  var field = document.getElementById(fieldId);
  var eyeIcon = document.getElementById('eye-' + fieldId);
  
  if (field.type === "password") {
    field.type = "text";
    eyeIcon.classList.remove('fi-sr-eye');
    eyeIcon.classList.add('fi-sr-eye-crossed');
  } else {
    field.type = "password";
    eyeIcon.classList.remove('fi-sr-eye-crossed');
    eyeIcon.classList.add('fi-sr-eye');
  }
}

// Auto-hide alerts after 5 seconds
$(document).ready(function() {
  setTimeout(function() {
    $('.alert').alert('close');
  }, 5000);
  
  // Form validation
  $('form').submit(function() {
    var newPassword = $('#new_password').val();
    var confirmPassword = $('#confirm_password').val();
    var currentPassword = $('#current_password').val();
    
    // Check if any password field is filled
    if (newPassword || confirmPassword || currentPassword) {
      // All password fields must be filled
      if (!newPassword || !confirmPassword || !currentPassword) {
        alert('Please fill all password fields to change password.');
        return false;
      }
      
      // Check password length
      if (newPassword.length < 0) {
        alert('New password must be at least 8 characters long.');
        return false;
      }
      
      // Check if passwords match
      if (newPassword !== confirmPassword) {
        alert('New passwords do not match.');
        return false;
      }
    }
    
    return true;
  });
});
</script>
</body>
</html>