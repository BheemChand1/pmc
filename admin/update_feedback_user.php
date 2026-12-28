<?php
include 'include/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_id = (int)$_POST['user_id'] ?? 0;
    $username = $conn->real_escape_string(trim($_POST['username']));
    $password = trim($_POST['password']);
    $station_id = (int)$_POST['station_id'] ?? null;

    if (empty($username)) {
        header("Location: edit_feedback_user.php?id=$user_id&error=Username is required");
        exit();
    }

    if (!empty($password)) {
        if (strlen($password) < 6) {
            header("Location: edit_feedback_user.php?id=$user_id&error=Password must be at least 6 characters");
            exit();
        }
        $password_hash = password_hash($password, PASSWORD_BCRYPT);
        $sql = "UPDATE feedback_users SET username = '$username', password_hash = '$password_hash', station_id = " . ($station_id ?: 'NULL') . " WHERE id = $user_id";
    } else {
        $sql = "UPDATE feedback_users SET username = '$username', station_id = " . ($station_id ?: 'NULL') . " WHERE id = $user_id";
    }

    if ($conn->query($sql) === TRUE) {
        header("Location: view_feedback_user.php?success=Feedback user updated successfully");
        exit();
    } else {
        // Check if it's a duplicate username error
        if (strpos($conn->error, 'Duplicate') !== false) {
            header("Location: edit_feedback_user.php?id=$user_id&error=This username already exists");
        } else {
            header("Location: edit_feedback_user.php?id=$user_id&error=" . urlencode($conn->error));
        }
        exit();
    }
}

$conn->close();
?>
