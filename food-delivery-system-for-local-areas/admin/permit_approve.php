<?php

session_start();
include('../sellers/seller-php/conn.php'); // Adjust path as needed

// Fetch only sellers with pending permit status
try {
    $sellers_stmt = $conn->prepare("SELECT * FROM `seller` WHERE status = 'pending' ORDER BY seller_id DESC");
    $sellers_stmt->execute();
    $sellers = $sellers_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $sellers = [];
    $_SESSION['message'] = "Error fetching sellers: " . $e->getMessage();
}

// Handle permit approval/rejection
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_permit_status'])) {
    $seller_id = $_POST['seller_id'];
    $status = $_POST['status'];
    $admin_notes = trim($_POST['admin_notes'] ?? '');
    
    try {
        // Update seller permit status and admin notes
        $update_stmt = $conn->prepare("UPDATE `seller` SET permit = :status, admin_notes = :admin_notes WHERE seller_id = :seller_id");
        $update_stmt->bindParam(':status', $status, PDO::PARAM_STR);
        $update_stmt->bindParam(':admin_notes', $admin_notes, PDO::PARAM_STR);
        $update_stmt->bindParam(':seller_id', $seller_id, PDO::PARAM_INT);
        
        if ($update_stmt->execute()) {
            $_SESSION['message'] = "Permit status updated successfully!";
            
            // If approved, update the seller's overall status
            if ($status == 'approved') {
                $status_update = $conn->prepare("UPDATE `seller` SET status = 'active' WHERE seller_id = :seller_id");
                $status_update->bindParam(':seller_id', $seller_id, PDO::PARAM_INT);
                $status_update->execute();
            }
            
            header("Location: " . $_SERVER['PHP_SELF']);
            exit();
        }
    } catch (PDOException $e) {
        $_SESSION['message'] = "Error updating permit status: " . $e->getMessage();
    }
}

// Handle permit number update (if seller hasn't added one yet)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_permit'])) {
    $seller_id = $_POST['seller_id'];
    $permit_number = trim($_POST['permit_number']);
    
    if (empty($permit_number)) {
        $_SESSION['message'] = "Please enter a permit number.";
    } else {
        try {
            $update_stmt = $conn->prepare("UPDATE `seller` SET permit = :permit, status = 'pending' WHERE seller_id = :seller_id");
            $update_stmt->bindParam(':permit', $permit_number, PDO::PARAM_STR);
            $update_stmt->bindParam(':seller_id', $seller_id, PDO::PARAM_INT);
            
            if ($update_stmt->execute()) {
                $_SESSION['message'] = "Permit number added successfully! Status set to pending.";
                header("Location: " . $_SERVER['PHP_SELF']);
                exit();
            }
        } catch (PDOException $e) {
            $_SESSION['message'] = "Error adding permit number: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin | Permit Approval</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.4.1/dist/css/bootstrap.min.css" crossorigin="anonymous">
    <link rel='stylesheet' href='https://cdn-uicons.flaticon.com/3.0.0/uicons-solid-rounded/css/uicons-solid-rounded.css'>
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/jquery.dataTables.min.css">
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
            box-shadow: 0 3px 6px rgba(44, 62, 80, 0.2);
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
            margin-top: 100px;
        }

        .status-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .status-pending {
            background-color: #fff3cd;
            color: #856404;
        }
        
        .seller-card {
            background: white;
            border-radius: 12px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.08);
        }
        
        .seller-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #eee;
        }
        
        .seller-info h4 {
            margin: 0;
            color: #2c3e50;
        }
        
        .seller-info p {
            margin: 5px 0 0 0;
            color: #7f8c8d;
        }
        
        .permit-details {
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .action-buttons {
            display: flex;
            gap: 10px;
        }
        
        .modal-header {
            background-color: #2c3e50;
            color: white;
        }
        
        .no-pending {
            text-align: center;
            padding: 40px;
            background: white;
            border-radius: 12px;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.08);
        }
        
        .no-pending i {
            font-size: 48px;
            color: #6c757d;
            margin-bottom: 20px;
        }
    </style>
</head>

