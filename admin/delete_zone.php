<?php
include 'include/config.php';

$zone_id = isset($_GET['id']) ? intval($_GET['id']) : null;

if (!$zone_id) {
    header("Location: view_zone.php");
    exit;
}

// Delete the zone
$sql = "DELETE FROM pmc_zone WHERE zone_id='$zone_id'";

if ($conn->query($sql) === TRUE) {
    header("Location: view_zone.php?msg=deleted");
    exit;
} else {
    header("Location: view_zone.php?error=delete_failed");
    exit;
}
?>
