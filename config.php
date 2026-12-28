<?php
// Database Configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'pmcbeatleanalyti_user');
define('DB_PASS', '82LJ,roJrT.T;3(7');
define('DB_NAME', 'pmcbeatleanalyti_db');

// Create connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$conn->set_charset("utf8");
?>
