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
$todayIso = date('Y-m-d');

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
$penaltyType = 'non_floating';
$stationShiftColumns = [
    1 => ['id' => 0, 'name' => 'Shift 1'],
    2 => ['id' => 0, 'name' => 'Shift 2'],
    3 => ['id' => 0, 'name' => 'Shift 3'],
];

$machineRows = [];
$dailyMap = [];
$targetRows = [];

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
            $_SESSION['stationName'] = $stationName;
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

    $penaltyTypeStmt = $conn->prepare('SELECT penalty_type FROM pmc_machine_penalty_type WHERE station_id = ? LIMIT 1');
    if ($penaltyTypeStmt) {
        $penaltyTypeStmt->bind_param('i', $stationId);
        $penaltyTypeStmt->execute();
        $penaltyTypeRes = $penaltyTypeStmt->get_result();
        $penaltyTypeRow = $penaltyTypeRes ? $penaltyTypeRes->fetch_assoc() : null;
        $penaltyTypeStmt->close();

        if ($penaltyTypeRow && in_array((string)($penaltyTypeRow['penalty_type'] ?? ''), ['floating', 'non_floating'], true)) {
            $penaltyType = (string)$penaltyTypeRow['penalty_type'];
        }
    }

    $shiftStmt = $conn->prepare('SELECT id, shift_name FROM pmc_machine_shift WHERE station_id = ? ORDER BY id ASC, shift_name ASC LIMIT 3');
    if ($shiftStmt) {
        $shiftStmt->bind_param('i', $stationId);
        $shiftStmt->execute();
        $shiftRes = $shiftStmt->get_result();
        $slot = 1;
        while ($shiftRes && ($shiftRow = $shiftRes->fetch_assoc()) && $slot <= 3) {
            $stationShiftColumns[$slot] = [
                'id' => (int)($shiftRow['id'] ?? 0),
                'name' => trim((string)($shiftRow['shift_name'] ?? '')) !== '' ? (string)$shiftRow['shift_name'] : ('Shift ' . $slot),
            ];
            $slot++;
        }
        $shiftStmt->close();
    }

    $machineStmt = $conn->prepare('SELECT id, machine_no, machine_name FROM pmc_machine_parameters WHERE station_id = ? AND is_active = 1 ORDER BY machine_no ASC, id ASC');
    if ($machineStmt) {
        $machineStmt->bind_param('i', $stationId);
        $machineStmt->execute();
        $machineRes = $machineStmt->get_result();
        while ($machineRes && ($machineRow = $machineRes->fetch_assoc())) {
            $machineRows[] = [
                'id' => (int)($machineRow['id'] ?? 0),
                'machine_no' => (string)($machineRow['machine_no'] ?? ''),
                'name' => (string)($machineRow['machine_name'] ?? ''),
            ];
        }
        $machineStmt->close();
    }
}

$yearOptions = [];
for ($y = $currentYear - 2; $y <= $currentYear + 1; $y++) {
    $yearOptions[] = $y;
}
if (!in_array($selectedYear, $yearOptions, true)) {
    $yearOptions[] = $selectedYear;
    sort($yearOptions);
}

$monthEndDate = DateTime::createFromFormat('Y-m-d', sprintf('%04d-%02d-01', $selectedYear, $selectedMonth));
if ($monthEndDate instanceof DateTime) {
    $monthEndDate->modify('last day of this month');
    $daysInMonth = (int)$monthEndDate->format('t');
} else {
    $daysInMonth = (int)date('t', strtotime(sprintf('%04d-%02d-01', $selectedYear, $selectedMonth)));
}
$monthStart = sprintf('%04d-%02d-01', $selectedYear, $selectedMonth);
$monthEnd = sprintf('%04d-%02d-%02d', $selectedYear, $selectedMonth, $daysInMonth);

