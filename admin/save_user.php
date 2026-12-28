<?php
include 'include/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = $conn->real_escape_string($_POST['name']);
    $login_username = $conn->real_escape_string($_POST['login_username']);
    $password = password_hash($_POST['password'], PASSWORD_BCRYPT);
    $email = $conn->real_escape_string($_POST['email']);
    $phone_number = $conn->real_escape_string($_POST['phone_number']);
    $designation = $conn->real_escape_string($_POST['designation']);
    $user_type = $conn->real_escape_string($_POST['user_type']);
    $zone_id = !empty($_POST['zone_id']) ? (int)$_POST['zone_id'] : NULL;
    $division_id = !empty($_POST['division_id']) ? (int)$_POST['division_id'] : NULL;
    $station_id = !empty($_POST['station_id']) ? (int)$_POST['station_id'] : NULL;
    $status = $conn->real_escape_string($_POST['status']);

        $sql = "INSERT INTO pmc_user (name, login_username, password, email, phone_number, designation, user_type, zone_id, division_id, station_id, status) 
            VALUES ('$name', '$login_username', '$password', '$email', '$phone_number', '$designation', '$user_type', ".($zone_id===NULL?"NULL":$zone_id).", ".($division_id===NULL?"NULL":$division_id).", ".($station_id===NULL?"NULL":$station_id).", '$status')";

    if ($conn->query($sql) === TRUE) {
        header("Location: view_user.php?success=User created successfully");
        exit();
    } else {
        header("Location: create_user.php?error=" . urlencode($conn->error));
        exit();
    }
}

$conn->close();
?>
