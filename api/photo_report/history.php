<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
	http_response_code(200);
	exit();
}

require_once __DIR__ . '/../../config.php';

function jsonResponse(int $statusCode, bool $success, string $message, string $code, $data = null): void
{
	http_response_code($statusCode);
	echo json_encode([
		'success' => $success,
		'message' => $message,
		'code' => $code,
		'data' => $data,
	]);
	exit();
}

// Support both GET and POST requests
$requestData = ($_SERVER['REQUEST_METHOD'] === 'POST') ? json_decode(file_get_contents('php://input'), true) ?? $_POST : $_GET;

$stationId = isset($requestData['station_id']) ? (int)$requestData['station_id'] : 0;
if ($stationId <= 0) {
	jsonResponse(400, false, 'station_id is required and must be a positive integer.', 'MISSING_STATION_ID');
}

// Date filters - optional
$fromDate = isset($requestData['from_date']) ? trim((string)$requestData['from_date']) : '';
$tillDate = isset($requestData['till_date']) ? trim((string)$requestData['till_date']) : (isset($requestData['to_date']) ? trim((string)$requestData['to_date']) : '');

if ($fromDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
	$fromDate = '';
}
if ($tillDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tillDate)) {
	$tillDate = '';
}
if ($fromDate !== '' && $tillDate !== '' && $fromDate > $tillDate) {
	$tmp = $fromDate;
	$fromDate = $tillDate;
	$tillDate = $tmp;
}

// Fetch station details
$stationStmt = $conn->prepare('SELECT station_id, station_name FROM pmc_station WHERE station_id = ? LIMIT 1');
if (!$stationStmt) {
	jsonResponse(500, false, 'Unable to prepare station lookup.', 'DB_QUERY_ERROR');
}
$stationStmt->bind_param('i', $stationId);
$stationStmt->execute();
$stationResult = $stationStmt->get_result();
$station = $stationResult ? $stationResult->fetch_assoc() : null;
$stationStmt->close();

if (!$station) {
	jsonResponse(404, false, 'Station not found.', 'STATION_NOT_FOUND');
}

// Query photo reports
$sql = 'SELECT id, photo, remark, auditor_name, shift, platform_no, before_after, parent_id, created_at, updated_at FROM pmc_photo_report WHERE station_id = ?';
$params = [$stationId];
$types = 'i';

if ($fromDate !== '') {
	$sql .= ' AND DATE(created_at) >= ?';
	$params[] = $fromDate;
	$types .= 's';
}
if ($tillDate !== '') {
	$sql .= ' AND DATE(created_at) <= ?';
	$params[] = $tillDate;
	$types .= 's';
}
$sql .= ' ORDER BY created_at DESC, id DESC';

$stmt = $conn->prepare($sql);
if (!$stmt) {
	jsonResponse(500, false, 'Unable to prepare photo report query.', 'DB_QUERY_ERROR');
}

if (!empty($params)) {
	$stmt->bind_param($types, ...$params);
}

if (!$stmt->execute()) {
	$errorMessage = $stmt->error;
	$stmt->close();
	jsonResponse(500, false, 'Failed to fetch photo reports: ' . $errorMessage, 'DB_EXECUTION_ERROR');
}

$res = $stmt->get_result();
$photoRows = [];

while ($res && ($row = $res->fetch_assoc())) {
	$photoRows[] = [
		'id' => (int)$row['id'],
		'photo' => (string)($row['photo'] ?? ''),
		'remark' => (string)($row['remark'] ?? ''),
		'auditor_name' => (string)($row['auditor_name'] ?? ''),
		'shift' => (string)($row['shift'] ?? ''),
		'platform_no' => (string)($row['platform_no'] ?? ''),
		'before_after' => (string)($row['before_after'] ?? 'Before'),
		'parent_id' => $row['parent_id'] !== null ? (int)$row['parent_id'] : null,
		'created_at' => (string)($row['created_at'] ?? ''),
		'updated_at' => (string)($row['updated_at'] ?? ''),
	];
}
$stmt->close();

jsonResponse(200, true, 'Photo reports fetched successfully.', 'REPORTS_FETCHED', $photoRows);
