<?php
session_start();

if (!isset($_SESSION['userId']) || empty($_SESSION['userId'])) {
	header('Location: ../login.php');
	exit();
}

require_once __DIR__ . '/../config.php';

$loggedUserId = (int)$_SESSION['userId'];
$divisionId = isset($_SESSION['divisionId']) ? (int)$_SESSION['divisionId'] : 0;
$divisionName = isset($_SESSION['divisionName']) ? trim((string)$_SESSION['divisionName']) : '';
$divisionCode = isset($_SESSION['divisionCode']) ? trim((string)$_SESSION['divisionCode']) : '';
$userName = isset($_SESSION['pmc_name']) ? trim((string)$_SESSION['pmc_name']) : 'Division Manager';
$message = '';
$error = '';

function divisionNavActive(string $page): string
{
	$currentPage = basename($_SERVER['PHP_SELF']);
	return $currentPage === $page ? 'active' : '';
}

if ($divisionId === 0 && $loggedUserId > 0) {
	$userStmt = $conn->prepare('SELECT division_id, name FROM pmc_user WHERE id = ? LIMIT 1');
	if ($userStmt) {
		$userStmt->bind_param('i', $loggedUserId);
		$userStmt->execute();
		$userResult = $userStmt->get_result();
		$userRow = $userResult ? $userResult->fetch_assoc() : null;
		$userStmt->close();

		if ($userRow) {
			$divisionId = isset($userRow['division_id']) ? (int)$userRow['division_id'] : 0;
			if (!empty($userRow['name'])) {
				$userName = trim((string)$userRow['name']);
				$_SESSION['pmc_name'] = $userName;
			}
		}
	}
}

if ($divisionId > 0 && $divisionName === '') {
	$divisionStmt = $conn->prepare('SELECT division_name, short_name FROM pmc_division WHERE division_id = ? LIMIT 1');
	if ($divisionStmt) {
		$divisionStmt->bind_param('i', $divisionId);
		$divisionStmt->execute();
		$divisionResult = $divisionStmt->get_result();
		$divisionRow = $divisionResult ? $divisionResult->fetch_assoc() : null;
		$divisionStmt->close();

		if ($divisionRow) {
			$divisionName = (string)$divisionRow['division_name'];
			$divisionCode = (string)$divisionRow['short_name'];
			$_SESSION['divisionId'] = $divisionId;
			$_SESSION['divisionName'] = $divisionName;
			$_SESSION['divisionCode'] = $divisionCode;
		}
	}
}

if ($divisionName === '') {
	$divisionName = 'Division';
}
if ($divisionCode === '') {
	$divisionCode = 'DIV';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_auditor_id'])) {
	$auditorId = (int)$_POST['login_auditor_id'];
	$stationId = isset($_POST['station_id']) ? (int)$_POST['station_id'] : 0;

	$loginStmt = $conn->prepare('SELECT id, name, login_username, user_type, station_id, division_id, status FROM pmc_user WHERE id = ? AND LOWER(user_type) = "auditor" LIMIT 1');
	if ($loginStmt) {
		$loginStmt->bind_param('i', $auditorId);
		$loginStmt->execute();
		$loginResult = $loginStmt->get_result();
		$auditor = $loginResult ? $loginResult->fetch_assoc() : null;
		$loginStmt->close();

		if ($auditor) {
			session_regenerate_id(true);
			$_SESSION['pmc_logged_in'] = true;
			$_SESSION['userId'] = (int)$auditor['id'];
			$_SESSION['pmc_name'] = $auditor['name'];
			$_SESSION['pmc_username'] = $auditor['login_username'];
			$_SESSION['pmc_user_type'] = $auditor['user_type'];
			$_SESSION['db_usertype'] = $auditor['user_type'];
			$_SESSION['stationId'] = $stationId > 0 ? $stationId : (!empty($auditor['station_id']) ? (int)$auditor['station_id'] : 0);
			$_SESSION['divisionId'] = !empty($auditor['division_id']) ? (int)$auditor['division_id'] : $divisionId;

			$stationLookupId = isset($_SESSION['stationId']) ? (int)$_SESSION['stationId'] : 0;
			if ($stationLookupId > 0) {
				$stationStmt = $conn->prepare('SELECT s.station_name, s.short_name, d.division_name, d.short_name AS division_short_name FROM pmc_station s LEFT JOIN pmc_division d ON s.division_id = d.division_id WHERE s.station_id = ? LIMIT 1');
				if ($stationStmt) {
					$stationStmt->bind_param('i', $stationLookupId);
					$stationStmt->execute();
					$stationResult = $stationStmt->get_result();
					$stationRow = $stationResult ? $stationResult->fetch_assoc() : null;
					$stationStmt->close();

					if ($stationRow) {
						$_SESSION['stationName'] = (string)$stationRow['station_name'];
						$_SESSION['stationCode'] = (string)$stationRow['short_name'];
						$_SESSION['divisionName'] = (string)$stationRow['division_name'];
						$_SESSION['divisionCode'] = (string)$stationRow['division_short_name'];
					}
				}
			}

			header('Location: ../auditor/index.php');
			exit();
		}

		$error = 'Selected auditor account could not be loaded.';
	}
}

