<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
	http_response_code(200);
	exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
	http_response_code(405);
	echo json_encode([
		'success' => false,
		'message' => 'Method not allowed. Use GET or POST.',
		'code' => 'METHOD_NOT_ALLOWED',
		'data' => null,
	]);
	exit();
}

require_once __DIR__ . '/../../config.php';

$response = [
	'success' => false,
	'message' => '',
	'code' => '',
	'data' => null,
];

$inputData = [];
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
	$inputData = $_GET;
} else {
	$inputData = json_decode(file_get_contents('php://input'), true);
	if (!is_array($inputData)) {
		$inputData = $_POST;
	}
}

$stationId = isset($inputData['station_id']) ? (int)$inputData['station_id'] : 0;
$targetMonth = isset($inputData['target_month']) ? trim((string)$inputData['target_month']) : date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $targetMonth)) {
	$targetMonth = date('Y-m');
}
$targetDate = $targetMonth . '-01';

if ($stationId <= 0) {
	http_response_code(400);
	$response['message'] = 'Station ID is required and must be a positive integer.';
	$response['code'] = 'MISSING_STATION_ID';
	echo json_encode($response);
	exit();
}

$stationStmt = $conn->prepare('SELECT station_id, station_name FROM pmc_station WHERE station_id = ? LIMIT 1');
if (!$stationStmt) {
	http_response_code(500);
	$response['message'] = 'Unable to prepare station lookup.';
	$response['code'] = 'DB_QUERY_ERROR';
	echo json_encode($response);
	exit();
}

$stationStmt->bind_param('i', $stationId);
if (!$stationStmt->execute()) {
	http_response_code(500);
	$response['message'] = 'Unable to execute station lookup.';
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

$shiftStmt = $conn->prepare('SELECT id, shift_name FROM pmc_machine_shift WHERE station_id = ? ORDER BY id ASC, shift_name ASC');
if (!$shiftStmt) {
	http_response_code(500);
	$response['message'] = 'Unable to prepare shift query.';
	$response['code'] = 'DB_QUERY_ERROR';
	echo json_encode($response);
	exit();
}

$shiftStmt->bind_param('i', $stationId);
if (!$shiftStmt->execute()) {
	http_response_code(500);
	$response['message'] = 'Unable to execute shift query.';
	$response['code'] = 'DB_EXECUTION_ERROR';
	echo json_encode($response);
	$shiftStmt->close();
	exit();
}

$shiftResult = $shiftStmt->get_result();
$shifts = [];

while ($shiftResult && ($shiftRow = $shiftResult->fetch_assoc())) {
	$shifts[] = [
		'shift_id' => (int)($shiftRow['id'] ?? 0),
		'shift_name' => (string)($shiftRow['shift_name'] ?? ''),
		'parameters' => [],
	];
}

$shiftStmt->close();

$parameterStmt = $conn->prepare('SELECT id, machine_no, machine_name, is_active FROM pmc_machine_parameters WHERE station_id = ? ORDER BY id ASC');
if (!$parameterStmt) {
	http_response_code(500);
	$response['message'] = 'Unable to prepare parameter query.';
	$response['code'] = 'DB_QUERY_ERROR';
	echo json_encode($response);
	exit();
}

$parameterStmt->bind_param('i', $stationId);
if (!$parameterStmt->execute()) {
	http_response_code(500);
	$response['message'] = 'Unable to execute parameter query.';
	$response['code'] = 'DB_EXECUTION_ERROR';
	echo json_encode($response);
	$parameterStmt->close();
	exit();
}

$parameterResult = $parameterStmt->get_result();
$parameters = [];

while ($parameterResult && ($row = $parameterResult->fetch_assoc())) {
	$parameters[] = [
		'machine_id' => (int)($row['id'] ?? 0),
		'machine_no' => (string)($row['machine_no'] ?? ''),
		'machine_name' => (string)($row['machine_name'] ?? ''),
		'is_active' => isset($row['is_active']) ? (int)$row['is_active'] : 0,
	];
}

$parameterStmt->close();

$targetRows = [];
$targetStmt = $conn->prepare('SELECT target_month, machine_id, shift_id, nominated_area FROM pmc_machine_target_monthly WHERE station_id = ? AND target_month <= ? ORDER BY target_month DESC, updated_at DESC, id DESC');
if ($targetStmt) {
	$targetStmt->bind_param('is', $stationId, $targetDate);
	if ($targetStmt->execute()) {
		$targetResult = $targetStmt->get_result();
		while ($targetResult && ($targetRow = $targetResult->fetch_assoc())) {
			$targetRows[] = [
				'target_month' => (string)($targetRow['target_month'] ?? ''),
				'machine_id' => (int)($targetRow['machine_id'] ?? 0),
				'shift_id' => (int)($targetRow['shift_id'] ?? 0),
				'nominated_area' => strtoupper((string)($targetRow['nominated_area'] ?? 'N')) === 'Y' ? 'Y' : 'N',
			];
		}
	}
	$targetStmt->close();
}

$targetMap = [];
foreach ($targetRows as $targetRow) {
	$targetMonthKey = (string)($targetRow['target_month'] ?? '');
	if ($targetMonthKey === '' || $targetMonthKey > $targetDate) {
		continue;
	}

	$machineId = (int)($targetRow['machine_id'] ?? 0);
	$shiftId = (int)($targetRow['shift_id'] ?? 0);
	if ($machineId <= 0 || $shiftId <= 0) {
		continue;
	}

	$key = $machineId . '|' . $shiftId;
	if (!isset($targetMap[$key])) {
		$targetMap[$key] = (string)($targetRow['nominated_area'] ?? 'N');
	}
}

foreach ($shifts as $index => $shiftRow) {
	$shiftId = (int)($shiftRow['shift_id'] ?? 0);
	$shiftParameters = [];

	foreach ($parameters as $parameterRow) {
		$machineId = (int)($parameterRow['machine_id'] ?? 0);
		$lookupKey = $machineId . '|' . $shiftId;
		$parameterRow['nominated_area'] = isset($targetMap[$lookupKey]) ? $targetMap[$lookupKey] : 'N';
		$shiftParameters[] = $parameterRow;
	}

	$shifts[$index]['parameters'] = $shiftParameters;
}

http_response_code(200);
$response['success'] = true;
$response['message'] = 'Machine shift parameters retrieved successfully.';
$response['code'] = 'SHIFT_PARAMETERS_RETRIEVED';
$response['data'] = [
	'station' => [
		'station_id' => (int)$station['station_id'],
		'station_name' => (string)$station['station_name'],
	],
	'target_month' => $targetMonth,
	'shifts' => $shifts,
];

echo json_encode($response);
exit();
