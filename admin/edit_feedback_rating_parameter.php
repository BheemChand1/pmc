<?php
include 'include/config.php';
include 'include/head.php';

$rating_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$stmt = $conn->prepare("SELECT * FROM feedback_rating_parameters WHERE id = ?");
$stmt->bind_param('i', $rating_id);
$stmt->execute();
$rating = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$rating) {
    header("Location: view_feedback_rating_parameter.php?error=Rating parameter not found");
    exit();
}

$stations = $conn->query("SELECT station_id, station_name FROM pmc_station ORDER BY station_name");
?>
<div class="flex h-screen">
    <?php include 'include/sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-hidden">
        <?php include 'include/navbar.php'; ?>

        <div class="flex-1 overflow-auto scrollbar-hide">
            <div class="p-8">
                <div class="mb-8">
                    <h1 class="text-3xl font-bold text-gray-900">Edit Rating Parameter</h1>
                    <p class="text-gray-600 mt-2">Update station-wise rating configuration</p>
                </div>

                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                    <form method="POST" action="update_feedback_rating_parameter.php" class="space-y-6">
                        <input type="hidden" name="id" value="<?php echo $rating['id']; ?>">

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Station <span class="text-red-500">*</span></label>
                            <select name="station_id" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                <option value="">Select Station</option>
                                <?php while ($station = $stations->fetch_assoc()): ?>
                                    <option value="<?php echo $station['station_id']; ?>" <?php echo (int)$rating['station_id'] === (int)$station['station_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($station['station_name']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Rating Name <span class="text-red-500">*</span></label>
                            <input type="text" name="rating_name" required value="<?php echo htmlspecialchars($rating['rating_name']); ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Value <span class="text-red-500">*</span></label>
                            <input type="number" name="value" required min="0" value="<?php echo htmlspecialchars($rating['value']); ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                        </div>

                        <div class="flex gap-4 pt-6">
                            <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">Update Rating Parameter</button>
                            <a href="view_feedback_rating_parameter.php" class="px-6 py-2 bg-gray-300 text-gray-800 rounded-lg hover:bg-gray-400 font-medium">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
