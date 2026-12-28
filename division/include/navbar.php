<?php
$divisionName = isset($_SESSION['divisionName']) ? trim((string)$_SESSION['divisionName']) : 'Division Manager';
$divisionShortName = isset($_SESSION['divisionCode']) ? trim((string)$_SESSION['divisionCode']) : '';
?>
<aside class="app-sidebar division-sidebar shadow" data-bs-theme="dark">
	<div class="sidebar-brand">
		<a href="index.php" class="brand-link">
			<span class="brand-text fw-bold"><?php echo htmlspecialchars($divisionName) . ' (' . htmlspecialchars($divisionShortName) . ')'; ?></span>
		</a>
	</div>
	<div class="sidebar-wrapper">
		<nav class="mt-2">
			<ul class="nav sidebar-menu flex-column" data-lte-toggle="treeview" role="menu" data-accordion="false">
				<li class="nav-item">
					<a href="index.php" class="nav-link <?php echo divisionNavActive('index.php'); ?>">
						<i class="nav-icon bi bi-speedometer2"></i>
						<p>Dashboard</p>
					</a>
				</li>
				<li class="nav-item">
					<a href="station_login.php" class="nav-link">
						<i class="nav-icon bi bi-box-arrow-in-right"></i>
						<p>Station Login</p>
					</a>
				</li>
				<li class="nav-item menu-open">
					<a href="#" class="nav-link">
						<i class="nav-icon bi bi-clipboard-data"></i>
						<p>
							Chi Dashboard
							<i class="nav-arrow bi bi-chevron-right"></i>
						</p>
					</a>
					<ul class="nav nav-treeview">
						<li class="nav-item">
							<a href="create_chi.php" class="nav-link">
								<i class="nav-icon bi bi-plus-circle"></i>
								<p>Create Chi Dashboard</p>
							</a>
						</li>
						<li class="nav-item">
							<a href="view_chi.php" class="nav-link">
								<i class="nav-icon bi bi-eye"></i>
								<p>View Chi Dashboard</p>
							</a>
						</li>
					</ul>
				</li>
			</ul>
		</nav>
	</div>
</aside>
