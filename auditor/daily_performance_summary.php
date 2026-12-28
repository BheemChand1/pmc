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

$shiftHeaderNames = [
    1 => 'Shift 1',
    2 => 'Shift 2',
    3 => 'Shift 3',
];

$stationName = isset($_SESSION['stationName']) ? trim((string)$_SESSION['stationName']) : '';
$stationCode = isset($_SESSION['stationCode']) ? trim((string)$_SESSION['stationCode']) : '';
$divisionName = 'N/A';
$contractorName = 'N/A';

if ($stationId > 0) {
    $stationStmt = $conn->prepare("SELECT st.station_name, st.short_name, dv.division_name FROM pmc_station st LEFT JOIN pmc_division dv ON st.division_id = dv.division_id WHERE st.station_id = ? LIMIT 1");
    if ($stationStmt) {
        $stationStmt->bind_param('i', $stationId);
        $stationStmt->execute();
        $stationRes = $stationStmt->get_result();
        $stationRow = $stationRes ? $stationRes->fetch_assoc() : null;
        $stationStmt->close();

        if ($stationRow) {
            $stationName = trim((string)($stationRow['station_name'] ?? '')) !== '' ? (string)$stationRow['station_name'] : $stationName;
            $stationCode = trim((string)($stationRow['short_name'] ?? '')) !== '' ? (string)$stationRow['short_name'] : $stationCode;
            $divisionName = trim((string)($stationRow['division_name'] ?? '')) !== '' ? (string)$stationRow['division_name'] : 'N/A';
            $_SESSION['stationName'] = $stationName;
            $_SESSION['stationCode'] = $stationCode;
        }
    }

    $contractorStmt = $conn->prepare("SELECT contract FROM pmc_user WHERE id = ? LIMIT 1");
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

if ($stationName === '') {
    $stationName = 'Unknown Station';
}
if ($stationCode === '') {
    $stationCode = (string)$stationId;
}

function formatNumber($value): string
{
    if ($value === null || $value === '') {
        return '0';
    }

    if ((float)$value === (float)(int)$value) {
        return (string)(int)$value;
    }

    return rtrim(rtrim(number_format((float)$value, 2, '.', ''), '0'), '.');
}

function formatPercent($value): string
{
    return number_format((float)$value, 2, '.', '') . '%';
}

$yearOptions = [];
if ($stationId > 0) {
    $yearRangeStmt = $conn->prepare("SELECT MIN(YEAR(target_date)) AS min_year, MAX(YEAR(target_date)) AS max_year FROM pmc_cleanliness_target_daily WHERE station_id = ? AND target_date IS NOT NULL");
    if ($yearRangeStmt) {
        $yearRangeStmt->bind_param('i', $stationId);
        $yearRangeStmt->execute();
        $yearRangeRes = $yearRangeStmt->get_result();
        $yearRangeRow = $yearRangeRes ? $yearRangeRes->fetch_assoc() : null;
        $yearRangeStmt->close();

        if ($yearRangeRow && !empty($yearRangeRow['min_year']) && !empty($yearRangeRow['max_year'])) {
            $minYear = (int)$yearRangeRow['min_year'];
            $maxYear = (int)$yearRangeRow['max_year'];
            for ($year = $minYear; $year <= $maxYear; $year++) {
                $yearOptions[] = $year;
            }
        }
    }

    if (empty($yearOptions)) {
        $yearRangeStmt = $conn->prepare("SELECT MIN(YEAR(report_date)) AS min_year, MAX(YEAR(report_date)) AS max_year FROM pmc_cleanliness_report WHERE station_id = ?");
        if ($yearRangeStmt) {
            $yearRangeStmt->bind_param('i', $stationId);
            $yearRangeStmt->execute();
            $yearRangeRes = $yearRangeStmt->get_result();
            $yearRangeRow = $yearRangeRes ? $yearRangeRes->fetch_assoc() : null;
            $yearRangeStmt->close();

            if ($yearRangeRow && !empty($yearRangeRow['min_year']) && !empty($yearRangeRow['max_year'])) {
                $minYear = (int)$yearRangeRow['min_year'];
                $maxYear = (int)$yearRangeRow['max_year'];
                for ($year = $minYear; $year <= $maxYear; $year++) {
                    $yearOptions[] = $year;
                }
            }
        }
    }
}

if (empty($yearOptions)) {
    for ($year = $currentYear - 1; $year <= $currentYear + 1; $year++) {
        $yearOptions[] = $year;
    }
}
if (!in_array($selectedYear, $yearOptions, true)) {
    $yearOptions[] = $selectedYear;
    sort($yearOptions);
}

$monthLabel = $monthNames[$selectedMonth] . ' - ' . $selectedYear;
$monthStart = sprintf('%04d-%02d-01', $selectedYear, $selectedMonth);
$daysInMonth = (int)date('t', strtotime($monthStart));
$monthEnd = sprintf('%04d-%02d-%02d', $selectedYear, $selectedMonth, $daysInMonth);

$summaryMeta = [
    'month' => $monthLabel,
    'division' => $divisionName,
    'station' => $stationName . '-(' . $stationCode . ')',
    'contractor' => $contractorName,
    'monthlyFinalScore' => '0.00%'
];

$reportRows = [];

$shiftMap = [
    1 => ['id' => 1, 'name' => 'Shift 1'],
    2 => ['id' => 2, 'name' => 'Shift 2'],
    3 => ['id' => 3, 'name' => 'Shift 3'],
];

$shiftIdToSlot = [
    1 => 1,
    2 => 2,
    3 => 3,
];

if ($stationId > 0) {
    $shiftStmt = $conn->prepare("SELECT id, name FROM pmc_cleanliness_shift WHERE station_id = ? ORDER BY id ASC LIMIT 3");
    if ($shiftStmt) {
        $shiftStmt->bind_param('i', $stationId);
        $shiftStmt->execute();
        $shiftRes = $shiftStmt->get_result();
        $slot = 1;
        while ($shiftRes && ($shiftRow = $shiftRes->fetch_assoc()) && $slot <= 3) {
            $shiftName = trim((string)($shiftRow['name'] ?? ''));
            $shiftMap[$slot] = [
                'id' => (int)$shiftRow['id'],
                'name' => $shiftName !== '' ? $shiftName : ('Shift ' . $slot),
            ];
            $shiftIdToSlot[(int)$shiftMap[$slot]['id']] = $slot;
            $shiftHeaderNames[$slot] = $shiftMap[$slot]['name'];
            $slot++;
        }
        $shiftStmt->close();

        while ($slot <= 3) {
            $shiftMap[$slot] = ['id' => 0, 'name' => 'Shift ' . $slot];
            $shiftHeaderNames[$slot] = 'Shift ' . $slot;
            $slot++;
        }
    }
}

$parameterMap = [];
if ($stationId > 0) {
    $hasParameterTypeColumn = false;
    $columnResult = $conn->query("SHOW COLUMNS FROM pmc_cleanliness_parameters LIKE 'parameter_type'");
    if ($columnResult && $columnResult->num_rows > 0) {
        $hasParameterTypeColumn = true;
    }

    if ($hasParameterTypeColumn) {
        $parameterSql = "SELECT p.id, p.description, p.frequency, p.percentage_weightage, p.parameter_type
            FROM pmc_cleanliness_parameters p
            INNER JOIN pmc_cleanliness_shift_parameters sp ON sp.parameter_id = p.id
            INNER JOIN pmc_cleanliness_shift s ON s.id = sp.shift_id AND s.station_id = ?
            GROUP BY p.id
            ORDER BY p.id ASC";
    } else {
        $parameterSql = "SELECT p.id, p.description, p.frequency, p.percentage_weightage
            FROM pmc_cleanliness_parameters p
            INNER JOIN pmc_cleanliness_shift_parameters sp ON sp.parameter_id = p.id
            INNER JOIN pmc_cleanliness_shift s ON s.id = sp.shift_id AND s.station_id = ?
            GROUP BY p.id
            ORDER BY p.id ASC";
    }

    $paramStmt = $conn->prepare($parameterSql);
    if ($paramStmt) {
        $paramStmt->bind_param('i', $stationId);
        $paramStmt->execute();
        $parameterResult = $paramStmt->get_result();
        while ($param = $parameterResult->fetch_assoc()) {
            $parameterId = (int)$param['id'];
            $parameterType = strtolower(trim((string)($param['parameter_type'] ?? 'non_floating')));
            if ($parameterType !== 'floating') {
                $parameterType = 'non_floating';
            }

            $parameterMap[$parameterId] = [
                'description' => (string)$param['description'],
                'frequency' => trim((string)($param['frequency'] ?? '')) !== '' ? (string)$param['frequency'] : 'N/A',
                'weightage' => isset($param['percentage_weightage']) && $param['percentage_weightage'] !== null
                    ? (float)$param['percentage_weightage']
                    : 0.0,
                'parameter_type' => $parameterType,
                'target_1' => 0.0,
                'target_2' => 0.0,
                'target_3' => 0.0,
                'achieved_1' => 0.0,
                'achieved_2' => 0.0,
                'achieved_3' => 0.0,
            ];
        }
        $paramStmt->close();
    }
}

$targetMap = [];
$effectiveTargetByDateParam = [];
$targetHistoryByParam = [];
if ($stationId > 0 && !empty($parameterMap)) {
    $targetStmt = $conn->prepare("SELECT parameter_id, target_date, target_total, work_qty_sqft, shift_1, shift_2, shift_3 FROM pmc_cleanliness_target_daily WHERE station_id = ? AND target_date <= ? ORDER BY parameter_id ASC, target_date ASC");
    if ($targetStmt) {
        $targetStmt->bind_param('is', $stationId, $monthEnd);
        $targetStmt->execute();
        $targetRes = $targetStmt->get_result();
        while ($targetRes && ($targetRow = $targetRes->fetch_assoc())) {
            $parameterId = (int)($targetRow['parameter_id'] ?? 0);
            $targetDate = trim((string)($targetRow['target_date'] ?? ''));
            if ($parameterId <= 0 || $targetDate === '' || !isset($parameterMap[$parameterId])) {
                continue;
            }

            $parameterType = (string)$parameterMap[$parameterId]['parameter_type'];

            if (!isset($targetHistoryByParam[$parameterId])) {
                $targetHistoryByParam[$parameterId] = [];
            }

            $targetHistoryByParam[$parameterId][] = [
                'target_date' => $targetDate,
                'parameter_type' => $parameterType,
                'target_total' => (float)($targetRow['target_total'] ?? 0),
                'work_qty_sqft' => (float)($targetRow['work_qty_sqft'] ?? 0),
                'shift_1' => (float)($targetRow['shift_1'] ?? 0),
                'shift_2' => (float)($targetRow['shift_2'] ?? 0),
                'shift_3' => (float)($targetRow['shift_3'] ?? 0),
            ];
        }
        $targetStmt->close();
    }

    foreach ($parameterMap as $parameterId => $_) {
        if (empty($targetHistoryByParam[$parameterId])) {
            continue;
        }

        $history = array_values($targetHistoryByParam[$parameterId]);
        $historyIndex = 0;
        $historyCount = count($history);
        $activeTarget = null;

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $dateIso = sprintf('%04d-%02d-%02d', $selectedYear, $selectedMonth, $day);

            while ($historyIndex < $historyCount && $history[$historyIndex]['target_date'] <= $dateIso) {
                $activeTarget = $history[$historyIndex];
                $historyIndex++;
            }

            if ($activeTarget === null) {
                continue;
            }

            $effectiveTargetByDateParam[$parameterId][$dateIso] = $activeTarget;

            if (!isset($targetMap[$parameterId])) {
                $targetMap[$parameterId] = [
                    'parameter_type' => $activeTarget['parameter_type'],
                    'target_total' => 0.0,
                    'shift_1' => 0.0,
                    'shift_2' => 0.0,
                    'shift_3' => 0.0,
                    'work_qty_sqft' => 0.0,
                ];
            }

            $targetMap[$parameterId]['parameter_type'] = $activeTarget['parameter_type'];
            $targetMap[$parameterId]['work_qty_sqft'] += (float)$activeTarget['work_qty_sqft'];

            if ($activeTarget['parameter_type'] === 'floating') {
                $targetMap[$parameterId]['target_total'] += (float)$activeTarget['target_total'];
            } else {
                $targetMap[$parameterId]['shift_1'] += (float)$activeTarget['shift_1'];
                $targetMap[$parameterId]['shift_2'] += (float)$activeTarget['shift_2'];
                $targetMap[$parameterId]['shift_3'] += (float)$activeTarget['shift_3'];
            }
        }
    }
}

