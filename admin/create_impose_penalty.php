<?php
include 'include/config.php';

$station_id = isset($_GET['station_id']) ? (int)$_GET['station_id'] : 0;
if ($station_id <= 0) {
    header('Location: setup_location.php?error=Invalid station ID');
    exit();
}

$stationStmt = $conn->prepare('SELECT station_id, station_name FROM pmc_station WHERE station_id = ? LIMIT 1');
if (!$stationStmt) {
    header('Location: setup_location.php?error=Unable to load station');
    exit();
}
$stationStmt->bind_param('i', $station_id);
$stationStmt->execute();
$station = $stationStmt->get_result()->fetch_assoc();
$stationStmt->close();

if (!$station) {
    header('Location: setup_location.php?error=Station not found');
    exit();
}

$message = '';
$error = '';

function loadPenaltyParameters(mysqli $conn, int $station_id): array
{
    $rows = [];
    $stmt = $conn->prepare('SELECT id, penalty_name, enabled, display_order FROM pmc_penalty_parameters WHERE station_id = ? ORDER BY display_order ASC, id ASC');
    if (!$stmt) {
        return $rows;
    }

    $stmt->bind_param('i', $station_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    $stmt->close();

    return $rows;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $penaltyName = trim((string)($_POST['penalty_name'] ?? ''));
    $enabled = isset($_POST['enabled']) ? 1 : 0;

    if ($penaltyName === '') {
        $error = 'Penalty parameter name is required.';
    } else {
        $nextOrder = 0;
        $orderStmt = $conn->prepare('SELECT COALESCE(MAX(display_order), -1) + 1 AS next_order FROM pmc_penalty_parameters WHERE station_id = ?');
        if (!$orderStmt) {
            $error = 'Database error: ' . $conn->error;
        } else {
            $orderStmt->bind_param('i', $station_id);
            $orderStmt->execute();
            $orderRes = $orderStmt->get_result();
            $orderRow = $orderRes ? $orderRes->fetch_assoc() : null;
            $orderStmt->close();
            $nextOrder = (int)($orderRow['next_order'] ?? 0);

            $insertStmt = $conn->prepare('INSERT INTO pmc_penalty_parameters (station_id, penalty_name, enabled, display_order) VALUES (?, ?, ?, ?)');
            if (!$insertStmt) {
                $error = 'Database error: ' . $conn->error;
            } else {
                $insertStmt->bind_param('isii', $station_id, $penaltyName, $enabled, $nextOrder);
                if ($insertStmt->execute()) {
                    $message = 'Penalty parameter created successfully.';
                } else {
                    $error = 'Failed to create penalty parameter: ' . $insertStmt->error;
                }
                $insertStmt->close();
            }
        }
    }
}

$currentParameters = loadPenaltyParameters($conn, $station_id);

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
                    <a href="setup_billing.php?station_id=<?php echo (int)$station_id; ?>" class="hover:text-gray-900">Setup Billing</a>
                    <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                    </svg>
                    <span class="text-gray-900 font-medium">Create Impose Penalty</span>
                </div>

                <div class="mb-8">
                    <h1 class="text-3xl font-bold text-gray-900">Create Impose Penalty</h1>
                    <p class="text-gray-600 mt-2">Create penalty parameters for <strong><?php echo htmlspecialchars($station['station_name']); ?></strong>. These are saved in pmc_penalty_parameters and shown on the penalty page.</p>
                </div>

                <?php if (!empty($message)): ?>
                    <div class="mb-6 p-4 bg-green-100 border border-green-400 text-green-700 rounded-lg">
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($error)): ?>
                    <div class="mb-6 p-4 bg-red-100 border border-red-400 text-red-700 rounded-lg">
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>

                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8 mb-8">
                    <form method="POST" class="space-y-6">
                        <div class="grid grid-cols-1 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Penalty Parameter Name</label>
                                <input type="text" name="penalty_name" required class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white text-gray-900 focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent" placeholder="e.g. Non removal of garbage">
                            </div>
                        </div>

                        <div class="flex items-center gap-3">
                            <input type="checkbox" id="enabled" name="enabled" checked class="w-5 h-5 text-purple-600 rounded focus:ring-2 focus:ring-purple-500">
                            <label for="enabled" class="text-sm text-gray-700">Enable this parameter immediately</label>
                        </div>

                        <div class="flex gap-4 pt-4 border-t border-gray-200">
                            <button type="submit" class="px-6 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700 font-medium transition-colors">
                                Create Penalty Parameter
                            </button>
                            <a href="setup_billing.php?station_id=<?php echo (int)$station_id; ?>" class="px-6 py-2 bg-gray-300 text-gray-800 rounded-lg hover:bg-gray-400 font-medium transition-colors">
                                Back to Setup Billing
                            </a>
                        </div>
                    </form>
                </div>

                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                    <h2 class="text-xl font-semibold text-gray-900 mb-4">Existing Penalty Parameters</h2>

                    <div class="overflow-x-auto">
                        <table class="w-full border border-gray-200 rounded-lg overflow-hidden">
                            <thead>
                                <tr class="bg-gray-50 border-b border-gray-200">
                                    <th class="px-4 py-3 text-left text-sm font-semibold text-gray-900">ID</th>
                                    <th class="px-4 py-3 text-left text-sm font-semibold text-gray-900">Penalty Name</th>
                                    <th class="px-4 py-3 text-left text-sm font-semibold text-gray-900">Status</th>
                                    <th class="px-4 py-3 text-left text-sm font-semibold text-gray-900">Order</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if (!empty($currentParameters)): ?>
                                <?php foreach ($currentParameters as $row): ?>
                                    <tr class="border-b border-gray-200 hover:bg-gray-50">
                                        <td class="px-4 py-3 text-sm text-gray-900"><?php echo (int)$row['id']; ?></td>
                                        <td class="px-4 py-3 text-sm text-gray-900 font-medium"><?php echo htmlspecialchars((string)$row['penalty_name']); ?></td>
                                        <td class="px-4 py-3 text-sm <?php echo (int)$row['enabled'] === 1 ? 'text-green-700' : 'text-gray-500'; ?>"><?php echo (int)$row['enabled'] === 1 ? 'Enabled' : 'Disabled'; ?></td>
                                        <td class="px-4 py-3 text-sm text-gray-500"><?php echo (int)$row['display_order']; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" class="px-4 py-6 text-center text-sm text-gray-500">No penalty parameters created for this station yet.</td>
                                </tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
