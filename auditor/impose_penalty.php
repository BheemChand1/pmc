<?php
session_save_path('/tmp');
session_start();

if (!isset($_SESSION['userId']) || empty($_SESSION['userId'])) {
    header('Location: ../login.php');
    exit();
}

require_once __DIR__ . '/../config.php';

$stationId = isset($_SESSION['stationId']) ? (int)$_SESSION['stationId'] : 0;
$stationName = isset($_SESSION['stationName']) ? trim((string)$_SESSION['stationName']) : 'Sabarmati';

if ($stationId > 0) {
    $stationStmt = $conn->prepare('SELECT station_name FROM pmc_station WHERE station_id = ? LIMIT 1');
    if ($stationStmt) {
        $stationStmt->bind_param('i', $stationId);
        $stationStmt->execute();
        $stationRes = $stationStmt->get_result();
        $stationRow = $stationRes ? $stationRes->fetch_assoc() : null;
        $stationStmt->close();
        if ($stationRow && trim((string)($stationRow['station_name'] ?? '')) !== '') {
            $stationName = (string)$stationRow['station_name'];
        }
    }
}

$penaltyGroups = [];

if ($stationId > 0) {
    $parameterStmt = $conn->prepare('SELECT id, penalty_name, enabled, display_order FROM pmc_penalty_parameters WHERE station_id = ? ORDER BY display_order ASC, id ASC');
    if ($parameterStmt) {
        $parameterStmt->bind_param('i', $stationId);
        $parameterStmt->execute();
        $parameterRes = $parameterStmt->get_result();
        while ($parameterRes && ($parameterRow = $parameterRes->fetch_assoc())) {
            if ((int)($parameterRow['enabled'] ?? 0) !== 1) {
                continue;
            }
            $penaltyGroups[] = [
                'id' => (int)($parameterRow['id'] ?? 0),
                'label' => trim((string)($parameterRow['penalty_name'] ?? '')) !== '' ? (string)$parameterRow['penalty_name'] : 'Penalty',
            ];
        }
        $parameterStmt->close();
    }
}

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $penaltyParameterId = isset($_POST['penalty_parameter_id']) ? (int)$_POST['penalty_parameter_id'] : 0;
    $penaltyName = trim((string)($_POST['penalty_name'] ?? ''));
    $penaltyDate = trim((string)($_POST['penalty_date'] ?? ''));
    $penaltyAmount = trim((string)($_POST['penalty_amount'] ?? ''));
    $penaltyReview = trim((string)($_POST['penalty_review'] ?? ''));

    $validIds = array_column($penaltyGroups, 'id');
    if ($stationId <= 0) {
        $error = 'Station is not mapped for this user.';
    } elseif ($penaltyParameterId <= 0 || !in_array($penaltyParameterId, $validIds, true)) {
        $error = 'Invalid penalty type selected.';
    } elseif ($penaltyDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $penaltyDate)) {
        $error = 'Please select a valid penalty date.';
    } elseif ($penaltyAmount === '' || !is_numeric($penaltyAmount)) {
        $error = 'Please enter a valid penalty amount.';
    } elseif ($penaltyName === '') {
        $error = 'Penalty review title is required.';
    } else {
        $stmt = $conn->prepare('INSERT INTO pmc_penalty_records (station_id, penalty_parameter_id, penalty_name, penalty_date, penalty_amount, penalty_review) VALUES (?, ?, ?, ?, ?, ?)');
        if (!$stmt) {
            $error = 'Database error: ' . $conn->error;
        } else {
            $stmt->bind_param('iissds', $stationId, $penaltyParameterId, $penaltyName, $penaltyDate, $penaltyAmount, $penaltyReview);
            if ($stmt->execute()) {
                $message = 'Penalty saved successfully.';
            } else {
                $error = 'Failed to save penalty: ' . $stmt->error;
            }
            $stmt->close();
        }
    }
}

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Impose Penalty</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css" integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css" integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css" />
    <style>
        .penalty-page,
        .penalty-page input,
        .penalty-page textarea,
        .penalty-page button {
            font-family: Arial, Helvetica, sans-serif;
        }

        .penalty-page { padding: 16px; }
        .penalty-title { text-align: center; font-size: 32px; font-weight: 700; margin: 8px 0 18px; color: #2c2c2c; }
        .penalty-shell { max-width: 940px; margin: 0 auto; }
        .penalty-group { background: #f4f4f4; border: 1px solid #d3d3d3; margin-bottom: 18px; padding: 12px; }
        .penalty-group-head { display: flex; align-items: center; justify-content: space-between; cursor: pointer; }
        .penalty-badge { display: inline-block; background: #dedede; border-radius: 999px; padding: 8px 14px; font-size: 15px; font-weight: 700; border: 1px solid #d0d0d0; }
        .penalty-panel { display: block; margin-top: 14px; }
        .penalty-form-row { display: grid; grid-template-columns: 220px 160px 1fr; gap: 14px; align-items: start; margin-bottom: 12px; }
        .penalty-form-row input, .penalty-form-row textarea { width: 100%; border: 1px solid #bbb; background: #fff; padding: 10px 12px; font-size: 14px; }
        .penalty-form-row textarea { min-height: 72px; resize: vertical; }
        .penalty-submit { background: #f5a623; color: #fff; border: 0; padding: 10px 18px; border-radius: 4px; font-weight: 700; cursor: pointer; }
        .top-actions { display: flex; justify-content: center; margin-bottom: 18px; gap: 10px; flex-wrap: wrap; }
        .top-actions .billing-btn { height: 38px; border: 0; border-radius: 6px; background: #3c8dbc; color: #fff; font-size: 13px; font-weight: 700; padding: 0 14px; cursor: pointer; }
        .top-actions .billing-btn:hover { background: #2d6a8f; }
        @media (max-width: 991px) {
            .penalty-title { font-size: 24px; }
            .penalty-form-row { grid-template-columns: 1fr; }
        }
        @media print {
            .app-header, .app-sidebar, .app-footer, .top-actions { display: none !important; }
            .app-main, .app-content, .container-fluid, .penalty-page { margin: 0 !important; padding: 0 !important; }
        }
    </style>
</head>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
<div class="app-wrapper">
    <?php include 'header.php'; ?>
    <main class="app-main">
        <div class="app-content">
            <div class="container-fluid penalty-page">
                <div class="top-actions">
                    <button class="billing-btn" type="button" onclick="window.location.href='billing-invoice.php'">Back to Billing Invoice</button>
                    <button class="billing-btn" type="button" onclick="window.location.href='impose_penalty_records.php'">Penalty Records</button>
                    <button class="billing-btn" type="button" onclick="window.print()">Print</button>
                </div>

                <div class="penalty-shell">
                    <div class="penalty-title">IMPOSE PENALTY</div>

                    <?php if (!empty($message)): ?>
                        <div class="mb-4 p-3 bg-green-100 border border-green-300 rounded text-green-700"><?php echo htmlspecialchars($message); ?></div>
                    <?php endif; ?>
                    <?php if (!empty($error)): ?>
                        <div class="mb-4 p-3 bg-red-100 border border-red-300 rounded text-red-700"><?php echo htmlspecialchars($error); ?></div>
                    <?php endif; ?>

                    <?php if (empty($penaltyGroups)): ?>
                        <div class="penalty-group" style="background:#fff;">
                            <div style="padding: 10px 4px; font-weight: 700; color: #555;">
                                No penalty parameters are configured yet. Create them from the admin penalty setup page.
                            </div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($penaltyGroups as $index => $group): ?>
                            <div class="penalty-group">
                                <div class="penalty-group-head">
                                    <span class="penalty-badge"><?php echo htmlspecialchars($group['label']); ?></span>
                                </div>

                                <div class="penalty-panel">
                                    <form method="POST">
                                        <input type="hidden" name="form_action" value="save_penalty">
                                        <input type="hidden" name="penalty_parameter_id" value="<?php echo (int)$group['id']; ?>">
                                        <input type="hidden" name="penalty_name" value="<?php echo htmlspecialchars($group['label']); ?>">

                                        <div class="penalty-form-row">
                                            <input type="date" name="penalty_date" required>
                                            <input type="number" step="0.01" min="0" name="penalty_amount" placeholder="Penalty Amount" value="0" required>
                                            <textarea name="penalty_review" placeholder="Penalty Review" required></textarea>
                                        </div>
                                        <button type="submit" class="penalty-submit">Submit</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
    <?php include 'footer.php'; ?>
</div>
</body>
</html>