$achievementMap = [];
$floatingDailyContributionMap = [];
if ($stationId > 0 && !empty($parameterMap)) {
    $achievementStmt = $conn->prepare("SELECT parameter_id, shift_id, report_date, value, COALESCE(work_done_qty, 0) AS work_done_qty FROM pmc_cleanliness_report WHERE station_id = ? AND report_date BETWEEN ? AND ?");
    if ($achievementStmt) {
        $achievementStmt->bind_param('iss', $stationId, $monthStart, $monthEnd);
        $achievementStmt->execute();
        $achievementRes = $achievementStmt->get_result();
        while ($achievementRes && ($achievementRow = $achievementRes->fetch_assoc())) {
            $parameterId = (int)($achievementRow['parameter_id'] ?? 0);
            $shiftId = (int)($achievementRow['shift_id'] ?? 0);
            $reportDate = trim((string)($achievementRow['report_date'] ?? ''));
            $ynValue = (int)($achievementRow['value'] ?? 0);
            $workDoneQty = (float)($achievementRow['work_done_qty'] ?? 0);

            if ($parameterId <= 0 || !isset($parameterMap[$parameterId]) || !isset($shiftIdToSlot[$shiftId])) {
                continue;
            }

            $slot = (int)$shiftIdToSlot[$shiftId];
            if (!isset($achievementMap[$parameterId])) {
                $achievementMap[$parameterId] = [1 => 0.0, 2 => 0.0, 3 => 0.0];
            }

            $activeTarget = isset($effectiveTargetByDateParam[$parameterId][$reportDate])
                ? $effectiveTargetByDateParam[$parameterId][$reportDate]
                : null;
            $parameterType = $activeTarget !== null
                ? (string)($activeTarget['parameter_type'] ?? 'non_floating')
                : (string)($parameterMap[$parameterId]['parameter_type'] ?? 'non_floating');

            $contribution = 0.0;
            if ($parameterType === 'floating') {
                $contribution = $ynValue === 1 ? 1.0 : 0.0;
                if ($contribution === 0.0 && $workDoneQty > 0) {
                    $targetWorkQty = $activeTarget !== null ? (float)($activeTarget['work_qty_sqft'] ?? 0) : 0.0;
                    if ($targetWorkQty > 0) {
                        $contribution = min(1.0, round($workDoneQty / $targetWorkQty, 4));
                    }
                }

                if ($contribution > 0.0 && $reportDate !== '') {
                    if (!isset($floatingDailyContributionMap[$parameterId])) {
                        $floatingDailyContributionMap[$parameterId] = [];
                    }
                    $existing = isset($floatingDailyContributionMap[$parameterId][$reportDate])
                        ? (float)$floatingDailyContributionMap[$parameterId][$reportDate]
                        : 0.0;
                    if ($contribution > $existing) {
                        $floatingDailyContributionMap[$parameterId][$reportDate] = $contribution;
                    }
                }
                continue;
            } else {
                if ($ynValue === 1 && $activeTarget !== null) {
                    $contribution = max(0.0, (float)($activeTarget['shift_' . $slot] ?? 0));
                }
            }

            $achievementMap[$parameterId][$slot] += $contribution;
        }
        $achievementStmt->close();
    }

    foreach ($floatingDailyContributionMap as $parameterId => $dateMap) {
        if (!isset($achievementMap[$parameterId])) {
            $achievementMap[$parameterId] = [1 => 0.0, 2 => 0.0, 3 => 0.0];
        }
        foreach ($dateMap as $dailyContribution) {
            $achievementMap[$parameterId][1] += (float)$dailyContribution;
        }
    }
}

