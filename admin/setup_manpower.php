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
$editTypeId = isset($_GET['edit_type_id']) ? (int)$_GET['edit_type_id'] : 0;
$editingParameter = null;
$editingType = null;

function loadManpowerShifts(mysqli $conn, int $station_id): array
{
    $rows = [];
    $stmt = $conn->prepare('SELECT id, shift_name FROM pmc_manpower_shift WHERE station_id = ? ORDER BY id ASC');
    $stmt->bind_param('i', $station_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

function loadManpowerShiftTypeMappings(mysqli $conn, int $station_id): array
{
    $map = [];
    $stmt = $conn->prepare('SELECT shift_id, manpower_type_id FROM pmc_manpower_shift_type_map WHERE station_id = ?');
    $stmt->bind_param('i', $station_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $shiftId = (int)$row['shift_id'];
        $typeId = (int)$row['manpower_type_id'];
        if (!isset($map[$shiftId])) {
            $map[$shiftId] = [];
        }
        $map[$shiftId][] = $typeId;
    }
    $stmt->close();
    return $map;
}

function loadManpowerParameters(mysqli $conn): array
{
    $rows = [];
    $stmt = $conn->prepare('SELECT id, parameter_name, parameter_code, display_order FROM pmc_manpower_parameters ORDER BY display_order ASC, id ASC');
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

function loadManpowerTypes(mysqli $conn): array
{
    $rows = [];
    $stmt = $conn->prepare('SELECT id, type_name, is_active FROM pmc_manpower_type ORDER BY type_name ASC');
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

$shifts = loadManpowerShifts($conn, $station_id);
$shiftTypeMap = loadManpowerShiftTypeMappings($conn, $station_id);
$parameters = loadManpowerParameters($conn);
$types = loadManpowerTypes($conn);

if ($editParameterId > 0) {
    foreach ($parameters as $row) {
        if ((int)$row['id'] === $editParameterId) {
            $editingParameter = $row;
            break;
        }
    }
}

if ($editTypeId > 0) {
    foreach ($types as $row) {
        if ((int)$row['id'] === $editTypeId) {
            $editingType = $row;
            break;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = (string)$_POST['action'];

    if ($action === 'add_parameter' || $action === 'edit_parameter') {
        $parameter_name = trim((string)($_POST['parameter_name'] ?? ''));
        $parameter_code = trim((string)($_POST['parameter_code'] ?? ''));
        $display_order_raw = trim((string)($_POST['display_order'] ?? '0'));
        $display_order = is_numeric($display_order_raw) ? (int)$display_order_raw : 0;
        if ($display_order < 0) {
            $display_order = 0;
        }
        $parameter_id = isset($_POST['parameter_id']) ? (int)$_POST['parameter_id'] : 0;

        if ($parameter_name === '') {
            $error = 'Please enter parameter name.';
        } elseif ($action === 'edit_parameter' && $parameter_id <= 0) {
            $error = 'Invalid parameter selected for editing.';
        } else {
            if ($action === 'add_parameter') {
                $ins = $conn->prepare('INSERT INTO pmc_manpower_parameters (parameter_name, parameter_code, display_order) VALUES (?, ?, ?)');
                if (!$ins) {
                    $error = 'Unable to prepare parameter insert statement: ' . $conn->error;
                } else {
                    $ins->bind_param('ssi', $parameter_name, $parameter_code, $display_order);
                    if ($ins->execute()) {
                        $message = 'Manpower parameter added successfully.';
                    } else {
                        $error = 'Failed to add manpower parameter: ' . $ins->error;
                    }
                    $ins->close();
                }
            } else {
                $upd = $conn->prepare('UPDATE pmc_manpower_parameters SET parameter_name = ?, parameter_code = ?, display_order = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
                if (!$upd) {
                    $error = 'Unable to prepare parameter update statement: ' . $conn->error;
                } else {
                    $upd->bind_param('ssii', $parameter_name, $parameter_code, $display_order, $parameter_id);
                    if ($upd->execute()) {
                        $message = 'Manpower parameter updated successfully.';
                    } else {
                        $error = 'Failed to update manpower parameter: ' . $upd->error;
                    }
                    $upd->close();
                }
            }
        }
    }

    if ($action === 'add_type' || $action === 'edit_type') {
        $type_name = trim((string)($_POST['type_name'] ?? ''));
        $is_active = isset($_POST['is_active']) && (int)$_POST['is_active'] === 0 ? 0 : 1;
        $type_id = isset($_POST['type_id']) ? (int)$_POST['type_id'] : 0;

        if ($type_name === '') {
            $error = 'Please enter manpower type name.';
        } elseif ($action === 'edit_type' && $type_id <= 0) {
            $error = 'Invalid manpower type selected for editing.';
        } else {
            if ($action === 'add_type') {
                $ins = $conn->prepare('INSERT INTO pmc_manpower_type (type_name, is_active) VALUES (?, ?)');
                if (!$ins) {
                    $error = 'Unable to prepare type insert statement: ' . $conn->error;
                } else {
                    $ins->bind_param('si', $type_name, $is_active);
                    if ($ins->execute()) {
                        $message = 'Manpower type added successfully.';
                    } else {
                        $error = 'Failed to add manpower type: ' . $ins->error;
                    }
                    $ins->close();
                }
            } else {
                $upd = $conn->prepare('UPDATE pmc_manpower_type SET type_name = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
                if (!$upd) {
                    $error = 'Unable to prepare type update statement: ' . $conn->error;
                } else {
                    $upd->bind_param('sii', $type_name, $is_active, $type_id);
                    if ($upd->execute()) {
                        $message = 'Manpower type updated successfully.';
                    } else {
                        $error = 'Failed to update manpower type: ' . $upd->error;
                    }
                    $upd->close();
                }
            }
        }
    }

    if ($action === 'add_shift') {
        $shift_name = trim((string)($_POST['shift_name'] ?? ''));
        if ($shift_name === '') {
            $error = 'Please enter shift name.';
        } else {
            $ins = $conn->prepare('INSERT INTO pmc_manpower_shift (station_id, shift_name) VALUES (?, ?)');
            if (!$ins) {
                $error = 'Unable to prepare shift insert statement: ' . $conn->error;
            } else {
                $ins->bind_param('is', $station_id, $shift_name);
                if ($ins->execute()) {
                    $message = 'Manpower shift added successfully.';
                } else {
                    $error = 'Failed to add manpower shift: ' . $ins->error;
                }
                $ins->close();
            }
        }
    }

    if ($action === 'save_mappings') {
        $postedMap = isset($_POST['shift_types']) && is_array($_POST['shift_types']) ? $_POST['shift_types'] : [];

        if (empty($shifts)) {
            $error = 'Please add at least one shift first.';
        } else {
            $conn->begin_transaction();
            try {
                $del = $conn->prepare('DELETE FROM pmc_manpower_shift_type_map WHERE station_id = ?');
                if (!$del) {
                    throw new Exception('Unable to prepare mapping delete statement: ' . $conn->error);
                }
                $del->bind_param('i', $station_id);
                if (!$del->execute()) {
                    throw new Exception('Unable to clear existing mappings: ' . $del->error);
                }
                $del->close();

                $ins = $conn->prepare('INSERT INTO pmc_manpower_shift_type_map (station_id, shift_id, manpower_type_id) VALUES (?, ?, ?)');
                if (!$ins) {
                    throw new Exception('Unable to prepare mapping insert statement: ' . $conn->error);
                }

                foreach ($shifts as $shiftRow) {
                    $shiftId = (int)$shiftRow['id'];
                    $typeIds = isset($postedMap[$shiftId]) && is_array($postedMap[$shiftId]) ? $postedMap[$shiftId] : [];
                    foreach ($typeIds as $typeIdRaw) {
                        $typeId = (int)$typeIdRaw;
                        if ($typeId <= 0) {
                            continue;
                        }
                        $ins->bind_param('iii', $station_id, $shiftId, $typeId);
                        if (!$ins->execute()) {
                            throw new Exception('Failed to save mapping: ' . $ins->error);
                        }
                    }
                }

                $ins->close();
                $conn->commit();
                $message = 'Shift-type mappings saved successfully.';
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
            $sourceStationStmt = $conn->prepare('SELECT station_id, station_name FROM pmc_station WHERE station_id = ?');
            $sourceStationStmt->bind_param('i', $source_station_id);
            $sourceStationStmt->execute();
            $sourceStation = $sourceStationStmt->get_result()->fetch_assoc();
            $sourceStationStmt->close();

            if (!$sourceStation) {
                $error = 'Source station not found.';
            } else {
                $sourceShifts = loadManpowerShifts($conn, $source_station_id);
                $sourceMappings = loadManpowerShiftTypeMappings($conn, $source_station_id);

                if (empty($sourceShifts)) {
                    $error = 'Source station has no shifts to copy.';
                } else {
                    $conn->begin_transaction();
                    try {
                        $delMap = $conn->prepare('DELETE FROM pmc_manpower_shift_type_map WHERE station_id = ?');
                        if (!$delMap) {
                            throw new Exception('Unable to prepare mapping clear statement: ' . $conn->error);
                        }
                        $delMap->bind_param('i', $station_id);
                        if (!$delMap->execute()) {
                            throw new Exception('Unable to clear current mappings: ' . $delMap->error);
                        }
                        $delMap->close();

                        $delShift = $conn->prepare('DELETE FROM pmc_manpower_shift WHERE station_id = ?');
                        if (!$delShift) {
                            throw new Exception('Unable to prepare shift clear statement: ' . $conn->error);
                        }
                        $delShift->bind_param('i', $station_id);
                        if (!$delShift->execute()) {
                            throw new Exception('Unable to clear current shifts: ' . $delShift->error);
                        }
                        $delShift->close();

                        $shiftIdMap = [];
                        $insShift = $conn->prepare('INSERT INTO pmc_manpower_shift (station_id, shift_name) VALUES (?, ?)');
                        if (!$insShift) {
                            throw new Exception('Unable to prepare shift copy statement: ' . $conn->error);
                        }

                        foreach ($sourceShifts as $row) {
                            $sourceShiftId = (int)$row['id'];
                            $shiftName = trim((string)($row['shift_name'] ?? ''));
                            if ($shiftName === '') {
                                $shiftName = 'Shift ' . (count($shiftIdMap) + 1);
                            }
                            $insShift->bind_param('is', $station_id, $shiftName);
                            if (!$insShift->execute()) {
                                throw new Exception('Failed to copy shift: ' . $insShift->error);
                            }
                            $shiftIdMap[$sourceShiftId] = $conn->insert_id;
                        }
                        $insShift->close();

                        $insMap = $conn->prepare('INSERT INTO pmc_manpower_shift_type_map (station_id, shift_id, manpower_type_id) VALUES (?, ?, ?)');
                        if (!$insMap) {
                            throw new Exception('Unable to prepare mapping copy statement: ' . $conn->error);
                        }

                        foreach ($sourceMappings as $sourceShiftId => $typeIds) {
                            if (!isset($shiftIdMap[$sourceShiftId])) {
                                continue;
                            }
                            $newShiftId = (int)$shiftIdMap[$sourceShiftId];
                            foreach ($typeIds as $typeId) {
                                $typeId = (int)$typeId;
                                $insMap->bind_param('iii', $station_id, $newShiftId, $typeId);
                                if (!$insMap->execute()) {
                                    throw new Exception('Failed to copy mapping: ' . $insMap->error);
                                }
                            }
                        }
                        $insMap->close();

                        $conn->commit();
                        $message = 'Manpower shifts and mappings copied successfully from ' . $sourceStation['station_name'] . '.';
                    } catch (Throwable $e) {
                        $conn->rollback();
                        $error = 'Error copying manpower setup: ' . $e->getMessage();
                    }
                }
            }
        }
    }

    $shifts = loadManpowerShifts($conn, $station_id);
    $shiftTypeMap = loadManpowerShiftTypeMappings($conn, $station_id);
    $parameters = loadManpowerParameters($conn);
    $types = loadManpowerTypes($conn);

    $editingParameter = null;
    if ($editParameterId > 0) {
        foreach ($parameters as $row) {
            if ((int)$row['id'] === $editParameterId) {
                $editingParameter = $row;
                break;
            }
        }
    }

    $editingType = null;
    if ($editTypeId > 0) {
        foreach ($types as $row) {
            if ((int)$row['id'] === $editTypeId) {
                $editingType = $row;
                break;
            }
        }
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
                    <a href="view_station.php" class="flex items-center gap-2 hover:text-gray-900">Stations</a>
                    <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                    <a href="setup_location.php?station_id=<?php echo $station_id; ?>" class="flex items-center gap-2 hover:text-gray-900">Setup Location</a>
                    <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                    <span class="text-gray-900 font-medium">Manpower Log Setup</span>
                </div>

                <div class="mb-8">
                    <h1 class="text-3xl font-bold text-gray-900">Manpower Log Setup</h1>
                    <p class="text-gray-600 mt-2">Configure shifts, manpower types, and mappings for <strong><?php echo htmlspecialchars($station['station_name']); ?></strong></p>
                </div>

                <?php if (!empty($message)): ?>
                    <div class="mb-6 p-4 bg-green-100 border border-green-400 text-green-700 rounded-lg">✓ <?php echo htmlspecialchars($message); ?></div>
                <?php endif; ?>

                <?php if (!empty($error)): ?>
                    <div class="mb-6 p-4 bg-red-100 border border-red-400 text-red-700 rounded-lg">✗ <?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>

                <div class="grid grid-cols-3 gap-8">
                    <div class="col-span-2 space-y-8">
                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                            <h2 class="text-xl font-bold text-gray-900 mb-6"><?php echo $editingParameter ? 'Edit Manpower Parameter' : 'Add Manpower Parameter'; ?></h2>
                            <form method="POST" class="space-y-4">
                                <input type="hidden" name="action" value="<?php echo $editingParameter ? 'edit_parameter' : 'add_parameter'; ?>">
                                <?php if ($editingParameter): ?><input type="hidden" name="parameter_id" value="<?php echo (int)$editingParameter['id']; ?>"><?php endif; ?>
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <div>
                                        <label class="block text-sm font-bold text-gray-700 mb-2">Parameter Name</label>
                                        <input type="text" name="parameter_name" value="<?php echo htmlspecialchars((string)($editingParameter['parameter_name'] ?? '')); ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg" placeholder="e.g. Provided by Contractor">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-bold text-gray-700 mb-2">Parameter Code</label>
                                        <input type="text" name="parameter_code" value="<?php echo htmlspecialchars((string)($editingParameter['parameter_code'] ?? '')); ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg" placeholder="e.g. PROVIDED">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-bold text-gray-700 mb-2">Display Order</label>
                                        <input type="number" min="0" name="display_order" value="<?php echo htmlspecialchars((string)($editingParameter['display_order'] ?? '0')); ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
                                    </div>
                                </div>
                                <div class="flex gap-4 pt-4">
                                    <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium"><?php echo $editingParameter ? 'Update Parameter' : 'Add Parameter'; ?></button>
                                    <?php if ($editingParameter): ?><a href="setup_manpower.php?station_id=<?php echo $station_id; ?>" class="px-6 py-2 bg-gray-300 text-gray-800 rounded-lg hover:bg-gray-400 font-medium">Cancel Edit</a><?php endif; ?>
                                </div>
                            </form>
                        </div>

                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                            <h2 class="text-xl font-bold text-gray-900 mb-6"><?php echo $editingType ? 'Edit Manpower Type' : 'Add Manpower Type'; ?></h2>
                            <form method="POST" class="space-y-4">
                                <input type="hidden" name="action" value="<?php echo $editingType ? 'edit_type' : 'add_type'; ?>">
                                <?php if ($editingType): ?><input type="hidden" name="type_id" value="<?php echo (int)$editingType['id']; ?>"><?php endif; ?>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-sm font-bold text-gray-700 mb-2">Type Name</label>
                                        <input type="text" name="type_name" value="<?php echo htmlspecialchars((string)($editingType['type_name'] ?? '')); ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg" placeholder="e.g. Supervisor">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-bold text-gray-700 mb-2">Status</label>
                                        <select name="is_active" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
                                            <option value="1" <?php echo ((string)($editingType['is_active'] ?? '1') === '1') ? 'selected' : ''; ?>>Active</option>
                                            <option value="0" <?php echo ((string)($editingType['is_active'] ?? '1') === '0') ? 'selected' : ''; ?>>Inactive</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="flex gap-4 pt-4">
                                    <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium"><?php echo $editingType ? 'Update Type' : 'Add Type'; ?></button>
                                    <?php if ($editingType): ?><a href="setup_manpower.php?station_id=<?php echo $station_id; ?>" class="px-6 py-2 bg-gray-300 text-gray-800 rounded-lg hover:bg-gray-400 font-medium">Cancel Edit</a><?php endif; ?>
                                </div>
                            </form>
                        </div>

                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                            <h2 class="text-xl font-bold text-gray-900 mb-6">Add Shift</h2>
                            <form method="POST" class="space-y-4">
                                <input type="hidden" name="action" value="add_shift">
                                <div>
                                    <label class="block text-sm font-bold text-gray-700 mb-2">Shift Name</label>
                                    <input type="text" name="shift_name" placeholder="e.g. Shift 1" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
                                </div>
                                <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">Add Shift</button>
                            </form>
                        </div>

                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                            <h2 class="text-xl font-bold text-gray-900 mb-6">Map Manpower Types to Shifts</h2>
                            <?php if (!empty($shifts)): ?>
                                <form method="POST" class="space-y-6">
                                    <input type="hidden" name="action" value="save_mappings">
                                    <div class="space-y-6">
                                        <?php foreach ($shifts as $idx => $shift): ?>
                                            <?php $shiftId = (int)$shift['id']; ?>
                                            <div class="border border-gray-200 rounded-lg p-5 bg-gray-50">
                                                <div class="flex items-center justify-between mb-4">
                                                    <div>
                                                        <p class="text-sm text-gray-500">Shift <?php echo $idx + 1; ?></p>
                                                        <h3 class="text-lg font-semibold text-gray-900"><?php echo htmlspecialchars($shift['shift_name']); ?></h3>
                                                    </div>
                                                    <span class="text-xs px-3 py-1 rounded-full bg-blue-100 text-blue-700"><?php echo count($shiftTypeMap[$shiftId] ?? []); ?> mapped</span>
                                                </div>
                                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                                    <?php foreach ($types as $type): ?>
                                                        <?php $typeId = (int)$type['id']; ?>
                                                        <label class="flex items-start gap-3 p-3 bg-white border border-gray-200 rounded-lg hover:bg-blue-50 cursor-pointer">
                                                            <input type="checkbox" name="shift_types[<?php echo $shiftId; ?>][]" value="<?php echo $typeId; ?>" <?php echo in_array($typeId, $shiftTypeMap[$shiftId] ?? [], true) ? 'checked' : ''; ?> class="mt-1 w-4 h-4 text-blue-600 rounded">
                                                            <span class="text-sm text-gray-700">
                                                                <span class="block font-medium text-gray-900"><?php echo htmlspecialchars($type['type_name']); ?></span>
                                                                <span class="block text-xs text-gray-500">Status: <?php echo ((int)$type['is_active'] === 1) ? 'Active' : 'Inactive'; ?></span>
                                                            </span>
                                                        </label>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="pt-4 border-t border-gray-200">
                                        <button type="submit" class="px-6 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 font-medium">Save Shift-Type Mappings</button>
                                    </div>
                                </form>
                            <?php else: ?>
                                <p class="text-gray-500 text-sm">No manpower shifts configured yet. Add a shift first.</p>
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
                                    <select name="source_station_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white text-gray-900">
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
                                <button type="submit" class="w-full px-4 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700 font-medium">Copy Shifts and Mappings</button>
                            </form>
                            <p class="text-xs text-gray-500 mt-3">This replaces the current station's manpower shift and type mappings with selected source station setup.</p>
                        </div>

                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                            <h2 class="text-lg font-bold text-gray-900 mb-6">Current Shifts</h2>
                            <?php if (!empty($shifts)): ?>
                                <div class="space-y-3">
                                    <?php foreach ($shifts as $idx => $shift): ?>
                                        <div class="p-4 bg-gray-50 border border-gray-200 rounded-lg">
                                            <p class="font-semibold text-gray-900">Shift <?php echo $idx + 1; ?>: <?php echo htmlspecialchars($shift['shift_name']); ?></p>
                                            <p class="text-xs text-gray-600"><?php echo count($shiftTypeMap[(int)$shift['id']] ?? []); ?> type(s) mapped</p>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-gray-500 text-sm">No shifts configured yet.</p>
                            <?php endif; ?>
                        </div>

                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                            <h2 class="text-lg font-bold text-gray-900 mb-6">Manpower Types</h2>
                            <?php if (!empty($types)): ?>
                                <div class="space-y-3">
                                    <?php foreach ($types as $type): ?>
                                        <div class="p-4 bg-gray-50 border border-gray-200 rounded-lg">
                                            <div class="flex items-start justify-between gap-4">
                                                <div class="min-w-0">
                                                    <p class="font-semibold text-gray-900 break-words"><?php echo htmlspecialchars($type['type_name']); ?></p>
                                                    <p class="text-xs text-gray-600 mt-1">Status: <?php echo ((int)$type['is_active'] === 1) ? 'Active' : 'Inactive'; ?></p>
                                                </div>
                                                <a href="setup_manpower.php?station_id=<?php echo $station_id; ?>&edit_type_id=<?php echo (int)$type['id']; ?>" class="px-3 py-1 text-sm bg-blue-600 text-white rounded hover:bg-blue-700">Edit</a>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-gray-500 text-sm">No manpower types found.</p>
                            <?php endif; ?>
                        </div>

                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                            <h2 class="text-lg font-bold text-gray-900 mb-6">Manpower Parameters</h2>
                            <?php if (!empty($parameters)): ?>
                                <div class="space-y-3">
                                    <?php foreach ($parameters as $param): ?>
                                        <div class="p-4 bg-gray-50 border border-gray-200 rounded-lg">
                                            <div class="flex items-start justify-between gap-4">
                                                <div class="min-w-0">
                                                    <p class="font-semibold text-gray-900 break-words"><?php echo htmlspecialchars($param['parameter_name']); ?></p>
                                                    <p class="text-xs text-gray-600 mt-1">Code: <?php echo htmlspecialchars((string)($param['parameter_code'] ?? '')); ?> | Order: <?php echo (int)($param['display_order'] ?? 0); ?></p>
                                                </div>
                                                <a href="setup_manpower.php?station_id=<?php echo $station_id; ?>&edit_param_id=<?php echo (int)$param['id']; ?>" class="px-3 py-1 text-sm bg-blue-600 text-white rounded hover:bg-blue-700">Edit</a>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-gray-500 text-sm">No manpower parameters found.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

</body>
</html>