<?php
session_save_path('/tmp');
session_start();

if (!isset($_SESSION['userId']) || empty($_SESSION['userId'])) {
    header("Location: ../login.php");
    exit();
}

require_once __DIR__ . '/../config.php';

$stationId = isset($_SESSION['stationId']) ? (int)$_SESSION['stationId'] : 0;
$fromDate = isset($_GET['from_date']) ? trim((string)$_GET['from_date']) : date('Y-m-01');
$toDate = isset($_GET['to_date']) ? trim((string)$_GET['to_date']) : date('Y-m-t');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
    $fromDate = date('Y-m-01');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
    $toDate = date('Y-m-t');
}
if ($fromDate > $toDate) {
    $tmpDate = $fromDate;
    $fromDate = $toDate;
    $toDate = $tmpDate;
}

$stationName = isset($_SESSION['stationName']) ? trim((string)$_SESSION['stationName']) : '';
$stationCode = isset($_SESSION['stationCode']) ? trim((string)$_SESSION['stationCode']) : '';

if ($stationId > 0 && ($stationName === '' || $stationCode === '')) {
    $stationStmt = $conn->prepare("SELECT station_name, short_name FROM pmc_station WHERE station_id = ? LIMIT 1");
    if ($stationStmt) {
        $stationStmt->bind_param('i', $stationId);
        $stationStmt->execute();
        $stationResult = $stationStmt->get_result();
        $stationRow = $stationResult ? $stationResult->fetch_assoc() : null;
        $stationStmt->close();

        if ($stationRow) {
            $stationName = (string)$stationRow['station_name'];
            $stationCode = (string)$stationRow['short_name'];
            $_SESSION['stationName'] = $stationName;
            $_SESSION['stationCode'] = $stationCode;
        }
    }
}

if ($stationName === '') {
    $stationName = 'Unknown Station';
}
if ($stationCode === '') {
    $stationCode = (string)$stationId;
}

function splitChoices(?string $choices): array
{
    if ($choices === null || trim($choices) === '') {
        return [];
    }

    $parts = array_map('trim', explode(',', $choices));
    return array_values(array_filter($parts, static function ($item) {
        return $item !== '';
    }));
}

function payableGradeFromValue($value): string
{
    if ($value === null || $value === '') {
        return 'Not Available';
    }

    if (is_numeric($value)) {
        $score = (float)$value;
        if ($score >= 9 && $score <= 10) {
            return 'Excellent';
        }
        if ($score >= 7 && $score <= 8) {
            return 'Very Good';
        }
        if ($score >= 5 && $score <= 6) {
            return 'Good';
        }
        if ($score >= 3 && $score <= 4) {
            return 'Average';
        }
        if ($score >= 1 && $score <= 2) {
            return 'Poor';
        }
        return 'Not Applicable';
    }

    return (string)$value;
}

$reports = [];

