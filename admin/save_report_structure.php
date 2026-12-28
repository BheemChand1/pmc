<?php
session_start();

if (empty($_SESSION['admin_logged_in']) || strtolower($_SESSION['admin_user_type'] ?? '') !== 'admin') {
    header("Location: login.php");
    exit();
}

include 'include/config.php';

function column_exists(mysqli $conn, string $table, string $column): bool {
    $table = $conn->real_escape_string($table);
    $column = $conn->real_escape_string($column);
    $sql = "SHOW COLUMNS FROM `{$table}` LIKE '{$column}'";
    $result = $conn->query($sql);
    return $result && $result->num_rows > 0;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: create_report_structure.php?error=Invalid request method');
    exit();
}

$stationId = (int)($_POST['station_id'] ?? 0);
$reportTypeMode = $_POST['report_type_mode'] ?? 'new';
$parameterMode = $_POST['parameter_mode'] ?? 'new';

if ($stationId <= 0) {
    header('Location: create_report_structure.php?error=Station is required');
    exit();
}

$stationCheck = $conn->query("SELECT station_id FROM pmc_station WHERE station_id = {$stationId} LIMIT 1");
if (!$stationCheck || $stationCheck->num_rows === 0) {
    header('Location: create_report_structure.php?error=Invalid station selected');
    exit();
}

$reportTypeLabelColumn = null;
if (column_exists($conn, 'pmc_report_type', 'report_type')) {
    $reportTypeLabelColumn = 'report_type';
} elseif (column_exists($conn, 'pmc_report_type', 'name')) {
    $reportTypeLabelColumn = 'name';
}

if ($reportTypeLabelColumn === null) {
    header('Location: create_report_structure.php?error=pmc_report_type requires report_type or name column');
    exit();
}

$reportTypeHasStation = column_exists($conn, 'pmc_report_type', 'station_id');
$reportTypeHasType = column_exists($conn, 'pmc_report_type', 'type');

$reportTypeId = 0;
$parameterId = 0;
$subParametersInserted = 0;

$conn->begin_transaction();

