<?php
date_default_timezone_set('Asia/Kolkata');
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
    echo json_encode(['success' => false, 'message' => 'Method not allowed. Use POST.', 'code' => 'METHOD_NOT_ALLOWED']);
    exit();
}

require_once __DIR__ . '/../../config.php';

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid JSON payload', 'code' => 'INVALID_JSON']);
    exit();
}

$station_id = isset($input['station_id']) ? (int)$input['station_id'] : 0;
$user_id = isset($input['user_id']) ? (int)$input['user_id'] : 0;
$auditor_name = isset($input['auditor_name']) ? trim((string)$input['auditor_name']) : '';
$shift_id = isset($input['shift_id']) ? (int)$input['shift_id'] : 0;
$data = isset($input['data']) && is_array($input['data']) ? $input['data'] : [];

if ($station_id <= 0 || $user_id <= 0 || $shift_id <= 0 || empty($data)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'station_id, user_id, shift_id and data are required', 'code' => 'MISSING_FIELDS']);
    exit();
}

// calculate report_date with 6am cutoff: data from 6am today to 5:59am tomorrow goes to today
$hour = (int)date('H');
if ($hour < 6) {
    $report_date = date('Y-m-d', strtotime('-1 day'));
} else {
    $report_date = date('Y-m-d');
}

// Start transaction
$conn->begin_transaction();
try {
    // count configured shifts for station
    $scStmt = $conn->prepare('SELECT COUNT(*) AS cnt FROM pmc_cleanliness_shift WHERE station_id = ?');
    if (!$scStmt) throw new Exception('Unable to prepare shift count: ' . $conn->error);
    $scStmt->bind_param('i', $station_id);
    $scStmt->execute();
    $scRes = $scStmt->get_result();
    $shiftCountRow = $scRes ? $scRes->fetch_assoc() : null;
    $totalShifts = $shiftCountRow ? (int)$shiftCountRow['cnt'] : 0;
    $scStmt->close();

    // find latest token for this station & date
    $lastTokenStmt = $conn->prepare('SELECT token_id FROM pmc_cleanliness_report WHERE station_id = ? AND report_date = ? ORDER BY id DESC LIMIT 1');
    if (!$lastTokenStmt) throw new Exception('Unable to prepare last token stmt: ' . $conn->error);
    $lastTokenStmt->bind_param('is', $station_id, $report_date);
    $lastTokenStmt->execute();
    $lastTokenRes = $lastTokenStmt->get_result();
    $lastTokenRow = $lastTokenRes ? $lastTokenRes->fetch_assoc() : null;
    $lastTokenStmt->close();

    $useToken = null;
    $distinctShifts = 0;
    if ($lastTokenRow && isset($lastTokenRow['token_id']) && $lastTokenRow['token_id'] !== '') {
        $candidate = (string)$lastTokenRow['token_id'];

        // count distinct shifts already submitted under this token
        $countShiftStmt = $conn->prepare('SELECT COUNT(DISTINCT shift_id) AS c FROM pmc_cleanliness_report WHERE station_id = ? AND report_date = ? AND token_id = ?');
        if (!$countShiftStmt) throw new Exception('Unable to prepare count shift stmt: ' . $conn->error);
        $countShiftStmt->bind_param('iss', $station_id, $report_date, $candidate);
        $countShiftStmt->execute();
        $countShiftRes = $countShiftStmt->get_result();
        $countRow = $countShiftRes ? $countShiftRes->fetch_assoc() : null;
        $countShiftStmt->close();

        $distinctShifts = $countRow ? (int)$countRow['c'] : 0;

        if ($distinctShifts < $totalShifts) {
            // reuse existing token for the current round
            $useToken = $candidate;
        }
    }

    if ($useToken === null) {
        // create new token for a new round or when a filled shift is re-submitted after other shifts exist
        $tokCountStmt = $conn->prepare('SELECT COUNT(DISTINCT token_id) AS c FROM pmc_cleanliness_report WHERE station_id = ? AND report_date = ?');
        if (!$tokCountStmt) throw new Exception('Unable to prepare token count stmt: ' . $conn->error);
        $tokCountStmt->bind_param('is', $station_id, $report_date);
        $tokCountStmt->execute();
        $tokCountRes = $tokCountStmt->get_result();
        $tokCountRow = $tokCountRes ? $tokCountRes->fetch_assoc() : null;
        $tokCountStmt->close();

        $nextIndex = ($tokCountRow ? (int)$tokCountRow['c'] : 0) + 1;
        $useToken = sprintf('CLN-%s-%03d', date('Ymd'), $nextIndex);
    }

    // prepare delete and insert statements
    // Re-submitting the same slot within the same round should replace that row,
    // but a new round on the same date must keep the previous token's rows.
    $delStmt = $conn->prepare('DELETE FROM pmc_cleanliness_report WHERE station_id = ? AND report_date = ? AND shift_id = ? AND parameter_id = ? AND token_id = ?');
    if (!$delStmt) throw new Exception('Unable to prepare delete stmt: ' . $conn->error);
    $insStmt = $conn->prepare('INSERT INTO pmc_cleanliness_report (shift_id, station_id, user_id, auditor_name, remark, token_id, report_date, parameter_id, value, work_done_qty, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
    if (!$insStmt) throw new Exception('Unable to prepare insert stmt: ' . $conn->error);
    $inserted = 0;
    foreach ($data as $paramIdStr => $paramObj) {
        $paramId = (int)$paramIdStr;
        $value = isset($paramObj['value']) ? (int)$paramObj['value'] : 0;
        $work_done = null;
        if (isset($paramObj['work_done'])) {
            $wd = trim((string)$paramObj['work_done']);
            $work_done = $wd === '' ? null : (float)$wd;
        }
        $remark = isset($paramObj['remark']) ? trim((string)$paramObj['remark']) : null;

        // remove any existing entry for the same station/date/shift/parameter in this token only
        $delStmt->bind_param('isiss', $station_id, $report_date, $shift_id, $paramId, $useToken);
        if (!$delStmt->execute()) throw new Exception('Failed to delete existing row: ' . $delStmt->error);

        // bind with correct types: shift_id(i), station_id(i), user_id(i), auditor_name(s), remark(s), token_id(s), report_date(s), parameter_id(i), value(i), work_done(s)
        // bind work_done as string to avoid binary-float precision issues; DB will convert string to decimal
        $work_done_str = $work_done === null ? null : (string)$work_done;
        $insStmt->bind_param('iiissssiis', $shift_id, $station_id, $user_id, $auditor_name, $remark, $useToken, $report_date, $paramId, $value, $work_done_str);
        if (!$insStmt->execute()) throw new Exception('Failed to insert report row: ' . $insStmt->error);
        $inserted++;
    }

    $delStmt->close();
    $insStmt->close();

    $conn->commit();

    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => 'Report submitted successfully.',
        'code' => 'REPORT_SUBMITTED',
        'data' => ['token' => $useToken, 'inserted' => $inserted]
    ]);
    exit();

} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage(), 'code' => 'DB_ERROR']);
    exit();
}