if ($stationId > 0) {
    $sql = "
        SELECT
            dsv.id,
            dsv.value,
            dsv.token_id,
            dsv.auditor_name,
            dsv.created_at,
            p.parameter_name,
            sp.name AS sub_parameter_name,
            sp.choice_1,
            sp.choice_2,
            st.station_name,
            st.short_name,
            dv.division_name,
                        z.zone_name,
            pu.name AS user_name,
            pu.contract AS contractor_name
        FROM pmc_surprise_report dsv
        INNER JOIN pmc_surprise_parameter p ON dsv.parameter_id = p.id
        INNER JOIN pmc_surprise_sub_parameter sp ON dsv.sub_parameter_id = sp.id
        LEFT JOIN pmc_station st ON dsv.station_id = st.station_id
        LEFT JOIN pmc_division dv ON st.division_id = dv.division_id
                LEFT JOIN pmc_zone z ON dv.zone_id = z.zone_id
        LEFT JOIN pmc_user pu ON dsv.user_id = pu.id
        WHERE dsv.station_id = ?
          AND DATE(dsv.created_at) BETWEEN ? AND ?
        ORDER BY dsv.created_at DESC, dsv.token_id DESC, p.parameter_name ASC, sp.id ASC
    ";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('iss', $stationId, $fromDate, $toDate);
        $stmt->execute();
        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $reportDate = date('Y/m/d', strtotime((string)$row['created_at']));
            $tokenRaw = trim((string)($row['token_id'] ?? ''));
            $tokenKey = $tokenRaw !== '' ? $tokenRaw : ('NO-TOKEN-' . $reportDate . '-' . $row['id']);
            $taskName = trim((string)$row['parameter_name']);
            $qualityValue = $row['value'];

            if (!isset($reports[$tokenKey])) {
                $reportStationName = trim((string)($row['station_name'] ?? ''));
                $reportStationCode = trim((string)($row['short_name'] ?? ''));
                $reportStationLabel = $reportStationName !== ''
                    ? $reportStationName . ($reportStationCode !== '' ? ' (' . $reportStationCode . ')' : '')
                    : $stationName . ' (' . $stationCode . ')';

                $reports[$tokenKey] = [
                    'title' => trim((string)($row['zone_name'] ?? '')) !== '' ? (string)$row['zone_name'] : 'WESTERN RAILWAY',
                    'subtitle' => 'Daily Surprise Visit',
                    'date' => $reportDate,
                    'auditor' => trim((string)($row['auditor_name'] ?? '')) !== ''
                        ? (string)$row['auditor_name']
                        : (trim((string)($row['user_name'] ?? '')) !== '' ? (string)$row['user_name'] : 'N/A'),
                    'division' => trim((string)($row['division_name'] ?? '')) !== '' ? (string)$row['division_name'] : 'N/A',
                    'station' => $reportStationLabel,
                    'contractor' => trim((string)($row['contractor_name'] ?? '')) !== '' ? (string)$row['contractor_name'] : 'N/A',
                    'token_id' => $tokenRaw !== '' ? $tokenRaw : 'N/A',
                    'sections' => [],
                    'total_score' => 0,
                    'numeric_count' => 0
                ];
            }

            if (!isset($reports[$tokenKey]['sections'][$taskName])) {
                $reports[$tokenKey]['sections'][$taskName] = [];
            }

            $reports[$tokenKey]['sections'][$taskName][] = [
                'parameters' => (string)$row['sub_parameter_name'],
                'range' => splitChoices($row['choice_2'] ?? null),
                'grade' => splitChoices($row['choice_1'] ?? null),
                'quality' => (string)($qualityValue ?? ''),
                'payable' => payableGradeFromValue($qualityValue)
            ];

            if (is_numeric($qualityValue)) {
                $reports[$tokenKey]['total_score'] += (float)$qualityValue;
                $reports[$tokenKey]['numeric_count']++;
            }
        }

        $stmt->close();
    }
}

