<?php
include 'include/config.php';

$option = isset($_GET['option']) ? $_GET['option'] : '';
$suboption = isset($_GET['suboption']) ? $_GET['suboption'] : '';

// Display menu for parameter type
if ($option == 'parameter type') {
    echo "<h2>Parameter Type Management</h2>";
    echo "<div style='margin: 20px 0;'>";
    echo "<a href='setup_report_type_table.php?option=parameter+type&suboption=create+parameter' style='margin-right: 10px; padding: 10px 20px; background-color: #4CAF50; color: white; text-decoration: none; border-radius: 4px;'>Create Parameter</a>";
    echo "<a href='setup_report_type_table.php?option=parameter+type&suboption=view+parameter' style='padding: 10px 20px; background-color: #2196F3; color: white; text-decoration: none; border-radius: 4px;'>View Parameter</a>";
    echo "</div>";
    
    if ($suboption == 'create parameter') {
        echo "<h3>Create New Parameter</h3>";
        // Drop the old parameter table if it exists and recreate it
        $drop_sql = "DROP TABLE IF EXISTS pmc_parameter_type";
        if ($conn->query($drop_sql) === TRUE) {
            echo "✓ Old parameter table dropped<br>";
        } else {
            echo "Note: " . $conn->error . "<br>";
        }

        // Create the new parameter table
        $sql = "CREATE TABLE IF NOT EXISTS pmc_parameter_type (
            id INT AUTO_INCREMENT PRIMARY KEY,
            parameter_name VARCHAR(100) NOT NULL UNIQUE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

        if ($conn->query($sql) === TRUE) {
            echo "✓ pmc_parameter_type table created successfully!<br>";
            echo "<a href='setup_report_type_table.php?option=parameter+type&suboption=view+parameter'>View Parameters</a>";
        } else {
            echo "Error creating table: " . $conn->error;
        }
    } elseif ($suboption == 'view parameter') {
        echo "<h3>View Parameters</h3>";
        // View parameter table
        $sql = "SELECT * FROM pmc_parameter_type";
        $result = $conn->query($sql);
        
        if ($result && $result->num_rows > 0) {
            echo "<table border='1' style='border-collapse: collapse; margin-top: 10px;'>";
            echo "<tr style='background-color: #f2f2f2;'><th style='padding: 10px;'>ID</th><th style='padding: 10px;'>Parameter Name</th><th style='padding: 10px;'>Created At</th><th style='padding: 10px;'>Updated At</th></tr>";
            while($row = $result->fetch_assoc()) {
                echo "<tr><td style='padding: 10px;'>" . $row["id"] . "</td><td style='padding: 10px;'>" . $row["parameter_name"] . "</td><td style='padding: 10px;'>" . $row["created_at"] . "</td><td style='padding: 10px;'>" . $row["updated_at"] . "</td></tr>";
            }
            echo "</table>";
            echo "<br><a href='setup_report_type_table.php?option=parameter+type&suboption=create+parameter'>Create New Parameter</a>";
        } else {
            echo "No parameters found.";
            echo "<br><a href='setup_report_type_table.php?option=parameter+type&suboption=create+parameter'>Create Parameter Table</a>";
        }
    }
} elseif ($option == 'create parameter') {
    // Drop the old parameter table if it exists and recreate it
    $drop_sql = "DROP TABLE IF EXISTS pmc_parameter_type";
    if ($conn->query($drop_sql) === TRUE) {
        echo "✓ Old parameter table dropped<br>";
    } else {
        echo "Note: " . $conn->error . "<br>";
    }

    // Create the new parameter table
    $sql = "CREATE TABLE IF NOT EXISTS pmc_parameter_type (
        id INT AUTO_INCREMENT PRIMARY KEY,
        parameter_name VARCHAR(100) NOT NULL UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

    if ($conn->query($sql) === TRUE) {
        echo "✓ pmc_parameter_type table created successfully!";
    } else {
        echo "Error creating table: " . $conn->error;
    }
} elseif ($option == 'view parameter') {
    // View parameter table
    $sql = "SELECT * FROM pmc_parameter_type";
    $result = $conn->query($sql);
    
    if ($result->num_rows > 0) {
        echo "<table border='1'>";
        echo "<tr><th>ID</th><th>Parameter Name</th><th>Created At</th><th>Updated At</th></tr>";
        while($row = $result->fetch_assoc()) {
            echo "<tr><td>" . $row["id"] . "</td><td>" . $row["parameter_name"] . "</td><td>" . $row["created_at"] . "</td><td>" . $row["updated_at"] . "</td></tr>";
        }
        echo "</table>";
    } else {
        echo "No parameters found.";
    }
} else {
    // Show main menu
    echo "<h1>Database Setup</h1>";
    echo "<div style='margin: 20px 0;'>";
    echo "<h2>Options:</h2>";
    echo "<ul style='list-style-type: none; padding: 0;'>";
    echo "<li style='margin: 10px 0;'><a href='setup_report_type_table.php?option=parameter+type' style='padding: 10px 15px; background-color: #FF9800; color: white; text-decoration: none; border-radius: 4px; font-weight: bold;'>Parameter Type Management</a></li>";
    echo "<li style='margin: 10px 0;'><a href='setup_report_type_table.php' style='padding: 10px 15px; background-color: #2196F3; color: white; text-decoration: none; border-radius: 4px; font-weight: bold;'>Report Type Management</a></li>";
    echo "</ul>";
    echo "</div>";
    
    // Drop the old table if it exists and recreate it
    $drop_sql = "DROP TABLE IF EXISTS pmc_report_type";
    if ($conn->query($drop_sql) === TRUE) {
        echo "✓ Old table dropped<br>";
    } else {
        echo "Note: " . $conn->error . "<br>";
    }

    // Create the new table with correct name
    $sql = "CREATE TABLE IF NOT EXISTS pmc_report_type (
        id INT AUTO_INCREMENT PRIMARY KEY,
        report_type VARCHAR(100) NOT NULL UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

    if ($conn->query($sql) === TRUE) {
        echo "✓ pmc_report_type table created successfully!";
    } else {
        echo "Error creating table: " . $conn->error;
    }
}

$conn->close();
?>
