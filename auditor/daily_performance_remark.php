<?php
session_save_path('/tmp');
session_start();

if (!isset($_SESSION['userId']) || empty($_SESSION['userId'])) {
    header('Location: ../login.php');
    exit();
}

require_once __DIR__ . '/../config.php';

$stationId = isset($_SESSION['stationId']) ? (int)$_SESSION['stationId'] : 0;
$reportDate = isset($_GET['report_date']) ? trim((string)$_GET['report_date']) : '';
$tokenId = isset($_GET['token_id']) ? trim((string)$_GET['token_id']) : '';
$parameterId = isset($_GET['parameter_id']) ? (int)$_GET['parameter_id'] : 0;
$fromDate = isset($_GET['from_date']) ? trim((string)$_GET['from_date']) : '';
$toDate = isset($_GET['to_date']) ? trim((string)$_GET['to_date']) : '';

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $reportDate)) {
    $reportDate = '';
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
    $fromDate = '';
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
    $toDate = '';
}

$backUrl = 'daily_performance.php';
if ($fromDate !== '' && $toDate !== '') {
    $backUrl .= '?from_date=' . urlencode($fromDate) . '&to_date=' . urlencode($toDate);
}

$shiftColumns = [
    1 => ['id' => 1, 'name' => 'Shift 1'],
    2 => ['id' => 2, 'name' => 'Shift 2'],
    3 => ['id' => 3, 'name' => 'Shift 3'],
];

$reportMeta = [
    'date' => $reportDate !== '' ? date('d M Y', strtotime($reportDate)) : 'N/A',
    'division' => 'N/A',
    'station' => 'N/A',
    'contractor' => 'N/A',
    'tokenId' => $tokenId !== '' ? $tokenId : 'N/A',
];

$shiftAuditors = [
    1 => 'N/A',
    2 => 'N/A',
    3 => 'N/A',
];

$errorMessage = '';

