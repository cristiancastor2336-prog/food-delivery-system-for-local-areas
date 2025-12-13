<?php 
session_start();
require_once 'customer-conn/login_conn.php';

if (isset($_POST['login'])) {
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    
    // Array of user types to check with their table configurations
    $user_types = [
        'customer' => [
            'table' => 'customerr',
            'email_field' => 'customeremail',
            'password_field' => 'customerpassword',
            'id_field' => 'customer_id',
            'name_field' => 'customerfirst',
            'redirect' => '../customer_dashboard.php'
        ],
        'seller' => [
            'table' => 'seller',
            'email_field' => 'seller_email',
            'password_field' => 'seller_password',
            'id_field' => 'seller_id',
            'name_field' => 'seller_first',
            'redirect' => '../../sellers/seller_dashboard.php'
        ],
        'driver' => [
            'table' => 'driver',
            'email_field' => 'driver_email',
            'password_field' => 'driver_password',
            'id_field' => 'driver_id',
            'name_field' => 'driver_first',
            'redirect' => '../../driver/driver_dashboard.php'
        ],
        'admin' => [
            'table' => 'admin',
            'email_field' => 'admin_email',
            'password_field' => 'admin_password',
            'id_field' => 'admin_id',
            'name_field' => 'admin_first',
            'redirect' => '../../admin/admin_dashboard.php'
        ]
    ];
    
    $logged_in = false;
    $error = "Invalid email or password";
    
    // Try to find the user in each table
    foreach ($user_types as $type => $config) {
        try {
            $sql = "SELECT * FROM {$config['table']} WHERE {$config['email_field']} = ?";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user) {
                // Verify password
                if (password_verify($password, $user[$config['password_field']])) {
                    // Store user info in session
                    $_SESSION['user'] = $user[$config['id_field']];  // ADD THIS LINE
                    $_SESSION['user_id'] = $user[$config['id_field']];
                    $_SESSION['username'] = $user[$config['name_field']];
                    $_SESSION['user_type'] = $type;
                    $_SESSION['email'] = $email;
                    
                    // Set session timeout
                    $_SESSION['last_activity'] = time();
                    
                    $logged_in = true;
                    $redirect_page = $config['redirect'];
                    $user_name = $user[$config['name_field']];
                    break;
                }
            }
        } catch (PDOException $e) {
            // Continue checking other tables even if one has an error
            error_log("Login error for table {$config['table']}: " . $e->getMessage());
            continue;
        }
    }
    
    if ($logged_in) {
        // Login successful
        echo "<script>
                alert('Login successful! Welcome ".htmlspecialchars($user_name)." (".ucfirst($type).")');
                window.location.href = '$redirect_page'; 
              </script>";
        exit();
    } else {
        // Login failed
        echo "<script>
                alert('$error');
                window.location.href = '../customer_login.php'; 
              </script>";
        exit();
    }
} else {
    // If accessed directly without POST data
    header("Location: ../customer_login.php");
    exit();
}
?>