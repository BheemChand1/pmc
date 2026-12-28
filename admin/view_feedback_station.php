<?php 
include 'include/config.php';
include 'include/head.php';

// Fetch all feedback stations
$stations = $conn->query("SELECT * FROM feedback_stations ORDER BY name");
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
                            <h1 class="text-3xl font-bold text-gray-900">Feedback Stations</h1>
                            <p class="text-gray-600 mt-2">Manage feedback collection stations</p>
                        </div>
                        <a href="create_feedback_station.php" class="px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">
                            + Add Station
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

                    <!-- Feedback Stations Table -->
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                        <?php if ($stations->num_rows > 0): ?>
                            <div class="overflow-x-auto">
                                <table class="w-full">
                                    <thead class="bg-gray-50 border-b border-gray-200">
                                        <tr>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">ID</th>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Station Name</th>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Zone</th>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Division</th>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Feedback Target</th>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">OTP Status</th>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Created Date</th>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-200">
                                        <?php while ($row = $stations->fetch_assoc()): ?>
                                            <tr class="hover:bg-gray-50">
                                                <td class="px-6 py-4 text-sm text-gray-900 font-medium">FS<?php echo str_pad($row['id'], 4, '0', STR_PAD_LEFT); ?></td>
                                                <td class="px-6 py-4 text-sm text-gray-900"><?php echo htmlspecialchars($row['name']); ?></td>
                                                <td class="px-6 py-4 text-sm text-gray-600"><?php echo htmlspecialchars($row['zone']); ?></td>
                                                <td class="px-6 py-4 text-sm text-gray-600"><?php echo htmlspecialchars($row['division']); ?></td>
                                                <td class="px-6 py-4 text-sm text-gray-900 font-medium"><?php echo $row['feedback_target']; ?></td>
                                                <td class="px-6 py-4 text-sm">
                                                    <span class="px-3 py-1 rounded-lg <?php echo $row['otp_status'] ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800'; ?>">
                                                        <?php echo $row['otp_status'] ? 'Enabled' : 'Disabled'; ?>
                                                    </span>
                                                </td>
                                                <td class="px-6 py-4 text-sm text-gray-600"><?php echo date('M d, Y', strtotime($row['created_at'])); ?></td>
                                                <td class="px-6 py-4 text-sm">
                                                    <div class="flex gap-2">
                                                        <a href="edit_feedback_station.php?id=<?php echo $row['id']; ?>" class="px-3 py-1 bg-yellow-100 text-yellow-800 rounded hover:bg-yellow-200 font-medium">
                                                            Edit
                                                        </a>
                                                        <a href="delete_feedback_station.php?id=<?php echo $row['id']; ?>" class="px-3 py-1 bg-red-100 text-red-800 rounded hover:bg-red-200 font-medium" onclick="return confirm('Are you sure you want to delete this station?')">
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
                                <p class="text-gray-600">No feedback stations found. <a href="create_feedback_station.php" class="text-blue-600 hover:underline">Create one now</a></p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>

</html>