if ($stationId <= 0) {
    $errorMessage = 'Station is not mapped for this user.';
} elseif ($reportDate === '') {
    $errorMessage = 'Invalid report reference. Please open this page from the report eye button.';
} else {
    $shiftStmt = $conn->prepare("SELECT id, name FROM pmc_cleanliness_shift WHERE station_id = ? ORDER BY id ASC LIMIT 3");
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
        $shiftAuditors = [];
        $parameterRemarksByShift = [];
        for ($slot = 1; $slot <= 3; $slot++) {
            $sId = (int)($shiftColumns[$slot]['id'] ?? 0);
            if ($sId > 0) {
                $shiftAuditors[$sId] = 'N/A';
                $parameterRemarksByShift[$sId] = [];
            }
        }
    }

    $metaStmt = $conn->prepare("SELECT cr.auditor_name, pu.contract, st.station_name, st.short_name, dv.division_name FROM pmc_cleanliness_report cr LEFT JOIN pmc_user pu ON cr.user_id = pu.id LEFT JOIN pmc_station st ON cr.station_id = st.station_id LEFT JOIN pmc_division dv ON st.division_id = dv.division_id WHERE cr.station_id = ? AND cr.report_date = ? ORDER BY cr.id DESC LIMIT 1");
    if ($metaStmt) {
        $metaStmt->bind_param('is', $stationId, $reportDate);
        $metaStmt->execute();
        $metaRes = $metaStmt->get_result();
        $metaRow = $metaRes ? $metaRes->fetch_assoc() : null;
        $metaStmt->close();

        if ($metaRow) {
            $stationName = trim((string)($metaRow['station_name'] ?? ''));
            $stationCode = trim((string)($metaRow['short_name'] ?? ''));
            $reportMeta['station'] = $stationName !== ''
                ? $stationName . ($stationCode !== '' ? '-(' . $stationCode . ')' : '')
                : 'N/A';
            $reportMeta['division'] = trim((string)($metaRow['division_name'] ?? '')) !== '' ? (string)$metaRow['division_name'] : 'N/A';
            $reportMeta['contractor'] = trim((string)($metaRow['contract'] ?? '')) !== '' ? (string)$metaRow['contract'] : 'N/A';
        } else {
            $errorMessage = 'No report data found for this token/date.';
        }
    }

    $tokenSummaryStmt = $conn->prepare("SELECT COUNT(DISTINCT token_id) AS token_count, MIN(token_id) AS first_token FROM pmc_cleanliness_report WHERE station_id = ? AND report_date = ?");
    if ($tokenSummaryStmt) {
        $tokenSummaryStmt->bind_param('is', $stationId, $reportDate);
        $tokenSummaryStmt->execute();
        $tokenSummaryRes = $tokenSummaryStmt->get_result();
        $tokenSummaryRow = $tokenSummaryRes ? $tokenSummaryRes->fetch_assoc() : null;
        $tokenSummaryStmt->close();

        if ($tokenSummaryRow) {
            $tokenCount = (int)($tokenSummaryRow['token_count'] ?? 0);
            $firstToken = trim((string)($tokenSummaryRow['first_token'] ?? ''));
            if ($tokenCount > 1) {
                $reportMeta['tokenId'] = 'Multiple';
            } elseif ($tokenCount === 1) {
                $reportMeta['tokenId'] = $firstToken !== '' ? $firstToken : 'N/A';
            }
        }
    }

    $auditorStmt = $conn->prepare("SELECT shift_id, MAX(auditor_name) AS auditor_name FROM pmc_cleanliness_report WHERE station_id = ? AND report_date = ? GROUP BY shift_id ORDER BY shift_id ASC LIMIT 3");
    if ($auditorStmt) {
        $auditorStmt->bind_param('is', $stationId, $reportDate);
        $auditorStmt->execute();
        $auditorRes = $auditorStmt->get_result();

        while ($auditorRes && ($auditorRow = $auditorRes->fetch_assoc())) {
            $shiftId = (int)($auditorRow['shift_id'] ?? 0);
            $auditorName = trim((string)($auditorRow['auditor_name'] ?? ''));
            if ($shiftId > 0 && isset($shiftAuditors[$shiftId]) && $auditorName !== '') {
                $shiftAuditors[$shiftId] = $auditorName;
            }
        }

        $auditorStmt->close();
    }

    if ($parameterId > 0) {
        $parameterStmt = $conn->prepare("SELECT description FROM pmc_cleanliness_parameters WHERE id = ? LIMIT 1");
        if ($parameterStmt) {
            $parameterStmt->bind_param('i', $parameterId);
            $parameterStmt->execute();
            $parameterRes = $parameterStmt->get_result();
            $parameterRow = $parameterRes ? $parameterRes->fetch_assoc() : null;
            $parameterStmt->close();

            if ($parameterRow && trim((string)($parameterRow['description'] ?? '')) !== '') {
                $reportMeta['parameter'] = (string)$parameterRow['description'];
            }
        }
    }

    if ($errorMessage === '') {
        // Fetch parameters with remarks for each shift
        $hasParameterFilter = $parameterId > 0;
        
        $paramRemarksStmt = $conn->prepare("
            SELECT 
                cr.shift_id,
                cr.auditor_name,
                cp.id,
                cp.description,
                cr.remark
            FROM pmc_cleanliness_report cr
            INNER JOIN pmc_cleanliness_parameters cp ON cr.parameter_id = cp.id
            WHERE cr.station_id = ? AND cr.report_date = ? AND cr.remark IS NOT NULL AND cr.remark <> ''" .
            ($hasParameterFilter ? " AND cr.parameter_id = ?" : "") . "
            ORDER BY cr.shift_id ASC, cp.id ASC
        ");
        
        $parameterRemarksByShift = [];
        for ($slot = 1; $slot <= 3; $slot++) {
            $sId = (int)($shiftColumns[$slot]['id'] ?? 0);
            if ($sId > 0) {
                $parameterRemarksByShift[$sId] = [];
            }
        }
        
        if ($paramRemarksStmt) {
            if ($hasParameterFilter) {
                $paramRemarksStmt->bind_param('isi', $stationId, $reportDate, $parameterId);
            } else {
                $paramRemarksStmt->bind_param('is', $stationId, $reportDate);
            }
            $paramRemarksStmt->execute();
            $paramRemarksRes = $paramRemarksStmt->get_result();
            
            while ($paramRemarksRes && ($paramRow = $paramRemarksRes->fetch_assoc())) {
                $shiftId = (int)($paramRow['shift_id'] ?? 0);
                $paramName = trim((string)($paramRow['description'] ?? ''));
                $remark = trim((string)($paramRow['remark'] ?? ''));
                
                if ($shiftId > 0 && isset($parameterRemarksByShift[$shiftId]) && $paramName !== '' && $remark !== '') {
                    $parameterRemarksByShift[$shiftId][] = [
                        'parameter_name' => $paramName,
                        'remark' => $remark,
                    ];
                }
            }
            $paramRemarksStmt->close();
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Daily Performance Remark View</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css" integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css" integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css" />
    <style>
        .detail-page,
        .detail-page table,
        .detail-page button,
        .detail-page a {
            font-family: Arial, Helvetica, sans-serif;
        }

        .detail-page {
            padding: 12px;
        }

        .detail-topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 10px;
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            background: #198754;
            color: #fff;
            border-radius: 5px;
            padding: 7px 12px;
            font-size: 12px;
            font-weight: 600;
        }

        .back-btn:hover,
        .back-btn:focus {
            color: #fff;
            background: #157347;
        }

        .print-btn {
            border: 0;
            background: #2f80d8;
            color: #fff;
            border-radius: 5px;
            padding: 7px 12px;
            font-size: 12px;
            font-weight: 600;
        }

        .meta-strip {
            background: #eceff3;
            border: 1px solid #d7dbe0;
            text-align: center;
            padding: 5px 8px;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 10px;
            white-space: normal;
            overflow: visible;
            word-break: break-word;
        }

        .remark-box {
            background: #f8f9fa;
            border: 1px solid #d7dbe0;
            padding: 8px 10px;
            margin-bottom: 10px;
            font-size: 12px;
            border-radius: 6px;
        }

        .remark-shift-item {
            margin-top: 4px;
        }

        .shift-remarks-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 10px;
            margin-top: 10px;
        }

        .shift-remark-card {
            background: #fff;
            border: 1px solid #d7dbe0;
            border-radius: 8px;
            padding: 10px;
            min-height: 90px;
        }

        .shift-remark-title {
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 6px;
            color: #111;
        }

        .shift-remark-text {
            font-size: 12px;
            color: #333;
            white-space: pre-wrap;
            word-break: break-word;
        }

        .alert-box {
            background: #fff3cd;
            border: 1px solid #f2d699;
            color: #664d03;
            padding: 8px 10px;
            font-size: 12px;
            border-radius: 6px;
            margin-bottom: 10px;
        }

        .report-table-wrap {
            background: #fff;
            border: 1px solid #444;
            overflow-x: hidden;
        }

        .report-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 0;
            table-layout: fixed;
        }

        .report-table th,
        .report-table td {
            border: 1px solid #444;
            padding: 3px 4px;
            font-size: 11px;
            line-height: 1.15;
            vertical-align: middle;
            word-break: break-word;
            overflow-wrap: anywhere;
        }

        .report-table th {
            background: #f4f6f8;
            text-align: center;
            font-weight: 600;
        }

        .col-sno { width: 4%; text-align: center; }
        .col-desc { width: 45%; }
        .col-qty { width: 8%; text-align: center; }
        .col-frequency { width: 24%; text-align: center; }
        .col-weight { width: 7%; text-align: center; }
        .col-shift { width: 4%; text-align: center; }

        .param-remarks-table {
            width: 100%;
            border-collapse: collapse;
            background: #fff;
            border: 1px solid #d7dbe0;
            margin-bottom: 10px;
        }

        .param-remarks-table th,
        .param-remarks-table td {
            border: 1px solid #d7dbe0;
            padding: 6px 8px;
            font-size: 12px;
            text-align: left;
            line-height: 1.3;
        }

        .param-remarks-table th {
            background: #f4f6f8;
            font-weight: 600;
            text-align: center;
        }

        .param-remarks-table td {
            vertical-align: top;
            word-break: break-word;
        }

        .param-remarks-section {
            margin-bottom: 15px;
        }

        .param-remarks-section-title {
            font-size: 13px;
            font-weight: 700;
            color: #111;
            margin-bottom: 8px;
            padding: 5px 8px;
            background: #e8f0f7;
            border-radius: 4px;
        }

        @media print {
            .detail-topbar,
            .app-header,
            .app-sidebar,
            .app-footer {
                display: none !important;
            }

            html,
            body,
            .app-wrapper,
            .app-main,
            .app-content,
            .container-fluid,
            .detail-page {
                margin: 0 !important;
                padding: 0 !important;
                background: #fff !important;
            }
        }
    </style>
