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

function getRequestData(): array
{
	$contentType = isset($_SERVER['CONTENT_TYPE']) ? strtolower((string)$_SERVER['CONTENT_TYPE']) : '';
	if (strpos($contentType, 'application/json') !== false) {
		$input = json_decode(file_get_contents('php://input'), true);
		return is_array($input) ? $input : [];
	}

	return $_POST;
}

function saveUploadedPhoto(array $file): string
{
	if (!isset($file['error']) || is_array($file['error'])) {
		throw new Exception('Invalid uploaded file payload.');
	}

	if ((int)$file['error'] !== UPLOAD_ERR_OK) {
		throw new Exception('Unable to upload photo file.');
	}

	$tmpName = (string)($file['tmp_name'] ?? '');
	$originalName = (string)($file['name'] ?? 'photo');
	$extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
	$allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
	if ($extension === '' || !in_array($extension, $allowedExtensions, true)) {
		$extension = 'jpg';
	}

	$targetDir = __DIR__ . '/../../uploads/photo_report';
	if (!is_dir($targetDir) && !mkdir($targetDir, 0777, true) && !is_dir($targetDir)) {
		throw new Exception('Unable to create photo storage directory.');
	}

	$fileName = 'photo_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $extension;
	$targetPath = $targetDir . '/' . $fileName;
	if (!move_uploaded_file($tmpName, $targetPath)) {
		throw new Exception('Unable to save uploaded photo.');
	}

	return 'uploads/photo_report/' . $fileName;
}

function saveBase64Photo(string $b64, ?string $originalName = null): string
{
	$b64 = trim($b64);
	if ($b64 === '') {
		throw new Exception('Empty base64 photo data.');
	}

	// Support data URLs: data:[<mediatype>][;base64],<data>
	if (strpos($b64, 'data:') === 0) {
		$parts = explode(',', $b64, 2);
		if (count($parts) !== 2) {
			throw new Exception('Invalid data URL for photo.');
		}
		$b64 = $parts[1];
	}

	$decoded = base64_decode($b64, true);
	if ($decoded === false) {
		throw new Exception('Invalid base64 photo data.');
	}

	$ext = 'jpg';
	if ($originalName) {
		$guess = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
		if ($guess !== '') {
			$ext = preg_replace('/[^a-z0-9]+/', '', $guess);
		}
	}

	$targetDir = __DIR__ . '/../../uploads/photo_report';
	if (!is_dir($targetDir) && !mkdir($targetDir, 0777, true) && !is_dir($targetDir)) {
		throw new Exception('Unable to create photo storage directory.');
	}

	$fileName = 'photo_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
	$targetPath = $targetDir . '/' . $fileName;
	if (file_put_contents($targetPath, $decoded) === false) {
		throw new Exception('Unable to save decoded photo.');
	}

	return 'uploads/photo_report/' . $fileName;
}

$input = getRequestData();
$stationId = isset($input['station_id']) ? (int)$input['station_id'] : 0;
$remark = isset($input['remark']) ? trim((string)$input['remark']) : '';

$auditorName = isset($input['auditor_name']) ? trim((string)$input['auditor_name']) : (isset($input['auditor']) ? trim((string)$input['auditor']) : null);
if ($auditorName === '') {
	$auditorName = null;
}

$shift = isset($input['shift']) ? trim((string)$input['shift']) : null;
if ($shift === '') {
	$shift = null;
}

$platformNo = isset($input['platform_no']) ? trim((string)$input['platform_no']) : (isset($input['platform']) ? trim((string)$input['platform']) : null);
if ($platformNo === '') {
	$platformNo = null;
}

$beforeAfter = isset($input['before_after']) ? trim((string)$input['before_after']) : 'Before';
if (!in_array($beforeAfter, ['Before', 'After'], true)) {
	$beforeAfter = 'Before';
}

$parentId = isset($input['parent_id']) ? (int)$input['parent_id'] : 0;
if ($parentId <= 0) {
	$parentId = null;
} else {
	$parentStmt = $conn->prepare('SELECT id FROM pmc_photo_report WHERE id = ? LIMIT 1');
	if ($parentStmt) {
		$parentStmt->bind_param('i', $parentId);
		$parentStmt->execute();
		$parentRes = $parentStmt->get_result();
		if (!$parentRes || $parentRes->num_rows === 0) {
			$parentId = null;
		}
		$parentStmt->close();
	}
}


