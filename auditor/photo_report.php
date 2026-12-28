<?php
session_save_path('/tmp');
session_start();

if (!isset($_SESSION['userId']) || empty($_SESSION['userId'])) {
    header('Location: ../login.php');
    exit();
}

require_once __DIR__ . '/../config.php';

$stationId = isset($_SESSION['stationId']) ? (int)$_SESSION['stationId'] : 0;
$fromDate = isset($_GET['from_date']) ? trim((string)$_GET['from_date']) : date('Y-m-d');
$tillDate = isset($_GET['till_date']) ? trim((string)$_GET['till_date']) : date('Y-m-d');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
    $fromDate = date('Y-m-d');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tillDate)) {
    $tillDate = date('Y-m-d');
}
if ($fromDate > $tillDate) {
    $tmp = $fromDate;
    $fromDate = $tillDate;
    $tillDate = $tmp;
}

$stationName = isset($_SESSION['stationName']) ? trim((string)$_SESSION['stationName']) : 'Unknown Station';
if ($stationId > 0 && $stationName === '') {
    $stationStmt = $conn->prepare('SELECT station_name FROM pmc_station WHERE station_id = ? LIMIT 1');
    if ($stationStmt) {
        $stationStmt->bind_param('i', $stationId);
        $stationStmt->execute();
        $stationRes = $stationStmt->get_result();
        $stationRow = $stationRes ? $stationRes->fetch_assoc() : null;
        $stationStmt->close();

        if ($stationRow && trim((string)($stationRow['station_name'] ?? '')) !== '') {
            $stationName = (string)$stationRow['station_name'];
            $_SESSION['stationName'] = $stationName;
        }
    }
}

// Handle Form Submission for Adding Photo Report
$successAlert = isset($_GET['success']) ? trim((string)$_GET['success']) : '';
$errorAlert = isset($_GET['error']) ? trim((string)$_GET['error']) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_photo_report') {
    $auditorInput = isset($_POST['auditor_name']) ? trim((string)$_POST['auditor_name']) : '';
    $shiftInput = isset($_POST['shift']) ? trim((string)$_POST['shift']) : '';
    $platformInput = isset($_POST['platform_no']) ? trim((string)$_POST['platform_no']) : '';
    $typeInput = isset($_POST['before_after']) ? trim((string)$_POST['before_after']) : 'Before';
    $parentInput = isset($_POST['parent_id']) ? (int)$_POST['parent_id'] : 0;
    $remarkInput = isset($_POST['remark']) ? trim((string)$_POST['remark']) : '';

    if (!in_array($typeInput, ['Before', 'After'], true)) {
        $typeInput = 'Before';
    }
    $parentIdVal = ($parentInput > 0) ? $parentInput : null;

    $uploadedFile = $_FILES['photo'] ?? null;
    $photoPath = '';
    $errorMessage = '';

    if ($uploadedFile && $uploadedFile['error'] === UPLOAD_ERR_OK) {
        $tmpName = $uploadedFile['tmp_name'];
        $originalName = $uploadedFile['name'];
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        if (!in_array($extension, $allowedExtensions, true)) {
            $extension = 'jpg';
        }

        $targetDir = __DIR__ . '/../uploads/photo_report';
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0777, true);
        }

        $fileName = 'photo_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $extension;
        $targetPath = $targetDir . '/' . $fileName;

        if (move_uploaded_file($tmpName, $targetPath)) {
            $photoPath = 'uploads/photo_report/' . $fileName;
        } else {
            $errorMessage = 'Failed to move uploaded photo file.';
        }
    } else {
        $errorMessage = 'Please select a valid photo file to upload.';
    }

    if ($errorMessage === '' && $photoPath !== '' && $stationId > 0) {
        $stmtInsert = $conn->prepare('INSERT INTO pmc_photo_report (station_id, auditor_name, shift, platform_no, before_after, parent_id, photo, remark, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
        if ($stmtInsert) {
            $stmtInsert->bind_param('issssiss', $stationId, $auditorInput, $shiftInput, $platformInput, $typeInput, $parentIdVal, $photoPath, $remarkInput);
            if ($stmtInsert->execute()) {
                header("Location: photo_report.php?from_date=" . urlencode($fromDate) . "&till_date=" . urlencode($tillDate) . "&success=" . urlencode('Photo report submitted successfully.'));
                exit();
            } else {
                $errorMessage = 'Database insert failed: ' . $stmtInsert->error;
            }
            $stmtInsert->close();
        } else {
            $errorMessage = 'Failed to prepare database statement.';
        }
    }

    if ($errorMessage !== '') {
        header("Location: photo_report.php?from_date=" . urlencode($fromDate) . "&till_date=" . urlencode($tillDate) . "&error=" . urlencode($errorMessage));
        exit();
    }
}

