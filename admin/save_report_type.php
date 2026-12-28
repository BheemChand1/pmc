<?php
include 'include/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $report_type = $conn->real_escape_string(trim($_POST['report_type']));

    if (empty($report_type)) {
        header("Location: create_report_type.php?error=Report type name is required");
        exit();
    }

    $sql = "INSERT INTO pmc_report_type (report_type) VALUES ('$report_type')";

    if ($conn->query($sql) === TRUE) {
        header("Location: view_report_type.php?success=Report type created successfully");
        exit();
    } else {
        // Check if it's a duplicate entry error
        if (strpos($conn->error, 'Duplicate') !== false) {
            header("Location: create_report_type.php?error=This report type already exists");
        } else {
            header("Location: create_report_type.php?error=" . urlencode($conn->error));
        }
        exit();
    }
}

$conn->close();
?>
