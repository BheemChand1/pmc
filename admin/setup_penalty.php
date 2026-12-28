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

$penaltyParameters = [
    ['key' => 'non_removal_garbage', 'label' => 'NON REMOVAL OF GARBAGE FROM DUSTBINS'],
    ['key' => 'open_burning_waste', 'label' => 'OPEN BURNING OF WASTE IN RAILWAYS PREMISES'],
    ['key' => 'roof_platform_shelters', 'label' => 'ROOF OF PLATFORM SHELTERS'],
    ['key' => 'penalty_imposed_by_ngt', 'label' => 'PENALTY IMPOSED BY NGT'],
    ['key' => 'spot_penalty', 'label' => 'SPOT PENALTY'],
    ['key' => 'miscellaneous', 'label' => 'MISCELLANEOUS'],
];

$message = '';
$error = '';

function loadPenaltyParameters(mysqli $conn, int $station_id): array
{
    $rows = [];
    $stmt = $conn->prepare('SELECT id, penalty_name, default_amount, enabled, display_order FROM pmc_penalty_parameters WHERE station_id = ? ORDER BY display_order ASC, id ASC');
    $stmt->bind_param('i', $station_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

$currentParameters = loadPenaltyParameters($conn, $station_id);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $enabledIndexes = isset($_POST['enabled']) && is_array($_POST['enabled']) ? $_POST['enabled'] : [];
    $submittedAmounts = isset($_POST['default_amount']) && is_array($_POST['default_amount']) ? $_POST['default_amount'] : [];
    $submittedIds = isset($_POST['parameter_id']) && is_array($_POST['parameter_id']) ? $_POST['parameter_id'] : [];

    $normalizedRows = [];
    foreach ($penaltyParameters as $index => $parameter) {
        $label = $parameter['label'];
        $enabled = in_array((string)$index, $enabledIndexes, true) ? 1 : 0;
        $amountValue = trim((string)($submittedAmounts[$index] ?? '0'));
        $parameterId = isset($submittedIds[$index]) ? (int)$submittedIds[$index] : 0;
        if ($amountValue === '' || !is_numeric($amountValue)) {
            $amountValue = '0';
        }

        $normalizedRows[] = [
            'id' => $parameterId,
            'penalty_name' => $label,
            'default_amount' => (float)$amountValue,
            'enabled' => $enabled,
            'display_order' => $index,
        ];
    }

    $conn->begin_transaction();
    try {
        $deleteStmt = $conn->prepare('DELETE FROM pmc_penalty_parameters WHERE station_id = ? AND display_order >= ?');
        if (!$deleteStmt) {
            throw new Exception($conn->error);
        }
        $keepCount = count($normalizedRows);
        $deleteStmt->bind_param('ii', $station_id, $keepCount);
        if (!$deleteStmt->execute()) {
            throw new Exception($deleteStmt->error);
        }
        $deleteStmt->close();

        foreach ($normalizedRows as $row) {
            if ($row['id'] > 0) {
                $updateStmt = $conn->prepare('UPDATE pmc_penalty_parameters SET penalty_name = ?, default_amount = ?, enabled = ?, display_order = ? WHERE id = ? AND station_id = ?');
                if (!$updateStmt) {
                    throw new Exception($conn->error);
                }
                $updateStmt->bind_param('sdiiii', $row['penalty_name'], $row['default_amount'], $row['enabled'], $row['display_order'], $row['id'], $station_id);
                if (!$updateStmt->execute()) {
                    throw new Exception($updateStmt->error);
                }
                $updateStmt->close();
            } else {
                $insertStmt = $conn->prepare('INSERT INTO pmc_penalty_parameters (station_id, penalty_name, default_amount, enabled, display_order) VALUES (?, ?, ?, ?, ?)');
                if (!$insertStmt) {
                    throw new Exception($conn->error);
                }
                $insertStmt->bind_param('isdii', $station_id, $row['penalty_name'], $row['default_amount'], $row['enabled'], $row['display_order']);
                if (!$insertStmt->execute()) {
                    throw new Exception($insertStmt->error);
                }
                $insertStmt->close();
            }
        }

        $conn->commit();
        $message = 'Penalty parameter configuration saved successfully.';
        $currentParameters = loadPenaltyParameters($conn, $station_id);
    } catch (Throwable $e) {
        $conn->rollback();
        $error = 'Failed to save penalty configuration: ' . $e->getMessage();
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
                    <span class="text-gray-900 font-medium">Setup Penalty</span>
                </div>

                <div class="mb-8">
                    <h1 class="text-3xl font-bold text-gray-900">Setup Penalty</h1>
                    <p class="text-gray-600 mt-2">Choose which penalty sections should appear in the auditor penalty page for <strong><?php echo htmlspecialchars($station['station_name']); ?></strong> and define the default amount for each one.</p>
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
                        <div class="mb-8 p-4 bg-purple-50 border border-purple-200 rounded-lg">
                            <div class="flex items-center gap-3">
                                <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                                </svg>
                                <div>
                                    <p class="text-sm text-purple-600 font-medium">Station</p>
                                    <p class="text-lg font-bold text-purple-900"><?php echo htmlspecialchars($station['station_name']); ?></p>
                                </div>
                            </div>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full border border-gray-200 rounded-lg overflow-hidden">
                                <thead>
                                    <tr class="bg-gray-50 border-b border-gray-200">
                                        <th class="px-4 py-3 text-left text-sm font-semibold text-gray-900">Enable</th>
                                        <th class="px-4 py-3 text-left text-sm font-semibold text-gray-900">Penalty</th>
                                        <th class="px-4 py-3 text-left text-sm font-semibold text-gray-900">Default Amount</th>
                                        <th class="px-4 py-3 text-left text-sm font-semibold text-gray-900">Key</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($penaltyParameters as $index => $parameter): ?>
                                    <?php
                                    $saved = $currentParameters[$index] ?? null;
                                    $isChecked = $saved ? ((int)$saved['enabled'] === 1) : true;
                                    $amountValue = $saved ? (string)$saved['default_amount'] : '0';
                                    $savedId = $saved ? (int)$saved['id'] : 0;
                                    ?>
                                    <tr class="border-b border-gray-200 hover:bg-gray-50">
                                        <td class="px-4 py-4">
                                            <input type="checkbox" name="enabled[]" value="<?php echo (int)$index; ?>" <?php echo $isChecked ? 'checked' : ''; ?> class="w-5 h-5 text-purple-600 rounded focus:ring-2 focus:ring-purple-500">
                                        </td>
                                        <td class="px-4 py-4 text-sm text-gray-900 font-medium"><?php echo htmlspecialchars($parameter['label']); ?></td>
                                        <td class="px-4 py-4">
                                            <input type="hidden" name="parameter_id[<?php echo (int)$index; ?>]" value="<?php echo (int)$savedId; ?>">
                                            <input type="number" step="0.01" min="0" name="default_amount[<?php echo (int)$index; ?>]" value="<?php echo htmlspecialchars($amountValue); ?>" class="w-32 px-3 py-2 border border-gray-300 rounded-lg bg-gray-50 text-gray-900 focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                                        </td>
                                        <td class="px-4 py-4 text-sm text-gray-500"><?php echo (int)$savedId > 0 ? 'ID ' . (int)$savedId : 'New'; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="flex gap-4 pt-6 border-t border-gray-200">
                            <button type="submit" class="px-6 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700 font-medium transition-colors">
                                Save Penalty Parameters
                            </button>
                            <a href="setup_location.php?station_id=<?php echo (int)$station_id; ?>" class="px-6 py-2 bg-gray-300 text-gray-800 rounded-lg hover:bg-gray-400 font-medium transition-colors">
                                Cancel
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
