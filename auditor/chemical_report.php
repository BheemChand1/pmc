<?php
session_save_path('/tmp');
session_start();

if (!isset($_SESSION['userId']) || empty($_SESSION['userId'])) {
    header('Location: ../login.php');
    exit();
}

require_once __DIR__ . '/../config.php';

$stationId = isset($_SESSION['stationId']) ? (int)$_SESSION['stationId'] : 0;
$fromDate = isset($_GET['from_date']) ? trim((string)$_GET['from_date']) : date('Y-m-d');
$tillDate = isset($_GET['till_date']) ? trim((string)$_GET['till_date']) : date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
    $fromDate = date('Y-m-d');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tillDate)) {
    $tillDate = date('Y-m-d');
}
if ($fromDate > $tillDate) {
    $tmpDate = $fromDate;
    $fromDate = $tillDate;
    $tillDate = $tmpDate;
}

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
for ($slot = 1; $slot <= 3; $slot++) {
    $shiftId = (int)$shiftColumns[$slot]['id'];
    if ($shiftId > 0) {
        $validShiftIds[$slot] = $shiftId;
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

$dayList = [];
$valueMap = [];
$auditorByDate = [];
$dayWiseTokens = [];

if ($stationId > 0 && !empty($validShiftIds)) {
    $dateCursor = new DateTime($fromDate);
    $dateEnd = new DateTime($tillDate);
    while ($dateCursor <= $dateEnd) {
        $dayList[] = $dateCursor->format('Y-m-d');
        $dateCursor->modify('+1 day');
    }

    // token-scoped report values (also accumulate date-scoped sums)
    $reportStmt = $conn->prepare('SELECT report_date, COALESCE(token_id, "N/A") AS token_id, chemical_parameter_id, shift_id, SUM(quantity_used) AS quantity_used FROM pmc_chemical_report WHERE station_id = ? AND report_date BETWEEN ? AND ? GROUP BY report_date, token_id, chemical_parameter_id, shift_id ORDER BY report_date ASC, chemical_parameter_id ASC, shift_id ASC');
    if ($reportStmt) {
        $reportStmt->bind_param('iss', $stationId, $fromDate, $tillDate);
        $reportStmt->execute();
        $reportRes = $reportStmt->get_result();
        while ($reportRes && ($reportRow = $reportRes->fetch_assoc())) {
            $reportDate = (string)($reportRow['report_date'] ?? '');
            $tokenId = trim((string)($reportRow['token_id'] ?? ''));
            if ($tokenId === '') $tokenId = 'N/A';
            $parameterId = (int)($reportRow['chemical_parameter_id'] ?? 0);
            $shiftId = (int)($reportRow['shift_id'] ?? 0);
            $quantity = (float)($reportRow['quantity_used'] ?? 0);

            if ($reportDate === '' || $parameterId <= 0 || $shiftId <= 0) {
                continue;
            }

            for ($slot = 1; $slot <= 3; $slot++) {
                if (isset($validShiftIds[$slot]) && $validShiftIds[$slot] === $shiftId) {
                    // date-scoped cumulative sum
                    if (!isset($valueMap[$reportDate][$parameterId][$slot])) $valueMap[$reportDate][$parameterId][$slot] = 0.0;
                    $valueMap[$reportDate][$parameterId][$slot] += $quantity;

                    // token-scoped value
                    $valueMapToken[$reportDate][$tokenId][$parameterId][$slot] = isset($valueMapToken[$reportDate][$tokenId][$parameterId][$slot]) ? $valueMapToken[$reportDate][$tokenId][$parameterId][$slot] + $quantity : $quantity;
                    break;
                }
            }
        }
        $reportStmt->close();
    }

    // token-scoped auditors and date-scoped fallback
    $auditorStmt = $conn->prepare('SELECT report_date, COALESCE(token_id, "N/A") AS token_id, shift_id, MAX(auditor_name) AS auditor_name FROM pmc_chemical_report WHERE station_id = ? AND report_date BETWEEN ? AND ? GROUP BY report_date, token_id, shift_id ORDER BY report_date ASC, shift_id ASC');
    if ($auditorStmt) {
        $auditorStmt->bind_param('iss', $stationId, $fromDate, $tillDate);
        $auditorStmt->execute();
        $auditorRes = $auditorStmt->get_result();
        while ($auditorRes && ($auditorRow = $auditorRes->fetch_assoc())) {
            $reportDate = (string)($auditorRow['report_date'] ?? '');
            $tokenId = trim((string)($auditorRow['token_id'] ?? ''));
            if ($tokenId === '') $tokenId = 'N/A';
            $shiftId = (int)($auditorRow['shift_id'] ?? 0);
            $auditorName = trim((string)($auditorRow['auditor_name'] ?? ''));
            if ($reportDate === '' || $shiftId <= 0 || $auditorName === '') {
                continue;
            }

            for ($slot = 1; $slot <= 3; $slot++) {
                if (isset($validShiftIds[$slot]) && $validShiftIds[$slot] === $shiftId) {
                    $auditorByToken[$reportDate][$tokenId][$slot] = $auditorName;
                    // also set date-scoped if not already set
                    if (!isset($auditorByDate[$reportDate][$slot])) {
                        $auditorByDate[$reportDate][$slot] = $auditorName;
                    }
                    break;
                }
            }
        }
        $auditorStmt->close();
    }

    // build full token list per date
    $tokenStmt = $conn->prepare('SELECT report_date, COALESCE(token_id, "N/A") AS token_id FROM pmc_chemical_report WHERE station_id = ? AND report_date BETWEEN ? AND ? ORDER BY report_date ASC, id ASC');
    if ($tokenStmt) {
        $tokenStmt->bind_param('iss', $stationId, $fromDate, $tillDate);
        $tokenStmt->execute();
        $tokenRes = $tokenStmt->get_result();
        while ($tokenRes && ($tokenRow = $tokenRes->fetch_assoc())) {
            $dateKey = (string)($tokenRow['report_date'] ?? '');
            $tid = trim((string)($tokenRow['token_id'] ?? ''));
            if ($dateKey === '') continue;
            if ($tid === '') $tid = 'N/A';
            if (!isset($tokensByDate[$dateKey])) $tokensByDate[$dateKey] = [];
            if (!in_array($tid, $tokensByDate[$dateKey], true)) $tokensByDate[$dateKey][] = $tid;
        }
        $tokenStmt->close();
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Chemical Report</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css" integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css" integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css" />
    <style>
        .chemical-page,
        .chemical-page table,
        .chemical-page input,
        .chemical-page button {
            font-family: Arial, Helvetica, sans-serif;
        }

        .chemical-page {
            padding: 10px;
        }

        .chemical-toolbar {
            display: flex;
            justify-content: center;
            margin-bottom: 8px;
        }

        .chemical-toolbar form {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            background: #edf1f5;
            border-radius: 10px;
            padding: 10px 14px;
            border: 1px solid #d2d8df;
        }

        .chemical-toolbar label {
            font-size: 12px;
            font-weight: 700;
        }

        .chemical-toolbar input {
            height: 30px;
            border: 1px solid #bbc5d0;
            border-radius: 6px;
            padding: 3px 8px;
            font-size: 12px;
        }

        .chemical-btn {
            height: 30px;
            border: 0;
            border-radius: 6px;
            background: #1f9fb7;
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            padding: 0 12px;
        }

        .chemical-sheet {
            background: #fff;
            border: 1px solid #111;
            padding: 8px 8px 14px;
            overflow-x: auto;
            margin-bottom: 16px;
            page-break-inside: avoid;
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

        .chemical-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .chemical-table th,
        .chemical-table td {
            border: 1px solid #222;
            font-size: 12px;
            line-height: 1.15;
            padding: 2px 4px;
            text-align: center;
            vertical-align: middle;
            word-break: break-word;
        }

        .chemical-table th {
            background: #f3f3f3;
            font-weight: 700;
        }

        .chemical-table .col-sno { width: 5%; }
        .chemical-table .col-desc { width: 37%; }
        .chemical-table .col-unit { width: 20%; }
        .chemical-table .col-shift { width: 9%; }
        .chemical-table .col-total { width: 10%; }

        .chemical-table .desc-cell {
            text-align: center;
            font-weight: 700;
        }

        .signature-row td {
            height: 46px;
            font-weight: 700;
        }

        .signature-footer {
            margin-top: 26px;
            display: flex;
            justify-content: space-around;
            font-size: 24px;
            font-weight: 700;
        }

        @media (max-width: 991px) {
            .chemical-page {
                padding: 8px;
            }

            .chemical-table th,
            .chemical-table td,
            .sheet-meta,
            .sheet-subtitle {
                font-size: 10px;
            }

            .signature-footer {
                font-size: 14px;
            }
        }

        @media print {
            .chemical-toolbar,
            .app-header,
            .app-sidebar,
            .app-footer {
                display: none !important;
            }

            .app-main,
            .app-content,
            .container-fluid,
            .chemical-page {
                margin: 0 !important;
                padding: 0 !important;
            }

            .chemical-sheet {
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
            <div class="container-fluid chemical-page">
                <div class="chemical-toolbar">
                    <form method="GET">
                        <label for="from_date">From Date:</label>
                        <input id="from_date" type="date" name="from_date" value="<?= htmlspecialchars($fromDate); ?>">
                        <label for="till_date">Till Date:</label>
                        <input id="till_date" type="date" name="till_date" value="<?= htmlspecialchars($tillDate); ?>">
                        <button class="chemical-btn" type="submit">Show Report</button>
                        <?php if (empty($isViewer)): ?><button id="chemicalTargetButton" class="chemical-btn" type="button" onclick="window.open('chemical_target.php', '_blank')">Set Target</button><?php endif; ?>
                        <button class="chemical-btn" type="button" onclick="window.open('chemical_summary.php', '_blank')">Summary</button>
                        <button class="chemical-btn" type="button" onclick="openPrintPage()">Print</button>
                    </form>
                </div>

                <div id="chemicalPrintFrame">
                <?php foreach ($dayList as $dayDate): ?>
                        <?php
                            $sheetTokens = $tokensByDate[$dayDate] ?? [];
                            if (empty($sheetTokens)) $sheetTokens = ['N/A'];
                            foreach ($sheetTokens as $sheetToken):
                        ?>
                        <div class="chemical-sheet">
                            <div class="sheet-heading"><?= htmlspecialchars($zoneName); ?></div>
                            <div class="sheet-tag"><span>Equipment,Consumables &amp; Chemical</span></div>
                            <div class="sheet-subtitle">Daily uses of type and quantity of consumables of environmental sanitation, mechanized cleaning and housekeeping contract at <?= htmlspecialchars($stationName); ?> Railway station</div>

                            <div class="sheet-meta">
                                <div class="sheet-meta-item">Date : <?= htmlspecialchars(date('d-m-Y', strtotime($dayDate))); ?></div>
                                <div class="sheet-meta-item">Division : <?= htmlspecialchars($divisionName); ?></div>
                                <div class="sheet-meta-item">Station : <?= htmlspecialchars($stationName); ?></div>
                                <div class="sheet-meta-item">Name Of Contractor: <?= htmlspecialchars($contractorName); ?></div>
                            </div>

                            <div class="sheet-meta" style="margin-top:0;">
                                <div class="sheet-meta-item">Token : <?= htmlspecialchars($sheetToken); ?></div>
                            </div>

                            <table class="chemical-table" aria-label="Chemical report table for <?= htmlspecialchars(date('d-m-Y', strtotime($dayDate))); ?> (token <?= htmlspecialchars($sheetToken); ?>)">
                            <thead>
                            <tr>
                                <th rowspan="2" class="col-sno">S.No</th>
                                <th rowspan="2" class="col-desc">Description Of Material</th>
                                <th rowspan="2" class="col-unit">Units</th>
                                <th colspan="3">Quantity Used</th>
                                <th rowspan="2" class="col-total">Total Qty</th>
                            </tr>
                            <tr>
                                <th class="col-shift"><?= htmlspecialchars($shiftColumns[1]['name']); ?></th>
                                <th class="col-shift"><?= htmlspecialchars($shiftColumns[2]['name']); ?></th>
                                <th class="col-shift"><?= htmlspecialchars($shiftColumns[3]['name']); ?></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php $daySno = 1; ?>
                            <?php foreach ($materialRows as $material): ?>
                                <?php
                                $parameterId = (int)($material['id'] ?? 0);
                                if ($sheetToken === 'N/A') {
                                    $qty1 = isset($valueMap[$dayDate][$parameterId][1]) ? (string)$valueMap[$dayDate][$parameterId][1] : '0';
                                    $qty2 = isset($valueMap[$dayDate][$parameterId][2]) ? (string)$valueMap[$dayDate][$parameterId][2] : '0';
                                    $qty3 = isset($valueMap[$dayDate][$parameterId][3]) ? (string)$valueMap[$dayDate][$parameterId][3] : '0';
                                } else {
                                    $qty1 = isset($valueMapToken[$dayDate][$sheetToken][$parameterId][1]) ? (string)$valueMapToken[$dayDate][$sheetToken][$parameterId][1] : '0';
                                    $qty2 = isset($valueMapToken[$dayDate][$sheetToken][$parameterId][2]) ? (string)$valueMapToken[$dayDate][$sheetToken][$parameterId][2] : '0';
                                    $qty3 = isset($valueMapToken[$dayDate][$sheetToken][$parameterId][3]) ? (string)$valueMapToken[$dayDate][$sheetToken][$parameterId][3] : '0';
                                }
                                $totalQty = (float)$qty1 + (float)$qty2 + (float)$qty3;
                                ?>
                                <tr>
                                    <td><?= $daySno++; ?></td>
                                    <td class="desc-cell"><?= htmlspecialchars((string)$material['description_of_material']); ?></td>
                                    <td><?= htmlspecialchars((string)$material['units']); ?></td>
                                    <td><?= htmlspecialchars(number_format((float)$qty1, 2, '.', '')); ?></td>
                                    <td><?= htmlspecialchars(number_format((float)$qty2, 2, '.', '')); ?></td>
                                    <td><?= htmlspecialchars(number_format((float)$qty3, 2, '.', '')); ?></td>
                                    <td><?= htmlspecialchars(number_format($totalQty, 2, '.', '')); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="signature-row">
                                <td></td>
                                <td>Name Of Auditor</td>
                                <td></td>
                                <td><?= htmlspecialchars($sheetToken === 'N/A' ? ($auditorByDate[$dayDate][1] ?? '') : ($auditorByToken[$dayDate][$sheetToken][1] ?? ($auditorByDate[$dayDate][1] ?? ''))); ?></td>
                                <td><?= htmlspecialchars($sheetToken === 'N/A' ? ($auditorByDate[$dayDate][2] ?? '') : ($auditorByToken[$dayDate][$sheetToken][2] ?? ($auditorByDate[$dayDate][2] ?? ''))); ?></td>
                                <td><?= htmlspecialchars($sheetToken === 'N/A' ? ($auditorByDate[$dayDate][3] ?? '') : ($auditorByToken[$dayDate][$sheetToken][3] ?? ($auditorByDate[$dayDate][3] ?? ''))); ?></td>
                                <td></td>
                            </tr>
                            <tr class="signature-row">
                                <td colspan="2">Signature of On DUTY SUPERVISOR</td>
                                <td></td>
                                <td></td>
                                <td></td>
                                <td colspan="2"></td>
                            </tr>
                            </tbody>
                        </table>

                        <div class="signature-footer">
                            <span>Signature of Contractor Representative</span>
                            <span>CHI IN Charge</span>
                        </div>
                        </div>
                    <?php endforeach; ?>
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
        const reportMarkup = document.getElementById('chemicalPrintFrame').innerHTML;
        const printWindow = window.open('', '_blank');

        if (!printWindow) {
            window.print();
            return;
        }

        printWindow.document.write(`
            <html>
                <head>
                    <title>Print Chemical Report</title>
                    <style>
                        @page { margin: 6mm; }
                        body { font-family: Arial, Helvetica, sans-serif; color: #111; margin: 0; }
                        .chemical-sheet { border: 1px solid #111; padding: 6px 6px 10px; margin: 0; break-after: page; page-break-after: always; }
                        .chemical-sheet:last-child { break-after: auto; page-break-after: auto; }
                        .sheet-heading { text-align: center; font-weight: 700; font-size: 14px; margin-bottom: 3px; }
                        .sheet-tag { text-align: center; margin-bottom: 4px; }
                        .sheet-tag span { display: inline-block; border: 1px solid #111; padding: 2px 12px; font-size: 12px; font-weight: 700; }
                        .sheet-subtitle { text-align: center; font-size: 11px; font-weight: 700; margin-bottom: 4px; border-bottom: 1px solid #aaa; padding-bottom: 2px; }
                        .sheet-meta { display: flex; justify-content: center; gap: 8px; flex-wrap: wrap; margin: 4px 0 6px; font-size: 10px; font-weight: 700; }
                        .sheet-meta-item { border-bottom: 1px solid #444; padding: 0 2px 1px; }
                        .chemical-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
                        .chemical-table thead { display: table-header-group; }
                        .chemical-table tbody { display: table-row-group; }
                        .chemical-table th, .chemical-table td { border: 1px solid #222; font-size: 10px; line-height: 1.08; padding: 2px 3px; text-align: center; vertical-align: middle; word-break: break-word; }
                        .chemical-table th { background: #f3f3f3; font-weight: 700; }
                        .chemical-table .col-sno { width: 5%; }
                        .chemical-table .col-desc { width: 37%; }
                        .chemical-table .col-unit { width: 20%; }
                        .chemical-table .col-shift { width: 9%; }
                        .chemical-table .col-total { width: 10%; }
                        .desc-cell { text-align: center; font-weight: 700; }
                        .signature-row td { height: 30px; font-weight: 700; }
                        .signature-footer { margin-top: 12px; display: flex; justify-content: space-around; font-size: 13px; font-weight: 700; }
                        .chemical-table tr { break-inside: avoid; page-break-inside: avoid; }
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
