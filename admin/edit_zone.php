<?php 
include 'include/config.php';
include 'include/head.php';

$success_msg = '';
$error_msg = '';
$zone = null;

// Get zone ID from URL
$zone_id = isset($_GET['id']) ? intval($_GET['id']) : null;

if (!$zone_id) {
    header("Location: view_zone.php");
    exit;
}

// Fetch zone data
$zone_result = $conn->query("SELECT * FROM pmc_zone WHERE zone_id='$zone_id'");
if ($zone_result->num_rows === 0) {
    header("Location: view_zone.php");
    exit;
}
$zone = $zone_result->fetch_assoc();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $zone_name = trim($_POST['zone_name']);
    $status = trim($_POST['status']);

    if (empty($zone_name) || empty($status)) {
        $error_msg = "All fields are required!";
    } else {
        $sql = "UPDATE pmc_zone SET zone_name='$zone_name', status='$status' WHERE zone_id='$zone_id'";
        
        if ($conn->query($sql) === TRUE) {
            $success_msg = "Zone updated successfully!";
            // Refresh zone data
            $zone_result = $conn->query("SELECT * FROM pmc_zone WHERE zone_id='$zone_id'");
            $zone = $zone_result->fetch_assoc();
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
                        <a href="view_zone.php" class="hover:text-gray-900">Zone</a>
                        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                        </svg>
                        <span class="text-gray-900 font-medium">Edit Zone</span>
                    </div>

                    <!-- Main Form Section -->
                    <div class="bg-white rounded-lg p-8 shadow-sm border border-gray-200 mb-8">
                        <h2 class="text-2xl font-bold text-gray-900 mb-2">Edit Zone</h2>
                        <p class="text-gray-600 mb-8">Update zone information</p>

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
                                    value="<?php echo htmlspecialchars($zone['zone_name']); ?>"
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-gray-50 text-gray-900 placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                    required
                                />
                                <p class="text-gray-600 text-sm mt-2">Enter zone name</p>
                            </div>

                            <!-- Status -->
                            <div class="mb-8">
                                <label class="block text-gray-900 font-semibold mb-2">Status <span class="text-red-600">*</span></label>
                                <select name="status" class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-gray-50 text-gray-900 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent" required>
                                    <option value="">Select status</option>
                                    <option value="Active" <?php echo ($zone['status'] === 'Active') ? 'selected' : ''; ?>>Active</option>
                                    <option value="Inactive" <?php echo ($zone['status'] === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                                </select>
                                <p class="text-gray-600 text-sm mt-2">Set the status for this zone</p>
                            </div>

                            <!-- Buttons -->
                            <div class="flex items-center gap-4">
                                <a 
                                    href="view_zone.php"
                                    class="px-6 py-3 border border-blue-600 text-blue-600 font-medium rounded-lg hover:bg-blue-50 transition-colors cursor-pointer"
                                >
                                    Cancel
                                </a>
                                <button 
                                    type="submit"
                                    class="px-6 py-3 bg-blue-600 text-white font-medium rounded-lg hover:bg-blue-700 transition-colors flex items-center gap-2"
                                >
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                    </svg>
                                    Update Zone
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
