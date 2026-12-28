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
	echo json_encode(['success' => false, 'message' => 'Method not allowed. Use GET or POST.', 'code' => 'METHOD_NOT_ALLOWED']);
	exit();
}

require_once __DIR__ . '/../../config.php';

$input = [];
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
	$input = $_GET;
} else {
	$input = json_decode(file_get_contents('php://input'), true);
	if (!$input) $input = $_POST;
}

$stationId = isset($input['station_id']) ? (int)$input['station_id'] : 0;
if ($stationId <= 0) {
	http_response_code(400);
	echo json_encode(['success' => false, 'message' => 'station_id is required and must be a positive integer.', 'code' => 'MISSING_STATION_ID']);
	exit();
}

// Verify station exists and is active
$sstmt = $conn->prepare('SELECT station_id, station_name, status FROM pmc_station WHERE station_id = ? LIMIT 1');
if (!$sstmt) {
	http_response_code(500);
	echo json_encode(['success' => false, 'message' => 'Database query error.', 'code' => 'DB_QUERY_ERROR']);
	exit();
}
$sstmt->bind_param('i', $stationId);
if (!$sstmt->execute()) {
	http_response_code(500);
	echo json_encode(['success' => false, 'message' => 'Database execution error.', 'code' => 'DB_EXECUTION_ERROR']);
	$sstmt->close();
	exit();
}
$sres = $sstmt->get_result();
$station = $sres ? $sres->fetch_assoc() : null;
$sstmt->close();
if (!$station) {
	http_response_code(404);
	echo json_encode(['success' => false, 'message' => 'Station not found.', 'code' => 'STATION_NOT_FOUND']);
	exit();
}

// Fetch parameters for this station
$pstmt = $conn->prepare('SELECT id, parameter_name FROM pmc_surprise_parameter WHERE station_id = ? ORDER BY id ASC');
if (!$pstmt) {
	http_response_code(500);
	echo json_encode(['success' => false, 'message' => 'Database query error (parameters).', 'code' => 'DB_QUERY_ERROR']);
	exit();
}
$pstmt->bind_param('i', $stationId);
if (!$pstmt->execute()) {
	http_response_code(500);
	echo json_encode(['success' => false, 'message' => 'Database execution error (parameters).', 'code' => 'DB_EXECUTION_ERROR']);
	$pstmt->close();
	exit();
}
$pres = $pstmt->get_result();
$parameters = [];
$paramIds = [];
while ($pres && ($row = $pres->fetch_assoc())) {
	$parameters[(int)$row['id']] = [
		'parameter_id' => (int)$row['id'],
		'parameter_name' => (string)$row['parameter_name'],
		'sub_parameters' => []
	];
	$paramIds[] = (int)$row['id'];
}
$pstmt->close();

if (empty($paramIds)) {
	// return empty list
	http_response_code(200);
	echo json_encode(['success' => true, 'message' => 'No parameters found for station.', 'code' => 'NO_PARAMETERS', 'data' => ['station_id' => $stationId, 'station_name' => $station['station_name'], 'parameters' => []]]);
	exit();
}

// Fetch all sub-parameters for these parameter ids in one query
$placeholders = implode(',', array_fill(0, count($paramIds), '?'));
$types = str_repeat('i', count($paramIds)) . 'i'; // parameter ids + station_id for last param
$sql = "SELECT id, name, choice_1, choice_2, parameter_id FROM pmc_surprise_sub_parameter WHERE parameter_id IN ($placeholders) AND station_id = ? ORDER BY id ASC";

$stmt = $conn->prepare($sql);
if (!$stmt) {
	http_response_code(500);
	echo json_encode(['success' => false, 'message' => 'Database query error (sub-parameters).', 'code' => 'DB_QUERY_ERROR']);
	exit();
}

$bindParams = [];
foreach ($paramIds as $i => $pid) {
	$bindParams[] = &$paramIds[$i];
}
$bindParams[] = &$stationId;

array_unshift($bindParams, $types);
call_user_func_array([$stmt, 'bind_param'], $bindParams);

if (!$stmt->execute()) {
	http_response_code(500);
	echo json_encode(['success' => false, 'message' => 'Database execution error (sub-parameters).', 'code' => 'DB_EXECUTION_ERROR']);
	$stmt->close();
	exit();
}

$sres = $stmt->get_result();
while ($sres && ($r = $sres->fetch_assoc())) {
	$pid = (int)$r['parameter_id'];
	if (!isset($parameters[$pid])) continue;
	$parameters[$pid]['sub_parameters'][] = [
		'id' => (int)$r['id'],
		'name' => (string)$r['name'],
		'choice_1' => isset($r['choice_1']) ? (string)$r['choice_1'] : null,
		'choice_2' => isset($r['choice_2']) ? (string)$r['choice_2'] : null
	];
}
$stmt->close();

// Re-index parameters as array
$outParams = array_values($parameters);

http_response_code(200);
echo json_encode(['success' => true, 'message' => 'Parameters retrieved successfully.', 'code' => 'PARAMETERS_RETRIEVED', 'data' => ['station_id' => $stationId, 'station_name' => $station['station_name'], 'parameters' => $outParams]]);
exit();
