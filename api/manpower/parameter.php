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

$shiftStmt = $conn->prepare('SELECT id, shift_name FROM pmc_manpower_shift WHERE station_id = ? ORDER BY id ASC, shift_name ASC');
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
	$shiftId = (int)($shiftRow['id'] ?? 0);
	if ($shiftId <= 0) {
		continue;
	}

	$shiftIndex[$shiftId] = count($shifts);
	$shifts[] = [
		'shift_id' => $shiftId,
		'shift_name' => (string)($shiftRow['shift_name'] ?? ''),
		'manpower_types' => [],
	];
}

$shiftStmt->close();

$typeStmt = $conn->prepare('
	SELECT DISTINCT
		s.id AS shift_id,
		s.shift_name,
		t.id AS manpower_type_id,
		t.type_name
	FROM pmc_manpower_shift s
	INNER JOIN pmc_manpower_shift_type_map m
		ON m.shift_id = s.id
		AND m.station_id = s.station_id
	INNER JOIN pmc_manpower_type t
		ON t.id = m.manpower_type_id
		AND t.is_active = 1
	WHERE s.station_id = ?
	ORDER BY s.shift_name ASC, t.type_name ASC
');
if (!$typeStmt) {
	http_response_code(500);
	$response['message'] = 'Unable to prepare manpower type query.';
	$response['code'] = 'DB_QUERY_ERROR';
	echo json_encode($response);
	exit();
}

$typeStmt->bind_param('i', $stationId);
if (!$typeStmt->execute()) {
	http_response_code(500);
	$response['message'] = 'Unable to execute manpower type query.';
	$response['code'] = 'DB_EXECUTION_ERROR';
	echo json_encode($response);
	$typeStmt->close();
	exit();
}

$typeResult = $typeStmt->get_result();

while ($typeResult && ($typeRow = $typeResult->fetch_assoc())) {
	$shiftId = (int)($typeRow['shift_id'] ?? 0);
	$typeId = (int)($typeRow['manpower_type_id'] ?? 0);

	if ($shiftId <= 0 || $typeId <= 0 || !isset($shiftIndex[$shiftId])) {
		continue;
	}

	$shifts[$shiftIndex[$shiftId]]['manpower_types'][] = [
		'manpower_type_id' => $typeId,
		'type_name' => (string)($typeRow['type_name'] ?? ''),
		'parameters' => [],
	];
}

$typeStmt->close();

$paramStmt = $conn->prepare('SELECT id, parameter_name, parameter_code, display_order FROM pmc_manpower_parameters ORDER BY display_order ASC, id ASC');
if (!$paramStmt) {
	http_response_code(500);
	$response['message'] = 'Unable to prepare manpower parameter query.';
	$response['code'] = 'DB_QUERY_ERROR';
	echo json_encode($response);
	exit();
}

if (!$paramStmt->execute()) {
	http_response_code(500);
	$response['message'] = 'Unable to execute manpower parameter query.';
	$response['code'] = 'DB_EXECUTION_ERROR';
	echo json_encode($response);
	$paramStmt->close();
	exit();
}

$paramResult = $paramStmt->get_result();
$parameters = [];

while ($paramResult && ($paramRow = $paramResult->fetch_assoc())) {
	$parameters[] = [
		'parameter_id' => (int)($paramRow['id'] ?? 0),
		'parameter_name' => (string)($paramRow['parameter_name'] ?? ''),
		'parameter_code' => (string)($paramRow['parameter_code'] ?? ''),
		'display_order' => (int)($paramRow['display_order'] ?? 0),
	];
}

$paramStmt->close();

// load latest applicable target per shift+manpower_type (use current month if available, otherwise latest <= current month)
$targetMap = [];
$targetDate = date('Y-m-01');
$targetStmt = $conn->prepare(
	'SELECT t.shift_id, t.manpower_type_id, t.target_qty FROM pmc_manpower_target t INNER JOIN (SELECT station_id, shift_id, manpower_type_id, MAX(target_date) AS target_date FROM pmc_manpower_target WHERE station_id = ? AND target_date <= ? GROUP BY station_id, shift_id, manpower_type_id) latest ON latest.station_id = t.station_id AND latest.shift_id = t.shift_id AND latest.manpower_type_id = t.manpower_type_id AND latest.target_date = t.target_date WHERE t.station_id = ?'
);
if ($targetStmt) {
	$targetStmt->bind_param('isi', $stationId, $targetDate, $stationId);
	if ($targetStmt->execute()) {
		$targetRes = $targetStmt->get_result();
		while ($targetRes && ($trow = $targetRes->fetch_assoc())) {
			$key = (int)$trow['shift_id'] . '|' . (int)$trow['manpower_type_id'];
			$targetMap[$key] = isset($trow['target_qty']) ? (int)$trow['target_qty'] : 0;
		}
	}
	$targetStmt->close();
}

foreach ($shifts as $shiftIndexKey => $shiftRow) {
	if (empty($shiftRow['manpower_types'])) {
		continue;
	}

	foreach ($shiftRow['manpower_types'] as $typeIndex => $typeRow) {
		$shiftId = (int)($shiftRow['shift_id'] ?? 0);
		$typeId = (int)($typeRow['manpower_type_id'] ?? 0);
		$key = $shiftId . '|' . $typeId;

		$paramsWithTarget = [];
		foreach ($parameters as $p) {
			$paramItem = $p;
			$code = isset($paramItem['parameter_code']) ? strtoupper(trim((string)$paramItem['parameter_code'])) : '';
			if ($code === 'PROVIDED_BY_CONTRACTOR') {
				$paramItem['target_qty'] = isset($targetMap[$key]) ? $targetMap[$key] : 0;
			}
			$paramsWithTarget[] = $paramItem;
		}

		$shifts[$shiftIndexKey]['manpower_types'][$typeIndex]['parameters'] = $paramsWithTarget;
	}
}

http_response_code(200);
$response['success'] = true;
$response['message'] = 'Manpower shift parameters retrieved successfully.';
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
