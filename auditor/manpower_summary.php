<?php
session_save_path('/tmp');
session_start();

if (!isset($_SESSION['userId']) || empty($_SESSION['userId'])) {
    header('Location: ../login.php');
    exit();
}

require_once __DIR__ . '/../config.php';

$stationId = isset($_SESSION['stationId']) ? (int)$_SESSION['stationId'] : 0;
$currentMonth = (int)date('n');
$currentYear = (int)date('Y');

$selectedMonth = isset($_GET['month']) ? (int)$_GET['month'] : $currentMonth;
$selectedYear = isset($_GET['year']) ? (int)$_GET['year'] : $currentYear;

if ($selectedMonth < 1 || $selectedMonth > 12) {
    $selectedMonth = $currentMonth;
}
if ($selectedYear < 2000 || $selectedYear > 2100) {
    $selectedYear = $currentYear;
}

$monthNames = [
    1 => 'January',
    2 => 'February',
    3 => 'March',
    4 => 'April',
    5 => 'May',
    6 => 'June',
    7 => 'July',
    8 => 'August',
    9 => 'September',
    10 => 'October',
    11 => 'November',
    12 => 'December',
];

$stationName = 'N/A';
$zoneName = 'SOUTH CENTRAL RAILWAY';
$divisionName = 'N/A';
$contractorName = 'N/A';

if ($stationId > 0) {
    $stationStmt = $conn->prepare('SELECT st.station_name, dv.division_name, z.zone_name FROM pmc_station st LEFT JOIN pmc_division dv ON st.division_id = dv.division_id LEFT JOIN pmc_zone z ON dv.zone_id = z.zone_id WHERE st.station_id = ? LIMIT 1');
    if ($stationStmt) {
        $stationStmt->bind_param('i', $stationId);
        $stationStmt->execute();
        $stationRes = $stationStmt->get_result();
        $stationRow = $stationRes ? $stationRes->fetch_assoc() : null;
        $stationStmt->close();

        if ($stationRow) {
            $stationName = trim((string)($stationRow['station_name'] ?? '')) !== '' ? (string)$stationRow['station_name'] : 'N/A';
            $divisionName = trim((string)($stationRow['division_name'] ?? '')) !== '' ? (string)$stationRow['division_name'] : 'N/A';
            $zoneName = trim((string)($stationRow['zone_name'] ?? '')) !== '' ? (string)$stationRow['zone_name'] : $zoneName;
        }
    }

    $contractorStmt = $conn->prepare('SELECT contract FROM pmc_user WHERE id = ? LIMIT 1');
    if ($contractorStmt && isset($_SESSION['userId'])) {
        $userId = (int)$_SESSION['userId'];
        $contractorStmt->bind_param('i', $userId);
        $contractorStmt->execute();
        $contractorRes = $contractorStmt->get_result();
        $contractorRow = $contractorRes ? $contractorRes->fetch_assoc() : null;
        $contractorStmt->close();

        if ($contractorRow && trim((string)($contractorRow['contract'] ?? '')) !== '') {
            $contractorName = (string)$contractorRow['contract'];
        }
    }
}

$yearOptions = [];
if ($stationId > 0) {
    $yearStmt = $conn->prepare('SELECT DISTINCT YEAR(target_date) AS target_year FROM pmc_manpower_target WHERE station_id = ? ORDER BY target_year ASC');
    if ($yearStmt) {
        $yearStmt->bind_param('i', $stationId);
        $yearStmt->execute();
        $yearRes = $yearStmt->get_result();
        while ($yearRes && ($yearRow = $yearRes->fetch_assoc())) {
            $yearVal = isset($yearRow['target_year']) ? (int)$yearRow['target_year'] : 0;
            if ($yearVal > 0) {
                $yearOptions[] = $yearVal;
            }
        }
        $yearStmt->close();
    }
}

if (empty($yearOptions)) {
    for ($year = $currentYear - 1; $year <= $currentYear + 1; $year++) {
        $yearOptions[] = $year;
    }
}
if (!in_array($selectedYear, $yearOptions, true)) {
    $yearOptions[] = $selectedYear;
}
sort($yearOptions);

$monthStart = sprintf('%04d-%02d-01', $selectedYear, $selectedMonth);
$daysInMonth = (int)date('t', strtotime($monthStart));
$monthEnd = sprintf('%04d-%02d-%02d', $selectedYear, $selectedMonth, $daysInMonth);

