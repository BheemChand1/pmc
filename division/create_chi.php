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

$stations = [];
if ($divisionId > 0) {
	$stationStmt = $conn->prepare('SELECT station_id, station_name, short_name, zone_id FROM pmc_station WHERE division_id = ? ORDER BY station_name ASC');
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$name = trim($_POST['name'] ?? '');
	$loginUsername = trim($_POST['login_username'] ?? '');
	$password = $_POST['password'] ?? '';
	$email = trim($_POST['email'] ?? '');
	$phoneNumber = trim($_POST['phone_number'] ?? '');
	$designation = trim($_POST['designation'] ?? 'Auditor');
	$stationIdInput = isset($_POST['station_id']) ? (int)$_POST['station_id'] : 0;
	$status = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

	if ($name === '' || $loginUsername === '' || $password === '' || $email === '' || $phoneNumber === '' || $stationIdInput <= 0) {
		$error = 'All required fields must be filled.';
	} else {
		$stationStmt = $conn->prepare('SELECT station_id, zone_id, division_id FROM pmc_station WHERE station_id = ? AND division_id = ? LIMIT 1');
		if ($stationStmt) {
			$stationStmt->bind_param('ii', $stationIdInput, $divisionId);
			$stationStmt->execute();
			$stationResult = $stationStmt->get_result();
			$stationRow = $stationResult ? $stationResult->fetch_assoc() : null;
			$stationStmt->close();

			if (!$stationRow) {
				$error = 'Selected station is not part of this division.';
			} else {
				$checkStmt = $conn->prepare('SELECT id FROM pmc_user WHERE login_username = ? LIMIT 1');
				if ($checkStmt) {
					$checkStmt->bind_param('s', $loginUsername);
					$checkStmt->execute();
					$checkResult = $checkStmt->get_result();
					$existingUser = $checkResult ? $checkResult->fetch_assoc() : null;
					$checkStmt->close();

					if ($existingUser) {
						$error = 'Login username already exists.';
					} else {
						$passwordHash = password_hash($password, PASSWORD_DEFAULT);
						$zoneId = isset($stationRow['zone_id']) ? (int)$stationRow['zone_id'] : 0;
						$userType = 'Auditor';
						$insertStmt = $conn->prepare('INSERT INTO pmc_user (name, login_username, password, email, phone_number, designation, user_type, zone_id, division_id, station_id, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
						if ($insertStmt) {
							$insertStmt->bind_param('sssssssiiis', $name, $loginUsername, $passwordHash, $email, $phoneNumber, $designation, $userType, $zoneId, $divisionId, $stationIdInput, $status);
							if ($insertStmt->execute()) {
								$message = 'Auditor user created successfully.';
								$_POST = [];
							} else {
								$error = 'Unable to create auditor user.';
							}
							$insertStmt->close();
						} else {
							$error = 'Unable to prepare insert query.';
						}
					}
				}
			}
		}
	}
}
?>
<!doctype html>
<html lang="en">
<head>
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />
	<title>Create CHI Auditor</title>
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
		.form-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:16px; }
		.field label { display:block; margin:0 0 8px; font-size:13px; font-weight:700; color:#0f172a; }
		.field input,.field select { width:100%; border:1px solid #cbd5e1; border-radius:12px; padding:11px 12px; outline:none; background:#fff; }
		.field input:focus,.field select:focus { border-color:#2563eb; box-shadow:0 0 0 3px rgba(37,99,235,0.12); }
		.full { grid-column:1 / -1; }
		.btn-primary-soft { background:#2563eb; color:#fff; border:0; border-radius:999px; padding:10px 18px; font-weight:800; }
		.btn-secondary-soft { background:#e2e8f0; color:#0f172a; border:0; border-radius:999px; padding:10px 18px; font-weight:800; }
		.alert-soft { border-radius:12px; padding:12px 14px; }
		@media (max-width: 768px) { .dashboard-shell { padding:10px; } .page-title { font-size:24px; } .form-grid { grid-template-columns:1fr; } }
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
							<div class="brand-pill"><i class="bi bi-person-plus"></i> <?php echo htmlspecialchars($divisionName . ' (' . $divisionCode . ')'); ?></div>
							<div class="page-title">Create CHI Auditor</div>
							<p class="page-copy">Create an auditor user for the current division and assign the station where the direct login should open.</p>
						</div>
						<a href="view_chi.php" class="btn btn-light fw-bold rounded-pill"><i class="bi bi-list-ul me-1"></i>View Auditors</a>
					</div>
				</div>
				<?php if ($message !== ''): ?><div class="alert alert-success alert-soft"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
				<?php if ($error !== ''): ?><div class="alert alert-danger alert-soft"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
				<div class="panel-card p-4">
					<form method="post">
						<div class="form-grid">
							<div class="field">
								<label>Name *</label>
								<input type="text" name="name" required value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>">
							</div>
							<div class="field">
								<label>Login Username *</label>
								<input type="text" name="login_username" required value="<?php echo htmlspecialchars($_POST['login_username'] ?? ''); ?>">
							</div>
							<div class="field">
								<label>Password *</label>
								<input type="password" name="password" required>
							</div>
							<div class="field">
								<label>Email *</label>
								<input type="email" name="email" required value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
							</div>
							<div class="field">
								<label>Phone Number *</label>
								<input type="text" name="phone_number" required value="<?php echo htmlspecialchars($_POST['phone_number'] ?? ''); ?>">
							</div>
							<div class="field">
								<label>Designation *</label>
								<input type="text" name="designation" required value="<?php echo htmlspecialchars($_POST['designation'] ?? 'Auditor'); ?>">
							</div>
							<div class="field">
								<label>Station *</label>
								<select name="station_id" required>
									<option value="">Select Station</option>
									<?php foreach ($stations as $station): ?>
										<option value="<?php echo (int)$station['station_id']; ?>" <?php echo ((int)($_POST['station_id'] ?? 0) === (int)$station['station_id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($station['station_name']); ?> (<?php echo htmlspecialchars($station['short_name']); ?>)</option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="field">
								<label>Status</label>
								<select name="status">
									<option value="Active" <?php echo (($_POST['status'] ?? 'Active') === 'Active') ? 'selected' : ''; ?>>Active</option>
									<option value="Inactive" <?php echo (($_POST['status'] ?? '') === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
								</select>
							</div>
							<div class="full d-flex gap-3 pt-2">
								<button type="submit" class="btn-primary-soft">Create Auditor</button>
								<a href="view_chi.php" class="btn-secondary-soft text-decoration-none">Cancel</a>
							</div>
						</div>
					</form>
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
});
</script>
</body>
</html>
