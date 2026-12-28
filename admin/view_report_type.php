<?php 
include 'include/config.php';
include 'include/head.php';

// Fetch all report types
$report_types = $conn->query("SELECT * FROM pmc_report_type ORDER BY report_type");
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
                            <h1 class="text-3xl font-bold text-gray-900">Report Types</h1>
                            <p class="text-gray-600 mt-2">Manage system report types</p>
                        </div>
                        <a href="create_report_type.php" class="px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">
                            + Add Report Type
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

                    <!-- Report Types Table -->
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                        <?php if ($report_types->num_rows > 0): ?>
                            <div class="overflow-x-auto">
                                <table class="w-full">
                                    <thead class="bg-gray-50 border-b border-gray-200">
                                        <tr>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">ID</th>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Report Type</th>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Created Date</th>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Last Updated</th>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-200">
                                        <?php while ($row = $report_types->fetch_assoc()): ?>
                                            <tr class="hover:bg-gray-50">
                                                <td class="px-6 py-4 text-sm text-gray-900 font-medium">RT<?php echo str_pad($row['id'], 4, '0', STR_PAD_LEFT); ?></td>
                                                <td class="px-6 py-4 text-sm text-gray-900"><?php echo htmlspecialchars($row['report_type']); ?></td>
                                                <td class="px-6 py-4 text-sm text-gray-600"><?php echo date('M d, Y', strtotime($row['created_at'])); ?></td>
                                                <td class="px-6 py-4 text-sm text-gray-600"><?php echo date('M d, Y h:i A', strtotime($row['updated_at'])); ?></td>
                                                <td class="px-6 py-4 text-sm">
                                                    <div class="flex gap-2">
                                                        <a href="edit_report_type.php?id=<?php echo $row['id']; ?>" class="px-3 py-1 bg-yellow-100 text-yellow-800 rounded hover:bg-yellow-200 font-medium">
                                                            Edit
                                                        </a>
                                                        <a href="delete_report_type.php?id=<?php echo $row['id']; ?>" class="px-3 py-1 bg-red-100 text-red-800 rounded hover:bg-red-200 font-medium" onclick="return confirm('Are you sure you want to delete this report type?')">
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
                                <p class="text-gray-600">No report types found. <a href="create_report_type.php" class="text-blue-600 hover:underline">Create one now</a></p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>

</html>
