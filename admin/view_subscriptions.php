<?php
include 'include/config.php';
include 'include/head.php';

$success_msg = '';
$error_msg = '';

function stationHasColumn(mysqli $conn, string $columnName): bool
{
	$columnName = $conn->real_escape_string($columnName);
	$result = $conn->query("SHOW COLUMNS FROM pmc_station LIKE '{$columnName}'");
	return $result && $result->num_rows > 0;
}

function stationDateValue(?string $value): string
{
	$value = trim((string)$value);
	if ($value === '' || $value === '0000-00-00') {
		return '';
	}

	return $value;
}

$hasValidFrom = stationHasColumn($conn, 'valid_from');
$hasValidTill = stationHasColumn($conn, 'valid_till');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_subscription') {
	$stationId = isset($_POST['station_id']) ? (int)$_POST['station_id'] : 0;
	$status = isset($_POST['status']) ? trim((string)$_POST['status']) : '';
	$validFrom = isset($_POST['valid_from']) ? trim((string)$_POST['valid_from']) : '';
	$validTill = isset($_POST['valid_till']) ? trim((string)$_POST['valid_till']) : '';

	if ($stationId <= 0) {
		$error_msg = 'Invalid station selected.';
	} elseif ($status !== 'Active' && $status !== 'Inactive') {
		$error_msg = 'Please select a valid status.';
	} elseif ($validFrom !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $validFrom)) {
		$error_msg = 'Valid from must be a date in YYYY-MM-DD format.';
	} elseif ($validTill !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $validTill)) {
		$error_msg = 'Valid till must be a date in YYYY-MM-DD format.';
	} elseif ($validFrom !== '' && $validTill !== '' && strtotime($validTill) < strtotime($validFrom)) {
		$error_msg = 'Valid till cannot be earlier than valid from.';
	} else {
		$fields = ['status = ?'];
		$params = [$status];
		$types = 's';

		if ($hasValidFrom) {
			$fields[] = "valid_from = NULLIF(?, '')";
			$params[] = ($validFrom === '' ? null : $validFrom);
			$types .= 's';
		}
		if ($hasValidTill) {
			$fields[] = "valid_till = NULLIF(?, '')";
			$params[] = ($validTill === '' ? null : $validTill);
			$types .= 's';
		}

		$types .= 'i';
		$params[] = $stationId;

		$sql = 'UPDATE pmc_station SET ' . implode(', ', $fields) . ' WHERE station_id = ?';
		$stmt = $conn->prepare($sql);
		if (!$stmt) {
			$error_msg = 'Unable to prepare station update: ' . $conn->error;
		} else {
			$bindParams = [$types];
			foreach ($params as $idx => $paramValue) {
				$bindParams[] = &$params[$idx];
			}
			call_user_func_array([$stmt, 'bind_param'], $bindParams);
			if ($stmt->execute()) {
				$success_msg = 'Station subscription updated successfully.';
			} else {
				$error_msg = 'Failed to update station: ' . $stmt->error;
			}
			$stmt->close();
		}
	}
}

$selectFields = [
	's.station_id',
	's.zone_id',
	's.division_id',
	's.station_name',
	's.short_name',
	's.status',
	'z.zone_name',
	'd.division_name',
	's.created_at',
];

if ($hasValidFrom) {
	$selectFields[] = 's.valid_from';
}
if ($hasValidTill) {
	$selectFields[] = 's.valid_till';
}

$stationsSql = 'SELECT ' . implode(', ', $selectFields) . ' FROM pmc_station s JOIN pmc_zone z ON s.zone_id = z.zone_id JOIN pmc_division d ON s.division_id = d.division_id ORDER BY s.station_name ASC';
$stationsResult = $conn->query($stationsSql);
$stations = [];
if ($stationsResult) {
	while ($row = $stationsResult->fetch_assoc()) {
		$stations[] = $row;
	}
}

