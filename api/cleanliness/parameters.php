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

$sql = '
	SELECT
		s.id AS shift_id,
		s.name AS shift_name,
		cp.id AS parameter_id,
		cp.description,
		cp.approx_quantity,
		cp.frequency,
		cp.percentage_weightage,
		cp.parameter_type
	FROM pmc_cleanliness_shift s
	LEFT JOIN pmc_cleanliness_shift_parameters csp ON csp.shift_id = s.id
	LEFT JOIN pmc_cleanliness_parameters cp ON cp.id = csp.parameter_id
	WHERE s.station_id = ?
	ORDER BY s.id ASC, cp.id ASC
';

$stmt = $conn->prepare($sql);
if (!$stmt) {
	http_response_code(500);
	$response['message'] = 'Unable to prepare parameter query.';
	$response['code'] = 'DB_QUERY_ERROR';
	echo json_encode($response);
	exit();
}

$stmt->bind_param('i', $stationId);
if (!$stmt->execute()) {
	http_response_code(500);
	$response['message'] = 'Unable to execute parameter query.';
	$response['code'] = 'DB_EXECUTION_ERROR';
	echo json_encode($response);
	$stmt->close();
	exit();
}

$result = $stmt->get_result();

$targetMap = [];
$targetStmt = $conn->prepare('
	SELECT t.parameter_id, t.target_date, t.work_qty_sqft
	FROM pmc_cleanliness_target_daily t
	INNER JOIN (
		SELECT parameter_id, MAX(target_date) AS target_date
		FROM pmc_cleanliness_target_daily
		WHERE station_id = ?
		GROUP BY parameter_id
	) latest_target
		ON latest_target.parameter_id = t.parameter_id
	   AND latest_target.target_date = t.target_date
	WHERE t.station_id = ?
');

if ($targetStmt) {
	$targetStmt->bind_param('ii', $stationId, $stationId);
	if ($targetStmt->execute()) {
		$targetResult = $targetStmt->get_result();
		while ($targetResult && ($targetRow = $targetResult->fetch_assoc())) {
			$parameterId = (int)($targetRow['parameter_id'] ?? 0);
			if ($parameterId <= 0) {
				continue;
			}

			$targetMap[$parameterId] = [
				'work_qty_sqft' => $targetRow['work_qty_sqft'] !== null ? (float)$targetRow['work_qty_sqft'] : null,
			];
		}
	}
	$targetStmt->close();
}

	$shifts = [];
	$shiftIndex = [];

	// build shifts and parameters from the original joined result
	while ($result && ($row = $result->fetch_assoc())) {
		$shiftId = (int)$row['shift_id'];

		if (!isset($shiftIndex[$shiftId])) {
			$shiftIndex[$shiftId] = count($shifts);
			$shifts[] = [
				'shift_id' => $shiftId,
				'shift_name' => (string)$row['shift_name'],
				'parameters' => [],
			];
		}

		if (!empty($row['parameter_id'])) {
			$parameterId = (int)$row['parameter_id'];
			$shifts[$shiftIndex[$shiftId]]['parameters'][] = [
				'parameter_id' => $parameterId,
				'description' => (string)$row['description'],
				'approx_quantity' => isset($row['approx_quantity']) && $row['approx_quantity'] !== null ? (string)$row['approx_quantity'] : '',
				'frequency' => isset($row['frequency']) && $row['frequency'] !== null ? (string)$row['frequency'] : '',
				'percentage_weightage' => $row['percentage_weightage'] !== null ? number_format((float)$row['percentage_weightage'], 2, '.', '') : null,
				'parameter_type' => isset($row['parameter_type']) ? (string)$row['parameter_type'] : null,
				'work_qty_sqft' => isset($targetMap[$parameterId]) ? $targetMap[$parameterId]['work_qty_sqft'] : null,
			];
		}
	}

http_response_code(200);
$response['success'] = true;
$response['message'] = 'Cleanliness shift parameters retrieved successfully.';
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
