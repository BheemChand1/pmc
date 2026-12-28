<?php
include 'include/config.php';
include 'include/head.php';

$station_id = isset($_GET['station_id']) ? (int)$_GET['station_id'] : 0;

if ($station_id <= 0) {
    header('Location: setup_location.php?error=Invalid station ID');
    exit();
}

$stmt = $conn->prepare('SELECT station_id, station_name FROM pmc_station WHERE station_id = ?');
$stmt->bind_param('i', $station_id);
$stmt->execute();
$station = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$station) {
    header('Location: setup_location.php?error=Station not found');
    exit();
}

$message = '';
$error = '';

$editParameterId = isset($_GET['edit_param_id']) ? (int)$_GET['edit_param_id'] : 0;
$editingParameter = null;

function loadCleanlinessShifts(mysqli $conn, int $station_id): array
{
    $shifts = [];
    $stmt = $conn->prepare('SELECT id, name FROM pmc_cleanliness_shift WHERE station_id = ? ORDER BY id ASC');
    $stmt->bind_param('i', $station_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $shifts[] = $row;
    }
    $stmt->close();
    return $shifts;
}

function loadCleanlinessMappings(mysqli $conn, int $station_id): array
{
    $mappings = [];
    $stmt = $conn->prepare(
        'SELECT sp.shift_id, sp.parameter_id
         FROM pmc_cleanliness_shift_parameters sp
         INNER JOIN pmc_cleanliness_shift s ON s.id = sp.shift_id
         WHERE s.station_id = ?'
    );
    $stmt->bind_param('i', $station_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $shiftId = (int)$row['shift_id'];
        $parameterId = (int)$row['parameter_id'];
        if (!isset($mappings[$shiftId])) {
            $mappings[$shiftId] = [];
        }
        $mappings[$shiftId][] = $parameterId;
    }
    $stmt->close();
    return $mappings;
}

$shifts = loadCleanlinessShifts($conn, $station_id);
$existingMappings = loadCleanlinessMappings($conn, $station_id);

$parameters = [];
$paramStmt = $conn->prepare('SELECT id, description, approx_quantity, frequency, percentage_weightage, parameter_type FROM pmc_cleanliness_parameters ORDER BY id ASC');
$paramStmt->execute();
$paramRes = $paramStmt->get_result();
while ($paramRes && ($row = $paramRes->fetch_assoc())) {
    $parameters[] = $row;
}
$paramStmt->close();

