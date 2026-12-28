<?php
session_save_path('/tmp');
session_start();

if (!isset($_SESSION['userId']) || empty($_SESSION['userId'])) {
    header("Location: ../login.php");
    exit();
}

require_once __DIR__ . '/../config.php';

$stationId = isset($_SESSION['stationId']) ? (int)$_SESSION['stationId'] : 0;
$stationName = isset($_SESSION['stationName']) ? trim((string)$_SESSION['stationName']) : '';

if ($stationId > 0 && $stationName === '') {
    $stationStmt = $conn->prepare("SELECT station_name, short_name FROM pmc_station WHERE station_id = ? LIMIT 1");
    if ($stationStmt) {
        $stationStmt->bind_param('i', $stationId);
        $stationStmt->execute();
        $stationResult = $stationStmt->get_result();
        $stationRow = $stationResult ? $stationResult->fetch_assoc() : null;
        $stationStmt->close();

        if ($stationRow) {
            $stationName = (string)$stationRow['station_name'];
            $_SESSION['stationName'] = $stationName;
            $_SESSION['stationCode'] = (string)$stationRow['short_name'];
        }
    }
}

if ($stationName === '') {
    $stationName = 'Unknown Station';
}

$stationCode = isset($_SESSION['stationCode']) && $_SESSION['stationCode'] !== ''
    ? (string)$_SESSION['stationCode']
    : (string)$stationId;

// Temporary static dashboard metrics.
// Compute dynamic scores for the dashboard infoboxes
include_once __DIR__ . '/score_calculations.php';

$dailySurpriseVisit = isset($dailySurpriseOverallScore) ? (float)$dailySurpriseOverallScore : 0.0;
$cleanlinessScore = isset($cleanlinessMonthlyFinalScore) ? (float)$cleanlinessMonthlyFinalScore : 0.0;
$chemicalScore = isset($chemicalMonthlyScore) ? (float)$chemicalMonthlyScore : 0.0;
$manpowerScore = isset($monthlyManpowerScore) ? (float)$monthlyManpowerScore : 0.0;
$dailyMachineScore = isset($machineReportScore) ? (float)$machineReportScore : 0.0;
$feedback = isset($feedbackMonthlyScore) ? (float)$feedbackMonthlyScore : 0.0;
$overallScore = ($dailySurpriseVisit + $cleanlinessScore + $chemicalScore + $manpowerScore + $dailyMachineScore + $feedback) / 6;

// Display month label for infoboxes (use ?month=YYYY-MM if provided)
$displayMonthLabel = date('F Y', strtotime((isset($_GET['month']) ? trim((string)$_GET['month']) : date('Y-m')) . '-01'));

// Feedback trend for the feedback chart (last 7 days) — computed in score_calculations.php
if (!isset($feedbackTrend) || !is_array($feedbackTrend)) {
    $feedbackTrend = array_fill(0, 7, 0);
}

// Build human-readable labels for the last 7 days using keys from $feedbackTrend
$feedbackTrendLabels = [];
if (is_array($feedbackTrend)) {
    $trendKeys = array_keys($feedbackTrend);
    foreach ($trendKeys as $tk) {
        $ts = strtotime($tk);
        if ($ts !== false) {
            $feedbackTrendLabels[] = date('d M', $ts);
        } else {
            $feedbackTrendLabels[] = $tk;
        }
    }
}
if (empty($feedbackTrendLabels)) {
    $feedbackTrendLabels = ['6d', '5d', '4d', '3d', '2d', 'Yesterday', 'Today'];
}

// Prepare score distribution variables (fallback to a tasteful 'No data' slice when empty)
$scoreDistributionLabels = ['Excellent', 'Very Good', 'Good', 'Average'];
$rawDist = isset($feedbackDistribution) && is_array($feedbackDistribution) ? $feedbackDistribution : ['Excellent'=>0,'Very Good'=>0,'Good'=>0,'Average'=>0];
$scoreDistributionData = array_values(array_map('intval', $rawDist));
$scoreDistributionSum = array_sum($scoreDistributionData);
if ($scoreDistributionSum <= 0) {
    // Show a single muted slice labelled 'No data' for better visuals
    $scoreDistributionLabels = ['No data'];
    $scoreDistributionData = [1];
    $scoreDistributionBg = ['#e5e7eb'];
    $scoreDistributionIsEmpty = true;
} else {
    $scoreDistributionBg = ['#3c8dbc', '#5da9d6', '#86c5e4', '#b7dcf0'];
    $scoreDistributionIsEmpty = false;
}

