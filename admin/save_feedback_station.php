<?php
include 'include/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = $conn->real_escape_string(trim($_POST['name']));
    $zone = $conn->real_escape_string(trim($_POST['zone']));
    $division = $conn->real_escape_string(trim($_POST['division']));
    $feedback_target = (int)$_POST['feedback_target'] ?? 0;
    $otp_status = isset($_POST['otp_status']) ? 1 : 0;

    if (empty($name) || empty($zone) || empty($division)) {
        header("Location: create_feedback_station.php?error=All fields are required");
        exit();
    }

    $sql = "INSERT INTO feedback_stations (name, zone, division, feedback_target, otp_status) 
            VALUES ('$name', '$zone', '$division', $feedback_target, $otp_status)";

    if ($conn->query($sql) === TRUE) {
        header("Location: view_feedback_station.php?success=Feedback station created successfully");
        exit();
    } else {
        header("Location: create_feedback_station.php?error=" . urlencode($conn->error));
        exit();
    }
}

$conn->close();
?>