</head>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
<div class="app-wrapper">
    <?php include 'header.php'; ?>

    <main class="app-main">
        <div class="app-content">
            <div class="container-fluid detail-page">
                <div class="detail-topbar">
                    <a class="back-btn" href="<?= htmlspecialchars($backUrl); ?>"><i class="bi bi-arrow-left"></i> Back to Report</a>
                    <button type="button" class="print-btn" onclick="window.print();">Print</button>
                </div>

                <div class="meta-strip">
                    Date:<?= htmlspecialchars($reportMeta['date']); ?> &nbsp;&nbsp;
                    Division:<?= htmlspecialchars($reportMeta['division']); ?> &nbsp;&nbsp;
                    Station:<?= htmlspecialchars($reportMeta['station']); ?> &nbsp;&nbsp;
                    Contractor:<?= htmlspecialchars($reportMeta['contractor']); ?> &nbsp;&nbsp;
                    TokenId:<?= htmlspecialchars($reportMeta['tokenId']); ?>
                </div>

                <div class="remark-box">
                    <strong>Shift Parameter Remarks</strong>
                    
                    <?php for ($slot = 1; $slot <= 3; $slot++): ?>
                        <?php
                        $sId = (int)($shiftColumns[$slot]['id'] ?? 0);
                        $auditorName = ($sId > 0 && isset($shiftAuditors[$sId])) ? $shiftAuditors[$sId] : 'N/A';
                        $remarksList = ($sId > 0 && isset($parameterRemarksByShift[$sId])) ? $parameterRemarksByShift[$sId] : [];
                        ?>
                        <div class="param-remarks-section">
                            <div class="param-remarks-section-title">
                                <?= htmlspecialchars($shiftColumns[$slot]['name']); ?>
                                &nbsp;|&nbsp; Auditor: <?= htmlspecialchars($auditorName); ?>
                            </div>
                            <?php if (!empty($remarksList)): ?>
                                <table class="param-remarks-table">
                                    <thead>
                                        <tr>
                                            <th style="width: 50%;">Parameter Name</th>
                                            <th style="width: 50%;">Remark</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($remarksList as $param): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($param['parameter_name']); ?></td>
                                                <td><?= htmlspecialchars($param['remark']); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <div style="padding: 8px; color: #666; font-size: 12px;">No remarks for this shift</div>
                            <?php endif; ?>
                        </div>
                    <?php endfor; ?>
                </div>

                <?php if ($errorMessage !== ''): ?>
                    <div class="alert-box"><?= htmlspecialchars($errorMessage); ?></div>
                <?php endif; ?>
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