if ($stationId > 0 && !empty($machineRows)) {
    $dailyStmt = $conn->prepare('SELECT report_date, machine_id, shift_id, used_status FROM pmc_machine_report_daily WHERE station_id = ? AND report_date BETWEEN ? AND ? ORDER BY report_date ASC, machine_id ASC, shift_id ASC');
    if ($dailyStmt) {
        $dailyStmt->bind_param('iss', $stationId, $monthStart, $monthEnd);
        $dailyStmt->execute();
        $dailyRes = $dailyStmt->get_result();
        while ($dailyRes && ($dailyRow = $dailyRes->fetch_assoc())) {
            $reportDate = (string)($dailyRow['report_date'] ?? '');
            $machineId = (int)($dailyRow['machine_id'] ?? 0);
            $shiftId = (int)($dailyRow['shift_id'] ?? 0);
            if ($reportDate === '' || $machineId <= 0 || $shiftId <= 0) {
                continue;
            }
            if (!isset($dailyMap[$reportDate])) {
                $dailyMap[$reportDate] = [];
            }
            if (!isset($dailyMap[$reportDate][$machineId])) {
                $dailyMap[$reportDate][$machineId] = [];
            }
            $dailyMap[$reportDate][$machineId][$shiftId] = strtoupper((string)($dailyRow['used_status'] ?? 'N')) === 'Y' ? 'Y' : 'N';
        }
        $dailyStmt->close();
    }

    $targetStmt = $conn->prepare('SELECT target_month, machine_id, shift_id, nominated_area, penalty_amount FROM pmc_machine_target_monthly WHERE station_id = ? AND target_month <= ? ORDER BY target_month DESC, updated_at DESC, id DESC');
    if ($targetStmt) {
        $targetStmt->bind_param('is', $stationId, $monthStart);
        $targetStmt->execute();
        $targetRes = $targetStmt->get_result();
        while ($targetRes && ($targetRow = $targetRes->fetch_assoc())) {
            $targetRows[] = [
                'target_month' => (string)($targetRow['target_month'] ?? ''),
                'machine_id' => (int)($targetRow['machine_id'] ?? 0),
                'shift_id' => (int)($targetRow['shift_id'] ?? 0),
                'nominated_area' => strtoupper((string)($targetRow['nominated_area'] ?? 'N')) === 'Y' ? 'Y' : 'N',
                'penalty_amount' => max(0, (int)($targetRow['penalty_amount'] ?? 0)),
            ];
        }
        $targetStmt->close();
    }
}

$dayRows = [];
$totalMonthPenalty = 0;
$totalScore = 0.0;
$targetMapCache = [];

for ($day = 1; $day <= $daysInMonth; $day++) {
    $dateIso = sprintf('%04d-%02d-%02d', $selectedYear, $selectedMonth, $day);
    $monthKey = date('Y-m-01', strtotime($dateIso));
    $hasDailyData = isset($dailyMap[$dateIso]) && !empty($dailyMap[$dateIso]);

    if (!isset($targetMapCache[$monthKey])) {
        $effectiveTargetMap = [];
        foreach ($targetRows as $targetRow) {
            $rowTargetMonth = (string)($targetRow['target_month'] ?? '');
            if ($rowTargetMonth === '' || $rowTargetMonth > $monthKey) {
                continue;
            }
            $machineId = (int)($targetRow['machine_id'] ?? 0);
            $shiftId = (int)($targetRow['shift_id'] ?? 0);
            if ($machineId <= 0 || $shiftId <= 0) {
                continue;
            }
            $lookupKey = $machineId . '|' . $shiftId;
            if (!isset($effectiveTargetMap[$lookupKey])) {
                $effectiveTargetMap[$lookupKey] = [
                    'nominated_area' => (string)($targetRow['nominated_area'] ?? 'N'),
                    'penalty_amount' => (int)($targetRow['penalty_amount'] ?? 0),
                ];
            }
        }
        $targetMapCache[$monthKey] = $effectiveTargetMap;
    }

    $monthTargetMap = $targetMapCache[$monthKey];
    $dayPenalty = 0;
    $usedSlots = 0;
    $targetSlots = 0;

    if ($hasDailyData) {
        foreach ($machineRows as $machineRow) {
            $machineId = (int)($machineRow['id'] ?? 0);
            $machineHasMiss = false;
            $machinePenaltyAmount = 0;
            for ($slot = 1; $slot <= 3; $slot++) {
                $shiftId = (int)($stationShiftColumns[$slot]['id'] ?? 0);
                if ($shiftId <= 0) {
                    continue;
                }

                $lookupKey = $machineId . '|' . $shiftId;
                if (!isset($monthTargetMap[$lookupKey])) {
                    continue;
                }

                $nominatedArea = (string)$monthTargetMap[$lookupKey]['nominated_area'];
                $penaltyAmount = (int)$monthTargetMap[$lookupKey]['penalty_amount'];
                $usedStatus = (string)($dailyMap[$dateIso][$machineId][$shiftId] ?? 'N');

                $targetSlots++;
                $isFailed = ($nominatedArea === 'Y' && $usedStatus !== 'Y');
                if (!$isFailed) {
                    $usedSlots++;
                } else {
                    if ($penaltyType === 'floating') {
                        $machineHasMiss = true;
                        if ($penaltyAmount > $machinePenaltyAmount) {
                            $machinePenaltyAmount = $penaltyAmount;
                        }
                    } else {
                        $dayPenalty += $penaltyAmount;
                    }
                }
            }

            if ($penaltyType === 'floating' && $machineHasMiss) {
                $dayPenalty += $machinePenaltyAmount;
            }
        }
    }

    $score = $targetSlots > 0 ? round(($usedSlots / $targetSlots) * 100, 2) : 0.0;

    // Accumulate daily score for monthly average (includes 0 for days with no data)
    $totalScore += $score;
    $totalMonthPenalty += $dayPenalty;

    $dayRows[] = [
        'sno' => $day,
        'date_label' => date('j-M-Y', strtotime($dateIso)),
        'score' => $score,
        'penalty' => $dayPenalty,
    ];
}

