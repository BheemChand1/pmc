<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
	http_response_code(200);
	exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	http_response_code(405);
	echo json_encode([
		'success' => false,
		'message' => 'Method not allowed. Use POST.',
		'code' => 'METHOD_NOT_ALLOWED',
		'data' => null,
	]);
	exit();
}

require_once __DIR__ . '/../../config.php';

$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload)) {
	http_response_code(400);
	echo json_encode([
		'success' => false,
		'message' => 'Invalid JSON payload.',
		'code' => 'INVALID_JSON',
		'data' => null,
	]);
	exit();
}

$stationId = isset($payload['station_id']) ? (int)$payload['station_id'] : 0;
$userId = isset($payload['user_id']) ? (int)$payload['user_id'] : 0;
$auditorName = isset($payload['auditor_name']) ? trim((string)$payload['auditor_name']) : '';
$shiftId = isset($payload['shift_id']) ? (int)$payload['shift_id'] : 0;
$manpowerTypeId = isset($payload['manpower_type_id']) ? (int)$payload['manpower_type_id'] : 0;
$data = isset($payload['data']) && is_array($payload['data']) ? $payload['data'] : [];

if ($stationId <= 0 || $userId <= 0 || $shiftId <= 0 || $manpowerTypeId <= 0 || empty($data)) {
	http_response_code(400);
	echo json_encode([
		'success' => false,
		'message' => 'station_id, user_id, shift_id, manpower_type_id and data are required.',
		'code' => 'MISSING_FIELDS',
		'data' => null,
	]);
	exit();
}

// Same date handling as cleanliness: 6am cutoff means reports before 6am belong to previous day.
$hour = (int)date('H');
$reportDate = $hour < 6 ? date('Y-m-d', strtotime('-1 day')) : date('Y-m-d');

$stationStmt = $conn->prepare('SELECT station_id, station_name FROM pmc_station WHERE station_id = ? LIMIT 1');
if (!$stationStmt) {
	http_response_code(500);
	echo json_encode([
		'success' => false,
		'message' => 'Unable to prepare station lookup.',
		'code' => 'DB_QUERY_ERROR',
		'data' => null,
	]);
	exit();
}

$stationStmt->bind_param('i', $stationId);
if (!$stationStmt->execute()) {
	http_response_code(500);
	echo json_encode([
		'success' => false,
		'message' => 'Unable to execute station lookup.',
		'code' => 'DB_EXECUTION_ERROR',
		'data' => null,
	]);
	$stationStmt->close();
	exit();
}

$stationResult = $stationStmt->get_result();
$station = $stationResult ? $stationResult->fetch_assoc() : null;
$stationStmt->close();

if (!$station) {
	http_response_code(404);
	echo json_encode([
		'success' => false,
		'message' => 'Station not found.',
		'code' => 'STATION_NOT_FOUND',
		'data' => null,
	]);
	exit();
}

$typeStmt = $conn->prepare('SELECT id, type_name, is_active FROM pmc_manpower_type WHERE id = ? LIMIT 1');
if (!$typeStmt) {
	http_response_code(500);
	echo json_encode([
		'success' => false,
		'message' => 'Unable to prepare manpower type lookup.',
		'code' => 'DB_QUERY_ERROR',
		'data' => null,
	]);
	exit();
}

$typeStmt->bind_param('i', $manpowerTypeId);
if (!$typeStmt->execute()) {
	http_response_code(500);
	echo json_encode([
		'success' => false,
		'message' => 'Unable to execute manpower type lookup.',
		'code' => 'DB_EXECUTION_ERROR',
		'data' => null,
	]);
	$typeStmt->close();
	exit();
}

$typeResult = $typeStmt->get_result();
$typeRow = $typeResult ? $typeResult->fetch_assoc() : null;
$typeStmt->close();

if (!$typeRow || (int)($typeRow['is_active'] ?? 0) !== 1) {
	http_response_code(404);
	echo json_encode([
		'success' => false,
		'message' => 'Manpower type not found or inactive.',
		'code' => 'TYPE_NOT_FOUND',
		'data' => null,
	]);
	exit();
}

