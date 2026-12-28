<nav class="app-header navbar navbar-expand bg-body" style="background: linear-gradient(90deg, #0f766e, #2563eb) !important;">
	<div class="container-fluid">
		<ul class="navbar-nav align-items-center">
			<li class="nav-item d-none d-md-block">
				<span class="nav-link" style="color:#fff; font-size:18px; font-weight:800; letter-spacing:0.2px;">Division Manager Dashboard</span>
			</li>
		</ul>
		<ul class="navbar-nav ms-auto align-items-center">
			<li class="nav-item me-2 d-flex align-items-center">
				<span class="d-inline-flex align-items-center" style="color:#ffffff; font-size:14px; font-weight:700; background: rgba(255,255,255,0.16); border: 1px solid rgba(255,255,255,0.22); border-radius: 999px; padding: 6px 12px;">
					<i class="bi bi-building me-2"></i>
					<?php echo htmlspecialchars($divisionName . ' (' . $divisionCode . ')'); ?>
				</span>
			</li>
			<li class="nav-item me-2 d-flex align-items-center">
				<span class="d-inline-flex align-items-center" style="color:#ffffff; font-size:14px; font-weight:700; background: rgba(255,255,255,0.16); border: 1px solid rgba(255,255,255,0.22); border-radius: 999px; padding: 6px 12px;">
					<i class="bi bi-person-circle me-2"></i>
					<?php echo htmlspecialchars($userName); ?>
				</span>
			</li>
			<li class="nav-item">
				<a href="../logout.php" class="nav-link d-inline-flex align-items-center" style="color:#ffffff; font-size:14px; font-weight:800; background:#dc2626; border-radius:999px; padding:8px 14px; line-height:1;">
					<i class="bi bi-box-arrow-right me-2"></i>
					Sign Out
				</a>
			</li>
		</ul>
	</div>
</nav>