$monthlyFinalScore = 0.0;
foreach ($parameterMap as $parameterId => $parameterRow) {
    $targetRow = isset($targetMap[$parameterId])
        ? $targetMap[$parameterId]
        : ['parameter_type' => 'non_floating', 'target_total' => 0.0, 'shift_1' => 0.0, 'shift_2' => 0.0, 'shift_3' => 0.0, 'work_qty_sqft' => 0.0];
    $achievementRow = isset($achievementMap[$parameterId]) ? $achievementMap[$parameterId] : [1 => 0.0, 2 => 0.0, 3 => 0.0];

    $parameterType = (string)$targetRow['parameter_type'];
    $targetTotal = 0.0;
    $achievedTotal = 0.0;
    $viewTarget1 = '0';
    $viewTarget2 = '0';
    $viewTarget3 = '0';
    $viewAchieved1 = '0';
    $viewAchieved2 = '0';
    $viewAchieved3 = '0';

    if ($parameterType === 'floating') {
        $targetTotal = (float)$targetRow['target_total'];
        $achievedTotal = (float)$achievementRow[1] + (float)$achievementRow[2] + (float)$achievementRow[3];
        $viewTarget1 = formatNumber($targetTotal);
        $viewTarget2 = '-';
        $viewTarget3 = '-';
        $viewAchieved1 = formatNumber($achievedTotal);
        $viewAchieved2 = '-';
        $viewAchieved3 = '-';
    } else {
        $t1 = (float)$targetRow['shift_1'];
        $t2 = (float)$targetRow['shift_2'];
        $t3 = (float)$targetRow['shift_3'];
        $a1 = min((float)$achievementRow[1], $t1);
        $a2 = min((float)$achievementRow[2], $t2);
        $a3 = min((float)$achievementRow[3], $t3);
        $targetTotal = $t1 + $t2 + $t3;
        $achievedTotal = $a1 + $a2 + $a3;
        $viewTarget1 = formatNumber($t1);
        $viewTarget2 = formatNumber($t2);
        $viewTarget3 = formatNumber($t3);
        $viewAchieved1 = formatNumber($a1);
        $viewAchieved2 = formatNumber($a2);
        $viewAchieved3 = formatNumber($a3);
    }

    $finalScore = $targetTotal > 0 ? min(100.0, round(($achievedTotal / $targetTotal) * 100, 2)) : 0.0;
    $weightageAchieved = round($finalScore * ((float)$parameterRow['weightage'] / 100), 2);
    $monthlyFinalScore += $weightageAchieved;

    $reportRows[] = [
        'id' => $parameterId,
        'description' => $parameterRow['description'],
        'frequency' => $parameterRow['frequency'],
        'weightage' => formatPercent($parameterRow['weightage']),
        'parameterType' => $parameterType,
        'target1' => $viewTarget1,
        'target2' => $viewTarget2,
        'target3' => $viewTarget3,
        'achieved1' => $viewAchieved1,
        'achieved2' => $viewAchieved2,
        'achieved3' => $viewAchieved3,
        'finalScore' => formatPercent($finalScore),
        'weightageAchieved' => formatPercent($weightageAchieved),
    ];
}

