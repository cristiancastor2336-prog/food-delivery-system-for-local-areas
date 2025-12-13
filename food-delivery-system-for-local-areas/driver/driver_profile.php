<?php
session_start();
include('../sellers/seller-php/conn.php'); // Adjust path as needed

if (!isset($_SESSION['user'])) {
    header('location: ../customers/customer_login.php');
    exit();
}

if (!isset($_SESSION['user_id'])) {
    header('location: ../customers/customer_login.php');
    exit();
}

$driver_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 0;
$message = '';
$error = '';

// Fetch driver data
try {
    $sql = $conn->prepare("SELECT * FROM `driver` WHERE `driver_id` = ?");
    $sql->execute([$driver_id]);
    $fetch = $sql->fetch(PDO::FETCH_ASSOC);
    
    if (!$fetch) {
        $_SESSION['message'] = "Driver not found. Please login again.";
        header('location: ../customers/customer_login.php');
        exit();
    }
} catch (PDOException $e) {
    $_SESSION['message'] = "Error fetching driver data: " . $e->getMessage();
    header('location: ../customers/customer_login.php');
    exit();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $first_name = trim($_POST['first_name']);
    $last_name = trim($_POST['last_name']);
    $email = trim($_POST['email']);
    $address = trim($_POST['address']);
    $license = trim($_POST['license']);
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Basic validation
    if (empty($first_name) || empty($last_name) || empty($email) || empty($address)) {
        $error = "Please fill in all required fields.";
    } else {
        try {
            // Check if email already exists (excluding current driver)
            $check_email = $conn->prepare("SELECT driver_id FROM driver WHERE driver_email = ? AND driver_id != ?");
            $check_email->execute([$email, $driver_id]);
            
            if ($check_email->rowCount() > 0) {
                $error = "Email already exists. Please use a different email.";
            } else {
                // Start building update query
                $update_fields = [];
                $params = [];
                
                // Add basic fields
                $update_fields[] = "driver_first = ?";
                $params[] = $first_name;
                
                $update_fields[] = "driver_last = ?";
                $params[] = $last_name;
                
                $update_fields[] = "driver_email = ?";
                $params[] = $email;
                
                $update_fields[] = "driver_address = ?";
                $params[] = $address;
                
                // Add license number
                $update_fields[] = "license = ?";
                $params[] = $license;
                
                // Handle password change if provided
                if (!empty($current_password) && !empty($new_password) && !empty($confirm_password)) {
                    // Verify current password
                    if (password_verify($current_password, $fetch['driver_password'])) {
                        if ($new_password === $confirm_password) {
                            // Validate password strength
                            if (strlen($new_password) >= 8) {
                                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                                $update_fields[] = "driver_password = ?";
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
                    $error = "Please fill all password fields to change password.";
                }
                
                // If no error, update the database
                if (empty($error)) {
                    $params[] = $driver_id; // For WHERE clause
                    
                    $update_query = "UPDATE driver SET " . implode(", ", $update_fields) . " WHERE driver_id = ?";
                    $update_stmt = $conn->prepare($update_query);
                    
                    if ($update_stmt->execute($params)) {
                        $message = "Profile updated successfully!";
                        
                        // Refresh driver data
                        $sql = $conn->prepare("SELECT * FROM `driver` WHERE `driver_id` = ?");
                        $sql->execute([$driver_id]);
                        $fetch = $sql->fetch(PDO::FETCH_ASSOC);
                        
                        // Update session variables if needed
                        $_SESSION['user'] = $fetch['driver_email'];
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

// Fetch total orders for notification count
try {
    $order_stmt = $conn->prepare("SELECT COUNT(*) as total_orders FROM orders WHERE driver_id = :driver_id AND order_status IN ('completed', 'delivered')");
    $order_stmt->bindParam(':driver_id', $driver_id, PDO::PARAM_INT);
    $order_stmt->execute();
    $order_result = $order_stmt->fetch(PDO::FETCH_ASSOC);
    $total_orders = $order_result['total_orders'] ?? 0;
} catch (PDOException $e) {
    $total_orders = 0;
    error_log("Error fetching order count: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Driver | Profile</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.4.1/dist/css/bootstrap.min.css" crossorigin="anonymous">
  <link rel='stylesheet' href='https://cdn-uicons.flaticon.com/3.0.0/uicons-solid-rounded/css/uicons-solid-rounded.css'>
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
      padding: 110px 25px 25px 25px;
      min-height: 100vh;
      background-color: #f8f9fa;
    }
    
    /* Profile Card Styles */
    .profile-card {
      background: white;
      border-radius: 12px;
      box-shadow: 0 5px 20px rgba(0, 0, 0, 0.05);
      padding: 30px;
      margin-bottom: 30px;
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
      font-size: 24px;
    }
    
    .profile-info p {
      margin: 5px 0 0 0;
      color: #7f8c8d;
    }
    
    .driver-id-badge {
      display: inline-block;
      background: #f8f9fa;
      padding: 4px 12px;
      border-radius: 20px;
      font-size: 14px;
      color: #e67e22;
      border: 1px solid #e3e6f0;
      margin-top: 8px;
    }
    
    .form-section {
      margin-bottom: 25px;
    }
    
    .form-section h5 {
      color: #2c3e50;
      margin-bottom: 20px;
      padding-bottom: 10px;
      border-bottom: 1px solid #eee;
      font-weight: 600;
    }
    
    .required::after {
      content: " *";
      color: #e74c3c;
    }
    
    .alert {
      border-radius: 8px;
      border: none;
      padding: 15px 20px;
      margin-bottom: 20px;
    }
    
    .alert-success {
      background-color: #d4edda;
      color: #155724;
      border-left: 4px solid #28a745;
    }
    
    .alert-danger {
      background-color: #f8d7da;
      color: #721c24;
      border-left: 4px solid #dc3545;
    }
    
    .form-control {
      border-radius: 8px;
      border: 1px solid #ddd;
      padding: 12px 15px;
      transition: all 0.3s;
      font-size: 15px;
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
      font-size: 15px;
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
      font-size: 15px;
    }
    
    .password-toggle {
      cursor: pointer;
      position: absolute;
      right: 15px;
      top: 50%;
      transform: translateY(-50%);
      color: #7f8c8d;
      z-index: 10;
    }
    
    .input-group {
      position: relative;
    }
    
    .form-text.text-muted {
      font-size: 13px;
      margin-top: 5px;
    }
    
    label {
      font-weight: 500;
      color: #495057;
      margin-bottom: 8px;
    }
    
    @media (max-width: 768px) {
      .main-header {
        left: 0;
        padding: 15px;
      }
      
      .sidebar {
        display: none;
      }
      
      .main-content {
        margin-left: 0;
        padding: 90px 15px 15px 15px;
      }
      
      .profile-header {
        flex-direction: column;
        text-align: center;
      }
      
      .profile-avatar {
        margin-right: 0;
        margin-bottom: 15px;
      }
      
      .header-right {
        gap: 15px;
      }
      
      .user-profile {
        padding: 8px 12px;
      }
      
      .page-title {
        font-size: 20px;
      }
      
      .profile-card {
        padding: 20px;
      }
    }

    .logout a:hover {
      background-color: red;
    }
  </style>
</head>
<body>

<header class="main-header">
  <div class="header-left">
    <h1 class="page-title">My Profile</h1>
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="driver_dashboard.php">Dashboard</a></li>
        <li class="breadcrumb-item active">Profile</li>
      </ol>
    </nav>
  </div>
  
  <div class="header-right">
    <div class="notification-bell">
      <i class="fi fi-sr-bell"></i>
      <?php if($total_orders > 0): ?>
        <span class="notification-count"><?= $total_orders; ?></span>
      <?php endif; ?>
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
    <img src="../customers/img/localeats_logo.png" alt="Localeats Logo">
  </div>
  <ul class="menu">
    <li>
      <a href="driver_dashboard.php">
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
      <a href="#" class="active">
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
  <?php if ($message): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
      <i class="fi fi-sr-check-circle mr-2"></i>
      <?php echo $message; ?>
      <button type="button" class="close" data-dismiss="alert" aria-label="Close">
        <span aria-hidden="true">&times;</span>
      </button>
    </div>
  <?php endif; ?>
  
  <?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
      <i class="fi fi-sr-exclamation mr-2"></i>
      <?php echo $error; ?>
      <button type="button" class="close" data-dismiss="alert" aria-label="Close">
        <span aria-hidden="true">&times;</span>
      </button>
    </div>
  <?php endif; ?>
  
  <div class="profile-card">
    <div class="profile-header">
      <div class="profile-avatar">
        <?php echo strtoupper(substr($fetch['driver_first'], 0, 1)); ?>
      </div>
      <div class="profile-info">
        <h3><?php echo htmlspecialchars($fetch['driver_first'] . ' ' . $fetch['driver_last']); ?></h3>
        <p><?php echo htmlspecialchars($fetch['driver_email']); ?></p>
        <span class="driver-id-badge">Driver ID: <?php echo $driver_id; ?></span>
      </div>
    </div>
    
    <form method="POST" action="">
      <div class="form-section">
        <h5>Personal Information</h5>
        <div class="row">
          <div class="col-md-6">
            <div class="form-group">
              <label for="first_name" class="required">First Name</label>
              <input type="text" class="form-control" id="first_name" name="first_name" 
                     value="<?php echo htmlspecialchars($fetch['driver_first']); ?>" required>
            </div>
          </div>
          <div class="col-md-6">
            <div class="form-group">
              <label for="last_name" class="required">Last Name</label>
              <input type="text" class="form-control" id="last_name" name="last_name" 
                     value="<?php echo htmlspecialchars($fetch['driver_last']); ?>" required>
            </div>
          </div>
        </div>
        
        <div class="row">
          <div class="col-md-6">
            <div class="form-group">
              <label for="email" class="required">Email Address</label>
              <input type="email" class="form-control" id="email" name="email" 
                     value="<?php echo htmlspecialchars($fetch['driver_email']); ?>" required>
            </div>
          </div>
          <div class="col-md-6">
            <div class="form-group">
              <label for="license">Driver License Number</label>
              <input type="text" class="form-control" id="license" name="license" 
                     value="<?php echo isset($fetch['license']) ? htmlspecialchars($fetch['license']) : ''; ?>">
              <small class="form-text text-muted">Your official driver's license number</small>
            </div>
          </div>
        </div>
        
        <div class="row">
          <div class="col-12">
            <div class="form-group">
              <label for="address" class="required">Address</label>
              <textarea class="form-control" id="address" name="address" rows="2" required><?php echo htmlspecialchars($fetch['driver_address']); ?></textarea>
            </div>
          </div>
        </div>
      </div>
      
      <div class="form-section">
        <h5>Change Password</h5>
        <small class="text-muted d-block mb-3">Leave blank if you don't want to change password</small>
        <div class="row">
          <div class="col-md-4">
            <div class="form-group">
              <label for="current_password">Current Password</label>
              <div class="input-group">
                <input type="password" class="form-control" id="current_password" name="current_password">
                <span class="password-toggle" onclick="togglePassword('current_password')">
                  <i class="fi fi-sr-eye" id="eye-current_password"></i>
                </span>
              </div>
            </div>
          </div>
          <div class="col-md-4">
            <div class="form-group">
              <label for="new_password">New Password</label>
              <div class="input-group">
                <input type="password" class="form-control" id="new_password" name="new_password">
                <span class="password-toggle" onclick="togglePassword('new_password')">
                  <i class="fi fi-sr-eye" id="eye-new_password"></i>
                </span>
              </div>
              <small class="form-text text-muted">Minimum 8 characters</small>
            </div>
          </div>
          <div class="col-md-4">
            <div class="form-group">
              <label for="confirm_password">Confirm New Password</label>
              <div class="input-group">
                <input type="password" class="form-control" id="confirm_password" name="confirm_password">
                <span class="password-toggle" onclick="togglePassword('confirm_password')">
                  <i class="fi fi-sr-eye" id="eye-confirm_password"></i>
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>
      
      <div class="d-flex justify-content-end mt-4 pt-3 border-top">
        <a href="driver_dashboard.php" class="btn btn-secondary mr-3">Cancel</a>
        <button type="submit" class="btn btn-primary">Update Profile</button>
      </div>
    </form>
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
      if (newPassword.length < 8) {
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