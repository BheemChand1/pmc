<?php
session_save_path('/tmp');
session_start();

if (!isset($_SESSION['userId']) || empty($_SESSION['userId'])) {
    header('Location: ../login.php');
    exit();
}

require_once __DIR__ . '/../config.php';

$stationId = isset($_SESSION['stationId']) ? (int)$_SESSION['stationId'] : 0;
$userId = isset($_SESSION['userId']) ? (int)$_SESSION['userId'] : 0;
$monthValue = isset($_GET['target_month']) ? trim((string)$_GET['target_month']) : date('Y-m');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $monthValue = isset($_POST['target_month']) ? trim((string)$_POST['target_month']) : $monthValue;
}
if (!preg_match('/^\d{4}-\d{2}$/', $monthValue)) {
    $monthValue = date('Y-m');
}

[$targetYear, $targetMonth] = array_map('intval', explode('-', $monthValue));

$successMessage = '';
$errorMessage = '';

$stationName = isset($_SESSION['stationName']) ? trim((string)$_SESSION['stationName']) : 'Unknown Station';
if ($stationId > 0) {
    $stationStmt = $conn->prepare('SELECT station_name FROM pmc_station WHERE station_id = ? LIMIT 1');
    if ($stationStmt) {
        $stationStmt->bind_param('i', $stationId);
        $stationStmt->execute();
        $stationRes = $stationStmt->get_result();
        $stationRow = $stationRes ? $stationRes->fetch_assoc() : null;
        $stationStmt->close();
        if ($stationRow && trim((string)($stationRow['station_name'] ?? '')) !== '') {
            $stationName = (string)$stationRow['station_name'];
            $_SESSION['stationName'] = $stationName;
        }
    }

}

