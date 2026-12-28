<?php
session_start();
if (empty($_SESSION['admin_logged_in']) || strtolower($_SESSION['admin_user_type'] ?? '') !== 'admin') {
    header("Location: login.php");
    exit();
}

include 'include/config.php';
include 'include/head.php';

$station_id = isset($_GET['station_id']) ? (int)$_GET['station_id'] : 0;
if ($station_id <= 0) {
    header('Location: view_station.php?error=Invalid station ID');
    exit();
}

// Fetch station details
$stationStmt = $conn->prepare('SELECT station_id, station_name FROM pmc_station WHERE station_id = ? LIMIT 1');
$stationStmt->bind_param('i', $station_id);
$stationStmt->execute();
$station = $stationStmt->get_result()->fetch_assoc();
$stationStmt->close();

if (!$station) {
    header('Location: view_station.php?error=Station not found');
    exit();
}

// Load existing billing conditions
$conditions = [];
$conditionStmt = $conn->prepare('SELECT id, min_score, max_score, deduction_percentage, description, is_active FROM pmc_billing_score_conditions WHERE station_id = ? ORDER BY min_score DESC');
$conditionStmt->bind_param('i', $station_id);
$conditionStmt->execute();
$res = $conditionStmt->get_result();
while ($res && ($row = $res->fetch_assoc())) {
    $conditions[] = $row;
}
$conditionStmt->close();

$message = '';
$error = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_conditions'])) {
    $conditionIds = isset($_POST['condition_id']) && is_array($_POST['condition_id']) ? $_POST['condition_id'] : [];
    $minScores = isset($_POST['min_score']) && is_array($_POST['min_score']) ? $_POST['min_score'] : [];
    $maxScores = isset($_POST['max_score']) && is_array($_POST['max_score']) ? $_POST['max_score'] : [];
    $deductions = isset($_POST['deduction_percentage']) && is_array($_POST['deduction_percentage']) ? $_POST['deduction_percentage'] : [];
    $descriptions = isset($_POST['description']) && is_array($_POST['description']) ? $_POST['description'] : [];
    $activeFlags = isset($_POST['is_active']) && is_array($_POST['is_active']) ? $_POST['is_active'] : [];

    $conn->begin_transaction();
    try {
        // Delete existing conditions and re-insert
        $deleteStmt = $conn->prepare('DELETE FROM pmc_billing_score_conditions WHERE station_id = ?');
        $deleteStmt->bind_param('i', $station_id);
        $deleteStmt->execute();
        $deleteStmt->close();

        // Insert new conditions
        $insertStmt = $conn->prepare('INSERT INTO pmc_billing_score_conditions (station_id, min_score, max_score, deduction_percentage, description, is_active) VALUES (?, ?, ?, ?, ?, ?)');

        foreach ($minScores as $key => $minScore) {
            $minVal = (float)trim((string)$minScore);
            $maxVal = (float)trim((string)($maxScores[$key] ?? 100));
            $deductVal = (float)trim((string)($deductions[$key] ?? 0));
            $descVal = trim((string)($descriptions[$key] ?? ''));
            $activeVal = isset($activeFlags[$key]) && $activeFlags[$key] === (string)$key ? 1 : 0;

            // Validate
            if ($minVal < 0 || $maxVal > 100 || $minVal > $maxVal || $deductVal < 0 || $deductVal > 100) {
                throw new Exception("Invalid score range or deduction percentage");
            }

            $insertStmt->bind_param('idddsi', $station_id, $minVal, $maxVal, $deductVal, $descVal, $activeVal);
            if (!$insertStmt->execute()) {
                throw new Exception($insertStmt->error);
            }
        }
        $insertStmt->close();

        $conn->commit();
        $message = "Billing conditions saved successfully!";
        
        // Reload conditions
        $conditionStmt = $conn->prepare('SELECT id, min_score, max_score, deduction_percentage, description, is_active FROM pmc_billing_score_conditions WHERE station_id = ? ORDER BY min_score DESC');
        $conditionStmt->bind_param('i', $station_id);
        $conditionStmt->execute();
        $res = $conditionStmt->get_result();
        $conditions = [];
        while ($res && ($row = $res->fetch_assoc())) {
            $conditions[] = $row;
        }
        $conditionStmt->close();
    } catch (Exception $e) {
        $conn->rollback();
        $error = "Error saving conditions: " . $e->getMessage();
    }
}
?>

