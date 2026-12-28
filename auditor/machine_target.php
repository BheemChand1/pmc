<?php
session_save_path('/tmp');
session_start();

if (!isset($_SESSION['userId']) || empty($_SESSION['userId'])) {
    header('Location: ../login.php');
    exit();
}

require_once __DIR__ . '/../config.php';

$stationId = isset($_SESSION['stationId']) ? (int)$_SESSION['stationId'] : 0;
$stationName = 'N/A';
$zoneName = 'SOUTH CENTRAL RAILWAY';
$divisionName = 'N/A';
$messages = [
    'success' => '',
    'error' => '',
];

$targetMonth = isset($_REQUEST['target_month']) ? trim((string)$_REQUEST['target_month']) : date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $targetMonth)) {
    $targetMonth = date('Y-m');
}

$targetDate = $targetMonth . '-01';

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

}

$shiftColumns = [
    1 => ['id' => 0, 'name' => '1st Shift'],
    2 => ['id' => 0, 'name' => '2nd Shift'],
    3 => ['id' => 0, 'name' => '3rd Shift'],
];

$machineRows = [];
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
                'name' => trim((string)($shiftRow['shift_name'] ?? '')) !== '' ? (string)$shiftRow['shift_name'] : ($slot . ' Shift'),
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
        while ($machineRes && ($row = $machineRes->fetch_assoc())) {
            $machineRows[] = [
                'id' => (int)($row['id'] ?? 0),
                'machine_no' => (string)($row['machine_no'] ?? ''),
                'name' => (string)($row['machine_name'] ?? ''),
                'penalty' => 0,
                'shift_1' => 'N',
                'shift_2' => 'N',
                'shift_3' => 'N',
            ];
        }
        $machineStmt->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_target']) && $stationId > 0) {
    $postedMonth = isset($_POST['target_month']) ? trim((string)$_POST['target_month']) : $targetMonth;
    if (!preg_match('/^\d{4}-\d{2}$/', $postedMonth)) {
        $messages['error'] = 'Please select a valid target month.';
    } else {
        $targetMonth = $postedMonth;
        $targetDate = $targetMonth . '-01';
        $postedPenalty = isset($_POST['penalty']) && is_array($_POST['penalty']) ? $_POST['penalty'] : [];
        $postedNominated = isset($_POST['nominated']) && is_array($_POST['nominated']) ? $_POST['nominated'] : [];

        $saveStmt = $conn->prepare('INSERT INTO pmc_machine_target_monthly (station_id, machine_id, target_month, shift_id, nominated_area, penalty_amount) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE nominated_area = VALUES(nominated_area), penalty_amount = VALUES(penalty_amount), updated_at = CURRENT_TIMESTAMP');
        if (!$saveStmt) {
            $messages['error'] = 'Unable to prepare save statement: ' . $conn->error;
        } else {
            try {
                $conn->begin_transaction();
                foreach ($machineRows as $row) {
                    $machineId = (int)$row['id'];
                    if ($machineId <= 0) {
                        continue;
                    }

                    $penaltyAmount = isset($postedPenalty[$machineId]) && is_numeric((string)$postedPenalty[$machineId]) ? (int)$postedPenalty[$machineId] : 0;
                    if ($penaltyAmount < 0) {
                        $penaltyAmount = 0;
                    }

                    for ($slot = 1; $slot <= 3; $slot++) {
                        $shiftId = (int)($shiftColumns[$slot]['id'] ?? 0);
                        if ($shiftId <= 0) {
                            continue;
                        }
                        $nominated = isset($postedNominated[$machineId][$slot]) && strtoupper((string)$postedNominated[$machineId][$slot]) === 'Y' ? 'Y' : 'N';
                        $saveStmt->bind_param('iisisi', $stationId, $machineId, $targetDate, $shiftId, $nominated, $penaltyAmount);
                        if (!$saveStmt->execute()) {
                            throw new RuntimeException($saveStmt->error);
                        }
                    }
                }
                $conn->commit();
                $messages['success'] = 'Machine target saved successfully.';
            } catch (Throwable $e) {
                $conn->rollback();
                $messages['error'] = 'Failed to save machine target: ' . $e->getMessage();
            }
            $saveStmt->close();
        }
    }
}

$targetMap = [];
if ($stationId > 0) {
    $targetStmt = $conn->prepare('SELECT target_month, machine_id, shift_id, nominated_area, penalty_amount FROM pmc_machine_target_monthly WHERE station_id = ? AND target_month <= ? ORDER BY target_month DESC, updated_at DESC, id DESC');
    if ($targetStmt) {
        $targetStmt->bind_param('is', $stationId, $targetDate);
        $targetStmt->execute();
        $targetRes = $targetStmt->get_result();
        while ($targetRes && ($row = $targetRes->fetch_assoc())) {
            $rowTargetMonth = (string)($row['target_month'] ?? '');
            $machineId = (int)($row['machine_id'] ?? 0);
            $shiftId = (int)($row['shift_id'] ?? 0);
            $key = $machineId . '|' . $shiftId;
            if ($rowTargetMonth !== '' && !isset($targetMap[$key])) {
                $targetMap[$key] = [
                    'nominated_area' => strtoupper((string)($row['nominated_area'] ?? 'N')) === 'Y' ? 'Y' : 'N',
                    'penalty_amount' => max(0, (int)($row['penalty_amount'] ?? 0)),
                ];
            }
        }
        $targetStmt->close();
    }
}