$photoValue = '';
if (isset($_FILES['photo']) && is_array($_FILES['photo']) && (int)($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
	try {
		$photoValue = saveUploadedPhoto($_FILES['photo']);
	} catch (Throwable $e) {
		jsonResponse(400, false, $e->getMessage(), 'PHOTO_UPLOAD_FAILED');
	}
} elseif (isset($input['photo'])) {
	$photoField = $input['photo'];
	if (is_string($photoField) && trim($photoField) !== '') {
		// plain string (could be a URL or already stored path)
		$photoValue = trim($photoField);
	} elseif (is_array($photoField)) {
		// Expecting one of: ['data'] (base64), ['base64'], or ['uri'] as data URL.
		if (!empty($photoField['data']) && is_string($photoField['data'])) {
			try {
				$photoValue = saveBase64Photo((string)$photoField['data'], isset($photoField['name']) ? (string)$photoField['name'] : null);
			} catch (Throwable $e) {
				jsonResponse(400, false, $e->getMessage(), 'PHOTO_UPLOAD_FAILED');
			}
		} elseif (!empty($photoField['base64']) && is_string($photoField['base64'])) {
			try {
				$photoValue = saveBase64Photo((string)$photoField['base64'], isset($photoField['name']) ? (string)$photoField['name'] : null);
			} catch (Throwable $e) {
				jsonResponse(400, false, $e->getMessage(), 'PHOTO_UPLOAD_FAILED');
			}
		} elseif (!empty($photoField['uri']) && is_string($photoField['uri'])) {
			$uri = (string)$photoField['uri'];
			if (strpos($uri, 'data:') === 0) {
				// data URL
				try {
					$photoValue = saveBase64Photo($uri, isset($photoField['name']) ? (string)$photoField['name'] : null);
				} catch (Throwable $e) {
					jsonResponse(400, false, $e->getMessage(), 'PHOTO_UPLOAD_FAILED');
				}
			} elseif (strpos($uri, 'file://') === 0) {
				jsonResponse(400, false, 'file:// URI cannot be uploaded from server. Send multipart/form-data or include base64 in photo.data', 'INVALID_PHOTO_URI');
			} else {
				// treat as a remote URL — try to fetch it
				$opts = ['http' => ['timeout' => 5]];
				$context = stream_context_create($opts);
				$fetched = @file_get_contents($uri, false, $context);
				if ($fetched === false) {
					jsonResponse(400, false, 'Unable to fetch photo from provided URI.', 'PHOTO_FETCH_FAILED');
				}
				// try to guess extension from name or URI
				$originalName = isset($photoField['name']) ? (string)$photoField['name'] : basename(parse_url($uri, PHP_URL_PATH) ?? 'photo.jpg');
				$ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
				if ($ext === '') {
					$ext = 'jpg';
				}
				$targetDir = __DIR__ . '/../../uploads/photo_report';
				if (!is_dir($targetDir) && !mkdir($targetDir, 0777, true) && !is_dir($targetDir)) {
					jsonResponse(500, false, 'Unable to create photo storage directory.', 'STORAGE_ERROR');
				}
				$fileName = 'photo_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . preg_replace('/[^a-z0-9]+/', '', $ext);
				$targetPath = $targetDir . '/' . $fileName;
				if (file_put_contents($targetPath, $fetched) === false) {
					jsonResponse(500, false, 'Unable to save fetched photo.', 'PHOTO_SAVE_FAILED');
				}
				$photoValue = 'uploads/photo_report/' . $fileName;
			}
		} else {
			jsonResponse(400, false, 'Invalid photo payload. Send multipart/form-data or include base64 in photo.data', 'INVALID_PHOTO_PAYLOAD');
		}
	} else {
		jsonResponse(400, false, 'Invalid photo payload format.', 'INVALID_PHOTO_PAYLOAD');
	}
}

if ($stationId <= 0) {
	jsonResponse(400, false, 'station_id is required and must be a positive integer.', 'MISSING_STATION_ID');
}

if ($photoValue === '') {
	jsonResponse(400, false, 'photo is required.', 'MISSING_PHOTO');
}

$stationStmt = $conn->prepare('SELECT station_id, station_name FROM pmc_station WHERE station_id = ? LIMIT 1');
if (!$stationStmt) {
	jsonResponse(500, false, 'Unable to prepare station lookup.', 'DB_QUERY_ERROR');
}

$stationStmt->bind_param('i', $stationId);
if (!$stationStmt->execute()) {
	$stationStmt->close();
	jsonResponse(500, false, 'Unable to execute station lookup.', 'DB_EXECUTION_ERROR');
}

$stationResult = $stationStmt->get_result();
$station = $stationResult ? $stationResult->fetch_assoc() : null;
$stationStmt->close();

if (!$station) {
	jsonResponse(404, false, 'Station not found.', 'STATION_NOT_FOUND');
}

$insertStmt = $conn->prepare('INSERT INTO pmc_photo_report (station_id, auditor_name, shift, platform_no, before_after, parent_id, photo, remark, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
if (!$insertStmt) {
	jsonResponse(500, false, 'Unable to prepare photo insert statement.', 'DB_QUERY_ERROR');
}

$insertStmt->bind_param('issssiss', $stationId, $auditorName, $shift, $platformNo, $beforeAfter, $parentId, $photoValue, $remark);
if (!$insertStmt->execute()) {
	$errorMessage = $insertStmt->error;
	$insertStmt->close();
	jsonResponse(500, false, 'Failed to save photo report: ' . $errorMessage, 'DB_EXECUTION_ERROR');
}


$insertId = $conn->insert_id;
$insertStmt->close();

jsonResponse(200, true, 'Photo report submitted successfully.', 'REPORT_SUBMITTED', [
	'id' => $insertId,
	'station_id' => $stationId,
	'auditor_name' => $auditorName,
	'shift' => $shift,
	'platform_no' => $platformNo,
	'before_after' => $beforeAfter,
	'parent_id' => $parentId,
	'photo' => $photoValue,
	'remark' => $remark,
]);
