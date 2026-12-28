<?php
include 'include/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $question_id = (int)$_POST['question_id'] ?? 0;
    $question_text = $conn->real_escape_string(trim($_POST['question_text']));
    $station_id = $conn->real_escape_string($_POST['station_id']);
    $status = $conn->real_escape_string($_POST['status']);

    if (empty($question_text) || empty($station_id) || empty($status)) {
        header("Location: edit_feedback_question.php?id=$question_id&error=All fields are required");
        exit();
    }

    $sql = "UPDATE feedback_questions SET question_text = '$question_text', station_id = '$station_id', status = '$status' WHERE id = $question_id";

    if ($conn->query($sql) === TRUE) {
        header("Location: view_feedback_question.php?message=Question updated successfully");
        exit();
    } else {
        header("Location: edit_feedback_question.php?id=$question_id&error=" . urlencode($conn->error));
        exit();
    }
}

$conn->close();
?>