$summaryMeta['monthlyFinalScore'] = formatPercent($monthlyFinalScore);

if ($stationId <= 0) {
    $summaryMeta['station'] = 'N/A';
    $summaryMeta['division'] = 'N/A';
    $summaryMeta['contractor'] = 'N/A';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Daily Performance Summary</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css" integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css" integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css" />
    <style>
        .summary-page,
        .summary-page table,
        .summary-page button,
        .summary-page select {
            font-family: Arial, Helvetica, sans-serif;
        }

        .summary-page {
            padding: 10px;
        }

        .summary-toolbar-wrap {
            display: flex;
            justify-content: center;
            margin-bottom: 8px;
        }

        .summary-toolbar {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: #eceff3;
            border-radius: 8px;
            padding: 8px 12px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
        }

        .summary-toolbar label {
            font-size: 11px;
            font-weight: 700;
            color: #444;
            margin-bottom: 0;
        }

        .summary-toolbar select {
            height: 24px;
            min-width: 84px;
            border: 1px solid #bbb;
            border-radius: 4px;
            font-size: 12px;
            padding: 1px 6px;
            background: #fff;
        }

        .summary-btn {
            height: 28px;
            border: 0;
            border-radius: 5px;
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            padding: 0 14px;
        }

        .btn-view {
            background: #078c0a;
        }

        .btn-print {
            background: #2f80d8;
        }

        .summary-head {
            text-align: center;
            margin: 6px 0;
            color: #222;
        }

        .summary-head h1 {
            font-size: 16px;
            font-weight: 700;
            margin: 0;
        }

        .summary-head h2 {
            font-size: 15px;
            font-weight: 500;
            margin: 1px 0;
        }

        .summary-head p {
            font-size: 12px;
            margin: 2px 0;
            font-weight: 600;
        }

        .summary-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            font-size: 11px;
            font-weight: 700;
            border: 1px solid #444;
            border-bottom: 0;
            background: #f4f6f8;
            padding: 4px 8px;
            flex-wrap: wrap;
            word-break: break-word;
        }

        .summary-table-wrap {
            border: 1px solid #444;
            overflow-x: hidden;
            background: #fff;
        }

        .summary-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 0;
            table-layout: fixed;
        }

        .summary-table th,
        .summary-table td {
            border: 1px solid #444;
            padding: 2px 3px;
            font-size: 11px;
            line-height: 1.15;
            text-align: center;
            vertical-align: middle;
            word-break: break-word;
            overflow-wrap: anywhere;
        }

        .summary-table th {
            background: #f4f6f8;
            font-weight: 700;
        }

        .summary-table .col-desc {
            text-align: left;
            width: 42%;
        }

        .summary-table .col-freq {
            width: 18%;
        }

        .summary-table .col-sno {
            width: 3%;
        }

        .summary-table .col-wt {
            width: 7%;
        }

        .summary-table .col-shift {
            width: 4%;
        }

        .summary-table .col-score {
            width: 3%;
        }

        .floating-total-cell {
            text-align: center;
            font-weight: 700;
            background: #f8fafc;
        }

        .tfoot-score td {
            font-weight: 700;
            background: #fafafa;
        }

        .tfoot-label {
            text-align: right !important;
            padding-right: 8px !important;
        }

        @media (max-width: 991px) {
            .summary-page {
                padding: 8px;
            }

            .summary-toolbar {
                width: 100%;
                justify-content: center;
                flex-wrap: wrap;
            }

            .summary-head h1 {
                font-size: 14px;
            }

            .summary-head h2 {
                font-size: 13px;
            }

            .summary-head p,
            .summary-meta,
            .summary-table th,
            .summary-table td {
                font-size: 10px;
            }
        }

        @media print {
            .summary-toolbar-wrap,
            .app-header,
            .app-sidebar,
            .app-footer {
                display: none !important;
            }

            .app-main,
            .app-content,
            .container-fluid,
            .summary-page {
                margin: 0 !important;
                padding: 0 !important;
            }
        }
    </style>
