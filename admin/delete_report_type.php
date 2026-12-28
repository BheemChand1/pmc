<?php
include 'include/config.php';

if (isset($_GET['id'])) {
    $report_type_id = (int)$_GET['id'];
    
    $sql = "DELETE FROM pmc_report_type WHERE id = $report_type_id";
    
    if ($conn->query($sql) === TRUE) {
        header("Location: view_report_type.php?success=Report type deleted successfully");
        exit();
    } else {
        header("Location: view_report_type.php?error=" . urlencode($conn->error));
        exit();
    }
}

$conn->close();
?>