if ($editParameterId > 0) {
    foreach ($parameters as $parameterRow) {
        if ((int)$parameterRow['id'] === $editParameterId) {
            $editingParameter = $parameterRow;
            break;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = (string)$_POST['action'];

    if ($action === 'add_parameter' || $action === 'edit_parameter') {
        $description = trim((string)($_POST['description'] ?? ''));
        $approx_quantity = trim((string)($_POST['approx_quantity'] ?? ''));
        $frequency = trim((string)($_POST['frequency'] ?? ''));
        $percentage_weightage = trim((string)($_POST['percentage_weightage'] ?? ''));
        $parameter_type = trim((string)($_POST['parameter_type'] ?? 'non_floating'));
        $parameterId = isset($_POST['parameter_id']) ? (int)$_POST['parameter_id'] : 0;

        if ($parameter_type !== 'floating') {
            $parameter_type = 'non_floating';
        }

        if ($description === '') {
            $error = 'Please enter a parameter description.';
        } elseif ($action === 'edit_parameter' && $parameterId <= 0) {
            $error = 'Invalid parameter selected for editing.';
        } else {
            $weightageValue = $percentage_weightage === '' ? null : (float)$percentage_weightage;

            if ($action === 'add_parameter') {
                $ins = $conn->prepare('INSERT INTO pmc_cleanliness_parameters (description, approx_quantity, frequency, percentage_weightage, parameter_type) VALUES (?, ?, ?, ?, ?)');
                if (!$ins) {
                    $error = 'Unable to prepare parameter insert statement: ' . $conn->error;
                } else {
                    $ins->bind_param('sssds', $description, $approx_quantity, $frequency, $weightageValue, $parameter_type);
                    if ($ins->execute()) {
                        $message = 'Cleanliness parameter added successfully.';
                    } else {
                        $error = 'Failed to add parameter: ' . $ins->error;
                    }
                    $ins->close();
                }
            } else {
                $upd = $conn->prepare('UPDATE pmc_cleanliness_parameters SET description = ?, approx_quantity = ?, frequency = ?, percentage_weightage = ?, parameter_type = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
                if (!$upd) {
                    $error = 'Unable to prepare parameter update statement: ' . $conn->error;
                } else {
                    $upd->bind_param('sssdsi', $description, $approx_quantity, $frequency, $weightageValue, $parameter_type, $parameterId);
                    if ($upd->execute()) {
                        $message = 'Cleanliness parameter updated successfully.';
                    } else {
                        $error = 'Failed to update parameter: ' . $upd->error;
                    }
                    $upd->close();
                }
            }
        }
    }

    if ($action === 'add_shift') {
        $shift_name = trim((string)($_POST['shift_name'] ?? ''));

        if ($shift_name === '') {
            $error = 'Please enter a shift name.';
        } else {
            $ins = $conn->prepare('INSERT INTO pmc_cleanliness_shift (name, station_id) VALUES (?, ?)');
            $ins->bind_param('si', $shift_name, $station_id);
            if ($ins->execute()) {
                $message = 'Shift added successfully.';
            } else {
                $error = 'Failed to add shift: ' . $ins->error;
            }
            $ins->close();
        }
    }

    if ($action === 'save_mappings') {
        $postedMappings = isset($_POST['shift_parameters']) && is_array($_POST['shift_parameters']) ? $_POST['shift_parameters'] : [];

        if (empty($shifts)) {
            $error = 'Please create at least one shift first.';
        } else {
            $conn->begin_transaction();
            try {
                $deleteStmt = $conn->prepare('DELETE sp FROM pmc_cleanliness_shift_parameters sp INNER JOIN pmc_cleanliness_shift s ON s.id = sp.shift_id WHERE s.station_id = ?');
                if (!$deleteStmt) {
                    throw new Exception('Unable to prepare delete statement: ' . $conn->error);
                }
                $deleteStmt->bind_param('i', $station_id);
                if (!$deleteStmt->execute()) {
                    throw new Exception('Unable to clear existing mappings: ' . $deleteStmt->error);
                }
                $deleteStmt->close();

                $insertStmt = $conn->prepare('INSERT INTO pmc_cleanliness_shift_parameters (shift_id, parameter_id) VALUES (?, ?)');
                if (!$insertStmt) {
                    throw new Exception('Unable to prepare insert statement: ' . $conn->error);
                }

                foreach ($shifts as $shiftRow) {
                    $shiftId = (int)$shiftRow['id'];
                    $selectedParameters = isset($postedMappings[$shiftId]) && is_array($postedMappings[$shiftId]) ? $postedMappings[$shiftId] : [];

                    foreach ($selectedParameters as $parameterId) {
                        $parameterId = (int)$parameterId;
                        if ($parameterId <= 0) {
                            continue;
                        }
                        $insertStmt->bind_param('ii', $shiftId, $parameterId);
                        if (!$insertStmt->execute()) {
                            throw new Exception('Failed to save mapping: ' . $insertStmt->error);
                        }
                    }
                }

                $insertStmt->close();
                $conn->commit();
                $message = 'Shift parameter mappings saved successfully.';
            } catch (Throwable $e) {
                $conn->rollback();
                $error = 'Error saving mappings: ' . $e->getMessage();
            }
        }
    }

    if ($action === 'copy_from_station') {
        $source_station_id = isset($_POST['source_station_id']) ? (int)$_POST['source_station_id'] : 0;

        if ($source_station_id <= 0 || $source_station_id === $station_id) {
            $error = 'Please select a valid source station.';
        } else {
            $sourceStmt = $conn->prepare('SELECT station_id, station_name FROM pmc_station WHERE station_id = ?');
            $sourceStmt->bind_param('i', $source_station_id);
            $sourceStmt->execute();
            $sourceStation = $sourceStmt->get_result()->fetch_assoc();
            $sourceStmt->close();

            if (!$sourceStation) {
                $error = 'Source station not found.';
            } else {
                $sourceShifts = loadCleanlinessShifts($conn, $source_station_id);
                if (empty($sourceShifts)) {
                    $error = 'Source station has no shifts to copy.';
                } else {
                    $sourceMappings = loadCleanlinessMappings($conn, $source_station_id);

                    $conn->begin_transaction();
                    try {
                        $deleteMappings = $conn->prepare('DELETE sp FROM pmc_cleanliness_shift_parameters sp INNER JOIN pmc_cleanliness_shift s ON s.id = sp.shift_id WHERE s.station_id = ?');
                        if (!$deleteMappings) {
                            throw new Exception('Unable to prepare mapping delete statement: ' . $conn->error);
                        }
                        $deleteMappings->bind_param('i', $station_id);
                        if (!$deleteMappings->execute()) {
                            throw new Exception('Unable to clear current mappings: ' . $deleteMappings->error);
                        }
                        $deleteMappings->close();

                        $deleteShifts = $conn->prepare('DELETE FROM pmc_cleanliness_shift WHERE station_id = ?');
                        if (!$deleteShifts) {
                            throw new Exception('Unable to prepare shift delete statement: ' . $conn->error);
                        }
                        $deleteShifts->bind_param('i', $station_id);
                        if (!$deleteShifts->execute()) {
                            throw new Exception('Unable to clear current shifts: ' . $deleteShifts->error);
                        }
                        $deleteShifts->close();

                        $shiftIdMap = [];
                        $insertShift = $conn->prepare('INSERT INTO pmc_cleanliness_shift (name, station_id) VALUES (?, ?)');
                        if (!$insertShift) {
                            throw new Exception('Unable to prepare shift insert statement: ' . $conn->error);
                        }

                        foreach ($sourceShifts as $sourceShift) {
                            $sourceShiftId = (int)$sourceShift['id'];
                            $shiftName = trim((string)$sourceShift['name']);
                            if ($shiftName === '') {
                                $shiftName = 'Shift ' . (count($shiftIdMap) + 1);
                            }
                            $insertShift->bind_param('si', $shiftName, $station_id);
                            if (!$insertShift->execute()) {
                                throw new Exception('Failed to copy shift: ' . $insertShift->error);
                            }
                            $shiftIdMap[$sourceShiftId] = $conn->insert_id;
                        }
                        $insertShift->close();

                        $insertMapping = $conn->prepare('INSERT INTO pmc_cleanliness_shift_parameters (shift_id, parameter_id) VALUES (?, ?)');
                        if (!$insertMapping) {
                            throw new Exception('Unable to prepare mapping insert statement: ' . $conn->error);
                        }

                        foreach ($sourceMappings as $sourceShiftId => $parameterIds) {
                            if (!isset($shiftIdMap[$sourceShiftId])) {
                                continue;
                            }
                            $newShiftId = (int)$shiftIdMap[$sourceShiftId];
                            foreach ($parameterIds as $parameterId) {
                                $parameterId = (int)$parameterId;
                                $insertMapping->bind_param('ii', $newShiftId, $parameterId);
                                if (!$insertMapping->execute()) {
                                    throw new Exception('Failed to copy mapping: ' . $insertMapping->error);
                                }
                            }
                        }
                        $insertMapping->close();

                        $conn->commit();
                        $message = 'Cleanliness shifts and mappings copied successfully from ' . $sourceStation['station_name'] . '.';
                    } catch (Throwable $e) {
                        $conn->rollback();
                        $error = 'Error copying from source station: ' . $e->getMessage();
                    }
                }
            }
        }
    }

    $shifts = loadCleanlinessShifts($conn, $station_id);
    $existingMappings = loadCleanlinessMappings($conn, $station_id);

    $parameters = [];
    $paramStmt = $conn->prepare('SELECT id, description, approx_quantity, frequency, percentage_weightage, parameter_type FROM pmc_cleanliness_parameters ORDER BY id ASC');
    $paramStmt->execute();
    $paramRes = $paramStmt->get_result();
    while ($paramRes && ($row = $paramRes->fetch_assoc())) {
        $parameters[] = $row;
    }
    $paramStmt->close();

    $editingParameter = null;
    if ($editParameterId > 0) {
        foreach ($parameters as $parameterRow) {
            if ((int)$parameterRow['id'] === $editParameterId) {
                $editingParameter = $parameterRow;
                break;
            }
        }
    }
}

// Fetch autocomplete suggestions from database
$descSuggestions = [];
$qtySuggestions = [];
$freqSuggestions = [];
$weightSuggestions = [];

$res = $conn->query("SELECT DISTINCT description FROM pmc_cleanliness_parameters WHERE description IS NOT NULL AND description != '' ORDER BY description ASC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $descSuggestions[] = $row['description'];
    }
}

$res = $conn->query("SELECT DISTINCT approx_quantity FROM pmc_cleanliness_parameters WHERE approx_quantity IS NOT NULL AND approx_quantity != '' ORDER BY approx_quantity ASC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $qtySuggestions[] = $row['approx_quantity'];
    }
}

$res = $conn->query("SELECT DISTINCT frequency FROM pmc_cleanliness_parameters WHERE frequency IS NOT NULL AND frequency != '' ORDER BY frequency ASC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $freqSuggestions[] = $row['frequency'];
    }
}

