<?php
include 'include/config.php';
include 'include/head.php';

$selected_station = isset($_GET['station_filter']) ? (int)$_GET['station_filter'] : null;
$stations_list = $conn->query("SELECT station_id, station_name FROM pmc_station ORDER BY station_name");

$where_clause = '';
if ($selected_station) {
    $where_clause = " WHERE frp.station_id = $selected_station";
}

$params = $conn->query("SELECT frp.*, ps.station_name FROM feedback_rating_parameters frp LEFT JOIN pmc_station ps ON frp.station_id = ps.station_id" . $where_clause . " ORDER BY frp.station_id, frp.id DESC");
?>
<div class="flex h-screen">
    <?php include 'include/sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-hidden">
        <?php include 'include/navbar.php'; ?>

        <div class="flex-1 overflow-auto scrollbar-hide">
            <div class="p-8">
                <div class="flex items-center justify-between mb-8">
                    <div>
                        <h1 class="text-3xl font-bold text-gray-900">Rating Parameters</h1>
                        <p class="text-gray-600 mt-2">Manage station-wise feedback rating configuration</p>
                    </div>
                    <a href="create_feedback_rating_parameter.php" class="px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">+ Add Rating Parameter</a>
                </div>

                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 mb-6">
                    <div class="flex items-end gap-4">
                        <div class="flex-1">
                            <label class="block text-sm font-medium text-gray-700 mb-2">Filter by Station</label>
                            <form method="GET" class="flex gap-3">
                                <select name="station_filter" class="flex-1 px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent" onchange="this.form.submit()">
                                    <option value="">All Stations</option>
                                    <?php
                                    $stations_list->data_seek(0);
                                    while ($station = $stations_list->fetch_assoc()):
                                    ?>
                                        <option value="<?php echo $station['station_id']; ?>" <?php echo $selected_station == $station['station_id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($station['station_name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </form>
                        </div>
                        <?php if ($selected_station): ?>
                            <a href="view_feedback_rating_parameter.php" class="px-4 py-2 bg-gray-300 text-gray-800 rounded-lg hover:bg-gray-400 font-medium">Clear Filter</a>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (isset($_GET['success'])): ?>
                    <div class="mb-6 p-4 bg-green-100 border border-green-400 text-green-700 rounded-lg">
                        <?php echo htmlspecialchars($_GET['success']); ?>
                    </div>
                <?php endif; ?>

                <?php if (isset($_GET['error'])): ?>
                    <div class="mb-6 p-4 bg-red-100 border border-red-400 text-red-700 rounded-lg">
                        <?php echo htmlspecialchars($_GET['error']); ?>
                    </div>
                <?php endif; ?>

                <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                    <?php if ($params->num_rows > 0): ?>
                        <div class="overflow-x-auto">
                            <table class="w-full">
                                <thead class="bg-gray-50 border-b border-gray-200">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">ID</th>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Rating Name</th>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Value</th>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Station</th>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Created Date</th>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Last Updated</th>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200">
                                    <?php while ($row = $params->fetch_assoc()): ?>
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-6 py-4 text-sm text-gray-900 font-medium">RP<?php echo str_pad($row['id'], 4, '0', STR_PAD_LEFT); ?></td>
                                            <td class="px-6 py-4 text-sm text-gray-900"><?php echo htmlspecialchars($row['rating_name']); ?></td>
                                            <td class="px-6 py-4 text-sm text-gray-900"><?php echo htmlspecialchars($row['value']); ?></td>
                                            <td class="px-6 py-4 text-sm text-gray-600"><?php echo htmlspecialchars($row['station_name'] ?? 'N/A'); ?></td>
                                            <td class="px-6 py-4 text-sm text-gray-600"><?php echo date('M d, Y', strtotime($row['created_at'])); ?></td>
                                            <td class="px-6 py-4 text-sm text-gray-600"><?php echo date('M d, Y h:i A', strtotime($row['updated_at'])); ?></td>
                                            <td class="px-6 py-4 text-sm">
                                                <div class="flex gap-2">
                                                    <a href="edit_feedback_rating_parameter.php?id=<?php echo $row['id']; ?>" class="px-3 py-1 bg-yellow-100 text-yellow-800 rounded hover:bg-yellow-200 font-medium">Edit</a>
                                                    <a href="delete_feedback_rating_parameter.php?id=<?php echo $row['id']; ?>" class="px-3 py-1 bg-red-100 text-red-800 rounded hover:bg-red-200 font-medium" onclick="return confirm('Are you sure you want to delete this rating parameter?')">Delete</a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="p-8 text-center">
                            <p class="text-gray-600">No rating parameters found. <a href="create_feedback_rating_parameter.php" class="text-blue-600 hover:underline">Create one now</a></p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
