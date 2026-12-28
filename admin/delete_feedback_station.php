<?php
include 'include/config.php';

if (isset($_GET['id'])) {
    $station_id = (int)$_GET['id'];

    // Delete the feedback station
    $sql = "DELETE FROM feedback_stations WHERE id = $station_id";

    if ($conn->query($sql) === TRUE) {
        header("Location: view_feedback_station.php?success=Feedback station deleted successfully");
        exit();
    } else {
        header("Location: view_feedback_station.php?error=" . urlencode($conn->error));
        exit();
    }
} else {
    header("Location: view_feedback_station.php?error=Invalid request");
    exit();
}

$conn->close();
?>