// Fetch Cleanliness Shifts for Dropdown
$stationShifts = [];
if ($stationId > 0) {
    $shiftStmt = $conn->prepare('SELECT id, name FROM pmc_cleanliness_shift WHERE station_id = ? ORDER BY id ASC');
    if ($shiftStmt) {
        $shiftStmt->bind_param('i', $stationId);
        $shiftStmt->execute();
        $shiftRes = $shiftStmt->get_result();
        while ($shiftRes && ($shiftRow = $shiftRes->fetch_assoc())) {
            $stationShifts[] = $shiftRow;
        }
        $shiftStmt->close();
    }
}
if (empty($stationShifts)) {
    $stationShifts = [
        ['id' => 1, 'name' => 'Shift 1'],
        ['id' => 2, 'name' => 'Shift 2'],
        ['id' => 3, 'name' => 'Shift 3'],
    ];
}

$photoRows = [];
if ($stationId > 0) {
    $stmt = $conn->prepare('SELECT id, photo, remark, auditor_name, shift, platform_no, before_after, parent_id, created_at, updated_at FROM pmc_photo_report WHERE station_id = ? AND DATE(created_at) BETWEEN ? AND ? ORDER BY created_at DESC, id DESC');
    if ($stmt) {
        $stmt->bind_param('iss', $stationId, $fromDate, $tillDate);
        $stmt->execute();
        $res = $stmt->get_result();

        while ($res && ($row = $res->fetch_assoc())) {
            $photoRows[] = [
                'id' => (int)$row['id'],
                'photo' => (string)($row['photo'] ?? ''),
                'remark' => (string)($row['remark'] ?? ''),
                'auditor_name' => (string)($row['auditor_name'] ?? ''),
                'shift' => (string)($row['shift'] ?? ''),
                'platform_no' => (string)($row['platform_no'] ?? ''),
                'before_after' => (string)($row['before_after'] ?? 'Before'),
                'parent_id' => $row['parent_id'] !== null ? (int)$row['parent_id'] : null,
                'created_at' => (string)($row['created_at'] ?? ''),
                'updated_at' => (string)($row['updated_at'] ?? ''),
            ];
        }

        $stmt->close();
    }
}

// Group photo records into paired Before/After reports
$pairedReports = [];
$afterReportsByParent = [];
$unpairedAfterReports = [];

foreach ($photoRows as $row) {
    if ($row['before_after'] === 'After') {
        if ($row['parent_id'] !== null && $row['parent_id'] > 0) {
            $afterReportsByParent[$row['parent_id']][] = $row;
        } else {
            $unpairedAfterReports[] = $row;
        }
    }
}

foreach ($photoRows as $row) {
    if ($row['before_after'] === 'Before') {
        $beforeId = $row['id'];
        $linkedAfterList = isset($afterReportsByParent[$beforeId]) ? $afterReportsByParent[$beforeId] : [];
        $pairedReports[] = [
            'before' => $row,
            'after' => !empty($linkedAfterList) ? $linkedAfterList[0] : null,
            'all_after' => $linkedAfterList
        ];
    }
}

foreach ($unpairedAfterReports as $row) {
    $pairedReports[] = [
        'before' => null,
        'after' => $row,
        'all_after' => [$row]
    ];
}

