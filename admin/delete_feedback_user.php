<?php
include 'include/config.php';

if (isset($_GET['id'])) {
    $user_id = (int)$_GET['id'];

    // Delete the feedback user
    $sql = "DELETE FROM feedback_users WHERE id = $user_id";

    if ($conn->query($sql) === TRUE) {
        header("Location: view_feedback_user.php?success=Feedback user deleted successfully");
        exit();
    } else {
        header("Location: view_feedback_user.php?error=" . urlencode($conn->error));
        exit();
    }
} else {
    header("Location: view_feedback_user.php?error=Invalid request");
    exit();
}

$conn->close();
?>
