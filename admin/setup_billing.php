<?php
include 'include/config.php';

$station_id = isset($_GET['station_id']) ? (int)$_GET['station_id'] : 0;
if ($station_id <= 0) {
    header('Location: setup_location.php?error=Invalid station ID');
    exit();
}

$stationStmt = $conn->prepare('SELECT station_id, station_name FROM pmc_station WHERE station_id = ? LIMIT 1');
$stationStmt->bind_param('i', $station_id);
$stationStmt->execute();
$station = $stationStmt->get_result()->fetch_assoc();
$stationStmt->close();

if (!$station) {
    header('Location: setup_location.php?error=Station not found');
    exit();
}

$billingReports = [
    ['key' => 'daily_surprise_visit', 'label' => 'Daily Surprise Visit'],
    ['key' => 'chemical_report', 'label' => 'Chemical Report'],
    ['key' => 'daily_machine_report', 'label' => 'Daily Machine Report'],
    ['key' => 'cleanliness_report', 'label' => 'Cleanliness Report'],
    ['key' => 'manpower_log', 'label' => 'Manpower Log'],
    ['key' => 'feedback', 'label' => 'Feedback'],
];

$message = '';
$error = '';

function loadBillingRows(mysqli $conn, int $station_id): array
{
    $rows = [];
    $stmt = $conn->prepare('SELECT report_key, report_name, weightage, enabled, display_order FROM pmc_billing WHERE station_id = ? ORDER BY display_order ASC, id ASC');
    $stmt->bind_param('i', $station_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[$row['report_key']] = $row;
    }
    $stmt->close();
    return $rows;
}

$currentBilling = loadBillingRows($conn, $station_id);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $enabledKeys = isset($_POST['enabled']) && is_array($_POST['enabled']) ? $_POST['enabled'] : [];
    $submittedWeightage = isset($_POST['weightage']) && is_array($_POST['weightage']) ? $_POST['weightage'] : [];

    $normalizedRows = [];
    foreach ($billingReports as $index => $report) {
        $key = $report['key'];
        $label = $report['label'];
        $enabled = in_array($key, $enabledKeys, true) ? 1 : 0;
        $weightageValue = trim((string)($submittedWeightage[$key] ?? '0'));

        if ($weightageValue === '' || !is_numeric($weightageValue)) {
            $weightageValue = '0';
        }

        $normalizedRows[] = [
            'report_key' => $key,
            'report_name' => $label,
            'weightage' => (float)$weightageValue,
            'enabled' => $enabled,
            'display_order' => $index,
        ];
    }

    $conn->begin_transaction();
    try {
        $deleteStmt = $conn->prepare('DELETE FROM pmc_billing WHERE station_id = ?');
        if (!$deleteStmt) {
            throw new Exception($conn->error);
        }
        $deleteStmt->bind_param('i', $station_id);
        if (!$deleteStmt->execute()) {
            throw new Exception($deleteStmt->error);
        }
        $deleteStmt->close();

        $insertStmt = $conn->prepare('INSERT INTO pmc_billing (station_id, report_key, report_name, weightage, enabled, display_order) VALUES (?, ?, ?, ?, ?, ?)');
        if (!$insertStmt) {
            throw new Exception($conn->error);
        }

        foreach ($normalizedRows as $row) {
            $insertStmt->bind_param(
                'issdii',
                $station_id,
                $row['report_key'],
                $row['report_name'],
                $row['weightage'],
                $row['enabled'],
                $row['display_order']
            );
            if (!$insertStmt->execute()) {
                throw new Exception($insertStmt->error);
            }
        }
        $insertStmt->close();

        $conn->commit();
        $message = 'Billing report configuration saved successfully.';
        $currentBilling = loadBillingRows($conn, $station_id);
    } catch (Throwable $e) {
        $conn->rollback();
        $error = 'Failed to save billing configuration: ' . $e->getMessage();
    }
}