$recentChecks = [
    ['time' => '09:20 AM', 'zone' => 'PF-1', 'status' => 'Good', 'status_class' => 'status-good'],
    ['time' => '10:05 AM', 'zone' => 'FOB Stairs', 'status' => 'Needs Attention', 'status_class' => 'status-warn'],
    ['time' => '11:40 AM', 'zone' => 'Toilet Block A', 'status' => 'Excellent', 'status_class' => 'status-good'],
    ['time' => '12:15 PM', 'zone' => 'Concourse', 'status' => 'Average', 'status_class' => 'status-alert']
];
?>
<!doctype html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Auditor Dashboard</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css" integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css" integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css" />
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        :root {
            --panel-bg: #ffffff;
            --panel-border: #e2e8f0;
            --muted: #64748b;
            --title: #0f172a;
            --soft-bg: #f8fafc;
            --accent: #3c8dbc;
            --accent2: #2f78a5;
        }

        .dashboard-wrap {
            padding: 10px 14px 10px;
        }

        .score-grid {
            margin-bottom: 0;
        }

        .infobox-card {
            background: var(--panel-bg);
            border: 1px solid var(--panel-border);
            border-radius: 10px;
            padding: 11px 14px;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.05);
            height: 100%;
        }

        .infobox-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 5px;
        }

        .infobox-label {
            font-size: 12px;
            font-weight: 600;
            color: var(--muted);
            letter-spacing: 0.2px;
        }

        .infobox-icon {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 15px;
        }

        .infobox-value {
            font-size: 22px;
            font-weight: 700;
            color: var(--title);
            line-height: 1.1;
        }

        .infobox-foot {
            margin-top: 4px;
            font-size: 12px;
            color: var(--muted);
        }

        .infobox-foot.current {
            color: #16a34a;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .infobox-foot.current::before {
            content: "";
            width: 8px;
            height: 8px;
            background: #16a34a;
            border-radius: 50%;
            display: inline-block;
        }

        .infobox-foot-hidden {
            display: none;
        }

        .panel-card {
            margin-top: 0;
            background: var(--panel-bg);
            border: 1px solid var(--panel-border);
            border-radius: 10px;
            padding: 12px 14px;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.05);
            height: 100%;
        }

        .panel-title {
            margin: 0 0 5px;
            font-size: 15px;
            font-weight: 700;
            color: var(--title);
        }

        .panel-subtitle {
            margin-top: 0;
            margin-bottom: 7px;
            font-size: 12px;
            color: var(--muted);
        }

        .chart-box {
            height: 170px;
        }

        .compact-chart-box {
            height: 180px;
            max-width: 100%;
            margin: 0 auto;
        }

        .subscription-chart-container {
            width: 100%;
        }

        .subscription-chart-shell {
            display: flex;
            align-items: center;
            gap: 20px;
            flex-wrap: nowrap;
        }

        .progress-ring-container {
            position: relative;
            width: 100px;
            height: 100px;
            flex-shrink: 0;
        }

        .progress-ring {
            transform: rotate(-90deg);
            display: block;
            width: 100%;
            height: 100%;
        }

        .progress-ring-circle-bg {
            fill: none;
            stroke: rgba(203, 213, 225, 0.8);
            stroke-width: 6;
        }

        .progress-ring-circle {
            fill: none;
            stroke: #2ea4e9;
            stroke-width: 6;
            stroke-linecap: round;
        }

        .progress-content {
            position: absolute;
            top: 0; left: 0; right: 0; bottom: 0;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            pointer-events: none;
        }

        .progress-percentage {
            font-size: 22px;
            font-weight: 700;
            color: #2ea4e9;
            line-height: 1;
        }

        .progress-caption {
            font-size: 12px;
            color: var(--muted);
            margin-top: 2px;
        }

        .subscription-info {
            flex: 1;
            min-width: 0;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 8px 10px;
            overflow: hidden;
        }

        .subscription-info-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 6px;
            margin-top: 6px;
        }

        .subscription-info-item {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 7px 10px;
        }

        .subscription-info-label {
            font-size: 12px;
            color: var(--muted);
            margin-bottom: 3px;
        }

        .subscription-info-value {
            font-size: 14px;
            font-weight: 700;
            color: var(--title);
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            color: #166534;
            background: #dcfce7;
        }

        .datetime-box {
            background: var(--soft-bg);
            border: 1px dashed #bfdbfe;
            border-radius: 8px;
            padding: 6px 10px;
            margin-bottom: 6px;
            text-align: center;
        }

        #date {
            font-size: 14px;
            color: #1e293b;
            font-weight: 700;
        }

        #time {
            font-size: 13px;
            color: #3c8dbc;
            font-weight: 700;
            margin-top: 1px;
        }

        .insight-item {
            padding: 6px 8px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            margin-bottom: 6px;
            background: #f8fafc;
        }

        .insight-title {
            font-size: 13px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 4px;
        }

        .insight-value {
            font-size: 12px;
            color: var(--muted);
        }

        .check-list {
            list-style: none;
            margin: 0;
            padding: 0;
        }

        .check-list li {
            border-bottom: 1px solid #e2e8f0;
            padding: 7px 0;
            display: flex;
            justify-content: space-between;
            gap: 6px;
            align-items: center;
            font-size: 13px;
        }

        .check-list li:last-child {
            border-bottom: none;
        }

        .status-pill {
            border-radius: 999px;
            padding: 3px 11px;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }

        .status-good {
            background: #dcfce7;
            color: #166534;
        }

        .status-warn {
            background: #fef9c3;
            color: #854d0e;
        }

        .status-alert {
            background: #fee2e2;
            color: #991b1b;
        }

        .chart-legend-note {
            margin-top: 8px;
            font-size: 12px;
            color: var(--muted);
        }

        @media (max-width: 768px) {
            .dashboard-wrap {
                padding: 14px 12px 20px;
            }

            .chart-box {
                height: 240px;
            }
        }

        /* Make the top score boxes fit 7 in a single row on xl screens */
        .score-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
        }
        @media (min-width: 768px) {
            .score-grid { grid-template-columns: repeat(3, 1fr); }
        }
        @media (min-width: 992px) {
            .score-grid { grid-template-columns: repeat(5, 1fr); }
        }
        @media (min-width: 1200px) {
            .score-grid { grid-template-columns: repeat(7, 1fr); }
        }
        .score-grid > [class*="col-"] { padding: 0; width: auto !important; flex: 0 0 auto !important; }
        .score-grid .infobox-card { margin: 0; height: 100%; display: flex; flex-direction: column; justify-content: center; }
        .score-grid { align-items: stretch; }
    </style>
