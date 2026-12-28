<?php 
include 'include/config.php';
include 'include/head.php';

// Fetch stations from database with zone and division names
$sql = "SELECT s.station_id, s.station_name, s.short_name, s.status, z.zone_name, d.division_name 
        FROM pmc_station s 
        JOIN pmc_zone z ON s.zone_id = z.zone_id 
        JOIN pmc_division d ON s.division_id = d.division_id 
        ORDER BY s.station_name";
$stations_result = $conn->query($sql);
$total_stations = $stations_result->num_rows;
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
                        <a href="index.php" class="flex items-center gap-2 hover:text-gray-900">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-3m0 0l7-4 7 4M5 9v7a1 1 0 001 1h12a1 1 0 001-1V9m-9 4l4 2.5"></path>
                            </svg>
                            Dashboard
                        </a>
                        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                        </svg>
                        <span class="text-gray-900 font-medium">Stations</span>
                    </div>

                    <!-- Title -->
                    <h1 class="text-3xl font-bold text-gray-900 mb-8">Station List</h1>

                    <?php if (isset($_GET['msg']) && $_GET['msg'] === 'deleted'): ?>
                        <div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-lg text-green-800">
                            ✓ Station deleted successfully!
                        </div>
                    <?php endif; ?>
                    <?php if (isset($_GET['error']) && $_GET['error'] === 'delete_failed'): ?>
                        <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg text-red-800">
                            ✗ Failed to delete station
                        </div>
                    <?php endif; ?>

                    <!-- Stats Cards -->
                    <div class="grid grid-cols-3 gap-6 mb-8">
                        <!-- Total Stations Card -->
                        <div class="bg-white rounded-lg p-6 shadow-sm border border-gray-200">
                            <div class="flex items-start justify-between">
                                <div class="flex-1">
                                    <p class="text-gray-600 text-sm font-medium">Total Stations</p>
                                    <p class="text-4xl font-bold text-gray-900 mt-2"><?php echo $total_stations; ?></p>
                                </div>
                                <div class="w-12 h-12 bg-blue-100 rounded-lg flex items-center justify-center">
                                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                                    </svg>
                                </div>
                            </div>
                        </div>

                        <!-- Active Users Card -->
                        <div class="bg-white rounded-lg p-6 shadow-sm border border-gray-200">
                            <div class="flex items-start justify-between">
                                <div class="flex-1">
                                    <p class="text-gray-600 text-sm font-medium">Active Users</p>
                                    <p class="text-4xl font-bold text-gray-900 mt-2">24</p>
                                </div>
                                <div class="w-12 h-12 bg-green-100 rounded-lg flex items-center justify-center">
                                    <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.856-1.487M15 10a3 3 0 11-6 0 3 3 0 016 0zM4 20h16a2 2 0 002-2v-2a3 3 0 00-3-3H5a3 3 0 00-3 3v2a2 2 0 002 2z"></path>
                                    </svg>
                                </div>
                            </div>
                        </div>

                        <!-- Recent Activity Card -->
                        <div class="bg-white rounded-lg p-6 shadow-sm border border-gray-200">
                            <div class="flex items-start justify-between">
                                <div class="flex-1">
                                    <p class="text-gray-600 text-sm font-medium">Recent Activity</p>
                                    <p class="text-4xl font-bold text-gray-900 mt-2">28</p>
                                </div>
                                <div class="w-12 h-12 bg-purple-100 rounded-lg flex items-center justify-center">
                                    <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                                    </svg>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- All Stations Table -->
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 mb-8">
                        <!-- Table Header -->
                        <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
                            <h2 class="text-lg font-bold text-gray-900">All Stations</h2>
                            <div class="flex items-center gap-4">
                                <div class="relative">
                                    <input type="text" placeholder="Search stations..." class="pl-10 pr-4 py-2 border border-gray-300 rounded-lg bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" style="width: 250px;">
                                    <svg class="w-5 h-5 absolute left-3 top-2.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                    </svg>
                                </div>
                                <select class="px-4 py-2 border border-gray-300 rounded-lg bg-white text-sm text-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    <option>All</option>
                                    <option>Active</option>
                                    <option>Inactive</option>
                                </select>
                            </div>
                        </div>

                        <!-- Table -->
                        <div class="overflow-x-auto">
                            <table class="w-full">
                                <thead>
                                    <tr class="border-b border-gray-200 bg-gray-50">
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-900">Station ID</th>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-900">Station Name</th>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-900">Short Name</th>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-900">Zone</th>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-900">Division</th>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-900">Status</th>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-900">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    if ($stations_result->num_rows > 0) {
                                        while($row = $stations_result->fetch_assoc()) {
                                    ?>
                                    <tr class="border-b border-gray-200 hover:bg-gray-50">
                                        <td class="px-6 py-4 text-sm text-gray-900">S<?php echo str_pad($row['station_id'], 3, '0', STR_PAD_LEFT); ?></td>
                                        <td class="px-6 py-4 text-sm text-gray-900"><?php echo $row['station_name']; ?></td>
                                        <td class="px-6 py-4 text-sm text-gray-900"><?php echo $row['short_name']; ?></td>
                                        <td class="px-6 py-4 text-sm text-gray-900"><?php echo $row['zone_name']; ?></td>
                                        <td class="px-6 py-4 text-sm text-gray-900"><?php echo $row['division_name']; ?></td>
                                        <td class="px-6 py-4 text-sm">
                                            <?php if ($row['status'] === 'Active'): ?>
                                                <span class="px-3 py-1 bg-green-100 text-green-800 rounded-full text-xs font-semibold">Active</span>
                                            <?php else: ?>
                                                <span class="px-3 py-1 bg-gray-100 text-gray-800 rounded-full text-xs font-semibold">Inactive</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4 text-sm flex items-center gap-3">
                                            <a href="add_contract_details.php?station_id=<?php echo $row['station_id']; ?>" class="inline-flex items-center gap-1 px-3 py-1 text-green-600 bg-green-50 rounded-lg hover:bg-green-100 transition-colors">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                                                </svg>
                                                Add Contract Details
                                            </a>
                                            <a href="setup_location.php?station_id=<?php echo $row['station_id']; ?>" class="inline-flex items-center gap-1 px-3 py-1 text-purple-600 bg-purple-50 rounded-lg hover:bg-purple-100 transition-colors">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"></path>
                                                </svg>
                                                Setup
                                            </a>
                                            <a href="login_auditor.php?station_id=<?php echo $row['station_id']; ?>" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 px-3 py-1 text-indigo-600 bg-indigo-50 rounded-lg hover:bg-indigo-100 transition-colors">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 3h6v6m0-6L10 14"></path>
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h6"></path>
                                                </svg>
                                                Login
                                            </a>
                                            <a href="edit_station.php?id=<?php echo $row['station_id']; ?>" class="inline-flex items-center gap-1 px-3 py-1 text-blue-600 bg-blue-50 rounded-lg hover:bg-blue-100 transition-colors">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                                </svg>
                                                Edit
                                            </a>
                                            <a href="delete_station.php?id=<?php echo $row['station_id']; ?>" onclick="return confirm('Are you sure you want to delete this station?');" class="inline-flex items-center gap-1 px-3 py-1 text-red-600 bg-red-50 rounded-lg hover:bg-red-100 transition-colors">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                                </svg>
                                                Delete
                                            </a>
                                        </td>
                                    </tr>
                                    <?php 
                                        }
                                    } else {
                                    ?>
                                    <tr>
                                        <td colspan="7" class="px-6 py-4 text-center text-gray-600">No stations found</td>
                                    </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Pagination -->
                        <div class="px-6 py-4 border-t border-gray-200 flex items-center justify-between">
                            <p class="text-sm text-gray-600">Showing <?php echo $total_stations; ?> stations</p>
                            <div class="flex items-center gap-2">
                                <button class="p-2 text-gray-600 hover:text-gray-900 disabled:opacity-50">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                                    </svg>
                                </button>
                                <button class="px-3 py-1 text-sm font-semibold text-blue-600 bg-blue-50 rounded-lg">1</button>
                                <button class="p-2 text-gray-600 hover:text-gray-900">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Info Sections -->
                    <div class="grid grid-cols-2 gap-8">
                        <!-- Managing Stations -->
                        <div class="bg-white rounded-lg p-6 shadow-sm border border-gray-200">
                            <div class="flex items-center gap-3 mb-6">
                                <div class="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center">
                                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                </div>
                                <h3 class="text-lg font-bold text-gray-900">Managing Stations</h3>
                            </div>
                            <p class="text-gray-700 mb-4">Stations are the individual cleaning centers within your divisions. Manage and monitor all station activities from here.</p>
                            <a href="#" class="inline-flex items-center gap-2 text-blue-600 font-medium hover:text-blue-700">
                                Learn more about stations
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                </svg>
                            </a>
                        </div>

                        <!-- Need Help -->
                        <div class="bg-white rounded-lg p-6 shadow-sm border border-gray-200">
                            <div class="flex items-center gap-3 mb-6">
                                <div class="w-10 h-10 bg-purple-100 rounded-full flex items-center justify-center">
                                    <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                </div>
                                <h3 class="text-lg font-bold text-gray-900">Need Help?</h3>
                            </div>
                            <p class="text-gray-700 mb-4">Our support team is here to help you with any questions about managing stations or setting up your organization structure.</p>
                            <a href="#" class="inline-flex items-center gap-2 text-purple-600 font-medium hover:text-purple-700">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 5.636l-3.536 3.536m0 5.656l3.536 3.536M9.172 9.172L5.636 5.636m3.536 9.192l-3.536 3.536M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-5 0a4 4 0 11-8 0 4 4 0 018 0z"></path>
                                </svg>
                                Contact Support
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

</body>

</html>
