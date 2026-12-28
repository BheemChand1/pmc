<?php
session_save_path('/tmp');
session_start();

if (!isset($_SESSION['userId']) || empty($_SESSION['userId'])) {
    header('Location: ../login.php');
    exit();
}

require_once __DIR__ . '/../config.php';

$stationId = isset($_SESSION['stationId']) ? (int)$_SESSION['stationId'] : 0;
$stationName = $_SESSION['stationName'] ?? 'N/A';
$zoneName = 'SOUTH CENTRAL RAILWAY';
$divisionName = 'N/A';
$contractorName = 'N/A';

$fromDate = isset($_GET['from_date']) ? trim((string)$_GET['from_date']) : date('Y-m-d');
$toDate = isset($_GET['to_date']) ? trim((string)$_GET['to_date']) : date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
    $fromDate = date('Y-m-d');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
    $toDate = date('Y-m-d');
}
if ($fromDate > $toDate) {
    $swap = $fromDate;
    $fromDate = $toDate;
    $toDate = $swap;
}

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

$shiftColumns = [
    1 => ['id' => 0, 'name' => 'Shift 1'],
    2 => ['id' => 0, 'name' => 'Shift 2'],
    3 => ['id' => 0, 'name' => 'Shift 3'],
];

$machineRows = [];
$dailyMap = [];
$auditorMap = [];
$dayTokens = [];
$targetMap = [];

