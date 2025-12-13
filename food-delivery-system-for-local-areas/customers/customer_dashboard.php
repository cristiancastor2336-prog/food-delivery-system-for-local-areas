<?php
require 'customers-php/customer-conn/login_conn.php';
include('../sellers/seller-php/conn.php');
session_start();

if (!isset($_SESSION['user'])) {
    header('location: customer_login.php');
    exit();
}

if (!isset($_SESSION['user_id'])) {
    header('location: customer_login.php');
    exit();
}

try {
    // Modified query to get all necessary information including seller details
    $stmt = $conn->prepare("
        SELECT menu.*, seller.seller_id, seller.seller_first as seller_firstname, seller.seller_last as seller_lastname
        FROM menu 
        LEFT JOIN seller ON menu.seller_id = seller.seller_id
        ORDER BY menu.seller_id DESC
    ");
    $stmt->execute();
    $menu_items = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $menu_items = [];
    $_SESSION['message'] = "Error fetching menu items: " . $e->getMessage();
}

// Calculate total menu items for header stats
$total_menu_items = count($menu_items);
$available_items = count(array_filter($menu_items, function($item) {
    return isset($item['status']) && $item['status'] == 'Available';
}));

// Function to get correct image path
function getImagePath($image_path) {
    // If image path is empty, return default image
    if (empty($image_path)) {
        return 'img/default-food.jpg';
    }
    
    // Check if image exists in sellers uploads directory
    $sellers_upload_path = '../sellers/uploads/' . $image_path;
    if (file_exists($sellers_upload_path)) {
        return $sellers_upload_path;
    }
    
    // Check if image exists in uploads directory
    $upload_path = 'uploads/' . $image_path;
    if (file_exists($upload_path)) {
        return $upload_path;
    }
    
    // Return default image if original doesn't exist
    return 'img/default-food.jpg';
}

// Get customer info
$id = $_SESSION['user'];
try {
    $sql = $conn->prepare("SELECT * FROM `customerr` WHERE `customer_id` = ?");
    $sql->execute([$id]);
    $fetch = $sql->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $fetch = ['customerfirst' => 'Customer', 'customerlast' => ''];
    $_SESSION['message'] = "Error fetching customer data: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Customer | Dashboard</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.4.1/dist/css/bootstrap.min.css" crossorigin="anonymous">
  <link rel="stylesheet" href="https://cdn-uicons.flaticon.com/3.0.0/uicons-solid-rounded/css/uicons-solid-rounded.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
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
    z-index: 1000;
  }

  .carousel-inner img {
    border-radius: 20px;
    width: 100%;
    height: 220px;
    object-fit: cover;
    object-position: center bottom;
  }

  .logo {
    position: fixed;
    top: 10px;
    left: 25px;
    z-index: 1001;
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
    position: relative;
    min-height: calc(100vh - 140px);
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

  .menu a:hover,
  .menu a.active {
    background-color: orange;
    color: white;
  }

  .logout-container a {
    background-color: transparent !important;
  }

  .logout-container a:hover {
    background-color: #e61700ff !important;
    color: white !important;
  }

  /* Adjust main content for new header */
  .main-content {
    margin-left: 220px;
    padding: 30px;
    margin-top: 80px; /* Account for header height */
  }

  /* REMOVED OLD TOPBAR STYLES */
  .categories {
    margin-top: 25px;
  }

  .categories h3 {
    font-weight: 600;
    margin-bottom: 15px;
  }

  .category-icons {
    display: flex;
    justify-content: space-around;
    align-items: center;
    flex-wrap: wrap;
  }

  .category-item {
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 30px 80px;
    border-radius: 15px;
    background-color: white;
    box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
    margin: 10px;
    cursor: pointer;
  }

  .category-item:hover {
    transform: translateY(-1px);
    box-shadow: 0 8px 16px rgba(0, 0, 0, 0.15);
  }

  .category-item i {
    font-size: 50px;
    color: black;
    margin-bottom: 8px;
    transition: color 0.3s;
  }

  .category-item:hover i {
    color: orange;
  }

  .category-label {
    font-size: 14px;
    font-weight: 500;
    color: #333;
  }

  .dishes {
    margin-top: 25px;
    margin-bottom: 20px;
  }

  .menu-list {
    margin-top: 20px;
  }

  .dish-card {
    background: white;
    border-radius: 15px;
    box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
    overflow: hidden;
    height: 100%;
    display: flex;
    flex-direction: column;
  }

  .dish-card:hover {
    transform: translateY(-1px);
    box-shadow: 0 8px 16px rgba(0, 0, 0, 0.15);
  }

  .dish-image-container {
    width: 100%;
    height: 200px;
    overflow: hidden;
    position: relative;
  }

  .dish-image {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform 0.3s ease;
  }

  .dish-card:hover .dish-image {
    transform: scale(1.05);
  }

  .no-image {
    width: 100%;
    height: 200px;
    background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    color: #6c757d;
  }

  .no-image i {
    font-size: 48px;
    margin-bottom: 8px;
  }

  .no-image span {
    font-size: 14px;
    font-weight: 500;
  }

  .dish-info {
    padding: 20px;
    flex-grow: 1;
    display: flex;
    flex-direction: column;
  }

  .dish-name {
    font-weight: 700;
    font-size: 18px;
    color: #333;
    margin-bottom: 8px;
    line-height: 1.3;
  }

  .dish-description {
    color: #666;
    font-size: 14px;
    margin-bottom: 15px;
    line-height: 1.4;
    flex-grow: 1;
    display: -webkit-box;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }

  .dish-meta {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
  }

  .dish-price {
    font-weight: 700;
    color: orange;
    font-size: 20px;
  }

  .seller-info {
    font-size: 12px;
    color: #888;
    background: #f8f9fa;
    padding: 4px 8px;
    border-radius: 6px;
  }

  .btn-primary {
    background-color: orange;
    border-color: orange;
    width: 100%;
    border-radius: 8px;
    font-weight: 600;
    padding: 10px;
    font-size: 15px;
    transition: all 0.3s ease;
  }

  .btn-primary:hover {
    background-color: #e69500;
    border-color: #e69500;
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(255, 165, 0, 0.3);
  }

  .search-container {
    position: relative;
    width: 300px;
  }

  .search-container .form-control {
    border-radius: 25px;
    padding-left: 40px;
    border: 2px solid #e9ecef;
    transition: all 0.3s ease;
  }

  .search-container .form-control:focus {
    border-color: orange;
    box-shadow: 0 0 0 0.2rem rgba(255, 165, 0, 0.25);
  }

  .search-icon {
    position: absolute;
    left: 15px;
    top: 50%;
    transform: translateY(-50%);
    color: #6c757d;
    z-index: 5;
  }

  .section-title {
    font-weight: 700;
    color: #333;
    margin-bottom: 20px;
    position: relative;
    padding-bottom: 10px;
  }


  .status-badge {
    position: absolute;
    top: 10px;
    right: 10px;
    background: rgba(255, 165, 0, 0.95);
    color: white;
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 600;
    z-index: 2;
  }

  .modal-header {
    background-color: orange;
    color: white;
  }

  .modal-header .close {
    color: white;
    text-shadow: none;
    opacity: 0.9;
  }

  .modal-header .close:hover {
    opacity: 1;
  }

  /* Responsive adjustments */
  @media (max-width: 1200px) {
    .header-stats {
      display: none;
    }
  }

  @media (max-width: 992px) {
    .main-header {
      left: 0;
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

  /* Alert Styles */
  .alert {
    margin: 10px 0;
    padding: 12px 20px;
    border-radius: 8px;
    border: none;
  }

  .alert-info {
    background-color: #d1ecf1;
    border-color: #bee5eb;
    color: #0c5460;
  }

  .alert-warning {
    background-color: #fff3cd;
    border-color: #ffeaa7;
    color: #856404;
  }
</style>
<body>

    <!-- NEW PROFESSIONAL HEADER -->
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
          <img src="img/localeats_logo.png" alt="Logo">
        </div>
        <ul class="menu">
            <li>
              <a href="#" class="active">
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

    <!-- ORIGINAL MAIN CONTENT (unchanged, but removed old topbar) -->
    <div class="main-content">

        <!-- Display messages if any -->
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

        <div id="bannerCarousel" class="carousel slide" data-ride="carousel" data-interval="2500">
            <div class="carousel-inner">
                <div class="carousel-item active">
                    <img src="img/14.jpg" class="d-block w-100" alt="Banner 1">
                </div>
                <div class="carousel-item">
                    <img src="img/13.jpg" class="d-block w-100" alt="Banner 2">
                </div>
            </div>
        </div>

        <div class="categories">
            <h3 class="section-title">Categories</h3>
            <div class="category-icons">
                <div class="category-item" onclick="filterCategory('seafood')">
                    <i class="fi fi-sr-fish"></i>
                    <span class="category-label">Seafood</span>
                </div>
                <div class="category-item" onclick="filterCategory('meat')">
                    <i class="fi fi-sr-steak"></i>
                    <span class="category-label">Meat</span>
                </div>
                <div class="category-item" onclick="filterCategory('vegetable')">
                    <i class="fi fi-sr-carrot"></i>
                    <span class="category-label">Gulay</span>
                </div>
                <div class="category-item" onclick="filterCategory('soup')">
                    <i class="fi fi-sr-soup"></i>
                    <span class="category-label">Soups</span>
                </div>
                <div class="category-item" onclick="filterCategory('fastfood')">
                    <i class="fi fi-sr-burger-fries"></i>
                    <span class="category-label">Fastfood</span>
                </div>
                
            </div>
        </div>

        <div class="dishes">
            <div class="d-flex justify-content-between align-items-center">
                <h3 class="section-title">All Dishes</h3>
                <div class="search-container">
                    <i class="fi fi-sr-search search-icon"></i>
                    <input type="text" class="form-control" id="searchDishes" placeholder="Search dishes...">
                </div>
            </div>

            <div class="menu-list">
                <div class="row" id="dishesContainer">
                    <?php if (!empty($menu_items)): ?>
                        <?php foreach ($menu_items as $item): ?>
                            <div class="col-md-3 mb-4 dish-item">
                                <div class="dish-card">
                                    <div class="dish-image-container">
                                        <?php 
                                        $image_path = getImagePath($item['image']);
                                        if ($image_path !== 'img/default-food.jpg'): 
                                        ?>
                                            <img src="<?php echo $image_path; ?>" alt="<?php echo htmlspecialchars($item['food_name']); ?>" class="dish-image">
                                            <div class="status-badge">Available</div>
                                        <?php else: ?>
                                            <div class="no-image">
                                                <i class="fi fi-sr-picture"></i>
                                                <span>No Image</span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="dish-info">
                                        <h5 class="dish-name"><?php echo htmlspecialchars($item['food_name']); ?></h5>
                                        <p class="dish-description"><?php echo htmlspecialchars($item['description'] ?? 'No description available'); ?></p>
                                        <div class="dish-meta">
                                            <div class="dish-price">₱<?php echo number_format($item['price'], 2); ?></div>
                                            <div class="seller-info"><?php echo htmlspecialchars($item['category']); ?></div>
                                        </div>
                                        <button class="btn btn-primary btn-sm order-btn" 
                                                data-id="<?php echo $item['menu_id']; ?>"
                                                data-name="<?php echo htmlspecialchars($item['food_name']); ?>"
                                                data-price="<?php echo $item['price']; ?>"
                                                data-category="<?php echo htmlspecialchars($item['category']); ?>"
                                                data-seller-id="<?php echo $item['seller_id']; ?>">
                                            <i class="fi fi-sr-shopping-cart"></i> Order Now
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="col-12 text-center">
                            <div class="alert alert-info">
                                <i class="fi fi-sr-info"></i>
                                <p class="mb-0">No menu items available at the moment.</p>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Order Modal -->
    <div class="modal fade" id="orderModal" tabindex="-1" role="dialog" aria-labelledby="orderModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="orderModalLabel">Order Item</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form id="orderForm" method="POST" action="customers-php/food_order.php">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="item_name">Item Name:</label>
                                    <input type="text" class="form-control" id="item_name" name="item_name" readonly>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="price">Price per item:</label>
                                    <input type="text" class="form-control" id="price" name="price" readonly>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="quantity">Quantity:</label>
                                    <input type="number" class="form-control" id="quantity" name="quantity" value="1" min="1" max="99" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="total_price_display">Total Price:</label>
                                    <input type="text" class="form-control" id="total_price_display" readonly>
                                    <input type="hidden" id="total_price" name="total_price">
                                </div>
                            </div>
                        </div>
                        
                        <!-- Hidden fields for category and seller_id -->
                        <input type="hidden" id="category" name="category">
                        <input type="hidden" id="seller_id" name="seller_id">
                        
                        <div class="form-group">
                            <label for="special_instructions">Instructions</label>
                            <textarea class="form-control" id="special_instructions" name="special_instructions" rows="3" placeholder="Any special requests... (e.g., less spicy, extra sauce)"></textarea>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-12">
                                <div class="form-group">
                                    <label for="delivery_address">Delivery Address:</label>
                                    <textarea class="form-control" id="delivery_address" name="delivery_address" rows="2" placeholder="Enter your complete delivery address" required></textarea>
                                </div>
                            </div>
                            <div class="col-md-12">
                                <div class="form-group">
                                    <label for="contact_number">Contact Number:</label>
                                    <input type="tel" class="form-control" id="contact_number" name="contact_number" placeholder="09..." pattern="[0-9]{11}" required>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="preferred_time">Preferred Delivery Time:</label>
                                    <select class="form-control" id="preferred_time" name="preferred_time" required>
                                        <option value="">Select delivery time</option>
                                        <option value="asap">As Soon As Possible</option>
                                        <option value="30_min">Within 30 minutes</option>
                                        <option value="1_hour">Within 1 hour</option>
                                        <option value="2_hours">Within 2 hours</option>
                                        <option value="specific">Schedule for later</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group" id="specific_time_group" style="display: none;">
                                    <label for="specific_time">Specific Date & Time:</label>
                                    <input type="datetime-local" class="form-control" id="specific_time" name="specific_time">
                                </div>
                            </div>
                        </div>
                        
                        <input type="hidden" name="menu_id" id="menu_id">
                        <input type="hidden" name="customer_id" id="customer_id" value="<?php echo isset($_SESSION['user']) ? $_SESSION['user'] : ''; ?>">
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-primary" id="confirmOrder">
                            <i class="fi fi-sr-check"></i> Confirm Order
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/popper.js@1.16.0/dist/umd/popper.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.4.1/dist/js/bootstrap.min.js"></script>
    
    <script>
        let currentItemPrice = 0;
        
        // Handle order button clicks
        document.addEventListener('DOMContentLoaded', function() {
            // Add event listeners to all order buttons
            document.querySelectorAll('.order-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const menuId = this.getAttribute('data-id');
                    const itemName = this.getAttribute('data-name');
                    const itemPrice = parseFloat(this.getAttribute('data-price'));
                    const category = this.getAttribute('data-category');
                    const sellerId = this.getAttribute('data-seller-id');
                    
                    orderItem(menuId, itemName, itemPrice, category, sellerId);
                });
            });
        });
        
        function orderItem(menuId, itemName, itemPrice, category, sellerId) {
            document.getElementById('menu_id').value = menuId;
            document.getElementById('item_name').value = itemName;
            document.getElementById('price').value = '₱' + itemPrice.toFixed(2);
            document.getElementById('category').value = category;
            document.getElementById('seller_id').value = sellerId;
            
            currentItemPrice = itemPrice;
            updateTotalPrice();
            
            // Pre-fill contact number if available from customer data
            <?php if (isset($fetch['contact_number']) && !empty($fetch['contact_number'])): ?>
                document.getElementById('contact_number').value = '<?php echo $fetch['contact_number']; ?>';
            <?php endif; ?>
            
            // Pre-fill address if available from customer data
            <?php if (isset($fetch['address']) && !empty($fetch['address'])): ?>
                document.getElementById('delivery_address').value = '<?php echo addslashes($fetch['address']); ?>';
            <?php endif; ?>
            
            $('#orderModal').modal('show');
        }
        
        function updateTotalPrice() {
            const quantity = parseInt(document.getElementById('quantity').value) || 1;
            const total = currentItemPrice * quantity;
            document.getElementById('total_price_display').value = '₱' + total.toFixed(2);
            document.getElementById('total_price').value = total.toFixed(2);
        }
        
        // Event listeners
        document.getElementById('quantity').addEventListener('input', updateTotalPrice);
        
        document.getElementById('preferred_time').addEventListener('change', function() {
            const specificTimeGroup = document.getElementById('specific_time_group');
            if (this.value === 'specific') {
                specificTimeGroup.style.display = 'block';
                // Set minimum datetime to current time
                const now = new Date();
                const localDateTime = now.toISOString().slice(0, 16);
                document.getElementById('specific_time').min = localDateTime;
                document.getElementById('specific_time').required = true;
            } else {
                specificTimeGroup.style.display = 'none';
                document.getElementById('specific_time').required = false;
            }
        });
        
        // Form submission handling
        document.getElementById('orderForm').addEventListener('submit', function(e) {
            // Basic validation
            const contactNumber = document.getElementById('contact_number').value;
            const phoneRegex = /^[0-9]{11}$/;
            
            if (!phoneRegex.test(contactNumber)) {
                e.preventDefault();
                alert('Please enter a valid 11-digit contact number (09XXXXXXXXX).');
                document.getElementById('contact_number').focus();
                return false;
            }
            
            // Validate delivery address
            const deliveryAddress = document.getElementById('delivery_address').value.trim();
            if (deliveryAddress.length < 10) {
                e.preventDefault();
                alert('Please enter a complete delivery address (at least 10 characters).');
                document.getElementById('delivery_address').focus();
                return false;
            }
            
            // Show loading state
            const confirmBtn = document.getElementById('confirmOrder');
            const originalText = confirmBtn.innerHTML;
            confirmBtn.innerHTML = '<i class="fi fi-sr-spinner fa-spin"></i> Processing...';
            confirmBtn.disabled = true;
            
            // Allow form to submit normally
            return true;
        });
        
        function filterCategory(category) {
            const dishes = document.querySelectorAll('.dish-item');
            let visibleCount = 0;
            
            dishes.forEach(dish => {
                const categoryText = dish.querySelector('.seller-info').textContent.toLowerCase();
                if (category === 'all') {
                    dish.style.display = 'block';
                    visibleCount++;
                } else if (categoryText.includes(category.toLowerCase())) {
                    dish.style.display = 'block';
                    visibleCount++;
                } else {
                    dish.style.display = 'none';
                }
            });
            
            // Update search box
            document.getElementById('searchDishes').value = '';
            
            // Show message if no items in category
            const container = document.getElementById('dishesContainer');
            let noCategory = container.querySelector('.no-category-message');
            
            if (visibleDishes === 0 && category !== 'all') {
                if (!noCategory) {
                    noCategory = document.createElement('div');
                    noCategory.className = 'col-12 text-center no-category-message';
                    noCategory.innerHTML = `
                        <div class="alert alert-warning">
                            <i class="fi fi-sr-plate"></i>
                            <p class="mb-0">No dishes found in ${category} category.</p>
                        </div>
                    `;
                    container.appendChild(noCategory);
                }
            } else {
                const noCategory = document.querySelector('.no-category-message');
                if (noCategory) noCategory.remove();
            }
        }
        
        // Search functionality
        document.getElementById('searchDishes').addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const dishes = document.querySelectorAll('.dish-item');
            let visibleCount = 0;
            
            dishes.forEach(dish => {
                const dishName = dish.querySelector('.dish-name').textContent.toLowerCase();
                const dishDescription = dish.querySelector('.dish-description').textContent.toLowerCase();
                const dishCategory = dish.querySelector('.seller-info').textContent.toLowerCase();
                
                if (dishName.includes(searchTerm) || dishDescription.includes(searchTerm) || dishCategory.includes(searchTerm)) {
                    dish.style.display = 'block';
                    visibleCount++;
                } else {
                    dish.style.display = 'none';
                }
            });
            
            // Show message if no results
            const container = document.getElementById('dishesContainer');
            let noResults = container.querySelector('.no-results-message');
            
            if (visibleCount === 0 && searchTerm !== '') {
                if (!noResults) {
                    noResults = document.createElement('div');
                    noResults.className = 'col-12 text-center no-results-message';
                    noResults.innerHTML = `
                        <div class="alert alert-warning">
                            <i class="fi fi-sr-search"></i>
                            <p class="mb-0">No dishes found matching "${searchTerm}"</p>
                        </div>
                    `;
                    container.appendChild(noResults);
                }
            } else if (noResults) {
                noResults.remove();
            }
            
            // Remove category filter message if present
            const noCategory = document.querySelector('.no-category-message');
            if (noCategory) noCategory.remove();
        });
        
        // Reset filters when clicking on categories
        document.querySelectorAll('.category-item').forEach(item => {
            item.addEventListener('click', function() {
                const category = this.querySelector('.category-label').textContent.toLowerCase();
                filterCategory(category);
            });
        });
        
        // Initialize total price on modal show
        $('#orderModal').on('show.bs.modal', function() {
            updateTotalPrice();
            // Set focus to quantity field
            setTimeout(() => {
                document.getElementById('quantity').focus();
                document.getElementById('quantity').select();
            }, 500);
        });
        
        // Reset modal on hide
        $('#orderModal').on('hidden.bs.modal', function() {
            document.getElementById('orderForm').reset();
            document.getElementById('specific_time_group').style.display = 'none';
            const confirmBtn = document.getElementById('confirmOrder');
            confirmBtn.innerHTML = '<i class="fi fi-sr-check"></i> Confirm Order';
            confirmBtn.disabled = false;
        });

        // Header interactions
        document.querySelector('.user-profile').addEventListener('click', function() {
            window.location.href = 'customer_profile.php';
        });

        document.querySelector('.notification-bell').addEventListener('click', function() {
            alert('You have <?= $total_menu_items; ?> no notifacations.');
        });
    </script>
</body>
</html>