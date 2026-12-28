<?php 
include 'include/config.php';
include 'include/head.php';

$user_id = (int)$_GET['id'] ?? 0;

// Fetch user data
$user = $conn->query("SELECT * FROM feedback_users WHERE id = $user_id")->fetch_assoc();

if (!$user) {
    header("Location: view_feedback_user.php?error=Feedback user not found");
    exit();
}

// Fetch stations for dropdown
$stations = $conn->query("SELECT station_id, station_name FROM pmc_station ORDER BY station_name");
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
                        <h1 class="text-3xl font-bold text-gray-900">Edit Feedback User</h1>
                        <p class="text-gray-600 mt-2">Update feedback user information</p>
                    </div>

                    <!-- Form Card -->
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                        <form method="POST" action="update_feedback_user.php" class="space-y-6">
                            <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">

                            <!-- Username -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Username <span class="text-red-500">*</span></label>
                                <input type="text" name="username" value="<?php echo htmlspecialchars($user['username']); ?>" required placeholder="Enter username" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                            </div>

                            <!-- Password (Optional) -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Password (Leave blank to keep current)</label>
                                <input type="password" name="password" placeholder="Enter new password" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                <p class="text-gray-500 text-sm mt-1">Minimum 6 characters if changing</p>
                            </div>

                            <!-- Station -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Assigned Station</label>
                                <select name="station_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                    <option value="">Select Station (Optional)</option>
                                    <?php while ($station = $stations->fetch_assoc()): ?>
                                        <option value="<?php echo $station['station_id']; ?>" <?php echo $user['station_id'] == $station['station_id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($station['station_name']); ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>

                            <!-- Buttons -->
                            <div class="flex gap-4 pt-6">
                                <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">
                                    Update User
                                </button>
                                <a href="view_feedback_user.php" class="px-6 py-2 bg-gray-300 text-gray-800 rounded-lg hover:bg-gray-400 font-medium">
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
