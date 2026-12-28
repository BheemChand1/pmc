<?php
include 'include/config.php';

if (isset($_GET['id'])) {
    $question_id = (int)$_GET['id'];

    // Delete the feedback question
    $sql = "DELETE FROM feedback_questions WHERE id = $question_id";

    if ($conn->query($sql) === TRUE) {
        header("Location: view_feedback_question.php?success=Question deleted successfully");
        exit();
    } else {
        header("Location: view_feedback_question.php?error=" . urlencode($conn->error));
        exit();
    }
} else {
    header("Location: view_feedback_question.php?error=Invalid request");
    exit();
}

$conn->close();
?>