foreach ($reports as $tokenKey => $reportData) {
    $count = (int)$reportData['numeric_count'];
    $total = (float)$reportData['total_score'];
    $averagePercent = $count > 0 ? round(($total / ($count * 10)) * 100, 2) : 0;

    $reports[$tokenKey]['overall_average'] = number_format($averagePercent, 2) . '%';
    $reports[$tokenKey]['total_score'] = rtrim(rtrim(number_format($total, 2, '.', ''), '0'), '.');
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Daily Surprise Visit Report</title>

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css" integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css" integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css" />

    <style>
        .report-frame,
        .report-container,
        .report-table {
            font-family: "Source Sans 3", "Segoe UI", Tahoma, Arial, sans-serif;
            text-rendering: geometricPrecision;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }
        .report-filter {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin: 12px auto 20px;
        }
        .report-filter input[type="date"],
        .report-filter button,
        .report-filter a {
            border-radius: 6px;
            border: 1px solid #d1d5db;
            padding: 4px 12px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.15px;
            text-decoration: none;
        }
        .btn-go,
        .btn-summary {
            background-color: #3c8dbc;
            color: #fff;
            border-color: #3c8dbc !important;
        }
        .btn-print {
            background-color: #2563eb;
            color: #fff;
            border-color: #2563eb !important;
        }
        .report-frame {
            max-height: 80vh;
            overflow-y: auto;
            padding: 0 10px 24px;
        }
        .report-container {
            width: 92%;
            margin: 0 auto;
        }
        .report-title,
        .report-subtitle,
        .report-section-title,
        .report-meta,
        .report-token {
            text-align: center;
        }
        .report-title {
            margin-bottom: 2px;
            font-size: 33px;
            font-weight: 800;
            letter-spacing: 0.5px;
            color: #111827;
        }
        .report-subtitle {
            margin-bottom: 10px;
            font-size: 24px;
            font-weight: 700;
            letter-spacing: 0.2px;
            color: #1f2937;
        }
        .report-meta,
        .report-token {
            font-size: 13px;
            margin-bottom: 10px;
            font-weight: 700;
            line-height: 1.35;
            letter-spacing: 0.12px;
            color: #111827;
        }
        .report-section-title {
            margin: 16px 0 8px;
            font-size: 20px;
            font-weight: 700;
            letter-spacing: 0.2px;
            color: #1f2937;
        }
        .report-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
            table-layout: fixed;
            font-size: 13px;
            color: #111827;
        }
        .report-table,
        .report-table th,
        .report-table td {
            border: 1px solid #1f2937;
        }
        .report-table th,
        .report-table td {
            padding: 6px 5px;
            text-align: center;
            vertical-align: middle;
            line-height: 1.25;
        }
        .report-table th {
            font-weight: 800;
            letter-spacing: 0.2px;
            background: #f8fafc;
        }
        .report-table td {
            font-weight: 700;
        }
        .report-table th:nth-child(1) { width: 5%; }
        .report-table th:nth-child(2) { width: 44%; }
        .report-table th:nth-child(3) { width: 18%; }
        .report-table th:nth-child(4) { width: 11%; }
        .report-table th:nth-child(5) { width: 11%; }
        .report-table th:nth-child(6) { width: 11%; }

        .signatures {
            margin-top: 16px;
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 0.12px;
            color: #111827;
        }
        .sign-row {
            display: flex;
            justify-content: space-around;
            gap: 20px;
            margin-bottom: 12px;
        }
        .sign-line {
            border-top: 1px solid #9ca3af;
            width: 230px;
            max-width: 42%;
            margin: 0 auto;
        }
        .no-data {
            width: 92%;
            margin: 20px auto;
            border: 1px dashed #94a3b8;
            border-radius: 10px;
            background: #f8fafc;
            color: #334155;
            padding: 18px;
            text-align: center;
            font-weight: 600;
        }

        @media print {
            .no-print,
            .app-footer,
            .main-header,
            .main-sidebar {
                display: none !important;
            }
            .report-frame {
                max-height: none;
                overflow: visible;
            }
            .report-container {
                width: 100%;
                page-break-after: always;
            }
            .report-container:last-child {
                page-break-after: auto;
            }
        }

        @media (max-width: 768px) {
            .report-meta,
            .report-token,
            .report-table {
                font-size: 12px;
            }
            .report-section-title {
                font-size: 17px;
            }
            .report-title {
                font-size: 24px;
            }
            .report-subtitle {
                font-size: 17px;
            }
            .report-table th,
            .report-table td {
                padding: 5px 3px;
            }
        }
    </style>