try {
    if ($reportTypeMode === 'existing') {
        $reportTypeId = (int)($_POST['existing_report_type_id'] ?? 0);
        if ($reportTypeId <= 0) {
            throw new Exception('Please select an existing report type');
        }

        $reportTypeCheck = $conn->query("SELECT id FROM pmc_report_type WHERE id = {$reportTypeId} LIMIT 1");
        if (!$reportTypeCheck || $reportTypeCheck->num_rows === 0) {
            throw new Exception('Selected report type does not exist');
        }
    } else {
        $newReportType = $conn->real_escape_string(trim($_POST['new_report_type'] ?? ''));
        if ($newReportType === '') {
            throw new Exception('Report type name is required');
        }

        $lookupSql = "SELECT id FROM pmc_report_type WHERE {$reportTypeLabelColumn} = '{$newReportType}'";
        if ($reportTypeHasStation) {
            $lookupSql .= " AND station_id = {$stationId}";
        }
        $lookupSql .= ' LIMIT 1';

        $existingReportType = $conn->query($lookupSql);
        if ($existingReportType && $existingReportType->num_rows > 0) {
            $reportTypeRow = $existingReportType->fetch_assoc();
            $reportTypeId = (int)$reportTypeRow['id'];
        } else {
            $columns = [$reportTypeLabelColumn];
            $values = ["'{$newReportType}'"];

            if ($reportTypeHasType) {
                $columns[] = 'type';
                $values[] = "'General'";
            }
            if ($reportTypeHasStation) {
                $columns[] = 'station_id';
                $values[] = (string)$stationId;
            }

            $insertReportTypeSql = 'INSERT INTO pmc_report_type (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $values) . ')';
            if (!$conn->query($insertReportTypeSql)) {
                throw new Exception('Failed to create report type: ' . $conn->error);
            }
            $reportTypeId = (int)$conn->insert_id;
        }
    }

    if ($parameterMode === 'existing') {
        $parameterId = (int)($_POST['existing_parameter_id'] ?? 0);
        if ($parameterId <= 0) {
            throw new Exception('Please select an existing parameter');
        }

        $parameterCheck = $conn->query("SELECT id FROM pmc_parameters WHERE id = {$parameterId} LIMIT 1");
        if (!$parameterCheck || $parameterCheck->num_rows === 0) {
            throw new Exception('Selected parameter does not exist');
        }
    } else {
        $newParameterName = $conn->real_escape_string(trim($_POST['new_parameter_name'] ?? ''));
        $newParameterChoice = $conn->real_escape_string(trim($_POST['new_parameter_choice'] ?? ''));

        if ($newParameterName === '' || $newParameterChoice === '') {
            throw new Exception('Parameter name and parameter choice are required');
        }

        $existingParameterSql = "SELECT id FROM pmc_parameters WHERE parameter_name = '{$newParameterName}' AND parameter_choice = '{$newParameterChoice}' AND report_type_id = {$reportTypeId} AND station_id = {$stationId} LIMIT 1";
        $existingParameter = $conn->query($existingParameterSql);

        if ($existingParameter && $existingParameter->num_rows > 0) {
            $parameterRow = $existingParameter->fetch_assoc();
            $parameterId = (int)$parameterRow['id'];
        } else {
            $insertParameterSql = "INSERT INTO pmc_parameters (parameter_name, parameter_choice, report_type_id, station_id) VALUES ('{$newParameterName}', '{$newParameterChoice}', {$reportTypeId}, {$stationId})";
            if (!$conn->query($insertParameterSql)) {
                throw new Exception('Failed to create parameter: ' . $conn->error);
            }
            $parameterId = (int)$conn->insert_id;
        }
    }

    $subNames = $_POST['sub_name'] ?? [];
    $subChoice1 = $_POST['sub_choice_1'] ?? [];
    $subChoice2 = $_POST['sub_choice_2'] ?? [];

    if (!is_array($subNames) || count($subNames) === 0) {
        throw new Exception('At least one sub-parameter is required');
    }

    for ($i = 0; $i < count($subNames); $i++) {
        $name = trim((string)($subNames[$i] ?? ''));
        $choice1 = trim((string)($subChoice1[$i] ?? ''));
        $choice2 = trim((string)($subChoice2[$i] ?? ''));

        if ($name === '' && $choice1 === '' && $choice2 === '') {
            continue;
        }

        if ($name === '') {
            throw new Exception('Sub-parameter name is required for each row');
        }

        $nameEscaped = $conn->real_escape_string($name);
        $choice1Escaped = $conn->real_escape_string($choice1);
        $choice2Escaped = $conn->real_escape_string($choice2);

        $choice1Sql = $choice1Escaped === '' ? 'NULL' : "'{$choice1Escaped}'";
        $choice2Sql = $choice2Escaped === '' ? 'NULL' : "'{$choice2Escaped}'";

        $insertSubSql = "INSERT INTO pmc_sub_parameters (name, choice_1, choice_2, parameter_id, station_id) VALUES ('{$nameEscaped}', {$choice1Sql}, {$choice2Sql}, {$parameterId}, {$stationId})";
        if (!$conn->query($insertSubSql)) {
            throw new Exception('Failed to create sub-parameter: ' . $conn->error);
        }

        $subParametersInserted++;
    }

    if ($subParametersInserted === 0) {
        throw new Exception('Please provide at least one valid sub-parameter');
    }

    $conn->commit();
    header('Location: create_report_structure.php?success=' . urlencode("Setup saved: 1 report type, 1 parameter, {$subParametersInserted} sub-parameter(s)."));
    exit();
} catch (Exception $e) {
    $conn->rollback();
    header('Location: create_report_structure.php?error=' . urlencode($e->getMessage()));
    exit();
}