$mapStmt = $conn->prepare('SELECT 1 FROM pmc_manpower_shift_type_map WHERE station_id = ? AND shift_id = ? AND manpower_type_id = ? LIMIT 1');
if (!$mapStmt) {
	http_response_code(500);
	echo json_encode([
		'success' => false,
		'message' => 'Unable to prepare shift mapping lookup.',
		'code' => 'DB_QUERY_ERROR',
		'data' => null,
	]);
	exit();
}

$mapStmt->bind_param('iii', $stationId, $shiftId, $manpowerTypeId);
if (!$mapStmt->execute()) {
	http_response_code(500);
	echo json_encode([
		'success' => false,
		'message' => 'Unable to execute shift mapping lookup.',
		'code' => 'DB_EXECUTION_ERROR',
		'data' => null,
	]);
	$mapStmt->close();
	exit();
}

$mapResult = $mapStmt->get_result();
$mapRow = $mapResult ? $mapResult->fetch_assoc() : null;
$mapStmt->close();

if (!$mapRow) {
	http_response_code(404);
	echo json_encode([
		'success' => false,
		'message' => 'Shift and manpower type mapping not found for this station.',
		'code' => 'MAPPING_NOT_FOUND',
		'data' => null,
	]);
	exit();
}

$paramIds = [];
foreach ($data as $paramIdStr => $paramObj) {
	$paramId = (int)$paramIdStr;
	if ($paramId <= 0) {
		continue;
	}
	$paramIds[] = $paramId;
}
$paramIds = array_values(array_unique($paramIds));

if (empty($paramIds)) {
	http_response_code(400);
	echo json_encode([
		'success' => false,
		'message' => 'No valid parameter rows found in data.',
		'code' => 'INVALID_PARAMETERS',
		'data' => null,
	]);
	exit();
}

$conn->begin_transaction();

