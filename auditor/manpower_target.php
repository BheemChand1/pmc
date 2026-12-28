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

$manpowerRows = [];
if ($stationId > 0) {
    $mapStmt = $conn->prepare('SELECT s.id AS shift_id, s.shift_name, t.id AS manpower_type_id, t.type_name FROM pmc_manpower_shift s INNER JOIN pmc_manpower_shift_type_map m ON m.shift_id = s.id AND m.station_id = s.station_id INNER JOIN pmc_manpower_type t ON t.id = m.manpower_type_id AND t.is_active = 1 WHERE s.station_id = ? ORDER BY s.id ASC, t.id DESC');
    if ($mapStmt) {
        $mapStmt->bind_param('i', $stationId);
        $mapStmt->execute();
        $mapRes = $mapStmt->get_result();
        while ($mapRes && ($mapRow = $mapRes->fetch_assoc())) {
            $shiftId = (int)($mapRow['shift_id'] ?? 0);
            $shiftName = trim((string)($mapRow['shift_name'] ?? ''));
            $typeId = (int)($mapRow['manpower_type_id'] ?? 0);
            $typeName = trim((string)($mapRow['type_name'] ?? ''));
            if ($shiftId <= 0 || $typeId <= 0 || $shiftName === '' || $typeName === '') {
                continue;
            }

            $manpowerRows[] = [
                'shift_id' => $shiftId,
                'shift' => $shiftName,
                'manpower_type_id' => $typeId,
                'description' => $typeName,
            ];
        }
        $mapStmt->close();
    }
}

$messages = [
    'success' => '',
    'error' => '',
];

if ($stationId > 0 && empty($manpowerRows)) {
    $messages['error'] = 'No manpower shifts found for this station. Please seed shift master first.';
}

