<?php
include 'include/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $station_id = (int)($_POST['station_id'] ?? 0);
    $rating_name = trim($_POST['rating_name'] ?? '');
    $value = (int)($_POST['value'] ?? 0);

    if ($id <= 0 || $station_id <= 0 || $rating_name === '' || $value < 0) {
        header("Location: edit_feedback_rating_parameter.php?id={$id}&error=All fields are required");
        exit();
    }

    $stmt = $conn->prepare("UPDATE feedback_rating_parameters SET rating_name = ?, value = ?, station_id = ? WHERE id = ?");
    if (!$stmt) {
        header("Location: edit_feedback_rating_parameter.php?id={$id}&error=" . urlencode($conn->error));
        exit();
    }

    $stmt->bind_param('siii', $rating_name, $value, $station_id, $id);

    if ($stmt->execute()) {
        header("Location: view_feedback_rating_parameter.php?success=Rating parameter updated successfully");
        exit();
    }

    header("Location: edit_feedback_rating_parameter.php?id={$id}&error=" . urlencode($stmt->error));
    exit();
}

header("Location: view_feedback_rating_parameter.php?error=Invalid request");
exit();
