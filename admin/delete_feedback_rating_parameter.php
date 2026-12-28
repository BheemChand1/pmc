<?php
include 'include/config.php';

if (isset($_GET['id'])) {
    $id = (int)$_GET['id'];

    $stmt = $conn->prepare("DELETE FROM feedback_rating_parameters WHERE id = ?");
    if (!$stmt) {
        header("Location: view_feedback_rating_parameter.php?error=" . urlencode($conn->error));
        exit();
    }

    $stmt->bind_param('i', $id);

    if ($stmt->execute()) {
        header("Location: view_feedback_rating_parameter.php?success=Rating parameter deleted successfully");
        exit();
    }

    header("Location: view_feedback_rating_parameter.php?error=" . urlencode($stmt->error));
    exit();
}

header("Location: view_feedback_rating_parameter.php?error=Invalid request");
exit();
