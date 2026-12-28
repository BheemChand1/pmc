<?php 
include 'include/config.php';
include 'include/head.php';

$success_msg = '';
$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $zone_name = trim($_POST['zone_name']);
    $status = trim($_POST['status']);

    if (empty($zone_name) || empty($status)) {
        $error_msg = "All fields are required!";
    } else {
        $sql = "INSERT INTO pmc_zone (zone_name, status) VALUES ('$zone_name', '$status')";
        
        if ($conn->query($sql) === TRUE) {
            $success_msg = "Zone created successfully!";
        } else {
            $error_msg = "Error: " . $conn->error;
        }
    }
}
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
                        <a href="#" class="hover:text-gray-900">Zone</a>
                        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                        </svg>
                        <span class="text-gray-900 font-medium">Create Zone</span>
                    </div>

                    <!-- Main Form Section -->
                    <div class="bg-white rounded-lg p-8 shadow-sm border border-gray-200 mb-8">
                        <h2 class="text-2xl font-bold text-gray-900 mb-2">Zone Information</h2>
                        <p class="text-gray-600 mb-8">Create a new zone for your organization</p>

                        <?php if ($success_msg): ?>
                            <div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-lg text-green-800">
                                ✓ <?php echo $success_msg; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($error_msg): ?>
                            <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg text-red-800">
                                ✗ <?php echo $error_msg; ?>
                            </div>
                        <?php endif; ?>

                        <form method="POST">
                            <!-- Zone Name -->
                            <div class="mb-8">
                                <label class="block text-gray-900 font-semibold mb-2">Zone Name <span class="text-red-500">*</span></label>
                                <input 
                                    type="text" 
                                    name="zone_name"
                                    placeholder="Enter zone name" 
                                    value="<?php echo isset($_POST['zone_name']) ? htmlspecialchars($_POST['zone_name']) : ''; ?>"
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-gray-50 text-gray-900 placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                    required
                                />
                                <p class="text-gray-600 text-sm mt-2">Enter a unique name for the zone</p>
                            </div>

                            <!-- Status -->
                            <div class="mb-8">
                                <label class="block text-gray-900 font-semibold mb-2">Status <span class="text-red-600">*</span></label>
                                <select name="status" class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-gray-50 text-gray-900 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent" required>
                                    <option value="">Select status</option>
                                    <option value="Active" selected>Active</option>
                                    <option value="Inactive">Inactive</option>
                                </select>
                                <p class="text-gray-600 text-sm mt-2">Set the status for this zone</p>
                            </div>

                            <!-- Buttons -->
                            <div class="flex items-center gap-4">
                                <button 
                                    type="button"
                                    onclick="window.history.back();"
                                    class="px-6 py-3 border border-blue-600 text-blue-600 font-medium rounded-lg hover:bg-blue-50 transition-colors"
                                >
                                    Cancel
                                </button>
                                <button 
                                    type="submit"
                                    class="px-6 py-3 bg-blue-600 text-white font-medium rounded-lg hover:bg-blue-700 transition-colors flex items-center gap-2"
                                >
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                                    </svg>
                                    Create Zone
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Tips and Help Section -->
                    <div class="grid grid-cols-2 gap-8">
                        <!-- Tips for Creating Zones -->
                        <div class="bg-white rounded-lg p-6 shadow-sm border border-gray-200">
                            <div class="flex items-center gap-3 mb-6">
                                <div class="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center">
                                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                </div>
                                <h3 class="text-lg font-bold text-gray-900">Tips for Creating Zones</h3>
                            </div>
                            <ul class="space-y-4">
                                <li class="flex items-start gap-3">
                                    <svg class="w-5 h-5 text-green-500 flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 24 24">
                                        <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41L9 16.17z"></path>
                                    </svg>
                                    <span class="text-gray-700">Use clear, descriptive names for zones</span>
                                </li>
                                <li class="flex items-start gap-3">
                                    <svg class="w-5 h-5 text-green-500 flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 24 24">
                                        <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41L9 16.17z"></path>
                                    </svg>
                                    <span class="text-gray-700">Organize zones by geographical area or function</span>
                                </li>
                                <li class="flex items-start gap-3">
                                    <svg class="w-5 h-5 text-green-500 flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 24 24">
                                        <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41L9 16.17z"></path>
                                    </svg>
                                    <span class="text-gray-700">Ensure zone names are unique across your organization</span>
                                </li>
                            </ul>
                        </div>

                        <!-- Need Help Section -->
                        <div class="bg-white rounded-lg p-6 shadow-sm border border-gray-200">
                            <div class="flex items-center gap-3 mb-6">
                                <div class="w-10 h-10 bg-purple-100 rounded-full flex items-center justify-center">
                                    <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                </div>
                                <h3 class="text-lg font-bold text-gray-900">Need Help?</h3>
                            </div>
                            <p class="text-gray-700 mb-6">If you need assistance with creating zones or have questions about organization structure, our support team is here to help.</p>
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