$res = $conn->query("SELECT DISTINCT percentage_weightage FROM pmc_cleanliness_parameters WHERE percentage_weightage IS NOT NULL ORDER BY percentage_weightage ASC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $weightSuggestions[] = $row['percentage_weightage'];
    }
}
?>
<div class="flex h-screen">
    <?php include 'include/sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-hidden">
        <?php include 'include/navbar.php'; ?>

        <div class="flex-1 overflow-auto scrollbar-hide">
            <div class="p-8">
                <div class="flex items-center gap-2 text-gray-600 text-sm mb-8">
                    <a href="view_station.php" class="flex items-center gap-2 hover:text-gray-900">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                        </svg>
                        Stations
                    </a>
                    <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                    </svg>
                    <a href="setup_location.php?station_id=<?php echo $station_id; ?>" class="flex items-center gap-2 hover:text-gray-900">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"></path>
                        </svg>
                        Setup Location
                    </a>
                    <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                    </svg>
                    <span class="text-gray-900 font-medium">Cleanliness Report Setup</span>
                </div>

                <div class="mb-8">
                    <h1 class="text-3xl font-bold text-gray-900">Cleanliness Report Setup</h1>
                    <p class="text-gray-600 mt-2">Configure shifts and parameter mappings for <strong><?php echo htmlspecialchars($station['station_name']); ?></strong></p>
                </div>

                <?php if (!empty($message)): ?>
                    <div class="mb-6 p-4 bg-green-100 border border-green-400 text-green-700 rounded-lg">
                        ✓ <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($error)): ?>
                    <div class="mb-6 p-4 bg-red-100 border border-red-400 text-red-700 rounded-lg">
                        ✗ <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>

                <div class="grid grid-cols-3 gap-8">
                    <div class="col-span-2 space-y-8">
                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                            <h2 class="text-xl font-bold text-gray-900 mb-6"><?php echo $editingParameter ? 'Edit Cleanliness Parameter' : 'Add Cleanliness Parameter'; ?></h2>

                            <form method="POST" class="space-y-4">
                                <input type="hidden" name="action" value="<?php echo $editingParameter ? 'edit_parameter' : 'add_parameter'; ?>">
                                <?php if ($editingParameter): ?>
                                    <input type="hidden" name="parameter_id" value="<?php echo (int)$editingParameter['id']; ?>">
                                <?php endif; ?>

                                <div class="relative">
                                    <label class="block text-sm font-bold text-gray-700 mb-2">Description</label>
                                    <textarea id="param_description" name="description" rows="4" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Parameter description" autocomplete="off"><?php echo htmlspecialchars((string)($editingParameter['description'] ?? '')); ?></textarea>
                                    <div id="desc_suggestions_container" class="hidden absolute left-0 right-0 z-50 mt-1 max-h-60 overflow-y-auto bg-white border border-gray-200 rounded-lg shadow-lg"></div>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <div>
                                        <label class="block text-sm font-bold text-gray-700 mb-2">Approx Quantity</label>
                                        <input type="text" name="approx_quantity" value="<?php echo htmlspecialchars((string)($editingParameter['approx_quantity'] ?? '')); ?>" list="qty_suggestions" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="As Available" autocomplete="off">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-bold text-gray-700 mb-2">Frequency</label>
                                        <input type="text" name="frequency" value="<?php echo htmlspecialchars((string)($editingParameter['frequency'] ?? '')); ?>" list="freq_suggestions" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Once in a day" autocomplete="off">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-bold text-gray-700 mb-2">Percentage Weightage</label>
                                        <input type="number" step="0.01" min="0" name="percentage_weightage" value="<?php echo htmlspecialchars((string)($editingParameter['percentage_weightage'] ?? '')); ?>" list="weight_suggestions" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="0.00" autocomplete="off">
                                    </div>
                                </div>

                                <!-- Datalists for Autocomplete Suggestions -->
                                <datalist id="qty_suggestions">
                                    <?php foreach ($qtySuggestions as $qty): ?>
                                        <option value="<?php echo htmlspecialchars($qty); ?>">
                                    <?php endforeach; ?>
                                </datalist>

                                <datalist id="freq_suggestions">
                                    <?php foreach ($freqSuggestions as $freq): ?>
                                        <option value="<?php echo htmlspecialchars($freq); ?>">
                                    <?php endforeach; ?>
                                </datalist>

                                <datalist id="weight_suggestions">
                                    <?php foreach ($weightSuggestions as $weight): ?>
                                        <option value="<?php echo htmlspecialchars($weight); ?>">
                                    <?php endforeach; ?>
                                </datalist>

                                <div>
                                    <label class="block text-sm font-bold text-gray-700 mb-2">Parameter Type</label>
                                    <select name="parameter_type" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white text-gray-900 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <option value="non_floating" <?php echo (($editingParameter['parameter_type'] ?? 'non_floating') === 'non_floating') ? 'selected' : ''; ?>>Non Floating</option>
                                        <option value="floating" <?php echo (($editingParameter['parameter_type'] ?? 'non_floating') === 'floating') ? 'selected' : ''; ?>>Floating</option>
                                    </select>
                                </div>

                                <div class="flex gap-4 pt-4">
                                    <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium transition-colors">
                                        <?php echo $editingParameter ? 'Update Parameter' : 'Add Parameter'; ?>
                                    </button>
                                    <?php if ($editingParameter): ?>
                                        <a href="setup_cleanliness.php?station_id=<?php echo $station_id; ?>" class="px-6 py-2 bg-gray-300 text-gray-800 rounded-lg hover:bg-gray-400 font-medium transition-colors">Cancel Edit</a>
                                    <?php endif; ?>
                                </div>
                            </form>
                        </div>

                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                            <h2 class="text-xl font-bold text-gray-900 mb-6">Add Shift</h2>
                            <form method="POST" class="space-y-4">
                                <input type="hidden" name="action" value="add_shift">
                                <div>
                                    <label class="block text-sm font-bold text-gray-700 mb-2">Shift Name</label>
                                    <input type="text" name="shift_name" placeholder="e.g. Shift 1" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                </div>
                                <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium transition-colors">Add Shift</button>
                            </form>
                        </div>

                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                            <h2 class="text-xl font-bold text-gray-900 mb-6">Map Parameters to Shifts</h2>

                            <?php if (!empty($shifts)): ?>
                                <form method="POST" class="space-y-6">
                                    <input type="hidden" name="action" value="save_mappings">

                                    <div class="space-y-6">
                                        <?php foreach ($shifts as $shiftIndex => $shiftRow): ?>
                                            <?php $shiftId = (int)$shiftRow['id']; ?>
                                            <div class="border border-gray-200 rounded-lg p-5 bg-gray-50">
                                                <div class="flex items-center justify-between mb-4">
                                                    <div>
                                                        <p class="text-sm text-gray-500">Shift <?php echo $shiftIndex + 1; ?></p>
                                                        <h3 class="text-lg font-semibold text-gray-900"><?php echo htmlspecialchars($shiftRow['name']); ?></h3>
                                                    </div>
                                                    <span class="text-xs px-3 py-1 rounded-full bg-blue-100 text-blue-700"><?php echo count($existingMappings[$shiftId] ?? []); ?> mapped</span>
                                                </div>

                                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                                    <?php foreach ($parameters as $parameterRow): ?>
                                                        <?php $parameterId = (int)$parameterRow['id']; ?>
                                                        <label class="flex items-start gap-3 p-3 bg-white border border-gray-200 rounded-lg hover:bg-blue-50 transition-colors cursor-pointer">
                                                            <input type="checkbox" name="shift_parameters[<?php echo $shiftId; ?>][]" value="<?php echo $parameterId; ?>" <?php echo in_array($parameterId, $existingMappings[$shiftId] ?? [], true) ? 'checked' : ''; ?> class="mt-1 w-4 h-4 text-blue-600 rounded focus:ring-2 focus:ring-blue-500">
                                                            <span class="text-sm text-gray-700">
                                                                <span class="block font-medium text-gray-900"><?php echo htmlspecialchars($parameterRow['description']); ?></span>
                                                                <span class="block text-xs text-gray-500">Qty: <?php echo htmlspecialchars((string)($parameterRow['approx_quantity'] ?? '')); ?> | Freq: <?php echo htmlspecialchars((string)($parameterRow['frequency'] ?? '')); ?> | Weight: <?php echo htmlspecialchars((string)($parameterRow['percentage_weightage'] ?? '')); ?></span>
                                                            </span>
                                                        </label>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>

                                    <div class="pt-4 border-t border-gray-200">
                                        <button type="submit" class="px-6 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 font-medium transition-colors">Save Shift Mappings</button>
                                    </div>
                                </form>
                            <?php else: ?>
                                <p class="text-gray-500 text-sm">No shifts found for this station. Add a shift first.</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="space-y-8">
                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                            <h2 class="text-xl font-bold text-gray-900 mb-6">Copy From Another Location</h2>
                            <form method="POST" class="space-y-4">
                                <input type="hidden" name="action" value="copy_from_station">
                                <div>
                                    <label class="block text-sm font-bold text-gray-700 mb-2">Select Source Station</label>
                                    <select name="source_station_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white text-gray-900 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <option value="">-- Choose a Station --</option>
                                        <?php
                                        $stationStmt = $conn->prepare('SELECT station_id, station_name FROM pmc_station WHERE station_id != ? ORDER BY station_name');
                                        $stationStmt->bind_param('i', $station_id);
                                        $stationStmt->execute();
                                        $stationRes = $stationStmt->get_result();
                                        while ($stationRes && ($stationRow = $stationRes->fetch_assoc())):
                                        ?>
                                            <option value="<?php echo (int)$stationRow['station_id']; ?>"><?php echo htmlspecialchars($stationRow['station_name']); ?></option>
                                        <?php endwhile; $stationStmt->close(); ?>
                                    </select>
                                </div>
                                <button type="submit" class="w-full px-4 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700 font-medium transition-colors">Copy Shifts and Mappings</button>
                            </form>
                            <p class="text-xs text-gray-500 mt-3">This replaces the current station's shift setup with the selected station's shifts and mappings.</p>
                        </div>

                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                            <h2 class="text-lg font-bold text-gray-900 mb-6">Current Shifts</h2>
                            <?php if (!empty($shifts)): ?>
                                <div class="space-y-3">
                                    <?php foreach ($shifts as $shiftIndex => $shiftRow): ?>
                                        <div class="p-4 bg-gray-50 border border-gray-200 rounded-lg">
                                            <p class="font-semibold text-gray-900">Shift <?php echo $shiftIndex + 1; ?>: <?php echo htmlspecialchars($shiftRow['name']); ?></p>
                                            <p class="text-xs text-gray-600"><?php echo count($existingMappings[(int)$shiftRow['id']] ?? []); ?> parameter(s) mapped</p>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-gray-500 text-sm">No shifts configured yet.</p>
                            <?php endif; ?>
                        </div>

                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                            <h2 class="text-lg font-bold text-gray-900 mb-6">Cleanliness Parameters</h2>

                            <?php if (!empty($parameters)): ?>
                                <div class="space-y-3">
                                    <?php foreach ($parameters as $parameterRow): ?>
                                        <div class="p-4 bg-gray-50 border border-gray-200 rounded-lg">
                                            <div class="flex items-start justify-between gap-4">
                                                <div class="min-w-0">
                                                    <p class="font-semibold text-gray-900 break-words"><?php echo htmlspecialchars($parameterRow['description']); ?></p>
                                                    <p class="text-xs text-gray-600 mt-1">Qty: <?php echo htmlspecialchars((string)($parameterRow['approx_quantity'] ?? '')); ?> | Freq: <?php echo htmlspecialchars((string)($parameterRow['frequency'] ?? '')); ?> | Weight: <?php echo htmlspecialchars((string)($parameterRow['percentage_weightage'] ?? '')); ?> | Type: <?php echo htmlspecialchars((string)($parameterRow['parameter_type'] ?? 'non_floating')); ?></p>
                                                </div>
                                                <a href="setup_cleanliness.php?station_id=<?php echo $station_id; ?>&edit_param_id=<?php echo (int)$parameterRow['id']; ?>" class="px-3 py-1 text-sm bg-blue-600 text-white rounded hover:bg-blue-700 transition-colors whitespace-nowrap">Edit</a>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-gray-500 text-sm">No cleanliness parameters found.</p>
                            <?php endif; ?>
                        </div>

                        <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
                            <div class="flex gap-2">
                                <svg class="w-5 h-5 text-blue-600 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                </svg>
                                <div>
                                    <p class="text-xs font-semibold text-blue-900 mb-1">Cleanliness Setup</p>
                                    <p class="text-xs text-blue-800">Create shifts for this station, map cleanliness parameters to each shift, or copy the full structure from another station.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const descriptionSuggestions = <?php echo json_encode($descSuggestions); ?>;
    const textarea = document.getElementById('param_description');
    const container = document.getElementById('desc_suggestions_container');

    if (!textarea || !container) return;

    function showSuggestions(val) {
        const query = val.toLowerCase().trim();
        container.innerHTML = '';
        
        // Filter suggestions based on query
        const filtered = descriptionSuggestions.filter(item => {
            return item.toLowerCase().includes(query);
        });

        if (filtered.length === 0) {
            container.classList.add('hidden');
            return;
        }

        filtered.forEach(item => {
            const div = document.createElement('div');
            div.className = 'px-4 py-2 hover:bg-blue-50 hover:text-blue-900 cursor-pointer text-sm text-gray-700 border-b border-gray-100 last:border-0 transition-colors';
            div.textContent = item;
            div.addEventListener('click', function() {
                textarea.value = item;
                container.classList.add('hidden');
            });
            container.appendChild(div);
        });

        container.classList.remove('hidden');
    }

    textarea.addEventListener('input', function() {
        showSuggestions(this.value);
    });

    textarea.addEventListener('focus', function() {
        showSuggestions(this.value);
    });

    // Hide when clicking outside
    document.addEventListener('click', function(e) {
        if (!textarea.contains(e.target) && !container.contains(e.target)) {
            container.classList.add('hidden');
        }
    });

    // Keyboard navigation (Escape to close)
    textarea.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            container.classList.add('hidden');
        }
    });
});
</script>

</body>
</html>