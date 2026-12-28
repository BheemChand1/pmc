<?php
include 'include/config.php';
include 'include/head.php';

$success_msg = '';
$error_msg = '';
$stations = [];

$stationsResult = $conn->query("SELECT s.station_id, s.station_name, s.short_name, z.zone_name, d.division_name FROM pmc_station s JOIN pmc_zone z ON s.zone_id = z.zone_id JOIN pmc_division d ON s.division_id = d.division_id ORDER BY s.station_name ASC");
if ($stationsResult) {
	while ($row = $stationsResult->fetch_assoc()) {
		$stations[] = $row;
	}
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$stationId = isset($_POST['station_id']) ? (int)$_POST['station_id'] : 0;
	$subscriptionAmount = isset($_POST['subscription_amount']) ? trim((string)$_POST['subscription_amount']) : '';
	$subscriptionMonths = isset($_POST['subscription_months']) ? (int)$_POST['subscription_months'] : 0;
	$status = isset($_POST['status']) ? trim((string)$_POST['status']) : 'Active';

	if ($stationId <= 0) {
		$error_msg = 'Please select a valid station.';
	} elseif ($subscriptionAmount === '' || !is_numeric($subscriptionAmount) || (float)$subscriptionAmount < 0) {
		$error_msg = 'Please enter a valid subscription amount.';
	} elseif ($subscriptionMonths <= 0) {
		$error_msg = 'Subscription months must be at least 1.';
	} elseif ($status !== 'Active' && $status !== 'Inactive') {
		$error_msg = 'Please select a valid subscription status.';
	} else {
		$conn->begin_transaction();
		try {
			$insertStmt = $conn->prepare('INSERT INTO pmc_station_subscription (station_id, subscription_amount, subscription_months, status) VALUES (?, ?, ?, ?)');
			if (!$insertStmt) {
				throw new Exception('Unable to prepare subscription insert: ' . $conn->error);
			}

			$amountValue = number_format((float)$subscriptionAmount, 2, '.', '');
			$insertStmt->bind_param('idis', $stationId, $amountValue, $subscriptionMonths, $status);
			if (!$insertStmt->execute()) {
				throw new Exception('Failed to save subscription: ' . $insertStmt->error);
			}
			$insertStmt->close();

			$conn->commit();
			$success_msg = 'Subscription saved successfully.';
		} catch (Throwable $exception) {
			$conn->rollback();
			$error_msg = $exception->getMessage();
		}
	}
}

$selectedStationId = isset($_POST['station_id']) ? (int)$_POST['station_id'] : 0;
$selectedAmount = isset($_POST['subscription_amount']) ? htmlspecialchars((string)$_POST['subscription_amount']) : '';
$selectedMonths = isset($_POST['subscription_months']) ? htmlspecialchars((string)$_POST['subscription_months']) : '1';
$selectedStatus = isset($_POST['status']) ? (string)$_POST['status'] : 'Active';
?>
<div class="flex h-screen">
	<?php include 'include/sidebar.php'; ?>

	<div class="flex-1 flex flex-col overflow-hidden">
		<?php include 'include/navbar.php'; ?>

		<div class="flex-1 overflow-auto scrollbar-hide">
			<div class="p-8">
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
					<a href="view_subscriptions.php" class="hover:text-gray-900">Subscriptions</a>
					<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
						<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
					</svg>
					<span class="text-gray-900 font-medium">Add Subscription</span>
				</div>

				<div class="mb-8 flex items-center justify-between gap-4">
					<div>
						<h1 class="text-3xl font-bold text-gray-900">Add Subscription</h1>
						<p class="text-gray-600 mt-2">Save a station-wise subscription amount and duration.</p>
					</div>
					<a href="view_subscriptions.php" class="px-4 py-2 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition-colors">Back to Subscriptions</a>
				</div>

				<?php if ($success_msg): ?>
					<div class="mb-6 p-4 bg-green-100 border border-green-400 text-green-700 rounded-lg">
						✓ <?php echo htmlspecialchars($success_msg); ?>
					</div>
				<?php endif; ?>

				<?php if ($error_msg): ?>
					<div class="mb-6 p-4 bg-red-100 border border-red-400 text-red-700 rounded-lg">
						✗ <?php echo htmlspecialchars($error_msg); ?>
					</div>
				<?php endif; ?>

				<div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
					<form method="POST" class="space-y-6">
						<div class="grid grid-cols-2 gap-6">
							<div>
								<label class="block text-sm font-medium text-gray-700 mb-2">Station <span class="text-red-500">*</span></label>
								<select name="station_id" required class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent bg-white">
									<option value="">Select Station</option>
									<?php foreach ($stations as $station): ?>
										<option value="<?php echo (int)$station['station_id']; ?>" <?php echo $selectedStationId === (int)$station['station_id'] ? 'selected' : ''; ?>>
											<?php echo htmlspecialchars($station['station_name'] . ' (' . $station['short_name'] . ') - ' . $station['division_name'] . ' / ' . $station['zone_name']); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</div>
							<div>
								<label class="block text-sm font-medium text-gray-700 mb-2">Subscription Amount <span class="text-red-500">*</span></label>
								<input type="number" name="subscription_amount" min="0" step="0.01" value="<?php echo $selectedAmount; ?>" required class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent" placeholder="Enter amount">
							</div>
						</div>

						<div class="grid grid-cols-2 gap-6">
							<div>
								<label class="block text-sm font-medium text-gray-700 mb-2">Subscription Months <span class="text-red-500">*</span></label>
								<input type="number" name="subscription_months" min="1" step="1" value="<?php echo $selectedMonths; ?>" required class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent" placeholder="Enter months">
							</div>
						</div>

						<div class="grid grid-cols-1 gap-6">
							<div>
								<label class="block text-sm font-medium text-gray-700 mb-2">Status <span class="text-red-500">*</span></label>
								<select name="status" required class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent bg-white">
									<option value="Active" <?php echo $selectedStatus === 'Active' ? 'selected' : ''; ?>>Active</option>
									<option value="Inactive" <?php echo $selectedStatus === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
								</select>
							</div>
						</div>

						<div class="flex items-center gap-4 pt-2">
							<button type="submit" class="px-6 py-3 bg-blue-600 text-white font-medium rounded-lg hover:bg-blue-700 transition-colors flex items-center gap-2">
								<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
									<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
								</svg>
								Save Subscription
							</button>
							<a href="view_subscriptions.php" class="px-6 py-3 border border-gray-300 text-gray-700 font-medium rounded-lg hover:bg-gray-50 transition-colors">Cancel</a>
						</div>
					</form>
				</div>
			</div>
		</div>
	</div>
</div>

</body>
</html>