</head>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
<div class="app-wrapper report-page">
    <?php include "header.php"; ?>

    <main class="app-main">
        <form class="report-filter no-print" method="GET">
            <label for="from_date">From:</label>
            <input type="date" id="from_date" name="from_date" value="<?= htmlspecialchars($fromDate); ?>">

            <label for="to_date">To:</label>
            <input type="date" id="to_date" name="to_date" value="<?= htmlspecialchars($toDate); ?>">

            <button type="submit" class="btn-go">Go</button>
            <a href="daily_surprise_summarry.php" target="_blank" class="btn-summary">Summary</a>
            <button type="button" class="btn-print" onclick="openPrintPage()">Print</button>
        </form>

        <div class="report-frame" id="reportFrame">
            <?php if (empty($reports)): ?>
                <div class="no-data">
                    No Daily Surprise Visit data found for <?= htmlspecialchars($stationName . ' (' . $stationCode . ')'); ?> between
                    <?= htmlspecialchars($fromDate); ?> and <?= htmlspecialchars($toDate); ?>.
                </div>
            <?php else: ?>
                <?php foreach ($reports as $report): ?>
                    <div class="report-container">
                        <h2 class="report-title"><?= htmlspecialchars($report['title']); ?></h2>
                        <h5 class="report-subtitle"><?= htmlspecialchars($report['subtitle']); ?></h5>

                        <p class="report-meta">
                            Date: <?= htmlspecialchars($report['date']); ?> |
                            Auditor: <?= htmlspecialchars($report['auditor']); ?> |
                            Division: <?= htmlspecialchars($report['division']); ?> |
                            Station: <?= htmlspecialchars($report['station']); ?> |
                            Name Of Contractor: <?= htmlspecialchars($report['contractor']); ?> |
                            Overall Average: <?= htmlspecialchars($report['overall_average']); ?> |
                            Total Score Obtained: <?= htmlspecialchars($report['total_score']); ?> |
                        </p>
                        <p class="report-token">TokenId: <?= htmlspecialchars($report['token_id']); ?></p>

                        <?php foreach ($report['sections'] as $sectionTitle => $sectionRows): ?>
                            <h4 class="report-section-title"><?= htmlspecialchars($sectionTitle); ?></h4>

                            <table class="report-table">
                                <tr>
                                    <th>S.No</th>
                                    <th>Parameters</th>
                                    <th>Range</th>
                                    <th>Grade</th>
                                    <th>Quality of Work Done</th>
                                    <th>Payable Grade</th>
                                </tr>

                                <?php $serial = 1; ?>
                                <?php foreach ($sectionRows as $row): ?>
                                    <tr>
                                        <td><?= $serial++; ?></td>
                                        <td><?= htmlspecialchars($row['parameters']); ?></td>
                                        <td><?= !empty($row['range']) ? implode('<br>', array_map('htmlspecialchars', $row['range'])) : '-'; ?></td>
                                        <td><?= !empty($row['grade']) ? implode('<br>', array_map('htmlspecialchars', $row['grade'])) : '-'; ?></td>
                                        <td><?= htmlspecialchars($row['quality'] !== '' ? $row['quality'] : '-'); ?></td>
                                        <td><?= htmlspecialchars($row['payable']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </table>
                        <?php endforeach; ?>

                        <div class="signatures">
                            <div class="sign-row">
                                <div>Signature of Contractor Representative</div>
                                <div>SCHI IN Charge</div>
                            </div>
                            <div class="sign-row">
                                <div class="sign-line"></div>
                                <div class="sign-line"></div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </main>

    <?php include "footer.php"; ?>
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

    function openPrintPage() {
        const reportMarkup = document.getElementById('reportFrame').innerHTML;
        const printWindow = window.open('', '_blank');

        printWindow.document.write(`
            <html>
                <head>
                    <title>Print Daily Surprise Visit Report</title>
                    <style>
                        body {
                            font-family: 'Source Sans 3', 'Segoe UI', Tahoma, Arial, sans-serif;
                            color: #1f2937;
                            margin: 12px;
                            text-rendering: geometricPrecision;
                            -webkit-font-smoothing: antialiased;
                            -moz-osx-font-smoothing: grayscale;
                        }
                        .report-container { width: 100%; margin: 0 auto; page-break-after: always; }
                        .report-container:last-child { page-break-after: auto; }
                        .report-title, .report-subtitle, .report-section-title, .report-meta, .report-token { text-align: center; }
                        .report-title { margin-bottom: 2px; font-size: 30px; font-weight: 800; letter-spacing: 0.5px; color: #111827; }
                        .report-subtitle { margin-bottom: 10px; font-size: 22px; font-weight: 700; letter-spacing: 0.2px; color: #1f2937; }
                        .report-meta, .report-token { font-size: 13px; margin-bottom: 10px; font-weight: 700; line-height: 1.35; letter-spacing: 0.12px; color: #111827; }
                        .report-section-title { margin: 16px 0 8px; font-size: 19px; font-weight: 700; letter-spacing: 0.2px; color: #1f2937; }
                        .report-table { width: 100%; border-collapse: collapse; margin-bottom: 16px; table-layout: fixed; font-size: 13px; color: #111827; }
                        .report-table, .report-table th, .report-table td { border: 1px solid #111827; }
                        .report-table th, .report-table td { padding: 6px 5px; text-align: center; vertical-align: middle; line-height: 1.25; }
                        .report-table th { font-weight: 800; letter-spacing: 0.2px; background: #f8fafc; }
                        .report-table td { font-weight: 700; }
                        .report-table th:nth-child(1) { width: 5%; }
                        .report-table th:nth-child(2) { width: 44%; }
                        .report-table th:nth-child(3) { width: 18%; }
                        .report-table th:nth-child(4) { width: 11%; }
                        .report-table th:nth-child(5) { width: 11%; }
                        .report-table th:nth-child(6) { width: 11%; }
                        .signatures { margin-top: 14px; font-size: 13px; font-weight: 700; letter-spacing: 0.12px; color: #111827; }
                        .sign-row { display: flex; justify-content: space-around; gap: 20px; margin-bottom: 10px; }
                        .sign-line { border-top: 1px solid #9ca3af; width: 230px; max-width: 42%; margin: 0 auto; }
                        .no-data { border: 1px dashed #94a3b8; border-radius: 10px; padding: 18px; text-align: center; font-weight: 600; }
                    </style>
                </head>
                <body>
                    ${reportMarkup}
                    <script>
                        window.onload = function() { window.print(); };
                    <\/script>
                </body>
            </html>
        `);

        printWindow.document.close();
    }
</script>
</body>
</html>
