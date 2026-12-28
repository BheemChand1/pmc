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
    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed. Use POST.',
        'code' => 'METHOD_NOT_ALLOWED',
    ]);
    exit();
}

require_once __DIR__ . '/../../config.php';

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid JSON payload.',
        'code' => 'INVALID_JSON',
    ]);
    exit();
}

$station_id = isset($input['station_id']) ? (int)$input['station_id'] : 0;
$user_id = isset($input['user_id']) ? (int)$input['user_id'] : 0;
$auditor_name = isset($input['auditor_name']) ? trim((string)$input['auditor_name']) : '';
$shift_id = isset($input['shift_id']) ? (int)$input['shift_id'] : 0;
$data = isset($input['data']) && is_array($input['data']) ? $input['data'] : [];

if ($station_id <= 0 || $user_id <= 0 || $shift_id <= 0 || empty($data)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'station_id, user_id, shift_id and data are required.',
        'code' => 'MISSING_FIELDS',
    ]);
    exit();
}

// 6 AM cutoff rule: 00:00-05:59 counts as previous day, otherwise current day.
$hour = (int)date('H');
$report_date = $hour < 6 ? date('Y-m-d', strtotime('-1 day')) : date('Y-m-d');

$conn->begin_transaction();

try {
    // Validate shift belongs to station.
    $shiftValidateStmt = $conn->prepare('SELECT id FROM pmc_machine_shift WHERE id = ? AND station_id = ? LIMIT 1');
    if (!$shiftValidateStmt) {
        throw new Exception('Unable to prepare shift validation: ' . $conn->error);
    }
    $shiftValidateStmt->bind_param('ii', $shift_id, $station_id);
    $shiftValidateStmt->execute();
    $shiftValidateRes = $shiftValidateStmt->get_result();
    $shiftValidateRow = $shiftValidateRes ? $shiftValidateRes->fetch_assoc() : null;
    $shiftValidateStmt->close();

    if (!$shiftValidateRow) {
        throw new Exception('Invalid shift for station.');
    }

    // Count configured shifts for this station.
    $scStmt = $conn->prepare('SELECT COUNT(*) AS cnt FROM pmc_machine_shift WHERE station_id = ?');
    if (!$scStmt) {
        throw new Exception('Unable to prepare shift count: ' . $conn->error);
    }
    $scStmt->bind_param('i', $station_id);
    $scStmt->execute();
    $scRes = $scStmt->get_result();
    $shiftCountRow = $scRes ? $scRes->fetch_assoc() : null;
    $totalShifts = $shiftCountRow ? (int)$shiftCountRow['cnt'] : 0;
    $scStmt->close();

    if ($totalShifts <= 0) {
        throw new Exception('No machine shifts configured for this station.');
    }

    // Find latest token for this station and report date.
    $lastTokenStmt = $conn->prepare('SELECT token_id FROM pmc_machine_report_daily WHERE station_id = ? AND report_date = ? ORDER BY id DESC LIMIT 1');
    if (!$lastTokenStmt) {
        throw new Exception('Unable to prepare last token stmt: ' . $conn->error);
    }
    $lastTokenStmt->bind_param('is', $station_id, $report_date);
    $lastTokenStmt->execute();
    $lastTokenRes = $lastTokenStmt->get_result();
    $lastTokenRow = $lastTokenRes ? $lastTokenRes->fetch_assoc() : null;
    $lastTokenStmt->close();

    $useToken = null;
    if ($lastTokenRow && isset($lastTokenRow['token_id']) && $lastTokenRow['token_id'] !== '') {
        $candidate = (string)$lastTokenRow['token_id'];

        $countShiftStmt = $conn->prepare('SELECT COUNT(DISTINCT shift_id) AS c FROM pmc_machine_report_daily WHERE station_id = ? AND report_date = ? AND token_id = ?');
        if (!$countShiftStmt) {
            throw new Exception('Unable to prepare shift count by token: ' . $conn->error);
        }
        $countShiftStmt->bind_param('iss', $station_id, $report_date, $candidate);
        $countShiftStmt->execute();
        $countShiftRes = $countShiftStmt->get_result();
        $countRow = $countShiftRes ? $countShiftRes->fetch_assoc() : null;
        $countShiftStmt->close();

        $distinctShifts = $countRow ? (int)$countRow['c'] : 0;
        if ($distinctShifts < $totalShifts) {
            $useToken = $candidate;
        }
    }

    if ($useToken === null) {
        $tokCountStmt = $conn->prepare('SELECT COUNT(DISTINCT token_id) AS c FROM pmc_machine_report_daily WHERE station_id = ? AND report_date = ?');
        if (!$tokCountStmt) {
            throw new Exception('Unable to prepare token count stmt: ' . $conn->error);
        }
        $tokCountStmt->bind_param('is', $station_id, $report_date);
        $tokCountStmt->execute();
        $tokCountRes = $tokCountStmt->get_result();
        $tokCountRow = $tokCountRes ? $tokCountRes->fetch_assoc() : null;
        $tokCountStmt->close();

        $nextIndex = ($tokCountRow ? (int)$tokCountRow['c'] : 0) + 1;
        $useToken = sprintf('MACH-%s-%03d', date('Ymd'), $nextIndex);
    }

    $delStmt = $conn->prepare('DELETE FROM pmc_machine_report_daily WHERE station_id = ? AND report_date = ? AND shift_id = ? AND machine_id = ? AND token_id = ?');
    if (!$delStmt) {
        throw new Exception('Unable to prepare delete stmt: ' . $conn->error);
    }

    $insStmt = $conn->prepare('INSERT INTO pmc_machine_report_daily (station_id, report_date, machine_id, shift_id, token_id, used_status, remarks, auditor_name, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
    if (!$insStmt) {
        throw new Exception('Unable to prepare insert stmt: ' . $conn->error);
    }

    $inserted = 0;

    foreach ($data as $machineIdStr => $machineObj) {
        $machineId = (int)$machineIdStr;
        if ($machineId <= 0 || !is_array($machineObj)) {
            continue;
        }

        // Validate machine belongs to station.
        $machineValidateStmt = $conn->prepare('SELECT id FROM pmc_machine_parameters WHERE id = ? AND station_id = ? LIMIT 1');
        if (!$machineValidateStmt) {
            throw new Exception('Unable to prepare machine validation: ' . $conn->error);
        }
        $machineValidateStmt->bind_param('ii', $machineId, $station_id);
        $machineValidateStmt->execute();
        $machineValidateRes = $machineValidateStmt->get_result();
        $machineValidateRow = $machineValidateRes ? $machineValidateRes->fetch_assoc() : null;
        $machineValidateStmt->close();

        if (!$machineValidateRow) {
            continue;
        }

        $valueRaw = isset($machineObj['value']) ? trim((string)$machineObj['value']) : '';
        if ($valueRaw === '') {
            continue;
        }

        // Normalize to Y or N.
        $usedStatus = strtoupper($valueRaw) === 'Y' ? 'Y' : 'N';
        $remarks = isset($machineObj['remark']) ? trim((string)$machineObj['remark']) : null;
        if ($remarks === '') {
            $remarks = null;
        }

        $delStmt->bind_param('isiis', $station_id, $report_date, $shift_id, $machineId, $useToken);
        if (!$delStmt->execute()) {
            throw new Exception('Failed to delete existing row: ' . $delStmt->error);
        }

        $insStmt->bind_param('isiissss', $station_id, $report_date, $machineId, $shift_id, $useToken, $usedStatus, $remarks, $auditor_name);
        if (!$insStmt->execute()) {
            throw new Exception('Failed to insert report row: ' . $insStmt->error);
        }

        $inserted++;
    }

    $delStmt->close();
    $insStmt->close();

    if ($inserted <= 0) {
        throw new Exception('No valid machine entries found in payload.');
    }

    $conn->commit();

    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => 'Machine report submitted successfully.',
        'code' => 'MACHINE_REPORT_SUBMITTED',
        'data' => [
            'token' => $useToken,
            'report_date' => $report_date,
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
    ]);
    exit();
}
