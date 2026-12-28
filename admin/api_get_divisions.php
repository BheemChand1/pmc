<?php
include 'include/config.php';

if (isset($_GET['zone_id'])) {
    $zone_id = (int)$_GET['zone_id'];
    
    $sql = "SELECT division_id, division_name FROM pmc_division WHERE zone_id='$zone_id' AND status='Active' ORDER BY division_name";
    $result = $conn->query($sql);
    
    $divisions = [];
    if ($result->num_rows > 0) {
        while($row = $result->fetch_assoc()) {
            $divisions[] = [
                'id' => $row['division_id'],
                'name' => $row['division_name']
            ];
        }
    }
    
    header('Content-Type: application/json');
    echo json_encode($divisions);
} else {
    echo json_encode([]);
}
?>
