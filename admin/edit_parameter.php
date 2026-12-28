<?php 
include 'include/config.php';
include 'include/head.php';

$parameter_id = (int)$_GET['id'] ?? 0;

// Fetch parameter data
$parameter = $conn->query("SELECT * FROM pmc_parameter_type WHERE id = $parameter_id")->fetch_assoc();

if (!$parameter) {
    header("Location: view_parameter.php?error=Parameter not found");
    exit();
}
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
                        <h1 class="text-3xl font-bold text-gray-900">Edit Parameter</h1>
                        <p class="text-gray-600 mt-2">Update parameter information</p>
                    </div>

                    <!-- Form Card -->
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                        <form method="POST" action="update_parameter.php" class="space-y-6">
                            <input type="hidden" name="parameter_id" value="<?php echo $parameter['id']; ?>">

                            <!-- Parameter Name -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Parameter Name <span class="text-red-500">*</span></label>
                                <input type="text" name="parameter_name" value="<?php echo htmlspecialchars($parameter['parameter_name']); ?>" required placeholder="Enter parameter name" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                            </div>

                            <!-- Buttons -->
                            <div class="flex gap-4 pt-6">
                                <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">
                                    Update Parameter
                                </button>
                                <a href="view_parameter.php" class="px-6 py-2 bg-gray-300 text-gray-800 rounded-lg hover:bg-gray-400 font-medium">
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
