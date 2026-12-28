<?php
session_start();
if (empty($_SESSION['admin_logged_in']) || strtolower($_SESSION['admin_user_type'] ?? '') !== 'admin') {
    header("Location: login.php");
    exit();
}

include 'include/config.php';
include 'include/head.php';

// Fetch all stations with their billing conditions
$stationsQuery = "
    SELECT 
        s.station_id, 
        s.station_name, 
        COUNT(DISTINCT bc.id) as condition_count,
        SUM(CASE WHEN bc.is_active = 1 THEN 1 ELSE 0 END) as active_count
    FROM pmc_station s
    LEFT JOIN pmc_billing_score_conditions bc ON s.station_id = bc.station_id
    GROUP BY s.station_id, s.station_name
    ORDER BY s.station_name ASC
";

$result = $conn->query($stationsQuery);
$stations = [];
while ($result && ($row = $result->fetch_assoc())) {
    $stations[] = $row;
}

// Search functionality
$searchTerm = isset($_GET['search']) ? trim((string)$_GET['search']) : '';
if ($searchTerm !== '') {
    $stations = array_filter($stations, function($station) use ($searchTerm) {
        return stripos($station['station_name'], $searchTerm) !== false;
    });
}
?>

<div class="flex h-screen">
    <?php include 'include/sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-hidden">
        <?php include 'include/navbar.php'; ?>

        <div class="flex-1 overflow-auto scrollbar-hide">
            <div class="p-8">
                <!-- Header -->
                <div class="mb-6">
                    <h1 class="text-3xl font-bold text-gray-900">Billing Score Conditions</h1>
                    <p class="text-gray-600 mt-2">Manage score-based deduction rules for all stations</p>
                </div>

                <!-- Search Bar -->
                <div class="mb-6">
                    <form method="GET" class="flex gap-2">
                        <input 
                            type="text" 
                            name="search" 
                            placeholder="Search stations..." 
                            value="<?php echo htmlspecialchars($searchTerm); ?>"
                            class="flex-1 px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
                        >
                        <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition font-medium">
                            Search
                        </button>
                        <?php if ($searchTerm): ?>
                            <a href="view_billing_conditions.php" class="px-4 py-2 bg-gray-300 text-gray-700 rounded-lg hover:bg-gray-400 transition">
                                Clear
                            </a>
                        <?php endif; ?>
                    </form>
                </div>

                <!-- Stations Table -->
                <div class="bg-white rounded-lg shadow-md overflow-hidden">
                    <?php if (!empty($stations)): ?>
                        <table class="w-full">
                            <thead>
                                <tr class="bg-gray-100 border-b border-gray-300">
                                    <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Station Name</th>
                                    <th class="px-6 py-3 text-center text-sm font-semibold text-gray-700">Total Conditions</th>
                                    <th class="px-6 py-3 text-center text-sm font-semibold text-gray-700">Active Conditions</th>
                                    <th class="px-6 py-3 text-center text-sm font-semibold text-gray-700">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($stations as $station): ?>
                                    <tr class="border-b border-gray-200 hover:bg-gray-50 transition">
                                        <td class="px-6 py-4 text-sm text-gray-900">
                                            <strong><?php echo htmlspecialchars($station['station_name']); ?></strong>
                                        </td>
                                        <td class="px-6 py-4 text-center text-sm text-gray-700">
                                            <span class="px-3 py-1 bg-blue-100 text-blue-800 rounded-full text-xs font-medium">
                                                <?php echo (int)$station['condition_count']; ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 text-center text-sm text-gray-700">
                                            <?php if ((int)$station['active_count'] > 0): ?>
                                                <span class="px-3 py-1 bg-green-100 text-green-800 rounded-full text-xs font-medium">
                                                    <?php echo (int)$station['active_count']; ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="px-3 py-1 bg-gray-100 text-gray-800 rounded-full text-xs font-medium">
                                                    0
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4 text-center">
                                            <a href="setup_billing_conditions.php?station_id=<?php echo $station['station_id']; ?>" class="text-blue-600 hover:text-blue-800 text-sm font-medium">
                                                Edit
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="p-8 text-center">
                            <p class="text-gray-600">
                                <?php echo $searchTerm ? 'No stations found matching your search.' : 'No stations available.'; ?>
                            </p>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Info Box -->
                <div class="mt-8 p-6 bg-blue-50 border-l-4 border-blue-500 rounded">
                    <h3 class="font-semibold text-blue-900 mb-2">How Score-Based Conditions Work</h3>
                    <ul class="text-sm text-blue-800 space-y-1 list-disc list-inside">
                        <li>Each station can have multiple score ranges with different deduction percentages</li>
                        <li>When generating billing invoices, the system calculates the total score</li>
                        <li>Based on the score, the corresponding deduction rule is applied</li>
                        <li>Example: Score of 75 would trigger the 70-85 range with 5% deduction</li>
                        <li>Only active conditions will be used in billing calculations</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'include/footer.php'; ?>
