<?php
include 'include/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $parameter_id = (int)$_POST['parameter_id'] ?? 0;
    $parameter_name = $conn->real_escape_string(trim($_POST['parameter_name']));

    if (empty($parameter_name)) {
        header("Location: edit_parameter.php?id=$parameter_id&error=Parameter name is required");
        exit();
    }

    $sql = "UPDATE pmc_parameter_type SET parameter_name = '$parameter_name' WHERE id = $parameter_id";

    if ($conn->query($sql) === TRUE) {
        header("Location: view_parameter.php?success=Parameter updated successfully");
        exit();
    } else {
        // Check if it's a duplicate entry error
        if (strpos($conn->error, 'Duplicate') !== false) {
            header("Location: edit_parameter.php?id=$parameter_id&error=This parameter name already exists");
        } else {
            header("Location: edit_parameter.php?id=$parameter_id&error=" . urlencode($conn->error));
        }
        exit();
    }
}

$conn->close();
?>