$stations = [];
if ($divisionId > 0) {
	$stationStmt = $conn->prepare('SELECT station_id, station_name, short_name, status FROM pmc_station WHERE division_id = ? ORDER BY station_name ASC');
	if ($stationStmt) {
		$stationStmt->bind_param('i', $divisionId);
		$stationStmt->execute();
		$stationResult = $stationStmt->get_result();
		while ($row = $stationResult->fetch_assoc()) {
			$stations[] = $row;
		}
		$stationStmt->close();
	}
}

$auditorsByStation = [];
if (!empty($stations)) {
	$stationIds = array_map(static function ($station) {
		return (int)$station['station_id'];
	}, $stations);

	$placeholders = implode(',', array_fill(0, count($stationIds), '?'));
	$types = str_repeat('i', count($stationIds));
	$sql = "SELECT id, name, login_username, station_id FROM pmc_user WHERE LOWER(user_type) = 'auditor' AND status = 'Active' AND station_id IN ($placeholders) ORDER BY name ASC";
	$userStmt = $conn->prepare($sql);
	if ($userStmt) {
		$userStmt->bind_param($types, ...$stationIds);
		$userStmt->execute();
		$userResult = $userStmt->get_result();
		while ($row = $userResult->fetch_assoc()) {
			$auditorsByStation[(int)$row['station_id']][] = $row;
		}
		$userStmt->close();
	}
}
?>
<!doctype html>
<html lang="en">
<head>
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />
	<title>Station Login</title>

	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css" integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" />
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css" integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg=" crossorigin="anonymous" />
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI=" crossorigin="anonymous" />
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css" />

	<style>
		:root {
			--panel-bg: #ffffff;
			--panel-border: #dbe3ee;
			--muted: #64748b;
			--title: #0f172a;
			--soft-bg: #f8fafc;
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
			padding: 14px;
		}

		.page-hero,
		.station-card,
		.auditor-card {
			background: var(--panel-bg);
			border: 1px solid var(--panel-border);
			border-radius: 18px;
			box-shadow: 0 10px 30px rgba(15, 23, 42, 0.06);
		}

		.page-hero {
			padding: 20px 22px;
			background: linear-gradient(135deg, #0f766e, #2563eb);
			color: #fff;
		}

		.page-title {
			font-size: 28px;
			font-weight: 800;
			margin: 8px 0 8px;
		}

		.page-copy {
			margin: 0;
			max-width: 840px;
			color: rgba(255,255,255,0.9);
		}

		.brand-pill {
			display: inline-flex;
			align-items: center;
			gap: 8px;
			padding: 6px 12px;
			border-radius: 999px;
			background: rgba(255,255,255,0.16);
			border: 1px solid rgba(255,255,255,0.22);
			font-size: 12px;
			font-weight: 700;
		}

		.station-card {
			padding: 16px;
			height: 100%;
		}

		.station-top {
			display: flex;
			justify-content: space-between;
			gap: 12px;
			align-items: flex-start;
			margin-bottom: 10px;
		}

		.station-title {
			font-size: 16px;
			font-weight: 800;
			color: var(--title);
		}

		.station-sub {
			font-size: 13px;
			color: var(--muted);
		}

		.auditor-card {
			padding: 12px 14px;
			margin-top: 10px;
		}

		.auditor-row {
			display: flex;
			justify-content: space-between;
			align-items: center;
			gap: 12px;
			padding: 10px 0;
			border-top: 1px solid #e2e8f0;
		}

		.auditor-row:first-child {
			border-top: 0;
		}

		.auditor-name {
			font-weight: 700;
			color: var(--title);
		}

		.auditor-user {
			font-size: 12px;
			color: var(--muted);
		}

		.btn-login-direct {
			background: #2563eb;
			border: 0;
			color: #fff;
			border-radius: 999px;
			padding: 8px 14px;
			font-weight: 700;
		}

		.btn-login-direct:hover {
			background: #1d4ed8;
			color: #fff;
		}

		.alert-soft {
			background: #eff6ff;
			color: #1d4ed8;
			border: 1px solid #bfdbfe;
			border-radius: 12px;
			padding: 12px 16px;
		}

		@media (max-width: 768px) {
			.dashboard-shell {
				padding: 10px;
			}

			.page-title {
				font-size: 24px;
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
				<div class="page-hero mb-3">
					<div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
						<div>
							<div class="brand-pill"><i class="bi bi-building"></i> <?php echo htmlspecialchars($divisionName . ' (' . $divisionCode . ')'); ?></div>
							<div class="page-title">Station Login</div>
							<p class="page-copy">Choose a station, expand the auditor users under it, and log in directly to the auditor dashboard.</p>
						</div>
						<a href="index.php" class="btn btn-light fw-bold rounded-pill"><i class="bi bi-arrow-left me-1"></i>Back to Dashboard</a>
					</div>
				</div>

				<?php if ($error !== ''): ?>
					<div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
				<?php endif; ?>

				<?php if (empty($stations)): ?>
					<div class="alert-soft text-center">No stations found for this division.</div>
				<?php else: ?>
					<div class="row g-3">
						<?php foreach ($stations as $station): ?>
							<?php $auditors = $auditorsByStation[(int)$station['station_id']] ?? []; ?>
							<div class="col-12 col-lg-6">
								<div class="station-card">
									<div class="station-top">
										<div>
											<div class="station-title"><?php echo htmlspecialchars($station['station_name']); ?></div>
											<div class="station-sub"><?php echo htmlspecialchars($station['short_name']); ?> · <?php echo htmlspecialchars($station['status']); ?></div>
										</div>
										<span class="badge text-bg-primary rounded-pill"><?php echo count($auditors); ?> auditors</span>
									</div>

									<div class="auditor-card">
										<?php if (empty($auditors)): ?>
											<div class="text-muted">No auditor users found for this station.</div>
										<?php else: ?>
											<?php foreach ($auditors as $auditor): ?>
												<div class="auditor-row">
													<div>
														<div class="auditor-name"><?php echo htmlspecialchars($auditor['name']); ?></div>
														<div class="auditor-user"><?php echo htmlspecialchars($auditor['login_username']); ?></div>
													</div>
														<form method="post" class="m-0" target="_blank">
														<input type="hidden" name="login_auditor_id" value="<?php echo (int)$auditor['id']; ?>" />
														<input type="hidden" name="station_id" value="<?php echo (int)$station['station_id']; ?>" />
														<button type="submit" class="btn-login-direct">Login</button>
													</form>
												</div>
											<?php endforeach; ?>
										<?php endif; ?>
									</div>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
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
	});
</script>
</body>
</html>
