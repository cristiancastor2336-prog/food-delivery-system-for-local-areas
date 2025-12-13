<?php

if (isset($_POST['register-btn'])) {
    $firstname = trim($_POST['customerfirst']);
    $lastname = trim($_POST['customerlast']);
    $address = trim($_POST['customer_address']);
    $email = trim($_POST['customeremail']);
    $password = $_POST['customerpassword'];
    $user_role = $_POST['user_role']; // Get the selected role

    $password_hash = password_hash($password, PASSWORD_DEFAULT);

    // Determine which table to insert into based on role
    if ($user_role === 'customer') {
        $sql = "INSERT INTO customerr (customerfirst, customerlast, customer_address, customeremail, customerpassword)
                VALUES (?, ?, ?, ?, ?)";
        $redirect_url = 'customer_login.php';
    } elseif ($user_role === 'seller') {
        $sql = "INSERT INTO seller (seller_first, seller_last, seller_address, seller_email, seller_password, shop_name, permit)
                VALUES (?, ?, ?, ?, ?, 'No Name', 'No Permit')";
        $redirect_url = 'customer_login.php';
    } elseif ($user_role === 'courier') {
        $sql = "INSERT INTO driver (driver_first, driver_last, driver_address, driver_email, driver_password)
                VALUES (?, ?, ?, ?, ?)";
        $redirect_url = 'customer_login.php';
    } else {
        // Default to customer if no role specified
        $sql = "INSERT INTO customerr (customerfirst, customerlast, customer_address, customeremail, customerpassword)
                VALUES (?, ?, ?, ?, ?)";
        $redirect_url = 'customer_login.php';
    }

    $stmt = $conn->prepare($sql);

    if ($stmt->execute([$firstname, $lastname, $address, $email, $password_hash])) {
        echo "<script>
                alert('Registration successful!');
                window.location.href = '$redirect_url'; 
              </script>";
        exit();
    } else {
        echo "<script>
                alert('Registration failed. Please try again.');
                window.history.back();
              </script>";
    }
}
?>