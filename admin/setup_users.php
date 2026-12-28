<?php
include 'include/config.php';

$sql = "CREATE TABLE IF NOT EXISTS pmc_user (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    login_username VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL,
    phone_number VARCHAR(20) NOT NULL,
    designation VARCHAR(100) NOT NULL,
    user_type ENUM('Owner', 'Auditor', 'Viewer', 'Division') NOT NULL,
    zone_id INT,
    division_id INT,
    station_id INT,
    valid_from DATE,
    valid_to DATE,
    status ENUM('Active', 'Inactive') DEFAULT 'Active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (zone_id) REFERENCES pmc_zone(id),
    FOREIGN KEY (division_id) REFERENCES pmc_division(id),
    FOREIGN KEY (station_id) REFERENCES pmc_station(id)
)";

if ($conn->query($sql) === TRUE) {
    echo "pmc_user table created successfully!";
} else {
    echo "Error: " . $conn->error;
}

$conn->close();
?>
