<?php 
session_start();

if (empty($_SESSION['admin_logged_in']) || strtolower($_SESSION['admin_user_type'] ?? '') !== 'admin') {
    header("Location: login.php");
    exit();
}

include 'include/config.php';
include 'include/head.php';

// Fetch statistics from database
$total_zones = $conn->query("SELECT COUNT(*) as count FROM pmc_zone")->fetch_assoc()['count'];
$total_divisions = $conn->query("SELECT COUNT(*) as count FROM pmc_division")->fetch_assoc()['count'];
$total_stations = $conn->query("SELECT COUNT(*) as count FROM pmc_station")->fetch_assoc()['count'];
$active_stations = $conn->query("SELECT COUNT(*) as count FROM pmc_station WHERE status='Active'")->fetch_assoc()['count'];
$total_users = $conn->query("SELECT COUNT(*) as count FROM pmc_user")->fetch_assoc()['count'];
$inactive_stations = $total_stations - $active_stations;

// Get status breakdown
$active_percentage = $total_stations > 0 ? round(($active_stations / $total_stations) * 100, 1) : 0;

// Fetch feedback statistics
$total_feedback_stations = $conn->query("SELECT COUNT(*) as count FROM feedback_stations")->fetch_assoc()['count'];
$total_feedback_users = $conn->query("SELECT COUNT(*) as count FROM feedback_users")->fetch_assoc()['count'];
$total_feedback_questions = $conn->query("SELECT COUNT(*) as count FROM feedback_questions")->fetch_assoc()['count'];
$active_feedback_questions = $conn->query("SELECT COUNT(*) as count FROM feedback_questions WHERE status='Active'")->fetch_assoc()['count'];
$total_feedback_forms = $conn->query("SELECT COUNT(*) as count FROM feedback_form")->fetch_assoc()['count'];
$total_feedback_answers = $conn->query("SELECT COUNT(*) as count FROM feedback_answers")->fetch_assoc()['count'];
?>
    <div class="flex h-screen">
        <?php include 'include/sidebar.php'; ?>

        <!-- Main Content -->
        <div class="flex-1 flex flex-col overflow-hidden">
            <?php include 'include/navbar.php'; ?>

            <!-- Scrollable Content -->
            <div class="flex-1 overflow-auto scrollbar-hide">
                <div class="p-8">
                    <!-- Overview Section -->
                    <div class="mb-8">
                        <div class="flex items-center justify-between mb-6">
                            <h3 class="text-xl font-semibold text-gray-900">Overview</h3>
                            <select
                                class="px-4 py-2 border border-gray-300 rounded-lg bg-white text-sm text-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option>Last 7 days</option>
                                <option>Last 30 days</option>
                                <option>Last 90 days</option>
                            </select>
                        </div>

                        <!-- Cards Grid -->
                        <div class="grid grid-cols-4 gap-6">
                            <!-- Total Zones Card -->
                            <div class="bg-white rounded-lg p-6 shadow-sm border border-gray-200">
                                <div class="flex items-start justify-between">
                                    <div class="flex-1">
                                        <p class="text-gray-600 text-sm font-medium">Total Zones</p>
                                        <p class="text-4xl font-bold text-gray-900 mt-2"><?php echo $total_zones; ?></p>
                                        <p class="text-sm text-blue-600 mt-3">
                                            <span class="font-semibold">Zones configured</span>
                                        </p>
                                    </div>
                                    <div class="w-12 h-12 bg-blue-100 rounded-lg flex items-center justify-center">
                                        <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m0 10v10l8 4m0-10l8 4"></path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <!-- Total Divisions Card -->
                            <div class="bg-white rounded-lg p-6 shadow-sm border border-gray-200">
                                <div class="flex items-start justify-between">
                                    <div class="flex-1">
                                        <p class="text-gray-600 text-sm font-medium">Total Divisions</p>
                                        <p class="text-4xl font-bold text-gray-900 mt-2"><?php echo $total_divisions; ?></p>
                                        <p class="text-sm text-green-600 mt-3">
                                            <span class="font-semibold">Divisions configured</span>
                                        </p>
                                    </div>
                                    <div class="w-12 h-12 bg-green-100 rounded-lg flex items-center justify-center">
                                        <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <!-- Total Stations Card -->
                            <div class="bg-white rounded-lg p-6 shadow-sm border border-gray-200">
                                <div class="flex items-start justify-between">
                                    <div class="flex-1">
                                        <p class="text-gray-600 text-sm font-medium">Total Stations</p>
                                        <p class="text-4xl font-bold text-gray-900 mt-2"><?php echo $total_stations; ?></p>
                                        <p class="text-sm text-purple-600 mt-3">
                                            <span class="font-semibold">Stations configured</span>
                                        </p>
                                    </div>
                                    <div class="w-12 h-12 bg-purple-100 rounded-lg flex items-center justify-center">
                                        <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <!-- Active Stations Card -->
                            <div class="bg-white rounded-lg p-6 shadow-sm border border-gray-200">
                                <div class="flex items-start justify-between">
                                    <div class="flex-1">
                                        <p class="text-gray-600 text-sm font-medium">Active Stations</p>
                                        <p class="text-4xl font-bold text-gray-900 mt-2"><?php echo $active_stations; ?></p>
                                        <p class="text-sm text-green-600 mt-3">
                                            <span class="font-semibold"><?php echo $active_percentage; ?>%</span>
                                            <span class="text-gray-500">of total</span>
                                        </p>
                                    </div>
                                    <div class="w-12 h-12 bg-yellow-100 rounded-lg flex items-center justify-center">
                                        <svg class="w-6 h-6 text-yellow-600" fill="currentColor" viewBox="0 0 24 24">
                                            <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"></path>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Feedback System Overview Section -->
                    <div class="mb-8">
                        <h3 class="text-xl font-semibold text-gray-900 mb-6">Feedback System Overview</h3>
                        
                        <!-- Feedback Cards Grid -->
                        <div class="grid grid-cols-4 gap-6">
                            <!-- Feedback Stations Card -->
                            <div class="bg-white rounded-lg p-6 shadow-sm border border-gray-200">
                                <div class="flex items-start justify-between">
                                    <div class="flex-1">
                                        <p class="text-gray-600 text-sm font-medium">Feedback Stations</p>
                                        <p class="text-4xl font-bold text-gray-900 mt-2"><?php echo $total_feedback_stations; ?></p>
                                        <p class="text-sm text-indigo-600 mt-3">
                                            <span class="font-semibold">Collection points</span>
                                        </p>
                                    </div>
                                    <div class="w-12 h-12 bg-indigo-100 rounded-lg flex items-center justify-center">
                                        <svg class="w-6 h-6 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <!-- Feedback Users Card -->
                            <div class="bg-white rounded-lg p-6 shadow-sm border border-gray-200">
                                <div class="flex items-start justify-between">
                                    <div class="flex-1">
                                        <p class="text-gray-600 text-sm font-medium">Feedback Users</p>
                                        <p class="text-4xl font-bold text-gray-900 mt-2"><?php echo $total_feedback_users; ?></p>
                                        <p class="text-sm text-cyan-600 mt-3">
                                            <span class="font-semibold">Staff members</span>
                                        </p>
                                    </div>
                                    <div class="w-12 h-12 bg-cyan-100 rounded-lg flex items-center justify-center">
                                        <svg class="w-6 h-6 text-cyan-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <!-- Feedback Questions Card -->
                            <div class="bg-white rounded-lg p-6 shadow-sm border border-gray-200">
                                <div class="flex items-start justify-between">
                                    <div class="flex-1">
                                        <p class="text-gray-600 text-sm font-medium">Survey Questions</p>
                                        <p class="text-4xl font-bold text-gray-900 mt-2"><?php echo $total_feedback_questions; ?></p>
                                        <p class="text-sm text-pink-600 mt-3">
                                            <span class="font-semibold"><?php echo $active_feedback_questions; ?> active</span>
                                        </p>
                                    </div>
                                    <div class="w-12 h-12 bg-pink-100 rounded-lg flex items-center justify-center">
                                        <svg class="w-6 h-6 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <!-- Feedback Forms Card -->
                            <div class="bg-white rounded-lg p-6 shadow-sm border border-gray-200">
                                <div class="flex items-start justify-between">
                                    <div class="flex-1">
                                        <p class="text-gray-600 text-sm font-medium">Feedback Forms</p>
                                        <p class="text-4xl font-bold text-gray-900 mt-2"><?php echo $total_feedback_forms; ?></p>
                                        <p class="text-sm text-orange-600 mt-3">
                                            <span class="font-semibold"><?php echo $total_feedback_answers; ?> responses</span>
                                        </p>
                                    </div>
                                    <div class="w-12 h-12 bg-orange-100 rounded-lg flex items-center justify-center">
                                        <svg class="w-6 h-6 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Analytics Section -->
                    <div>
                        <h3 class="text-xl font-semibold text-gray-900 mb-6">Analytics</h3>
                        <div class="grid grid-cols-3 gap-6">
                            <!-- System Overview -->
                            <div class="col-span-2 bg-white rounded-lg p-6 shadow-sm border border-gray-200">
                                <h4 class="text-lg font-semibold text-gray-900 mb-6">System Overview</h4>
                                <div class="space-y-5">
                                    <!-- Zones Progress -->
                                    <div>
                                        <div class="flex items-center justify-between mb-2">
                                            <span class="text-sm font-medium text-gray-700">Zones</span>
                                            <span class="text-sm font-semibold text-blue-600"><?php echo $total_zones; ?></span>
                                        </div>
                                        <div class="w-full bg-gray-200 rounded-full h-2">
                                            <div class="bg-blue-600 h-2 rounded-full" style="width: <?php echo min(100, ($total_zones / 10) * 100); ?>%"></div>
                                        </div>
                                    </div>
                                    <!-- Divisions Progress -->
                                    <div>
                                        <div class="flex items-center justify-between mb-2">
                                            <span class="text-sm font-medium text-gray-700">Divisions</span>
                                            <span class="text-sm font-semibold text-green-600"><?php echo $total_divisions; ?></span>
                                        </div>
                                        <div class="w-full bg-gray-200 rounded-full h-2">
                                            <div class="bg-green-600 h-2 rounded-full" style="width: <?php echo min(100, ($total_divisions / 15) * 100); ?>%"></div>
                                        </div>
                                    </div>
                                    <!-- Stations Progress -->
                                    <div>
                                        <div class="flex items-center justify-between mb-2">
                                            <span class="text-sm font-medium text-gray-700">Stations</span>
                                            <span class="text-sm font-semibold text-purple-600"><?php echo $total_stations; ?></span>
                                        </div>
                                        <div class="w-full bg-gray-200 rounded-full h-2">
                                            <div class="bg-purple-600 h-2 rounded-full" style="width: <?php echo min(100, ($total_stations / 25) * 100); ?>%"></div>
                                        </div>
                                    </div>
                                    <!-- Feedback Stations Progress -->
                                    <div>
                                        <div class="flex items-center justify-between mb-2">
                                            <span class="text-sm font-medium text-gray-700">Feedback Stations</span>
                                            <span class="text-sm font-semibold text-indigo-600"><?php echo $total_feedback_stations; ?></span>
                                        </div>
                                        <div class="w-full bg-gray-200 rounded-full h-2">
                                            <div class="bg-indigo-600 h-2 rounded-full" style="width: <?php echo min(100, ($total_feedback_stations / 20) * 100); ?>%"></div>
                                        </div>
                                    </div>
                                    <!-- Feedback Questions Progress -->
                                    <div>
                                        <div class="flex items-center justify-between mb-2">
                                            <span class="text-sm font-medium text-gray-700">Feedback Questions</span>
                                            <span class="text-sm font-semibold text-pink-600"><?php echo $total_feedback_questions; ?></span>
                                        </div>
                                        <div class="w-full bg-gray-200 rounded-full h-2">
                                            <div class="bg-pink-600 h-2 rounded-full" style="width: <?php echo min(100, ($total_feedback_questions / 30) * 100); ?>%"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Station Status Distribution -->
                            <div class="bg-white rounded-lg p-6 shadow-sm border border-gray-200">
                                <h4 class="text-lg font-semibold text-gray-900 mb-6">Station Status</h4>
                                <div class="h-64 flex items-center justify-center">
                                    <canvas id="statusChart"></canvas>
                                </div>
                                <div class="mt-6 space-y-3">
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-3">
                                            <div class="w-3 h-3 bg-green-500 rounded-full"></div>
                                            <span class="text-sm text-gray-700">Active</span>
                                        </div>
                                        <span class="text-sm font-semibold text-gray-900"><?php echo $active_stations; ?></span>
                                    </div>
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-3">
                                            <div class="w-3 h-3 bg-gray-400 rounded-full"></div>
                                            <span class="text-sm text-gray-700">Inactive</span>
                                        </div>
                                        <span class="text-sm font-semibold text-gray-900"><?php echo $inactive_stations; ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Station Status Distribution Chart
        const statusCtx = document.getElementById('statusChart').getContext('2d');
        new Chart(statusCtx, {
            type: 'doughnut',
            data: {
                labels: ['Active', 'Inactive'],
                datasets: [{
                    data: [<?php echo $active_stations; ?>, <?php echo $inactive_stations; ?>],
                    backgroundColor: [
                        '#22c55e',
                        '#9ca3af'
                    ],
                    borderColor: '#fff',
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                }
            }
        });
    </script>
</body>

</html>
