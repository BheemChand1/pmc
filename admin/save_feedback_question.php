<?php
include 'include/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $station_id = $conn->real_escape_string($_POST['station_id']);
    $status = $conn->real_escape_string($_POST['status']);
    $question_texts = $_POST['question_text'];

    if (empty($station_id) || empty($status) || empty($question_texts)) {
        header("Location: create_feedback_question.php?error=Station and Status are required, and at least one question");
        exit();
    }

    $success_count = 0;
    $error_count = 0;

    // Insert each question
    foreach ($question_texts as $question_text) {
        $question_text = trim($question_text);
        if (!empty($question_text)) {
            $question_text = $conn->real_escape_string($question_text);
            $sql = "INSERT INTO feedback_questions (question_text, station_id, status) VALUES ('$question_text', '$station_id', '$status')";

            if ($conn->query($sql)) {
                $success_count++;
            } else {
                $error_count++;
            }
        }
    }

    if ($success_count > 0) {
        header("Location: view_feedback_question.php?message=" . urlencode("$success_count question(s) created successfully"));
    } else {
        header("Location: create_feedback_question.php?error=Error creating questions");
    }
    exit();
}

$conn->close();
?>