$roleTemplates = [
    ['shift' => 'General (Round the clock)', 'description' => 'Project Manager', 'default_norms' => 1],
    ['shift' => 'General (Round the clock)', 'description' => 'Driver', 'default_norms' => 1],
    ['shift' => 'General (Round the clock)', 'description' => 'Pest Control', 'default_norms' => 1],
    ['shift' => 'Shift 1', 'description' => 'Supervisor', 'default_norms' => 2],
    ['shift' => 'Shift 1', 'description' => 'Housekeeper', 'default_norms' => 45],
    ['shift' => 'Shift 2', 'description' => 'Supervisor', 'default_norms' => 2],
    ['shift' => 'Shift 2', 'description' => 'Housekeeper', 'default_norms' => 28],
    ['shift' => 'Shift 3', 'description' => 'Supervisor', 'default_norms' => 1],
    ['shift' => 'Shift 3', 'description' => 'Housekeeper', 'default_norms' => 10],
];

$penaltyHistoryByTypeId = [];
$penaltyHistoryByTypeName = [];
if ($stationId > 0) {
    $penaltyStmt = $conn->prepare('SELECT manpower_type_id, manpower_type, absent_penalty, dress_code_penalty, gears_penalty, effective_from FROM pmc_manpower_penalty WHERE station_id = ? AND effective_from <= ? ORDER BY manpower_type_id ASC, manpower_type ASC, effective_from ASC, id ASC');
    if ($penaltyStmt) {
        $penaltyStmt->bind_param('is', $stationId, $monthEnd);
        $penaltyStmt->execute();
        $penaltyRes = $penaltyStmt->get_result();
        while ($penaltyRes && ($penaltyRow = $penaltyRes->fetch_assoc())) {
            $typeId = (int)($penaltyRow['manpower_type_id'] ?? 0);
            $typeName = trim((string)($penaltyRow['manpower_type'] ?? ''));
            $effectiveFrom = (string)($penaltyRow['effective_from'] ?? '');
            if ($effectiveFrom === '') {
                continue;
            }

            $entry = [
                'effective_from' => $effectiveFrom,
                'absent_penalty' => (int)round((float)($penaltyRow['absent_penalty'] ?? 0)),
                'dress_code_penalty' => (int)round((float)($penaltyRow['dress_code_penalty'] ?? 0)),
                'gears_penalty' => (int)round((float)($penaltyRow['gears_penalty'] ?? 0)),
            ];

            if ($typeId > 0) {
                if (!isset($penaltyHistoryByTypeId[$typeId])) {
                    $penaltyHistoryByTypeId[$typeId] = [];
                }
                $penaltyHistoryByTypeId[$typeId][] = $entry;
            }

            if ($typeName !== '') {
                if (!isset($penaltyHistoryByTypeName[$typeName])) {
                    $penaltyHistoryByTypeName[$typeName] = [];
                }
                $penaltyHistoryByTypeName[$typeName][] = $entry;
            }
        }
        $penaltyStmt->close();
    }
}

function resolveAbsentPenaltyRate(array $penaltyHistoryByTypeId, array $penaltyHistoryByTypeName, int $typeId, string $typeName, string $dateIso, int $fallbackRate): int
{
    $selected = $fallbackRate;

    if ($typeId > 0 && isset($penaltyHistoryByTypeId[$typeId]) && is_array($penaltyHistoryByTypeId[$typeId])) {
        foreach ($penaltyHistoryByTypeId[$typeId] as $entry) {
            $effectiveFrom = (string)($entry['effective_from'] ?? '');
            if ($effectiveFrom !== '' && $effectiveFrom <= $dateIso) {
                $selected = isset($entry['absent_penalty']) ? (int)$entry['absent_penalty'] : $selected;
            }
        }
        return $selected;
    }

    if (isset($penaltyHistoryByTypeName[$typeName]) && is_array($penaltyHistoryByTypeName[$typeName])) {
        foreach ($penaltyHistoryByTypeName[$typeName] as $entry) {
            $effectiveFrom = (string)($entry['effective_from'] ?? '');
            if ($effectiveFrom !== '' && $effectiveFrom <= $dateIso) {
                $selected = isset($entry['absent_penalty']) ? (int)$entry['absent_penalty'] : $selected;
            }
        }
    }

    return $selected;
}

