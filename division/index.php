<?php
session_start();

if (!isset($_SESSION['userId']) || empty($_SESSION['userId'])) {
	header('Location: ../login.php');
	exit();
}

require_once __DIR__ . '/../config.php';

// Primary source of truth: logged-in user id
$loggedUserId = isset($_SESSION['userId']) ? (int)$_SESSION['userId'] : 0;

// sensible defaults
$userName = isset($_SESSION['pmc_name']) ? trim((string)$_SESSION['pmc_name']) : 'Division Manager';
$userType = isset($_SESSION['pmc_user_type']) ? trim((string)$_SESSION['pmc_user_type']) : '';
$stationId = isset($_SESSION['stationId']) ? (int)$_SESSION['stationId'] : 0;

function divisionNavActive(string $page): string
{
	$currentPage = basename($_SERVER['PHP_SELF']);
	return $currentPage === $page ? 'active' : '';
}

function buildStaticStationScoreProfile(int $stationId): array
{
	$profiles = [
		['surprise_visit' => 86, 'cleanliness' => 84, 'chemical' => 79, 'machinery' => 88, 'feedback' => 83, 'manpower' => 87],
		['surprise_visit' => 91, 'cleanliness' => 89, 'chemical' => 86, 'machinery' => 90, 'feedback' => 88, 'manpower' => 92],
		['surprise_visit' => 78, 'cleanliness' => 81, 'chemical' => 74, 'machinery' => 80, 'feedback' => 77, 'manpower' => 79],
		['surprise_visit' => 88, 'cleanliness' => 86, 'chemical' => 82, 'machinery' => 85, 'feedback' => 84, 'manpower' => 87],
		['surprise_visit' => 93, 'cleanliness' => 92, 'chemical' => 89, 'machinery' => 91, 'feedback' => 90, 'manpower' => 94],
		['surprise_visit' => 82, 'cleanliness' => 80, 'chemical' => 76, 'machinery' => 83, 'feedback' => 81, 'manpower' => 79],
		['surprise_visit' => 87, 'cleanliness' => 85, 'chemical' => 83, 'machinery' => 88, 'feedback' => 86, 'manpower' => 84],
		['surprise_visit' => 84, 'cleanliness' => 82, 'chemical' => 78, 'machinery' => 86, 'feedback' => 80, 'manpower' => 83],
	];

	$index = $stationId > 0 ? ($stationId - 1) % count($profiles) : 0;
	$profile = $profiles[$index];
	$profile['overall'] = (int)round(array_sum($profile) / count($profile));
	return $profile;
}

// We'll derive division info from the logged-in user
$divisionId = 0;
$divisionName = '';
$divisionCode = '';
$stationName = '';
$stationCode = '';

if ($loggedUserId > 0) {
	$uStmt = $conn->prepare('SELECT division_id, name FROM pmc_user WHERE id = ? LIMIT 1');
	if ($uStmt) {
		$uStmt->bind_param('i', $loggedUserId);
		$uStmt->execute();
		$uRes = $uStmt->get_result();
		$uRow = $uRes ? $uRes->fetch_assoc() : null;
		$uStmt->close();

		if ($uRow) {
			$divisionId = isset($uRow['division_id']) ? (int)$uRow['division_id'] : 0;
			// populate user display name in session if missing
			if (!empty($uRow['pmc_name'])) {
				$userName = trim((string)$uRow['pmc_name']);
				$_SESSION['pmc_name'] = $userName;
			}
			$_SESSION['userId'] = $loggedUserId;
		}
	}

	// Load division details
	if ($divisionId > 0) {
		$dStmt = $conn->prepare('SELECT division_name, short_name FROM pmc_division WHERE division_id = ? LIMIT 1');
		if ($dStmt) {
			$dStmt->bind_param('i', $divisionId);
			$dStmt->execute();
			$dRes = $dStmt->get_result();
			$dRow = $dRes ? $dRes->fetch_assoc() : null;
			$dStmt->close();

			if ($dRow) {
				$divisionName = (string)$dRow['division_name'];
				$divisionCode = (string)$dRow['short_name'];
				$_SESSION['divisionId'] = $divisionId;
				$_SESSION['divisionName'] = $divisionName;
				$_SESSION['divisionCode'] = $divisionCode;
			}
		}
	}
}