</head>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
<div class="app-wrapper">
    <?php include 'header.php'; ?>

    <main class="app-main">
        <div class="app-content">
            <div class="container-fluid summary-page">
                <div class="summary-toolbar-wrap">
                    <form class="summary-toolbar" method="GET" action="">
                        <label for="month">Month:</label>
                        <select id="month" name="month">
                            <?php foreach ($monthNames as $monthNumber => $monthLabel): ?>
                                <option value="<?= (int)$monthNumber; ?>" <?= $monthNumber === $selectedMonth ? 'selected' : ''; ?>>
                                    <?= htmlspecialchars($monthLabel); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <label for="year">Year:</label>
                        <select id="year" name="year">
                            <?php foreach ($yearOptions as $yearOption): ?>
                                <option value="<?= (int)$yearOption; ?>" <?= (int)$yearOption === $selectedYear ? 'selected' : ''; ?>>
                                    <?= (int)$yearOption; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <button type="submit" class="summary-btn btn-view">View Report</button>
                        <button type="button" class="summary-btn btn-print" onclick="openPrintPage();">Print</button>
                    </form>
                </div>

				<div id="summaryPrintFrame">
                <div class="summary-head">
                    <h1>Western Railway</h1>
                    <h2>PMC - Daily Performance Log</h2>
                    <p>Daily uses of type and quantity of consumables of environmental sanitation, mechanized cleaning and housekeeping contract at <?php echo $stationName; ?> Railway station</p>
                </div>

                <div class="summary-meta">
                    <span>Month: <?= htmlspecialchars($summaryMeta['month']); ?></span>
                    <span>Division: <?= htmlspecialchars($summaryMeta['division']); ?></span>
                    <span>Station: <?= htmlspecialchars($summaryMeta['station']); ?></span>
                    <span>Name Of Contractor: <?= htmlspecialchars($summaryMeta['contractor']); ?></span>
                    <span>Monthly Final Score: <?= htmlspecialchars($summaryMeta['monthlyFinalScore']); ?></span>
                </div>

                <div class="summary-table-wrap">
                    <table class="summary-table" aria-label="Daily performance summary table">
                        <thead>
                        <tr>
                            <th rowspan="2" class="col-sno">S.No</th>
                            <th rowspan="2" class="col-desc">Description of Items</th>
                            <th rowspan="2" class="col-freq">Frequency</th>
                            <th rowspan="2" class="col-wt">Percentage Weightage</th>
                            <th colspan="3">Monthly Target</th>
                            <th colspan="3">Monthly Achievement</th>
                            <th rowspan="2" class="col-score">Final Score</th>
                            <th rowspan="2" class="col-score">Weightage Achieved</th>
                        </tr>
                        <tr>
                            <th class="col-shift"><?= htmlspecialchars($shiftHeaderNames[1]); ?></th>
                            <th class="col-shift"><?= htmlspecialchars($shiftHeaderNames[2]); ?></th>
                            <th class="col-shift"><?= htmlspecialchars($shiftHeaderNames[3]); ?></th>
                            <th class="col-shift"><?= htmlspecialchars($shiftHeaderNames[1]); ?></th>
                            <th class="col-shift"><?= htmlspecialchars($shiftHeaderNames[2]); ?></th>
                            <th class="col-shift"><?= htmlspecialchars($shiftHeaderNames[3]); ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php if (!empty($reportRows)): ?>
                        <?php foreach ($reportRows as $index => $row): ?>
                            <tr>
                                <td class="col-sno"><?= $index + 1; ?></td>
                                <td class="col-desc"><?= htmlspecialchars($row['description']); ?></td>
                                <td class="col-freq"><?= htmlspecialchars($row['frequency']); ?></td>
                                <td class="col-wt"><?= htmlspecialchars($row['weightage']); ?></td>
                                <?php if (($row['parameterType'] ?? '') === 'floating'): ?>
                                    <td colspan="3" class="floating-total-cell"><?= htmlspecialchars($row['target1']); ?></td>
                                    <td colspan="3" class="floating-total-cell"><?= htmlspecialchars($row['achieved1']); ?></td>
                                <?php else: ?>
                                    <td><?= htmlspecialchars($row['target1']); ?></td>
                                    <td><?= htmlspecialchars($row['target2']); ?></td>
                                    <td><?= htmlspecialchars($row['target3']); ?></td>
                                    <td><?= htmlspecialchars($row['achieved1']); ?></td>
                                    <td><?= htmlspecialchars($row['achieved2']); ?></td>
                                    <td><?= htmlspecialchars($row['achieved3']); ?></td>
                                <?php endif; ?>
                                <td><?= htmlspecialchars($row['finalScore']); ?></td>
                                <td><?= htmlspecialchars($row['weightageAchieved']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td class="empty-row" colspan="12">No data available for the selected month.</td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                        <tfoot>
                        <tr class="tfoot-score">
                            <td colspan="11" class="tfoot-label">Monthly Final Score:</td>
                            <td><?= htmlspecialchars($summaryMeta['monthlyFinalScore']); ?></td>
                        </tr>
                        </tfoot>
                    </table>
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
        const reportMarkup = document.getElementById('summaryPrintFrame').innerHTML;
        const printWindow = window.open('', '_blank');

        if (!printWindow) {
            window.print();
            return;
        }

        printWindow.document.write(`
            <html>
                <head>
                    <title>Print Daily Performance Summary</title>
                    <style>
                        @page { margin: 6mm; }
                        body { font-family: Arial, Helvetica, sans-serif; color: #111827; margin: 0; }
                        .summary-head { text-align: center; }
                        .summary-head h1 { font-size: 24px; margin: 0; }
                        .summary-head h2 { font-size: 18px; margin: 1px 0; }
                        .summary-head p { font-size: 13px; margin: 3px 0 6px; font-weight: 600; }
                        .summary-meta { display: flex; justify-content: space-between; gap: 8px; font-size: 11px; font-weight: 700; border: 1px solid #444; border-bottom: 0; padding: 4px 7px; flex-wrap: wrap; }
                        .summary-table-wrap { border: 1px solid #444; }
                        .summary-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
                        .summary-table thead { display: table-header-group; }
                        .summary-table tbody { display: table-row-group; }
                        .summary-table tfoot { display: table-footer-group; }
                        .summary-table th, .summary-table td { border: 1px solid #444; padding: 3px 3px; font-size: 10px; line-height: 1.08; text-align: center; vertical-align: middle; word-break: break-word; overflow-wrap: anywhere; }
                        .summary-table th { background: #f4f6f8; font-weight: 700; }
                        .summary-table .col-desc { text-align: left; width: 42%; }
                        .summary-table .col-freq { width: 18%; }
                        .summary-table .col-sno { width: 3%; }
                        .summary-table .col-wt { width: 7%; }
                        .summary-table .col-shift { width: 4%; }
                        .summary-table .col-score { width: 3%; }
                        .floating-total-cell, .tfoot-score td { font-weight: 700; background: #fafafa; }
                        .tfoot-label { text-align: right !important; padding-right: 8px !important; }
                        .summary-table tr { break-inside: avoid; page-break-inside: avoid; }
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
