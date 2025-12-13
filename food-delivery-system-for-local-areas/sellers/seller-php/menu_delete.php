<?php
session_start();
include('conn.php');


if (isset($_GET['id'])) {
    $property_id = $_GET['id'];

    try {
        // Step 1: Fetch property data to get all image filenames
        $stmt = $conn->prepare("SELECT image FROM menu WHERE menu_id = ?");
        $stmt->execute([$property_id]);
        $property = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($property) {
            // Step 2: Prepare an array of all images
            $images = [
                $property['image']
            ];

            // Step 3: Delete each image if it exists
            foreach ($images as $img) {
                if (!empty($img)) {
                    $upload_paths = [
                        "uploads/" . $img,
                        "../uploads/" . $img,
                    ];

                    foreach ($upload_paths as $path) {
                        if (file_exists($path)) {
                            unlink($path);
                            break; // stop after first found path
                        }
                    }
                }
            }
        }

        // Step 4: Delete property record from database
        $deleteStmt = $conn->prepare("DELETE FROM menu WHERE menu_id = ?");
        $deleteStmt->execute([$property_id]);


    } catch (Exception $e) {
        $_SESSION['message'] = "Error deleting property: " . $e->getMessage();
        $_SESSION['message_type'] = "danger";
    }
}

// Step 6: Redirect back to My Properties page
header("Location: ../menu.php");
exit();
?>
