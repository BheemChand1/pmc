<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
include 'include/config.php';
$stations = $conn->query("SELECT station_id, station_name FROM pmc_station ORDER BY station_name");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $station_id = (int)($_POST['station_id'] ?? 0);
    $rating_names = $_POST['rating_name'] ?? [];
    $values = $_POST['value'] ?? [];

    if ($station_id <= 0 || empty($rating_names)) {
        $error = 'Station and at least one rating parameter are required.';
    } else {
        $stmt = $conn->prepare("INSERT INTO feedback_rating_parameters (rating_name, value, station_id) VALUES (?, ?, ?)");
        if (!$stmt) {
            $error = $conn->error;
        } else {
            $inserted = 0;
            for ($i = 0; $i < count($rating_names); $i++) {
                $rating_name = trim($rating_names[$i] ?? '');
                $value = (int)($values[$i] ?? 0);

                if ($rating_name === '' || $value === 0) {
                    continue;
                }

                $stmt->bind_param('sii', $rating_name, $value, $station_id);
                if ($stmt->execute()) {
                    $inserted++;
                }
            }
            $stmt->close();

            if ($inserted > 0) {
                header('Location: view_feedback_rating_parameter.php?success=' . urlencode($inserted . ' rating parameter(s) created successfully'));
                exit();
            }

            $error = 'No valid rating parameters were submitted.';
        }
    }
}
include 'include/head.php';


?>
<div class="flex h-screen">
    <?php include 'include/sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-hidden">
        <?php include 'include/navbar.php'; ?>

        <div class="flex-1 overflow-auto scrollbar-hide">
            <div class="p-8">
                <div class="mb-8">
                    <h1 class="text-3xl font-bold text-gray-900">Create Rating Parameters</h1>
                    <p class="text-gray-600 mt-2">Define station-wise rating values for feedback reports</p>
                </div>

                <?php if (!empty($error)): ?>
                    <div class="mb-6 p-4 bg-red-100 border border-red-400 text-red-700 rounded-lg"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>

                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                    <form method="POST" class="space-y-6">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Station <span class="text-red-500">*</span></label>
                            <select name="station_id" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                <option value="">Select Station</option>
                                <?php while ($station = $stations->fetch_assoc()): ?>
                                    <option value="<?php echo $station['station_id']; ?>"><?php echo htmlspecialchars($station['station_name']); ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>

                        <div>
                            <div class="flex items-center justify-between mb-4">
                                <label class="block text-sm font-medium text-gray-700">Rating Parameters <span class="text-red-500">*</span></label>
                                <button type="button" onclick="addRow()" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 font-medium text-sm">+ Add Parameter</button>
                            </div>

                            <div id="rows" class="space-y-4">
                                <div class="rating-row grid grid-cols-1 md:grid-cols-5 gap-4 items-end pb-4 border-b border-gray-200">
                                    <div class="md:col-span-3">
                                        <label class="block text-xs font-medium text-gray-500 mb-1">Rating Name</label>
                                        <input type="text" name="rating_name[]" placeholder="e.g. Very Good" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-500 mb-1">Value</label>
                                        <input type="number" name="value[]" placeholder="e.g. 3" min="0" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                    </div>
                                    <div>
                                        <button type="button" onclick="removeRow(this)" class="w-full px-4 py-2 bg-red-100 text-red-700 rounded-lg hover:bg-red-200 font-medium">Remove</button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="flex gap-4 pt-4">
                            <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">Save Rating Parameters</button>
                            <a href="view_feedback_rating_parameter.php" class="px-6 py-2 bg-gray-300 text-gray-800 rounded-lg hover:bg-gray-400 font-medium">View All</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function addRow() {
    const rows = document.getElementById('rows');
    const row = document.createElement('div');
    row.className = 'rating-row grid grid-cols-1 md:grid-cols-5 gap-4 items-end pb-4 border-b border-gray-200';
    row.innerHTML = `
        <div class="md:col-span-3">
            <label class="block text-xs font-medium text-gray-500 mb-1">Rating Name</label>
            <input type="text" name="rating_name[]" placeholder="e.g. Satisfactory" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-500 mb-1">Value</label>
            <input type="number" name="value[]" placeholder="e.g. 2" min="0" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
        </div>
        <div>
            <button type="button" onclick="removeRow(this)" class="w-full px-4 py-2 bg-red-100 text-red-700 rounded-lg hover:bg-red-200 font-medium">Remove</button>
        </div>
    `;
    rows.appendChild(row);
}

function removeRow(button) {
    const rows = document.querySelectorAll('.rating-row');
    if (rows.length > 1) {
        button.closest('.rating-row').remove();
    } else {
        alert('You must keep at least one rating parameter row.');
    }
}
</script>

</body>
</html>
