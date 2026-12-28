<?php
include 'include/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $station_id = (int)$_POST['station_id'] ?? 0;
    $name = $conn->real_escape_string(trim($_POST['name']));
    $zone = $conn->real_escape_string(trim($_POST['zone']));
    $division = $conn->real_escape_string(trim($_POST['division']));
    $feedback_target = (int)$_POST['feedback_target'] ?? 0;
    $otp_status = isset($_POST['otp_status']) ? 1 : 0;

    if (empty($name) || empty($zone) || empty($division)) {
        header("Location: edit_feedback_station.php?id=$station_id&error=All fields are required");
        exit();
    }

    $sql = "UPDATE feedback_stations SET name = '$name', zone = '$zone', division = '$division', 
            feedback_target = $feedback_target, otp_status = $otp_status WHERE id = $station_id";

    if ($conn->query($sql) === TRUE) {
        header("Location: view_feedback_station.php?success=Feedback station updated successfully");
        exit();
    } else {
        header("Location: edit_feedback_station.php?id=$station_id&error=" . urlencode($conn->error));
        exit();
    }
}

$conn->close();
?>