// Fallbacks
if ($divisionName === '') { $divisionName = 'Ahmedabad Division'; }
if ($divisionCode === '') { $divisionCode = 'ADI'; }
if ($stationName === '') { $stationName = 'Division-wide'; }
if ($stationCode === '') { $stationCode = $stationId > 0 ? (string)$stationId : 'ALL'; }

// Fetch all stations in this division with their scores
$stationBoxes = [];
$stationScores = [];
$categoryLabels = [
	'surprise_visit' => 'Surprise Visit',
	'cleanliness' => 'Cleanliness',
	'chemical' => 'Chemical',
	'machinery' => 'Machinery',
	'feedback' => 'Feedback',
	'manpower' => 'Manpower',
];
$categoryAverages = array_fill_keys(array_keys($categoryLabels), 0);
$stationChartLabels = [];
$stationChartValues = [];
$stationChartColors = [];
$divisionOverallAverage = 0;
$statusCounts = ['Stable' => 0, 'Monitor' => 0, 'Alert' => 0];

if ($divisionId > 0) {
	// Get all stations for this division from pmc_station table
	$stmt = $conn->prepare("
		SELECT station_id, station_name, short_name, status
		FROM pmc_station
		WHERE division_id = ?
		ORDER BY station_name ASC
	");
	
	if ($stmt) {
		$stmt->bind_param('i', $divisionId);
		$stmt->execute();
		$result = $stmt->get_result();
		
		while ($row = $result->fetch_assoc()) {
			$sid = (int)$row['station_id'];
			$sname = $row['station_name'];
			$scode = $row['short_name'];
			$dbStatus = $row['status'];

			$profile = buildStaticStationScoreProfile($sid);
			$score = $profile['overall'];
			
			// Determine status based on score
			$status = 'Monitor';
			$statusClass = 'status-warn';
			if ($score >= 90) {
				$status = 'Stable';
				$statusClass = 'status-good';
			} elseif ($score < 75) {
				$status = 'Alert';
				$statusClass = 'status-alert';
			}

			if (isset($statusCounts[$status])) {
				$statusCounts[$status]++;
			}
			
			$stationBoxes[] = [
				'id' => $sid,
				'name' => $sname,
				'code' => $scode,
				'profile' => $profile,
				'score' => $score,
				'status' => $status,
				'status_class' => $statusClass
			];
			
			// Also store for detailed table
			$stationScores[] = [
				'id' => $sid,
				'name' => $sname,
				'code' => $scode,
				'profile' => $profile,
				'score' => $score,
				'status' => $status,
				'status_class' => $statusClass
			];

			$stationChartLabels[] = $scode !== '' ? $scode : $sname;
			$stationChartValues[] = $score;
			$stationChartColors[] = $statusClass === 'status-good' ? '#16a34a' : ($statusClass === 'status-alert' ? '#dc2626' : '#b45309');

			foreach ($categoryAverages as $key => $value) {
				$categoryAverages[$key] += (int)$profile[$key];
			}
		}
		$stmt->close();

		$stationCount = count($stationScores);
		if ($stationCount > 0) {
			foreach ($categoryAverages as $key => $value) {
				$categoryAverages[$key] = (int)round($value / $stationCount);
			}
		}

		$divisionOverallAverage = $stationCount > 0 ? (int)round(array_sum($stationChartValues) / $stationCount) : 0;
	} else {
		$divisionOverallAverage = 0;
	}
}
?>
<!doctype html>
<html lang="en">
<head>
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />
	<title>Division Manager Dashboard</title>

	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css" integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" />
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css" integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg=" crossorigin="anonymous" />
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI=" crossorigin="anonymous" />
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css" />
	<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

	<style>
		:root {
			--panel-bg: #ffffff;
			--panel-border: #dbe3ee;
			--muted: #64748b;
			--title: #0f172a;
			--soft-bg: #f8fafc;
			--accent: #2563eb;
			--accent-2: #0f766e;
		}

		body {
			font-family: "Source Sans 3", "Segoe UI", Tahoma, Arial, sans-serif;
			background:
				radial-gradient(circle at top left, rgba(37, 99, 235, 0.12), transparent 28%),
				radial-gradient(circle at bottom right, rgba(15, 118, 110, 0.12), transparent 26%),
				linear-gradient(180deg, #f7fafc 0%, #eef4f9 100%);
		}

		.app-sidebar.division-sidebar {
			background: linear-gradient(180deg, #0f172a 0%, #1e293b 100%);
			border-right: 1px solid rgba(148, 163, 184, 0.16);
		}

		.division-sidebar .sidebar-brand {
			border-bottom: 1px solid rgba(148, 163, 184, 0.16);
		}

		.division-sidebar .brand-link {
			color: #fff;
			font-weight: 800;
		}

		.division-sidebar .sidebar-menu > .nav-item > .nav-link {
			border-radius: 12px;
			margin: 4px 10px;
			color: #cbd5e1;
		}

		.division-sidebar .sidebar-menu > .nav-item > .nav-link.active,
		.division-sidebar .sidebar-menu > .nav-item > .nav-link:hover {
			background: rgba(59, 130, 246, 0.18);
			color: #ffffff;
		}

		.division-sidebar .nav-treeview .nav-link {
			border-radius: 10px;
			margin: 3px 10px 3px 24px;
			color: #cbd5e1;
		}

		.division-sidebar .nav-treeview .nav-link.active,
		.division-sidebar .nav-treeview .nav-link:hover {
			background: rgba(15, 118, 110, 0.22);
			color: #ffffff;
		}

		.dashboard-shell {
			padding: 20px;
		}

		.panel-card {
			background: var(--panel-bg);
			border: 1px solid var(--panel-border);
			border-radius: 18px;
			box-shadow: 0 10px 30px rgba(15, 23, 42, 0.06);
			padding: 20px;
		}

		.panel-title {
			margin: 0 0 8px 0;
			font-size: 18px;
			font-weight: 800;
			color: var(--title);
		}

		.panel-subtitle {
			margin: 0 0 16px 0;
			font-size: 13px;
			color: var(--muted);
		}

		.summary-grid,
		.category-grid {
			margin-bottom: 16px;
		}

		.summary-card,
		.category-card,
		.chart-card {
			background: var(--panel-bg);
			border: 1px solid var(--panel-border);
			border-radius: 18px;
			box-shadow: 0 8px 24px rgba(15, 23, 42, 0.07);
		}

		.summary-card {
			padding: 16px 18px 15px;
			height: 100%;
			position: relative;
			overflow: hidden;
			background:
				linear-gradient(180deg, rgba(255,255,255,0.98), rgba(248,250,252,0.96)),
				radial-gradient(circle at top right, rgba(37, 99, 235, 0.10), transparent 32%);
		}

		.summary-card::before {
			content: '';
			position: absolute;
			inset: 0 auto 0 0;
			width: 4px;
			background: linear-gradient(180deg, #0f766e, #2563eb);
		}

		.summary-head {
			display: flex;
			justify-content: space-between;
			align-items: center;
			gap: 10px;
			margin-bottom: 8px;
		}

		.summary-label,
		.category-label {
			font-size: 12px;
			font-weight: 700;
			text-transform: uppercase;
			letter-spacing: 0.04em;
			color: var(--muted);
		}

		.summary-value {
			font-size: 32px;
			font-weight: 800;
			line-height: 1.05;
			color: var(--title);
			margin-top: 4px;
		}

		.summary-foot {
			font-size: 12px;
			color: var(--muted);
			margin-top: 4px;
		}

		.category-card {
			padding: 14px 16px 13px;
			position: relative;
			overflow: hidden;
			background:
				linear-gradient(180deg, #ffffff 0%, #fbfdff 100%);
		}

		.category-card::after {
			content: '';
			position: absolute;
			left: 0;
			bottom: 0;
			right: 0;
			height: 4px;
			background: linear-gradient(90deg, #0f766e, #2563eb);
		}

		.category-value {
			font-size: 25px;
			font-weight: 800;
			margin-top: 4px;
			color: #2563eb;
		}

		.score-chip-wrap {
			display: flex;
			flex-wrap: wrap;
			gap: 6px;
			margin-top: 10px;
		}

		.score-chip {
			display: inline-flex;
			align-items: center;
			justify-content: center;
			min-width: 76px;
			padding: 5px 8px;
			border-radius: 999px;
			font-size: 11px;
			font-weight: 700;
			background: #eff6ff;
			color: #1d4ed8;
		}

		.chart-card {
			padding: 18px;
			height: 100%;
		}

		.chart-box {
			height: 320px;
		}

		.chart-box.small {
			height: 280px;
		}

		.station-box {
			background: var(--panel-bg);
			border: 1px solid var(--panel-border);
			border-radius: 18px;
			padding: 16px 16px 15px;
			box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06);
			transition: all 0.3s ease;
			height: 100%;
			position: relative;
			overflow: hidden;
		}

		.station-box::before {
			content: '';
			position: absolute;
			left: 0;
			top: 0;
			right: 0;
			height: 5px;
			background: linear-gradient(90deg, #0f766e, #2563eb);
		}

		.station-box:hover {
			box-shadow: 0 14px 30px rgba(15, 23, 42, 0.12);
			transform: translateY(-3px);
		}

		.station-box-header {
			display: flex;
			justify-content: space-between;
			align-items: flex-start;
			margin-bottom: 14px;
			gap: 10px;
		}

		.station-name {
			font-size: 14px;
			font-weight: 700;
			color: var(--title);
			margin-bottom: 3px;
		}

		.station-code {
			font-size: 12px;
			color: var(--muted);
			font-weight: 600;
		}

		.station-box-body {
			text-align: center;
		}

		.station-score {
			font-size: 34px;
			font-weight: 800;
			color: #0f766e;
			line-height: 1;
			margin-bottom: 3px;
		}

		.station-score-label {
			font-size: 11px;
			text-transform: uppercase;
			letter-spacing: 0.05em;
			color: var(--muted);
			font-weight: 700;
			margin-bottom: 12px;
		}

		.station-score-dial {
			width: 72px;
			height: 72px;
			margin: 0 auto 12px;
			border-radius: 50%;
			padding: 6px;
			background: conic-gradient(#0f766e 0 var(--score-fill), #e2e8f0 var(--score-fill) 100%);
		}

		.station-score-dial-inner {
			width: 100%;
			height: 100%;
			border-radius: 50%;
			background: #fff;
			display: flex;
			flex-direction: column;
			align-items: center;
			justify-content: center;
			box-shadow: inset 0 0 0 1px rgba(148, 163, 184, 0.15);
		}

		.station-score-percent {
			font-size: 19px;
			font-weight: 800;
			line-height: 1;
			color: #0f172a;
		}

		.station-score-mini {
			font-size: 10px;
			font-weight: 700;
			text-transform: uppercase;
			color: var(--muted);
			letter-spacing: 0.04em;
		}

		.badge-soft {
			display: inline-flex;
			align-items: center;
			padding: 4px 10px;
			border-radius: 999px;
			font-size: 12px;
			font-weight: 700;
		}

		.status-good { background: #dcfce7; color: #166534; }
		.status-warn { background: #fef3c7; color: #92400e; }
		.status-alert { background: #fee2e2; color: #991b1b; }

		.station-table {
			width: 100%;
			border-collapse: collapse;
			margin-top: 8px;
		}

		.station-table th,
		.station-table td {
			padding: 12px 0;
			border-bottom: 1px solid #e2e8f0;
			text-align: left;
			font-size: 14px;
		}

		.station-table th {
			font-size: 12px;
			text-transform: uppercase;
			letter-spacing: 0.04em;
			color: var(--muted);
			font-weight: 800;
		}

		.station-table tbody tr:hover {
			background: var(--soft-bg);
		}

		.station-table td strong {
			color: #2563eb;
		}

		.alert {
			padding: 12px 16px;
			border-radius: 12px;
			border: 1px solid;
		}

		.alert-info {
			background: #eff6ff;
			color: #1d4ed8;
			border-color: #bfdbfe;
		}

		.chart-note {
			font-size: 12px;
			color: var(--muted);
			margin-top: 8px;
		}

		@media (max-width: 768px) {
			.dashboard-shell {
				padding: 12px;
			}

			.station-box {
				padding: 12px;
			}

			.station-score {
				font-size: 24px;
			}

			.panel-title {
				font-size: 16px;
			}
		}
	</style>
</head>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
<div class="app-wrapper">
	<?php include __DIR__ . '/include/navbar.php'; ?>
	<?php include __DIR__ . '/include/header.php'; ?>

	<main class="app-main">
		<div class="app-content">
			<div class="container-fluid dashboard-shell">
				<div class="row g-3 summary-grid">
					<div class="col-12 col-md-4">
						<div class="summary-card">
							<div class="summary-head">
								<div class="summary-label">Division Average Score</div>
								<span class="badge-soft status-good">Live view</span>
							</div>
							<div class="summary-value"><?php echo (int)$divisionOverallAverage; ?>%</div>
							<div class="summary-foot">Static overall score across all stations</div>
						</div>
					</div>
					<div class="col-12 col-md-4">
						<div class="summary-card">
							<div class="summary-head">
								<div class="summary-label">Stations Covered</div>
								<span class="badge-soft status-warn"><?php echo (int)$statusCounts['Monitor']; ?> watch</span>
							</div>
							<div class="summary-value"><?php echo (int)count($stationScores); ?></div>
							<div class="summary-foot">Stations loaded from pmc_station</div>
						</div>
					</div>
					<div class="col-12 col-md-4">
						<div class="summary-card">
							<div class="summary-head">
								<div class="summary-label">Score Bands</div>
								<span class="badge-soft status-alert"><?php echo (int)$statusCounts['Alert']; ?> alert</span>
							</div>
							<div class="summary-value"><?php echo (int)$statusCounts['Stable']; ?> / <?php echo (int)$statusCounts['Monitor']; ?> / <?php echo (int)$statusCounts['Alert']; ?></div>
							<div class="summary-foot">Stable / Monitor / Alert stations</div>
						</div>
					</div>
				</div>

				<div class="row g-3 category-grid mb-4">
					<?php foreach ($categoryLabels as $key => $label): ?>
						<div class="col-6 col-lg-2">
							<div class="category-card">
								<div class="category-label"><?php echo htmlspecialchars($label); ?></div>
								<div class="category-value"><?php echo (int)$categoryAverages[$key]; ?>%</div>
							</div>
						</div>
					<?php endforeach; ?>
				</div>

				<!-- Station Info Boxes - First Row -->
				<div class="row g-3 mb-4">
					<div class="col-12">
						<h2 style="font-size: 20px; font-weight: 800; color: var(--title); margin-bottom: 16px;">Stations in <?php echo htmlspecialchars($divisionName); ?></h2>
					</div>
					<?php if (count($stationBoxes) > 0): ?>
						<?php foreach ($stationBoxes as $station): ?>
							<div class="col-6 col-md-4 col-lg-3">
								<div class="station-box">
									<div class="station-box-header">
										<div>
											<div class="station-name">  <?php echo htmlspecialchars($station['name']); ?></div>
											<div class="station-code"><?php echo htmlspecialchars($station['code']); ?></div>
										</div>
										<span class="badge-soft <?php echo htmlspecialchars($station['status_class']); ?>"><?php echo htmlspecialchars($station['status']); ?></span>
									</div>
									<div class="station-box-body">
										<?php $scoreFill = max(0, min(100, (int)$station['score'])) . '%'; ?>
										<div class="station-score-dial" style="--score-fill: <?php echo htmlspecialchars($scoreFill); ?>;">
											<div class="station-score-dial-inner">
												<div class="station-score-percent"><?php echo (int)$station['score']; ?>%</div>
												<div class="station-score-mini">Overall</div>
											</div>
										</div>
										<div class="station-score"><?php echo (int)$station['score']; ?>%</div>
										<div class="station-score-label">Overall Score</div>
										<div class="score-chip-wrap">
											<span class="score-chip">SV <?php echo (int)$station['profile']['surprise_visit']; ?>%</span>
											<span class="score-chip">CL <?php echo (int)$station['profile']['cleanliness']; ?>%</span>
											<span class="score-chip">CH <?php echo (int)$station['profile']['chemical']; ?>%</span>
											<span class="score-chip">MA <?php echo (int)$station['profile']['machinery']; ?>%</span>
											<span class="score-chip">FB <?php echo (int)$station['profile']['feedback']; ?>%</span>
											<span class="score-chip">MP <?php echo (int)$station['profile']['manpower']; ?>%</span>
										</div>
									</div>
								</div>
							</div>
						<?php endforeach; ?>
					<?php else: ?>
						<div class="col-12">
							<div class="alert alert-info"><i class="bi bi-info-circle"></i> No active stations found for this division.</div>
						</div>
					<?php endif; ?>
				</div>

				<div class="row g-3 mb-4">
					<div class="col-12 col-xl-7">
						<div class="chart-card">
							<div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
								<div>
									<h3 class="panel-title mb-1">Station Overall Score Chart</h3>
									<p class="panel-subtitle mb-0">Static comparison of overall station scores for the current division.</p>
								</div>
								<span class="badge-soft status-good">Score trend</span>
							</div>
							<div class="chart-box"><canvas id="stationOverallChart"></canvas></div>
						</div>
					</div>
					<div class="col-12 col-xl-5">
						<div class="chart-card">
							<div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
								<div>
									<h3 class="panel-title mb-1">Average Category Mix</h3>
									<p class="panel-subtitle mb-0">Average static performance across surprise visit, cleanliness, chemical, machinery, feedback, and manpower.</p>
								</div>
								<span class="badge-soft status-warn">Profile view</span>
							</div>
							<div class="chart-box small"><canvas id="categoryRadarChart"></canvas></div>
							<div class="chart-note">Scores are static for now and can be wired to live calculations later.</div>
						</div>
					</div>
				</div>

				<!-- Detailed Station Scores - Second Row -->
				<div class="row g-3">
					<div class="col-12">
						<div class="panel-card">
							<h3 class="panel-title">Station-wise Scores <?php echo $_SESSION['divisionId']; ?></h3>
							<p class="panel-subtitle">Detailed breakdown of all station scores for today</p>
							<?php if (count($stationScores) > 0): ?>
								<div class="table-responsive">
									<table class="station-table">
										<thead>
											<tr>
												<th>Station Name</th>
												<th>Code</th>
												<th>Score</th>
												<th>Status</th>
											</tr>
										</thead>
										<tbody>
											<?php foreach ($stationScores as $station): ?>
												<tr>
													<td><?php echo htmlspecialchars($station['name']); ?></td>
													<td><?php echo htmlspecialchars($station['code']); ?></td>
													<td><strong><?php echo (int)$station['score']; ?>%</strong></td>
													<td><span class="badge-soft <?php echo htmlspecialchars($station['status_class']); ?>"><?php echo htmlspecialchars($station['status']); ?></span></td>
												</tr>
											<?php endforeach; ?>
										</tbody>
									</table>
								</div>
							<?php else: ?>
								<div class="alert alert-info"><i class="bi bi-info-circle"></i> No stations with scores available.</div>
							<?php endif; ?>
						</div>
					</div>
				</div>
			</div>
		</div>
	</main>

	<footer class="app-footer">
		<strong>
			Copyright &copy; 2014–<?php echo date('Y'); ?>
			<a href="#" class="text-decoration-none" style="color:#2563eb;">Beatle Analytics</a>.
		</strong>
		All rights reserved.
	</footer>
</div>

<script src="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/browser/overlayscrollbars.browser.es6.min.js" integrity="sha256-dghWARbRe2eLlIJ56wNB+b760ywulqK3DzZYEpsg2fQ=" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js" integrity="sha384-I7E8VVD/ismYTF4hNIPjVp/Zjvgyol6VFvRkX/vR+Vc4jQkC+hVqc2pM8ODewa9r" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.min.js" integrity="sha384-0pUGZvbkm6XF6gxjEnlmuGrJXVbNuzT9qBBavbLwCsOGabfYZo0T0to5eqruptLy" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/js/adminlte.js"></script>

<script>
	document.addEventListener('DOMContentLoaded', function () {
		const sidebarWrapper = document.querySelector('.sidebar-wrapper');
		if (sidebarWrapper && typeof OverlayScrollbarsGlobal?.OverlayScrollbars !== 'undefined') {
			OverlayScrollbarsGlobal.OverlayScrollbars(sidebarWrapper, {
				scrollbars: {
					theme: 'os-theme-light',
					autoHide: 'leave',
					clickScroll: true,
				},
			});
		}

		const stationOverallCanvas = document.getElementById('stationOverallChart');
		const categoryRadarCanvas = document.getElementById('categoryRadarChart');

		if (stationOverallCanvas) {
			new Chart(stationOverallCanvas, {
				type: 'bar',
				data: {
					labels: <?php echo json_encode($stationChartLabels); ?>,
					datasets: [{
						label: 'Overall Score',
						data: <?php echo json_encode($stationChartValues); ?>,
						backgroundColor: <?php echo json_encode($stationChartColors); ?>,
						borderRadius: 8,
						borderSkipped: false,
					}],
				},
				options: {
					responsive: true,
					maintainAspectRatio: false,
					plugins: {
						legend: { display: false },
					},
					scales: {
						y: {
							beginAtZero: true,
							max: 100,
							grid: { color: '#e2e8f0' },
							ticks: { color: '#64748b' },
						},
						x: {
							grid: { display: false },
							ticks: { color: '#64748b' },
						},
					},
				},
			});
		}

		if (categoryRadarCanvas) {
			new Chart(categoryRadarCanvas, {
				type: 'radar',
				data: {
					labels: <?php echo json_encode(array_values($categoryLabels)); ?>,
					datasets: [{
						label: 'Division Average',
						data: <?php echo json_encode(array_values($categoryAverages)); ?>,
						borderColor: '#2563eb',
						backgroundColor: 'rgba(37, 99, 235, 0.18)',
						pointBackgroundColor: '#0f766e',
						pointBorderColor: '#fff',
						borderWidth: 2,
					}],
				},
				options: {
					responsive: true,
					maintainAspectRatio: false,
					scales: {
						r: {
							min: 0,
							max: 100,
							grid: { color: '#e2e8f0' },
							angleLines: { color: '#cbd5e1' },
							pointLabels: { color: '#334155', font: { size: 11, weight: '600' } },
							ticks: { display: false },
						},
					},
					plugins: {
						legend: { display: false },
					},
				},
			});
		}
	});
</script>

</body>
</html>
