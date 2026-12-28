<?php
include 'config.php';

$stationId = isset($_SESSION['stationId']) ? (int)$_SESSION['stationId'] : 0;

if ($stationId <= 0) {
    echo "No station assigned to session.";
    exit;
}

echo "<h3>Debug: Cleanliness Target Data</h3>";

// Check targets
echo "<h4>Targets in pmc_cleanliness_target_daily:</h4>";
$targetStmt = $conn->prepare("SELECT target_date, parameter_id, work_qty_sqft, station_id FROM pmc_cleanliness_target_daily WHERE station_id = ? ORDER BY target_date DESC LIMIT 20");
if ($targetStmt) {
    $targetStmt->bind_param('i', $stationId);
    $targetStmt->execute();
    $targetRes = $targetStmt->get_result();
    
    if ($targetRes->num_rows > 0) {
        echo "<table border='1' cellpadding='10'>";
        echo "<tr><th>Target Date</th><th>Parameter ID</th><th>Work Qty (sqft)</th></tr>";
        while ($row = $targetRes->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . htmlspecialchars($row['target_date']) . "</td>";
            echo "<td>" . htmlspecialchars($row['parameter_id']) . "</td>";
            echo "<td>" . htmlspecialchars($row['work_qty_sqft']) . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p style='color: red;'><strong>NO TARGETS FOUND</strong> for this station.</p>";
    }
    $targetStmt->close();
}

// Check reports
echo "<h4>Reports in pmc_cleanliness_report (latest 20):</h4>";
$reportStmt = $conn->prepare("SELECT DISTINCT report_date FROM pmc_cleanliness_report WHERE station_id = ? ORDER BY report_date DESC LIMIT 20");
if ($reportStmt) {
    $reportStmt->bind_param('i', $stationId);
    $reportStmt->execute();
    $reportRes = $reportStmt->get_result();
    
    if ($reportRes->num_rows > 0) {
        echo "<ul>";
        while ($row = $reportRes->fetch_assoc()) {
            echo "<li>" . htmlspecialchars($row['report_date']) . "</li>";
        }
        echo "</ul>";
    } else {
        echo "<p style='color: orange;'>No reports found for this station.</p>";
    }
    $reportStmt->close();
}

echo "<br><a href='daily_performance.php'>Back to Report</a>";
$conn->close();
?>
