<?php
include 'include/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_id = (int)$_POST['user_id'];
    $name = $conn->real_escape_string($_POST['name']);
    $login_username = $conn->real_escape_string($_POST['login_username']);
    $email = $conn->real_escape_string($_POST['email']);
    $phone_number = $conn->real_escape_string($_POST['phone_number']);
    $designation = $conn->real_escape_string($_POST['designation']);
    $user_type = $conn->real_escape_string($_POST['user_type']);
    $zone_id = !empty($_POST['zone_id']) ? (int)$_POST['zone_id'] : NULL;
    $division_id = !empty($_POST['division_id']) ? (int)$_POST['division_id'] : NULL;
    $station_id = !empty($_POST['station_id']) ? (int)$_POST['station_id'] : NULL;
    $status = $conn->real_escape_string($_POST['status']);

    // Build update query
    $sql = "UPDATE pmc_user SET 
            name='$name', 
            login_username='$login_username', 
            email='$email', 
            phone_number='$phone_number', 
            designation='$designation', 
            user_type='$user_type', 
            zone_id=".($zone_id===NULL?"NULL":$zone_id).", 
            division_id=".($division_id===NULL?"NULL":$division_id).", 
            station_id=".($station_id===NULL?"NULL":$station_id).", 
            status='$status'
            WHERE id=$user_id";

    // Update password if provided
    if (!empty($_POST['password'])) {
        $password = password_hash($_POST['password'], PASSWORD_BCRYPT);
        $sql = "UPDATE pmc_user SET 
            name='$name', 
            login_username='$login_username', 
            password='$password',
            email='$email', 
            phone_number='$phone_number', 
            designation='$designation', 
            user_type='$user_type', 
            zone_id=".($zone_id===NULL?"NULL":$zone_id).", 
            division_id=".($division_id===NULL?"NULL":$division_id).", 
            station_id=".($station_id===NULL?"NULL":$station_id).", 
            status='$status'
            WHERE id=$user_id";
    }

    if ($conn->query($sql) === TRUE) {
        header("Location: view_user.php?success=User updated successfully");
        exit();
    } else {
        header("Location: edit_user.php?id=$user_id&error=" . urlencode($conn->error));
        exit();
    }
}

$conn->close();
?>
