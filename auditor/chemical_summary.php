<?php
session_save_path('/tmp');
session_start();

if (!isset($_SESSION['userId']) || empty($_SESSION['userId'])) {
    header('Location: ../login.php');
    exit();
}

require_once __DIR__ . '/../config.php';

$stationId = isset($_SESSION['stationId']) ? (int)$_SESSION['stationId'] : 0;
$selectedMonth = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n');
$selectedYear = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');

if ($selectedMonth < 1 || $selectedMonth > 12) {
    $selectedMonth = (int)date('n');
}
if ($selectedYear < 2000 || $selectedYear > 2100) {
    $selectedYear = (int)date('Y');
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

$stationName = isset($_SESSION['stationName']) ? trim((string)$_SESSION['stationName']) : 'Unknown Station';
$zoneName = 'SOUTH CENTRAL RAILWAY';
$divisionName = 'N/A';
$contractorName = 'N/A';

$shiftColumns = [
    1 => ['id' => 1, 'name' => 'Shift 1'],
    2 => ['id' => 2, 'name' => 'Shift 2'],
    3 => ['id' => 3, 'name' => 'Shift 3'],
];

if ($stationId > 0) {
    $stationStmt = $conn->prepare('SELECT st.station_name, dv.division_name, z.zone_name FROM pmc_station st LEFT JOIN pmc_division dv ON st.division_id = dv.division_id LEFT JOIN pmc_zone z ON dv.zone_id = z.zone_id WHERE st.station_id = ? LIMIT 1');
    if ($stationStmt) {
        $stationStmt->bind_param('i', $stationId);
        $stationStmt->execute();
        $stationRes = $stationStmt->get_result();
        $stationRow = $stationRes ? $stationRes->fetch_assoc() : null;
        $stationStmt->close();

        if ($stationRow) {
            if (trim((string)($stationRow['station_name'] ?? '')) !== '') {
                $stationName = (string)$stationRow['station_name'];
            }
            if (trim((string)($stationRow['division_name'] ?? '')) !== '') {
                $divisionName = (string)$stationRow['division_name'];
            }
            if (trim((string)($stationRow['zone_name'] ?? '')) !== '') {
                $zoneName = (string)$stationRow['zone_name'];
            }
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

    $shiftStmt = $conn->prepare('SELECT id, name FROM pmc_chemical_shift WHERE station_id = ? ORDER BY id ASC LIMIT 3');
    if ($shiftStmt) {
        $shiftStmt->bind_param('i', $stationId);
        $shiftStmt->execute();
        $shiftRes = $shiftStmt->get_result();
        $shiftColumns = [];
        $slot = 1;
        while ($shiftRes && ($shiftRow = $shiftRes->fetch_assoc()) && $slot <= 3) {
            $shiftColumns[$slot] = [
                'id' => (int)$shiftRow['id'],
                'name' => trim((string)$shiftRow['name']) !== '' ? (string)$shiftRow['name'] : ('Shift ' . $slot),
            ];
            $slot++;
        }
        $shiftStmt->close();

        while ($slot <= 3) {
            $shiftColumns[$slot] = ['id' => 0, 'name' => 'Shift ' . $slot];
            $slot++;
        }
    }
}

$validShiftIds = [];
$shiftIdToSlot = [];
for ($slot = 1; $slot <= 3; $slot++) {
    $shiftId = (int)$shiftColumns[$slot]['id'];
    if ($shiftId > 0) {
        $validShiftIds[$slot] = $shiftId;
        $shiftIdToSlot[$shiftId] = $slot;
    }
}

$materialRows = [];
if ($stationId > 0 && !empty($validShiftIds)) {
    $placeholders = implode(',', array_fill(0, count($validShiftIds), '?'));
    $types = str_repeat('i', count($validShiftIds));
    $sql = "SELECT DISTINCT cp.id, cp.description_of_material, cp.units
            FROM pmc_chemical_parameters cp
            INNER JOIN pmc_chemical_shift_parameters csp ON csp.chemical_parameter_id = cp.id
            WHERE csp.shift_id IN ($placeholders)
            ORDER BY cp.id ASC";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $params = array_values($validShiftIds);
        $bind = [$types];
        foreach ($params as $k => $v) {
            $bind[] = &$params[$k];
        }
        call_user_func_array([$stmt, 'bind_param'], $bind);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($result && ($row = $result->fetch_assoc())) {
            $materialRows[] = [
                'id' => (int)$row['id'],
                'description_of_material' => (string)$row['description_of_material'],
                'units' => trim((string)($row['units'] ?? '')) !== '' ? (string)$row['units'] : 'Ltrs / Kgs',
            ];
        }
        $stmt->close();
    }
}

if (empty($materialRows)) {
    $fallbackResult = $conn->query('SELECT id, description_of_material, units FROM pmc_chemical_parameters ORDER BY id ASC');
    if ($fallbackResult) {
        while ($row = $fallbackResult->fetch_assoc()) {
            $materialRows[] = [
                'id' => (int)$row['id'],
                'description_of_material' => (string)$row['description_of_material'],
                'units' => trim((string)($row['units'] ?? '')) !== '' ? (string)$row['units'] : 'Ltrs / Kgs',
            ];
        }
    }
}

$targetMap = [];
if ($stationId > 0) {
    $targetStmt = $conn->prepare('SELECT chemical_parameter_id, monthly_target, penalty FROM pmc_chemical_target WHERE station_id = ? AND target_year = ? AND target_month = ?');
    if ($targetStmt) {
        $targetStmt->bind_param('iii', $stationId, $selectedYear, $selectedMonth);
        $targetStmt->execute();
        $targetRes = $targetStmt->get_result();
        while ($targetRes && ($targetRow = $targetRes->fetch_assoc())) {
            $targetMap[(int)$targetRow['chemical_parameter_id']] = [
                'monthly_target' => (float)($targetRow['monthly_target'] ?? 0),
                'penalty' => (float)($targetRow['penalty'] ?? 0),
            ];
        }
        $targetStmt->close();
    }
}

$usedMap = [];
if ($stationId > 0) {
    $usedStmt = $conn->prepare('SELECT chemical_parameter_id, shift_id, SUM(quantity_used) AS qty FROM pmc_chemical_report WHERE station_id = ? AND MONTH(report_date) = ? AND YEAR(report_date) = ? GROUP BY chemical_parameter_id, shift_id');
    if ($usedStmt) {
        $usedStmt->bind_param('iii', $stationId, $selectedMonth, $selectedYear);
        $usedStmt->execute();
        $usedRes = $usedStmt->get_result();
        while ($usedRes && ($usedRow = $usedRes->fetch_assoc())) {
            $parameterId = (int)$usedRow['chemical_parameter_id'];
            $shiftId = (int)$usedRow['shift_id'];
            $slot = isset($shiftIdToSlot[$shiftId]) ? (int)$shiftIdToSlot[$shiftId] : 0;
            if ($slot > 0) {
                $usedMap[$parameterId][$slot] = (float)($usedRow['qty'] ?? 0);
            }
        }
        $usedStmt->close();
    }
}

$monthlyScore = 0.0;
$scoreCount = 0;
foreach ($materialRows as $material) {
    $parameterId = (int)($material['id'] ?? 0);
    $targetQty = isset($targetMap[$parameterId]['monthly_target']) ? (float)$targetMap[$parameterId]['monthly_target'] : 0.0;
    $shift1Qty = isset($usedMap[$parameterId][1]) ? (float)$usedMap[$parameterId][1] : 0.0;
    $shift2Qty = isset($usedMap[$parameterId][2]) ? (float)$usedMap[$parameterId][2] : 0.0;
    $shift3Qty = isset($usedMap[$parameterId][3]) ? (float)$usedMap[$parameterId][3] : 0.0;
    $totalQty = $shift1Qty + $shift2Qty + $shift3Qty;

    if ($targetQty > 0) {
        $achievedPercent = ($totalQty / $targetQty) * 100;
        if ($achievedPercent > 100) {
            $achievedPercent = 100;
        }
        $monthlyScore += $achievedPercent;
        $scoreCount++;
    }
}
if ($scoreCount > 0) {
    $monthlyScore = $monthlyScore / $scoreCount;
} else {
    $monthlyScore = 0;
}

// compute total penalty for the selected month as (shortfall * penalty_per_unit)
$totalPenalty = 0.0;
foreach ($materialRows as $material) {
    $pid = (int)($material['id'] ?? 0);
    $penaltyPerUnit = isset($targetMap[$pid]['penalty']) ? (float)$targetMap[$pid]['penalty'] : 0.0;
    $targetQty = isset($targetMap[$pid]['monthly_target']) ? (float)$targetMap[$pid]['monthly_target'] : 0.0;
    $shift1Qty = isset($usedMap[$pid][1]) ? (float)$usedMap[$pid][1] : 0.0;
    $shift2Qty = isset($usedMap[$pid][2]) ? (float)$usedMap[$pid][2] : 0.0;
    $shift3Qty = isset($usedMap[$pid][3]) ? (float)$usedMap[$pid][3] : 0.0;
    $totalQty = $shift1Qty + $shift2Qty + $shift3Qty;
    $shortfall = $targetQty - $totalQty;
    if ($shortfall > 0 && $penaltyPerUnit > 0) {
        $totalPenalty += $shortfall * $penaltyPerUnit;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Chemical Summary</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css" integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css" integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css" />
    <style>
        .summary-page,
        .summary-page table,
        .summary-page input,
        .summary-page button,
        .summary-page select {
            font-family: Arial, Helvetica, sans-serif;
        }

        .summary-page {
            padding: 10px;
        }

        .summary-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 8px;
        }

        .summary-left,
        .summary-right {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .summary-toolbar select {
            height: 32px;
            min-width: 150px;
            border: 1px solid #bbc5d0;
            border-radius: 6px;
            padding: 3px 8px;
            font-size: 12px;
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

        .sheet-subtitle {
            text-align: center;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 6px;
            border-bottom: 1px solid #aaa;
            padding-bottom: 3px;
        }

        .sheet-meta {
            display: flex;
            justify-content: center;
            gap: 12px;
            flex-wrap: wrap;
            margin: 6px 0 10px;
            font-size: 12px;
            font-weight: 700;
        }

        .sheet-meta-item {
            border-bottom: 1px solid #444;
            padding: 0 2px 2px;
        }

        .summary-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .summary-table th,
        .summary-table td {
            border: 1px solid #222;
            font-size: 12px;
            line-height: 1.15;
            padding: 2px 4px;
            text-align: center;
            vertical-align: middle;
            word-break: break-word;
        }

        .summary-table th {
            background: #f3f3f3;
            font-weight: 700;
        }

        .summary-table .col-sno { width: 3%; }
        .summary-table .col-desc { width: 35%; }
        .summary-table .col-target { width: 7%; }
        .summary-table .col-unit { width: 7%; }
        .summary-table .col-penalty { width: 6%; }
        .summary-table .col-shift { width: 6%; }
        .summary-table .col-total { width: 7%; }
        .summary-table .col-diff { width: 6%; }
        .summary-table .col-ach { width: 6%; }
        .summary-table .col-def { width: 6%; }

        .summary-table .desc-cell {
            text-align: center;
            font-weight: 700;
        }

        .signature-footer {
            margin-top: 26px;
            display: flex;
            justify-content: space-around;
            font-size: 20px;
            font-weight: 700;
        }

        .signature-line {
            margin-top: 24px;
            text-align: center;
            width: 220px;
            border-top: 1px solid #222;
            margin-left: auto;
            margin-right: auto;
            padding-top: 4px;
        }

        @media (max-width: 991px) {
            .summary-page {
                padding: 8px;
            }

            .summary-table th,
            .summary-table td,
            .sheet-meta,
            .sheet-subtitle {
                font-size: 10px;
            }

            .signature-footer {
                font-size: 14px;
            }
        }

        @media print {
            .summary-toolbar,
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

            .summary-sheet {
                border: 0;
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
                    <div class="summary-left">
                        <button class="summary-btn" type="button" onclick="window.location.href='chemical_report.php'">&larr; Back</button>
                        <button class="summary-btn" type="button" onclick="openPrintPage()">Print All</button>
                    </div>

                    <form class="summary-right" method="GET">
                        <select name="month" aria-label="Select month">
                            <?php foreach ($monthNames as $monthNumber => $monthLabel): ?>
                                <option value="<?= (int)$monthNumber; ?>" <?= $selectedMonth === (int)$monthNumber ? 'selected' : ''; ?>>
                                    <?= htmlspecialchars($monthLabel); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <select name="year" aria-label="Select year">
                            <?php for ($year = date('Y') - 2; $year <= date('Y') + 2; $year++): ?>
                                <option value="<?= (int)$year; ?>" <?= $selectedYear === (int)$year ? 'selected' : ''; ?>>
                                    <?= (int)$year; ?>
                                </option>
                            <?php endfor; ?>
                        </select>

                        <button class="summary-btn go" type="submit">GO</button>
                    </form>
                </div>

                <div id="chemicalSummaryPrintFrame">
                <div class="summary-sheet">
                    <div class="sheet-heading"><?= htmlspecialchars($zoneName); ?></div>
                    <div class="sheet-tag"><span>PMC - Equipments,Consumables &amp; Chemical</span></div>
                    <div class="sheet-subtitle">Daily uses of type and quantity of consumables of environmental sanitation, mechanized cleaning and housekeeping contract at <?= htmlspecialchars($stationName); ?> Railway station</div>

                    <div class="sheet-meta">
                        <div class="sheet-meta-item">Month : <?= htmlspecialchars($monthNames[$selectedMonth] . ' - ' . $selectedYear); ?></div>
                        <div class="sheet-meta-item">Division : <?= htmlspecialchars($divisionName); ?></div>
                        <div class="sheet-meta-item">Station : <?= htmlspecialchars($stationName); ?></div>
                        <div class="sheet-meta-item">Name Of Contractor: <?= htmlspecialchars($contractorName); ?></div>
                        <div class="sheet-meta-item">Monthly Score : <?= htmlspecialchars(number_format($monthlyScore, 2, '.', '')); ?>%</div>
                        <div class="sheet-meta-item">Total Penalty : <?= htmlspecialchars(rtrim(rtrim(number_format($totalPenalty, 2, '.', ''), '0'), '.')); ?></div>
                    </div>

                    <table class="summary-table" aria-label="Chemical summary table">
                        <thead>
                        <tr>
                            <th rowspan="2" class="col-sno">S.No</th>
                            <th rowspan="2" class="col-desc">Description Of Material</th>
                            <th rowspan="2" class="col-target">Target</th>
                            <th rowspan="2" class="col-unit">Units</th>
                            <th rowspan="2" class="col-penalty">Penalty</th>
                            <th colspan="3">Quantity Used</th>
                            <th rowspan="2" class="col-total">Total Qty</th>
                            <th rowspan="2" class="col-diff">Difference</th>
                            <th rowspan="2" class="col-ach">Achieved</th>
                            <th rowspan="2" class="col-def">Deficit</th>
                        </tr>
                        <tr>
                            <th class="col-shift"><?= htmlspecialchars($shiftColumns[1]['name']); ?></th>
                            <th class="col-shift"><?= htmlspecialchars($shiftColumns[2]['name']); ?></th>
                            <th class="col-shift"><?= htmlspecialchars($shiftColumns[3]['name']); ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($materialRows as $index => $material): ?>
                            <?php
                            $parameterId = (int)($material['id'] ?? 0);
                            $targetQty = isset($targetMap[$parameterId]['monthly_target']) ? (float)$targetMap[$parameterId]['monthly_target'] : 0.0;
                            $penaltyVal = isset($targetMap[$parameterId]['penalty']) ? (float)$targetMap[$parameterId]['penalty'] : 0.0;
                            $shift1Qty = isset($usedMap[$parameterId][1]) ? (float)$usedMap[$parameterId][1] : 0.0;
                            $shift2Qty = isset($usedMap[$parameterId][2]) ? (float)$usedMap[$parameterId][2] : 0.0;
                            $shift3Qty = isset($usedMap[$parameterId][3]) ? (float)$usedMap[$parameterId][3] : 0.0;
                            $totalQty = $shift1Qty + $shift2Qty + $shift3Qty;
                            $difference = $targetQty - $totalQty;

                            if ($targetQty > 0) {
                                $achievedPercent = ($totalQty / $targetQty) * 100;
                                if ($achievedPercent > 100) {
                                    $achievedPercent = 100;
                                }
                                $deficitPercent = (($targetQty - $totalQty) / $targetQty) * 100;
                            } else {
                                $achievedPercent = 0;
                                $deficitPercent = 0;
                            }
                            ?>
                            <tr>
                                <td><?= $index + 1; ?></td>
                                <td class="desc-cell"><?= htmlspecialchars((string)$material['description_of_material']); ?></td>
                                <td><?= htmlspecialchars(rtrim(rtrim(number_format($targetQty, 2, '.', ''), '0'), '.')); ?></td>
                                <td><?= htmlspecialchars((string)$material['units']); ?></td>
                                <td><?= htmlspecialchars(rtrim(rtrim(number_format($penaltyVal, 2, '.', ''), '0'), '.')); ?></td>
                                <td><?= htmlspecialchars(rtrim(rtrim(number_format($shift1Qty, 2, '.', ''), '0'), '.')); ?></td>
                                <td><?= htmlspecialchars(rtrim(rtrim(number_format($shift2Qty, 2, '.', ''), '0'), '.')); ?></td>
                                <td><?= htmlspecialchars(rtrim(rtrim(number_format($shift3Qty, 2, '.', ''), '0'), '.')); ?></td>
                                <td><?= htmlspecialchars(rtrim(rtrim(number_format($totalQty, 2, '.', ''), '0'), '.')); ?></td>
                                <td><?= htmlspecialchars(rtrim(rtrim(number_format($difference, 2, '.', ''), '0'), '.')); ?></td>
                                <td><?= htmlspecialchars(number_format($achievedPercent, 2, '.', '')); ?>%</td>
                                <td><?= htmlspecialchars(number_format($deficitPercent, 2, '.', '')); ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>

                    <div class="signature-footer">
                        <div>
                            <div>Signature of Contractor Representative</div>
                            <div class="signature-line"></div>
                        </div>
                        <div>
                            <div>CHI IN Charge</div>
                            <div class="signature-line"></div>
                        </div>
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
        const reportMarkup = document.getElementById('chemicalSummaryPrintFrame').innerHTML;
        const printWindow = window.open('', '_blank');

        if (!printWindow) {
            window.print();
            return;
        }

        printWindow.document.write(`
            <html>
                <head>
                    <title>Print Chemical Summary</title>
                    <style>
                        @page { margin: 6mm; }
                        body { font-family: Arial, Helvetica, sans-serif; color: #111; margin: 0; }
                        .summary-sheet { border: 1px solid #111; padding: 6px 6px 10px; }
                        .sheet-heading { text-align: center; font-weight: 700; font-size: 14px; margin-bottom: 3px; }
                        .sheet-tag { text-align: center; margin-bottom: 4px; }
                        .sheet-tag span { display: inline-block; border: 1px solid #111; padding: 2px 12px; font-size: 12px; font-weight: 700; }
                        .sheet-subtitle { text-align: center; font-size: 11px; font-weight: 700; margin-bottom: 4px; border-bottom: 1px solid #aaa; padding-bottom: 2px; }
                        .sheet-meta { display: flex; justify-content: center; gap: 8px; flex-wrap: wrap; margin: 4px 0 6px; font-size: 10px; font-weight: 700; }
                        .sheet-meta-item { border-bottom: 1px solid #444; padding: 0 2px 1px; }
                        .summary-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
                        .summary-table thead { display: table-header-group; }
                        .summary-table tbody { display: table-row-group; }
                        .summary-table th, .summary-table td { border: 1px solid #222; font-size: 10px; line-height: 1.08; padding: 2px 3px; text-align: center; vertical-align: middle; word-break: break-word; }
                        .summary-table th { background: #f3f3f3; font-weight: 700; }
                        .summary-table .col-sno { width: 3%; }
                        .summary-table .col-desc { width: 35%; }
                        .summary-table .col-target, .summary-table .col-unit { width: 7%; }
                        .summary-table .col-penalty { width: 6%; }
                        .summary-table .col-shift { width: 6%; }
                        .summary-table .col-total, .summary-table .col-diff, .summary-table .col-ach, .summary-table .col-def { width: 6%; }
                        .desc-cell { text-align: center; font-weight: 700; }
                        .signature-footer { margin-top: 12px; display: flex; justify-content: space-around; font-size: 13px; font-weight: 700; }
                        .signature-line { margin-top: 12px; text-align: center; width: 180px; border-top: 1px solid #222; padding-top: 3px; }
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
