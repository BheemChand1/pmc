<?php
include 'include/config.php';

if (isset($_GET['id'])) {
    $user_id = (int)$_GET['id'];
    
    $sql = "DELETE FROM pmc_user WHERE id = $user_id";
    
    if ($conn->query($sql) === TRUE) {
        header("Location: view_user.php?success=User deleted successfully");
        exit();
    } else {
        header("Location: view_user.php?error=" . urlencode($conn->error));
        exit();
    }
}

$conn->close();
?>
