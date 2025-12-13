<?php
session_start();

// Include database connection 
include('../../sellers/seller-php/conn.php');

// Debug: Log POST data
error_log("POST Data: " . print_r($_POST, true));

// Check if form was submitted
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    $item_name = isset($_POST['item_name']) ? trim($_POST['item_name']) : '';
    $quantity = isset($_POST['quantity']) ? trim($_POST['quantity']) : '';
    $price = isset($_POST['price']) ? trim($_POST['price']) : '';
    $special_instructions = isset($_POST['special_instructions']) ? trim($_POST['special_instructions']) : '';
    $category = isset($_POST['category']) ? trim($_POST['category']) : '';
    $delivery_address = isset($_POST['delivery_address']) ? trim($_POST['delivery_address']) : '';
    $preferred_time = isset($_POST['preferred_time']) ? trim($_POST['preferred_time']) : '';
    $specific_time = isset($_POST['specific_time']) ? trim($_POST['specific_time']) : '';
    $contact_number = isset($_POST['contact_number']) ? trim($_POST['contact_number']) : '';
    $customer_id = isset($_POST['customer_id']) ? trim($_POST['customer_id']) : '';
    $menu_id = isset($_POST['menu_id']) ? trim($_POST['menu_id']) : '';
    $seller_id = isset($_POST['seller_id']) ? trim($_POST['seller_id']) : '';
    $total_price = isset($_POST['total_price']) ? trim($_POST['total_price']) : '';
    
    // Clean price values (remove currency symbols)
    $price = preg_replace('/[^0-9.]/', '', $price);
    $price = floatval($price);
    
    if (empty($total_price)) {
        $total_price = $price * intval($quantity);
    } else {
        $total_price = preg_replace('/[^0-9.]/', '', $total_price);
        $total_price = floatval($total_price);
    }
    
    // Debug: Log cleaned values
    error_log("Cleaned values - Category: $category, Seller ID: $seller_id, Price: $price, Total Price: $total_price");
    
    if (empty($item_name) || empty($quantity) || empty($delivery_address) || empty($contact_number) || empty($customer_id) || empty($category) || empty($seller_id)) {
        echo "<script>
                alert('Please fill in all required fields.');
                window.history.back();
              </script>";
        exit();
    }

    try {
        if (!isset($conn)) {
            throw new Exception("Database connection not established.");
        }

        // Prepare SQL statement
        $sql = "INSERT INTO food_orderr 
                (customer_id, menu_id, seller_id, item_name, category, quantity, price, total_price, special_instruction, delivery_address, contact_number, preferred_time, specific_time, order_date, status) 
                VALUES (:customer_id, :menu_id, :seller_id, :item_name, :category, :quantity, :price, :total_price, :special_instruction, :delivery_address, :contact_number, :preferred_time, :specific_time, NOW(), 'pending')";
        
        error_log("SQL: " . $sql);
        
        $stmt = $conn->prepare($sql);
        
        $params = [
            ':customer_id' => $customer_id,
            ':menu_id' => $menu_id,
            ':seller_id' => $seller_id,
            ':item_name' => $item_name,
            ':category' => $category,
            ':quantity' => $quantity,
            ':price' => $price,
            ':total_price' => $total_price,
            ':special_instruction' => $special_instructions,
            ':delivery_address' => $delivery_address,
            ':contact_number' => $contact_number,
            ':preferred_time' => $preferred_time,
            ':specific_time' => $specific_time
        ];
        
        error_log("Params: " . print_r($params, true));
        
        $result = $stmt->execute($params);
        
        if ($result) {
            $lastInsertId = $conn->lastInsertId();
            error_log("Order inserted successfully. ID: " . $lastInsertId);
            
            // Success message
            echo "<script>
                    alert('Order placed successfully! Your order ID is: #" . $lastInsertId . "');
                    window.location.href = '../customer_dashboard.php';
                  </script>";
        } else {
            $errorInfo = $stmt->errorInfo();
            error_log("PDO Error: " . print_r($errorInfo, true));
            throw new Exception("Failed to execute query: " . $errorInfo[2]);
        }
        
        exit();

    } catch (PDOException $e) {
        // Database error
        error_log("Database error: " . $e->getMessage());
        echo "<script>
                alert('Database error occurred. Please try again.');
                console.error('Error: " . addslashes($e->getMessage()) . "');
                window.history.back();
              </script>";
        exit();
    } catch (Exception $e) {
        // General error
        error_log("General error: " . $e->getMessage());
        echo "<script>
                alert('" . addslashes($e->getMessage()) . "');
                window.history.back();
              </script>";
        exit();
    }

} else {
    // If not POST request, redirect
    echo "<script>
            alert('Invalid request method.');
            window.location.href = '../customer_dashboard.php';
          </script>";
    exit();
}
?>