try {
	$groupCountStmt = $conn->prepare(
		'SELECT COUNT(*) AS cnt
		 FROM (
		 	SELECT DISTINCT s.id AS shift_id, t.id AS manpower_type_id
		 	FROM pmc_manpower_shift s
		 	INNER JOIN pmc_manpower_shift_type_map m ON m.shift_id = s.id AND m.station_id = s.station_id
		 	INNER JOIN pmc_manpower_type t ON t.id = m.manpower_type_id AND t.is_active = 1
		 	WHERE s.station_id = ?
		 ) x'
	);
	if (!$groupCountStmt) {
		throw new Exception('Unable to prepare mapped group count query: ' . $conn->error);
	}
	$groupCountStmt->bind_param('i', $stationId);
	if (!$groupCountStmt->execute()) {
		throw new Exception('Unable to execute mapped group count query: ' . $groupCountStmt->error);
	}
	$groupCountRes = $groupCountStmt->get_result();
	$groupCountRow = $groupCountRes ? $groupCountRes->fetch_assoc() : null;
	$totalGroups = $groupCountRow ? (int)$groupCountRow['cnt'] : 0;
	$groupCountStmt->close();

	$lastTokenStmt = $conn->prepare('SELECT token_id FROM pmc_manpower_report WHERE station_id = ? AND report_date = ? ORDER BY id DESC LIMIT 1');
	if (!$lastTokenStmt) {
		throw new Exception('Unable to prepare last token query: ' . $conn->error);
	}
	$lastTokenStmt->bind_param('is', $stationId, $reportDate);
	if (!$lastTokenStmt->execute()) {
		throw new Exception('Unable to execute last token query: ' . $lastTokenStmt->error);
	}
	$lastTokenRes = $lastTokenStmt->get_result();
	$lastTokenRow = $lastTokenRes ? $lastTokenRes->fetch_assoc() : null;
	$lastTokenStmt->close();

	$useToken = null;
	if ($lastTokenRow && trim((string)($lastTokenRow['token_id'] ?? '')) !== '') {
		$candidate = trim((string)$lastTokenRow['token_id']);
		$countGroupStmt = $conn->prepare(
			'SELECT COUNT(DISTINCT CONCAT(shift_id, "|", manpower_type_id)) AS c
			 FROM pmc_manpower_report
			 WHERE station_id = ? AND report_date = ? AND token_id = ?'
		);
		if (!$countGroupStmt) {
			throw new Exception('Unable to prepare token group count query: ' . $conn->error);
		}
		$countGroupStmt->bind_param('iss', $stationId, $reportDate, $candidate);
		if (!$countGroupStmt->execute()) {
			throw new Exception('Unable to execute token group count query: ' . $countGroupStmt->error);
		}
		$countGroupRes = $countGroupStmt->get_result();
		$countGroupRow = $countGroupRes ? $countGroupRes->fetch_assoc() : null;
		$countGroupStmt->close();

		$distinctGroups = $countGroupRow ? (int)$countGroupRow['c'] : 0;
		if ($distinctGroups < $totalGroups) {
			$useToken = $candidate;
		}
	}

	if ($useToken === null) {
		$tokenCountStmt = $conn->prepare('SELECT COUNT(DISTINCT token_id) AS c FROM pmc_manpower_report WHERE station_id = ? AND report_date = ?');
		if (!$tokenCountStmt) {
			throw new Exception('Unable to prepare token count query: ' . $conn->error);
		}
		$tokenCountStmt->bind_param('is', $stationId, $reportDate);
		if (!$tokenCountStmt->execute()) {
			throw new Exception('Unable to execute token count query: ' . $tokenCountStmt->error);
		}
		$tokenCountRes = $tokenCountStmt->get_result();
		$tokenCountRow = $tokenCountRes ? $tokenCountRes->fetch_assoc() : null;
		$tokenCountStmt->close();

		$nextIndex = ($tokenCountRow ? (int)$tokenCountRow['c'] : 0) + 1;
		$useToken = sprintf('MP-%s-%03d', date('Ymd'), $nextIndex);
	}

	$deleteStmt = $conn->prepare(
		'DELETE FROM pmc_manpower_report
		 WHERE station_id = ?
		   AND report_date = ?
		   AND shift_id = ?
		   AND manpower_type_id = ?
		   AND parameter_id = ?
		   AND token_id = ?'
	);
	if (!$deleteStmt) {
		throw new Exception('Unable to prepare delete query: ' . $conn->error);
	}

	$insertStmt = $conn->prepare(
		'INSERT INTO pmc_manpower_report
			(station_id, report_date, shift_id, manpower_type_id, parameter_id, quantity, auditor_name, token_id, created_at, updated_at)
		 VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
	);
	if (!$insertStmt) {
		throw new Exception('Unable to prepare insert query: ' . $conn->error);
	}

	$inserted = 0;
	foreach ($data as $paramIdStr => $paramObj) {
		$parameterId = (int)$paramIdStr;
		if ($parameterId <= 0) {
			continue;
		}

		$value = isset($paramObj['value']) ? (int)$paramObj['value'] : 0;
		if ($value < 0) {
			$value = 0;
		}

		$deleteStmt->bind_param('isiiis', $stationId, $reportDate, $shiftId, $manpowerTypeId, $parameterId, $useToken);
		if (!$deleteStmt->execute()) {
			throw new Exception('Failed to clear existing manpower row: ' . $deleteStmt->error);
		}

		$insertStmt->bind_param('isiiiiss', $stationId, $reportDate, $shiftId, $manpowerTypeId, $parameterId, $value, $auditorName, $useToken);
		if (!$insertStmt->execute()) {
			throw new Exception('Failed to insert manpower row: ' . $insertStmt->error);
		}
		$inserted++;
	}

	$deleteStmt->close();
	$insertStmt->close();

	$conn->commit();

	http_response_code(200);
	echo json_encode([
		'success' => true,
		'message' => 'Manpower report submitted successfully.',
		'code' => 'REPORT_SUBMITTED',
		'data' => [
			'token' => $useToken,
			'report_date' => $reportDate,
			'inserted' => $inserted,
		],
	]);
	exit();
} catch (Throwable $e) {
	$conn->rollback();
	http_response_code(500);
	echo json_encode([
		'success' => false,
		'message' => 'Server error: ' . $e->getMessage(),
		'code' => 'DB_ERROR',
		'data' => null,
	]);
	exit();
}
