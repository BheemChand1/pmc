<?php
include 'include/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $parameter_name = $conn->real_escape_string(trim($_POST['parameter_name']));

    if (empty($parameter_name)) {
        header("Location: create_parameter.php?error=Parameter name is required");
        exit();
    }

    $sql = "INSERT INTO pmc_parameter_type (parameter_name) VALUES ('$parameter_name')";

    if ($conn->query($sql) === TRUE) {
        header("Location: view_parameter.php?success=Parameter created successfully");
        exit();
    } else {
        // Check if it's a duplicate entry error
        if (strpos($conn->error, 'Duplicate') !== false) {
            header("Location: create_parameter.php?error=This parameter already exists");
        } else {
            header("Location: create_parameter.php?error=" . urlencode($conn->error));
        }
        exit();
    }
}

$conn->close();
?>
