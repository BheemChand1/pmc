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

$auditors = [];
if ($divisionId > 0) {
	$auditorStmt = $conn->prepare('SELECT u.id, u.name, u.login_username, u.email, u.phone_number, u.designation, u.status, s.station_name, s.short_name AS station_code FROM pmc_user u LEFT JOIN pmc_station s ON u.station_id = s.station_id WHERE u.division_id = ? AND LOWER(u.user_type) = "auditor" ORDER BY u.name ASC');
	if ($auditorStmt) {
		$auditorStmt->bind_param('i', $divisionId);
		$auditorStmt->execute();
		$auditorResult = $auditorStmt->get_result();
		while ($row = $auditorResult->fetch_assoc()) {
			$auditors[] = $row;
		}
		$auditorStmt->close();
	}
}
?>
<!doctype html>
<html lang="en">
<head>
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />
	<title>View CHI Auditors</title>
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css" integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" />
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css" integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg=" crossorigin="anonymous" />
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI=" crossorigin="anonymous" />
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css" />
	<style>
		body { font-family: "Source Sans 3", "Segoe UI", Tahoma, Arial, sans-serif; background: linear-gradient(180deg, #f7fafc 0%, #eef4f9 100%); }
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
		.dashboard-shell { padding: 14px; }
		.page-hero,.panel-card { background:#fff; border:1px solid #dbe3ee; border-radius:18px; box-shadow:0 10px 30px rgba(15,23,42,0.06); }
		.page-hero { padding:20px 22px; background:linear-gradient(135deg,#0f766e,#2563eb); color:#fff; }
		.page-title { font-size:28px; font-weight:800; margin:8px 0 8px; }
		.page-copy { margin:0; max-width:840px; color:rgba(255,255,255,0.9); }
		.brand-pill { display:inline-flex; align-items:center; gap:8px; padding:6px 12px; border-radius:999px; background:rgba(255,255,255,0.16); border:1px solid rgba(255,255,255,0.22); font-size:12px; font-weight:700; }
		.table-wrap { overflow:auto; }
		.auditor-table { width:100%; border-collapse:collapse; }
		.auditor-table th,.auditor-table td { padding:12px 10px; border-bottom:1px solid #e2e8f0; text-align:left; font-size:14px; }
		.auditor-table th { font-size:12px; text-transform:uppercase; letter-spacing:0.04em; color:#64748b; font-weight:800; }
		.badge-soft { display:inline-flex; align-items:center; padding:4px 10px; border-radius:999px; font-size:12px; font-weight:700; }
		.status-good { background:#dcfce7; color:#166534; }
		.status-warn { background:#fef3c7; color:#92400e; }
		.status-alert { background:#fee2e2; color:#991b1b; }
		.toolbar { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:16px; }
		.search-box { min-width:260px; max-width:360px; }
		.search-box input { width:100%; border:1px solid #cbd5e1; border-radius:999px; padding:10px 14px; }
		@media (max-width: 768px) { .dashboard-shell { padding:10px; } .page-title { font-size:24px; } .search-box { width:100%; max-width:none; } }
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
							<div class="brand-pill"><i class="bi bi-people"></i> <?php echo htmlspecialchars($divisionName . ' (' . $divisionCode . ')'); ?></div>
							<div class="page-title">View CHI Auditors</div>
							<p class="page-copy">Review all auditor users created for the current division, along with their assigned station and status.</p>
						</div>
						<a href="create_chi.php" class="btn btn-light fw-bold rounded-pill"><i class="bi bi-person-plus me-1"></i>Create Auditor</a>
					</div>
				</div>
				<div class="panel-card p-4">
					<div class="toolbar">
						<div>
							<h3 class="panel-title mb-1">Auditor Users</h3>
							<p class="panel-subtitle mb-0">Static view of auditors linked to stations in this division.</p>
						</div>
						<div class="search-box">
							<input type="text" id="auditorSearch" placeholder="Search auditor, username, station...">
						</div>
					</div>
					<div class="table-wrap">
						<table class="auditor-table" id="auditorTable">
							<thead>
								<tr>
									<th>Name</th>
									<th>Username</th>
									<th>Email</th>
									<th>Phone</th>
									<th>Designation</th>
									<th>Station</th>
									<th>Status</th>
								</tr>
							</thead>
							<tbody>
								<?php if (empty($auditors)): ?>
									<tr><td colspan="7" class="text-center text-muted py-4">No auditor users found for this division.</td></tr>
								<?php else: ?>
									<?php foreach ($auditors as $auditor): ?>
										<tr>
											<td><?php echo htmlspecialchars($auditor['name'] ?? ''); ?></td>
											<td><?php echo htmlspecialchars($auditor['login_username'] ?? ''); ?></td>
											<td><?php echo htmlspecialchars($auditor['email'] ?? ''); ?></td>
											<td><?php echo htmlspecialchars($auditor['phone_number'] ?? ''); ?></td>
											<td><?php echo htmlspecialchars($auditor['designation'] ?? 'Auditor'); ?></td>
											<td><?php echo htmlspecialchars(($auditor['station_name'] ?? 'N/A') . ($auditor['station_code'] ? ' (' . $auditor['station_code'] . ')' : '')); ?></td>
											<td>
												<?php if (($auditor['status'] ?? '') === 'Active'): ?>
													<span class="badge-soft status-good">Active</span>
												<?php else: ?>
													<span class="badge-soft status-warn">Inactive</span>
												<?php endif; ?>
											</td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</div>
			</div>
		</div>
	</main>
	<footer class="app-footer"><strong>Copyright &copy; 2014–<?php echo date('Y'); ?> <a href="#" class="text-decoration-none" style="color:#2563eb;">Beatle Analytics</a>.</strong> All rights reserved.</footer>
</div>
<script src="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/browser/overlayscrollbars.browser.es6.min.js" integrity="sha256-dghWARbRe2eLlIJ56wNB+b760ywulqK3DzZYEpsg2fQ=" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js" integrity="sha384-I7E8VVD/ismYTF4hNIPjVp/Zjvgyol6VFvRkX/vR+Vc4jQkC+hVqc2pM8ODewa9r" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.min.js" integrity="sha384-0pUGZvbkm6XF6gxjEnlmuGrJXVbNuzT9qBBavbLwCsOGabfYZo0T0to5eqruptLy" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/js/adminlte.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
	const sidebarWrapper = document.querySelector('.sidebar-wrapper');
	if (sidebarWrapper && typeof OverlayScrollbarsGlobal?.OverlayScrollbars !== 'undefined') {
		OverlayScrollbarsGlobal.OverlayScrollbars(sidebarWrapper, { scrollbars: { theme: 'os-theme-light', autoHide: 'leave', clickScroll: true } });
	}
	const search = document.getElementById('auditorSearch');
	const rows = Array.from(document.querySelectorAll('#auditorTable tbody tr'));
	if (search) {
		search.addEventListener('input', function () {
			const q = this.value.toLowerCase().trim();
			rows.forEach(row => {
				row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
			});
		});
	}
});
</script>
</body>
</html>
