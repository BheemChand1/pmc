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
$divisionName = 'N/A';

$effectiveMonth = isset($_REQUEST['effective_month']) ? trim((string)$_REQUEST['effective_month']) : date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $effectiveMonth)) {
    $effectiveMonth = date('Y-m');
}
$effectiveFrom = $effectiveMonth . '-01';

if ($stationId > 0) {
    $stationStmt = $conn->prepare('SELECT st.station_name, dv.division_name FROM pmc_station st LEFT JOIN pmc_division dv ON st.division_id = dv.division_id WHERE st.station_id = ? LIMIT 1');
    if ($stationStmt) {
        $stationStmt->bind_param('i', $stationId);
        $stationStmt->execute();
        $stationRes = $stationStmt->get_result();
        $stationRow = $stationRes ? $stationRes->fetch_assoc() : null;
        $stationStmt->close();

        if ($stationRow) {
            $stationName = trim((string)($stationRow['station_name'] ?? '')) !== '' ? (string)$stationRow['station_name'] : 'N/A';
            $divisionName = trim((string)($stationRow['division_name'] ?? '')) !== '' ? (string)$stationRow['division_name'] : 'N/A';
        }
    }
}

$messages = ['success' => '', 'error' => ''];

function refreshPenaltyTimeline(mysqli $conn, int $stationId, int $manpowerTypeId): void
{
    $rows = [];
    $stmt = $conn->prepare('SELECT id, effective_from FROM pmc_manpower_penalty WHERE station_id = ? AND manpower_type_id = ? ORDER BY effective_from ASC, id ASC');
    if (!$stmt) {
        return;
    }

    $stmt->bind_param('ii', $stationId, $manpowerTypeId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = [
            'id' => (int)($row['id'] ?? 0),
            'effective_from' => (string)($row['effective_from'] ?? ''),
        ];
    }
    $stmt->close();

    if (empty($rows)) {
        return;
    }

    $update = $conn->prepare('UPDATE pmc_manpower_penalty SET effective_to = ?, is_active = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    if (!$update) {
        return;
    }

    $count = count($rows);
    for ($i = 0; $i < $count; $i++) {
        $currentId = (int)$rows[$i]['id'];
        $nextFrom = ($i + 1 < $count) ? (string)$rows[$i + 1]['effective_from'] : '';

        $effectiveTo = null;
        if ($nextFrom !== '') {
            $dt = new DateTime($nextFrom);
            $dt->modify('-1 day');
            $effectiveTo = $dt->format('Y-m-d');
        }

        $update->bind_param('si', $effectiveTo, $currentId);
        $update->execute();
    }

    $update->close();
}