<body>

    <header class="main-header">
        <div class="header-left">
            <h1 class="page-title">Permit Approval</h1>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="admin_dashboard.php">Dashboard</a></li>
                    <li class="breadcrumb-item active">Permit Approval</li>
                </ol>
            </nav>
        </div>

        <div class="header-right">
            <div class="notification-bell">
                <i class="fi fi-sr-bell"></i>
                <?php 
                // Count pending permits for notification
                $pending_count = count($sellers);
                ?>
                <span class="notification-count"><?= $pending_count > 0 ? $pending_count : '0'; ?></span>
            </div>

            <div class="user-profile">
                <div class="user-avatar">
                    A
                </div>
                <div class="user-info">
                    <span class="user-name">Admin</span>
                    <span class="user-role">Administrator</span>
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
                <a href="admin_dashboard.php">
                    <i class="fi fi-sr-house-chimney"></i>
                    <span>Dashboard</span>
                </a>
            </li>

            <li>
                <a href="admin_assign.php">
                    <i class="fi fi-sr-order-history"></i>
                    <span>Driver Assign</span>
                </a>
            </li>

            <li>
                <a href="admin_reports.php" class="active">
                    <i class="fi fi-sr-chart-histogram"></i>
                    <span>Permit</span>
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
        <!-- Display Messages -->
        <?php if (isset($_SESSION['message'])): ?>
            <div class="alert alert-info alert-dismissible fade show" role="alert">
                <?= $_SESSION['message']; ?>
                <?php unset($_SESSION['message']); ?>
                <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
        <?php endif; ?>

        <div class="container-fluid">
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">Pending Permit Approvals</h3>
                            <p class="card-subtitle mb-0">Review and approve/reject pending seller permits</p>
                        </div>
                        <div class="card-body">
                            <?php if (empty($sellers)): ?>
                                <div class="no-pending">
                                    <i class="fi fi-sr-check-circle"></i>
                                    <h4>No Pending Permits</h4>
                                    <p class="text-muted">All permits have been reviewed. No pending approvals at this time.</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($sellers as $seller): ?>
                                    <div class="seller-card">
                                        <div class="seller-header">
                                            <div class="seller-info">
                                                <h4><?= htmlspecialchars($seller['seller_first'] . ' ' . $seller['seller_last']) ?></h4>
                                                <p><?= htmlspecialchars($seller['shop_name']) ?> | <?= htmlspecialchars($seller['seller_email']) ?></p>
                                            </div>
                                            <div>
                                                <span class="status-badge status-pending">Pending</span>
                                            </div>
                                        </div>
                                        
                                        <div class="permit-details">
                                            <h5>Permit Information</h5>
                                            <p><strong>Permit Number:</strong> <?= htmlspecialchars($seller['permit']) ?></p>
                                        </div>
                                        
                                        <div class="action-buttons">
                                            <!-- Approve/Reject Form -->
                                            <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#approveModal<?= $seller['seller_id'] ?>">
                                                Review Permit
                                            </button>
                                        </div>
                                    </div>
                                    
                                    <!-- Update Status Modal -->
                                    <div class="modal fade" id="approveModal<?= $seller['seller_id'] ?>" tabindex="-1" role="dialog">
                                        <div class="modal-dialog" role="document">
                                            <div class="modal-content">
                                                <form method="POST" action="">
                                                    <!-- <div class="modal-header">
                                                        <h5 class="modal-title">Review Permit Status</h5>
                                                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                                            <span aria-hidden="true">&times;</span>
                                                        </button>
                                                    </div> -->
                                                    <div class="modal-body">
                                                        <input type="hidden" name="seller_id" value="<?= $seller['seller_id'] ?>">
                                                        <input type="hidden" name="update_permit_status" value="1">
                                                        
                                                        <div class="form-group">
                                                            <label>Seller</label>
                                                            <input type="text" class="form-control" value="<?= htmlspecialchars($seller['seller_first'] . ' ' . $seller['seller_last']) ?>" readonly>
                                                        </div>
                                                        
                                                        <div class="form-group">
                                                            <label>Shop Name</label>
                                                            <input type="text" class="form-control" value="<?= htmlspecialchars($seller['shop_name']) ?>" readonly>
                                                        </div>
                                                        
                                                        <div class="form-group">
                                                            <label>Permit Number</label>
                                                            <input type="text" class="form-control" value="<?= htmlspecialchars($seller['permit']) ?>" readonly>
                                                        </div>
                                                        
                                                        <div class="form-group">
                                                            <label>Status *</label>
                                                            <select class="form-control" name="status" required>
                                                                <option value="approved">Approve</option>
                                                                <option value="rejected">Reject</option>
                                                            </select>
                                                        </div>
                                                        
                                                        <!-- <div class="form-group">
                                                            <label>Admin Notes (Required for rejection, optional for approval)</label>
                                                            <textarea class="form-control" name="admin_notes" rows="3" placeholder="Add any notes or reasons for approval/rejection..."><?= htmlspecialchars($seller['admin_notes'] ?? '') ?></textarea>
                                                            <small class="form-text text-muted">Please provide reason for rejection if rejecting the permit.</small>
                                                        </div> -->
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                                                        <button type="submit" class="btn btn-primary">Submit Decision</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/popper.js@1.16.0/dist/umd/popper.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.4.1/dist/js/bootstrap.min.js"></script>
    <script>
        $(document).ready(function() {
            // Auto-dismiss alerts after 5 seconds
            setTimeout(function() {
                $('.alert').alert('close');
            }, 5000);
            
            // Add required validation for admin notes when rejecting
            $('select[name="status"]').on('change', function() {
                var notesField = $(this).closest('.modal-body').find('textarea[name="admin_notes"]');
                if ($(this).val() === 'rejected') {
                    notesField.attr('required', 'required');
                    notesField.siblings('small').text('Required: Please provide reason for rejection.');
                } else {
                    notesField.removeAttr('required');
                    notesField.siblings('small').text('Optional: Add any notes for approval.');
                }
            });
            
            // Trigger change event on page load for any open modals
            $('select[name="status"]').trigger('change');
        });
    </script>
</body>

</html>