function resolvePenaltyRate(array $penaltyHistoryByTypeId, array $penaltyHistoryByTypeName, int $typeId, string $typeName, string $dateIso, string $fieldName, int $fallbackRate): int
{
    $selected = $fallbackRate;

    if ($typeId > 0 && isset($penaltyHistoryByTypeId[$typeId]) && is_array($penaltyHistoryByTypeId[$typeId])) {
        foreach ($penaltyHistoryByTypeId[$typeId] as $entry) {
            $effectiveFrom = (string)($entry['effective_from'] ?? '');
            if ($effectiveFrom !== '' && $effectiveFrom <= $dateIso) {
                $selected = isset($entry[$fieldName]) ? (int)$entry[$fieldName] : $selected;
            }
        }

        return $selected;
    }

    if (isset($penaltyHistoryByTypeName[$typeName]) && is_array($penaltyHistoryByTypeName[$typeName])) {
        foreach ($penaltyHistoryByTypeName[$typeName] as $entry) {
            $effectiveFrom = (string)($entry['effective_from'] ?? '');
            if ($effectiveFrom !== '' && $effectiveFrom <= $dateIso) {
                $selected = isset($entry[$fieldName]) ? (int)$entry[$fieldName] : $selected;
            }
        }
    }

    return $selected;
}

$penaltyHeaderParts = [];
$penaltyHeaderTypes = [
    ['label' => 'Manager', 'type' => 'Project Manager'],
    ['label' => 'Supervisor', 'type' => 'Supervisor'],
    ['label' => 'Pest Control', 'type' => 'Pest Control'],
    ['label' => 'House Keeper', 'type' => 'Housekeeper'],
    ['label' => 'Driver', 'type' => 'Driver'],
];

foreach ($penaltyHeaderTypes as $penaltyTypeMeta) {
    $typeName = (string)$penaltyTypeMeta['type'];
    $label = (string)$penaltyTypeMeta['label'];
    $resolvedRate = resolveAbsentPenaltyRate($penaltyHistoryByTypeId, $penaltyHistoryByTypeName, 0, $typeName, $monthEnd, 0);
    $penaltyHeaderParts[] = $label . ' @ Rs ' . ((int)$resolvedRate > 0 ? (int)$resolvedRate : 0) . '/ Person';
}

$penaltyHeaderText = 'Penalty for the Day : ' . implode(', ', $penaltyHeaderParts);

$targetHistoryByRole = [];
if ($stationId > 0) {
    $targetStmt = $conn->prepare('SELECT t.target_date, s.shift_name, t.manpower_type AS description, t.target_qty AS norms_qty FROM pmc_manpower_target t INNER JOIN pmc_manpower_shift s ON s.id = t.shift_id WHERE t.station_id = ? AND t.target_date <= ? ORDER BY t.target_date ASC, t.id ASC');
    if ($targetStmt) {
        $targetStmt->bind_param('is', $stationId, $monthEnd);
        $targetStmt->execute();
        $targetRes = $targetStmt->get_result();
        while ($targetRes && ($row = $targetRes->fetch_assoc())) {
            $roleKey = trim((string)($row['shift_name'] ?? '')) . '|' . trim((string)($row['description'] ?? ''));
            $normsQty = isset($row['norms_qty']) ? (float)$row['norms_qty'] : 0.0;
            $effectiveFrom = (string)($row['target_date'] ?? '');
            if ($effectiveFrom !== '' && $roleKey !== '|') {
                if (!isset($targetHistoryByRole[$roleKey])) {
                    $targetHistoryByRole[$roleKey] = [];
                }
                $targetHistoryByRole[$roleKey][] = [
                    'effective_from' => $effectiveFrom,
                    'norms_qty' => $normsQty,
                ];
            }
        }
        $targetStmt->close();
    }
}

function resolveTargetNorms(array $targetHistoryByRole, string $roleKey, string $dateIso, int $fallbackNorms): int
{
    if (!isset($targetHistoryByRole[$roleKey]) || !is_array($targetHistoryByRole[$roleKey])) {
        return $fallbackNorms;
    }

    $selected = $fallbackNorms;
    foreach ($targetHistoryByRole[$roleKey] as $entry) {
        $effectiveFrom = (string)($entry['effective_from'] ?? '');
        if ($effectiveFrom !== '' && $effectiveFrom <= $dateIso) {
            $selected = isset($entry['norms_qty']) ? (int)round((float)$entry['norms_qty']) : $selected;
        }
    }

    return $selected;
}

$shiftNameById = [];
$roleInfoByShiftTypeKey = [];
$roleInfoByShiftNameTypeKey = [];
$stationRolesByKey = [];

