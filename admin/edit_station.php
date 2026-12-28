<?php 
include 'include/config.php';
include 'include/head.php';

$success_msg = '';
$error_msg = '';
$station = null;

// Get station ID from URL
$station_id = isset($_GET['id']) ? intval($_GET['id']) : null;

if (!$station_id) {
    header("Location: view_station.php");
    exit;
}

// Fetch station data
$station_result = $conn->query("SELECT * FROM pmc_station WHERE station_id='$station_id'");
if ($station_result->num_rows === 0) {
    header("Location: view_station.php");
    exit;
}
$station = $station_result->fetch_assoc();

// Fetch zones from database
$zones = $conn->query("SELECT zone_id, zone_name FROM pmc_zone WHERE status='Active' ORDER BY zone_name");

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $zone_id = trim($_POST['zone_id']);
    $division_id = trim($_POST['division_id']);
    $station_name = trim($_POST['station_name']);
    $short_name = trim($_POST['short_name']);
    $status = trim($_POST['status']);

    if (empty($zone_id) || empty($division_id) || empty($station_name) || empty($short_name) || empty($status)) {
        $error_msg = "All fields are required!";
    } else {
        $sql = "UPDATE pmc_station SET zone_id='$zone_id', division_id='$division_id', station_name='$station_name', short_name='$short_name', status='$status' WHERE station_id='$station_id'";
        
        if ($conn->query($sql) === TRUE) {
            $success_msg = "Station updated successfully!";
            // Refresh station data
            $station_result = $conn->query("SELECT * FROM pmc_station WHERE station_id='$station_id'");
            $station = $station_result->fetch_assoc();
        } else {
            $error_msg = "Error: " . $conn->error;
        }
    }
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
                    <!-- Breadcrumb -->
                    <div class="flex items-center gap-2 text-gray-600 text-sm mb-8">
                        <a href="index.php" class="flex items-center gap-2 hover:text-gray-900">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-3m0 0l7-4 7 4M5 9v7a1 1 0 001 1h12a1 1 0 001-1V9m-9 4l4 2.5"></path>
                            </svg>
                            Dashboard
                        </a>
                        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                        </svg>
                        <a href="view_station.php" class="hover:text-gray-900">Stations</a>
                        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                        </svg>
                        <span class="text-gray-900 font-medium">Edit Station</span>
                    </div>

                    <!-- Main Form Section -->
                    <div class="bg-white rounded-lg p-8 shadow-sm border border-gray-200 mb-8">
                        <h2 class="text-2xl font-bold text-gray-900 mb-2">Edit Station</h2>
                        <p class="text-gray-600 mb-8">Update station information</p>

                        <?php if ($success_msg): ?>
                            <div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-lg text-green-800">
                                ✓ <?php echo $success_msg; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($error_msg): ?>
                            <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg text-red-800">
                                ✗ <?php echo $error_msg; ?>
                            </div>
                        <?php endif; ?>

                        <form method="POST">
                            <!-- Select Zone -->
                            <div class="mb-8">
                                <label class="block text-gray-900 font-semibold mb-2">Zone <span class="text-red-600">*</span></label>
                                <select name="zone_id" class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-gray-50 text-gray-900 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent" id="zoneSelect" onchange="updateDivisions()" required>
                                    <option value="">Select a zone</option>
                                    <?php 
                                    $zones->data_seek(0);
                                    if ($zones->num_rows > 0) {
                                        while($row = $zones->fetch_assoc()) {
                                            $selected = ($row['zone_id'] == $station['zone_id']) ? 'selected' : '';
                                            echo '<option value="' . $row['zone_id'] . '" ' . $selected . '>' . $row['zone_name'] . '</option>';
                                        }
                                    }
                                    ?>
                                </select>
                                <p class="text-gray-600 text-sm mt-2">Select the zone for this station</p>
                            </div>

                            <!-- Select Division -->
                            <div class="mb-8">
                                <label class="block text-gray-900 font-semibold mb-2">Division <span class="text-red-600">*</span></label>
                                <select name="division_id" class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-gray-50 text-gray-900 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent" id="divisionSelect" required>
                                    <option value="">Select a division</option>
                                </select>
                                <p class="text-gray-600 text-sm mt-2">Select the division for this station</p>
                            </div>

                            <!-- Station Name -->
                            <div class="mb-8">
                                <label class="block text-gray-900 font-semibold mb-2">Station Name <span class="text-red-600">*</span></label>
                                <input 
                                    type="text" 
                                    name="station_name"
                                    placeholder="Enter station name" 
                                    value="<?php echo htmlspecialchars($station['station_name']); ?>"
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-gray-50 text-gray-900 placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                    required
                                />
                                <p class="text-gray-600 text-sm mt-2">Enter station name</p>
                            </div>

                            <!-- Station Short Name -->
                            <div class="mb-8">
                                <label class="block text-gray-900 font-semibold mb-2">Short Name <span class="text-red-600">*</span></label>
                                <input 
                                    type="text" 
                                    name="short_name"
                                    placeholder="Enter short name (e.g., STN-001)" 
                                    value="<?php echo htmlspecialchars($station['short_name']); ?>"
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-gray-50 text-gray-900 placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                    required
                                />
                                <p class="text-gray-600 text-sm mt-2">Enter short code or abbreviation for the station</p>
                            </div>

                            <!-- Status -->
                            <div class="mb-8">
                                <label class="block text-gray-900 font-semibold mb-2">Status <span class="text-red-600">*</span></label>
                                <select name="status" class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-gray-50 text-gray-900 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent" required>
                                    <option value="">Select status</option>
                                    <option value="Active" <?php echo ($station['status'] === 'Active') ? 'selected' : ''; ?>>Active</option>
                                    <option value="Inactive" <?php echo ($station['status'] === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                                </select>
                                <p class="text-gray-600 text-sm mt-2">Set the status for this station</p>
                            </div>

                            <!-- Buttons -->
                            <div class="flex items-center gap-4">
                                <a 
                                    href="view_station.php"
                                    class="px-6 py-3 border border-blue-600 text-blue-600 font-medium rounded-lg hover:bg-blue-50 transition-colors cursor-pointer"
                                >
                                    Cancel
                                </a>
                                <button 
                                    type="submit"
                                    class="px-6 py-3 bg-blue-600 text-white font-medium rounded-lg hover:bg-blue-700 transition-colors flex items-center gap-2"
                                >
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                    </svg>
                                    Update Station
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        function updateDivisions() {
            const zoneSelect = document.getElementById('zoneSelect');
            const divisionSelect = document.getElementById('divisionSelect');
            const zone = zoneSelect.value;
            const currentDivisionId = <?php echo $station['division_id']; ?>;

            // Clear existing options
            divisionSelect.innerHTML = '<option value="">Select a division</option>';

            // Fetch divisions from database via AJAX
            if (zone) {
                fetch('api_get_divisions.php?zone_id=' + zone)
                    .then(response => response.json())
                    .then(data => {
                        data.forEach(division => {
                            const option = document.createElement('option');
                            option.value = division.id;
                            option.textContent = division.name;
                            if (division.id == currentDivisionId) {
                                option.selected = true;
                            }
                            divisionSelect.appendChild(option);
                        });
                    })
                    .catch(error => console.error('Error:', error));
            }
        }
        
        // Load divisions on page load
        window.addEventListener('load', function() {
            updateDivisions();
        });
    </script>
</body>
</html>
