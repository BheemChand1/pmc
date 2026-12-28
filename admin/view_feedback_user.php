<?php 
include 'include/config.php';
include 'include/head.php';

// Fetch all feedback users
$users = $conn->query("SELECT fu.*, ps.station_name FROM feedback_users fu LEFT JOIN pmc_station ps ON fu.station_id = ps.station_id ORDER BY fu.username");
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
                    <div class="flex items-center justify-between mb-8">
                        <div>
                            <h1 class="text-3xl font-bold text-gray-900">Feedback Users</h1>
                            <p class="text-gray-600 mt-2">Manage feedback collection staff</p>
                        </div>
                        <a href="create_feedback_user.php" class="px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">
                            + Add User
                        </a>
                    </div>

                    <!-- Success Message -->
                    <?php if (isset($_GET['success'])): ?>
                        <div class="mb-6 p-4 bg-green-100 border border-green-400 text-green-700 rounded-lg">
                            <?php echo htmlspecialchars($_GET['success']); ?>
                        </div>
                    <?php endif; ?>

                    <!-- Error Message -->
                    <?php if (isset($_GET['error'])): ?>
                        <div class="mb-6 p-4 bg-red-100 border border-red-400 text-red-700 rounded-lg">
                            <?php echo htmlspecialchars($_GET['error']); ?>
                        </div>
                    <?php endif; ?>

                    <!-- Feedback Users Table -->
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                        <?php if ($users->num_rows > 0): ?>
                            <div class="overflow-x-auto">
                                <table class="w-full">
                                    <thead class="bg-gray-50 border-b border-gray-200">
                                        <tr>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">ID</th>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Username</th>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Assigned Station</th>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Created Date</th>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Last Updated</th>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-200">
                                        <?php while ($row = $users->fetch_assoc()): ?>
                                            <tr class="hover:bg-gray-50">
                                                <td class="px-6 py-4 text-sm text-gray-900 font-medium">FU<?php echo str_pad($row['id'], 4, '0', STR_PAD_LEFT); ?></td>
                                                <td class="px-6 py-4 text-sm text-gray-900"><?php echo htmlspecialchars($row['username']); ?></td>
                                                <td class="px-6 py-4 text-sm text-gray-600"><?php echo htmlspecialchars($row['station_name'] ?? 'N/A'); ?></td>
                                                <td class="px-6 py-4 text-sm text-gray-600"><?php echo date('M d, Y', strtotime($row['created_at'])); ?></td>
                                                <td class="px-6 py-4 text-sm text-gray-600"><?php echo date('M d, Y h:i A', strtotime($row['updated_at'])); ?></td>
                                                <td class="px-6 py-4 text-sm">
                                                    <div class="flex gap-2">
                                                        <a href="edit_feedback_user.php?id=<?php echo $row['id']; ?>" class="px-3 py-1 bg-yellow-100 text-yellow-800 rounded hover:bg-yellow-200 font-medium">
                                                            Edit
                                                        </a>
                                                        <a href="delete_feedback_user.php?id=<?php echo $row['id']; ?>" class="px-3 py-1 bg-red-100 text-red-800 rounded hover:bg-red-200 font-medium" onclick="return confirm('Are you sure you want to delete this user?')">
                                                            Delete
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="p-8 text-center">
                                <p class="text-gray-600">No feedback users found. <a href="create_feedback_user.php" class="text-blue-600 hover:underline">Create one now</a></p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>

</html>
