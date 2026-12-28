<?php 
include 'include/config.php';
include 'include/head.php';

// Get filter parameter
$selected_station = isset($_GET['station_filter']) ? (int)$_GET['station_filter'] : null;

// Fetch all feedback stations for filter dropdown
$stations_list = $conn->query("SELECT id, name FROM feedback_stations ORDER BY name");

// Build query based on filter
$where_clause = "";
if ($selected_station) {
    $where_clause = " WHERE fq.station_id = $selected_station";
}

// Fetch feedback questions with filter
$questions = $conn->query("SELECT fq.*, fs.name as station_name FROM feedback_questions fq LEFT JOIN feedback_stations fs ON fq.station_id = fs.id" . $where_clause . " ORDER BY fq.created_at DESC");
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
                            <h1 class="text-3xl font-bold text-gray-900">Feedback Questions</h1>
                            <p class="text-gray-600 mt-2">Manage survey questions</p>
                        </div>
                        <a href="create_feedback_question.php" class="px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">
                            + Add Question
                        </a>
                    </div>

                    <!-- Filter Section -->
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 mb-6">
                        <div class="flex items-end gap-4">
                            <div class="flex-1">
                                <label class="block text-sm font-medium text-gray-700 mb-2">Filter by Location</label>
                                <form method="GET" class="flex gap-3">
                                    <select name="station_filter" class="flex-1 px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent" onchange="this.form.submit()">
                                        <option value="">All Stations</option>
                                        <?php 
                                        // Reset result pointer
                                        $stations_list->data_seek(0);
                                        while ($station = $stations_list->fetch_assoc()): 
                                        ?>
                                            <option value="<?php echo $station['id']; ?>" <?php echo $selected_station == $station['id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($station['name']); ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </form>
                            </div>
                            <?php if ($selected_station): ?>
                                <a href="view_feedback_question.php" class="px-4 py-2 bg-gray-300 text-gray-800 rounded-lg hover:bg-gray-400 font-medium">
                                    Clear Filter
                                </a>
                            <?php endif; ?>
                        </div>
                        <?php if ($selected_station): ?>
                            <p class="text-sm text-gray-600 mt-3">
                                <span class="font-medium">Filtered by:</span> 
                                <?php 
                                $stations_list->data_seek(0);
                                while ($station = $stations_list->fetch_assoc()) {
                                    if ($station['id'] == $selected_station) {
                                        echo htmlspecialchars($station['name']);
                                        break;
                                    }
                                }
                                ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <!-- Success Message -->
                    <?php if (isset($_GET['message'])): ?>
                        <div class="mb-6 p-4 bg-green-100 border border-green-400 text-green-700 rounded-lg">
                            <?php echo htmlspecialchars($_GET['message']); ?>
                        </div>
                    <?php endif; ?>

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

                    <!-- Feedback Questions Table -->
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                        <?php if ($questions->num_rows > 0): ?>
                            <div class="overflow-x-auto">
                                <table class="w-full">
                                    <thead class="bg-gray-50 border-b border-gray-200">
                                        <tr>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">ID</th>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Question</th>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Station</th>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Status</th>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Created Date</th>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Last Updated</th>
                                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-200">
                                        <?php while ($row = $questions->fetch_assoc()): ?>
                                            <tr class="hover:bg-gray-50">
                                                <td class="px-6 py-4 text-sm text-gray-900 font-medium">FQ<?php echo str_pad($row['id'], 4, '0', STR_PAD_LEFT); ?></td>
                                                <td class="px-6 py-4 text-sm text-gray-900">
                                                    <div class="max-w-md truncate"><?php echo htmlspecialchars(substr($row['question_text'], 0, 100)); ?><?php echo strlen($row['question_text']) > 100 ? '...' : ''; ?></div>
                                                </td>
                                                <td class="px-6 py-4 text-sm text-gray-600"><?php echo htmlspecialchars($row['station_name'] ?? 'N/A'); ?></td>
                                                <td class="px-6 py-4 text-sm">
                                                    <span class="px-3 py-1 rounded-full text-xs font-medium <?php echo $row['status'] === 'Active' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800'; ?>">
                                                        <?php echo htmlspecialchars($row['status']); ?>
                                                    </span>
                                                </td>
                                                <td class="px-6 py-4 text-sm text-gray-600"><?php echo date('M d, Y', strtotime($row['created_at'])); ?></td>
                                                <td class="px-6 py-4 text-sm text-gray-600"><?php echo date('M d, Y h:i A', strtotime($row['updated_at'])); ?></td>
                                                <td class="px-6 py-4 text-sm">
                                                    <div class="flex gap-2">
                                                        <a href="edit_feedback_question.php?id=<?php echo $row['id']; ?>" class="px-3 py-1 bg-yellow-100 text-yellow-800 rounded hover:bg-yellow-200 font-medium">
                                                            Edit
                                                        </a>
                                                        <a href="delete_feedback_question.php?id=<?php echo $row['id']; ?>" class="px-3 py-1 bg-red-100 text-red-800 rounded hover:bg-red-200 font-medium" onclick="return confirm('Are you sure you want to delete this question?')">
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
                                <p class="text-gray-600">No feedback questions found. <a href="create_feedback_question.php" class="text-blue-600 hover:underline">Create one now</a></p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>

</html>
