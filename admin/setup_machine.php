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

$editShiftId = isset($_GET['edit_shift_id']) ? (int)$_GET['edit_shift_id'] : 0;
$editMachineId = isset($_GET['edit_machine_id']) ? (int)$_GET['edit_machine_id'] : 0;
$editingShift = null;
$editingMachine = null;

function loadMachineShifts(mysqli $conn, int $station_id): array
{
    $rows = [];
    $stmt = $conn->prepare('SELECT id, shift_name FROM pmc_machine_shift WHERE station_id = ? ORDER BY id ASC');
    $stmt->bind_param('i', $station_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

function loadMachineParameters(mysqli $conn, int $station_id): array
{
    $rows = [];
    $stmt = $conn->prepare('SELECT id, machine_no, machine_name, is_active FROM pmc_machine_parameters WHERE station_id = ? ORDER BY machine_no ASC, id ASC');
    $stmt->bind_param('i', $station_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

function loadMachinePenaltyType(mysqli $conn, int $station_id): ?string
{
    $stmt = $conn->prepare('SELECT penalty_type FROM pmc_machine_penalty_type WHERE station_id = ? LIMIT 1');
    if (!$stmt) return null;
    $stmt->bind_param('i', $station_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ? $row['penalty_type'] : null;
}

$shifts = loadMachineShifts($conn, $station_id);
$machines = loadMachineParameters($conn, $station_id);
$penaltyType = loadMachinePenaltyType($conn, $station_id);

if ($editShiftId > 0) {
    foreach ($shifts as $row) {
        if ((int)$row['id'] === $editShiftId) {
            $editingShift = $row;
            break;
        }
    }
}

if ($editMachineId > 0) {
    foreach ($machines as $row) {
        if ((int)$row['id'] === $editMachineId) {
            $editingMachine = $row;
            break;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = (string)$_POST['action'];

    if ($action === 'save_penalty_type') {
        $selected = trim((string)($_POST['penalty_type'] ?? ''));
        if ($selected !== 'floating' && $selected !== 'non_floating') {
            $error = 'Invalid penalty type selected.';
        } else {
            $check = $conn->prepare('SELECT station_id FROM pmc_machine_penalty_type WHERE station_id = ? LIMIT 1');
            if (!$check) {
                $error = 'Database error: ' . $conn->error;
            } else {
                $check->bind_param('i', $station_id);
                $check->execute();
                $res = $check->get_result();
                $exists = $res && $res->fetch_assoc();
                $check->close();

                if ($exists) {
                    $upd = $conn->prepare('UPDATE pmc_machine_penalty_type SET penalty_type = ? WHERE station_id = ?');
                    if (!$upd) {
                        $error = 'Unable to prepare update: ' . $conn->error;
                    } else {
                        $upd->bind_param('si', $selected, $station_id);
                        if ($upd->execute()) {
                            $message = 'Penalty type updated.';
                        } else {
                            $error = 'Failed to update penalty type: ' . $upd->error;
                        }
                        $upd->close();
                    }
                } else {
                    $ins = $conn->prepare('INSERT INTO pmc_machine_penalty_type (station_id, penalty_type) VALUES (?, ?)');
                    if (!$ins) {
                        $error = 'Unable to prepare insert: ' . $conn->error;
                    } else {
                        $ins->bind_param('is', $station_id, $selected);
                        if ($ins->execute()) {
                            $message = 'Penalty type saved.';
                        } else {
                            $error = 'Failed to save penalty type: ' . $ins->error;
                        }
                        $ins->close();
                    }
                }
            }
        }
    }

    if ($action === 'add_shift' || $action === 'edit_shift') {
        $shift_name = trim((string)($_POST['shift_name'] ?? ''));
        $shift_id = isset($_POST['shift_id']) ? (int)$_POST['shift_id'] : 0;

        if ($shift_name === '') {
            $error = 'Please enter shift name.';
        } elseif ($action === 'edit_shift' && $shift_id <= 0) {
            $error = 'Invalid shift selected for editing.';
        } else {
            if ($action === 'add_shift') {
                $ins = $conn->prepare('INSERT INTO pmc_machine_shift (station_id, shift_name) VALUES (?, ?)');
                if (!$ins) {
                    $error = 'Unable to prepare shift insert statement: ' . $conn->error;
                } else {
                    $ins->bind_param('is', $station_id, $shift_name);
                    if ($ins->execute()) {
                        $message = 'Machine shift added successfully.';
                    } else {
                        $error = 'Failed to add machine shift: ' . $ins->error;
                    }
                    $ins->close();
                }
            } else {
                $upd = $conn->prepare('UPDATE pmc_machine_shift SET shift_name = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND station_id = ?');
                if (!$upd) {
                    $error = 'Unable to prepare shift update statement: ' . $conn->error;
                } else {
                    $upd->bind_param('sii', $shift_name, $shift_id, $station_id);
                    if ($upd->execute()) {
                        $message = 'Machine shift updated successfully.';
                    } else {
                        $error = 'Failed to update machine shift: ' . $upd->error;
                    }
                    $upd->close();
                }
            }
        }
    }

    if ($action === 'add_machine' || $action === 'edit_machine') {
        $machine_no = trim((string)($_POST['machine_no'] ?? ''));
        $machine_name = trim((string)($_POST['machine_name'] ?? ''));
        $is_active = isset($_POST['is_active']) && (int)$_POST['is_active'] === 0 ? 0 : 1;
        $machine_id = isset($_POST['machine_id']) ? (int)$_POST['machine_id'] : 0;

        if ($machine_no === '' || $machine_name === '') {
            $error = 'Please enter machine number and machine name.';
        } elseif ($action === 'edit_machine' && $machine_id <= 0) {
            $error = 'Invalid machine selected for editing.';
        } else {
            if ($action === 'add_machine') {
                $ins = $conn->prepare('INSERT INTO pmc_machine_parameters (station_id, machine_no, machine_name, is_active) VALUES (?, ?, ?, ?)');
                if (!$ins) {
                    $error = 'Unable to prepare machine insert statement: ' . $conn->error;
                } else {
                    $ins->bind_param('issi', $station_id, $machine_no, $machine_name, $is_active);
                    if ($ins->execute()) {
                        $message = 'Machine parameter added successfully.';
                    } else {
                        $error = 'Failed to add machine parameter: ' . $ins->error;
                    }
                    $ins->close();
                }
            } else {
                $upd = $conn->prepare('UPDATE pmc_machine_parameters SET machine_no = ?, machine_name = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND station_id = ?');
                if (!$upd) {
                    $error = 'Unable to prepare machine update statement: ' . $conn->error;
                } else {
                    $upd->bind_param('ssiii', $machine_no, $machine_name, $is_active, $machine_id, $station_id);
                    if ($upd->execute()) {
                        $message = 'Machine parameter updated successfully.';
                    } else {
                        $error = 'Failed to update machine parameter: ' . $upd->error;
                    }
                    $upd->close();
                }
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
                $sourceShifts = loadMachineShifts($conn, $source_station_id);
                $sourceMachines = loadMachineParameters($conn, $source_station_id);

                if (empty($sourceShifts) && empty($sourceMachines)) {
                    $error = 'Source station has no machine setup to copy.';
                } else {
                    $conn->begin_transaction();
                    try {
                        $delShifts = $conn->prepare('DELETE FROM pmc_machine_shift WHERE station_id = ?');
                        if (!$delShifts) {
                            throw new Exception('Unable to prepare shift clear statement: ' . $conn->error);
                        }
                        $delShifts->bind_param('i', $station_id);
                        if (!$delShifts->execute()) {
                            throw new Exception('Unable to clear current shifts: ' . $delShifts->error);
                        }
                        $delShifts->close();

                        $delMachines = $conn->prepare('DELETE FROM pmc_machine_parameters WHERE station_id = ?');
                        if (!$delMachines) {
                            throw new Exception('Unable to prepare machine clear statement: ' . $conn->error);
                        }
                        $delMachines->bind_param('i', $station_id);
                        if (!$delMachines->execute()) {
                            throw new Exception('Unable to clear current machines: ' . $delMachines->error);
                        }
                        $delMachines->close();

                        if (!empty($sourceShifts)) {
                            $insShift = $conn->prepare('INSERT INTO pmc_machine_shift (station_id, shift_name) VALUES (?, ?)');
                            if (!$insShift) {
                                throw new Exception('Unable to prepare shift copy statement: ' . $conn->error);
                            }
                            foreach ($sourceShifts as $row) {
                                $shiftName = trim((string)($row['shift_name'] ?? ''));
                                if ($shiftName === '') {
                                    continue;
                                }
                                $insShift->bind_param('is', $station_id, $shiftName);
                                if (!$insShift->execute()) {
                                    throw new Exception('Failed to copy shift: ' . $insShift->error);
                                }
                            }
                            $insShift->close();
                        }

                        if (!empty($sourceMachines)) {
                            $insMachine = $conn->prepare('INSERT INTO pmc_machine_parameters (station_id, machine_no, machine_name, is_active) VALUES (?, ?, ?, ?)');
                            if (!$insMachine) {
                                throw new Exception('Unable to prepare machine copy statement: ' . $conn->error);
                            }
                            foreach ($sourceMachines as $row) {
                                $machineNo = trim((string)($row['machine_no'] ?? ''));
                                $machineName = trim((string)($row['machine_name'] ?? ''));
                                $active = isset($row['is_active']) ? (int)$row['is_active'] : 1;
                                if ($machineNo === '' || $machineName === '') {
                                    continue;
                                }
                                $insMachine->bind_param('issi', $station_id, $machineNo, $machineName, $active);
                                if (!$insMachine->execute()) {
                                    throw new Exception('Failed to copy machine: ' . $insMachine->error);
                                }
                            }
                            $insMachine->close();
                        }

                        // copy penalty type setting from source station
                        $srcPenaltyStmt = $conn->prepare('SELECT penalty_type FROM pmc_machine_penalty_type WHERE station_id = ? LIMIT 1');
                        if (!$srcPenaltyStmt) {
                            throw new Exception('Unable to prepare penalty select statement: ' . $conn->error);
                        }
                        $srcPenaltyStmt->bind_param('i', $source_station_id);
                        $srcPenaltyStmt->execute();
                        $srcPenaltyRes = $srcPenaltyStmt->get_result();
                        $srcPenaltyRow = $srcPenaltyRes ? $srcPenaltyRes->fetch_assoc() : null;
                        $srcPenaltyStmt->close();

                        // clear any existing penalty for target
                        $delPen = $conn->prepare('DELETE FROM pmc_machine_penalty_type WHERE station_id = ?');
                        if (!$delPen) {
                            throw new Exception('Unable to prepare penalty clear statement: ' . $conn->error);
                        }
                        $delPen->bind_param('i', $station_id);
                        if (!$delPen->execute()) {
                            throw new Exception('Unable to clear current penalty type: ' . $delPen->error);
                        }
                        $delPen->close();

                        if ($srcPenaltyRow && !empty($srcPenaltyRow['penalty_type'])) {
                            $insPen = $conn->prepare('INSERT INTO pmc_machine_penalty_type (station_id, penalty_type) VALUES (?, ?)');
                            if (!$insPen) {
                                throw new Exception('Unable to prepare penalty insert statement: ' . $conn->error);
                            }
                            $pen = $srcPenaltyRow['penalty_type'];
                            $insPen->bind_param('is', $station_id, $pen);
                            if (!$insPen->execute()) {
                                throw new Exception('Failed to copy penalty type: ' . $insPen->error);
                            }
                            $insPen->close();
                        }

                        $conn->commit();
                        $message = 'Machine setup copied successfully from ' . $sourceStation['station_name'] . '.';
                    } catch (Throwable $e) {
                        $conn->rollback();
                        $error = 'Error copying machine setup: ' . $e->getMessage();
                    }
                }
            }
        }
    }

    $shifts = loadMachineShifts($conn, $station_id);
    $machines = loadMachineParameters($conn, $station_id);
    $penaltyType = loadMachinePenaltyType($conn, $station_id);

    $editingShift = null;
    if ($editShiftId > 0) {
        foreach ($shifts as $row) {
            if ((int)$row['id'] === $editShiftId) {
                $editingShift = $row;
                break;
            }
        }
    }

    $editingMachine = null;
    if ($editMachineId > 0) {
        foreach ($machines as $row) {
            if ((int)$row['id'] === $editMachineId) {
                $editingMachine = $row;
                break;
            }
        }
    }
}

// Fetch autocomplete suggestions from database
$machineNoSuggestions = [];
$machineNameSuggestions = [];

$res = $conn->query("SELECT DISTINCT machine_no FROM pmc_machine_parameters WHERE machine_no IS NOT NULL AND machine_no != '' ORDER BY machine_no ASC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $machineNoSuggestions[] = $row['machine_no'];
    }
}

$res = $conn->query("SELECT DISTINCT machine_name FROM pmc_machine_parameters WHERE machine_name IS NOT NULL AND machine_name != '' ORDER BY machine_name ASC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $machineNameSuggestions[] = $row['machine_name'];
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
                    <a href="view_station.php" class="hover:text-gray-900">Stations</a>
                    <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                    <a href="setup_location.php?station_id=<?php echo $station_id; ?>" class="hover:text-gray-900">Setup Location</a>
                    <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                    <span class="text-gray-900 font-medium">Daily Machine Report Setup</span>
                </div>

                <div class="mb-8">
                    <h1 class="text-3xl font-bold text-gray-900">Daily Machine Report Setup</h1>
                    <p class="text-gray-600 mt-2">Configure shifts and machines for <strong><?php echo htmlspecialchars($station['station_name']); ?></strong></p>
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
                            <h2 class="text-xl font-bold text-gray-900 mb-6"><?php echo $editingShift ? 'Edit Shift' : 'Add Shift'; ?></h2>
                            <form method="POST" class="space-y-4">
                                <input type="hidden" name="action" value="<?php echo $editingShift ? 'edit_shift' : 'add_shift'; ?>">
                                <?php if ($editingShift): ?><input type="hidden" name="shift_id" value="<?php echo (int)$editingShift['id']; ?>"><?php endif; ?>
                                <div>
                                    <label class="block text-sm font-bold text-gray-700 mb-2">Shift Name</label>
                                    <input type="text" name="shift_name" value="<?php echo htmlspecialchars((string)($editingShift['shift_name'] ?? '')); ?>" placeholder="e.g. Shift 1" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
                                </div>
                                <div class="flex gap-4 pt-4">
                                    <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium"><?php echo $editingShift ? 'Update Shift' : 'Add Shift'; ?></button>
                                    <?php if ($editingShift): ?><a href="setup_machine.php?station_id=<?php echo $station_id; ?>" class="px-6 py-2 bg-gray-300 text-gray-800 rounded-lg hover:bg-gray-400 font-medium">Cancel Edit</a><?php endif; ?>
                                </div>
                            </form>
                        </div>

                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                            <h2 class="text-xl font-bold text-gray-900 mb-6"><?php echo $editingMachine ? 'Edit Machine Parameter' : 'Add Machine Parameter'; ?></h2>
                            <form method="POST" class="space-y-4">
                                <input type="hidden" name="action" value="<?php echo $editingMachine ? 'edit_machine' : 'add_machine'; ?>">
                                <?php if ($editingMachine): ?><input type="hidden" name="machine_id" value="<?php echo (int)$editingMachine['id']; ?>"><?php endif; ?>

                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <div>
                                        <label class="block text-sm font-bold text-gray-700 mb-2">Machine No</label>
                                        <input type="text" name="machine_no" value="<?php echo htmlspecialchars((string)($editingMachine['machine_no'] ?? '')); ?>" list="machine_no_suggestions" class="w-full px-4 py-2 border border-gray-300 rounded-lg" placeholder="e.g. M-01" autocomplete="off">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-bold text-gray-700 mb-2">Machine Name</label>
                                        <input type="text" name="machine_name" value="<?php echo htmlspecialchars((string)($editingMachine['machine_name'] ?? '')); ?>" list="machine_name_suggestions" class="w-full px-4 py-2 border border-gray-300 rounded-lg" placeholder="e.g. Scrubber Machine" autocomplete="off">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-bold text-gray-700 mb-2">Status</label>
                                        <select name="is_active" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
                                            <option value="1" <?php echo ((string)($editingMachine['is_active'] ?? '1') === '1') ? 'selected' : ''; ?>>Active</option>
                                            <option value="0" <?php echo ((string)($editingMachine['is_active'] ?? '1') === '0') ? 'selected' : ''; ?>>Inactive</option>
                                        </select>
                                    </div>
                                </div>

                                <!-- Datalists for Autocomplete Suggestions -->
                                <datalist id="machine_no_suggestions">
                                    <?php foreach ($machineNoSuggestions as $no): ?>
                                        <option value="<?php echo htmlspecialchars($no); ?>">
                                    <?php endforeach; ?>
                                </datalist>

                                <datalist id="machine_name_suggestions">
                                    <?php foreach ($machineNameSuggestions as $name): ?>
                                        <option value="<?php echo htmlspecialchars($name); ?>">
                                    <?php endforeach; ?>
                                </datalist>

                                <div class="flex gap-4 pt-4">
                                    <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium"><?php echo $editingMachine ? 'Update Machine' : 'Add Machine'; ?></button>
                                    <?php if ($editingMachine): ?><a href="setup_machine.php?station_id=<?php echo $station_id; ?>" class="px-6 py-2 bg-gray-300 text-gray-800 rounded-lg hover:bg-gray-400 font-medium">Cancel Edit</a><?php endif; ?>
                                </div>
                            </form>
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
                                <button type="submit" class="w-full px-4 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700 font-medium">Copy Shifts and Machines</button>
                            </form>
                            <p class="text-xs text-gray-500 mt-3">This replaces the current station machine shifts and machine parameters with selected source station setup.</p>
                        </div>

                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8 mt-6">
                            <h2 class="text-xl font-bold text-gray-900 mb-6">Penalty Type</h2>
                            <form method="POST" class="space-y-4">
                                <input type="hidden" name="action" value="save_penalty_type">
                                <div>
                                    <label class="block text-sm font-bold text-gray-700 mb-2">Penalty Type</label>
                                    <select name="penalty_type" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
                                        <option value="non_floating" <?php echo ($penaltyType !== 'floating') ? 'selected' : ''; ?>>Non Floating</option>
                                        <option value="floating" <?php echo ($penaltyType === 'floating') ? 'selected' : ''; ?>>Floating</option>
                                    </select>
                                </div>
                                <button type="submit" class="w-full px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 font-medium">Save Penalty Type</button>
                            </form>
                            <p class="text-xs text-gray-500 mt-3">Penalty type controls how machine penalties are calculated.</p>
                        </div>

                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                            <h2 class="text-lg font-bold text-gray-900 mb-6">Current Shifts</h2>
                            <?php if (!empty($shifts)): ?>
                                <div class="space-y-3">
                                    <?php foreach ($shifts as $idx => $shift): ?>
                                        <div class="p-4 bg-gray-50 border border-gray-200 rounded-lg">
                                            <div class="flex items-start justify-between gap-4">
                                                <div>
                                                    <p class="font-semibold text-gray-900">Shift <?php echo $idx + 1; ?>: <?php echo htmlspecialchars($shift['shift_name']); ?></p>
                                                </div>
                                                <a href="setup_machine.php?station_id=<?php echo $station_id; ?>&edit_shift_id=<?php echo (int)$shift['id']; ?>" class="px-3 py-1 text-sm bg-blue-600 text-white rounded hover:bg-blue-700">Edit</a>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-gray-500 text-sm">No machine shifts configured yet.</p>
                            <?php endif; ?>
                        </div>

                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
                            <h2 class="text-lg font-bold text-gray-900 mb-6">Machine Parameters</h2>
                            <?php if (!empty($machines)): ?>
                                <div class="space-y-3">
                                    <?php foreach ($machines as $machine): ?>
                                        <div class="p-4 bg-gray-50 border border-gray-200 rounded-lg">
                                            <div class="flex items-start justify-between gap-4">
                                                <div class="min-w-0">
                                                    <p class="font-semibold text-gray-900 break-words"><?php echo htmlspecialchars($machine['machine_no']); ?> - <?php echo htmlspecialchars($machine['machine_name']); ?></p>
                                                    <p class="text-xs text-gray-600 mt-1">Status: <?php echo ((int)$machine['is_active'] === 1) ? 'Active' : 'Inactive'; ?></p>
                                                </div>
                                                <a href="setup_machine.php?station_id=<?php echo $station_id; ?>&edit_machine_id=<?php echo (int)$machine['id']; ?>" class="px-3 py-1 text-sm bg-blue-600 text-white rounded hover:bg-blue-700">Edit</a>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-gray-500 text-sm">No machine parameters found.</p>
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