<div class="flex h-screen">
    <?php include 'include/sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-hidden">
        <?php include 'include/navbar.php'; ?>

        <div class="flex-1 overflow-auto scrollbar-hide">
            <div class="p-8">
                <!-- Header -->
                <div class="mb-6">
                    <a href="view_station.php" class="text-blue-600 hover:text-blue-800 text-sm mb-4 inline-block">&larr; Back to Stations</a>
                    <h1 class="text-3xl font-bold text-gray-900">Billing Score Conditions</h1>
                    <p class="text-gray-600 mt-2">Station: <strong><?php echo htmlspecialchars($station['station_name']); ?></strong></p>
                </div>

                <!-- Messages -->
                <?php if ($message): ?>
                    <div class="mb-6 p-4 bg-green-100 border border-green-400 text-green-700 rounded">
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="mb-6 p-4 bg-red-100 border border-red-400 text-red-700 rounded">
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>

                <!-- Main Content Card -->
                <div class="bg-white rounded-lg shadow-md">
                    <div class="p-6 border-b border-gray-200">
                        <h2 class="text-xl font-semibold text-gray-900">Set Score-Based Deduction Rules</h2>
                        <p class="text-gray-600 text-sm mt-2">Define how much billing amount will be deducted based on performance score</p>
                    </div>

                    <form method="POST" class="p-6">
                        <input type="hidden" name="save_conditions" value="1">

                        <!-- Instructions -->
                        <div class="mb-6 p-4 bg-blue-50 border-l-4 border-blue-500">
                            <p class="text-sm text-blue-800">
                                <strong>Example:</strong><br>
                                • Score 85-100: 0% deduction (Full payment)<br>
                                • Score 70-85: 5% deduction<br>
                                • Score below 70: 10% deduction
                            </p>
                        </div>

                        <!-- Conditions Table -->
                        <div class="overflow-x-auto">
                            <table class="w-full border-collapse">
                                <thead>
                                    <tr class="bg-gray-100 border-b border-gray-300">
                                        <th class="px-4 py-3 text-left text-sm font-semibold text-gray-700">Min Score</th>
                                        <th class="px-4 py-3 text-left text-sm font-semibold text-gray-700">Max Score</th>
                                        <th class="px-4 py-3 text-left text-sm font-semibold text-gray-700">Deduction %</th>
                                        <th class="px-4 py-3 text-left text-sm font-semibold text-gray-700">Description</th>
                                        <th class="px-4 py-3 text-center text-sm font-semibold text-gray-700">Active</th>
                                    </tr>
                                </thead>
                                <tbody id="conditions-container">
                                    <?php if (!empty($conditions)): ?>
                                        <?php foreach ($conditions as $index => $condition): ?>
                                            <tr class="border-b border-gray-200 hover:bg-gray-50 condition-row">
                                                <td class="px-4 py-3">
                                                    <input type="hidden" name="condition_id[]" value="<?php echo $condition['id']; ?>">
                                                    <input type="number" name="min_score[]" value="<?php echo htmlspecialchars($condition['min_score']); ?>" step="0.01" min="0" max="100" class="w-full px-3 py-2 border border-gray-300 rounded focus:outline-none focus:ring-2 focus:ring-blue-500" required>
                                                </td>
                                                <td class="px-4 py-3">
                                                    <input type="number" name="max_score[]" value="<?php echo htmlspecialchars($condition['max_score']); ?>" step="0.01" min="0" max="100" class="w-full px-3 py-2 border border-gray-300 rounded focus:outline-none focus:ring-2 focus:ring-blue-500" required>
                                                </td>
                                                <td class="px-4 py-3">
                                                    <input type="number" name="deduction_percentage[]" value="<?php echo htmlspecialchars($condition['deduction_percentage']); ?>" step="0.01" min="0" max="100" class="w-full px-3 py-2 border border-gray-300 rounded focus:outline-none focus:ring-2 focus:ring-blue-500" required> %
                                                </td>
                                                <td class="px-4 py-3">
                                                    <input type="text" name="description[]" value="<?php echo htmlspecialchars($condition['description']); ?>" placeholder="e.g., Excellent Performance" class="w-full px-3 py-2 border border-gray-300 rounded focus:outline-none focus:ring-2 focus:ring-blue-500">
                                                </td>
                                                <td class="px-4 py-3 text-center">
                                                    <input type="checkbox" name="is_active[]" value="<?php echo $index; ?>" <?php echo $condition['is_active'] == 1 ? 'checked' : ''; ?> class="w-5 h-5 text-blue-600 rounded">
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr class="border-b border-gray-200 condition-row">
                                            <td class="px-4 py-3">
                                                <input type="number" name="min_score[]" placeholder="e.g., 85" step="0.01" min="0" max="100" class="w-full px-3 py-2 border border-gray-300 rounded focus:outline-none focus:ring-2 focus:ring-blue-500" required>
                                            </td>
                                            <td class="px-4 py-3">
                                                <input type="number" name="max_score[]" placeholder="e.g., 100" step="0.01" min="0" max="100" class="w-full px-3 py-2 border border-gray-300 rounded focus:outline-none focus:ring-2 focus:ring-blue-500" value="100" required>
                                            </td>
                                            <td class="px-4 py-3">
                                                <input type="number" name="deduction_percentage[]" placeholder="e.g., 0" step="0.01" min="0" max="100" class="w-full px-3 py-2 border border-gray-300 rounded focus:outline-none focus:ring-2 focus:ring-blue-500" value="0" required> %
                                            </td>
                                            <td class="px-4 py-3">
                                                <input type="text" name="description[]" placeholder="e.g., Excellent Performance" class="w-full px-3 py-2 border border-gray-300 rounded focus:outline-none focus:ring-2 focus:ring-blue-500">
                                            </td>
                                            <td class="px-4 py-3 text-center">
                                                <input type="checkbox" name="is_active[]" value="0" checked class="w-5 h-5 text-blue-600 rounded">
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Add Row Button -->
                        <div class="mt-4">
                            <button type="button" onclick="addConditionRow()" class="px-4 py-2 bg-blue-500 text-white rounded hover:bg-blue-600 transition text-sm font-medium">
                                + Add New Condition
                            </button>
                        </div>

                        <!-- Submit Buttons -->
                        <div class="mt-8 flex gap-4">
                            <button type="submit" class="px-6 py-3 bg-green-600 text-white rounded-lg hover:bg-green-700 transition font-medium">
                                Save Conditions
                            </button>
                            <a href="view_station.php" class="px-6 py-3 bg-gray-400 text-white rounded-lg hover:bg-gray-500 transition font-medium">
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
function addConditionRow() {
    const container = document.getElementById('conditions-container');
    const rowCount = container.querySelectorAll('.condition-row').length;
    
    const newRow = document.createElement('tr');
    newRow.className = 'border-b border-gray-200 hover:bg-gray-50 condition-row';
    newRow.innerHTML = `
        <td class="px-4 py-3">
            <input type="number" name="min_score[]" placeholder="e.g., 70" step="0.01" min="0" max="100" class="w-full px-3 py-2 border border-gray-300 rounded focus:outline-none focus:ring-2 focus:ring-blue-500" required>
        </td>
        <td class="px-4 py-3">
            <input type="number" name="max_score[]" placeholder="e.g., 84.99" step="0.01" min="0" max="100" class="w-full px-3 py-2 border border-gray-300 rounded focus:outline-none focus:ring-2 focus:ring-blue-500" required>
        </td>
        <td class="px-4 py-3">
            <input type="number" name="deduction_percentage[]" placeholder="e.g., 5" step="0.01" min="0" max="100" class="w-full px-3 py-2 border border-gray-300 rounded focus:outline-none focus:ring-2 focus:ring-blue-500" value="0" required> %
        </td>
        <td class="px-4 py-3">
            <input type="text" name="description[]" placeholder="e.g., Good Performance" class="w-full px-3 py-2 border border-gray-300 rounded focus:outline-none focus:ring-2 focus:ring-blue-500">
        </td>
        <td class="px-4 py-3 text-center">
            <input type="checkbox" name="is_active[]" value="${rowCount}" class="w-5 h-5 text-blue-600 rounded">
        </td>
    `;
    container.appendChild(newRow);
}
</script>

<?php include 'include/footer.php'; ?>
