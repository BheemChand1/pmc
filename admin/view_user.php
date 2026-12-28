<?php 
include 'include/config.php';
include 'include/head.php';

// Fetch all users (explicit columns)
$users = $conn->query("SELECT u.id, u.name, u.login_username, u.email, u.phone_number, u.designation, u.user_type, u.zone_id, u.division_id, u.station_id, u.status,
                        z.zone_name, 
                        d.division_name, 
                        s.station_name
                        FROM pmc_user u 
                        LEFT JOIN pmc_zone z ON u.zone_id = z.zone_id 
                        LEFT JOIN pmc_division d ON u.division_id = d.division_id 
                        LEFT JOIN pmc_station s ON u.station_id = s.station_id 
                        ORDER BY u.name");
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
                            <h1 class="text-3xl font-bold text-gray-900">Users</h1>
                            <p class="text-gray-600 mt-2">Manage system users</p>
                        </div>
                        <a href="create_user.php" class="px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">
                            + Add User
                        </a>
                    </div>

                    <!-- Success Message -->
                    <?php if (isset($_GET['success'])): ?>
                        <div class="mb-6 p-4 bg-green-100 border border-green-400 text-green-700 rounded-lg">
                            <?php echo htmlspecialchars($_GET['success']); ?>
                        </div>
                    <?php endif; ?>

                    <!-- Users Table -->
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full">
                                <thead class="bg-gray-50 border-b border-gray-200">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Name</th>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Username</th>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Email</th>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Phone</th>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Designation</th>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Type</th>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Zone</th>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Division</th>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Station</th>
                                        <!-- Valid From / Valid To removed -->
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Status</th>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200">
                                    <?php while ($user = $users->fetch_assoc()): ?>
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-6 py-4 text-sm text-gray-900"><?php echo htmlspecialchars($user['name']); ?></td>
                                            <td class="px-6 py-4 text-sm text-gray-600"><?php echo htmlspecialchars($user['login_username']); ?></td>
                                            <td class="px-6 py-4 text-sm text-gray-600"><?php echo htmlspecialchars($user['email']); ?></td>
                                            <td class="px-6 py-4 text-sm text-gray-600"><?php echo htmlspecialchars($user['phone_number']); ?></td>
                                            <td class="px-6 py-4 text-sm text-gray-600"><?php echo htmlspecialchars($user['designation']); ?></td>
                                            <td class="px-6 py-4 text-sm">
                                                <span class="px-3 py-1 bg-blue-100 text-blue-800 rounded-full text-xs font-semibold">
                                                    <?php echo htmlspecialchars($user['user_type']); ?>
                                                </span>
                                            </td>
                                            <td class="px-6 py-4 text-sm text-gray-600"><?php echo htmlspecialchars($user['zone_name'] ?? 'N/A'); ?></td>
                                            <td class="px-6 py-4 text-sm text-gray-600"><?php echo htmlspecialchars($user['division_name'] ?? 'N/A'); ?></td>
                                            <td class="px-6 py-4 text-sm text-gray-600"><?php echo htmlspecialchars($user['station_name'] ?? 'N/A'); ?></td>
                                            <!-- Valid From / Valid To removed -->
                                            <td class="px-6 py-4 text-sm">
                                                <?php if ($user['status'] === 'Active'): ?>
                                                    <span class="px-3 py-1 bg-green-100 text-green-800 rounded-full text-xs font-semibold">Active</span>
                                                <?php else: ?>
                                                    <span class="px-3 py-1 bg-gray-100 text-gray-800 rounded-full text-xs font-semibold">Inactive</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-6 py-4 text-sm">
                                                <div class="flex gap-2">
                                                    <a href="edit_user.php?id=<?php echo $user['id']; ?>" class="px-3 py-1 bg-yellow-100 text-yellow-800 rounded hover:bg-yellow-200 font-medium">
                                                        Edit
                                                    </a>
                                                    <a href="delete_user.php?id=<?php echo $user['id']; ?>" class="px-3 py-1 bg-red-100 text-red-800 rounded hover:bg-red-200 font-medium" onclick="return confirm('Are you sure?')">
                                                        Delete
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>

</html>
