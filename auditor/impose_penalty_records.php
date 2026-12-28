<?php
session_save_path('/tmp');
session_start();

if (!isset($_SESSION['userId']) || empty($_SESSION['userId'])) {
    header('Location: ../login.php');
    exit();
}

require_once __DIR__ . '/../config.php';

$stationId = isset($_SESSION['stationId']) ? (int)$_SESSION['stationId'] : 0;
$stationName = isset($_SESSION['stationName']) ? trim((string)$_SESSION['stationName']) : 'Sabarmati';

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
        }
    }
}

function loadPenaltyRecords(mysqli $conn, int $stationId, int $penaltyParameterId): array
{
    $rows = [];
    $stmt = $conn->prepare('SELECT id, penalty_date, penalty_amount, penalty_review FROM pmc_penalty_records WHERE station_id = ? AND penalty_parameter_id = ? ORDER BY penalty_date ASC, id ASC');
    if (!$stmt) {
        return $rows;
    }

    $stmt->bind_param('ii', $stationId, $penaltyParameterId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    $stmt->close();

    return $rows;
}

$penaltyGroups = [];
if ($stationId > 0) {
    $parameterStmt = $conn->prepare('SELECT id, penalty_name, display_order FROM pmc_penalty_parameters WHERE station_id = ? AND enabled = 1 ORDER BY display_order ASC, id ASC');
    if ($parameterStmt) {
        $parameterStmt->bind_param('i', $stationId);
        $parameterStmt->execute();
        $parameterRes = $parameterStmt->get_result();
        while ($parameterRes && ($parameterRow = $parameterRes->fetch_assoc())) {
            $penaltyGroups[] = [
                'id' => (int)($parameterRow['id'] ?? 0),
                'label' => trim((string)($parameterRow['penalty_name'] ?? '')) !== '' ? (string)$parameterRow['penalty_name'] : 'Penalty',
            ];
        }
        $parameterStmt->close();
    }
}

$penaltyData = [];
$pageTotal = 0;
foreach ($penaltyGroups as $group) {
    $rows = loadPenaltyRecords($conn, $stationId, (int)$group['id']);
    $penaltyData[$group['id']] = $rows;
    foreach ($rows as $row) {
        $pageTotal += (float)($row['penalty_amount'] ?? 0);
    }
}

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Penalty Records</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css" integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css" integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css" />
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css" />
    <style>
        .records-page,
        .records-page table,
        .records-page button {
            font-family: Arial, Helvetica, sans-serif;
        }

        .records-page { padding: 16px; }
        .records-title { text-align: center; font-size: 32px; font-weight: 700; margin: 8px 0 18px; color: #2c2c2c; }
        .records-shell { max-width: 1100px; margin: 0 auto; }
        .records-group { background: #f4f4f4; border: 1px solid #d3d3d3; margin-bottom: 18px; padding: 12px; }
        .records-group-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        .records-badge { display: inline-block; background: #dedede; border-radius: 999px; padding: 8px 14px; font-size: 15px; font-weight: 700; border: 1px solid #d0d0d0; }
        .records-table-wrap { margin-top: 12px; overflow-x: auto; }
        .records-table { width: 100%; border-collapse: collapse; background: #fff; }
        .records-table th, .records-table td { border: 1px solid #222; padding: 8px 10px; font-size: 14px; }
        .records-table th { background: #4a8fbe; color: #fff; }
        .records-table td:nth-child(2), .records-table td:nth-child(3) { text-align: center; white-space: nowrap; }
        .records-table td:nth-child(4) { font-weight: 700; }
        .top-actions { display: flex; justify-content: center; margin-bottom: 18px; gap: 10px; flex-wrap: wrap; }
        .top-actions .billing-btn { height: 38px; border: 0; border-radius: 6px; background: #3c8dbc; color: #fff; font-size: 13px; font-weight: 700; padding: 0 14px; cursor: pointer; }
        .top-actions .billing-btn:hover { background: #2d6a8f; }
        .records-footer { text-align: center; margin-top: 12px; font-size: 18px; font-weight: 700; color: #333; }
        @media print {
            .app-header, .app-sidebar, .app-footer, .top-actions { display: none !important; }
            .app-main, .app-content, .container-fluid, .records-page { margin: 0 !important; padding: 0 !important; }
            .records-group { break-inside: avoid; }
        }
    </style>
</head>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
<div class="app-wrapper">
    <?php include 'header.php'; ?>
    <main class="app-main">
        <div class="app-content">
            <div class="container-fluid records-page">
                <div class="top-actions">
                    <button class="billing-btn" type="button" onclick="window.location.href='impose_penalty.php'">Back to Impose Penalty</button>
                    <button class="billing-btn" type="button" onclick="window.location.href='billing-invoice.php'">Back to Billing Invoice</button>
                    <button class="billing-btn" type="button" onclick="window.print()">Print</button>
                </div>

                <div class="records-shell">
                    <div class="records-title">PENALTY RECORDS</div>

                  

                    <?php if (empty($penaltyGroups)): ?>
                        <div class="records-group" style="background:#fff;">
                            <div style="padding: 10px 4px; font-weight: 700; color: #555;">
                                No penalty records found for this station.
                            </div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($penaltyGroups as $group): ?>
                            <?php $rows = $penaltyData[$group['id']] ?? []; ?>
                            <div class="records-group">
                                <div class="records-group-head">
                                    <span class="records-badge"><?php echo htmlspecialchars($group['label']); ?></span>
                                    <span class="text-sm text-gray-500"><?php echo count($rows); ?> record(s)</span>
                                </div>

                                <div class="records-table-wrap">
                                        <table class="records-table js-records-table" id="records-table-<?php echo (int)$group['id']; ?>">
                                        <thead>
                                            <tr>
                                                <th style="width: 18%;">Penalty Date</th>
                                                <th style="width: 18%;">Penalty Amount</th>
                                                <th style="width: 34%;">Penalty Review</th>
                                                <th style="width: 30%;">Penalty Type</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                        <?php if (!empty($rows)): ?>
                                            <?php foreach ($rows as $row): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars((string)$row['penalty_date']); ?></td>
                                                    <td><?php echo htmlspecialchars(number_format((float)$row['penalty_amount'], 0)); ?></td>
                                                    <td><?php echo htmlspecialchars((string)$row['penalty_review']); ?></td>
                                                    <td><?php echo htmlspecialchars($group['label']); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php if (empty($rows)): ?>
                                    <div style="padding: 10px 4px; text-align: center; color: #555; font-weight: 700;">
                                        No penalty records found
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <div class="records-footer">Total Penalty : <?php echo number_format($pageTotal, 0); ?></div>
                </div>
            </div>
        </div>
    </main>
    <?php include 'footer.php'; ?>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (!window.jQuery || !jQuery.fn || !jQuery.fn.DataTable) {
        return;
    }

    jQuery('.js-records-table').each(function () {
        if (jQuery.fn.dataTable.isDataTable(this)) {
            return;
        }

        jQuery(this).DataTable({
            pageLength: 5,
            lengthChange: false,
            searching: false,
            ordering: false,
            info: true,
            autoWidth: false
        });
    });
});
</script>
</body>
</html>