if ($stationId > 0) {
    $shiftStmt = $conn->prepare('SELECT id, shift_name FROM pmc_manpower_shift WHERE station_id = ?');
    if ($shiftStmt) {
        $shiftStmt->bind_param('i', $stationId);
        $shiftStmt->execute();
        $shiftRes = $shiftStmt->get_result();
        while ($shiftRes && ($shiftRow = $shiftRes->fetch_assoc())) {
            $sid = (int)($shiftRow['id'] ?? 0);
            $shiftName = trim((string)($shiftRow['shift_name'] ?? ''));
            if ($sid > 0 && $shiftName !== '') {
                $shiftNameById[$sid] = $shiftName;
            }
        }
        $shiftStmt->close();
    }

    $roleMapStmt = $conn->prepare('SELECT s.id AS shift_id, s.shift_name, t.id AS manpower_type_id, t.type_name FROM pmc_manpower_shift s INNER JOIN pmc_manpower_shift_type_map m ON m.shift_id = s.id AND m.station_id = s.station_id INNER JOIN pmc_manpower_type t ON t.id = m.manpower_type_id AND t.is_active = 1 WHERE s.station_id = ? ORDER BY s.shift_name ASC, t.type_name ASC');
    if ($roleMapStmt) {
        $roleMapStmt->bind_param('i', $stationId);
        $roleMapStmt->execute();
        $roleMapRes = $roleMapStmt->get_result();
        while ($roleMapRes && ($roleMapRow = $roleMapRes->fetch_assoc())) {
            $sid = (int)($roleMapRow['shift_id'] ?? 0);
            $shiftName = trim((string)($roleMapRow['shift_name'] ?? ''));
            $typeId = (int)($roleMapRow['manpower_type_id'] ?? 0);
            $typeName = trim((string)($roleMapRow['type_name'] ?? ''));
            if ($sid <= 0 || $typeId <= 0 || $shiftName === '' || $typeName === '') {
                continue;
            }

            $roleKey = $shiftName . '|' . $typeName;
            $roleInfo = [
                'shift' => $shiftName,
                'description' => $typeName,
                'manpower_type_id' => $typeId,
                'role_key' => $roleKey,
            ];

            $roleInfoByShiftTypeKey[$sid . '|' . $typeId] = $roleInfo;

            $nameTypeKey = strtolower($shiftName) . '|' . $typeId;
            if (!isset($roleInfoByShiftNameTypeKey[$nameTypeKey])) {
                $roleInfoByShiftNameTypeKey[$nameTypeKey] = $roleInfo;
            }

            if (!isset($stationRolesByKey[$roleKey])) {
                $stationRolesByKey[$roleKey] = [
                    'shift' => $shiftName,
                    'description' => $typeName,
                    'manpower_type_id' => $typeId,
                ];
            }
        }
        $roleMapStmt->close();
    }
}

foreach ($roleTemplates as $roleTemplate) {
    $roleKey = trim((string)$roleTemplate['shift']) . '|' . trim((string)$roleTemplate['description']);
}

$providedParameterId = 0;
$absentParameterId = 0;
$withoutDressParameterId = 0;
$withoutGearParameterId = 0;

if ($stationId > 0) {
    $parameterRows = [];
    $paramRes = $conn->query('SELECT id, parameter_name FROM pmc_manpower_parameters ORDER BY id ASC');
    while ($paramRes && ($paramRow = $paramRes->fetch_assoc())) {
        $parameterRows[] = $paramRow;
    }

    foreach ($parameterRows as $paramRow) {
        $pid = (int)($paramRow['id'] ?? 0);
        $pname = trim((string)($paramRow['parameter_name'] ?? ''));
        if ($pid <= 0 || $pname === '') {
            continue;
        }

        $normalized = strtolower($pname);
        if ($providedParameterId === 0 && strpos($normalized, 'contractor') !== false) {
            $providedParameterId = $pid;
        }
        if ($absentParameterId === 0 && strpos($normalized, 'absent') !== false) {
            $absentParameterId = $pid;
        }
        if ($withoutDressParameterId === 0 && (strpos($normalized, 'dress') !== false || strpos($normalized, 'id card') !== false || strpos($normalized, 'batch') !== false)) {
            $withoutDressParameterId = $pid;
        }
        if ($withoutGearParameterId === 0 && (strpos($normalized, 'protective') !== false || strpos($normalized, 'gear') !== false)) {
            $withoutGearParameterId = $pid;
        }
    }
}

