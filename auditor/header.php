<?php
$isViewer = strtolower((string)($_SESSION['db_usertype'] ?? $_SESSION['pmc_user_type'] ?? '')) === 'viewer';
if ($isViewer): ?>
<style>
    .btn-print, .print-btn, .target-btn, .btn-target, [onclick*="print"], [onclick*="Print"], [href*="target"], [href*="Target"] { display: none !important; }
</style>
<?php endif; ?>
<?php
// Normalize session keys from the different login flows used in this app.
$userId = (int)($_SESSION['userId'] ?? $_SESSION['user_id'] ?? $_SESSION['pmc_user_id'] ?? 0);
$stationId = (int)($_SESSION['stationId'] ?? $_SESSION['pmc_station_id'] ?? 0);

if ($userId > 0) {
  $_SESSION['userId'] = $userId;
  $_SESSION['user_id'] = $userId;
  $_SESSION['pmc_user_id'] = $userId;
}

if ($stationId > 0) {
  $_SESSION['stationId'] = $stationId;
  $_SESSION['pmc_station_id'] = $stationId;
}

// Check if a usable auditor session exists.
if ($userId <= 0) {
  header("Location: ../login.php");
  exit();
}

// Subscription / status check
$currentScript = basename($_SERVER['PHP_SELF']);
$subscriptionWarning = null;

