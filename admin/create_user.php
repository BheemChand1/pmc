<?php 
include 'include/config.php';
include 'include/head.php';

// Fetch zones for dropdown
$zones = $conn->query("SELECT zone_id, zone_name FROM pmc_zone WHERE status='Active' ORDER BY zone_name");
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
                        <h1 class="text-3xl font-bold text-gray-900">Create User</h1>
                        <p class="text-gray-600 mt-2">Add a new user to the system</p>
                    </div>

                    <!-- Form Card -->
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                        <form method="POST" action="save_user.php" class="space-y-6">
                            <!-- Row 1: Name and Login Username -->
                            <div class="grid grid-cols-2 gap-6">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Name <span class="text-red-500">*</span></label>
                                    <input type="text" name="name" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Login Username <span class="text-red-500">*</span></label>
                                    <input type="text" name="login_username" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                </div>
                            </div>

                            <!-- Row 2: Password and Email -->
                            <div class="grid grid-cols-2 gap-6">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Password <span class="text-red-500">*</span></label>
                                    <input type="password" name="password" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Email Address <span class="text-red-500">*</span></label>
                                    <input type="email" name="email" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                </div>
                            </div>

                            <!-- Row 3: Phone Number and Designation -->
                            <div class="grid grid-cols-2 gap-6">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Phone Number <span class="text-red-500">*</span></label>
                                    <input type="text" name="phone_number" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Designation <span class="text-red-500">*</span></label>
                                    <input type="text" name="designation" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                </div>
                            </div>

                            <!-- Row 4: User Type and Zone -->
                            <div class="grid grid-cols-2 gap-6">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">User Type <span class="text-red-500">*</span></label>
                                    <select name="user_type" id="userType" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                        <option value="">Select User Type</option>
                                        <option value="Owner">Owner</option>
                                        <option value="Auditor">Auditor</option>
                                        <option value="Viewer">Viewer</option>
                                        <option value="Division">Division</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Zone</label>
                                    <select name="zone_id" id="zoneSelect" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                        <option value="">Select Zone</option>
                                        <?php while($zone = $zones->fetch_assoc()): ?>
                                            <option value="<?php echo $zone['zone_id']; ?>"><?php echo htmlspecialchars($zone['zone_name']); ?></option>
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
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Station <span class="text-red-500">*</span></label>
                                    <select name="station_id" id="stationSelect" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                        <option value="">Select Station</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Row 6: (removed Valid From / Valid To) -->

                            <!-- Row 7: Status -->
                            <div class="grid grid-cols-1 gap-6">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                                    <select name="status" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                        <option value="Active">Active</option>
                                        <option value="Inactive">Inactive</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Buttons -->
                            <div class="flex gap-4 pt-6">
                                <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">
                                    Create User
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
