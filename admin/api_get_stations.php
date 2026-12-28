<?php
include 'include/config.php';

if (isset($_GET['division_id'])) {
    $division_id = (int)$_GET['division_id'];
    
    $result = $conn->query("SELECT station_id, station_name FROM pmc_station WHERE division_id = $division_id AND status='Active' ORDER BY station_name");
    
    $stations = array();
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $stations[] = [
                'id' => $row['station_id'],
                'name' => $row['station_name']
            ];
        }
    }
    
    header('Content-Type: application/json');
    echo json_encode($stations);
}

$conn->close();
?>
