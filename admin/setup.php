<?php
// Database Setup File - Run this once to create database and tables
$servername = "localhost";
$username = "root";
$password = "";

// Create connection
$conn = new mysqli($servername, $username, $password);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Create database if it doesn't exist
$sql = "CREATE DATABASE IF NOT EXISTS pmc";
if ($conn->query($sql) === TRUE) {
    echo "Database created successfully or already exists<br>";
} else {
    echo "Error creating database: " . $conn->error . "<br>";
}

// Select database
$conn->select_db("pmc");

// Create pmc_zone table
$sql = "CREATE TABLE IF NOT EXISTS pmc_zone (
    zone_id INT AUTO_INCREMENT PRIMARY KEY,
    zone_name VARCHAR(100) NOT NULL,
    status VARCHAR(20) DEFAULT 'Active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)";

if ($conn->query($sql) === TRUE) {
    echo "Table pmc_zone created successfully<br>";
} else {
    echo "Error creating table pmc_zone: " . $conn->error . "<br>";
}

// Create pmc_division table
$sql = "CREATE TABLE IF NOT EXISTS pmc_division (
    division_id INT AUTO_INCREMENT PRIMARY KEY,
    zone_id INT NOT NULL,
    division_name VARCHAR(100) NOT NULL,
    short_name VARCHAR(50) NOT NULL,
    status VARCHAR(20) DEFAULT 'Active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (zone_id) REFERENCES pmc_zone(zone_id)
)";

if ($conn->query($sql) === TRUE) {
    echo "Table pmc_division created successfully<br>";
} else {
    echo "Error creating table pmc_division: " . $conn->error . "<br>";
}

// Create pmc_station table
$sql = "CREATE TABLE IF NOT EXISTS pmc_station (
    station_id INT AUTO_INCREMENT PRIMARY KEY,
    zone_id INT NOT NULL,
    division_id INT NOT NULL,
    station_name VARCHAR(100) NOT NULL,
    short_name VARCHAR(50) NOT NULL,
    status VARCHAR(20) DEFAULT 'Active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (zone_id) REFERENCES pmc_zone(zone_id),
    FOREIGN KEY (division_id) REFERENCES pmc_division(division_id)
)";

if ($conn->query($sql) === TRUE) {
    echo "Table pmc_station created successfully<br>";
} else {
    echo "Error creating table pmc_station: " . $conn->error . "<br>";
}

echo "<br><strong>Database setup completed!</strong><br>";
echo "<a href='../index.php'>Go back to Dashboard</a>";

$conn->close();
?>
