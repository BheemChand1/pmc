<?php 
include 'include/config.php';
include 'include/head.php';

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
                        <h1 class="text-3xl font-bold text-gray-900">Create Feedback Questions</h1>
                        <p class="text-gray-600 mt-2">Add multiple feedback survey questions for a specific station</p>
                    </div>

                    <!-- Form Card -->
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                        <form method="POST" action="save_feedback_question.php" class="space-y-6">
                            <!-- Station (Required) -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Station <span class="text-red-500">*</span></label>
                                <select name="station_id" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                    <option value="">Select Station</option>
                                    <?php while ($station = $stations->fetch_assoc()): ?>
                                        <option value="<?php echo $station['station_id']; ?>"><?php echo htmlspecialchars($station['station_name']); ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>

                            <!-- Status -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Status <span class="text-red-500">*</span></label>
                                <select name="status" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                    <option value="">Select Status</option>
                                    <option value="Active">Active</option>
                                    <option value="Inactive">Inactive</option>
                                </select>
                            </div>

                            <!-- Questions Container -->
                            <div>
                                <div class="flex items-center justify-between mb-4">
                                    <label class="block text-sm font-medium text-gray-700">Questions <span class="text-red-500">*</span></label>
                                    <button type="button" onclick="addQuestionField()" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 font-medium text-sm">
                                        + Add Question
                                    </button>
                                </div>
                                
                                <div id="questionsContainer">
                                    <!-- First question field -->
                                    <div class="question-field mb-4 pb-4 border-b border-gray-300">
                                        <div class="flex items-start gap-3">
                                            <textarea name="question_text[]" required placeholder="Enter survey question" rows="3" class="flex-1 px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"></textarea>
                                            <button type="button" onclick="removeQuestionField(this)" class="px-3 py-2 bg-red-100 text-red-800 rounded hover:bg-red-200 font-medium mt-2">
                                                Remove
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <p class="text-gray-500 text-sm mt-2">Add multiple questions at once. Each question will be created for the selected station.</p>
                            </div>

                            <!-- Buttons -->
                            <div class="flex gap-4 pt-6">
                                <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">
                                    Create Questions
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

    <script>
        function addQuestionField() {
            const container = document.getElementById('questionsContainer');
            const newField = document.createElement('div');
            newField.className = 'question-field mb-4 pb-4 border-b border-gray-300';
            newField.innerHTML = `
                <div class="flex items-start gap-3">
                    <textarea name="question_text[]" required placeholder="Enter survey question" rows="3" class="flex-1 px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"></textarea>
                    <button type="button" onclick="removeQuestionField(this)" class="px-3 py-2 bg-red-100 text-red-800 rounded hover:bg-red-200 font-medium mt-2">
                        Remove
                    </button>
                </div>
            `;
            container.appendChild(newField);
        }

        function removeQuestionField(button) {
            const field = button.closest('.question-field');
            const container = document.getElementById('questionsContainer');
            
            // Prevent removing if only one field left
            if (container.querySelectorAll('.question-field').length > 1) {
                field.remove();
            } else {
                alert('You must have at least one question');
            }
        }
    </script>
</body>

</html>
