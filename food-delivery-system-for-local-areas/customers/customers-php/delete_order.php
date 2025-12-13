<?php
session_start();
include('customer-conn/login_conn.php');


if (isset($_GET['id'])) {
    $property_id = $_GET['id'];

    try {
        // Step 1: Fetch property data to get all image filenames
        $stmt = $conn->prepare("SELECT  customer_id  FROM food_orderr WHERE order_id = ?");
        $stmt->execute([$property_id]);
        $property = $stmt->fetch(PDO::FETCH_ASSOC);

        // Step 4: Delete property record from database
        $deleteStmt = $conn->prepare("DELETE FROM food_orderr WHERE order_id = ?");
        $deleteStmt->execute([$property_id]);


    } catch (Exception $e) {
        $_SESSION['message'] = "Error deleting property: " . $e->getMessage();
        $_SESSION['message_type'] = "danger";
    }
}

// Step 6: Redirect back to My Properties page
header("Location: ../customer_order.php");
exit();
?>
