<?php
include 'include/config.php';
include 'include/head.php';

$station_id = isset($_GET['station_id']) ? (int)$_GET['station_id'] : 0;

if ($station_id <= 0) {
    header("Location: view_station.php?error=Invalid station ID");
    exit();
}

// Fetch station details
$stmt = $conn->prepare("SELECT station_id, station_name FROM pmc_station WHERE station_id = ?");
$stmt->bind_param('i', $station_id);
$stmt->execute();
$station = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$station) {
    header("Location: view_station.php?error=Station not found");
    exit();
}

$reports = [
    'daily_surprise.php' => 'Daily Surprise Visit',
    'daily_performance.php' => 'Cleanliness Report',
    'chemical_report.php' => 'Chemical Report',
    'manpower_log.php' => 'Manpower Log',
    'daily_machine_report.php' => 'Daily Machine Report',
    'feedback' => 'Feedback',
    'billing-invoice.php' => 'Billing Invoice'
];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $enabled = $_POST['enabled'] ?? [];

    // Delete existing assignments for this station
    $del = $conn->prepare("DELETE FROM report_assignments WHERE station_id = ?");
    $del->bind_param('i', $station_id);
    $del->execute();
    $del->close();

    // Insert new assignments
    $order = 0;
    $ins = $conn->prepare("INSERT INTO report_assignments (station_id, report_key, enabled, display_order) VALUES (?,?,?,?)");
    foreach ($reports as $key => $label) {
        $isEnabled = in_array($key, $enabled) ? 1 : 0;
        $ins->bind_param('isii', $station_id, $key, $isEnabled, $order);
        $ins->execute();
        $order++;
    }
    $ins->close();

    $message = 'Reports assigned successfully to ' . htmlspecialchars($station['station_name']) . '.';
}

// Fetch current assignments
$currentAssignments = [];
$stmt = $conn->prepare("SELECT report_key, enabled FROM report_assignments WHERE station_id = ? ORDER BY display_order ASC");
$stmt->bind_param('i', $station_id);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    $currentAssignments[$r['report_key']] = (int)$r['enabled'];
}
$stmt->close();

// If no assignments exist, default all to enabled
if (empty($currentAssignments)) {
    foreach (array_keys($reports) as $key) {
        $currentAssignments[$key] = 1;
    }
}

$setupRoutes = [
    'daily_surprise.php' => 'setup_daily_surprise_visit.php',
    'daily_performance.php' => 'setup_cleanliness.php',
    'chemical_report.php' => 'setup_chemical.php',
    'manpower_log.php' => 'setup_manpower.php',
    'daily_machine_report.php' => 'setup_machine.php',
    'feedback' => 'create_feedback_station.php',
    'billing-invoice.php' => 'setup_billing.php',
];
?>
<div class="flex h-screen">
    <?php include 'include/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col overflow-hidden">
        <?php include 'include/navbar.php'; ?>

        <!-- Scrollable Content -->
        <div class="flex-1 overflow-auto scrollbar-hide">
            <div class="p-8">
                <!-- Breadcrumb -->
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
                    <span class="text-gray-900 font-medium">Setup Location Reports</span>
                </div>

                <!-- Header -->
                <div class="mb-8">
                    <h1 class="text-3xl font-bold text-gray-900">Setup Location Reports</h1>
                    <p class="text-gray-600 mt-2">Assign available reports to <strong><?php echo htmlspecialchars($station['station_name']); ?></strong> station</p>
                </div>

                <?php if (!empty($message)): ?>
                    <div class="mb-6 p-4 bg-green-100 border border-green-400 text-green-700 rounded-lg">
                        ✓ <?php echo $message; ?>
                    </div>
                <?php endif; ?>

                <!-- Form Card -->
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                    <form method="POST" class="space-y-6">
                        <!-- Station Info -->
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

                        <!-- Available Reports -->
                        <div>
                            <label class="block text-sm font-bold text-gray-700 mb-4">Available Reports</label>
                            <p class="text-xs text-gray-500 mb-4">Select which reports should be visible for this station</p>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <?php foreach ($reports as $key => $label): ?>
                                    <div class="flex items-center gap-3 p-4 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors">
                                        <input 
                                            type="checkbox" 
                                            id="report_<?php echo htmlspecialchars($key); ?>" 
                                            name="enabled[]" 
                                            value="<?php echo htmlspecialchars($key); ?>"
                                            <?php if (!empty($currentAssignments[$key])) echo 'checked'; ?>
                                            class="w-5 h-5 text-blue-600 rounded focus:ring-2 focus:ring-blue-500 cursor-pointer"
                                        >
                                        <label for="report_<?php echo htmlspecialchars($key); ?>" class="flex-1 cursor-pointer">
                                            <p class="font-medium text-gray-900"><?php echo htmlspecialchars($label); ?></p>
                                            <p class="text-xs text-gray-500"><?php echo htmlspecialchars($key); ?></p>
                                        </label>
                                        <a href="<?php echo (isset($setupRoutes[$key]) ? $setupRoutes[$key] : 'setup_report_parameters.php') . '?station_id=' . $station_id . (($key === 'daily_surprise.php' || $key === 'daily_performance.php' || $key === 'chemical_report.php' || $key === 'manpower_log.php' || $key === 'daily_machine_report.php' || $key === 'feedback' || $key === 'billing-invoice.php') ? '' : '&report_key=' . urlencode($key)); ?>" class="px-3 py-1 text-sm bg-green-600 text-white rounded hover:bg-green-700 transition-colors whitespace-nowrap">
                                            Setup Report
                                        </a>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Buttons -->
                        <div class="flex gap-4 pt-6 border-t border-gray-200">
                            <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium transition-colors">
                                Save Report Configuration
                            </button>
                            <a href="view_station.php" class="px-6 py-2 bg-gray-300 text-gray-800 rounded-lg hover:bg-gray-400 font-medium transition-colors">
                                Cancel
                            </a>
                        </div>
                    </form>
                </div>

                <!-- Info Box -->
                <div class="mt-8 bg-blue-50 border border-blue-200 rounded-lg p-6">
                    <div class="flex items-start gap-3">
                        <svg class="w-6 h-6 text-blue-600 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <div>
                            <h3 class="font-semibold text-blue-900 mb-2">Report Configuration</h3>
                            <p class="text-sm text-blue-800">The reports selected here will be visible to auditors accessing this station. Dashboard is always available. Reports not selected will be hidden from the sidebar menu for this location.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

</body>
</html>
