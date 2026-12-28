<?php
include 'include/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $report_type_id = (int)$_POST['report_type_id'];
    $report_type = $conn->real_escape_string(trim($_POST['report_type']));

    if (empty($report_type)) {
        header("Location: edit_report_type.php?id=$report_type_id&error=Report type name is required");
        exit();
    }

    $sql = "UPDATE pmc_report_type SET report_type='$report_type' WHERE id=$report_type_id";

    if ($conn->query($sql) === TRUE) {
        header("Location: view_report_type.php?success=Report type updated successfully");
        exit();
    } else {
        if (strpos($conn->error, 'Duplicate') !== false) {
            header("Location: edit_report_type.php?id=$report_type_id&error=This report type already exists");
        } else {
            header("Location: edit_report_type.php?id=$report_type_id&error=" . urlencode($conn->error));
        }
        exit();
    }
}

$conn->close();
?>