$allowedParameterIds = [];
$materialRows = [];
if ($stationId > 0) {
    $parameterStmt = $conn->prepare(
        'SELECT DISTINCT cp.id, cp.description_of_material, cp.units
         FROM pmc_chemical_parameters cp
         INNER JOIN pmc_chemical_shift_parameters csp ON csp.chemical_parameter_id = cp.id
         INNER JOIN pmc_chemical_shift cs ON cs.id = csp.shift_id
         WHERE cs.station_id = ?
         ORDER BY cp.id ASC'
    );
    if ($parameterStmt) {
        $parameterStmt->bind_param('i', $stationId);
        $parameterStmt->execute();
        $parameterResult = $parameterStmt->get_result();
        while ($parameterResult && ($parameterRow = $parameterResult->fetch_assoc())) {
            $parameterId = (int)($parameterRow['id'] ?? 0);
            if ($parameterId <= 0) {
                continue;
            }

            $allowedParameterIds[$parameterId] = true;
            $materialRows[] = [
                'id' => $parameterId,
                'description_of_material' => (string)($parameterRow['description_of_material'] ?? ''),
                'units' => trim((string)($parameterRow['units'] ?? '')) !== '' ? (string)$parameterRow['units'] : 'Ltrs / Kgs',
            ];
        }
        $parameterStmt->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $parameterIds = isset($_POST['parameter_id']) && is_array($_POST['parameter_id']) ? $_POST['parameter_id'] : [];
    $penalties = isset($_POST['penalty']) && is_array($_POST['penalty']) ? $_POST['penalty'] : [];
    $monthlyTargets = isset($_POST['monthly_target']) && is_array($_POST['monthly_target']) ? $_POST['monthly_target'] : [];

    if ($stationId <= 0) {
        $errorMessage = 'Station is not configured for this user.';
    } elseif (empty($parameterIds)) {
        $errorMessage = 'No chemical parameters found to save.';
    } else {
        $saveStmt = $conn->prepare("INSERT INTO pmc_chemical_target (station_id, target_year, target_month, chemical_parameter_id, penalty, monthly_target, created_by) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE penalty = VALUES(penalty), monthly_target = VALUES(monthly_target), created_by = VALUES(created_by), updated_at = CURRENT_TIMESTAMP");

        if (!$saveStmt) {
            $errorMessage = 'Unable to prepare save statement: ' . $conn->error;
        } else {
            $savedCount = 0;
            foreach ($parameterIds as $idx => $parameterIdRaw) {
                $parameterId = (int)$parameterIdRaw;
                if ($parameterId <= 0 || !isset($allowedParameterIds[$parameterId])) {
                    continue;
                }

                $penaltyRaw = isset($penalties[$idx]) ? trim((string)$penalties[$idx]) : '';
                $monthlyRaw = isset($monthlyTargets[$idx]) ? trim((string)$monthlyTargets[$idx]) : '';

                $penaltyValue = is_numeric($penaltyRaw) ? (float)$penaltyRaw : 0.00;
                $monthlyValue = is_numeric($monthlyRaw) ? (float)$monthlyRaw : 0.00;

                $saveStmt->bind_param('iiiiddi', $stationId, $targetYear, $targetMonth, $parameterId, $penaltyValue, $monthlyValue, $userId);
                if ($saveStmt->execute()) {
                    $savedCount++;
                } else {
                    $errorMessage = 'Failed while saving one or more rows: ' . $saveStmt->error;
                    break;
                }
            }
            $saveStmt->close();

            if ($errorMessage === '' && $savedCount > 0) {
                $successMessage = 'Chemical monthly targets saved successfully.';
            } elseif ($errorMessage === '') {
                $errorMessage = 'No valid rows were available for saving.';
            }
        }
    }
}

$targetRows = [];
if ($stationId > 0) {
    $targetStmt = $conn->prepare('SELECT chemical_parameter_id, penalty, monthly_target FROM pmc_chemical_target WHERE station_id = ? AND target_year = ? AND target_month = ?');
    if ($targetStmt) {
        $targetStmt->bind_param('iii', $stationId, $targetYear, $targetMonth);
        $targetStmt->execute();
        $targetRes = $targetStmt->get_result();
        while ($targetRes && ($targetRow = $targetRes->fetch_assoc())) {
            $targetRows[(int)$targetRow['chemical_parameter_id']] = [
                'penalty' => (string)($targetRow['penalty'] ?? ''),
                'monthly_target' => (string)($targetRow['monthly_target'] ?? ''),
            ];
        }
        $targetStmt->close();
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Chemical Monthly Target</title>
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
            padding: 10px;
        }

        .target-toolbar-wrap {
            display: flex;
            justify-content: center;
            margin-bottom: 10px;
        }

        .target-toolbar {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            background: #edf1f5;
            border-radius: 10px;
            border: 1px solid #cdd5de;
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
            min-width: 140px;
        }

        .target-btn {
            height: 30px;
            border: 0;
            border-radius: 6px;
            padding: 0 12px;
            font-size: 12px;
            font-weight: 700;
            color: #fff;
            background: #1f9fb7;
        }

        .target-sheet {
            border: 1px solid #111;
            background: #fff;
            overflow-x: auto;
        }

        .target-heading {
            text-align: center;
            font-size: 14px;
            font-weight: 700;
            border-bottom: 1px solid #c8c8c8;
            padding: 8px;
        }

        .target-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .target-table th,
        .target-table td {
            border: 1px solid #222;
            font-size: 12px;
            line-height: 1.15;
            padding: 4px 6px;
            text-align: center;
            vertical-align: middle;
            word-break: break-word;
        }

        .target-table th {
            background: #f3f3f3;
            font-weight: 700;
        }

        .target-table .col-sno { width: 3%; }
        .target-table .col-desc { width: 34%; }
        .target-table .col-unit { width: 34%; }
        .target-table .col-penalty { width: 14%; }
        .target-table .col-monthly { width: 15%; }

        .target-table .desc-cell,
        .target-table .unit-cell {
            font-weight: 700;
        }

        .target-input {
            width: 66%;
            height: 24px;
            border: 1px solid #2f8dd9;
            border-radius: 4px;
            text-align: center;
            font-size: 12px;
            outline: none;
            background: #fff;
        }

        .target-footer {
            display: flex;
            justify-content: flex-end;
            padding: 10px;
            border-top: 1px solid #d5d5d5;
        }

        .btn-save {
            background: #198754;
        }

        @media (max-width: 991px) {
            .target-page {
                padding: 8px;
            }

            .target-table th,
            .target-table td {
                font-size: 10px;
            }

            .target-input {
                width: 90%;
            }
        }

        @media print {
            .target-toolbar-wrap,
            .target-footer,
            .app-header,
            .app-sidebar,
            .app-footer {
                display: none !important;
            }

            .app-main,
            .app-content,
            .container-fluid,
            .target-page {
                margin: 0 !important;
                padding: 0 !important;
            }

            .target-sheet {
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
            <div class="container-fluid target-page">
                <?php if ($successMessage !== ''): ?>
                    <div class="alert alert-success"><?= htmlspecialchars($successMessage); ?></div>
                <?php endif; ?>
                <?php if ($errorMessage !== ''): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($errorMessage); ?></div>
                <?php endif; ?>

                <div class="target-toolbar-wrap">
                    <form class="target-toolbar" method="GET">
                        <label for="target_month">Month:</label>
                        <input id="target_month" type="month" name="target_month" value="<?= htmlspecialchars($monthValue); ?>">
                        <button class="target-btn" type="submit">Show</button>
                        <button class="target-btn" type="button" onclick="window.location.href='chemical_report.php'">Back To Report</button>
                    </form>
                </div>

                <div class="target-sheet">
                    <div class="target-heading">Chemical Monthly Target - <?= htmlspecialchars($stationName); ?></div>
                    <form method="POST">
                    <input type="hidden" name="target_month" value="<?= htmlspecialchars($monthValue); ?>">
                    <table class="target-table" aria-label="Chemical monthly target table">
                        <thead>
                        <tr>
                            <th class="col-sno">S.No</th>
                            <th class="col-desc">Description Of Material</th>
                            <th class="col-unit">Units</th>
                            <th class="col-penalty">Penalty</th>
                            <th class="col-monthly">Set Monthly Target</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($materialRows as $index => $material): ?>
                            <?php
                            $parameterId = isset($material['id']) ? (int)$material['id'] : 0;
                            $savedPenalty = $parameterId > 0 && isset($targetRows[$parameterId]) ? (string)$targetRows[$parameterId]['penalty'] : '';
                            $savedMonthlyTarget = $parameterId > 0 && isset($targetRows[$parameterId]) ? (string)$targetRows[$parameterId]['monthly_target'] : '';
                            $disabledAttr = $parameterId > 0 ? '' : 'disabled';
                            ?>
                            <tr>
                                <td><?= $index + 1; ?></td>
                                <td class="desc-cell"><?= htmlspecialchars((string)$material['description_of_material']); ?></td>
                                <td class="unit-cell"><?= htmlspecialchars((string)$material['units']); ?></td>
                                <td>
                                    <input type="hidden" name="parameter_id[]" value="<?= $parameterId; ?>">
                                    <input class="target-input" type="text" name="penalty[]" value="<?= htmlspecialchars($savedPenalty); ?>" <?= $disabledAttr; ?>>
                                </td>
                                <td><input class="target-input" type="text" name="monthly_target[]" value="<?= htmlspecialchars($savedMonthlyTarget); ?>" <?= $disabledAttr; ?>></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($materialRows)): ?>
                            <tr>
                                <td colspan="5">No chemical parameters are mapped to this station's shifts.</td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                    <div class="target-footer">
                        <button class="target-btn btn-save" type="submit">Save Monthly Target</button>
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
