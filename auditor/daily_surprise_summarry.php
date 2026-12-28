<?php
session_save_path('/tmp');
session_start();

if (!isset($_SESSION['userId']) || empty($_SESSION['userId'])) {
    header("Location: ../login.php");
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

$stationName = isset($_SESSION['stationName']) ? trim((string)$_SESSION['stationName']) : '';
$stationCode = isset($_SESSION['stationCode']) ? trim((string)$_SESSION['stationCode']) : '';
$zoneName = 'WESTERN RAILWAY';
$divisionName = 'N/A';
$contractorName = 'N/A';

if ($stationId > 0) {
    $stationStmt = $conn->prepare("SELECT st.station_name, st.short_name, dv.division_name, z.zone_name FROM pmc_station st LEFT JOIN pmc_division dv ON st.division_id = dv.division_id LEFT JOIN pmc_zone z ON dv.zone_id = z.zone_id WHERE st.station_id = ? LIMIT 1");
    if ($stationStmt) {
        $stationStmt->bind_param('i', $stationId);
        $stationStmt->execute();
        $stationResult = $stationStmt->get_result();
        $stationRow = $stationResult ? $stationResult->fetch_assoc() : null;
        $stationStmt->close();

        if ($stationRow) {
            $stationName = trim((string)$stationRow['station_name']) !== '' ? (string)$stationRow['station_name'] : $stationName;
            $stationCode = trim((string)$stationRow['short_name']) !== '' ? (string)$stationRow['short_name'] : $stationCode;
            $divisionName = trim((string)($stationRow['division_name'] ?? '')) !== '' ? (string)$stationRow['division_name'] : 'N/A';
            $zoneName = trim((string)($stationRow['zone_name'] ?? '')) !== '' ? (string)$stationRow['zone_name'] : $zoneName;
            $_SESSION['stationName'] = $stationName;
            $_SESSION['stationCode'] = $stationCode;
        }
    }
    
    $contractorStmt = $conn->prepare("
        SELECT pu.contract
        FROM pmc_surprise_report dsv
        LEFT JOIN pmc_user pu ON dsv.user_id = pu.id
        WHERE dsv.station_id = ? AND pu.contract IS NOT NULL AND pu.contract != ''
        LIMIT 1
    ");
    if ($contractorStmt) {
        $contractorStmt->bind_param('i', $stationId);
        $contractorStmt->execute();
        $contractorResult = $contractorStmt->get_result();
        $contractorRow = $contractorResult ? $contractorResult->fetch_assoc() : null;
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

$monthNames = [
    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
    5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
    9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'
];

$yearOptions = [];
if ($stationId > 0) {
    $yearRangeStmt = $conn->prepare("SELECT MIN(YEAR(created_at)) AS min_year, MAX(YEAR(created_at)) AS max_year FROM pmc_surprise_report WHERE station_id = ?");
    if ($yearRangeStmt) {
        $yearRangeStmt->bind_param('i', $stationId);
        $yearRangeStmt->execute();
        $yearRangeResult = $yearRangeStmt->get_result();
        $yearRange = $yearRangeResult ? $yearRangeResult->fetch_assoc() : null;
        $yearRangeStmt->close();

        if ($yearRange && !empty($yearRange['min_year']) && !empty($yearRange['max_year'])) {
            $minYear = (int)$yearRange['min_year'];
            $maxYear = (int)$yearRange['max_year'];
            for ($year = $minYear; $year <= $maxYear; $year++) {
                $yearOptions[] = $year;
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

$monthStart = sprintf('%04d-%02d-01', $selectedYear, $selectedMonth);
$daysInMonth = (int)date('t', strtotime($monthStart));
$monthEnd = sprintf('%04d-%02d-%02d', $selectedYear, $selectedMonth, $daysInMonth);

$dailyMap = [];
$totalPossibleMonth = 0;
$totalScoreMonth = 0;
$availablePossibleMonth = 0;
$dailyAchievableTotal = 0;
$monthlyAchievableTotal = 0;

if ($stationId > 0) {
    $targetStmt = $conn->prepare('SELECT COUNT(*) AS item_count FROM pmc_surprise_sub_parameter WHERE station_id = ?');
    if ($targetStmt) {
        $targetStmt->bind_param('i', $stationId);
        $targetStmt->execute();
        $targetRes = $targetStmt->get_result();
        $targetRow = $targetRes ? $targetRes->fetch_assoc() : null;
        $targetStmt->close();

        $itemCount = (int)($targetRow['item_count'] ?? 0);
        $dailyAchievableTotal = $itemCount > 0 ? ($itemCount * 10) : 0;
        $monthlyAchievableTotal = $dailyAchievableTotal * $daysInMonth;
    }
}

if ($stationId > 0) {
    $summarySql = "
        SELECT
            DATE(created_at) AS report_date,
            SUM(CASE WHEN value REGEXP '^-?[0-9]+(\\.[0-9]+)?$' THEN CAST(value AS DECIMAL(10,2)) ELSE 0 END) AS score_sum,
            SUM(CASE WHEN value REGEXP '^-?[0-9]+(\\.[0-9]+)?$' THEN 10 ELSE 0 END) AS total_possible,
            COUNT(DISTINCT token_id) AS report_count
        FROM pmc_surprise_report
        WHERE station_id = ?
          AND DATE(created_at) BETWEEN ? AND ?
        GROUP BY DATE(created_at)
        ORDER BY DATE(created_at)
    ";

    $summaryStmt = $conn->prepare($summarySql);
    if ($summaryStmt) {
        $summaryStmt->bind_param('iss', $stationId, $monthStart, $monthEnd);
        $summaryStmt->execute();
        $summaryResult = $summaryStmt->get_result();

        $activeDaysPossibleTotal = 0;
        while ($row = $summaryResult->fetch_assoc()) {
            $dateKey = (string)$row['report_date'];
            $score = (float)$row['score_sum'];
            $total = (float)$row['total_possible'];
            $reportCount = (int)($row['report_count'] ?? 1);
            if ($reportCount < 1) {
                $reportCount = 1;
            }

            $dayTotal = $dailyAchievableTotal > 0 ? ($dailyAchievableTotal * $reportCount) : $total;

            $dailyMap[$dateKey] = [
                'score' => $score,
                'total' => $dayTotal,
                'percent' => $dayTotal > 0 ? round(($score / $dayTotal) * 100, 2) : 0
            ];

            $totalScoreMonth += $score;
            $availablePossibleMonth += $total;
            $activeDaysPossibleTotal += $dayTotal;
        }

        $summaryStmt->close();
    }
}

$totalPossibleMonth = $activeDaysPossibleTotal;

$overallAverage = $totalPossibleMonth > 0 ? round(($totalScoreMonth / $totalPossibleMonth) * 100, 2) : 0;

function formatNumber($value): string
{
    if ((float)$value === (float)(int)$value) {
        return (string)(int)$value;
    }
    return rtrim(rtrim(number_format((float)$value, 2, '.', ''), '0'), '.');
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Daily Surprise Report Summary</title>

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css" integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css" integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css" />

    <style>


        .summary-page {
            max-width: 1120px;
            margin: 0 auto;
            padding: 8px 10px 12px;
        }

        .summary-filter {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            margin-bottom: 8px;
        }

        .summary-filter select,
        .summary-filter button {
            border: 1px solid #6b7280;
            border-radius: 4px;
            padding: 4px 8px;
            font-size: 13px;
            font-weight: 600;
            background: #fff;
        }

        .summary-filter .btn-go,
        .summary-filter .btn-print {
            border-color: #3c8dbc;
            background: #3c8dbc;
            color: #fff;
            cursor: pointer;
        }

        .summary-header {
            text-align: center;
            margin-bottom: 6px;
        }

        .summary-header h1 {
            margin: 0;
            font-size: 24px;
            font-weight: 800;
            letter-spacing: 0.2px;
            color: #0f172a;
        }

        .summary-header h2 {
            margin: 0;
            font-size: 17px;
            font-weight: 700;
            color: #1f2937;
        }

        .summary-meta {
            text-align: center;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 8px;
            line-height: 1.4;
            color: #111827;
        }

        .summary-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            background: transparent;
            font-size: 12px;
            font-weight: 600;
            color: #111827;
        }

        .summary-table,
        .summary-table th,
        .summary-table td {
            border: 1px solid #111;
        }

        .summary-table th,
        .summary-table td {
            text-align: center;
            padding: 3px 4px;
            line-height: 1.2;
        }

        .summary-table th {
            font-weight: 700;
            letter-spacing: 0.15px;
        }

        .summary-table th:nth-child(1) { width: 9%; }
        .summary-table th:nth-child(2) { width: 39%; }
        .summary-table th:nth-child(3) { width: 13%; }
        .summary-table th:nth-child(4) { width: 13%; }
        .summary-table th:nth-child(5) { width: 26%; }

        .empty-row {
            text-align: center;
            padding: 14px;
            font-size: 12px;
        }

        @media print {
            @page {
                size: A4 portrait;
                margin: 6mm;
            }

            .no-print {
                display: none !important;
            }

            .main-header,
            .main-sidebar,
            .app-footer {
                display: none !important;
            }

            body {
                background: #fff;
            }

            .summary-page {
                max-width: none;
                width: 100%;
                padding: 0;
            }

            .summary-header h1 {
                font-size: 19px;
            }

            .summary-header h2 {
                font-size: 14px;
            }

            .summary-meta {
                font-size: 10px;
                margin-bottom: 5px;
            }

            .summary-table {
                font-size: 10px;
            }

            .summary-table th,
            .summary-table td {
                padding: 2px 3px;
            }
        }

        @media (max-width: 992px) {
            .summary-header h1 { font-size: 20px; }
            .summary-header h2 { font-size: 15px; }
            .summary-meta { font-size: 11px; }
            .summary-table { font-size: 11px; }
            .summary-filter select,
            .summary-filter button { font-size: 12px; }
        }
    </style>
</head>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
<div class="app-wrapper">
    <?php include "header.php"; ?>

    <main class="app-main">
        <div class="summary-page" id="summaryContent">
    <form class="summary-filter no-print" method="GET">
        <select name="month" aria-label="Select month">
            <?php foreach ($monthNames as $monthNumber => $monthLabel): ?>
                <option value="<?= (int)$monthNumber; ?>" <?= $monthNumber === $selectedMonth ? 'selected' : ''; ?>>
                    <?= htmlspecialchars($monthLabel); ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select name="year" aria-label="Select year">
            <?php foreach ($yearOptions as $yearOption): ?>
                <option value="<?= (int)$yearOption; ?>" <?= (int)$yearOption === $selectedYear ? 'selected' : ''; ?>>
                    <?= (int)$yearOption; ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button type="submit" class="btn-go">GO</button>
        <button type="button" class="btn-print" onclick="window.print()">Print</button>
    </form>

    <div class="summary-header">
        <h1><?= htmlspecialchars($zoneName); ?></h1>
        <h2>Daily Surprise Report Summary</h2>
    </div>

    <div class="summary-meta">
        Month: <?= htmlspecialchars($monthNames[$selectedMonth] . ' ' . $selectedYear); ?> |
        Division: <?= htmlspecialchars($divisionName); ?> |
        Station: <?= htmlspecialchars($stationName . '-(' . $stationCode . ')'); ?> |
        Name Of Contractor: <?= htmlspecialchars($contractorName); ?> |
        Achievable Total: <?= htmlspecialchars(formatNumber($totalPossibleMonth)); ?> |
        Total Score: <?= htmlspecialchars(formatNumber($totalScoreMonth)); ?> |
        Overall Average: <?= htmlspecialchars(formatNumber($overallAverage)); ?>%
    </div>

    <table class="summary-table">
        <thead>
            <tr>
                <th>S.No</th>
                <th>Inspection Date</th>
                <th>Total</th>
                <th>Score</th>
                <th>Score (%)</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($daysInMonth <= 0): ?>
                <tr>
                    <td class="empty-row" colspan="5">No data available.</td>
                </tr>
            <?php else: ?>
                <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
                    <?php
                    $dateIso = sprintf('%04d-%02d-%02d', $selectedYear, $selectedMonth, $day);
                    $viewDate = date('d-M-Y', strtotime($dateIso));
                    $daily = $dailyMap[$dateIso] ?? ['total' => $dailyAchievableTotal, 'score' => 0, 'percent' => 0];
                    ?>
                    <tr>
                        <td><?= (int)$day; ?></td>
                        <td><?= htmlspecialchars($viewDate); ?></td>
                        <td><?= htmlspecialchars(formatNumber($daily['total'])); ?></td>
                        <td><?= htmlspecialchars(formatNumber($daily['score'])); ?></td>
                        <td><?= htmlspecialchars(formatNumber($daily['percent'])); ?>%</td>
                    </tr>
                <?php endfor; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>
        </div>
    </main>

    <?php include "footer.php"; ?>
</div>
</body>
</html>

