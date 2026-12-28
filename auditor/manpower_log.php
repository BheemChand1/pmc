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

$reportDate = $toDate;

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

$groupMap = [];
$groupOrder = [];
$parameterColumns = [];
$providedParameterId = 0;
$absentParameterId = 0;
$daySheets = [];

if ($stationId > 0) {
    $hasParameterCode = false;
    $hasDisplayOrder = false;
    $paramMetaRes = $conn->query('SHOW COLUMNS FROM pmc_manpower_parameters');
    while ($paramMetaRes && ($metaRow = $paramMetaRes->fetch_assoc())) {
        $field = strtolower((string)($metaRow['Field'] ?? ''));
        if ($field === 'parameter_code') {
            $hasParameterCode = true;
        } elseif ($field === 'display_order') {
            $hasDisplayOrder = true;
        }
    }

    $paramSql = 'SELECT id, parameter_name';
    if ($hasParameterCode) {
        $paramSql .= ', parameter_code';
    }
    if ($hasDisplayOrder) {
        $paramSql .= ', display_order';
    }
    $paramSql .= ' FROM pmc_manpower_parameters';

    $paramOrderParts = [];
    if ($hasDisplayOrder) {
        $paramOrderParts[] = 'display_order ASC';
    }
    $paramOrderParts[] = 'id ASC';
    $paramSql .= ' ORDER BY ' . implode(', ', $paramOrderParts);

    $paramRes = $conn->query($paramSql);
    while ($paramRes && ($paramRow = $paramRes->fetch_assoc())) {
        $pid = (int)($paramRow['id'] ?? 0);
        $pname = trim((string)($paramRow['parameter_name'] ?? ''));
        if ($pid <= 0 || $pname === '') {
            continue;
        }

        $pcode = '';
        if ($hasParameterCode) {
            $pcode = strtoupper(trim((string)($paramRow['parameter_code'] ?? '')));
        }

        $parameterColumns[] = [
            'id' => $pid,
            'name' => $pname,
            'code' => $pcode,
        ];

        if ($providedParameterId === 0 && in_array($pcode, ['PROVIDED', 'PROVIDED_BY_CONTRACTOR'], true)) {
            $providedParameterId = $pid;
        }
        if ($absentParameterId === 0 && in_array($pcode, ['ABSENT', 'FOUND_ABSENT_SHIFT_CHECK', 'ABSENT_DURING_SHIFT_CHECK'], true)) {
            $absentParameterId = $pid;
        }

        $normalized = strtolower($pname);
        if ($providedParameterId === 0 && strpos($normalized, 'contractor') !== false) {
            $providedParameterId = $pid;
        }
        if ($absentParameterId === 0 && strpos($normalized, 'absent') !== false) {
            $absentParameterId = $pid;
        }
    }

    $rowIndexByKey = [];
    $rowIndexByShiftNameType = [];
    $shiftNameById = [];
    $mapStmt = $conn->prepare('SELECT s.id AS shift_id, s.shift_name, t.id AS manpower_type_id, t.type_name FROM pmc_manpower_shift s INNER JOIN pmc_manpower_shift_type_map m ON m.shift_id = s.id AND m.station_id = s.station_id INNER JOIN pmc_manpower_type t ON t.id = m.manpower_type_id AND t.is_active = 1 WHERE s.station_id = ? ORDER BY s.id ASC, t.id DESC');
    if ($mapStmt) {
        $mapStmt->bind_param('i', $stationId);
        $mapStmt->execute();
        $mapRes = $mapStmt->get_result();
        while ($mapRes && ($row = $mapRes->fetch_assoc())) {
            $shiftId = (int)($row['shift_id'] ?? 0);
            $shiftName = trim((string)($row['shift_name'] ?? ''));
            $typeId = (int)($row['manpower_type_id'] ?? 0);
            $typeName = trim((string)($row['type_name'] ?? ''));
            if ($shiftId <= 0 || $typeId <= 0 || $shiftName === '' || $typeName === '') {
                continue;
            }

            $groupKey = $shiftId . '|' . $shiftName;
            if (!isset($groupMap[$groupKey])) {
                $groupMap[$groupKey] = [
                    'shift' => $shiftName,
                    'chi' => 'CHI ' . $shiftName,
                    'rows' => [],
                ];
                $groupOrder[] = $groupKey;
            }

            $groupMap[$groupKey]['rows'][] = [
                'shift_id' => $shiftId,
                'manpower_type_id' => $typeId,
                'description' => $typeName,
                'norms' => 0,
                'actual' => 0,
                'provided' => 0,
                'absent' => 0,
                'param_values' => [],
                'auditor_name' => '',
            ];

            $rowIndexByKey[$shiftId . '|' . $typeId] = [
                'group' => $groupKey,
                'index' => count($groupMap[$groupKey]['rows']) - 1,
            ];

            $shiftNameById[$shiftId] = $shiftName;
            $nameTypeKey = strtolower(trim($shiftName)) . '|' . $typeId;
            if (!isset($rowIndexByShiftNameType[$nameTypeKey])) {
                $rowIndexByShiftNameType[$nameTypeKey] = [
                    'group' => $groupKey,
                    'index' => count($groupMap[$groupKey]['rows']) - 1,
                ];
            }
        }
        $mapStmt->close();
    }

    $targetStmt = $conn->prepare(
        'SELECT t.shift_id, t.manpower_type_id, t.target_qty
         FROM pmc_manpower_target t
         INNER JOIN (
             SELECT shift_id, manpower_type_id, MAX(target_date) AS max_target_date
             FROM pmc_manpower_target
             WHERE station_id = ?
               AND DATE_FORMAT(target_date, "%Y-%m") = DATE_FORMAT(?, "%Y-%m")
               AND target_date <= ?
             GROUP BY shift_id, manpower_type_id
         ) x ON x.shift_id = t.shift_id
            AND x.manpower_type_id = t.manpower_type_id
            AND x.max_target_date = t.target_date
         WHERE t.station_id = ?'
    );
    $reportStmtByToken = $conn->prepare('SELECT r.shift_id, r.manpower_type_id, r.parameter_id, r.quantity, r.auditor_name FROM pmc_manpower_report r WHERE r.station_id = ? AND r.report_date = ? AND r.token_id = ?');
    $reportStmtNoToken = $conn->prepare('SELECT r.shift_id, r.manpower_type_id, r.parameter_id, r.quantity, r.auditor_name FROM pmc_manpower_report r WHERE r.station_id = ? AND r.report_date = ? AND (r.token_id IS NULL OR r.token_id = "")');
    $tokenListStmt = $conn->prepare('SELECT DISTINCT COALESCE(NULLIF(r.token_id, ""), "N/A") AS token_id FROM pmc_manpower_report r WHERE r.station_id = ? AND r.report_date = ? ORDER BY r.id ASC');

    $fromTs = strtotime($fromDate);
    $toTs = strtotime($toDate);
    for ($ts = $fromTs; $ts <= $toTs; $ts += 86400) {
        $sheetDate = date('Y-m-d', $ts);
        $tokenList = [];
        if ($tokenListStmt) {
            $tokenListStmt->bind_param('is', $stationId, $sheetDate);
            $tokenListStmt->execute();
            $tokenRes = $tokenListStmt->get_result();
            while ($tokenRes && ($tokenRow = $tokenRes->fetch_assoc())) {
                $tokenValue = trim((string)($tokenRow['token_id'] ?? ''));
                if ($tokenValue === '') {
                    $tokenValue = 'N/A';
                }
                $tokenList[] = $tokenValue;
            }
        }
        if (empty($tokenList)) {
            $tokenList = ['N/A'];
        }

        foreach ($tokenList as $sheetTokenId) {
            $dayGroupMap = $groupMap;

            if ($targetStmt) {
                $targetStmt->bind_param('issi', $stationId, $sheetDate, $sheetDate, $stationId);
                $targetStmt->execute();
                $targetRes = $targetStmt->get_result();
                while ($targetRes && ($row = $targetRes->fetch_assoc())) {
                    $shiftId = (int)($row['shift_id'] ?? 0);
                    $typeId = (int)($row['manpower_type_id'] ?? 0);
                    $key = $shiftId . '|' . $typeId;
                    if (!isset($rowIndexByKey[$key])) {
                        continue;
                    }
                    $loc = $rowIndexByKey[$key];
                    $dayGroupMap[$loc['group']]['rows'][$loc['index']]['norms'] = max(0, (int)round((float)($row['target_qty'] ?? 0)));
                }
            }

            $activeReportStmt = null;
            if ($sheetTokenId === 'N/A') {
                $activeReportStmt = $reportStmtNoToken;
                if ($activeReportStmt) {
                    $activeReportStmt->bind_param('is', $stationId, $sheetDate);
                }
            } else {
                $activeReportStmt = $reportStmtByToken;
                if ($activeReportStmt) {
                    $activeReportStmt->bind_param('iss', $stationId, $sheetDate, $sheetTokenId);
                }
            }

            if ($activeReportStmt) {
                $activeReportStmt->execute();
                $reportRes = $activeReportStmt->get_result();
                while ($reportRes && ($row = $reportRes->fetch_assoc())) {
                    $sid = (int)($row['shift_id'] ?? 0);
                    $typeId = (int)($row['manpower_type_id'] ?? 0);
                    $parameterId = (int)($row['parameter_id'] ?? 0);
                    $qty = (int)round((float)($row['quantity'] ?? 0));
                    $auditorName = trim((string)($row['auditor_name'] ?? ''));
                    $key = $sid . '|' . $typeId;
                    if ($sid <= 0 || $typeId <= 0 || $parameterId <= 0) {
                        continue;
                    }

                    $loc = null;
                    if (isset($rowIndexByKey[$key])) {
                        $loc = $rowIndexByKey[$key];
                    } elseif (isset($shiftNameById[$sid])) {
                        $nameTypeKey = strtolower(trim((string)$shiftNameById[$sid])) . '|' . $typeId;
                        if (isset($rowIndexByShiftNameType[$nameTypeKey])) {
                            $loc = $rowIndexByShiftNameType[$nameTypeKey];
                        }
                    }

                    if (!$loc) {
                        continue;
                    }

                    $rowRef = &$dayGroupMap[$loc['group']]['rows'][$loc['index']];
                    $rowRef['param_values'][$parameterId] = max(0, $qty);
                    if ($rowRef['auditor_name'] === '' && $auditorName !== '') {
                        $rowRef['auditor_name'] = $auditorName;
                    }
                    unset($rowRef);
                }
            }

            foreach ($groupOrder as $groupKey) {
                if (!isset($dayGroupMap[$groupKey])) {
                    continue;
                }
                foreach ($dayGroupMap[$groupKey]['rows'] as $idx => $row) {
                    $provided = 0;
                    $absent = 0;
                    if ($providedParameterId > 0 && isset($row['param_values'][$providedParameterId])) {
                        $provided = (int)$row['param_values'][$providedParameterId];
                    }
                    if ($absentParameterId > 0 && isset($row['param_values'][$absentParameterId])) {
                        $absent = (int)$row['param_values'][$absentParameterId];
                    }

                    $dayGroupMap[$groupKey]['rows'][$idx]['provided'] = max(0, $provided);
                    $dayGroupMap[$groupKey]['rows'][$idx]['absent'] = max(0, $absent);
                    $actual = (int)$dayGroupMap[$groupKey]['rows'][$idx]['provided'] - (int)$dayGroupMap[$groupKey]['rows'][$idx]['absent'];
                    $dayGroupMap[$groupKey]['rows'][$idx]['actual'] = max(0, $actual);
                }
            }

            $groups = [];
            foreach ($groupOrder as $groupKey) {
                if (isset($dayGroupMap[$groupKey])) {
                    $groups[] = $dayGroupMap[$groupKey];
                }
            }

            $grandTotal = ['norms' => 0, 'provided' => 0, 'absent' => 0, 'actual' => 0, 'param_totals' => []];
            foreach ($parameterColumns as $paramCol) {
                $grandTotal['param_totals'][(int)$paramCol['id']] = 0;
            }
            foreach ($groups as $group) {
                foreach ($group['rows'] as $row) {
                    $grandTotal['norms'] += (int)$row['norms'];
                    $grandTotal['provided'] += (int)$row['provided'];
                    $grandTotal['absent'] += (int)$row['absent'];
                    $grandTotal['actual'] += (int)$row['actual'];
                    foreach ($parameterColumns as $paramCol) {
                        $pid = (int)$paramCol['id'];
                        $grandTotal['param_totals'][$pid] += (int)($row['param_values'][$pid] ?? 0);
                    }
                }
            }

            $daySheets[] = [
                'report_date' => $sheetDate,
                'token_id' => $sheetTokenId,
                'groups' => $groups,
                'grand_total' => $grandTotal,
            ];
        }
    }

    if ($targetStmt) {
        $targetStmt->close();
    }
    if ($reportStmtByToken) {
        $reportStmtByToken->close();
    }
    if ($reportStmtNoToken) {
        $reportStmtNoToken->close();
    }
    if ($tokenListStmt) {
        $tokenListStmt->close();
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Manpower Log</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css" integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css" integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css" />
    <style>
        .manpower-page,
        .manpower-page table,
        .manpower-page button,
        .manpower-page input {
            font-family: Arial, Helvetica, sans-serif;
        }

        .manpower-page {
            padding: 8px;
        }

        .toolbar-box {
            display: flex;
            justify-content: center;
            align-items: center;
            margin-bottom: 14px;
        }

        .toolbar-box form {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            background: #edf1f5;
            border-radius: 10px;
            padding: 10px 14px;
            border: 1px solid #d2d8df;
        }

        .toolbar-box label {
            font-size: 12px;
            font-weight: 700;
        }

        .toolbar-box input {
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
            background: #1f9fb7;
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            padding: 0 12px;
        }

        .manpower-sheet {
            background: #fff;
            border: 1px solid #111;
            padding: 8px 8px 14px;
        }

        .manpower-sheet + .manpower-sheet {
            margin-top: 14px;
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

        .manpower-table-wrap {
            overflow-x: auto;
            border: 1px solid #222;
        }

        .manpower-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1020px;
        }

        .manpower-table th,
        .manpower-table td {
            border: 1px solid #222;
            padding: 3px 4px;
            font-size: 11px;
            line-height: 1.15;
            text-align: center;
            vertical-align: middle;
            font-weight: 600;
        }

        .manpower-table th {
            background: #dbdbdb;
        }

        .col-shift { width: 130px; }
        .col-desc { width: 160px; }
        .col-norms { width: 130px; }
        .col-param { width: 200px; }
        .col-actual { width: 190px; }
        .col-sign { width: 330px; }

        .desc-cell {
            text-align: center;
        }

        .total-row td {
            background: #f7f7f7;
            font-weight: 700;
        }

        .grand-total td {
            background: #efefef;
            font-weight: 800;
        }

        .sign-green {
            color: #008000;
            font-weight: 700;
        }

        .bottom-sign {
            margin-top: 14px;
            display: flex;
            justify-content: space-around;
            align-items: flex-end;
            gap: 30px;
            font-size: 13px;
            font-weight: 600;
            text-align: center;
        }

        .sign-box {
            min-width: 260px;
        }

        .sign-line {
            margin-top: 10px;
            border-top: 1px solid #222;
            height: 1px;
        }

        @media (max-width: 991px) {
            .line-desc,
            .meta,
            .sheet-heading {
                font-size: 11px;
            }

            .manpower-table th,
            .manpower-table td {
                font-size: 10px;
            }

            .bottom-sign {
                font-size: 11px;
            }
        }

        @media print {
            .app-header,
            .app-sidebar,
            .app-footer,
            .toolbar-box {
                display: none !important;
            }

            body,
            .app-wrapper,
            .app-main,
            .app-content,
            .container-fluid,
            .manpower-page {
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
            <div class="container-fluid manpower-page">
                <div class="toolbar-box">
                    <form method="GET" action="">
                        <label for="from_date">From</label>
                        <input id="from_date" type="date" name="from_date" value="<?= htmlspecialchars($fromDate); ?>" aria-label="From Date">
                        <label for="to_date">Till</label>
                        <input id="to_date" type="date" name="to_date" value="<?= htmlspecialchars($toDate); ?>" aria-label="Till Date">
                        <button type="submit" class="tool-btn">Go</button>
                        <button type="button" class="tool-btn" onclick="openPrintPage();">Print</button>
                        <?php if (empty($isViewer)): ?>
                        <button type="button" class="tool-btn" onclick="window.open('manpower_target.php', '_blank');">Manpower Target</button>
                        <button type="button" class="tool-btn" onclick="window.open('manpower_penalty.php', '_blank');">Manpower Penalty</button>
                        <?php endif; ?>
                        <button type="button" class="tool-btn" onclick="window.open('manpower_summary.php', '_blank');">Summary</button>
                    </form>
                </div>

                <div id="manpowerPrintFrame">
                <?php foreach ($daySheets as $sheet): ?>
                <?php
                $reportDate = (string)$sheet['report_date'];
                $sheetTokenId = trim((string)($sheet['token_id'] ?? ''));
                $groups = (array)$sheet['groups'];
                $grandTotal = (array)$sheet['grand_total'];
                ?>
                <div class="manpower-sheet">
                    <div class="sheet-tag"><span>Manpower Log</span></div>
                    <div class="sheet-heading"><?= htmlspecialchars(strtoupper($zoneName)); ?></div>
                    <div class="line-desc">Daily uses of type and quantity of consumables of environmental sanitation, mechanized cleaning and housekeeping contract at <?= htmlspecialchars($stationName); ?> Railway station</div>
                    <div class="meta">
                        <strong>Date :</strong> <span class="meta-value"><?= htmlspecialchars($reportDate); ?></span>
                        <strong>Token ID :</strong> <span class="meta-value"><?= htmlspecialchars($sheetTokenId !== '' ? $sheetTokenId : 'N/A'); ?></span>
                        <strong>Division :</strong> <span class="meta-value"><?= htmlspecialchars($divisionName); ?></span>
                        <strong>Station :</strong> <span class="meta-value"><?= htmlspecialchars($stationName); ?></span>
                        <strong>Total Required Manpower :</strong> <span class="meta-value meta-wide"><?= (int)$grandTotal['norms']; ?></span>
                        <strong>Present for the Day :</strong> <span class="meta-value meta-wide"><?= (int)$grandTotal['actual']; ?></span>
                    </div>

                    <div class="manpower-table-wrap">
                        <table class="manpower-table" aria-label="Manpower log table">
                        <thead>
                        <tr>
                            <th class="col-shift">Shift</th>
                            <th class="col-desc">Description</th>
                            <th class="col-norms">To be provided as per norms</th>
                            <?php foreach ($parameterColumns as $paramCol): ?>
                                <?php $pid = (int)$paramCol['id']; ?>
                                <th class="col-param"><?= htmlspecialchars($paramCol['parameter_name'] ?? $paramCol['name']); ?></th>
                                <?php if ($absentParameterId > 0 && $pid === $absentParameterId): ?>
                                    <th class="col-actual">Actual available</th>
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <?php if ($absentParameterId <= 0): ?>
                                <th class="col-actual">Actual available</th>
                            <?php endif; ?>
                            <th class="col-sign">Signature of On duty CHI</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($groups as $group): ?>
                            <?php
                            $rows = $group['rows'];
                            $rowCount = count($rows);
                            $isGeneralShift = (stripos((string)$group['shift'], 'General (Round the clock)') === 0);
                            $groupTotal = ['norms' => 0, 'provided' => 0, 'absent' => 0, 'actual' => 0, 'param_totals' => []];
                            foreach ($parameterColumns as $paramCol) {
                                $groupTotal['param_totals'][(int)$paramCol['id']] = 0;
                            }
                            foreach ($rows as $r) {
                                $groupTotal['norms'] += (int)$r['norms'];
                                $groupTotal['provided'] += (int)$r['provided'];
                                $groupTotal['absent'] += (int)$r['absent'];
                                $groupTotal['actual'] += (int)$r['actual'];
                                foreach ($parameterColumns as $paramCol) {
                                    $pid = (int)$paramCol['id'];
                                    $groupTotal['param_totals'][$pid] += (int)($r['param_values'][$pid] ?? 0);
                                }
                            }
                            ?>
                            <?php foreach ($rows as $idx => $row): ?>
                                <tr>
                                    <?php if ($isGeneralShift): ?>
                                        <td><?= htmlspecialchars($group['shift']); ?></td>
                                    <?php elseif ($idx === 0): ?>
                                        <td rowspan="<?= (int)$rowCount; ?>"><?= htmlspecialchars($group['shift']); ?></td>
                                    <?php endif; ?>
                                    <td class="desc-cell"><?= htmlspecialchars($row['description']); ?></td>
                                    <td><?= (int)$row['norms']; ?></td>
                                    <?php $actualPrinted = false; ?>
                                    <?php foreach ($parameterColumns as $paramCol): ?>
                                        <?php $pid = (int)$paramCol['id']; ?>
                                        <td><?= (int)($row['param_values'][$pid] ?? 0); ?></td>
                                        <?php if ($absentParameterId > 0 && $pid === $absentParameterId): ?>
                                            <td><?= (int)$row['actual']; ?></td>
                                            <?php $actualPrinted = true; ?>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                    <?php if (!$actualPrinted): ?>
                                        <td><?= (int)$row['actual']; ?></td>
                                    <?php endif; ?>
                                    <?php if ($idx === 0): ?>
                                        <?php
                                        $auditorName = '';
                                        foreach ($rows as $auditRow) {
                                            $candidate = trim((string)($auditRow['auditor_name'] ?? ''));
                                            if ($candidate !== '') {
                                                $auditorName = $candidate;
                                                break;
                                            }
                                        }
                                        ?>
                                        <?php
                                            $displaySig = (string)($group['shift'] ?? '');
                                            $displayAuditor = $auditorName !== '' ? $auditorName : 'N/A';
                                            $displaySig = trim($displaySig) !== '' ? $displaySig . ' (' . $displayAuditor . ')' : $displayAuditor;
                                        ?>
                                        <td rowspan="<?= (int)$rowCount; ?>">
                                            <?= htmlspecialchars($displaySig); ?>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="total-row">
                                <td colspan="2">Total</td>
                                <td><?= (int)$groupTotal['norms']; ?></td>
                                <?php $groupActualPrinted = false; ?>
                                <?php foreach ($parameterColumns as $paramCol): ?>
                                    <?php $pid = (int)$paramCol['id']; ?>
                                    <td><?= (int)($groupTotal['param_totals'][$pid] ?? 0); ?></td>
                                    <?php if ($absentParameterId > 0 && $pid === $absentParameterId): ?>
                                        <td><?= (int)$groupTotal['actual']; ?></td>
                                        <?php $groupActualPrinted = true; ?>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                <?php if (!$groupActualPrinted): ?>
                                    <td><?= (int)$groupTotal['actual']; ?></td>
                                <?php endif; ?>
                                <td></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="grand-total">
                            <td colspan="2">Grand Total</td>
                            <td><?= (int)$grandTotal['norms']; ?></td>
                            <?php $grandActualPrinted = false; ?>
                            <?php foreach ($parameterColumns as $paramCol): ?>
                                <?php $pid = (int)$paramCol['id']; ?>
                                <td><?= (int)($grandTotal['param_totals'][$pid] ?? 0); ?></td>
                                <?php if ($absentParameterId > 0 && $pid === $absentParameterId): ?>
                                    <td><?= (int)$grandTotal['actual']; ?></td>
                                    <?php $grandActualPrinted = true; ?>
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <?php if (!$grandActualPrinted): ?>
                                <td><?= (int)$grandTotal['actual']; ?></td>
                            <?php endif; ?>
                            <td></td>
                        </tr>
                        </tbody>
                        </table>
                    </div>

                    <div class="bottom-sign">
                        <div class="sign-box">
                            <div>Signature of Contractor Representative</div>
                            <div class="sign-line"></div>
                        </div>
                        <div class="sign-box">
                            <div>CHI IN Charge</div>
                            <div class="sign-line"></div>
                        </div>
                    </div>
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
        const reportMarkup = document.getElementById('manpowerPrintFrame').innerHTML;
        const printWindow = window.open('', '_blank');

        if (!printWindow) {
            window.print();
            return;
        }

        printWindow.document.write(`
            <html>
                <head>
                    <title>Print Manpower Log</title>
                    <style>
                        @page { margin: 6mm; }
                        body { font-family: Arial, Helvetica, sans-serif; color: #111; margin: 0; }
                        .manpower-sheet { border: 1px solid #111; padding: 6px 6px 10px; margin: 0; break-after: page; page-break-after: always; }
                        .manpower-sheet:last-child { break-after: auto; page-break-after: auto; }
                        .sheet-tag { text-align: center; margin-bottom: 4px; }
                        .sheet-tag span { display: inline-block; border: 1px solid #111; padding: 2px 12px; font-size: 12px; font-weight: 700; }
                        .sheet-heading { text-align: center; font-weight: 700; font-size: 14px; margin-bottom: 3px; }
                        .line-desc { text-align: center; font-size: 11px; font-weight: 700; margin-bottom: 4px; border-bottom: 1px solid #aaa; padding-bottom: 2px; }
                        .meta { display: flex; justify-content: center; gap: 8px; flex-wrap: wrap; align-items: center; font-size: 10px; font-weight: 700; margin: 4px 0 6px; }
                        .meta-value { display: inline-block; min-width: 70px; text-align: center; border-bottom: 1px solid #444; padding: 0 2px 1px; }
                        .meta-value.meta-wide { min-width: 90px; }
                        .manpower-table-wrap { border: 1px solid #222; overflow: visible; }
                        .manpower-table { width: 100%; min-width: 0; border-collapse: collapse; table-layout: fixed; }
                        .manpower-table thead { display: table-header-group; }
                        .manpower-table tbody { display: table-row-group; }
                        .manpower-table th, .manpower-table td { border: 1px solid #222; padding: 2px 3px; font-size: 10px; line-height: 1.08; text-align: center; vertical-align: middle; font-weight: 600; word-break: break-word; }
                        .manpower-table th { background: #dbdbdb; }
                        .desc-cell { text-align: center; }
                        .total-row td, .grand-total td { background: #f3f3f3; font-weight: 700; }
                        .bottom-sign { margin-top: 12px; display: flex; justify-content: space-around; align-items: flex-end; gap: 20px; font-size: 13px; font-weight: 600; text-align: center; }
                        .sign-box { min-width: 180px; }
                        .sign-line { margin-top: 8px; border-top: 1px solid #222; height: 1px; }
                        .manpower-table tr { break-inside: avoid; page-break-inside: avoid; }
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
