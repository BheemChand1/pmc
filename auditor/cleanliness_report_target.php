<?php
session_save_path('/tmp');
session_start();

if (!isset($_SESSION['userId']) || empty($_SESSION['userId'])) {
    header('Location: ../login.php');
    exit();
}

require_once __DIR__ . '/../config.php';

$stationId = isset($_SESSION['stationId']) ? (int)$_SESSION['stationId'] : 0;
$selectedDate = isset($_REQUEST['target_date']) ? trim((string)$_REQUEST['target_date']) : date('Y-m-d');
$mode = isset($_REQUEST['mode']) ? trim((string)$_REQUEST['mode']) : 'show';

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $selectedDate = date('Y-m-d');
}
if ($mode !== 'show' && $mode !== 'create') {
    $mode = 'show';
}

$selectedYear = (int)date('Y', strtotime($selectedDate));
$selectedMonth = (int)date('n', strtotime($selectedDate));
$dailyTargetTable = 'pmc_cleanliness_target_daily';

$shiftNames = [
    1 => 'Shift 1',
    2 => 'Shift 2',
    3 => 'Shift 3',
];

$messages = [
    'success' => '',
    'info' => '',
    'error' => '',
];

$createTableSql = "
    CREATE TABLE IF NOT EXISTS {$dailyTargetTable} (
        id INT(11) NOT NULL AUTO_INCREMENT,
        station_id INT(11) NOT NULL,
        target_year INT(4) NOT NULL,
        target_month TINYINT(2) NOT NULL DEFAULT 0,
        target_date DATE NOT NULL,
        parameter_id INT(11) NOT NULL,
        target_total DECIMAL(10,2) NOT NULL DEFAULT 0,
        work_qty_sqft DECIMAL(10,2) NOT NULL DEFAULT 0,
        shift_1 DECIMAL(10,2) NOT NULL DEFAULT 0,
        shift_2 DECIMAL(10,2) NOT NULL DEFAULT 0,
        shift_3 DECIMAL(10,2) NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_target_date (station_id, target_date, parameter_id),
        KEY idx_target_lookup (station_id, target_year, target_month),
        KEY idx_target_date_lookup (station_id, target_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
";

if (!$conn->query($createTableSql)) {
    $messages['error'] = 'Unable to initialize target table: ' . $conn->error;
}

if ($stationId > 0) {
    $shiftStmt = $conn->prepare("SELECT id, name FROM pmc_cleanliness_shift WHERE station_id = ? ORDER BY id ASC LIMIT 3");
    if ($shiftStmt) {
        $shiftStmt->bind_param('i', $stationId);
        $shiftStmt->execute();
        $shiftRes = $shiftStmt->get_result();
        $slot = 1;
        while ($shiftRes && ($row = $shiftRes->fetch_assoc()) && $slot <= 3) {
            $label = trim((string)($row['name'] ?? ''));
            $shiftNames[$slot] = $label !== '' ? $label : ('Shift ' . $slot);
            $slot++;
        }
        $shiftStmt->close();
    }
}

$parameters = [];
$hasParameterTypeColumn = false;
$columnResult = $conn->query("SHOW COLUMNS FROM pmc_cleanliness_parameters LIKE 'parameter_type'");
if ($columnResult && $columnResult->num_rows > 0) {
    $hasParameterTypeColumn = true;
}

// Load only parameters that are assigned to this station's cleanliness shifts
if ($stationId > 0) {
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
        $paramResult = $paramStmt->get_result();
        while ($row = $paramResult->fetch_assoc()) {
            $pid = (int)$row['id'];
            $parameterType = strtolower(trim((string)($row['parameter_type'] ?? 'non_floating')));
            if ($parameterType !== 'floating') {
                $parameterType = 'non_floating';
            }

            $parameters[$pid] = [
                'id' => $pid,
                'description' => (string)$row['description'],
                'frequency' => trim((string)($row['frequency'] ?? '')),
                'weightage' => isset($row['percentage_weightage']) && $row['percentage_weightage'] !== null
                    ? number_format((float)$row['percentage_weightage'], 2)
                    : '0.00',
                'parameter_type' => $parameterType,
                'target_total' => '0',
                'work_qty_sqft' => '0.00',
                'shift_1' => '0',
                'shift_2' => '0',
                'shift_3' => '0',
            ];
        }
        $paramStmt->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_target']) && $stationId > 0 && empty($messages['error'])) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
        $messages['error'] = 'Please select a valid date before submitting target.';
    }

    $postedTotal = isset($_POST['target_total']) && is_array($_POST['target_total']) ? $_POST['target_total'] : [];
    $postedWorkQty = isset($_POST['target_work_qty_sqft']) && is_array($_POST['target_work_qty_sqft']) ? $_POST['target_work_qty_sqft'] : [];
    $postedShift1 = isset($_POST['target_shift_1']) && is_array($_POST['target_shift_1']) ? $_POST['target_shift_1'] : [];
    $postedShift2 = isset($_POST['target_shift_2']) && is_array($_POST['target_shift_2']) ? $_POST['target_shift_2'] : [];
    $postedShift3 = isset($_POST['target_shift_3']) && is_array($_POST['target_shift_3']) ? $_POST['target_shift_3'] : [];

    $upsertSql = "
        INSERT INTO {$dailyTargetTable}
            (station_id, target_year, target_month, target_date, parameter_id, target_total, work_qty_sqft, shift_1, shift_2, shift_3)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            target_total = VALUES(target_total),
            work_qty_sqft = VALUES(work_qty_sqft),
            shift_1 = VALUES(shift_1),
            shift_2 = VALUES(shift_2),
            shift_3 = VALUES(shift_3),
            target_year = VALUES(target_year),
            target_month = VALUES(target_month),
            updated_at = CURRENT_TIMESTAMP
    ";

    $upsertStmt = $conn->prepare($upsertSql);
    if (!$upsertStmt && $messages['error'] === '') {
        $messages['error'] = 'Unable to prepare save statement: ' . $conn->error;
    } elseif ($messages['error'] === '') {
        foreach ($parameters as $pid => $parameterRow) {
            $parameterType = (string)$parameterRow['parameter_type'];

            $targetTotal = isset($postedTotal[$pid]) ? (float)$postedTotal[$pid] : 0.0;
            $workQty = isset($postedWorkQty[$pid]) ? (float)$postedWorkQty[$pid] : 0.0;
            $s1 = isset($postedShift1[$pid]) ? (float)$postedShift1[$pid] : 0.0;
            $s2 = isset($postedShift2[$pid]) ? (float)$postedShift2[$pid] : 0.0;
            $s3 = isset($postedShift3[$pid]) ? (float)$postedShift3[$pid] : 0.0;

            if ($targetTotal < 0) { $targetTotal = 0; }
            if ($workQty < 0) { $workQty = 0; }
            if ($s1 < 0) { $s1 = 0; }
            if ($s2 < 0) { $s2 = 0; }
            if ($s3 < 0) { $s3 = 0; }

            if ($parameterType === 'floating') {
                $s1 = 0.0;
                $s2 = 0.0;
                $s3 = 0.0;
            } else {
                $targetTotal = 0.0;
            }

            $upsertStmt->bind_param(
                'iiisiddddd',
                $stationId,
                $selectedYear,
                $selectedMonth,
                $selectedDate,
                $pid,
                $targetTotal,
                $workQty,
                $s1,
                $s2,
                $s3
            );
            $upsertStmt->execute();

            if ($upsertStmt->errno) {
                $messages['error'] = 'Error while saving daily targets: ' . $upsertStmt->error;
                break;
            }
        }
        $upsertStmt->close();
    }

    if ($messages['error'] === '') {
        $messages['success'] = 'Daily target values saved successfully.';
    }
}

if ($stationId <= 0) {
    $messages['error'] = 'Station is not mapped for this user.';
}

if ($mode === 'show' && $stationId > 0 && !empty($parameters)) {
    $hasExactTargetForDate = false;
    $targetStmt = $conn->prepare("SELECT parameter_id, target_total, work_qty_sqft, shift_1, shift_2, shift_3 FROM {$dailyTargetTable} WHERE station_id = ? AND target_date = ?");
    if ($targetStmt) {
        $targetStmt->bind_param('is', $stationId, $selectedDate);
        $targetStmt->execute();
        $targetRes = $targetStmt->get_result();
        while ($targetRes && ($row = $targetRes->fetch_assoc())) {
            $hasExactTargetForDate = true;
            $pid = (int)$row['parameter_id'];
            if (isset($parameters[$pid])) {
                $parameters[$pid]['target_total'] = (string)(float)$row['target_total'];
                $parameters[$pid]['work_qty_sqft'] = (string)(float)$row['work_qty_sqft'];
                $parameters[$pid]['shift_1'] = (string)(float)$row['shift_1'];
                $parameters[$pid]['shift_2'] = (string)(float)$row['shift_2'];
                $parameters[$pid]['shift_3'] = (string)(float)$row['shift_3'];
            }
        }
        $targetStmt->close();
    }

    if (!$hasExactTargetForDate) {
        $lastDate = '';
        $lastDateStmt = $conn->prepare("SELECT MAX(target_date) AS last_date FROM {$dailyTargetTable} WHERE station_id = ? AND target_date < ?");
        if ($lastDateStmt) {
            $lastDateStmt->bind_param('is', $stationId, $selectedDate);
            $lastDateStmt->execute();
            $lastDateRes = $lastDateStmt->get_result();
            $lastDateRow = $lastDateRes ? $lastDateRes->fetch_assoc() : null;
            $lastDateStmt->close();

            if ($lastDateRow && trim((string)($lastDateRow['last_date'] ?? '')) !== '') {
                $lastDate = (string)$lastDateRow['last_date'];
            }
        }

        if ($lastDate !== '') {
            $carryStmt = $conn->prepare("SELECT parameter_id, target_total, work_qty_sqft, shift_1, shift_2, shift_3 FROM {$dailyTargetTable} WHERE station_id = ? AND target_date = ?");
            if ($carryStmt) {
                $carryStmt->bind_param('is', $stationId, $lastDate);
                $carryStmt->execute();
                $carryRes = $carryStmt->get_result();
                while ($carryRes && ($row = $carryRes->fetch_assoc())) {
                    $pid = (int)$row['parameter_id'];
                    if (isset($parameters[$pid])) {
                        $parameters[$pid]['target_total'] = (string)(float)$row['target_total'];
                        $parameters[$pid]['work_qty_sqft'] = (string)(float)$row['work_qty_sqft'];
                        $parameters[$pid]['shift_1'] = (string)(float)$row['shift_1'];
                        $parameters[$pid]['shift_2'] = (string)(float)$row['shift_2'];
                        $parameters[$pid]['shift_3'] = (string)(float)$row['shift_3'];
                    }
                }
                $carryStmt->close();
                $messages['info'] = 'No target found for selected date. Loaded previous target from ' . date('d-m-Y', strtotime($lastDate)) . '.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Cleanliness Daily Target</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css" integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css" integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css" />
    <style>
        .target-page,
        .target-page table,
        .target-page input,
        .target-page select,
        .target-page button {
            font-family: Arial, Helvetica, sans-serif;
        }

        .target-page {
            padding: 12px;
        }

        .target-toolbar-wrap {
            display: flex;
            justify-content: center;
            margin: 10px 0 14px;
        }

        .target-toolbar {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            background: #e9edf3;
            border-radius: 12px;
            padding: 14px 16px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            flex-wrap: wrap;
        }

        .target-toolbar label {
            font-size: 12px;
            font-weight: 700;
            color: #2f3742;
        }

        .target-toolbar input {
            min-width: 160px;
            height: 32px;
            border: 1px solid #bfc7d2;
            border-radius: 8px;
            padding: 4px 8px;
            font-size: 12px;
            background: #fff;
        }

        .target-btn {
            height: 34px;
            border: 0;
            border-radius: 7px;
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            padding: 0 14px;
        }

        .btn-show,
        .btn-create {
            background: #1f9fb7;
        }

        .btn-save {
            background: #198754;
            margin-top: 8px;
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

        .target-table-wrap {
            border: 1px solid #9ea7b3;
            background: #fff;
            overflow-x: auto;
        }

        .target-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .target-table th,
        .target-table td {
            border: 1px solid #b4bcc7;
            padding: 3px 4px;
            font-size: 11px;
            line-height: 1.2;
            vertical-align: top;
            text-align: center;
        }

        .target-table th {
            background: #f2f4f7;
            font-weight: 700;
        }

        .col-sno { width: 3%; }
        .col-desc { width: 30%; }
        .col-workqty { width: 10%; }
        .col-freq { width: 16%; }
        .col-weight { width: 9%; }
        .col-shift { width: 10%; }

        .floating-target-cell {
            text-align: center;
            background: #f7fbff;
        }

        .target-input {
            width: 100%;
            height: 24px;
            border: 1px solid #aeb7c2;
            border-radius: 2px;
            font-size: 11px;
            padding: 0 4px;
            background: #fff;
        }

        .target-input {
            text-align: center;
        }

        .target-actions {
            margin-top: 6px;
        }

        @media (max-width: 991px) {
            .target-page {
                padding: 8px;
            }

            .target-toolbar {
                width: 100%;
                justify-content: center;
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
                        <label for="target_date">Select Date:</label>
                        <input id="target_date" type="date" name="target_date" value="<?= htmlspecialchars($selectedDate); ?>">

                        <button type="submit" name="mode" value="show" class="target-btn btn-show">Show Target</button>
                        <button type="submit" name="mode" value="create" class="target-btn btn-create">Create Target</button>
                    </form>
                </div>

                <?php if ($messages['success'] !== ''): ?>
                    <div class="target-alert success"><?= htmlspecialchars($messages['success']); ?></div>
                <?php endif; ?>
                <?php if ($messages['info'] !== ''): ?>
                    <div class="target-alert" style="background:#e7f1ff;color:#084298;border:1px solid #b6d4fe;"><?= htmlspecialchars($messages['info']); ?></div>
                <?php endif; ?>
                <?php if ($messages['error'] !== ''): ?>
                    <div class="target-alert error"><?= htmlspecialchars($messages['error']); ?></div>
                <?php endif; ?>

                <form method="POST">
                    <input type="hidden" id="submitTargetDate" name="target_date" value="<?= htmlspecialchars($selectedDate); ?>">
                    <input type="hidden" name="mode" value="show">

                    <div class="target-table-wrap">
                        <table class="target-table" aria-label="Create cleanliness daily target table">
                            <thead>
                            <tr>
                                <th class="col-sno">S.No</th>
                                <th class="col-desc">Description of items</th>
                                <th class="col-workqty">Work Qty sqft</th>
                                <th class="col-freq">Frequency</th>
                                <th class="col-weight">% of Weightage</th>
                                <th class="col-shift"><?= htmlspecialchars($shiftNames[1]); ?></th>
                                <th class="col-shift"><?= htmlspecialchars($shiftNames[2]); ?></th>
                                <th class="col-shift"><?= htmlspecialchars($shiftNames[3]); ?></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php if (!empty($parameters)): ?>
                                <?php $serial = 1; ?>
                                <?php foreach ($parameters as $pid => $row): ?>
                                    <?php $isFloating = $row['parameter_type'] === 'floating'; ?>
                                    <tr>
                                        <td class="col-sno"><?= $serial++; ?></td>
                                        <td class="col-desc"><?= htmlspecialchars($row['description']); ?></td>
                                        <td class="col-workqty"><input class="target-input" type="number" step="0.01" min="0" name="target_work_qty_sqft[<?= (int)$pid; ?>]" value="<?= htmlspecialchars($row['work_qty_sqft']); ?>"></td>
                                        <td class="col-freq"><?= htmlspecialchars($row['frequency']); ?></td>
                                        <td class="col-weight"><?= htmlspecialchars($row['weightage']); ?></td>
                                        <?php if ($isFloating): ?>
                                            <td class="col-shift floating-target-cell" colspan="3">
                                                <input
                                                    class="target-input"
                                                    type="number"
                                                    step="0.01"
                                                    min="0"
                                                    name="target_total[<?= (int)$pid; ?>]"
                                                    value="<?= htmlspecialchars($row['target_total']); ?>"
                                                    placeholder="Floating Target (Any Shift)"
                                                >
                                            </td>
                                        <?php else: ?>
                                            <td class="col-shift">
                                                <input
                                                    class="target-input"
                                                    type="number"
                                                    step="0.01"
                                                    min="0"
                                                    name="target_shift_1[<?= (int)$pid; ?>]"
                                                    value="<?= htmlspecialchars($row['shift_1']); ?>"
                                                >
                                            </td>
                                            <td class="col-shift">
                                                <input
                                                    class="target-input"
                                                    type="number"
                                                    step="0.01"
                                                    min="0"
                                                    name="target_shift_2[<?= (int)$pid; ?>]"
                                                    value="<?= htmlspecialchars($row['shift_2']); ?>"
                                                >
                                            </td>
                                            <td class="col-shift">
                                                <input
                                                    class="target-input"
                                                    type="number"
                                                    step="0.01"
                                                    min="0"
                                                    name="target_shift_3[<?= (int)$pid; ?>]"
                                                    value="<?= htmlspecialchars($row['shift_3']); ?>"
                                                >
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" style="text-align:center;">No parameters available.</td>
                                </tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="target-actions">
                        <button type="submit" name="save_target" value="1" class="target-btn btn-save">Submit Daily Target</button>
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
        const targetDateSelect = document.getElementById('target_date');
        const submitTargetDate = document.getElementById('submitTargetDate');
        const targetPostForm = document.querySelector('form[method="POST"]');

        if (targetPostForm && targetDateSelect && submitTargetDate) {
            targetPostForm.addEventListener('submit', function () {
                submitTargetDate.value = targetDateSelect.value;
            });
        }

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