$totalStations = count($stations);
$activeStations = 0;
foreach ($stations as $stationRow) {
	if (strtolower((string)$stationRow['status']) === 'active') {
		$activeStations++;
	}
}
$inactiveStations = $totalStations - $activeStations;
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
					<span class="text-gray-900 font-medium">Station Subscriptions</span>
				</div>

				<div class="mb-8">
					<h1 class="text-3xl font-bold text-gray-900">Station Subscriptions</h1>
					<p class="text-gray-600 mt-2">View station validity dates, change status, and edit the subscription window.</p>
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

				<div class="grid grid-cols-3 gap-6 mb-8">
					<div class="bg-white rounded-lg p-6 shadow-sm border border-gray-200">
						<p class="text-gray-600 text-sm font-medium">Total Stations</p>
						<p class="text-4xl font-bold text-gray-900 mt-2"><?php echo $totalStations; ?></p>
					</div>
					<div class="bg-white rounded-lg p-6 shadow-sm border border-gray-200">
						<p class="text-gray-600 text-sm font-medium">Active</p>
						<p class="text-4xl font-bold text-green-600 mt-2"><?php echo $activeStations; ?></p>
					</div>
					<div class="bg-white rounded-lg p-6 shadow-sm border border-gray-200">
						<p class="text-gray-600 text-sm font-medium">Inactive</p>
						<p class="text-4xl font-bold text-red-600 mt-2"><?php echo $inactiveStations; ?></p>
					</div>
				</div>

				<div class="bg-white rounded-lg shadow-sm border border-gray-200 mb-8">
					<div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
						<h2 class="text-lg font-bold text-gray-900">Stations</h2>
						<div class="text-sm text-gray-600">
							<?php echo $hasValidFrom ? 'valid_from enabled' : 'valid_from not found'; ?>
							<span class="mx-2">•</span>
							<?php echo $hasValidTill ? 'valid_till enabled' : 'valid_till not found'; ?>
						</div>
					</div>

					<div class="overflow-x-auto">
						<table class="w-full">
							<thead>
								<tr class="border-b border-gray-200 bg-gray-50">
									<th class="px-6 py-3 text-left text-sm font-semibold text-gray-900">Station</th>
									<th class="px-6 py-3 text-left text-sm font-semibold text-gray-900">Zone</th>
									<th class="px-6 py-3 text-left text-sm font-semibold text-gray-900">Division</th>
									<th class="px-6 py-3 text-left text-sm font-semibold text-gray-900">Valid From</th>
									<th class="px-6 py-3 text-left text-sm font-semibold text-gray-900">Valid Till</th>
									<th class="px-6 py-3 text-left text-sm font-semibold text-gray-900">Status</th>
									<th class="px-6 py-3 text-left text-sm font-semibold text-gray-900">Action</th>
								</tr>
							</thead>
							<tbody>
								<?php if (!empty($stations)): ?>
									<?php foreach ($stations as $stationRow): ?>
										<tr class="border-b border-gray-200 hover:bg-gray-50 align-top">
											<td class="px-6 py-4 text-sm text-gray-900">
												<div class="font-semibold"><?php echo htmlspecialchars((string)$stationRow['station_name']); ?></div>
												<div class="text-xs text-gray-500">S<?php echo str_pad((string)$stationRow['station_id'], 3, '0', STR_PAD_LEFT); ?> • <?php echo htmlspecialchars((string)$stationRow['short_name']); ?></div>
											</td>
											<td class="px-6 py-4 text-sm text-gray-900"><?php echo htmlspecialchars((string)$stationRow['zone_name']); ?></td>
											<td class="px-6 py-4 text-sm text-gray-900"><?php echo htmlspecialchars((string)$stationRow['division_name']); ?></td>
											<td class="px-6 py-4 text-sm text-gray-900">
												<input form="subscription-form-<?php echo (int)$stationRow['station_id']; ?>" type="date" name="valid_from" value="<?php echo htmlspecialchars(stationDateValue($stationRow['valid_from'] ?? '')); ?>" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
											</td>
											<td class="px-6 py-4 text-sm text-gray-900">
												<input form="subscription-form-<?php echo (int)$stationRow['station_id']; ?>" type="date" name="valid_till" value="<?php echo htmlspecialchars(stationDateValue($stationRow['valid_till'] ?? '')); ?>" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
											</td>
											<td class="px-6 py-4 text-sm text-gray-900">
												<select form="subscription-form-<?php echo (int)$stationRow['station_id']; ?>" name="status" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
													<option value="Active" <?php echo strtolower((string)$stationRow['status']) === 'active' ? 'selected' : ''; ?>>Active</option>
													<option value="Inactive" <?php echo strtolower((string)$stationRow['status']) === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
												</select>
											</td>
											<td class="px-6 py-4 text-sm">
												<form id="subscription-form-<?php echo (int)$stationRow['station_id']; ?>" method="POST">
													<input type="hidden" name="action" value="update_subscription">
													<input type="hidden" name="station_id" value="<?php echo (int)$stationRow['station_id']; ?>">
												</form>
												<button type="submit" form="subscription-form-<?php echo (int)$stationRow['station_id']; ?>" class="inline-flex items-center gap-1 px-4 py-2 text-white bg-blue-600 rounded-lg hover:bg-blue-700 transition-colors">
													<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
														<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
													</svg>
													Save
												</button>
											</td>
									</tr>
									<?php endforeach; ?>
								<?php else: ?>
									<tr>
										<td colspan="7" class="px-6 py-8 text-center text-gray-600">No stations found.</td>
									</tr>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>

</body>
</html>