</head>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
<div class="app-wrapper">
    <?php include "header.php"; ?>

    <main class="app-main">
        <div class="app-content">
            <div class="container-fluid dashboard-wrap">
                <div class="row g-2 score-grid">
                    <div class="col-6 col-md-4 col-lg-4 col-xl-2">
                        <div class="infobox-card">
                            <div class="infobox-top">
                                <div class="infobox-label">Daily Surprise Visit</div>
                                <span class="infobox-icon" style="background:#2f78a5;"><i class="bi bi-calendar-check"></i></span>
                            </div>
                            <div class="infobox-value"><?= number_format($dailySurpriseVisit, 2); ?>%</div>
                            <div class="infobox-foot current"><?= htmlspecialchars($displayMonthLabel); ?></div>
                        </div>
                    </div>
                    <div class="col-6 col-md-4 col-lg-4 col-xl-2">
                        <div class="infobox-card">
                            <div class="infobox-top">
                                <div class="infobox-label">Cleanliness Score</div>
                                <span class="infobox-icon" style="background:#3c8dbc;"><i class="bi bi-stars"></i></span>
                            </div>
                            <div class="infobox-value"><?= number_format($cleanlinessScore, 2); ?>%</div>
                            <div class="infobox-foot current"><?= htmlspecialchars($displayMonthLabel); ?></div>
                        </div>
                    </div>
                    <div class="col-6 col-md-4 col-lg-4 col-xl-2">
                        <div class="infobox-card">
                            <div class="infobox-top">
                                <div class="infobox-label">Chemical Score</div>
                                <span class="infobox-icon" style="background:#0f766e;"><i class="bi bi-droplet-half"></i></span>
                            </div>
                            <div class="infobox-value"><?= number_format($chemicalScore, 2); ?>%</div>
                            <div class="infobox-foot current"><?= htmlspecialchars($displayMonthLabel); ?></div>
                        </div>
                    </div>
                    <div class="col-6 col-md-4 col-lg-4 col-xl-2">
                        <div class="infobox-card">
                            <div class="infobox-top">
                                <div class="infobox-label">Manpower Score</div>
                                <span class="infobox-icon" style="background:#b45309;"><i class="bi bi-people-fill"></i></span>
                            </div>
                            <div class="infobox-value"><?= number_format($manpowerScore, 2); ?>%</div>
                            <div class="infobox-foot current"><?= htmlspecialchars($displayMonthLabel); ?></div>
                        </div>
                    </div>
                    <div class="col-6 col-md-4 col-lg-4 col-xl-2">
                        <div class="infobox-card">
                            <div class="infobox-top">
                                <div class="infobox-label">Daily Machine Score</div>
                                <span class="infobox-icon" style="background:#7c3aed;"><i class="bi bi-truck"></i></span>
                            </div>
                            <div class="infobox-value"><?= number_format($dailyMachineScore, 2); ?>%</div>
                            <div class="infobox-foot current"><?= htmlspecialchars($displayMonthLabel); ?></div>
                        </div>
                    </div>
                    <div class="col-6 col-md-4 col-lg-4 col-xl-2">
                        <div class="infobox-card">
                            <div class="infobox-top">
                                <div class="infobox-label">Feedback Score</div>
                                <span class="infobox-icon" style="background:#ef4444;"><i class="bi bi-chat-left-text"></i></span>
                            </div>
                            <div class="infobox-value"><?= number_format($feedback, 2); ?>%</div>
                            <div class="infobox-foot current"><?= htmlspecialchars($displayMonthLabel); ?></div>
                        </div>
                    </div>
                    <div class="col-6 col-md-4 col-lg-4 col-xl-2">
                        <div class="infobox-card">
                            <div class="infobox-top">
                                <div class="infobox-label">Overall Score</div>
                                <span class="infobox-icon" style="background:#16a34a;"><i class="bi bi-graph-up-arrow"></i></span>
                            </div>
                            <div class="infobox-value"><?= number_format($overallScore, 2); ?>%</div>
                            <div class="infobox-foot current"><?= htmlspecialchars($displayMonthLabel); ?></div>
                        </div>
                    </div>
                </div>

                <div class="row g-2 mt-2">
                    <div class="col-xl-6">
                        <div class="panel-card">
                            <h3 class="panel-title">Monthly Performance</h3>
                            <p class="panel-subtitle">Comparison for <?= htmlspecialchars($displayMonthLabel); ?> across the five audit score categories</p>
                            <div class="chart-box compact-chart-box"><canvas id="monthlyPerformanceChart"></canvas></div>
                        </div>
                    </div>
                    <div class="col-xl-6">
                        <div class="panel-card">
                            <h3 class="panel-title">Subscription Status</h3>
                            <p class="panel-subtitle">Current station subscription snapshot</p>
                            <div class="subscription-chart-container">
                                <div class="subscription-chart-shell">
                                    <?php
                                    // Load subscription info for this station from pmc_station
                                    $subscriptionPercent = 0;
                                    $subscriptionWarning = null;
                                    $validTillDisplay = 'N/A';
                                    $daysLeft = null;
                                    $nowTs = time();

                                    if ($stationId > 0) {
                                        $subStmt = $conn->prepare('SELECT valid_from, valid_till, status FROM pmc_station WHERE station_id = ? LIMIT 1');
                                        if ($subStmt) {
                                            $subStmt->bind_param('i', $stationId);
                                            $subStmt->execute();
                                            $subRes = $subStmt->get_result();
                                            $subRow = $subRes ? $subRes->fetch_assoc() : null;
                                            $subStmt->close();

                                            if ($subRow) {
                                                $validFrom = isset($subRow['valid_from']) && $subRow['valid_from'] !== null ? $subRow['valid_from'] : null;
                                                $validTill = isset($subRow['valid_till']) && $subRow['valid_till'] !== null ? $subRow['valid_till'] : null;
                                                $statusVal = isset($subRow['status']) ? trim((string)$subRow['status']) : '';

                                                if ($validTill) {
                                                    $validTillTs = strtotime($validTill);
                                                    $daysLeft = (int) max(0, ceil(($validTillTs - $nowTs) / 86400));
                                                    $validTillDisplay = date('M j, Y', $validTillTs);

                                                    if ($validFrom) {
                                                        $validFromTs = strtotime($validFrom);
                                                        $totalDays = (int) max(1, ceil(($validTillTs - $validFromTs) / 86400));
                                                        $elapsed = max(0, min($totalDays, $totalDays - $daysLeft));
                                                        $subscriptionPercent = (int) round(($elapsed / $totalDays) * 100);
                                                    } else {
                                                        $subscriptionPercent = ($statusVal === 'Active' || strtolower($statusVal) === 'active') ? 100 : 0;
                                                    }

                                                    // Show warning if subscription is about to expire or already expired
                                                    if ($daysLeft <= 30) {
                                                        $subscriptionWarning = [
                                                            'days_left' => $daysLeft,
                                                            'valid_till' => $validTillDisplay,
                                                        ];
                                                    }
                                                } else {
                                                    // no valid_till -> assume active with full percent
                                                    $subscriptionPercent = ($statusVal === 'Active' || strtolower($statusVal) === 'active') ? 100 : 0;
                                                    $validTillDisplay = 'Not set';
                                                }
                                            }
                                        }
                                    }
                                    ?>
                                    <div class="progress-ring-container">
                                        <?php
                                        $ringR = 44;
                                        $ringCirc = 2 * pi() * $ringR;
                                        $dashArray = round($ringCirc, 1);
                                        $pct = isset($subscriptionPercent) ? max(0, min(100, (int)$subscriptionPercent)) : 0;
                                        $dashOffset = round($dashArray * (1 - ($pct / 100)), 1);
                                        // color by percent
                                        if ($pct >= 80) {
                                            $ringColor = '#16a34a';
                                        } elseif ($pct >= 50) {
                                            $ringColor = '#2ea4e9';
                                        } else {
                                            $ringColor = '#ef4444';
                                        }
                                        ?>
                                        <svg class="progress-ring" width="100" height="100" viewBox="0 0 100 100" aria-hidden="true">
                                            <circle class="progress-ring-circle-bg" cx="50" cy="50" r="44"></circle>
                                            <circle class="progress-ring-circle" cx="50" cy="50" r="44" stroke-dasharray="<?= $dashArray; ?>" stroke-dashoffset="<?= $dashOffset; ?>" style="stroke: <?= $ringColor; ?>;"></circle>
                                        </svg>
                                        <div class="progress-content">
                                            <div class="progress-percentage"><?= $subscriptionPercent; ?>%</div>
                                            <div class="progress-caption">Active</div>
                                        </div>
                                    </div>

                                    <div class="subscription-info">
                                        <div><span class="status-badge">Active</span></div>
                                        <div class="subscription-info-grid">
                                            <div class="subscription-info-item">
                                                <div class="subscription-info-label">Valid Until</div>
                                                <div class="subscription-info-value"><?= htmlspecialchars($validTillDisplay); ?></div>
                                            </div>
                                            <div class="subscription-info-item">
                                                <div class="subscription-info-label">Days Left</div>
                                                <div class="subscription-info-value"><?= $daysLeft === null ? 'N/A' : ($daysLeft === 0 ? 'Expired' : (int)$daysLeft); ?></div>
                                            </div>
                                            <div class="subscription-info-item">
                                                <div class="subscription-info-label">Plan Usage</div>
                                                <div class="subscription-info-value"><?= (int)$subscriptionPercent; ?>%</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-2 mt-2">
                    <div class="col-xl-8">
                        <div class="panel-card">
                            <h3 class="panel-title">Feedback Trend</h3>
                            <p class="panel-subtitle">Last 7 days passenger feedback trend for the station</p>
                            <div class="chart-box"><canvas id="dailyPerformanceChart"></canvas></div>
                            <div class="chart-legend-note">Line shows daily aggregated feedback score (static sample).</div>
                        </div>
                    </div>
                    <div class="col-xl-4">
                        <div class="panel-card">
                            <h3 class="panel-title">Score Distribution</h3>
                            <p class="panel-subtitle">Static project split by score band</p>
                            <div class="chart-box"><canvas id="categoriesChart"></canvas></div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </main>

    <?php if (!empty($subscriptionWarning)): ?>
    <div class="modal fade" id="subscriptionExpiryModal" tabindex="-1" aria-labelledby="subscriptionExpiryModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow-lg overflow-hidden">
                <div class="modal-header <?= $subscriptionWarning['days_left'] === 0 ? 'bg-danger text-white' : 'bg-warning text-dark'; ?> py-3 px-4">
                    <div class="d-flex align-items-center gap-3">
                        <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-white bg-opacity-25" style="width:52px;height:52px;">
                            <i class="bi bi-shield-exclamation fs-4"></i>
                        </div>
                        <div>
                            <h5 class="modal-title fw-bold mb-1" id="subscriptionExpiryModalLabel">Subscription Expiring Soon</h5>
                            <div class="small opacity-75">Renew before the station is blocked from reporting</div>
                        </div>
                    </div>
                    <button type="button" class="btn-close <?= $subscriptionWarning['days_left'] === 0 ? 'btn-close-white' : ''; ?>" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4 p-md-5">
                    <div class="d-flex flex-column flex-md-row align-items-md-center gap-4">
                       
                        <div class="flex-grow-1">
                            <div class="d-inline-flex align-items-center gap-2 mb-3 px-3 py-1 rounded-pill bg-light text-secondary small fw-semibold">
                                <i class="bi bi-clock-history"></i>
                                <?php echo (int)$subscriptionWarning['days_left']; ?> day<?php echo $subscriptionWarning['days_left'] === 1 ? '' : 's'; ?> left
                            </div>
                            <p class="fs-5 fw-semibold text-dark mb-2">
                                Your station subscription <?= $subscriptionWarning['days_left'] === 0 ? 'expires today' : 'will expire in ' . (int)$subscriptionWarning['days_left'] . ' day' . ($subscriptionWarning['days_left'] === 1 ? '' : 's'); ?>.
                            </p>
                            <p class="text-muted mb-0">
                                Valid until <?= htmlspecialchars($subscriptionWarning['valid_till']); ?>. Please complete renewal now to avoid interruption in dashboard access and reporting.
                            </p>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light px-4 py-3">
                    <a href="subscription_view.php" class="btn btn-primary px-4">
                        <i class="bi bi-credit-card-2-front me-2"></i>Pay Now
                    </a>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <?php include "footer.php"; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/browser/overlayscrollbars.browser.es6.min.js" integrity="sha256-dghWARbRe2eLlIJ56wNB+b760ywulqK3DzZYEpsg2fQ=" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js" integrity="sha384-I7E8VVD/ismYTF4hNIPjVp/Zjvgyol6VFvRkX/vR+Vc4jQkC+hVqc2pM8ODewa9r" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.min.js" integrity="sha384-0pUGZvbkm6XF6gxjEnlmuGrJXVbNuzT9qBBavbLwCsOGabYfZo0T0to5eqruptLy" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/js/adminlte.js"></script>

