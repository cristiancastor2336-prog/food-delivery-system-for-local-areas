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

// NEW: Fetch total pending orders for notification count
try {
    $order_stmt = $conn->prepare("SELECT COUNT(*) as total_orders FROM orders WHERE seller_id = :seller_id AND order_status IN ('pending', 'processing')");
    $order_stmt->bindParam(':seller_id', $seller_id, PDO::PARAM_INT);
    $order_stmt->execute();
    $order_result = $order_stmt->fetch(PDO::FETCH_ASSOC);
    $total_orders = $order_result['total_orders'] ?? 0;
} catch (PDOException $e) {
    $total_orders = 0;
    // Log error but don't break the page
    error_log("Error fetching order count: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Seller | Menu</title>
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
      padding: 25px;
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

    .search-bar input {
      width: 100%;
      padding: 10px 15px;
      border: none;
      border-radius: 20px;
      outline: none;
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

    /* Image upload styles */
    .custom-file-upload {
        display: inline-block;
        padding: 10px 25px;
        color: #e69500;
        border: 1.5px solid #e69500;
        border-radius: 6px;
        cursor: pointer;
        font-weight: 500;
        transition: all 0.3s ease;
        background-color: #fff;
    }

    .custom-file-upload:hover {
        background-color: #e69500;
        color: #fff;
    }

    input[type="file"] {
        display: none;
    }

    .image-preview {
        width: 100%;
        max-width: 250px;
        height: 180px;
        border: 1.5px dashed #e69500;
        border-radius: 8px;
        margin-bottom: 10px;
        object-fit: cover;
        display: none;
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

    .logout a:hover {
      background-color: red;
      color: white;
    }
  </style>
</head>
<body>

    <header class="main-header">
      <div class="header-left">
        <h1 class="page-title">My Menu</h1>
        <nav aria-label="breadcrumb">
          <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="seller_dashboard.php">Dashboard</a></li>
            <li class="breadcrumb-item active">Menu</li>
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
            <a href="order.php">
              <i class="fi fi-sr-order-history"></i>
              <span>Orders</span>
            </a>
        </li>

        <li>
            <a href="#" class="active">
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

      <div class="topbar">
        <h4>Menu</h4>
        <div class="text-right mt-2">
          <button class="btn font-weight-bold px-4" data-target="#addFoodModal" data-toggle="modal">+ Add Menu</button>
        </div>
      </div>

      <!-- Display PHP Session Messages -->
      <?php if (isset($_SESSION['message'])): ?>
        <div class="alert alert-info">
          <?php 
          echo $_SESSION['message']; 
          unset($_SESSION['message']);
          ?>
        </div>
      <?php endif; ?>

      <table class="table table-bordered text-center align-middle mt-4">
          <thead class="title-head">
            <tr>
              <th>Image</th>
              <th>Name</th>
              <th>Category</th>
              <th>Status</th>
              <th>Description</th>
              <th>Price</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!empty($menu_items)): ?>
              <?php foreach ($menu_items as $item): ?>
                <tr>
                  <td>
                    <?php 
                      $imgPath = "uploads/" . $item['image'];
                      if (!empty($item['image']) && file_exists($imgPath)) {
                          echo '<img src="'. $imgPath .'" style="width:80px;height:80px;border-radius:8px;object-fit:cover;">';
                      } else {
                          echo '<img src="uploads/placeholder.png" style="width:80px;height:80px;border-radius:8px;object-fit:cover;">';
                      }
                    ?>
                  </td>
                  <td class="alignment"><?= htmlspecialchars($item['food_name']); ?></td>
                  <td><?= htmlspecialchars($item['category']); ?></td>
                  <td>
                    <span class="badge badge-<?= $item['status'] == 'Available' ? 'success' : 'danger'; ?>">
                      <?= htmlspecialchars($item['status']); ?>
                    </span>
                  </td>
                  <td>
                    <button class="btn btn-sm btn-outline-primary description-btn" 
                            data-toggle="modal" 
                            data-target="#descriptionModal" 
                            data-description="<?= htmlspecialchars($item['description']); ?>">
                      <i class="fi fi-sr-overview"></i>
                    </button>
                  </td>
                  <td>₱<?= number_format($item['price']); ?></td>
                  <td>
                    <div class="edit-delete">
                      <a href="#<?= $item['seller_id']; ?>" class="text-primary mr-2">
                        <i class="fi fi-sr-pencil"></i>
                      </a>
                      <a href="seller-php/menu_delete.php?id=<?php echo $item['menu_id']; ?>" 
                        class="action-btn btn-delete text-danger" 
                        title="Delete"
                        onclick="return confirm('Are you sure you want to delete this menu item?');">
                          <i class="fi fi-sr-trash"></i>
                      </a> 
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="7" class="text-center py-4">
                  <div class="text-muted">
                    <i class="fi fi-sr-menu-food" style="font-size: 48px;"></i>
                    <p class="mt-2">No food items found.</p>
                  </div>
                </td>
              </tr>
            <?php endif; ?>
          </tbody>
      </table>

      <!-- Loading Overlay -->
      <div class="loading-overlay" id="loadingOverlay">
        <div class="spinner-border" role="status">
          <span class="sr-only">Loading...</span>
        </div>
      </div>

      <!-- Description Modal -->
      <div class="modal fade" id="descriptionModal" tabindex="-1" role="dialog" aria-labelledby="descriptionModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
          <div class="modal-content">
            <div class="modal-header">
              <h5 class="modal-title" id="descriptionModalLabel">Food Description</h5>
              <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
              </button>
            </div>
            <div class="modal-body">
              <div class="form-group">
                <h6 id="foodNameDisplay" class="text-primary mb-3"></h6>
                <label for="descriptionText">Description</label>
                <textarea class="form-control" id="descriptionText" rows="5" readonly></textarea>
              </div>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
            </div>
          </div>
        </div>
      </div>

      <!-- Add Food Modal -->
      <div class="modal fade" id="addFoodModal" tabindex="-1" role="dialog" aria-labelledby="addFoodModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
          <div class="modal-content">
            <form id="addFoodForm" action="seller-php/add_menu.php" method="POST" enctype="multipart/form-data">
              <div class="modal-header">
                <h5 class="modal-title" id="addFoodModalLabel">Add New Food Item</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                  <span>&times;</span>
                </button>
              </div>

              <div class="modal-body">
                <div class="form-row">
                  <div class="form-group col-md-6">
                    <label for="foodStatus">Status</label>
                    <input type="text" class="form-control" id="foodStatus" name="status" value="Available" readonly style="background-color: white; cursor: default;">
                  </div>

                  <div class="form-group col-md-6">
                    <label for="foodName">Name</label>
                    <input type="text" class="form-control" id="foodName" name="food_name" placeholder="Enter food name" required>
                  </div>
                </div>

                <div class="form-row">
                  <div class="form-group col-md-6">
                    <label for="foodCategory">Category</label>
                    <select class="form-control" id="foodCategory" name="category" required>
                      <option value="" disabled selected>Select category</option>
                      <option value="Seafood">Seafood</option>
                      <option value="Meat">Meat</option>
                      <option value="Gulay">Gulay</option>
                      <option value="Soups">Soups</option>
                      <option value="Fastfood">Fastfood</option>
                    </select>
                  </div>

                  <div class="form-group col-md-6">
                    <label for="foodPrice">Price</label>
                    <input type="number" class="form-control" id="foodPrice" name="price" placeholder="Enter price" step="0.01" min="0" required>
                  </div>
                </div>

                <div class="form-group">
                  <label for="foodDescription">Description</label>
                  <textarea class="form-control" id="foodDescription" name="description" rows="3" placeholder="Enter description" required></textarea>
                </div>

                <div class="form-group">
                  <label for="image">Food Image</label><br>
                  <img id="imagePreview" class="image-preview" alt="Image Preview">
                  <label class="custom-file-upload">
                      <input type="file" name="image" id="image" accept="image/*" required>
                      Upload Image
                  </label>
                </div>
              </div>

              <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success" id="addFoodBtn">Add Food</button>
              </div>
            </form>
          </div>
        </div>
      </div>

    </div>

    <script src="https://code.jquery.com/jquery-3.4.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/popper.js@1.16.0/dist/umd/popper.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.4.1/dist/js/bootstrap.min.js"></script>
    <script>
    function previewImage(inputId, imgId) {
        const input = document.getElementById(inputId);
        const preview = document.getElementById(imgId);
        input.addEventListener('change', function() {
            const file = this.files[0];
            if (file) {
                const reader = new FileReader();
                preview.style.display = "block";
                reader.onload = function(e) {
                    preview.src = e.target.result;
                };
                reader.readAsDataURL(file);
            } else {
                preview.style.display = "none";
                preview.removeAttribute("src");
            }
        });
    }

    previewImage("image", "imagePreview");

    // Handle description modal
    $(document).ready(function() {
        // When description modal is about to be shown
        $('#descriptionModal').on('show.bs.modal', function (event) {
            var button = $(event.relatedTarget); // Button that triggered the modal
            var description = button.data('description'); // Extract description from data-* attributes
            var foodName = button.data('foodname'); // Extract food name from data-* attributes
            
            var modal = $(this);
            modal.find('#descriptionText').val(description);
            modal.find('#foodNameDisplay').text(foodName);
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

        // Handle form submission with loading and browser alerts
        $('#addFoodForm').on('submit', function(e) {
            e.preventDefault();
            
            // Show loading spinner
            $('#loadingOverlay').show();
            
            // Create FormData object
            var formData = new FormData(this);
            
            // Submit via AJAX
            $.ajax({
                url: 'seller-php/add_menu.php',
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                success: function(response) {
                    // Hide loading spinner
                    $('#loadingOverlay').hide();
                    
                    try {
                        var result = JSON.parse(response);
                        if (result.success) {
                            // Close the add food modal
                            $('#addFoodModal').modal('hide');
                            
                            // Show browser alert
                            alert('✅ Success!\n\nFood item has been successfully added to the menu.');
                            
                            // Reset the form
                            $('#addFoodForm')[0].reset();
                            $('#imagePreview').hide();
                            
                            // Reload the page to show new item
                            location.reload();
                        } else {
                            // Show error alert
                            alert('❌ Error!\n\n' + result.message);
                        }
                    } catch(e) {
                        // If response is not JSON, assume success
                        $('#addFoodModal').modal('hide');
                        alert('Food item has been successfully added to the menu.');
                        
                        // Reset the form
                        $('#addFoodForm')[0].reset();
                        $('#imagePreview').hide();
                        
                       
                    }
                },
                error: function(xhr, status, error) {
                    // Hide loading spinner
                    $('#loadingOverlay').hide();
                    
                    // Show error alert
                    alert('Error!\n\nFailed to add food item: ' + error + '\n\nPlease try again.');
                }
            });
        });
    });
    </script>
</body>
</html>