// Monthly average: sum of all daily scores / total days in month
$averageScore = $daysInMonth > 0 ? round(($totalScore / $daysInMonth), 2) : 0.0;

function fmtNumber($value): string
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
    <title>Machine Summary</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css" integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css" integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css" />
    <style>
        .summary-page,
        .summary-page table,
        .summary-page select,
        .summary-page button {
            font-family: Arial, Helvetica, sans-serif;
        }

        .summary-page {
            padding: 8px;
        }

        .summary-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 8px;
        }

        .toolbar-left,
        .summary-right {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .summary-btn {
            height: 30px;
            border: 0;
            border-radius: 6px;
            background: #1f9fb7;
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            padding: 0 12px;
        }

        .summary-btn.go {
            background: #0ea35a;
        }

        .summary-right select {
            height: 32px;
            min-width: 150px;
            border: 1px solid #bbc5d0;
            border-radius: 6px;
            padding: 3px 8px;
            font-size: 12px;
        }

        .summary-sheet {
            background: #fff;
            border: 1px solid #111;
            padding: 8px;
            overflow-x: auto;
        }

        .sheet-heading {
            text-align: center;
            font-weight: 700;
            font-size: 14px;
            margin-bottom: 4px;
        }

        .sheet-tag {
            text-align: center;
            margin-bottom: 6px;
        }

        .sheet-tag span {
            display: inline-block;
            border: 1px solid #111;
            padding: 3px 16px;
            font-size: 13px;
            font-weight: 700;
        }

        .line-desc {
            text-align: center;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 6px;
            border-bottom: 1px solid #aaa;
            padding-bottom: 3px;
        }

        .meta {
            display: flex;
            justify-content: center;
            gap: 12px;
            flex-wrap: wrap;
            align-items: center;
            font-size: 12px;
            font-weight: 700;
            margin: 6px 0 10px;
        }

        .meta-value {
            display: inline-block;
            min-width: 98px;
            text-align: center;
            border-bottom: 1px solid #444;
            padding: 0 2px 2px;
            line-height: 1.1;
        }

        .summary-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            border: 1px solid #222;
            table-layout: fixed;
        }

        .summary-table th,
        .summary-table td {
            border: 1px solid #222;
            text-align: center;
            vertical-align: middle;
            font-size: 12px;
            line-height: 1.15;
            padding: 2px 4px;
            word-break: break-word;
        }

        .summary-table th {
            background: #f3f3f3;
            font-weight: 700;
        }

        .summary-table td.label {
            text-align: right;
            padding-right: 12px;
            font-weight: 700;
        }

        .summary-foot {
            margin-top: 26px;
            display: flex;
            justify-content: space-around;
            align-items: center;
            font-size: 20px;
            font-weight: 700;
        }

        @media (max-width: 991px) {
            .summary-page {
                padding: 8px;
            }

            .summary-table th,
            .summary-table td,
            .meta,
            .line-desc {
                font-size: 12px;
            }

            .summary-foot {
                font-size: 14px;
            }

            .summary-right select {
                min-width: 130px;
            }
        }

        @media print {
            .app-header,
            .app-sidebar,
            .app-footer,
            .summary-toolbar {
                display: none !important;
            }

            body,
            .app-wrapper,
            .app-main,
            .app-content,
            .container-fluid,
            .summary-page {
                background: #fff !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            .summary-sheet {
                border: 1px solid #111;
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
                <div class="summary-toolbar">
                    <div class="toolbar-left">
                        <button type="button" class="summary-btn" onclick="window.location.href='daily_machine_report.php'">← Back</button>
                        <button type="button" class="summary-btn" onclick="openPrintPage();">Print All</button>
                    </div>
                    <form method="GET" class="summary-right">
                        <select name="month" aria-label="Select month">
                            <?php foreach ($monthNames as $monthNum => $monthLabel): ?>
                                <option value="<?= (int)$monthNum; ?>" <?= $selectedMonth === (int)$monthNum ? 'selected' : ''; ?>><?= htmlspecialchars($monthLabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="year" aria-label="Select year">
                            <?php foreach ($yearOptions as $year): ?>
                                <option value="<?= (int)$year; ?>" <?= $selectedYear === (int)$year ? 'selected' : ''; ?>><?= (int)$year; ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="summary-btn go">GO</button>
                    </form>
                </div>

                <div id="machineSummaryPrintFrame">
                <div class="summary-sheet">
                    <div class="sheet-heading"><?= htmlspecialchars(strtoupper($zoneName)); ?></div>
                    <div class="sheet-tag"><span>PMC - Daily Machine Report</span></div>
                    <div class="line-desc">Daily uses of type and quantity of consumables of environmental sanitation, mechanized cleaning and housekeeping contract at <?= htmlspecialchars($stationName); ?> Railway station</div>
                    <div class="meta">
                        <strong>Month :</strong> <span class="meta-value"><?= htmlspecialchars($monthNames[$selectedMonth]); ?></span>
                        <strong>Division :</strong> <span class="meta-value"><?= htmlspecialchars($divisionName); ?></span>
                        <strong>Station :</strong> <span class="meta-value"><?= htmlspecialchars($stationName); ?></span>
                        <strong>Name Of Contractor:</strong> <span class="meta-value"><?= htmlspecialchars($contractorName); ?></span>
                        <strong>Total Score :</strong> <span class="meta-value"><?= htmlspecialchars(fmtNumber($averageScore)); ?></span>
                        <strong>Total Month Penalty :</strong> <span class="meta-value"><?= (int)$totalMonthPenalty; ?></span>
                    </div>

                    <table class="summary-table" aria-label="Machine summary table">
                        <thead>
                        <tr>
                            <th>S.No</th>
                            <th>Date</th>
                            <th>Score(%)</th>
                            <th>Penalty for the Day</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($dayRows as $row): ?>
                            <tr>
                                <td><?= (int)$row['sno']; ?></td>
                                <td><?= htmlspecialchars($row['date_label']); ?></td>
                                <td><?= htmlspecialchars(fmtNumber($row['score'])); ?></td>
                                <td><?= (int)$row['penalty']; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr>
                            <td colspan="3" class="label">Total Month Penalty</td>
                            <td><?= (int)$totalMonthPenalty; ?></td>
                        </tr>
                        </tbody>
                    </table>

                    <div class="summary-foot">
                        <div>Signature of Contractor Representative</div>
                        <div>CHI IN Charge</div>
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
        const reportMarkup = document.getElementById('machineSummaryPrintFrame').innerHTML;
        const printWindow = window.open('', '_blank');

        if (!printWindow) {
            window.print();
            return;
        }

        printWindow.document.write(`
            <html>
                <head>
                    <title>Print Machine Summary</title>
                    <style>
                        @page { margin: 6mm; }
                        body { font-family: Arial, Helvetica, sans-serif; color: #111; margin: 0; }
                        .summary-sheet { border: 1px solid #111; padding: 6px 6px 10px; }
                        .sheet-heading { text-align: center; font-weight: 700; font-size: 14px; margin-bottom: 3px; }
                        .sheet-tag { text-align: center; margin-bottom: 4px; }
                        .sheet-tag span { display: inline-block; border: 1px solid #111; padding: 2px 12px; font-size: 12px; font-weight: 700; }
                        .line-desc { text-align: center; font-size: 11px; font-weight: 700; margin-bottom: 4px; border-bottom: 1px solid #aaa; padding-bottom: 2px; }
                        .meta { display: flex; justify-content: center; gap: 8px; flex-wrap: wrap; align-items: center; font-size: 10px; font-weight: 700; margin: 4px 0 6px; }
                        .meta-value { display: inline-block; min-width: 70px; text-align: center; border-bottom: 1px solid #444; padding: 0 2px 1px; }
                        .summary-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
                        .summary-table thead { display: table-header-group; }
                        .summary-table tbody { display: table-row-group; }
                        .summary-table th, .summary-table td { border: 1px solid #222; text-align: center; vertical-align: middle; font-size: 10px; line-height: 1.08; padding: 3px; word-break: break-word; }
                        .summary-table th { background: #f3f3f3; font-weight: 700; }
                        .summary-table td.label { text-align: right; padding-right: 8px; font-weight: 700; }
                        .summary-table tr { break-inside: avoid; page-break-inside: avoid; }
                        .summary-foot { margin-top: 12px; display: flex; justify-content: space-around; gap: 20px; font-size: 13px; font-weight: 700; text-align: center; }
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