$reportByDateRole = [];
if ($stationId > 0) {
    $reportStmt = $conn->prepare(
        'SELECT r.report_date, r.shift_id, r.manpower_type_id, r.parameter_id, r.quantity
         FROM pmc_manpower_report r
         INNER JOIN (
             SELECT report_date, shift_id, manpower_type_id, parameter_id, MAX(id) AS max_id
             FROM pmc_manpower_report
             WHERE station_id = ? AND report_date BETWEEN ? AND ?
             GROUP BY report_date, shift_id, manpower_type_id, parameter_id
         ) x ON x.max_id = r.id
         WHERE r.station_id = ?
         ORDER BY r.report_date ASC, r.shift_id ASC, r.manpower_type_id ASC, r.parameter_id ASC'
    );
    if ($reportStmt) {
        $reportStmt->bind_param('issi', $stationId, $monthStart, $monthEnd, $stationId);
        $reportStmt->execute();
        $reportRes = $reportStmt->get_result();
        while ($reportRes && ($reportRow = $reportRes->fetch_assoc())) {
            $dateIso = (string)($reportRow['report_date'] ?? '');
            $sid = (int)($reportRow['shift_id'] ?? 0);
            $typeId = (int)($reportRow['manpower_type_id'] ?? 0);
            $parameterId = (int)($reportRow['parameter_id'] ?? 0);
            $qty = max(0, (int)round((float)($reportRow['quantity'] ?? 0)));
            if ($dateIso === '' || $sid <= 0 || $typeId <= 0 || $parameterId <= 0) {
                continue;
            }

            $roleInfo = null;
            $shiftTypeKey = $sid . '|' . $typeId;
            if (isset($roleInfoByShiftTypeKey[$shiftTypeKey])) {
                $roleInfo = $roleInfoByShiftTypeKey[$shiftTypeKey];
            } elseif (isset($shiftNameById[$sid])) {
                $nameTypeKey = strtolower(trim((string)$shiftNameById[$sid])) . '|' . $typeId;
                if (isset($roleInfoByShiftNameTypeKey[$nameTypeKey])) {
                    $roleInfo = $roleInfoByShiftNameTypeKey[$nameTypeKey];
                }
            }

            if (!$roleInfo || !isset($roleInfo['role_key'])) {
                continue;
            }

            $roleKey = (string)$roleInfo['role_key'];
            if (!isset($reportByDateRole[$dateIso])) {
                $reportByDateRole[$dateIso] = [];
            }
            if (!isset($reportByDateRole[$dateIso][$roleKey])) {
                $reportByDateRole[$dateIso][$roleKey] = [
                    'provided' => 0,
                    'absent' => 0,
                    'without_dress' => 0,
                    'without_gear' => 0,
                ];
            }

            if ($providedParameterId > 0 && $parameterId === $providedParameterId) {
                $reportByDateRole[$dateIso][$roleKey]['provided'] = $qty;
            } elseif ($absentParameterId > 0 && $parameterId === $absentParameterId) {
                $reportByDateRole[$dateIso][$roleKey]['absent'] = $qty;
            } elseif ($withoutDressParameterId > 0 && $parameterId === $withoutDressParameterId) {
                $reportByDateRole[$dateIso][$roleKey]['without_dress'] = $qty;
            } elseif ($withoutGearParameterId > 0 && $parameterId === $withoutGearParameterId) {
                $reportByDateRole[$dateIso][$roleKey]['without_gear'] = $qty;
            }
        }
        $reportStmt->close();
    }
}

$rows = [];
$totalMonthPenalty = 0;
$totalMonthNorms = 0;
$totalMonthActual = 0;

for ($day = 1; $day <= $daysInMonth; $day++) {
    $dateIso = sprintf('%04d-%02d-%02d', $selectedYear, $selectedMonth, $day);
    $hasReportData = isset($reportByDateRole[$dateIso]);

    $totalNorms = 0;
    $totalActual = 0;
    $totalAbsent = 0;
    $withoutDress = 0;
    $withoutGear = 0;
    $dayPenalty = 0;

    foreach ($stationRolesByKey as $roleKey => $roleMeta) {
        $norms = resolveTargetNorms($targetHistoryByRole, (string)$roleKey, (string)$dateIso, 0);
        if ($norms < 0) {
            $norms = 0;
        }

        $roleDayData = isset($reportByDateRole[$dateIso][$roleKey]) ? $reportByDateRole[$dateIso][$roleKey] : null;
        $provided = $roleDayData ? (int)($roleDayData['provided'] ?? 0) : 0;
        $absent = $roleDayData ? (int)($roleDayData['absent'] ?? 0) : 0;
        $roleWithoutDress = $roleDayData ? (int)($roleDayData['without_dress'] ?? 0) : 0;
        $roleWithoutGear = $roleDayData ? (int)($roleDayData['without_gear'] ?? 0) : 0;

        $actual = max(0, $provided - $absent);

        $typeId = isset($roleMeta['manpower_type_id']) ? (int)$roleMeta['manpower_type_id'] : 0;
        $typeName = isset($roleMeta['description']) ? (string)$roleMeta['description'] : '';
        $absentRate = resolveAbsentPenaltyRate($penaltyHistoryByTypeId, $penaltyHistoryByTypeName, $typeId, $typeName, (string)$dateIso, 0);
        $dressRate = resolvePenaltyRate($penaltyHistoryByTypeId, $penaltyHistoryByTypeName, $typeId, $typeName, (string)$dateIso, 'dress_code_penalty', 0);
        $gearRate = resolvePenaltyRate($penaltyHistoryByTypeId, $penaltyHistoryByTypeName, $typeId, $typeName, (string)$dateIso, 'gears_penalty', 0);
        $dayPenalty += ($absent * $absentRate);
        $dayPenalty += ($roleWithoutDress * $dressRate);
        $dayPenalty += ($roleWithoutGear * $gearRate);

        $totalNorms += $norms;
        $totalActual += $actual;
        $totalAbsent += $absent;
        $withoutDress += $roleWithoutDress;
        $withoutGear += $roleWithoutGear;
    }

    // No report submitted for this date: keep report-driven values at zero.
    if (!$hasReportData) {
        $totalActual = 0;
        $totalAbsent = 0;
        $withoutDress = 0;
        $withoutGear = 0;
        $dayPenalty = 0;
    }

    $totalMonthPenalty += $dayPenalty;
    $totalMonthNorms += $totalNorms;
    $totalMonthActual += $totalActual;
    $rows[] = [
        'date_label' => (new DateTime($dateIso))->format('j-M-Y'),
        'norms' => $totalNorms,
        'actual' => $totalActual,
        'absent' => $totalAbsent,
        'without_dress' => $withoutDress,
        'without_gear' => $withoutGear,
        'penalty' => $dayPenalty,
    ];
}

