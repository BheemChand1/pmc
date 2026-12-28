<?php
include 'include/config.php';

$division_id = isset($_GET['id']) ? intval($_GET['id']) : null;

if (!$division_id) {
    header("Location: view_division.php");
    exit;
}

// Delete the division
$sql = "DELETE FROM pmc_division WHERE division_id='$division_id'";

if ($conn->query($sql) === TRUE) {
    header("Location: view_division.php?msg=deleted");
    exit;
} else {
    header("Location: view_division.php?error=delete_failed");
    exit;
}
?>
