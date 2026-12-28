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

function respond(int $statusCode, bool $success, string $message, string $code, $data = null): void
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

function parseRequestBody(): array
{
	$contentType = isset($_SERVER['CONTENT_TYPE']) ? strtolower((string)$_SERVER['CONTENT_TYPE']) : '';
	if (strpos($contentType, 'application/json') !== false) {
		$body = json_decode(file_get_contents('php://input'), true);
		return is_array($body) ? $body : [];
	}

	return $_POST;
}

$input = parseRequestBody();
$stationId = isset($input['station_id']) ? (int)$input['station_id'] : 0;

if ($stationId <= 0) {
	respond(400, false, 'station_id is required and must be a positive integer.', 'MISSING_STATION_ID');
}

$stmt = $conn->prepare('SELECT station_id, station_name, status, valid_from, valid_till FROM pmc_station WHERE station_id = ? LIMIT 1');
if (!$stmt) {
	respond(500, false, 'Unable to prepare station lookup.', 'DB_QUERY_ERROR');
}

$stmt->bind_param('i', $stationId);
if (!$stmt->execute()) {
	$stmt->close();
	respond(500, false, 'Unable to execute station lookup.', 'DB_EXECUTION_ERROR');
}

$result = $stmt->get_result();
$station = $result ? $result->fetch_assoc() : null;
$stmt->close();

if (!$station) {
	respond(404, false, 'Station not found.', 'STATION_NOT_FOUND');
}

$today = new DateTimeImmutable('today');
$statusText = strtolower(trim((string)($station['status'] ?? '')));
$validFromRaw = trim((string)($station['valid_from'] ?? ''));
$validTillRaw = trim((string)($station['valid_till'] ?? ''));

$validFrom = null;
$validTill = null;

if ($validFromRaw !== '' && $validFromRaw !== '0000-00-00') {
	$validFrom = DateTimeImmutable::createFromFormat('Y-m-d', $validFromRaw) ?: null;
}

if ($validTillRaw !== '' && $validTillRaw !== '0000-00-00') {
	$validTill = DateTimeImmutable::createFromFormat('Y-m-d', $validTillRaw) ?: null;
}

$subscriptionStatus = 2;
$daysLeft = null;

if ($statusText === 'active' && $validFrom instanceof DateTimeImmutable && $validTill instanceof DateTimeImmutable) {
	if ($today < $validFrom) {
		$subscriptionStatus = 2;
	} elseif ($today > $validTill) {
		$subscriptionStatus = 2;
		$daysLeft = 0;
	} else {
		$daysLeft = (int)$today->diff($validTill)->format('%r%a');
		if ($daysLeft <= 0) {
			$subscriptionStatus = 2;
			$daysLeft = 0;
		} elseif ($daysLeft <= 15) {
			$subscriptionStatus = 1;
		} else {
			$subscriptionStatus = 0;
		}
	}
} elseif ($statusText === 'active' && $validTill instanceof DateTimeImmutable) {
	$daysLeft = (int)$today->diff($validTill)->format('%r%a');
	if ($daysLeft <= 0) {
		$subscriptionStatus = 2;
		$daysLeft = 0;
	} elseif ($daysLeft <= 15) {
		$subscriptionStatus = 1;
	} else {
		$subscriptionStatus = 0;
	}
} else {
	$subscriptionStatus = 2;
	if ($validTill instanceof DateTimeImmutable) {
		$daysLeft = (int)$today->diff($validTill)->format('%r%a');
		if ($daysLeft < 0) {
			$daysLeft = 0;
		}
	}
}

respond(200, true, 'Subscription status retrieved successfully.', 'SUBSCRIPTION_STATUS_RETRIEVED', [
	'station' => [
		'station_id' => (int)$station['station_id'],
		'station_name' => (string)($station['station_name'] ?? ''),
	],
	'subscription_status' => $subscriptionStatus,
	'days_left' => $daysLeft,
	'valid_from' => $validFrom instanceof DateTimeImmutable ? $validFrom->format('Y-m-d') : null,
	'valid_till' => $validTill instanceof DateTimeImmutable ? $validTill->format('Y-m-d') : null,
	'status' => $statusText,
]);