include 'include/head.php';
?>
<div class="flex h-screen">
    <?php include 'include/sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-hidden">
        <?php include 'include/navbar.php'; ?>

        <div class="flex-1 overflow-auto scrollbar-hide">
            <div class="p-8">
                <div class="flex items-center gap-2 text-gray-600 text-sm mb-8">
                    <a href="view_station.php" class="flex items-center gap-2 hover:text-gray-900">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                        </svg>
                        Stations
                    </a>
                    <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                    </svg>
                    <a href="setup_location.php?station_id=<?php echo (int)$station_id; ?>" class="hover:text-gray-900">Setup Location</a>
                    <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                    </svg>
                    <span class="text-gray-900 font-medium">Setup Billing</span>
                </div>

                <div class="mb-8">
                    <h1 class="text-3xl font-bold text-gray-900">Setup Billing</h1>
                    <p class="text-gray-600 mt-2">Choose which reports should appear in the billing invoice for <strong><?php echo htmlspecialchars($station['station_name']); ?></strong> and set their weightage.</p>
                </div>

                <div class="mb-6 flex items-center gap-4">
                    <a href="setup_penalty.php?station_id=<?php echo (int)$station_id; ?>" class="px-5 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700 font-medium transition-colors">
                        Setup Penalty Parameters
                    </a>
                    <a href="create_impose_penalty.php?station_id=<?php echo (int)$station_id; ?>" class="px-5 py-2 bg-gray-100 text-gray-800 rounded-lg hover:bg-gray-200 font-medium transition-colors">
                        Create Impose Penalty
                    </a>
                </div>

                <?php if (!empty($message)): ?>
                    <div class="mb-6 p-4 bg-green-100 border border-green-400 text-green-700 rounded-lg">
                        ✓ <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($error)): ?>
                    <div class="mb-6 p-4 bg-red-100 border border-red-400 text-red-700 rounded-lg">
                        ✗ <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>

                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                    <form method="POST" class="space-y-6">
                        <div class="mb-8 p-4 bg-blue-50 border border-blue-200 rounded-lg">
                            <div class="flex items-center gap-3">
                                <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                                </svg>
                                <div>
                                    <p class="text-sm text-blue-600 font-medium">Station</p>
                                    <p class="text-lg font-bold text-blue-900"><?php echo htmlspecialchars($station['station_name']); ?></p>
                                </div>
                            </div>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full border border-gray-200 rounded-lg overflow-hidden">
                                <thead>
                                    <tr class="bg-gray-50 border-b border-gray-200">
                                        <th class="px-4 py-3 text-left text-sm font-semibold text-gray-900">Enable</th>
                                        <th class="px-4 py-3 text-left text-sm font-semibold text-gray-900">Report</th>
                                        <th class="px-4 py-3 text-left text-sm font-semibold text-gray-900">Weightage (%)</th>
                                        <th class="px-4 py-3 text-left text-sm font-semibold text-gray-900">Key</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($billingReports as $index => $report): ?>
                                    <?php
                                    $saved = $currentBilling[$report['key']] ?? null;
                                    $isChecked = $saved ? ((int)$saved['enabled'] === 1) : true;
                                    $weightageValue = $saved ? (string)$saved['weightage'] : '0';
                                    ?>
                                    <tr class="border-b border-gray-200 hover:bg-gray-50">
                                        <td class="px-4 py-4">
                                            <input type="checkbox" name="enabled[]" value="<?php echo htmlspecialchars($report['key']); ?>" <?php echo $isChecked ? 'checked' : ''; ?> class="w-5 h-5 text-blue-600 rounded focus:ring-2 focus:ring-blue-500">
                                        </td>
                                        <td class="px-4 py-4 text-sm text-gray-900 font-medium"><?php echo htmlspecialchars($report['label']); ?></td>
                                        <td class="px-4 py-4">
                                            <input type="number" step="0.01" min="0" max="100" name="weightage[<?php echo htmlspecialchars($report['key']); ?>]" value="<?php echo htmlspecialchars($weightageValue); ?>" class="w-32 px-3 py-2 border border-gray-300 rounded-lg bg-gray-50 text-gray-900 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                        </td>
                                        <td class="px-4 py-4 text-sm text-gray-500"><?php echo htmlspecialchars($report['key']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php
                        $totalWeightage = 0;
                        foreach ($currentBilling as $row) {
                            if ((int)$row['enabled'] === 1) {
                                $totalWeightage += (float)$row['weightage'];
                            }
                        }
                        ?>
                        <div class="p-4 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-700">
                            Total enabled weightage: <strong><?php echo number_format($totalWeightage, 2); ?>%</strong>
                        </div>

                        <div class="flex gap-4 pt-6 border-t border-gray-200">
                            <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium transition-colors">
                                Save Billing Configuration
                            </button>
                            <a href="setup_location.php?station_id=<?php echo (int)$station_id; ?>" class="px-6 py-2 bg-gray-300 text-gray-800 rounded-lg hover:bg-gray-400 font-medium transition-colors">
                                Cancel
                            </a>
                        </div>
                    </form>
                </div>

                <div class="mt-8 bg-yellow-50 border border-yellow-200 rounded-lg p-6">
                    <div class="flex items-start gap-3">
                        <svg class="w-6 h-6 text-yellow-600 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <div>
                            <h3 class="font-semibold text-yellow-900 mb-2">Billing Setup</h3>
                            <p class="text-sm text-yellow-800">Select the reports you want to include in the billing invoice and assign a weightage to each one. Disabled reports are stored but not used in billing.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