$monthlyScore = $totalMonthNorms > 0 ? round(($totalMonthActual / $totalMonthNorms) * 100, 2) : 0.0;
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Manpower Summary</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css" integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css" integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css" />
    <style>
        .manpower-summary-page,
        .manpower-summary-page table,
        .manpower-summary-page button,
        .manpower-summary-page select {
            font-family: Arial, Helvetica, sans-serif;
        }

        .manpower-summary-page {
            padding: 10px;
        }

        .summary-topbar {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 14px;
            margin-bottom: 8px;
            flex-wrap: wrap;
        }

        .summary-left-actions {
            display: inline-flex;
            flex-direction: column;
            gap: 8px;
        }

        .summary-small-btn {
            border: 0;
            border-radius: 16px;
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            height: 32px;
            padding: 0 16px;
            min-width: 78px;
            text-align: center;
        }

        .btn-back {
            background: #2d9ccf;
        }

        .btn-print {
            background: #2d9ccf;
        }

        .summary-filter-wrap {
            flex: 1;
            display: flex;
            justify-content: center;
            min-width: 260px;
        }

        .summary-filter {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .summary-filter select {
            height: 34px;
            min-width: 245px;
            border: 1px solid #c7ced6;
            border-radius: 0;
            background: #f4f6f9;
            padding: 3px 10px;
            font-size: 16px;
            font-weight: 700;
            color: #3b4a5a;
            line-height: 1;
        }

        .summary-go-btn {
            height: 32px;
            border: 0;
            border-radius: 16px;
            background: #0aa25b;
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            padding: 0 14px;
            min-width: 52px;
        }

        .summary-sheet {
            background: #fff;
            padding: 6px 4px 14px;
        }

        .summary-head {
            text-align: center;
            color: #1f1f1f;
        }

        .summary-head .railway-name {
            font-size: 18px;
            font-weight: 700;
            margin: 0;
            line-height: 1.2;
        }

        .summary-head .sheet-tag {
            margin: 6px 0 4px;
        }

        .summary-head .sheet-tag span {
            display: inline-block;
            border: 1px solid #333;
            padding: 2px 14px;
            font-size: 17px;
            font-weight: 700;
        }

        .summary-head .sheet-desc {
            font-size: 12px;
            font-weight: 700;
            margin: 0;
            padding-bottom: 4px;
            border-bottom: 1px solid #bcbcbc;
        }

        .summary-meta {
            display: flex;
            justify-content: center;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
            margin: 10px 0;
            font-size: 12px;
            font-weight: 700;
        }

        .summary-meta .value {
            display: inline-block;
            border-bottom: 1px solid #555;
            min-width: 80px;
            text-align: center;
            line-height: 1.1;
            padding: 0 3px 2px;
        }

        .summary-table-wrap {
            border: 1px solid #343434;
            overflow-x: auto;
        }

        .summary-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1080px;
        }

        .summary-table th,
        .summary-table td {
            border: 1px solid #343434;
            text-align: center;
            padding: 2px 4px;
            font-size: 12px;
            line-height: 1.15;
            font-weight: 600;
        }

        .summary-table th {
            background: #dddddd;
            font-weight: 700;
        }

        .summary-table tfoot td {
            font-weight: 800;
            background: #f0f0f0;
        }

        .penalty-head {
            min-width: 240px;
        }

        .tfoot-label {
            text-align: right !important;
            padding-right: 10px !important;
        }

        @media (max-width: 991px) {
            .summary-filter-wrap {
                justify-content: flex-start;
                width: 100%;
            }

            .summary-filter select {
                min-width: 155px;
                font-size: 12px;
            }

            .summary-head .railway-name,
            .summary-head .sheet-tag span,
            .summary-head .sheet-desc {
                font-size: 12px;
            }

            .summary-meta,
            .summary-table th,
            .summary-table td {
                font-size: 10px;
            }
        }

        @media print {
            .app-header,
            .app-sidebar,
            .app-footer,
            .summary-topbar {
                display: none !important;
            }

            body,
            .app-wrapper,
            .app-main,
            .app-content,
            .container-fluid,
            .manpower-summary-page,
            .summary-sheet {
                margin: 0 !important;
                padding: 0 !important;
                background: #fff !important;
            }
        }
    </style>
