<?php
// Seed default report assignments for all stations
require_once __DIR__ . '/../config.php';

$reports = [
    'index.php',
    'daily_surprise.php',
    'daily_performance.php',
    'chemical_report.php',
    'manpower_log.php',
    'daily_machine_report.php',
    'feedback',
    'billing-invoice.php'
];

$stationsRes = $conn->query("SELECT station_id FROM pmc_station");
if (!$stationsRes) {
    echo "No stations table found or query failed: " . $conn->error . "\n";
    exit(1);
}

$ins = $conn->prepare("INSERT INTO report_assignments (station_id, report_key, enabled, display_order) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), display_order = VALUES(display_order)");
if (!$ins) {
    echo "Prepare failed: " . $conn->error . "\n";
    exit(1);
}

$count = 0;
while ($s = $stationsRes->fetch_assoc()) {
    $sid = (int)$s['station_id'];
    foreach ($reports as $i => $r) {
        $enabled = 1;
        $ins->bind_param('isii', $sid, $r, $enabled, $i);
        $ins->execute();
        $count += $ins->affected_rows >= 0 ? 1 : 0;
    }
}

$ins->close();
$conn->close();

echo "Seeded default report assignments for stations (attempted inserts: {$count}).\n";

?>
