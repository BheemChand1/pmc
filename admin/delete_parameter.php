<?php
include 'include/config.php';

if (isset($_GET['id'])) {
    $parameter_id = (int)$_GET['id'];

    // Delete the parameter
    $sql = "DELETE FROM pmc_parameter_type WHERE id = $parameter_id";

    if ($conn->query($sql) === TRUE) {
        header("Location: view_parameter.php?success=Parameter deleted successfully");
        exit();
    } else {
        header("Location: view_parameter.php?error=" . urlencode($conn->error));
        exit();
    }
} else {
    header("Location: view_parameter.php?error=Invalid request");
    exit();
}

$conn->close();
?>