foreach ($machineRows as $idx => $row) {
    $machineId = (int)$row['id'];
    $resolvedPenalty = 0;
    for ($slot = 1; $slot <= 3; $slot++) {
        $shiftId = (int)($shiftColumns[$slot]['id'] ?? 0);
        $lookupKey = $machineId . '|' . $shiftId;
        if ($shiftId > 0 && isset($targetMap[$lookupKey])) {
            $machineRows[$idx]['shift_' . $slot] = (string)$targetMap[$lookupKey]['nominated_area'];
            if ($resolvedPenalty === 0) {
                $resolvedPenalty = (int)$targetMap[$lookupKey]['penalty_amount'];
            }
        }
    }
    $machineRows[$idx]['penalty'] = $resolvedPenalty;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Machine Target</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css" integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css" integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css" />
    <style>
        .target-page,
        .target-page table,
        .target-page input,
        .target-page button {
            font-family: Arial, Helvetica, sans-serif;
        }

        .target-page {
            padding: 8px;
        }

        .target-toolbar-wrap {
            display: flex;
            justify-content: center;
            margin-bottom: 14px;
        }

        .target-toolbar {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            background: #edf1f5;
            border-radius: 10px;
            border: 1px solid #d2d8df;
            padding: 10px 14px;
        }

        .target-toolbar label {
            font-size: 12px;
            font-weight: 700;
        }

        .target-toolbar input {
            height: 30px;
            border: 1px solid #bbc5d0;
            border-radius: 6px;
            padding: 3px 8px;
            font-size: 12px;
        }

        .target-toolbar select {
            height: 30px;
            border: 1px solid #bbc5d0;
            border-radius: 6px;
            padding: 3px 8px;
            font-size: 12px;
            background: #fff;
            min-width: 130px;
        }

        .target-btn {
            height: 30px;
            border: 0;
            border-radius: 6px;
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            padding: 0 12px;
        }

        .btn-show {
            background: #1f9fb7;
        }

        .btn-report {
            background: #6c757d;
        }

        .btn-print {
            background: #198754;
        }

        .target-sheet {
            border: 1px solid #000;
            background: #fff;
            overflow-x: auto;
        }

        .target-alert {
            margin: 8px 0;
            font-size: 12px;
            border-radius: 6px;
            padding: 8px 10px;
        }

        .target-alert.success {
            background: #d1e7dd;
            color: #0f5132;
            border: 1px solid #badbcc;
        }

        .target-alert.error {
            background: #f8d7da;
            color: #842029;
            border: 1px solid #f5c2c7;
        }

        .sheet-heading {
            text-align: center;
            font-size: 14px;
            font-weight: 700;
            margin-bottom: 4px;
        }

        .sheet-tag {
            text-align: center;
            margin-bottom: 8px;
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
            margin-bottom: 8px;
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

        .target-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1260px;
            border: 1px solid #000;
        }

        .target-table th,
        .target-table td {
            border: 1px solid #000;
            text-align: center;
            vertical-align: middle;
            font-size: 11px;
            line-height: 1.15;
            padding: 4px 6px;
            font-weight: 600;
        }

        .target-table th {
            background: #dbdbdb;
            font-weight: 700;
        }

        .col-sno { width: 45px; }
        .col-no { width: 100px; }
        .col-name { width: 620px; }
        .col-penalty { width: 230px; }
        .col-shift { width: 230px; }

        .target-input {
            width: 95px;
            max-width: 100%;
            height: 24px;
            border: 1px solid #5da6ff;
            border-radius: 3px;
            background: #fff;
            font-size: 11px;
            font-weight: 600;
            text-align: center;
            padding: 0 4px;
        }

        .target-select {
            width: 95px;
            max-width: 100%;
            height: 24px;
            border: 1px solid #5da6ff;
            border-radius: 3px;
            background: #fff;
            font-size: 11px;
            font-weight: 700;
            text-align: center;
            padding: 0 2px;
        }

        .target-actions {
            margin-top: 10px;
            display: flex;
            justify-content: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn-save {
            background: #0d6efd;
        }

        @media (max-width: 991px) {
            .sheet-heading,
            .sheet-subtitle,
            .sheet-meta {
                font-size: 11px;
            }

            .target-table th,
            .target-table td {
                font-size: 10px;
            }
        }

        @media print {
            .app-header,
            .app-sidebar,
            .app-footer,
            .target-toolbar-wrap {
                display: none !important;
            }

            body,
            .app-wrapper,
            .app-main,
            .app-content,
            .container-fluid,
            .target-page {
                background: #fff !important;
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
            <div class="container-fluid target-page">
                <div class="target-toolbar-wrap">
                    <form method="GET" class="target-toolbar">
                        <label for="target_month">Target Month</label>
                        <input id="target_month" type="month" name="target_month" value="<?= htmlspecialchars($targetMonth); ?>">
                        <button type="submit" class="target-btn btn-show">Show</button>
                        <button type="button" class="target-btn btn-report" onclick="window.location.href='daily_machine_report.php'">Daily Machine Report</button>
                        <button type="button" class="target-btn btn-report" onclick="window.location.href='machine_summary.php'">Machine Summary</button>
                        <button type="button" class="target-btn btn-print" onclick="window.print();">Print</button>
                    </form>
                </div>

                <?php if ($messages['success'] !== ''): ?>
                    <div class="target-alert success"><?= htmlspecialchars($messages['success']); ?></div>
                <?php endif; ?>
                <?php if ($messages['error'] !== ''): ?>
                    <div class="target-alert error"><?= htmlspecialchars($messages['error']); ?></div>
                <?php endif; ?>

                <div class="sheet-tag"><span>Machine Target</span></div>
                <div class="sheet-heading"><?= htmlspecialchars(strtoupper($zoneName)); ?></div>
                <div class="sheet-subtitle">Set month-wise machine target for mechanized cleaning and housekeeping contract at <?= htmlspecialchars($stationName); ?> Railway Station</div>
                <div class="sheet-meta">
                    <span>Division: <span class="sheet-meta-item"><?= htmlspecialchars($divisionName); ?></span></span>
                    <span>Station: <span class="sheet-meta-item"><?= htmlspecialchars($stationName); ?></span></span>
                    <span>Month: <span class="sheet-meta-item"><?= htmlspecialchars(date('F Y', strtotime($targetMonth . '-01'))); ?></span></span>
                </div>

                <form method="POST">
                    <input type="hidden" name="target_month" value="<?= htmlspecialchars($targetMonth); ?>">
                    <div class="target-sheet">
                    <table class="target-table" aria-label="Machine target table">
                        <thead>
                        <tr>
                            <th class="col-sno" rowspan="2">S.No</th>
                            <th class="col-no" rowspan="2">Machine No</th>
                            <th class="col-name" rowspan="2">Name of Machines</th>
                            <th class="col-penalty" rowspan="2">Penalty</th>
                            <th class="col-shift" colspan="3">Nomonated Work Area for Each Machine</th>
                        </tr>
                        <tr>
                            <th class="col-shift"><?= htmlspecialchars($shiftColumns[1]['name']); ?></th>
                            <th class="col-shift"><?= htmlspecialchars($shiftColumns[2]['name']); ?></th>
                            <th class="col-shift"><?= htmlspecialchars($shiftColumns[3]['name']); ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($machineRows as $idx => $row): ?>
                            <tr>
                                <td><?= (int)($idx + 1); ?></td>
                                <td><?= htmlspecialchars($row['machine_no']); ?></td>
                                <td><?= htmlspecialchars($row['name']); ?></td>
                                <td><input class="target-input" type="number" min="0" step="1" name="penalty[<?= (int)$row['id']; ?>]" value="<?= htmlspecialchars((string)$row['penalty']); ?>"></td>
                                <td>
                                    <select class="target-select" name="nominated[<?= (int)$row['id']; ?>][1]" <?= (int)$shiftColumns[1]['id'] <= 0 ? 'disabled' : ''; ?>>
                                        <option value="Y" <?= strtoupper((string)$row['shift_1']) === 'Y' ? 'selected' : ''; ?>>Y</option>
                                        <option value="N" <?= strtoupper((string)$row['shift_1']) !== 'Y' ? 'selected' : ''; ?>>N</option>
                                    </select>
                                </td>
                                <td>
                                    <select class="target-select" name="nominated[<?= (int)$row['id']; ?>][2]" <?= (int)$shiftColumns[2]['id'] <= 0 ? 'disabled' : ''; ?>>
                                        <option value="Y" <?= strtoupper((string)$row['shift_2']) === 'Y' ? 'selected' : ''; ?>>Y</option>
                                        <option value="N" <?= strtoupper((string)$row['shift_2']) !== 'Y' ? 'selected' : ''; ?>>N</option>
                                    </select>
                                </td>
                                <td>
                                    <select class="target-select" name="nominated[<?= (int)$row['id']; ?>][3]" <?= (int)$shiftColumns[3]['id'] <= 0 ? 'disabled' : ''; ?>>
                                        <option value="Y" <?= strtoupper((string)$row['shift_3']) === 'Y' ? 'selected' : ''; ?>>Y</option>
                                        <option value="N" <?= strtoupper((string)$row['shift_3']) !== 'Y' ? 'selected' : ''; ?>>N</option>
                                    </select>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                    <div class="target-actions">
                        <button type="submit" name="save_target" value="1" class="target-btn btn-save">Save Target</button>
                    </div>
                </form>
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