</head>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
<div class="app-wrapper">
    <?php include 'header.php'; ?>

    <main class="app-main">
        <div class="app-content">
            <div class="container-fluid manpower-summary-page">
                <div class="summary-topbar">
                    <div class="summary-left-actions">
                        <button type="button" class="summary-small-btn btn-back" onclick="window.location.href='manpower_log.php'">&larr; Back</button>
                    </div>

                    <div class="summary-filter-wrap">
                        <form method="GET" action="" class="summary-filter">
                            <select id="month" name="month" aria-label="Select month">
                                <?php foreach ($monthNames as $monthNumber => $monthLabel): ?>
                                    <option value="<?= (int)$monthNumber; ?>" <?= $monthNumber === $selectedMonth ? 'selected' : ''; ?>>
                                        <?= htmlspecialchars($monthLabel); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <select id="year" name="year" aria-label="Select year">
                                <?php foreach ($yearOptions as $yearOption): ?>
                                    <option value="<?= (int)$yearOption; ?>" <?= (int)$yearOption === $selectedYear ? 'selected' : ''; ?>>
                                        <?= (int)$yearOption; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <button type="submit" class="summary-go-btn"><i class="bi bi-search"></i> GO</button>
                            <button type="button" class="summary-small-btn btn-print" onclick="openPrintPage();">Print All</button>
                        </form>
                    </div>
                </div>

                <div id="manpowerSummaryPrintFrame">
                <div class="summary-sheet">
                    <div class="summary-head">
                        <p class="railway-name"><?= htmlspecialchars(strtoupper($zoneName)); ?></p>
                        <p class="sheet-tag"><span>PMC - Manpower Summary</span></p>
                        <p class="sheet-desc">Daily uses of type and quantity of consumables of environmental sanitation, mechanized cleaning and housekeeping contract at <?= htmlspecialchars($stationName); ?> Railway station</p>
                    </div>

                    <div class="summary-meta">
                        <span>Month <?= sprintf('%02d', $selectedMonth); ?> : <span class="value"><?= htmlspecialchars($monthNames[$selectedMonth]); ?></span></span>
                        <span>Year : <span class="value"><?= (int)$selectedYear; ?></span></span>
                        <span>Division : <span class="value"><?= htmlspecialchars($divisionName); ?></span></span>
                        <span>Station : <span class="value"><?= htmlspecialchars($stationName); ?></span></span>
                        <span>Name Of Contractor: <span class="value" style="min-width:130px;"><?= htmlspecialchars($contractorName); ?></span></span>
                        <span>Monthly Score : <span class="value"><?= htmlspecialchars(number_format($monthlyScore, 2, '.', '')); ?>%</span></span>
                        <span>Total Month Penalty : <span class="value"><?= (int)$totalMonthPenalty; ?></span></span>
                    </div>

                    <div class="summary-table-wrap">
                        <table class="summary-table" aria-label="Manpower monthly summary">
                            <thead>
                            <tr>
                                <th style="min-width:130px;">Date</th>
                                <th style="min-width:130px;">To Be Provided as per Norms</th>
                                <th style="min-width:130px;">Actual Available</th>
                                <th style="min-width:130px;">Absent (A)</th>
                                <th style="min-width:130px;">Found Without Dress Code/ ID Cards/ Batches (D)</th>
                                <th style="min-width:130px;">Found Without Protective Gears (G)</th>
                                <th class="penalty-head"><?= htmlspecialchars($penaltyHeaderText); ?></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($rows as $row): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['date_label']); ?></td>
                                    <td><?= $row['norms'] > 0 ? (int)$row['norms'] : 'N/A'; ?></td>
                                    <td><?= (int)$row['actual']; ?></td>
                                    <td><?= (int)$row['absent']; ?></td>
                                    <td><?= (int)$row['without_dress']; ?></td>
                                    <td><?= (int)$row['without_gear']; ?></td>
                                    <td><?= (int)$row['penalty']; ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                            <tr>
                                <td colspan="6" class="tfoot-label">Total Month Penalty</td>
                                <td><?= (int)$totalMonthPenalty; ?></td>
                            </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
                </div>
            </div>
        </div>
    </main>

    <?php include 'footer.php'; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/browser/overlayscrollbars.browser.es6.min.js" integrity="sha256-dghWARbRe2eLlIJ56wNB+b760ywulqK3DzZYEpsg2fQ=" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js" integrity="sha384-I7E8VVD/ismYTF4hNIPjVp/Zjvgyol6VFvRkX/vR+Vc4jQkC+hVqc2pM8ODewa9r" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.min.js" integrity="sha384-0pUGZvbkm6XF6gxjEnlmuGrJXVbNuzT9qBBavbLwCsOGabYfZo0T0to5eqruptLy" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/js/adminlte.js"></script>