function resolvePhotoUrl($photoPath)
{
    $photoPath = trim((string)$photoPath);
    if ($photoPath === '') {
        return '';
    }

    if (preg_match('/^(https?:)?\/\//i', $photoPath) || strpos($photoPath, 'data:') === 0 || strpos($photoPath, '/') === 0) {
        return $photoPath;
    }

    if (strpos($photoPath, 'uploads/') === 0) {
        return '../' . $photoPath;
    }

    return $photoPath;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Photo Report</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css" integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css" integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css" />

    <style>
        .photo-report-page,
        .photo-report-page table,
        .photo-report-page input,
        .photo-report-page button,
        .photo-report-page select,
        .photo-report-page textarea {
            font-family: 'Source Sans 3', sans-serif;
        }

        .report-shell {
            padding: 16px;
        }

        .report-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.06);
        }

        .report-heading {
            margin: 0;
            color: #0f172a;
            font-size: 22px;
            font-weight: 700;
        }

        .report-subheading {
            color: #64748b;
            margin-top: 4px;
            margin-bottom: 0;
            font-size: 14px;
        }

        .filter-row {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: end;
            margin-bottom: 20px;
            padding: 14px;
            background: #f8fafc;
            border-radius: 8px;
            border: 1px solid #f1f5f9;
        }

        .filter-row .form-group {
            min-width: 180px;
        }

        .photo-thumb {
            width: 140px;
            height: 95px;
            object-fit: cover;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            background: #f8fafc;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .photo-thumb:hover {
            transform: scale(1.05);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }

        .table thead th {
            background: #f1f5f9;
            border-bottom: 2px solid #cbd5e1;
            color: #1e293b;
            font-weight: 700;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .table tbody td {
            font-size: 15px;
            color: #334155;
            padding: 12px;
        }

        .empty-state {
            color: #64748b;
            text-align: center;
            padding: 36px 0;
            font-size: 16px;
        }

        .details-box {
            line-height: 1.6;
        }

        .details-box strong {
            color: #475569;
        }

        .badge-shift {
            background-color: #e2e8f0;
            color: #334155;
            font-weight: 600;
        }

        .badge-platform {
            background-color: #0f172a;
            color: #ffffff;
            font-weight: 600;
        }

        .badge-before {
            background-color: #0284c7;
            color: #ffffff;
            font-weight: 600;
        }

        .badge-after {
            background-color: #16a34a;
            color: #ffffff;
            font-weight: 600;
        }
    </style>
</head>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary photo-report-page">
<div class="app-wrapper">
    <?php include 'header.php'; ?>

    <main class="app-main">
        <div class="app-content">
            <div class="container-fluid report-shell">
                <!-- Alerts Block -->
                <?php if ($successAlert !== ''): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="bi bi-check-circle-fill me-2"></i> <?php echo htmlspecialchars($successAlert); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>
                <?php if ($errorAlert !== ''): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i> <?php echo htmlspecialchars($errorAlert); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <div class="report-card">
                    <!-- Page Title & Header -->
                    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                        <div>
                            <h1 class="report-heading">Photo Report</h1>
                            <p class="report-subheading">
                                Station: <?php echo htmlspecialchars($stationName); ?>
                            </p>
                        </div>
                    </div>

                    <!-- Filter Row Form -->
                    <form method="get" action="photo_report.php" class="filter-row">
                        <div class="form-group">
                            <label for="from_date" class="form-label mb-1 fw-semibold text-secondary">From Date</label>
                            <input type="date" id="from_date" name="from_date" class="form-control" value="<?php echo htmlspecialchars($fromDate); ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="till_date" class="form-label mb-1 fw-semibold text-secondary">To Date</label>
                            <input type="date" id="till_date" name="till_date" class="form-control" value="<?php echo htmlspecialchars($tillDate); ?>" required>
                        </div>
                        <div class="form-group">
                            <button type="submit" class="btn btn-primary px-3">
                                <i class="bi bi-funnel"></i> Apply Filter
                            </button>
                        </div>
                    </form>

                    <!-- Table List -->
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th style="width: 80px;">S.No.</th>
                                    <th style="width: 260px;">Details</th>
                                    <th>Before Image</th>
                                    <th>After Image</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($pairedReports)): ?>
                                    <tr>
                                        <td colspan="4" class="empty-state">No photo records found for selected date range.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php 
                                    $sno = 1;
                                    foreach ($pairedReports as $pair): 
                                        $before = $pair['before'];
                                        $after = $pair['after'];
                                        $rep = $before ? $before : $after;
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="fw-bold text-center"><?php echo $sno++; ?></div>
                                            </td>
                                            <td class="details-box">
                                                <div><strong>Auditor:</strong> <?php echo htmlspecialchars($rep['auditor_name'] !== '' ? $rep['auditor_name'] : 'N/A'); ?></div>
                                                <div class="mt-1"><strong>Shift:</strong> <span class="badge badge-shift"><?php echo htmlspecialchars($rep['shift'] !== '' ? $rep['shift'] : 'N/A'); ?></span></div>
                                                <div class="mt-1"><strong>Platform:</strong> <span class="badge badge-platform"><?php echo htmlspecialchars($rep['platform_no'] !== '' ? $rep['platform_no'] : 'N/A'); ?></span></div>
                                            </td>
                                            <td>
                                                <?php if ($before): ?>
                                                    <?php $beforeUrl = resolvePhotoUrl($before['photo']); ?>
                                                    <div class="d-flex align-items-start gap-3">
                                                        <div class="d-flex flex-column align-items-center">
                                                            <span class="badge badge-before mb-2">Before</span>
                                                            <?php if ($beforeUrl !== ''): ?>
                                                                <a href="javascript:void(0)" onclick="zoomImage('<?php echo htmlspecialchars($beforeUrl); ?>', 'Before Image #<?php echo $before['id']; ?>')">
                                                                    <img src="<?php echo htmlspecialchars($beforeUrl); ?>" alt="Before Image #<?php echo $before['id']; ?>" class="photo-thumb">
                                                                </a>
                                                            <?php else: ?>
                                                                <span class="text-muted">No Image</span>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="flex-grow-1">
                                                            <div class="text-muted small mb-1"><i class="bi bi-clock-history"></i> <?php echo htmlspecialchars($before['created_at']); ?></div>
                                                            <div class="text-dark"><?php echo nl2br(htmlspecialchars($before['remark'] !== '' ? $before['remark'] : 'N/A')); ?></div>
                                                        </div>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-muted">N/A</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($after): ?>
                                                    <?php $afterUrl = resolvePhotoUrl($after['photo']); ?>
                                                    <div class="d-flex align-items-start gap-3">
                                                        <div class="d-flex flex-column align-items-center">
                                                            <span class="badge badge-after mb-2">After</span>
                                                            <?php if ($afterUrl !== ''): ?>
                                                                <a href="javascript:void(0)" onclick="zoomImage('<?php echo htmlspecialchars($afterUrl); ?>', 'After Image #<?php echo $after['id']; ?>')">
                                                                    <img src="<?php echo htmlspecialchars($afterUrl); ?>" alt="After Image #<?php echo $after['id']; ?>" class="photo-thumb">
                                                                </a>
                                                            <?php else: ?>
                                                                <span class="text-muted">No Image</span>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="flex-grow-1">
                                                            <div class="text-muted small mb-1"><i class="bi bi-clock-history"></i> <?php echo htmlspecialchars($after['created_at']); ?></div>
                                                            <div class="text-dark"><?php echo nl2br(htmlspecialchars($after['remark'] !== '' ? $after['remark'] : 'N/A')); ?></div>
                                                        </div>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-muted">N/A</span>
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

    <?php include 'footer.php'; ?>
</div>

<!-- Image Zoom Modal -->
<div class="modal fade" id="imageZoomModal" tabindex="-1" aria-labelledby="imageZoomModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content bg-transparent border-0">
            <div class="modal-header border-0 p-0 position-relative">
                <button type="button" class="btn-close btn-close-white position-absolute top-0 end-0 m-3" data-bs-dismiss="modal" aria-label="Close" style="z-index: 1050; filter: drop-shadow(0px 2px 4px rgba(0,0,0,0.8));"></button>
            </div>
            <div class="modal-body p-0 text-center">
                <img id="zoomedImage" src="" alt="Zoomed Image" class="img-fluid rounded shadow-lg" style="max-height: 85vh; object-fit: contain;">
                <div id="zoomImageTitle" class="text-white mt-2 fs-5 fw-semibold" style="text-shadow: 0px 2px 4px rgba(0,0,0,0.8);"></div>
            </div>
        </div>
    </div>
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

    function zoomImage(url, title) {
        document.getElementById('zoomedImage').src = url;
        document.getElementById('zoomImageTitle').innerText = title;
        const zoomModal = new bootstrap.Modal(document.getElementById('imageZoomModal'));
        zoomModal.show();
    }
</script>
</body>
</html>