$targetMap = [];
if ($stationId > 0 && $messages['error'] === '') {
    $loadStmt = $conn->prepare('SELECT t.shift_id, t.manpower_type_id, t.target_qty FROM pmc_manpower_target t INNER JOIN (SELECT station_id, shift_id, manpower_type_id, MAX(target_date) AS target_date FROM pmc_manpower_target WHERE station_id = ? AND target_date <= ? GROUP BY station_id, shift_id, manpower_type_id) latest ON latest.station_id = t.station_id AND latest.shift_id = t.shift_id AND latest.manpower_type_id = t.manpower_type_id AND latest.target_date = t.target_date');
    if ($loadStmt) {
        $loadStmt->bind_param('is', $stationId, $targetDate);
        $loadStmt->execute();
        $loadRes = $loadStmt->get_result();
        while ($loadRes && ($row = $loadRes->fetch_assoc())) {
            $key = (int)($row['shift_id'] ?? 0) . '|' . (int)($row['manpower_type_id'] ?? 0);
            $targetMap[$key] = (string)(int)round((float)($row['target_qty'] ?? 0));
        }
        $loadStmt->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_target']) && $stationId > 0 && $messages['error'] === '') {
    $postedMonth = isset($_POST['target_month']) ? trim((string)$_POST['target_month']) : $targetMonth;
    if (!preg_match('/^\d{4}-\d{2}$/', $postedMonth)) {
        $messages['error'] = 'Please select a valid month.';
    } else {
        $targetMonth = $postedMonth;
        $targetDate = $targetMonth . '-01';
        $postedTargets = isset($_POST['target_norms']) && is_array($_POST['target_norms']) ? $_POST['target_norms'] : [];
        $saveStmt = $conn->prepare('INSERT INTO pmc_manpower_target (station_id, target_date, shift_id, manpower_type_id, manpower_type, target_qty) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE target_qty = VALUES(target_qty), manpower_type = VALUES(manpower_type), updated_at = CURRENT_TIMESTAMP');
        if (!$saveStmt) {
            $messages['error'] = 'Unable to prepare save statement: ' . $conn->error;
        } else {
            foreach ($manpowerRows as $idx => $row) {
                $key = (int)$row['shift_id'] . '|' . (int)$row['manpower_type_id'];
                $normsQty = isset($postedTargets[$idx]) && is_numeric(trim((string)$postedTargets[$idx])) ? (int)round((float)$postedTargets[$idx]) : 0;
                if ($normsQty < 0) {
                    $normsQty = 0;
                }
                $saveStationId = $stationId;
                $saveShiftId = (int)$row['shift_id'];
                $saveTypeId = (int)$row['manpower_type_id'];
                $saveTypeName = (string)$row['description'];
                $saveStmt->bind_param('isiisi', $saveStationId, $targetDate, $saveShiftId, $saveTypeId, $saveTypeName, $normsQty);
                if (!$saveStmt->execute()) {
                    $messages['error'] = 'Failed to save manpower target: ' . $saveStmt->error;
                    break;
                }
                $targetMap[$key] = (string)$normsQty;
            }
            $saveStmt->close();
            if ($messages['error'] === '') {
                $messages['success'] = 'Monthly manpower target saved successfully. New values will apply from the selected month onward.';
            }
        }
    }
}

$groupedRows = [];
foreach ($manpowerRows as $idx => $row) {
    $groupedRows[$row['shift']][] = [
        'description' => $row['description'],
        'key' => (int)$row['shift_id'] . '|' . (int)$row['manpower_type_id'],
        'idx' => $idx,
    ];
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Manpower Target</title>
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

        .btn-save {
            background: #198754;
        }

        .btn-back {
            background: #6c757d;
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

        .target-sheet {
            border: 1px solid #000;
            background: #fff;
            overflow-x: auto;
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
            table-layout: fixed;
            border: 1px solid #000;
        }

        .target-table th,
        .target-table td {
            border: 1px solid #000;
            font-size: 12px;
            line-height: 1.1;
            padding: 4px 6px;
            text-align: center;
            vertical-align: middle;
            word-break: break-word;
            height: 33px;
        }

        .target-table th {
            background: #f2f2f2;
            font-weight: 700;
            font-size: 13px;
        }

        .col-shift { width: 27%; }
        .col-desc { width: 38%; }
        .col-target { width: 35%; }

        .target-input {
            width: 110px;
            max-width: 100%;
            height: 22px;
            border: 1px solid #5da6ff;
            border-radius: 3px;
            font-size: 11px;
            padding: 0 4px;
            text-align: center;
            background: #fff;
            display: block;
            margin: 0 auto;
        }

        .target-input::-webkit-outer-spin-button,
        .target-input::-webkit-inner-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }

        .target-input[type="number"] {
	        appearance: textfield;
            -moz-appearance: textfield;
        }

        .target-actions {
            margin-top: 10px;
            display: flex;
            justify-content: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        @media print {
            .app-header,
            .app-sidebar,
            .app-footer,
            .target-toolbar-wrap,
            .target-actions {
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
                        <button type="button" class="target-btn btn-back" onclick="window.location.href='manpower_log.php'">Back to Log</button>
                    </form>
                </div>

                <?php if ($messages['success'] !== ''): ?>
                    <div class="target-alert success"><?= htmlspecialchars($messages['success']); ?></div>
                <?php endif; ?>
                <?php if ($messages['error'] !== ''): ?>
                    <div class="target-alert error"><?= htmlspecialchars($messages['error']); ?></div>
                <?php endif; ?>

                <div class="sheet-tag"><span>Manpower Target</span></div>
                <div class="sheet-heading"><?= htmlspecialchars(strtoupper($zoneName)); ?></div>
                <div class="sheet-subtitle">Set monthly manpower norms for cleaning and housekeeping contract at <?= htmlspecialchars($stationName); ?> Railway Station</div>
                <div class="sheet-meta">
                    <span>Division: <span class="sheet-meta-item"><?= htmlspecialchars($divisionName); ?></span></span>
                    <span>Station: <span class="sheet-meta-item"><?= htmlspecialchars($stationName); ?></span></span>
                    <span>Month: <span class="sheet-meta-item"><?= htmlspecialchars(date('F Y', strtotime($targetDate))); ?></span></span>
                </div>

                <form method="POST">
                    <input type="hidden" name="target_month" value="<?= htmlspecialchars($targetMonth); ?>">
                    <div class="target-sheet">
                        <table class="target-table" aria-label="Manpower target table">
                            <thead>
                            <tr>
                                <th class="col-shift">Shift</th>
                                <th class="col-desc">Description</th>
                                <th class="col-target">To be provided as per norms</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($groupedRows as $shiftName => $rows): ?>
                                <?php $rowCount = count($rows); ?>
                                <?php foreach ($rows as $idx => $row): ?>
                                    <tr>
                                        <?php if (strpos($shiftName, 'General (Round the clock)') === 0): ?>
                                            <td><?= htmlspecialchars($shiftName); ?></td>
                                        <?php elseif ($idx === 0): ?>
                                            <td rowspan="<?= (int)$rowCount; ?>"><?= htmlspecialchars($shiftName); ?></td>
                                        <?php endif; ?>
                                        <td><?= htmlspecialchars($row['description']); ?></td>
                                        <td>
                                            <input
                                                class="target-input"
                                                type="number"
                                                min="0"
                                                step="1"
                                                name="target_norms[<?= (int)$row['idx']; ?>]"
                                                value="<?= htmlspecialchars($targetMap[$row['key']] ?? ''); ?>"
                                                placeholder="0"
                                            >
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="target-actions">
                        <button type="submit" name="save_target" value="1" class="target-btn btn-save">Save Manpower Target</button>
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