<script>
    function openPrintPage() {
        const reportMarkup = document.getElementById('manpowerSummaryPrintFrame').innerHTML;
        const printWindow = window.open('', '_blank');

        if (!printWindow) {
            window.print();
            return;
        }

        printWindow.document.write(`
            <html>
                <head>
                    <title>Print Manpower Summary</title>
                    <style>
                        @page { margin: 6mm; }
                        body { font-family: Arial, Helvetica, sans-serif; color: #111; margin: 0; }
                        .summary-sheet { border: 1px solid #111; padding: 6px 6px 10px; }
                        .summary-head { text-align: center; color: #1f1f1f; }
                        .summary-head .railway-name { font-size: 20px; font-weight: 700; }
                        .summary-head .sheet-tag { margin: 2px 0; }
                        .summary-head .sheet-tag span { display: inline-block; border: 1px solid #111; padding: 2px 12px; font-size: 12px; font-weight: 700; }
                        .summary-head .sheet-desc { font-size: 11px; font-weight: 700; margin: 3px 0 5px; }
                        .summary-meta { display: flex; justify-content: center; gap: 8px; flex-wrap: wrap; font-size: 10px; font-weight: 700; margin: 4px 0 6px; }
                        .summary-meta .value { display: inline-block; min-width: 70px; border-bottom: 1px solid #444; text-align: center; padding: 0 2px 1px; }
                        .summary-table-wrap { border: 1px solid #222; overflow: visible; }
                        .summary-table { width: 100%; min-width: 0; border-collapse: collapse; table-layout: fixed; }
                        .summary-table thead { display: table-header-group; }
                        .summary-table tbody { display: table-row-group; }
                        .summary-table th, .summary-table td { border: 1px solid #222; padding: 2px 3px; font-size: 10px; line-height: 1.08; text-align: center; vertical-align: middle; word-break: break-word; }
                        .summary-table th { background: #dbdbdb; font-weight: 700; }
                        .summary-table tfoot td { background: #efefef; font-weight: 800; }
                        .summary-table tr { break-inside: avoid; page-break-inside: avoid; }
                        .bottom-sign { margin-top: 12px; display: flex; justify-content: space-around; gap: 20px; font-size: 13px; font-weight: 600; text-align: center; }
                        .sign-box { min-width: 180px; }
                        .sign-line { margin-top: 8px; border-top: 1px solid #222; height: 1px; }
                    </style>
                </head>
                <body>
                    ${reportMarkup}
                    <script>window.onload = function () { window.print(); };<\/script>
                </body>
            </html>
        `);
        printWindow.document.close();
    }

    const SELECTOR_SIDEBAR_WRAPPER = '.sidebar-wrapper';
    document.addEventListener('DOMContentLoaded', function () {
        const sidebarWrapper = document.querySelector(SELECTOR_SIDEBAR_WRAPPER);
        if (sidebarWrapper && typeof OverlayScrollbarsGlobal?.OverlayScrollbars !== 'undefined') {
            OverlayScrollbarsGlobal.OverlayScrollbars(sidebarWrapper, {
                scrollbars: {
                    theme: 'os-theme-light',
                    autoHide: 'leave',
                    clickScroll: true,
                },
            });
        }
    });
</script>
</body>
</html>
