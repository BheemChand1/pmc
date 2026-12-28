<?php
include 'include/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $conn->real_escape_string(trim($_POST['username']));
    $password = trim($_POST['password']);
    $station_id = (int)$_POST['station_id'] ?? null;

    if (empty($username) || empty($password)) {
        header("Location: create_feedback_user.php?error=Username and password are required");
        exit();
    }

    if (strlen($password) < 6) {
        header("Location: create_feedback_user.php?error=Password must be at least 6 characters");
        exit();
    }

    // Hash password
    $password_hash = password_hash($password, PASSWORD_BCRYPT);

    $station_id = $station_id ?: 'NULL';
    $sql = "INSERT INTO feedback_users (username, password_hash, station_id) VALUES ('$username', '$password_hash', $station_id)";

    if ($conn->query($sql) === TRUE) {
        header("Location: view_feedback_user.php?success=Feedback user created successfully");
        exit();
    } else {
        // Check if it's a duplicate username error
        if (strpos($conn->error, 'Duplicate') !== false) {
            header("Location: create_feedback_user.php?error=This username already exists");
        } else {
            header("Location: create_feedback_user.php?error=" . urlencode($conn->error));
        }
        exit();
    }
}

$conn->close();
?>
