<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed. Use POST.',
        'code' => 'METHOD_NOT_ALLOWED'
    ]);
    exit();
}

require_once __DIR__ . '/../../config.php';

$response = [
    'success' => false,
    'message' => '',
    'code' => '',
    'data' => null
];

$inputData = json_decode(file_get_contents('php://input'), true);

if (!$inputData) {
    $inputData = $_POST;
}

$username = isset($inputData['login_username']) ? trim((string)$inputData['login_username']) : '';
$password = isset($inputData['password']) ? (string)$inputData['password'] : '';

if ($username === '') {
    http_response_code(400);
    $response['message'] = 'Username is required.';
    $response['code'] = 'MISSING_USERNAME';
    echo json_encode($response);
    exit();
}

if ($password === '') {
    http_response_code(400);
    $response['message'] = 'Password is required.';
    $response['code'] = 'MISSING_PASSWORD';
    echo json_encode($response);
    exit();
}

if (strlen($username) > 100) {
    http_response_code(400);
    $response['message'] = 'Invalid username format.';
    $response['code'] = 'INVALID_USERNAME_FORMAT';
    echo json_encode($response);
    exit();
}

$stmt = $conn->prepare('
    SELECT 
        u.id,
        u.name,
        u.login_username,
        u.password,
        u.user_type,
        u.station_id,
        u.status AS user_status,
        s.station_id,
        s.station_name,
        s.short_name,
        s.status AS station_status
    FROM pmc_user u
    LEFT JOIN pmc_station s ON u.station_id = s.station_id
    WHERE u.login_username = ?
    LIMIT 1
');

if (!$stmt) {
    http_response_code(500);
    $response['message'] = 'Database query error.';
    $response['code'] = 'DB_QUERY_ERROR';
    echo json_encode($response);
    exit();
}

$stmt->bind_param('s', $username);

if (!$stmt->execute()) {
    http_response_code(500);
    $response['message'] = 'Database execution error.';
    $response['code'] = 'DB_EXECUTION_ERROR';
    echo json_encode($response);
    $stmt->close();
    exit();
}

$result = $stmt->get_result();
$user = $result ? $result->fetch_assoc() : null;
$stmt->close();

if (!$user) {
    http_response_code(401);
    $response['message'] = 'Invalid username or password.';
    $response['code'] = 'INVALID_CREDENTIALS';
    echo json_encode($response);
    exit();
}

if (strtolower(trim((string)($user['user_status'] ?? ''))) !== 'active') {
    http_response_code(403);
    $response['message'] = 'User account is inactive. Please contact administrator.';
    $response['code'] = 'USER_INACTIVE';
    echo json_encode($response);
    exit();
}

if (strtolower(trim((string)($user['user_type'] ?? ''))) !== 'auditor') {
    http_response_code(403);
    $response['message'] = 'Only Auditor users can log in through this API.';
    $response['code'] = 'USER_TYPE_NOT_ALLOWED';
    echo json_encode($response);
    exit();
}

$storedPassword = (string)($user['password'] ?? '');
$passwordMatches = false;

if (password_verify($password, $storedPassword)) {
    $passwordMatches = true;
} elseif ($storedPassword === md5($password)) {
    $passwordMatches = true;
} elseif ($storedPassword === $password) {
    $passwordMatches = true;
}

if (!$passwordMatches) {
    http_response_code(401);
    $response['message'] = 'Invalid username or password.';
    $response['code'] = 'INVALID_CREDENTIALS';
    echo json_encode($response);
    exit();
}

$stationId = (int)($user['station_id'] ?? 0);
$stationStatus = strtolower(trim((string)($user['station_status'] ?? '')));

if ($stationId > 0 && $stationStatus !== 'active') {
    http_response_code(403);
    $response['message'] = 'Assigned station is inactive. Please contact administrator.';
    $response['code'] = 'STATION_INACTIVE';
    echo json_encode($response);
    exit();
}

http_response_code(200);
$response['success'] = true;
$response['message'] = 'Login successful.';
$response['code'] = 'LOGIN_SUCCESS';
$response['data'] = [
    'user' => [
        'id' => (int)$user['id'],
        'name' => (string)($user['name'] ?? ''),
        'login_username' => (string)($user['login_username'] ?? ''),
        'user_type' => (string)($user['user_type'] ?? ''),
        'station_id' => (int)($user['station_id'] ?? 0),
        'status' => (string)($user['user_status'] ?? 'Inactive')
    ],
    'station' => $stationId > 0 ? [
        'station_id' => (int)($user['station_id'] ?? 0),
        'station_name' => (string)($user['station_name'] ?? ''),
        'short_name' => (string)($user['short_name'] ?? ''),
        'status' => (string)($user['station_status'] ?? 'Inactive')
    ] : null
];

echo json_encode($response);
exit();