if ($stationId > 0) {
    $shiftStmt = $conn->prepare('SELECT id, shift_name FROM pmc_machine_shift WHERE station_id = ? ORDER BY id ASC, shift_name ASC LIMIT 3');
    if ($shiftStmt) {
        $shiftStmt->bind_param('i', $stationId);
        $shiftStmt->execute();
        $shiftRes = $shiftStmt->get_result();
        $slot = 1;
        while ($shiftRes && ($shiftRow = $shiftRes->fetch_assoc()) && $slot <= 3) {
            $shiftColumns[$slot] = [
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

    $dailyStmt = $conn->prepare('SELECT report_date, machine_id, shift_id, used_status, remarks, token_id, auditor_name FROM pmc_machine_report_daily WHERE station_id = ? AND report_date BETWEEN ? AND ? ORDER BY report_date ASC, machine_id ASC, shift_id ASC');
    if ($dailyStmt) {
        $dailyStmt->bind_param('iss', $stationId, $fromDate, $toDate);
        $dailyStmt->execute();
        $dailyRes = $dailyStmt->get_result();
        while ($dailyRes && ($dailyRow = $dailyRes->fetch_assoc())) {
            $reportDateKey = (string)($dailyRow['report_date'] ?? '');
            $machineId = (int)($dailyRow['machine_id'] ?? 0);
            $shiftId = (int)($dailyRow['shift_id'] ?? 0);
            if ($reportDateKey === '' || $machineId <= 0 || $shiftId <= 0) {
                continue;
            }

            $tokenId = trim((string)($dailyRow['token_id'] ?? ''));
            if ($tokenId === '') {
                $tokenId = 'N/A';
            }

            $auditorNameRow = trim((string)($dailyRow['auditor_name'] ?? ''));

            if (!isset($dailyMap[$reportDateKey])) {
                $dailyMap[$reportDateKey] = [];
            }
            if (!isset($dailyMap[$reportDateKey][$tokenId])) {
                $dailyMap[$reportDateKey][$tokenId] = [];
            }
            if (!isset($dailyMap[$reportDateKey][$tokenId][$machineId])) {
                $dailyMap[$reportDateKey][$tokenId][$machineId] = ['remarks' => ''];
            }

            if ($auditorNameRow !== '') {
                if (!isset($auditorMap[$reportDateKey])) {
                    $auditorMap[$reportDateKey] = [];
                }
                if (!isset($auditorMap[$reportDateKey][$tokenId])) {
                    $auditorMap[$reportDateKey][$tokenId] = [];
                }
                if (!isset($auditorMap[$reportDateKey][$tokenId][$shiftId])) {
                    $auditorMap[$reportDateKey][$tokenId][$shiftId] = $auditorNameRow;
                }
            }

            $dailyMap[$reportDateKey][$tokenId][$machineId][$shiftId] = strtoupper((string)($dailyRow['used_status'] ?? 'N')) === 'Y' ? 'Y' : 'N';

            $remarks = trim((string)($dailyRow['remarks'] ?? ''));
            if ($remarks !== '') {
                $dailyMap[$reportDateKey][$tokenId][$machineId]['remarks'] = $remarks;
            }

            if (!isset($dayTokens[$reportDateKey])) {
                $dayTokens[$reportDateKey] = [];
            }
            if (!in_array($tokenId, $dayTokens[$reportDateKey], true)) {
                $dayTokens[$reportDateKey][] = $tokenId;
            }
        }
        $dailyStmt->close();
    }

    $monthStartFrom = date('Y-m-01', strtotime($fromDate));
    $monthStartTo = date('Y-m-01', strtotime($toDate));
    $targetStmt = $conn->prepare('SELECT target_month, machine_id, shift_id, nominated_area FROM pmc_machine_target_monthly WHERE station_id = ? AND target_month <= ? ORDER BY target_month DESC, updated_at DESC, id DESC');
    if ($targetStmt) {
        $targetStmt->bind_param('is', $stationId, $monthStartTo);
        $targetStmt->execute();
        $targetRes = $targetStmt->get_result();
        $targetRows = [];
        while ($targetRes && ($targetRow = $targetRes->fetch_assoc())) {
            $targetRows[] = [
                'target_month' => (string)($targetRow['target_month'] ?? ''),
                'machine_id' => (int)($targetRow['machine_id'] ?? 0),
                'shift_id' => (int)($targetRow['shift_id'] ?? 0),
                'nominated_area' => strtoupper((string)($targetRow['nominated_area'] ?? 'N')) === 'Y' ? 'Y' : 'N',
            ];
        }
        $targetStmt->close();
    }
}

$auditorName = trim((string)($_SESSION['name'] ?? ($_SESSION['username'] ?? '')));
if ($auditorName === '') {
    $auditorName = 'N/A';
}

$daySheets = [];
$fromTs = strtotime($fromDate);
$toTs = strtotime($toDate);
$targetMapCache = [];
for ($ts = $fromTs; $ts <= $toTs; $ts += 86400) {
    $reportDate = date('Y-m-d', $ts);
    $monthKey = date('Y-m-01', $ts);

    if (!isset($targetMapCache[$monthKey])) {
        $effectiveTargetMap = [];
        foreach ($targetRows ?? [] as $targetRow) {
            $targetMonthKey = (string)($targetRow['target_month'] ?? '');
            if ($targetMonthKey === '' || $targetMonthKey > $monthKey) {
                continue;
            }
            $machineId = (int)($targetRow['machine_id'] ?? 0);
            $shiftId = (int)($targetRow['shift_id'] ?? 0);
            if ($machineId <= 0 || $shiftId <= 0) {
                continue;
            }
            $lookupKey = $machineId . '|' . $shiftId;
            if (!isset($effectiveTargetMap[$lookupKey])) {
                $effectiveTargetMap[$lookupKey] = (string)($targetRow['nominated_area'] ?? 'N');
            }
        }
        $targetMapCache[$monthKey] = $effectiveTargetMap;
    }

    $monthTargetMap = $targetMapCache[$monthKey];

    $tokenList = $dayTokens[$reportDate] ?? ['N/A'];
    if (empty($tokenList)) {
        $tokenList = ['N/A'];
    }

    foreach ($tokenList as $tokenId) {
        $sheetRows = [];
        $usedCount = 0;
        $totalSlots = 0;
        $sheetAuditors = [1 => $auditorName, 2 => $auditorName, 3 => $auditorName];

        for ($slot = 1; $slot <= 3; $slot++) {
            $shiftId = (int)($shiftColumns[$slot]['id'] ?? 0);
            if ($shiftId <= 0) {
                $sheetAuditors[$slot] = 'N/A';
                continue;
            }

            $auditorNameRow = trim((string)($auditorMap[$reportDate][$tokenId][$shiftId] ?? ''));
            if ($auditorNameRow !== '') {
                $sheetAuditors[$slot] = $auditorNameRow;
            }
        }

        foreach ($machineRows as $machineBaseRow) {
            $machineId = (int)($machineBaseRow['id'] ?? 0);
            $sheetRow = [
                'machine_no' => (string)($machineBaseRow['machine_no'] ?? ''),
                'name' => (string)($machineBaseRow['name'] ?? ''),
                'shift_1' => '-',
                'shift_2' => '-',
                'shift_3' => '-',
                'used_1' => 'N',
                'used_2' => 'N',
                'used_3' => 'N',
                'remarks' => '',
            ];

            for ($slot = 1; $slot <= 3; $slot++) {
                $shiftId = (int)($shiftColumns[$slot]['id'] ?? 0);
                if ($shiftId <= 0) {
                    $sheetRow['shift_' . $slot] = '-';
                    $sheetRow['used_' . $slot] = '-';
                    continue;
                }

                $totalSlots++;

                $lookupKey = $machineId . '|' . $shiftId;
                if (isset($monthTargetMap[$lookupKey])) {
                    $sheetRow['shift_' . $slot] = (string)$monthTargetMap[$lookupKey];
                }

                if (isset($dailyMap[$reportDate][$tokenId][$machineId][$shiftId])) {
                    $sheetRow['used_' . $slot] = (string)$dailyMap[$reportDate][$tokenId][$machineId][$shiftId];
                }

                $targetVal = $sheetRow['shift_' . $slot];
                $usedVal = $sheetRow['used_' . $slot];
                $isFailed = ($targetVal === 'Y' && $usedVal !== 'Y');
                if (!$isFailed) {
                    $usedCount++;
                }
            }

            if (isset($dailyMap[$reportDate][$tokenId][$machineId]['remarks'])) {
                $sheetRow['remarks'] = (string)$dailyMap[$reportDate][$tokenId][$machineId]['remarks'];
            }

            $sheetRows[] = $sheetRow;
        }

        $scorePercent = $totalSlots > 0 ? round(($usedCount / $totalSlots) * 100, 2) : 0;

        $daySheets[] = [
            'report_date' => $reportDate,
            'score_percent' => $scorePercent,
            'token_id' => (string)$tokenId,
            'rows' => $sheetRows,
        ];
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Daily Machine Report</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css" integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css" integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css" />
    <style>
        .machine-page,
        .machine-page table,
        .machine-page button,
        .machine-page input {
            font-family: Arial, Helvetica, sans-serif;
        }

        .machine-page {
            padding: 8px;
        }

        .toolbar {
            display: flex;
            justify-content: center;
            align-items: center;
            margin-bottom: 14px;
        }

        .toolbar form {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            background: #edf1f5;
            border: 1px solid #d2d8df;
            border-radius: 10px;
            padding: 10px 14px;
        }

        .toolbar label {
            font-size: 12px;
            font-weight: 700;
        }

        .toolbar input {
            height: 30px;
            border: 1px solid #bbc5d0;
            border-radius: 6px;
            padding: 3px 8px;
            font-size: 12px;
        }

        .toolbar select {
            height: 30px;
            border: 1px solid #bbc5d0;
            border-radius: 6px;
            padding: 3px 8px;
            font-size: 12px;
            background: #fff;
            min-width: 130px;
        }

        .tool-btn {
            height: 30px;
            border: 0;
            border-radius: 6px;
            background: #1f9fb7;
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            padding: 0 12px;
        }

        .sheet {
            border: 1px solid #111;
            background: #fff;
            padding: 8px 8px 14px;
            overflow-x: auto;
        }

        .sheet + .sheet {
            margin-top: 14px;
        }

        .sheet-heading {
            text-align: center;
            font-size: 14px;
            font-weight: 700;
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
            margin-bottom: 8px;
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

        .meta strong {
            font-weight: 700;
        }

        .meta-value {
            display: inline-block;
            min-width: 96px;
            text-align: center;
            border-bottom: 1px solid #444;
            line-height: 1.1;
            padding: 0 2px 1px;
        }

        .meta-value.meta-wide {
            min-width: 120px;
        }

        .score-value {
            color: inherit;
            font-weight: 700;
            padding: 0 2px;
        }

        .machine-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1280px;
            border: 1px solid #000;
        }

        .machine-table th,
        .machine-table td {
            border: 1px solid #000;
            text-align: center;
            vertical-align: middle;
            font-size: 11px;
            line-height: 1.15;
            padding: 3px 4px;
            font-weight: 600;
        }

        .machine-table th {
            background: #dbdbdb;
            font-weight: 700;
        }

        .col-sno { width: 40px; }
        .col-no { width: 90px; }
        .col-name { width: 520px; }
        .col-shift { width: 120px; }
        .col-used { width: 180px; }
        .col-remarks { width: 170px; }

        .auditor-label {
            font-weight: 700;
            text-align: center;
        }

        .auditor-name { font-weight: 700; }

        @media (max-width: 991px) {
            .line-desc,
            .meta,
            .sheet-heading {
                font-size: 11px;
            }

            .machine-table th,
            .machine-table td {
                font-size: 10px;
            }
        }

        @media print {
            .app-header,
            .app-sidebar,
            .app-footer,
            .toolbar {
                display: none !important;
            }

            body,
            .app-wrapper,
            .app-main,
            .app-content,
            .container-fluid,
            .machine-page {
                background: #fff !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            .sheet-heading {
                font-size: 16px;
            }

            .line-desc,
            .meta {
                font-size: 11px;
            }
        }
    </style>
</head>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
<div class="app-wrapper">
    <?php include 'header.php'; ?>

    <main class="app-main">
        <div class="app-content">
            <div class="container-fluid machine-page">
                <div class="toolbar">
                    <form method="GET" action="">
                        <label for="from_date">From</label>
                        <input id="from_date" type="date" name="from_date" value="<?= htmlspecialchars($fromDate); ?>">
                        <label for="to_date">Till</label>
                        <input id="to_date" type="date" name="to_date" value="<?= htmlspecialchars($toDate); ?>">
                        <button type="submit" class="tool-btn">Show</button>
                        <?php if (empty($isViewer)): ?><button type="button" class="tool-btn" onclick="window.open('machine_target.php?target_month=<?= urlencode(date('Y-m', strtotime($fromDate))); ?>', '_blank');">Machine Target</button><?php endif; ?>
                        <button type="button" class="tool-btn" onclick="window.open('machine_summary.php', '_blank');">Machine Summary</button>
                        <button type="button" class="tool-btn" onclick="openPrintPage();">Print</button>
                    </form>
                </div>

                <div id="machinePrintFrame">
                <?php foreach ($daySheets as $sheetMeta): ?>
                <?php $reportDate = (string)$sheetMeta['report_date']; ?>
                <div class="sheet">
                    <div class="sheet-tag"><span>Daily Machine Report</span></div>
                    <div class="sheet-heading"><?= htmlspecialchars(strtoupper($zoneName)); ?></div>
                    <div class="line-desc">Daily uses of type and quantity of consumables of environmental sanitation, mechanized cleaning and housekeeping contract at <?= htmlspecialchars($stationName); ?> Railway station</div>
                    <div class="meta">
                        <strong>Date :</strong> <span class="meta-value"><?= htmlspecialchars($reportDate); ?></span>
                        <strong>Division :</strong> <span class="meta-value"><?= htmlspecialchars($divisionName); ?></span>
                        <strong>Station :</strong> <span class="meta-value"><?= htmlspecialchars($stationName); ?></span>
                        <strong>Name Of Contractor :</strong> <span class="meta-value meta-wide"><?= htmlspecialchars($contractorName); ?></span>
                        <strong>Token ID :</strong> <span class="meta-value meta-wide"><?= htmlspecialchars((string)($sheetMeta['token_id'] ?? '')); ?></span>
                        <strong>Total Score Obtained :</strong> <span class="meta-value score-value"><?= htmlspecialchars(number_format((float)$sheetMeta['score_percent'], 2)); ?>%</span>
                    </div>

                    <table class="machine-table" aria-label="Daily machine report table">
                        <thead>
                        <tr>
                            <th class="col-sno" rowspan="3">S.No</th>
                            <th class="col-no" rowspan="3">Machine No</th>
                            <th class="col-name" rowspan="3">Name of Machines</th>
                            <th class="col-shift" colspan="3">Nomonated Work Area for Each Machine</th>
                            <th class="col-used" colspan="3">Used During The Shift</th>
                            <th class="col-remarks" rowspan="3">Remarks</th>
                        </tr>
                        <tr>
                            <th class="col-shift"><?= htmlspecialchars((string)$shiftColumns[1]['name']); ?></th>
                            <th class="col-shift"><?= htmlspecialchars((string)$shiftColumns[2]['name']); ?></th>
                            <th class="col-shift"><?= htmlspecialchars((string)$shiftColumns[3]['name']); ?></th>
                            <th class="col-used"><?= htmlspecialchars((string)$shiftColumns[1]['name']); ?></th>
                            <th class="col-used"><?= htmlspecialchars((string)$shiftColumns[2]['name']); ?></th>
                            <th class="col-used"><?= htmlspecialchars((string)$shiftColumns[3]['name']); ?></th>
                        </tr>
                        <tr>
                            <th> </th>
                            <th> </th>
                            <th> </th>
                            <th>Work Done (Y/N)</th>
                            <th>Work Done (Y/N)</th>
                            <th>Work Done (Y/N)</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach (($sheetMeta['rows'] ?? []) as $idx => $row): ?>
                            <tr>
                                <td><?= (int)($idx + 1); ?></td>
                                <td><?= htmlspecialchars($row['machine_no']); ?></td>
                                <td><?= htmlspecialchars($row['name']); ?></td>
                                <td><?= htmlspecialchars($row['shift_1']); ?></td>
                                <td><?= htmlspecialchars($row['shift_2']); ?></td>
                                <td><?= htmlspecialchars($row['shift_3']); ?></td>
                                <td><?= htmlspecialchars($row['used_1']); ?></td>
                                <td><?= htmlspecialchars($row['used_2']); ?></td>
                                <td><?= htmlspecialchars($row['used_3']); ?></td>
                                <td><?= htmlspecialchars((string)($row['remarks'] ?? '')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr>
                            <td colspan="6" class="auditor-label">Name Of Auditor</td>
                            <td class="auditor-name"><?= htmlspecialchars((string)($sheetAuditors[1] ?? 'N/A')); ?></td>
                            <td class="auditor-name"><?= htmlspecialchars((string)($sheetAuditors[2] ?? 'N/A')); ?></td>
                            <td class="auditor-name"><?= htmlspecialchars((string)($sheetAuditors[3] ?? 'N/A')); ?></td>
                            <td></td>
                        </tr>
                        <tr>
                            <td colspan="6" class="auditor-label">Signature of On DUTY SUPERVISOR</td>
                            <td></td>
                            <td></td>
                            <td></td>
                            <td></td>
                        </tr>
                        </tbody>
                    </table>
                </div>
                <?php endforeach; ?>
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
        const reportMarkup = document.getElementById('machinePrintFrame').innerHTML;
        const printWindow = window.open('', '_blank');

        if (!printWindow) {
            window.print();
            return;
        }

        printWindow.document.write(`
            <html>
                <head>
                    <title>Print Daily Machine Report</title>
                    <style>
                        @page { margin: 6mm; }
                        body { font-family: Arial, Helvetica, sans-serif; color: #111; margin: 0; }
                        .sheet { border: 1px solid #111; padding: 6px 6px 10px; margin: 0; break-after: page; page-break-after: always; }
                        .sheet:last-child { break-after: auto; page-break-after: auto; }
                        .sheet-tag { text-align: center; margin-bottom: 4px; }
                        .sheet-tag span { display: inline-block; border: 1px solid #111; padding: 2px 12px; font-size: 12px; font-weight: 700; }
                        .sheet-heading { text-align: center; font-weight: 700; font-size: 14px; margin-bottom: 3px; }
                        .line-desc { text-align: center; font-size: 11px; font-weight: 700; margin-bottom: 4px; border-bottom: 1px solid #aaa; padding-bottom: 2px; }
                        .meta { display: flex; justify-content: center; gap: 8px; flex-wrap: wrap; align-items: center; font-size: 10px; font-weight: 700; margin: 4px 0 6px; }
                        .meta-value { display: inline-block; min-width: 70px; text-align: center; border-bottom: 1px solid #444; padding: 0 2px 1px; }
                        .meta-value.meta-wide { min-width: 90px; }
                        .machine-table { width: 100%; min-width: 0; border-collapse: collapse; table-layout: fixed; }
                        .machine-table thead { display: table-header-group; }
                        .machine-table tbody { display: table-row-group; }
                        .machine-table th, .machine-table td { border: 1px solid #000; text-align: center; vertical-align: middle; font-size: 10px; line-height: 1.08; padding: 2px 3px; font-weight: 600; word-break: break-word; }
                        .machine-table th { background: #dbdbdb; font-weight: 700; }
                        .total-row td, .grand-total td { background: #f3f3f3; font-weight: 700; }
                        .auditor-label, .auditor-name { font-weight: 700; }
                        .machine-table tr { break-inside: avoid; page-break-inside: avoid; }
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
