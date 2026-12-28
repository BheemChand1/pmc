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

$stmt = $conn->prepare('SELECT version FROM app_version ORDER BY id DESC LIMIT 1');
if (!$stmt) {
	http_response_code(500);
	echo json_encode([
		'success' => false,
		'message' => 'Unable to prepare version query.',
		'code' => 'DB_QUERY_ERROR',
		'data' => null,
	]);
	exit();
}

if (!$stmt->execute()) {
	http_response_code(500);
	echo json_encode([
		'success' => false,
		'message' => 'Unable to execute version query.',
		'code' => 'DB_EXECUTION_ERROR',
		'data' => null,
	]);
	$stmt->close();
	exit();
}

$result = $stmt->get_result();
$row = $result ? $result->fetch_assoc() : null;
$stmt->close();

if (!$row) {
	http_response_code(404);
	echo json_encode([
		'success' => false,
		'message' => 'App version not found.',
		'code' => 'VERSION_NOT_FOUND',
		'data' => null,
	]);
	exit();
}

http_response_code(200);
echo json_encode([
	'success' => true,
	'message' => 'App version retrieved successfully.',
	'code' => 'VERSION_RETRIEVED',
	'data' => [
		'version' => (string)($row['version'] ?? ''),
	],
]);
exit();