if ($stationId > 0 && $currentScript !== 'subscription_end.php') {
    $stmt = $conn->prepare('SELECT status, valid_from, valid_till FROM pmc_station WHERE station_id = ? LIMIT 1');
    $stmt->bind_param('i', $stationId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($row) {
        $status = strtolower(trim((string)($row['status'] ?? '')));
        $from = trim((string)($row['valid_from'] ?? ''));
        $till = trim((string)($row['valid_till'] ?? ''));
        $today = date('Y-m-d');
        $validTillDate = ($till !== '' && $till !== '0000-00-00') ? DateTimeImmutable::createFromFormat('Y-m-d', $till) : false;

        $expired = ($status !== 'active')
            || ($from !== '' && $from !== '0000-00-00' && $today < $from)
            || ($till !== '' && $till !== '0000-00-00' && $today > $till);

        if ($expired) {
            echo "<script>window.location.href='subscription_end.php';</script>";
            exit();
        }

        if ($currentScript === 'index.php' && $validTillDate instanceof DateTimeImmutable) {
          $daysLeft = (int)(new DateTimeImmutable('today'))->diff($validTillDate)->format('%r%a');
          if ($daysLeft >= 0 && $daysLeft <= 15) {
            $subscriptionWarning = [
              'days_left' => $daysLeft,
              'valid_till' => $validTillDate->format('d M Y'),
            ];
          }
        }
    }
}

$stationName = $_SESSION['stationName'] ?? 'Sabarmati';
$loggedInUserName = $_SESSION['pmc_name'] ?? $_SESSION['pmc_username'] ?? 'User';
// Determine current page/script for active menu highlighting
$currentPage = basename($_SERVER['PHP_SELF']);
$currentScript = $_SERVER['SCRIPT_NAME'];

function navActive($page)
{
  global $currentPage, $currentScript;
  if ($page === 'feedback') {
    return strpos($currentScript, '/feedback') !== false ? 'active' : '';
  }
  return $currentPage === $page ? 'active' : '';
}
?>

<nav class="app-header navbar navbar-expand bg-body" style="background: #3c8dbc !important;">
  <!--begin::Container-->
  <div class="container-fluid">
    <!--begin::Start Navbar Links-->
    <ul class="navbar-nav">
      <li class="nav-item">
        <a class="nav-link" data-lte-toggle="sidebar" href="#"
          role="button">
          <i class="bi bi-list" style="color:white; font-size:25px;"></i>
        </a>
      </li>
      <li style="float: left;font-size: 25px;color: #fff;font-weight:100; margin-left: 11px;line-height: 50px;" class="nav-item d-none d-md-block"><?php echo htmlspecialchars($stationName . ' - Station Cleaning'); ?></li>

    </ul>
    <!--end::Start Navbar Links-->
    <!--begin::End Navbar Links-->
    <ul class="navbar-nav ms-auto">
      <!--begin::Navbar Search-->

<!--<li class="nav-item d-flex align-items-center me-2">-->
<!--        <a href="./feedback.apk" class="btn btn-sm btn-outline-light fw-semibold" style="border-radius: 999px; padding: 6px 12px; line-height: 1;">-->
<!--          <i class="bi bi-chat-dots me-1"></i>-->
<!--          Feedback App-->
<!--        </a>-->
<!--      </li>-->

<!--      <li class="nav-item d-flex align-items-center me-2">-->
<!--        <a href="./pmc.apk" class="btn btn-sm btn-light fw-semibold" style="border-radius: 999px; padding: 6px 12px; line-height: 1; color: #3c8dbc;">-->
<!--          <i class="bi bi-house-door me-1"></i>-->
<!--          PMC App-->
<!--        </a>-->
<!--      </li>-->

      <li class="nav-item d-flex align-items-center me-2">
        <span class="d-inline-flex align-items-center" style="color: #ffffff; font-size: 14px; font-weight: 600; background: rgba(255,255,255,0.15); border: 1px solid rgba(255,255,255,0.28); border-radius: 999px; padding: 6px 12px;">
          <i class="bi bi-person-circle" style="margin-right: 7px;"></i>
          <?php echo htmlspecialchars($loggedInUserName); ?>
        </span>
      </li>

      <li class="nav-item">
        <a href="../logout.php" class="nav-link d-inline-flex align-items-center" style="color: #ffffff; font-size: 14px; font-weight: 700; background: #d63031; border-radius: 999px; padding: 8px 14px; line-height: 1;">
          <i class="bi bi-box-arrow-right" style="margin-right: 7px;"></i>
          Sign Out
        </a>
      </li>
      <!--end::User Menu Dropdown-->
    </ul>
    <!--end::End Navbar Links-->
  </div>
  <!--end::Container-->
</nav>
<!--end::Header-->
<!--begin::Sidebar-->
<aside class="app-sidebar bg-body-secondary shadow" data-bs-theme="dark">
  <!--begin::Sidebar Brand-->
  <div class="sidebar-brand">
    <!--begin::Brand Link-->
    <a href="./index.php" class="brand-link">
      <!--begin::Brand Image-->
      <img
        src="./assets/img/railway_logo.jpg"
        alt="AdminLTE Logo"
        class="brand-image opacity-75 shadow" />
      <!--end::Brand Image-->
      <!--begin::Brand Text-->
      <span class="brand-text fw-light">INDIAN RAILWAY</span>
    </a>

  </div>
  <div class="sidebar-wrapper">
    <nav class="mt-2">
      <!--begin::Sidebar Menu-->
      <ul
        class="nav sidebar-menu flex-column"
        data-lte-toggle="treeview"
        role="menu"
        data-accordion="false">
        <?php
        // Dynamic sidebar rendering based on report_assignments table
        $reportDefs = [
            'index.php' => ['href' => 'index.php', 'icon' => 'bi-speedometer', 'label' => 'Dashboard'],
          'photo_report.php' => ['href' => 'photo_report.php', 'icon' => 'bi-images', 'label' => 'Photo Report'],
            'daily_surprise.php' => ['href' => 'daily_surprise.php', 'icon' => 'bi-box-seam-fill', 'label' => 'Daily Surprise Visit'],
            'daily_performance.php' => ['href' => 'daily_performance.php', 'icon' => 'bi-box-seam-fill', 'label' => 'Cleanliness Report'],
            'chemical_report.php' => ['href' => 'chemical_report.php', 'icon' => 'bi-droplet-half', 'label' => 'Chemical Report'],
            'manpower_log.php' => ['href' => 'manpower_log.php', 'icon' => 'bi-people-fill', 'label' => 'Manpower Log'],
            'daily_machine_report.php' => ['href' => 'daily_machine_report.php', 'icon' => 'bi-truck', 'label' => 'Daily Machine Report'],
            'feedback' => [
    'href' => 'feedback/',
    'icon' => 'bi-chat-left-text',
    'label' => 'Feedback',
    'blank' => true
],
            'billing-invoice.php' => ['href' => 'billing-invoice.php', 'icon' => 'bi-receipt', 'label' => 'Billing Invoice', 'blank' => true]
        ];

          $dashboardMeta = $reportDefs['index.php'];
          $photoReportMeta = $reportDefs['photo_report.php'];
          unset($reportDefs['index.php'], $reportDefs['photo_report.php']);

        $station_id = $_SESSION['stationId'] ?? 0;
        $enabled = [];
        if ($station_id) {
          // Ensure the report_assignments table exists before querying it
          $tableCheck = $conn->query("SHOW TABLES LIKE 'report_assignments'");
          if ($tableCheck && $tableCheck->num_rows > 0) {
            $stmt = $conn->prepare("SELECT report_key FROM report_assignments WHERE station_id = ? AND enabled = 1 ORDER BY display_order ASC");
            if ($stmt) {
              $stmt->bind_param('i', $station_id);
              $stmt->execute();
              $res = $stmt->get_result();
              while ($r = $res->fetch_assoc()) {
                $enabled[] = $r['report_key'];
              }
              $stmt->close();
            }
          } else {
            // table missing: leave $enabled empty so fallback will show all reports
          }
        }

        // If no assignments found, default to all reports
        if (empty($enabled)) {
            $enabled = array_keys($reportDefs);
        }

        echo "<li class=\"nav-item\">";
        echo "<a href=\"{$dashboardMeta['href']}\" class=\"nav-link " . navActive('index.php') . "\">";
        echo "<i class=\"nav-icon bi {$dashboardMeta['icon']}\"></i>";
        echo "<p> {$dashboardMeta['label']}</p>";
        echo "</a></li>";

      

        foreach ($reportDefs as $key => $meta) {
            if (!in_array($key, $enabled)) continue;
            $href = $meta['href'];
            $icon = $meta['icon'];
            $label = $meta['label'];
            $blank = !empty($meta['blank']);
            $activeClass = navActive($key);
            echo "<li class=\"nav-item\">";
            echo "<a href=\"{$href}\" class=\"nav-link {$activeClass}\"" . ($blank ? ' target="_blank"' : '') . ">";
            echo "<i class=\"nav-icon bi {$icon}\"></i>";
            echo "<p> {$label}</p>";
            echo "</a></li>";
        }

        if (!$isViewer) {
          echo "<li class=\"nav-item\">";
          echo "<a href=\"users.php\" class=\"nav-link " . navActive('users.php') . "\">";
          echo "<i class=\"nav-icon bi bi-person-lines-fill\"></i>";
          echo "<p> Users</p>";
          echo "</a></li>";
        }

          echo "<li class=\"nav-item\">";
        echo "<a href=\"{$photoReportMeta['href']}\" class=\"nav-link " . navActive('photo_report.php') . "\">";
        echo "<i class=\"nav-icon bi {$photoReportMeta['icon']}\"></i>";
        echo "<p> {$photoReportMeta['label']}</p>";
        echo "</a></li>";
        ?>
        
      </ul>
      <!--end::Sidebar Menu-->
    </nav>
  </div>
  <!--end::Sidebar Wrapper-->
</aside>
