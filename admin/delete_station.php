<?php
include 'include/config.php';

$station_id = isset($_GET['id']) ? intval($_GET['id']) : null;

if (!$station_id) {
    header("Location: view_station.php");
    exit;
}

// Delete the station
$sql = "DELETE FROM pmc_station WHERE station_id='$station_id'";

if ($conn->query($sql) === TRUE) {
    header("Location: view_station.php?msg=deleted");
    exit;
} else {
    header("Location: view_station.php?error=delete_failed");
    exit;
}
?>
