<?php 
include 'include/config.php';
include 'include/head.php';

$user_id = (int)$_GET['id'] ?? 0;

// Fetch user data
$user = $conn->query("SELECT * FROM pmc_user WHERE id = $user_id")->fetch_assoc();

if (!$user) {
    header("Location: view_user.php?error=User not found");
    exit();
}

// Fetch zones for dropdown
$zones = $conn->query("SELECT zone_id, zone_name FROM pmc_zone WHERE status='Active' ORDER BY zone_name");

// Fetch divisions for this zone if zone is selected
$divisions = [];
if ($user['zone_id']) {
    $divisions_result = $conn->query("SELECT division_id, division_name FROM pmc_division WHERE zone_id = {$user['zone_id']} AND status='Active' ORDER BY division_name");
    while ($div = $divisions_result->fetch_assoc()) {
        $divisions[] = $div;
    }
}

// Fetch stations for this division if division is selected
$stations = [];
if ($user['division_id']) {
    $stations_result = $conn->query("SELECT station_id, station_name FROM pmc_station WHERE division_id = {$user['division_id']} AND status='Active' ORDER BY station_name");
    while ($st = $stations_result->fetch_assoc()) {
        $stations[] = $st;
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
                    <!-- Header -->
                    <div class="mb-8">
                        <h1 class="text-3xl font-bold text-gray-900">Edit User</h1>
                        <p class="text-gray-600 mt-2">Update user information</p>
                    </div>

                    <!-- Form Card -->
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                        <form method="POST" action="update_user.php" class="space-y-6">
                            <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">

                            <!-- Row 1: Name and Login Username -->
                            <div class="grid grid-cols-2 gap-6">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Name <span class="text-red-500">*</span></label>
                                    <input type="text" name="name" value="<?php echo htmlspecialchars($user['name']); ?>" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Login Username <span class="text-red-500">*</span></label>
                                    <input type="text" name="login_username" value="<?php echo htmlspecialchars($user['login_username']); ?>" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                </div>
                            </div>

                            <!-- Row 2: Password and Email -->
                            <div class="grid grid-cols-2 gap-6">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Password (Leave blank to keep current)</label>
                                    <input type="password" name="password" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Email Address <span class="text-red-500">*</span></label>
                                    <input type="email" name="email" value="<?php echo htmlspecialchars($user['email']); ?>" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                </div>
                            </div>

                            <!-- Row 3: Phone Number and Designation -->
                            <div class="grid grid-cols-2 gap-6">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Phone Number <span class="text-red-500">*</span></label>
                                    <input type="text" name="phone_number" value="<?php echo htmlspecialchars($user['phone_number']); ?>" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Designation <span class="text-red-500">*</span></label>
                                    <input type="text" name="designation" value="<?php echo htmlspecialchars($user['designation']); ?>" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                </div>
                            </div>

                            <!-- Row 4: User Type and Zone -->
                            <div class="grid grid-cols-2 gap-6">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">User Type <span class="text-red-500">*</span></label>
                                    <select name="user_type" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                        <option value="Owner" <?php echo $user['user_type'] === 'Owner' ? 'selected' : ''; ?>>Owner</option>
                                        <option value="Auditor" <?php echo $user['user_type'] === 'Auditor' ? 'selected' : ''; ?>>Auditor</option>
                                        <option value="Viewer" <?php echo $user['user_type'] === 'Viewer' ? 'selected' : ''; ?>>Viewer</option>
                                        <option value="Division" <?php echo $user['user_type'] === 'Division' ? 'selected' : ''; ?>>Division</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Zone</label>
                                    <select name="zone_id" id="zoneSelect" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                        <option value="">Select Zone</option>
                                        <?php 
                                        $zones = $conn->query("SELECT zone_id, zone_name FROM pmc_zone WHERE status='Active' ORDER BY zone_name");
                                        while($zone = $zones->fetch_assoc()): 
                                        ?>
                                            <option value="<?php echo $zone['zone_id']; ?>" <?php echo $user['zone_id'] == $zone['zone_id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($zone['zone_name']); ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                            </div>

                            <!-- Row 5: Division and Station -->
                            <div class="grid grid-cols-2 gap-6">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Division</label>
                                    <select name="division_id" id="divisionSelect" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                        <option value="">Select Division</option>
                                        <?php foreach($divisions as $div): ?>
                                            <option value="<?php echo $div['division_id']; ?>" <?php echo $user['division_id'] == $div['division_id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($div['division_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Station</label>
                                    <select name="station_id" id="stationSelect" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                        <option value="">Select Station</option>
                                        <?php foreach($stations as $st): ?>
                                            <option value="<?php echo $st['station_id']; ?>" <?php echo $user['station_id'] == $st['station_id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($st['station_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <!-- Row 6: (Valid From/Valid To removed) -->

                            <!-- Row 7: Status -->
                            <div class="grid grid-cols-1 gap-6">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                                    <select name="status" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                        <option value="Active" <?php echo $user['status'] === 'Active' ? 'selected' : ''; ?>>Active</option>
                                        <option value="Inactive" <?php echo $user['status'] === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Buttons -->
                            <div class="flex gap-4 pt-6">
                                <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">
                                    Update User
                                </button>
                                <a href="view_user.php" class="px-6 py-2 bg-gray-300 text-gray-800 rounded-lg hover:bg-gray-400 font-medium">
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
        // Cascading dropdown for Zone -> Division
        document.getElementById('zoneSelect').addEventListener('change', function() {
            let zoneId = this.value;
            let divisionSelect = document.getElementById('divisionSelect');
            let stationSelect = document.getElementById('stationSelect');
            
            divisionSelect.innerHTML = '<option value="">Select Division</option>';
            stationSelect.innerHTML = '<option value="">Select Station</option>';
            
            if (zoneId) {
                fetch('api_get_divisions.php?zone_id=' + zoneId)
                    .then(response => response.json())
                    .then(data => {
                        data.forEach(division => {
                            divisionSelect.innerHTML += `<option value="${division.id}">${division.name}</option>`;
                        });
                    })
                    .catch(error => console.error('Error fetching divisions:', error));
            }
        });

        // Cascading dropdown for Division -> Station
        document.getElementById('divisionSelect').addEventListener('change', function() {
            let divisionId = this.value;
            let stationSelect = document.getElementById('stationSelect');
            
            stationSelect.innerHTML = '<option value="">Select Station</option>';
            
            if (divisionId) {
                fetch('api_get_stations.php?division_id=' + divisionId)
                    .then(response => response.json())
                    .then(data => {
                        data.forEach(station => {
                            stationSelect.innerHTML += `<option value="${station.id}">${station.name}</option>`;
                        });
                    })
                    .catch(error => console.error('Error fetching stations:', error));
            }
        });
    </script>
</body>

</html>