<script>
    const SELECTOR_SIDEBAR_WRAPPER = '.sidebar-wrapper';
    document.addEventListener('DOMContentLoaded', function () {
        const subscriptionExpiryModal = document.getElementById('subscriptionExpiryModal');
        if (subscriptionExpiryModal && typeof bootstrap !== 'undefined') {
            new bootstrap.Modal(subscriptionExpiryModal).show();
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

    function updateDateTime() {
        const now = new Date();
        const dateOptions = {
            weekday: 'long',
            year: 'numeric',
            month: 'long',
            day: 'numeric'
        };
        const dateElement = document.getElementById('date');
        const timeElement = document.getElementById('time');
        if (dateElement) {
            dateElement.textContent = now.toLocaleDateString('en-US', dateOptions);
        }
        if (timeElement) {
            timeElement.textContent = now.toLocaleTimeString('en-US');
        }
    }

    updateDateTime();
    setInterval(updateDateTime, 1000);

    document.addEventListener('DOMContentLoaded', function () {
        const monthlyCtx = document.getElementById('monthlyPerformanceChart');
        const dailyCtx = document.getElementById('dailyPerformanceChart');
        const categoriesCtx = document.getElementById('categoriesChart');

        if (monthlyCtx) {
            new Chart(monthlyCtx.getContext('2d'), {
                type: 'bar',
                data: {
                    labels: ['Surprise Visit', 'Cleanliness', 'Chemical', 'Manpower', 'Machine Score'],
                        datasets: [{
                        label: 'Score (<?= htmlspecialchars($displayMonthLabel); ?>)',
                        data: [
                            <?= json_encode((float)$dailySurpriseVisit); ?>,
                            <?= json_encode((float)$cleanlinessScore); ?>,
                            <?= json_encode((float)$chemicalScore); ?>,
                            <?= json_encode((float)$manpowerScore); ?>,
                            <?= json_encode((float)$dailyMachineScore); ?>
                        ],
                        backgroundColor: '#3c8dbc',
                        borderRadius: 6,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            max: 100,
                            grid: { color: 'rgba(148, 163, 184, 0.22)' }
                        },
                        x: {
                            grid: { display: false },
                            ticks: {
                                font: { size: 10 },
                                maxRotation: 0,
                                minRotation: 0,
                                autoSkip: false
                            }
                        }
                    }
                }
            });
        }

                if (dailyCtx) {
            new Chart(dailyCtx.getContext('2d'), {
                type: 'line',
                data: {
                        labels: <?= json_encode($feedbackTrendLabels); ?>,
                    datasets: [{
                        label: 'Feedback Score (%)',
                        data: <?= json_encode(array_values(array_map('floatval', array_values($feedbackTrend)))); ?>,
                        borderColor: '#f59e0b',
                        backgroundColor: 'rgba(245, 158, 11, 0.12)',
                        fill: true,
                        tension: 0.35,
                        pointRadius: 4,
                        pointHoverRadius: 6,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            suggestedMax: 100,
                            grid: { color: 'rgba(148, 163, 184, 0.12)' }
                        },
                        x: {
                            grid: { display: false }
                        }
                    }
                }
            });
        }

        if (categoriesCtx) {
            new Chart(categoriesCtx.getContext('2d'), {
                type: 'doughnut',
                data: {
                    labels: <?= json_encode($scoreDistributionLabels); ?>,
                    datasets: [{
                        data: <?= json_encode($scoreDistributionData); ?>,
                        backgroundColor: <?= json_encode($scoreDistributionBg); ?>,
                        borderWidth: 0,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                boxWidth: 10,
                                usePointStyle: true,
                                pointStyle: 'circle'
                            }
                        }
                    },
                    cutout: '62%'
                }
            });
        }
    });
</script>
</body>
</html>