$manpowerTypes = [];
if ($stationId > 0) {
    $typeStmt = $conn->prepare('SELECT DISTINCT t.id AS manpower_type_id, t.type_name FROM pmc_manpower_shift_type_map m INNER JOIN pmc_manpower_type t ON t.id = m.manpower_type_id WHERE m.station_id = ? AND t.is_active = 1 ORDER BY t.type_name ASC');
    if ($typeStmt) {
        $typeStmt->bind_param('i', $stationId);
        $typeStmt->execute();
        $typeRes = $typeStmt->get_result();
        while ($typeRes && ($row = $typeRes->fetch_assoc())) {
            $typeId = (int)($row['manpower_type_id'] ?? 0);
            $typeName = trim((string)($row['type_name'] ?? ''));
            if ($typeId > 0 && $typeName !== '') {
                $manpowerTypes[] = ['id' => $typeId, 'name' => $typeName];
            }
        }
        $typeStmt->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_penalty']) && $stationId > 0) {
    $postMonth = isset($_POST['effective_month']) ? trim((string)$_POST['effective_month']) : $effectiveMonth;
    if (!preg_match('/^\d{4}-\d{2}$/', $postMonth)) {
        $messages['error'] = 'Please provide a valid effective month.';
    } else {
        $effectiveMonth = $postMonth;
        $effectiveFrom = $effectiveMonth . '-01';
        $typeIds = isset($_POST['manpower_type_id']) && is_array($_POST['manpower_type_id']) ? $_POST['manpower_type_id'] : [];
        $types = isset($_POST['manpower_type']) && is_array($_POST['manpower_type']) ? $_POST['manpower_type'] : [];
        $absentPenalties = isset($_POST['absent_penalty']) && is_array($_POST['absent_penalty']) ? $_POST['absent_penalty'] : [];
        $dressPenalties = isset($_POST['dress_code_penalty']) && is_array($_POST['dress_code_penalty']) ? $_POST['dress_code_penalty'] : [];
        $gearPenalties = isset($_POST['gears_penalty']) && is_array($_POST['gears_penalty']) ? $_POST['gears_penalty'] : [];

        $saveStmt = $conn->prepare('INSERT INTO pmc_manpower_penalty (station_id, shift_id, manpower_type_id, manpower_type, absent_penalty, dress_code_penalty, gears_penalty, effective_from, effective_to, is_active) VALUES (?, NULL, ?, ?, ?, ?, ?, ?, NULL, 1) ON DUPLICATE KEY UPDATE absent_penalty = VALUES(absent_penalty), dress_code_penalty = VALUES(dress_code_penalty), gears_penalty = VALUES(gears_penalty), manpower_type = VALUES(manpower_type), is_active = 1, updated_at = CURRENT_TIMESTAMP');
        if (!$saveStmt) {
            $messages['error'] = 'Unable to prepare save statement: ' . $conn->error;
        } else {
            $rowCount = count($typeIds);
            for ($i = 0; $i < $rowCount; $i++) {
                $manpowerTypeId = isset($typeIds[$i]) ? (int)$typeIds[$i] : 0;
                $manpowerType = isset($types[$i]) ? trim((string)$types[$i]) : '';
                $absentPenalty = isset($absentPenalties[$i]) && is_numeric((string)$absentPenalties[$i]) ? (int)round((float)$absentPenalties[$i]) : 0;
                $dressPenalty = isset($dressPenalties[$i]) && is_numeric((string)$dressPenalties[$i]) ? (int)round((float)$dressPenalties[$i]) : 0;
                $gearPenalty = isset($gearPenalties[$i]) && is_numeric((string)$gearPenalties[$i]) ? (int)round((float)$gearPenalties[$i]) : 0;

                if ($manpowerTypeId <= 0 || $manpowerType === '') {
                    continue;
                }

                if ($absentPenalty < 0) {
                    $absentPenalty = 0;
                }
                if ($dressPenalty < 0) {
                    $dressPenalty = 0;
                }
                if ($gearPenalty < 0) {
                    $gearPenalty = 0;
                }

                $saveStmt->bind_param('iisiiis', $stationId, $manpowerTypeId, $manpowerType, $absentPenalty, $dressPenalty, $gearPenalty, $effectiveFrom);
                if (!$saveStmt->execute()) {
                    $messages['error'] = 'Failed to save penalty rows: ' . $saveStmt->error;
                    break;
                }

                refreshPenaltyTimeline($conn, $stationId, $manpowerTypeId);
            }

            $saveStmt->close();
            if ($messages['error'] === '') {
                $messages['success'] = 'Manpower penalties saved successfully. Past months keep earlier rates and new rate applies from selected month onward.';
            }
        }
    }
}

$penaltyMap = [];
if ($stationId > 0) {
    $loadStmt = $conn->prepare('SELECT p.manpower_type_id, p.absent_penalty, p.dress_code_penalty, p.gears_penalty FROM pmc_manpower_penalty p WHERE p.station_id = ? AND p.effective_from = (SELECT MAX(p2.effective_from) FROM pmc_manpower_penalty p2 WHERE p2.station_id = p.station_id AND p2.manpower_type_id = p.manpower_type_id AND p2.effective_from <= ?)');
    if ($loadStmt) {
        $loadStmt->bind_param('is', $stationId, $effectiveFrom);
        $loadStmt->execute();
        $loadRes = $loadStmt->get_result();
        while ($loadRes && ($row = $loadRes->fetch_assoc())) {
            $key = (int)$row['manpower_type_id'];
            $penaltyMap[$key] = [
                'absent_penalty' => (int)round((float)($row['absent_penalty'] ?? 0)),
                'dress_code_penalty' => (int)round((float)($row['dress_code_penalty'] ?? 0)),
                'gears_penalty' => (int)round((float)($row['gears_penalty'] ?? 0)),
            ];
        }
        $loadStmt->close();
    }
}

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Manpower Penalty</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css" integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css" integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css" />
    <style>
        .penalty-page,
        .penalty-page table,
        .penalty-page button,
        .penalty-page input {
            font-family: Arial, Helvetica, sans-serif;
        }

        .penalty-page {
            padding: 10px;
        }

        .toolbar-wrap {
            display: flex;
            justify-content: center;
            margin-bottom: 12px;
        }

        .toolbar {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            background: #edf1f5;
            border-radius: 10px;
            border: 1px solid #d2d8df;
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

        .tool-btn {
            height: 30px;
            border: 0;
            border-radius: 6px;
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            padding: 0 12px;
        }

        .btn-show { background: #1f9fb7; }
        .btn-save { background: #198754; }
        .btn-back { background: #6c757d; }

        .alert-box {
            margin: 8px 0;
            font-size: 12px;
            border-radius: 6px;
            padding: 8px 10px;
        }

        .alert-box.success {
            background: #d1e7dd;
            color: #0f5132;
            border: 1px solid #badbcc;
        }

        .alert-box.error {
            background: #f8d7da;
            color: #842029;
            border: 1px solid #f5c2c7;
        }

        .sheet {
            border: 1px solid #111;
            background: #fff;
            padding: 8px;
        }

        .sheet-title {
            text-align: center;
            font-size: 14px;
            font-weight: 700;
            margin-bottom: 4px;
        }

        .sheet-meta {
            text-align: center;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .table-wrap {
            border: 1px solid #222;
            overflow-x: auto;
        }

        .penalty-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 820px;
        }

        .penalty-table th,
        .penalty-table td {
            border: 1px solid #222;
            font-size: 12px;
            line-height: 1.2;
            padding: 4px 6px;
            text-align: center;
            vertical-align: middle;
        }

        .penalty-table th {
            background: #e1e1e1;
            font-weight: 700;
        }

        .penalty-input {
            width: 120px;
            max-width: 100%;
            height: 26px;
            border: 1px solid #7da7e2;
            border-radius: 3px;
            text-align: right;
            padding: 2px 6px;
            font-size: 12px;
        }

        .footer-actions {
            margin-top: 10px;
            display: flex;
            justify-content: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        @media print {
            .app-header,
            .app-sidebar,
            .app-footer,
            .toolbar-wrap,
            .footer-actions {
                display: none !important;
            }
        }
    </style>
</head>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
<div class="app-wrapper">
    <?php include 'header.php'; ?>

    <main class="app-main">
        <div class="app-content">
            <div class="container-fluid penalty-page">
                <div class="toolbar-wrap">
                    <form method="GET" class="toolbar">
                        <label for="effective_month">Effective Month</label>
                        <input id="effective_month" type="month" name="effective_month" value="<?= htmlspecialchars($effectiveMonth); ?>">
                        <button type="submit" class="tool-btn btn-show">Show</button>
                        <button type="button" class="tool-btn btn-back" onclick="window.location.href='manpower_log.php'">Back to Log</button>
                    </form>
                </div>

                <?php if ($messages['success'] !== ''): ?>
                    <div class="alert-box success"><?= htmlspecialchars($messages['success']); ?></div>
                <?php endif; ?>
                <?php if ($messages['error'] !== ''): ?>
                    <div class="alert-box error"><?= htmlspecialchars($messages['error']); ?></div>
                <?php endif; ?>

                <div class="sheet">
                    <div class="sheet-title">Manpower Penalty Setup</div>
                    <div class="sheet-meta">
                        Division: <?= htmlspecialchars($divisionName); ?> | Station: <?= htmlspecialchars($stationName); ?> | Effective Month: <?= htmlspecialchars($effectiveMonth); ?>
                    </div>
                    <div class="sheet-meta" style="font-weight:600;">
                        Penalty is configured manpower-type-wise. New effective month starts a new rate period.
                    </div>

                    <form method="POST">
                        <input type="hidden" name="effective_month" value="<?= htmlspecialchars($effectiveMonth); ?>">
                        <div class="table-wrap">
                            <table class="penalty-table" aria-label="Manpower penalty table">
                                <thead>
                                <tr>
                                    <th>Manpower Type</th>
                                    <th>Absent Penalty</th>
                                    <th>Dress Code Penalty</th>
                                    <th>Gears Penalty</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($manpowerTypes as $typeItem): ?>
                                    <?php
                                    $typeId = (int)$typeItem['id'];
                                    $typeName = (string)$typeItem['name'];
                                    $existing = $penaltyMap[$typeId] ?? null;
                                    $absentValue = $existing ? (int)$existing['absent_penalty'] : 0;
                                    $dressValue = $existing ? (int)$existing['dress_code_penalty'] : 0;
                                    $gearsValue = $existing ? (int)$existing['gears_penalty'] : 0;
                                    ?>
                                    <tr>
                                        <td>
                                            <?= htmlspecialchars($typeName); ?>
                                            <input type="hidden" name="manpower_type_id[]" value="<?= $typeId; ?>">
                                            <input type="hidden" name="manpower_type[]" value="<?= htmlspecialchars($typeName); ?>">
                                        </td>
                                        <td><input class="penalty-input" type="number" step="1" min="0" name="absent_penalty[]" value="<?= htmlspecialchars((string)$absentValue); ?>"></td>
                                        <td><input class="penalty-input" type="number" step="1" min="0" name="dress_code_penalty[]" value="<?= htmlspecialchars((string)$dressValue); ?>"></td>
                                        <td><input class="penalty-input" type="number" step="1" min="0" name="gears_penalty[]" value="<?= htmlspecialchars((string)$gearsValue); ?>"></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="footer-actions">
                            <button type="submit" name="save_penalty" value="1" class="tool-btn btn-save">Save Penalty</button>
                        </div>
                    </form>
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
