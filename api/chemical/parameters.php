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

$shiftStmt = $conn->prepare('SELECT id, name FROM pmc_chemical_shift WHERE station_id = ? ORDER BY id ASC');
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
$shiftIndex = [];

while ($shiftResult && ($shiftRow = $shiftResult->fetch_assoc())) {
	$shiftId = (int)$shiftRow['id'];
	$shiftIndex[$shiftId] = count($shifts);
	$shifts[] = [
		'shift_id' => $shiftId,
		'shift_name' => (string)$shiftRow['name'],
		'parameters' => [],
	];
}

$shiftStmt->close();

if (!empty($shifts)) {
	$parameterSql = '
		SELECT
			s.id AS shift_id,
			cp.id AS parameter_id,
			cp.description_of_material,
			cp.units,
			cp.status
		FROM pmc_chemical_shift s
		LEFT JOIN pmc_chemical_shift_parameters csp ON csp.shift_id = s.id
		LEFT JOIN pmc_chemical_parameters cp ON cp.id = csp.chemical_parameter_id
		WHERE s.station_id = ?
		ORDER BY s.id ASC, cp.id ASC
	';

	$parameterStmt = $conn->prepare($parameterSql);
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
	while ($parameterResult && ($row = $parameterResult->fetch_assoc())) {
		$shiftId = (int)$row['shift_id'];
		if (!isset($shiftIndex[$shiftId])) {
			continue;
		}

		if (!empty($row['parameter_id'])) {
			$shifts[$shiftIndex[$shiftId]]['parameters'][] = [
				'parameter_id' => (int)$row['parameter_id'],
				'description_of_material' => (string)$row['description_of_material'],
				'units' => trim((string)($row['units'] ?? '')) !== '' ? (string)$row['units'] : 'Ltrs / Kgs',
				'status' => isset($row['status']) ? (string)$row['status'] : null,
			];
		}
	}
	$parameterStmt->close();
}

http_response_code(200);
$response['success'] = true;
$response['message'] = 'Chemical shift parameters retrieved successfully.';
$response['code'] = 'SHIFT_PARAMETERS_RETRIEVED';
$response['data'] = [
	'station' => [
		'station_id' => (int)$station['station_id'],
		'station_name' => (string)$station['station_name'],
	],
	'shifts' => $shifts,
];

echo json_encode($response);
exit();
