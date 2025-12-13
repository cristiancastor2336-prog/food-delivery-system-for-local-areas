<?php
session_start();
include('conn.php'); // Make sure this path is correct

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Get form values
    $food_name = trim($_POST['food_name']);
    $category = trim($_POST['category']);
    $status = trim($_POST['status']);
    $description = trim($_POST['description']);
    $price = trim($_POST['price']);

    // Validate required fields
    if (empty($food_name) || empty($category) || empty($status) || empty($description) || empty($price)) {
        $_SESSION['message'] = "All fields are required.";
        header("Location: ../menu.php");
        exit();
    }

    // Validate price
    if (!is_numeric($price) || $price <= 0) {
        $_SESSION['message'] = "Please enter a valid price.";
        header("Location: ../menu.php");
        exit();
    }

    // Image upload directory
    $target_dir = "../uploads/";
    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0777, true); // create directory if not exists
    }

    // Check if image was uploaded
    if (!isset($_FILES["image"]) || $_FILES["image"]["error"] != UPLOAD_ERR_OK) {
        $_SESSION['message'] = "Please select an image file.";
        header("Location: ../menu.php");
        exit();
    }

    // Handle image upload
    $image_name = basename($_FILES["image"]["name"]);
    $target_file = $target_dir . $image_name;
    $imageFileType = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));

    // Check if the uploaded file is an image
    $check = getimagesize($_FILES["image"]["tmp_name"]);
    if ($check === false) {
        $_SESSION['message'] = "Uploaded file is not a valid image.";
        header("Location: ../menu.php");
        exit();
    }

    // Check file size (max 5MB)
    if ($_FILES["image"]["size"] > 5000000) {
        $_SESSION['message'] = "File size must be less than 5MB.";
        header("Location: ../menu.php");
        exit();
    }

    // Move uploaded file
    if (!move_uploaded_file($_FILES["image"]["tmp_name"], $target_file)) {
        $_SESSION['message'] = "Error uploading image.";
        header("Location: ../menu.php");
        exit();
    }

    // Insert into database
    try {
        $stmt = $conn->prepare("INSERT INTO menu (seller_id, image, food_name, category, status, description, price) 
                                VALUES (:seller_id, :image, :food_name, :category, :status, :description, :price)");
        $stmt->execute([
            ':seller_id' => $_SESSION['user_id'],
            ':image' => $image_name,
            ':food_name' => $food_name,
            ':category' => $category,
            ':status' => $status,
            ':description' => $description,
            ':price' => $price
        ]);
        
        echo "<script>
                alert('add successfully!');
                window.location.href = '../menu.php'; 
              </script>";
        exit();

    } catch (PDOException $e) {
        echo "<script>
                alert('waay nag sulod');
                window.history.back();
              </script>";
        exit();
    }

} else {
    header("Location: ../menu.php");
    exit();
}
?>