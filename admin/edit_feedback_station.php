<?php 
include 'include/config.php';
include 'include/head.php';

$station_id = (int)$_GET['id'] ?? 0;

// Fetch station data
$station = $conn->query("SELECT * FROM feedback_stations WHERE id = $station_id")->fetch_assoc();

if (!$station) {
    header("Location: view_feedback_station.php?error=Feedback station not found");
    exit();
}

// Fetch zones and divisions for dropdowns
$zones = $conn->query("SELECT DISTINCT zone_id, zone_name FROM pmc_zone ORDER BY zone_name");
$divisions = $conn->query("SELECT DISTINCT division_id, division_name FROM pmc_division ORDER BY division_name");
?>
    <div class="flex h-screen">
        <?php include 'include/sidebar.php'; ?>

        <!-- Main Content -->
        <div class="flex-1 flex flex-col overflow-hidden">
            <?php include 'include/navbar.php'; ?>

            <!-- Scrollable Content -->
            <div class="flex-1 overflow-auto scrollbar-hide">
                <div class="p-8">
                    <!-- Header -->
                    <div class="mb-8">
                        <h1 class="text-3xl font-bold text-gray-900">Edit Feedback Station</h1>
                        <p class="text-gray-600 mt-2">Update feedback station information</p>
                    </div>

                    <!-- Form Card -->
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                        <form method="POST" action="update_feedback_station.php" class="space-y-6">
                            <input type="hidden" name="station_id" value="<?php echo $station['id']; ?>">

                            <!-- Station Name -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Station Name <span class="text-red-500">*</span></label>
                                <input type="text" name="name" value="<?php echo htmlspecialchars($station['name']); ?>" required placeholder="Enter station name" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                            </div>

                            <!-- Zone -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Zone <span class="text-red-500">*</span></label>
                                <select name="zone" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                    <option value="">Select Zone</option>
                                    <?php while ($zone = $zones->fetch_assoc()): ?>
                                        <option value="<?php echo htmlspecialchars($zone['zone_name']); ?>" <?php echo $zone['zone_name'] === $station['zone'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($zone['zone_name']); ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>

                            <!-- Division -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Division <span class="text-red-500">*</span></label>
                                <select name="division" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                    <option value="">Select Division</option>
                                    <?php while ($division = $divisions->fetch_assoc()): ?>
                                        <option value="<?php echo htmlspecialchars($division['division_name']); ?>" <?php echo $division['division_name'] === $station['division'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($division['division_name']); ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>

                            <!-- Feedback Target -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Feedback Target <span class="text-red-500">*</span></label>
                                <input type="number" name="feedback_target" value="<?php echo $station['feedback_target']; ?>" required placeholder="Enter feedback target number" min="0" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                            </div>

                            <!-- OTP Status -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Enable OTP Verification</label>
                                <label class="flex items-center gap-3 cursor-pointer">
                                    <input type="checkbox" name="otp_status" value="1" <?php echo $station['otp_status'] ? 'checked' : ''; ?> class="w-4 h-4">
                                    <span class="text-sm text-gray-600">Enable OTP verification for this station</span>
                                </label>
                            </div>

                            <!-- Buttons -->
                            <div class="flex gap-4 pt-6">
                                <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">
                                    Update Station
                                </button>
                                <a href="view_feedback_station.php" class="px-6 py-2 bg-gray-300 text-gray-800 rounded-lg hover:bg-gray-400 font-medium">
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
