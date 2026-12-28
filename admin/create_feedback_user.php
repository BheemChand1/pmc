<?php 
include 'include/config.php';
include 'include/head.php';

// Fetch feedback stations for dropdown
$stations = $conn->query("SELECT id, name FROM feedback_stations ORDER BY name");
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
                        <h1 class="text-3xl font-bold text-gray-900">Create Feedback User</h1>
                        <p class="text-gray-600 mt-2">Add a new feedback collection staff member</p>
                    </div>

                    <!-- Form Card -->
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                        <form method="POST" action="save_feedback_user.php" class="space-y-6">
                            <!-- Username -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Username <span class="text-red-500">*</span></label>
                                <input type="text" name="username" required placeholder="Enter username" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                <p class="text-gray-500 text-sm mt-1">Unique login identifier</p>
                            </div>

                            <!-- Password -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Password <span class="text-red-500">*</span></label>
                                <input type="password" name="password" required placeholder="Enter password" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                <p class="text-gray-500 text-sm mt-1">Minimum 6 characters</p>
                            </div>

                            <!-- Station -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Assigned Station <span class="text-red-500">*</span></label>
                                <select name="station_id" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                    <option value="">Select Station</option>
                                    <?php while ($station = $stations->fetch_assoc()): ?>
                                        <option value="<?php echo $station['id']; ?>"><?php echo htmlspecialchars($station['name']); ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>

                            <!-- Buttons -->
                            <div class="flex gap-4 pt-6">
                                <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">
                                    Create User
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
