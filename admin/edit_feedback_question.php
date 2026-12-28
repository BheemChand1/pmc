<?php 
include 'include/config.php';
include 'include/head.php';

$question_id = (int)$_GET['id'] ?? 0;

// Fetch question data
$question = $conn->query("SELECT * FROM feedback_questions WHERE id = $question_id")->fetch_assoc();

if (!$question) {
    header("Location: view_feedback_question.php?error=Question not found");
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
                        <h1 class="text-3xl font-bold text-gray-900">Edit Feedback Question</h1>
                        <p class="text-gray-600 mt-2">Update survey question information</p>
                    </div>

                    <!-- Form Card -->
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                        <form method="POST" action="update_feedback_question.php" class="space-y-6">
                            <input type="hidden" name="question_id" value="<?php echo $question['id']; ?>">

                            <!-- Question Text -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Question <span class="text-red-500">*</span></label>
                                <textarea name="question_text" required placeholder="Enter the survey question" rows="4" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"><?php echo htmlspecialchars($question['question_text']); ?></textarea>
                            </div>

                            <!-- Station (Required) -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Station <span class="text-red-500">*</span></label>
                                <select name="station_id" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                    <option value="">Select Station</option>
                                    <?php while ($station = $stations->fetch_assoc()): ?>
                                        <option value="<?php echo $station['station_id']; ?>" <?php echo $question['station_id'] == $station['station_id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($station['station_name']); ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>

                            <!-- Status -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Status <span class="text-red-500">*</span></label>
                                <select name="status" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                    <option value="">Select Status</option>
                                    <option value="Active" <?php echo $question['status'] === 'Active' ? 'selected' : ''; ?>>Active</option>
                                    <option value="Inactive" <?php echo $question['status'] === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                                </select>
                            </div>

                            <!-- Buttons -->
                            <div class="flex gap-4 pt-6">
                                <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">
                                    Update Question
                                </button>
                                <a href="view_feedback_question.php" class="px-6 py-2 bg-gray-300 text-gray-800 rounded-lg hover:bg-gray-400 font-medium">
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
