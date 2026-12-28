<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed. Use GET or POST.',
        'code' => 'METHOD_NOT_ALLOWED'
    ]);
    exit();
}

require_once __DIR__ . '/../../config.php';

$response = [
    'success' => false,
    'message' => '',
    'code' => '',
    'data' => null
];

$inputData = [];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $inputData = $_GET;
} else {
    $inputData = json_decode(file_get_contents('php://input'), true);
    if (!$inputData) {
        $inputData = $_POST;
    }
}

$stationId = isset($inputData['station_id']) ? (int)$inputData['station_id'] : 0;

if ($stationId <= 0) {
    http_response_code(400);
    $response['message'] = 'Station ID is required and must be a positive integer.';
    $response['code'] = 'MISSING_STATION_ID';
    echo json_encode($response);
    exit();
}

$stationStmt = $conn->prepare('
    SELECT station_id, station_name, short_name, status 
    FROM pmc_station 
    WHERE station_id = ? 
    LIMIT 1
');

if (!$stationStmt) {
    http_response_code(500);
    $response['message'] = 'Database query error.';
    $response['code'] = 'DB_QUERY_ERROR';
    echo json_encode($response);
    exit();
}

$stationStmt->bind_param('i', $stationId);

if (!$stationStmt->execute()) {
    http_response_code(500);
    $response['message'] = 'Database execution error.';
    $response['code'] = 'DB_EXECUTION_ERROR';
    echo json_encode($response);
    $stationStmt->close();
    exit();
}

$stationResult = $stationStmt->get_result();
$station = $stationResult ? $stationResult->fetch_assoc() : null;
$stationStmt->close();

if (!$station) {
    http_response_code(404);
    $response['message'] = 'Station not found.';
    $response['code'] = 'STATION_NOT_FOUND';
    echo json_encode($response);
    exit();
}

$stationStatus = strtolower(trim((string)($station['status'] ?? '')));

if ($stationStatus !== 'active') {
    http_response_code(403);
    $response['message'] = 'Station is inactive.';
    $response['code'] = 'STATION_INACTIVE';
    echo json_encode($response);
    exit();
}

$reportsStmt = $conn->prepare('
    SELECT 
        id,
        station_id,
        report_key,
        display_order,
        enabled
    FROM report_assignments
    WHERE station_id = ?
    AND report_key NOT IN ("billing-invoice.php", "feedback")
    ORDER BY display_order ASC, id ASC
');

if (!$reportsStmt) {
    http_response_code(500);
    $response['message'] = 'Database query error.';
    $response['code'] = 'DB_QUERY_ERROR';
    echo json_encode($response);
    exit();
}

$reportsStmt->bind_param('i', $stationId);

if (!$reportsStmt->execute()) {
    http_response_code(500);
    $response['message'] = 'Database execution error.';
    $response['code'] = 'DB_EXECUTION_ERROR';
    echo json_encode($response);
    $reportsStmt->close();
    exit();
}

$reportsResult = $reportsStmt->get_result();

$reportNameMap = [
    'photo_report.php' => 'Photo Report',
    'daily_surprise.php' => 'Daily Surprise Visit',
    'daily_performance.php' => 'Cleanliness Report',
    'chemical_report.php' => 'Chemical Report',
    'manpower_log.php' => 'Manpower Log',
    'daily_machine_report.php' => 'Daily Machine Report',
    'feedback' => 'Feedback',
    'billing-invoice.php' => 'Billing Invoice'
];

$reports = [];

while ($reportsResult && ($reportRow = $reportsResult->fetch_assoc())) {
    $reportKey = (string)$reportRow['report_key'];
    $reports[] = [
        'report_key' => $reportKey,
        'report_name' => isset($reportNameMap[$reportKey]) ? $reportNameMap[$reportKey] : $reportKey
    ];
}

$reportsStmt->close();

http_response_code(200);
$response['success'] = true;
$response['message'] = 'Report assignments retrieved successfully.';
$response['code'] = 'ASSIGNMENTS_RETRIEVED';
$response['data'] = [
    'station' => [
        'station_id' => (int)$station['station_id'],
        'station_name' => (string)$station['station_name']
    ],
    'reports' => $reports
];

echo json_encode($response);
exit();
