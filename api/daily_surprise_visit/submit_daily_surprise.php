<?php
date_default_timezone_set('Asia/Kolkata');
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

// Handle preflight request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once __DIR__ . '/../../config.php';

// Enable mysqli exceptions
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {

    // Read raw body
    $rawInput = file_get_contents("php://input");

    if (empty($rawInput)) {
        throw new Exception("Request body is empty");
    }

    // Decode JSON
    $input = json_decode($rawInput, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception("Invalid JSON format");
    }

    // Validate required fields
    $requiredFields = ['station_id', 'user_id', 'auditor_name', 'report_type', 'data'];

    foreach ($requiredFields as $field) {
        if (!isset($input[$field]) || empty($input[$field])) {
            throw new Exception("$field is required");
        }
    }

    $stationId   = (int)$input['station_id'];
    $userId      = (int)$input['user_id'];
    $auditorName = trim($input['auditor_name']);
    $reportType  = trim($input['report_type']);
    $data        = $input['data'];

    // Rating mapping
    $valueMap = [
        'excellent' => 10,
        'very good' => 8,
        'good'      => 6,
        'average'   => 4,
        'poor'      => 2
    ];

    // Generate token
    $tokenId = 'SR-' . date('YmdHis') . rand(100, 999);

    $conn->begin_transaction();

    $stmt = $conn->prepare("
        INSERT INTO pmc_surprise_report
        (
            station_id,
            user_id,
            parameter_id,
            sub_parameter_id,
            value,
            token_id,
            auditor_name,
            created_at,
            updated_at
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
    ");

    $insertedRows = 0;

    foreach ($data as $parameterId => $subParameters) {

        if (!is_array($subParameters)) {
            continue;
        }

        foreach ($subParameters as $subParameterId => $ratingText) {

            $ratingKey = strtolower(trim($ratingText));

            if (!isset($valueMap[$ratingKey])) {
                throw new Exception("Invalid rating value: $ratingText");
            }

            $numericValue = $valueMap[$ratingKey];

            $stmt->bind_param(
                "iiiiiss",
                $stationId,
                $userId,
                $parameterId,
                $subParameterId,
                $numericValue,
                $tokenId,
                $auditorName
            );

            if (!$stmt->execute()) {
                throw new Exception("Failed to insert record");
            }

            $insertedRows++;
        }
    }

    if ($insertedRows === 0) {
        throw new Exception("No records inserted");
    }

    $conn->commit();

    echo json_encode([
        "status" => true,
        "message" => "Report submitted successfully",
        "token_id" => $tokenId,
        "total_records" => $insertedRows
    ]);

} catch (Exception $e) {

    if (isset($conn) && $conn->ping()) {
        $conn->rollback();
    }

    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Submission failed",
        "error" => $e->getMessage()
    ]);
}
?>