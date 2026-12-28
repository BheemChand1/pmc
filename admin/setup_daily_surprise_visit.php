<?php
session_start();
include 'include/config.php';

$station_id = isset($_GET['station_id']) ? (int)$_GET['station_id'] : 0;

if ($station_id <= 0) {
    header("Location: setup_location.php?error=Invalid station ID");
    exit();
}

// Fetch station details
$stmt = $conn->prepare("SELECT station_id, station_name FROM pmc_station WHERE station_id = ?");
$stmt->bind_param('i', $station_id);
$stmt->execute();
$station = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$station) {
    header("Location: setup_location.php?error=Station not found");
    exit();
}

// Handle Delete Parameter
if (isset($_GET['delete_param_id'])) {
    $delete_param_id = (int)$_GET['delete_param_id'];
    
    // Delete sub-parameters first
    $del = $conn->prepare("DELETE FROM pmc_surprise_sub_parameter WHERE parameter_id = ? AND station_id = ?");
    $del->bind_param('ii', $delete_param_id, $station_id);
    $del->execute();
    $del->close();
    
    // Delete parameter
    $del = $conn->prepare("DELETE FROM pmc_surprise_parameter WHERE id = ? AND station_id = ?");
    $del->bind_param('ii', $delete_param_id, $station_id);
    if ($del->execute()) {
        $_SESSION['message'] = "Parameter deleted successfully!";
    } else {
        $_SESSION['error'] = "Failed to delete parameter.";
    }
    $del->close();
    
    header("Location: setup_daily_surprise_visit.php?station_id={$station_id}");
    exit();
}

// Handle Delete Sub-Parameter
if (isset($_GET['delete_sub_param_id'])) {
    $delete_sub_param_id = (int)$_GET['delete_sub_param_id'];
    $parent_param_id = isset($_GET['parent_param_id']) ? (int)$_GET['parent_param_id'] : 0;
    
    $del = $conn->prepare("DELETE FROM pmc_surprise_sub_parameter WHERE id = ? AND station_id = ?");
    $del->bind_param('ii', $delete_sub_param_id, $station_id);
    if ($del->execute()) {
        $_SESSION['message'] = "Sub-parameter deleted successfully!";
    } else {
        $_SESSION['error'] = "Failed to delete sub-parameter.";
    }
    $del->close();
    
    header("Location: setup_daily_surprise_visit.php?station_id={$station_id}&open_param_id={$parent_param_id}");
    exit();
}

// Handle Copy Parameters
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'copy_parameters') {
    $target_station_id = isset($_POST['target_station_id']) ? (int)$_POST['target_station_id'] : 0;
    $source_station_id = isset($_POST['source_station_id']) ? (int)$_POST['source_station_id'] : 0;
    
    $error = '';
    $message = '';
    
    if ($source_station_id <= 0 || $source_station_id === $station_id) {
        $error = "Please select a valid source station.";
    } else {
        // First, validate that source station has parameters
        $check_stmt = $conn->prepare("SELECT COUNT(*) as param_count FROM pmc_surprise_parameter WHERE station_id = ?");
        $check_stmt->bind_param('i', $source_station_id);
        $check_stmt->execute();
        $check_res = $check_stmt->get_result()->fetch_assoc();
        $check_stmt->close();
        
        if ($check_res['param_count'] == 0) {
            // Get station name for better error message
            $station_stmt = $conn->prepare("SELECT station_name FROM pmc_station WHERE station_id = ?");
            $station_stmt->bind_param('i', $source_station_id);
            $station_stmt->execute();
            $station_info = $station_stmt->get_result()->fetch_assoc();
            $station_stmt->close();
            $source_name = $station_info['station_name'] ?? 'Unknown Station';
            $error = "The source station '{$source_name}' (ID: {$source_station_id}) has no parameters to copy.";
        } else {
            $copy_failed = false;

            try {
                // Start transaction
                $conn->begin_transaction();
                
                // FIRST: Copy parameters from source to current station
                $stmt = $conn->prepare("SELECT id, parameter_name FROM pmc_surprise_parameter WHERE station_id = ?");
                $stmt->bind_param('i', $source_station_id);
                $stmt->execute();
                $res = $stmt->get_result();
                
                $param_mapping = [];
                while ($r = $res->fetch_assoc()) {
                    // Insert new parameter for current station
                    $ins = $conn->prepare("INSERT INTO pmc_surprise_parameter (parameter_name, station_id) VALUES (?, ?)");
                    $ins->bind_param('si', $r['parameter_name'], $station_id);
                    if (!$ins->execute()) {
                        $copy_failed = true;
                        $error = "Error copying parameter '" . $r['parameter_name'] . "': " . $ins->error;
                        $ins->close();
                        break;
                    }
                    $new_param_id = $conn->insert_id;
                    $param_mapping[$r['id']] = $new_param_id;
                    $ins->close();
                }
                $stmt->close();
                
                if (!$copy_failed) {
                    // SECOND: Copy sub-parameters
                    $stmt = $conn->prepare("SELECT name, choice_1, choice_2, parameter_id FROM pmc_surprise_sub_parameter WHERE station_id = ?");
                    $stmt->bind_param('i', $source_station_id);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    
                    $copy_count = 0;
                    while ($r = $res->fetch_assoc()) {
                        if (!isset($param_mapping[$r['parameter_id']])) {
                            $copy_failed = true;
                            $error = "Parameter mapping error for parameter ID: " . $r['parameter_id'];
                            break;
                        }
                        $new_param_id = $param_mapping[$r['parameter_id']];
                        $ins = $conn->prepare("INSERT INTO pmc_surprise_sub_parameter (name, choice_1, choice_2, parameter_id, station_id) VALUES (?, ?, ?, ?, ?)");
                        $ins->bind_param('sssii', $r['name'], $r['choice_1'], $r['choice_2'], $new_param_id, $station_id);
                        if (!$ins->execute()) {
                            $copy_failed = true;
                            $error = "Error copying sub-parameter '" . $r['name'] . "': " . $ins->error;
                            $ins->close();
                            break;
                        }
                        $copy_count++;
                        $ins->close();
                    }
                    $stmt->close();
                }
                
                if ($copy_failed) {
                    $conn->rollback();
                } else {
                    $conn->commit();
                    $message = "All parameters copied successfully! (" . count($param_mapping) . " parameters, $copy_count sub-parameters copied to " . htmlspecialchars($station['station_name']) . ")";
                }
            } catch (Exception $e) {
                $conn->rollback();
                $error = "Error copying parameters: " . $e->getMessage();
            }
        }
    }
    
    if ($error) {
        $_SESSION['error'] = $error;
    }
    if ($message) {
        $_SESSION['message'] = $message;
    }
    header("Location: setup_daily_surprise_visit.php?station_id={$station_id}");
    exit();
}

// Handle Add Parameter
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_parameter') {
    $parameter_name = isset($_POST['parameter_name']) ? trim($_POST['parameter_name']) : '';
    
    if (!empty($parameter_name)) {
        $stmt = $conn->prepare("INSERT INTO pmc_surprise_parameter (parameter_name, station_id) VALUES (?, ?)");
        $stmt->bind_param('si', $parameter_name, $station_id);
        
        if ($stmt->execute()) {
            $_SESSION['message'] = "Parameter added successfully!";
        } else {
            $_SESSION['error'] = "Failed to add parameter: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $_SESSION['error'] = "Please enter a parameter name.";
    }
    header("Location: setup_daily_surprise_visit.php?station_id={$station_id}");
    exit();
}

// Handle Edit Parameter
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_parameter') {
    $param_id = isset($_POST['param_id']) ? (int)$_POST['param_id'] : 0;
    $parameter_name = isset($_POST['parameter_name']) ? trim($_POST['parameter_name']) : '';
    
    if ($param_id > 0 && !empty($parameter_name)) {
        $stmt = $conn->prepare("UPDATE pmc_surprise_parameter SET parameter_name = ? WHERE id = ? AND station_id = ?");
        $stmt->bind_param('sii', $parameter_name, $param_id, $station_id);
        if ($stmt->execute()) {
            $_SESSION['message'] = "Parameter updated successfully!";
        } else {
            $_SESSION['error'] = "Failed to update parameter: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $_SESSION['error'] = "Parameter name cannot be empty.";
    }
    header("Location: setup_daily_surprise_visit.php?station_id={$station_id}");
    exit();
}

// Handle Add Sub-Parameters
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_sub_parameters') {
    $parameter_id = isset($_POST['parameter_id']) ? (int)$_POST['parameter_id'] : 0;
    $sub_param_names = isset($_POST['sub_param_name']) ? $_POST['sub_param_name'] : [];
    $choice_1_list = isset($_POST['choice_1']) ? $_POST['choice_1'] : [];
    $choice_2_list = isset($_POST['choice_2']) ? $_POST['choice_2'] : [];
    
    if ($parameter_id > 0 && !empty($sub_param_names)) {
        $stmt = $conn->prepare("INSERT INTO pmc_surprise_sub_parameter (name, choice_1, choice_2, parameter_id, station_id) VALUES (?, ?, ?, ?, ?)");
        
        $insert_count = 0;
        for ($i = 0; $i < count($sub_param_names); $i++) {
            $name = trim($sub_param_names[$i]);
            $choice_1 = trim($choice_1_list[$i] ?? '');
            $choice_2 = trim($choice_2_list[$i] ?? '');
            
            if (!empty($name)) {
                $stmt->bind_param('sssii', $name, $choice_1, $choice_2, $parameter_id, $station_id);
                if ($stmt->execute()) {
                    $insert_count++;
                } else {
                    $_SESSION['error'] = "Error inserting row " . ($i + 1) . ": " . $stmt->error;
                    break;
                }
            }
        }
        $stmt->close();
        
        if ($insert_count > 0) {
            $_SESSION['message'] = "$insert_count sub-parameter(s) added successfully!";
        }
    } else {
        $_SESSION['error'] = "Please select a parameter and add at least one sub-parameter.";
    }
    header("Location: setup_daily_surprise_visit.php?station_id={$station_id}");
    exit();
}

// Handle Edit Sub-Parameter
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_sub_parameter') {
    $sub_param_id = isset($_POST['sub_param_id']) ? (int)$_POST['sub_param_id'] : 0;
    $parent_param_id = isset($_POST['parent_param_id']) ? (int)$_POST['parent_param_id'] : 0;
    $sub_param_name = isset($_POST['sub_param_name']) ? trim($_POST['sub_param_name']) : '';
    $choice_1 = isset($_POST['choice_1']) ? trim($_POST['choice_1']) : '';
    $choice_2 = isset($_POST['choice_2']) ? trim($_POST['choice_2']) : '';
    
    if ($sub_param_id > 0 && !empty($sub_param_name)) {
        $stmt = $conn->prepare("UPDATE pmc_surprise_sub_parameter SET name = ?, choice_1 = ?, choice_2 = ? WHERE id = ? AND station_id = ?");
        $stmt->bind_param('sssii', $sub_param_name, $choice_1, $choice_2, $sub_param_id, $station_id);
        if ($stmt->execute()) {
            $_SESSION['message'] = "Sub-parameter updated successfully!";
        } else {
            $_SESSION['error'] = "Failed to update sub-parameter: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $_SESSION['error'] = "Sub-parameter name cannot be empty.";
    }
    header("Location: setup_daily_surprise_visit.php?station_id={$station_id}&open_param_id={$parent_param_id}");
    exit();
}

// Get messages from session
$message = isset($_SESSION['message']) ? $_SESSION['message'] : '';
$error = isset($_SESSION['error']) ? $_SESSION['error'] : '';
unset($_SESSION['message']);
unset($_SESSION['error']);

// Fetch all parameters
$parameters = [];
$stmt = $conn->prepare("SELECT id, parameter_name FROM pmc_surprise_parameter WHERE station_id = ? ORDER BY id DESC");
$stmt->bind_param('i', $station_id);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    $parameters[] = $r;
}
$stmt->close();

// Fetch sub-parameters for display
$subParameters = [];
if (!empty($parameters)) {
    foreach ($parameters as $param) {
        $stmt = $conn->prepare("SELECT id, name, choice_1, choice_2, parameter_id FROM pmc_surprise_sub_parameter WHERE parameter_id = ? AND station_id = ? ORDER BY id");
        $stmt->bind_param('ii', $param['id'], $station_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $subParameters[$param['id']] = [];
        while ($r = $res->fetch_assoc()) {
            $subParameters[$param['id']][] = $r;
        }
        $stmt->close();
    }
}
?>

<?php
// Fetch suggestions for autocomplete
$subParamSuggestions = [];
$choice1Suggestions = [];
$choice2Suggestions = [];

// Fetch sub parameter names
$res = $conn->query("
    SELECT DISTINCT name 
    FROM pmc_surprise_sub_parameter 
    WHERE name IS NOT NULL 
    AND name != '' 
    ORDER BY name ASC
");

while ($row = $res->fetch_assoc()) {
    $subParamSuggestions[] = $row['name'];
}

// Fetch choice_1 suggestions
$res = $conn->query("
    SELECT DISTINCT choice_1 
    FROM pmc_surprise_sub_parameter 
    WHERE choice_1 IS NOT NULL 
    AND choice_1 != '' 
    ORDER BY choice_1 ASC
");

while ($row = $res->fetch_assoc()) {
    $choice1Suggestions[] = $row['choice_1'];
}

// Fetch choice_2 suggestions
$res = $conn->query("
    SELECT DISTINCT choice_2 
    FROM pmc_surprise_sub_parameter 
    WHERE choice_2 IS NOT NULL 
    AND choice_2 != '' 
    ORDER BY choice_2 ASC
");

while ($row = $res->fetch_assoc()) {
    $choice2Suggestions[] = $row['choice_2'];
}

include 'include/head.php';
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
                    <span class="text-gray-900 font-medium">Daily Surprise Visit Setup</span>
                </div>

                <!-- Header -->
                <div class="mb-8">
                    <h1 class="text-3xl font-bold text-gray-900">Daily Surprise Visit Setup</h1>
                    <p class="text-gray-600 mt-2">Configure parameters for <strong><?php echo htmlspecialchars($station['station_name']); ?></strong></p>
                </div>

                <?php if (!empty($message)): ?>
                    <div class="mb-6 p-4 bg-green-100 border border-green-400 text-green-700 rounded-lg">
                        ✓ <?php echo $message; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($error)): ?>
                    <div class="mb-6 p-4 bg-red-100 border border-red-400 text-red-700 rounded-lg">
                        ✗ <?php echo $error; ?>
                    </div>
                <?php endif; ?>

                <div class="grid grid-cols-3 gap-8">
                    <!-- Add Parameter Form -->
                    <div class="col-span-2">
                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8 mb-8">
                            <h2 class="text-xl font-bold text-gray-900 mb-6">Add New Parameter</h2>
                            
                            <form method="POST" class="space-y-4">
                                <input type="hidden" name="action" value="add_parameter">
                                <div>
                                    <label class="block text-sm font-bold text-gray-700 mb-2">Parameter Name</label>
                                    <input 
                                        type="text" 
                                        name="parameter_name" 
                                        placeholder="e.g., Floor Surface Cleanliness Measurement Sheet"
                                        class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500"
                                    >
                                </div>
                                <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium transition-colors">
                                    Add Parameter
                                </button>
                            </form>
                        </div>

                        <!-- Parameters List -->
                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                            <div class="px-6 py-4 border-b border-gray-200 bg-gray-50">
                                <h2 class="text-lg font-bold text-gray-900">Parameters List</h2>
                            </div>
                            
                            <?php if (!empty($parameters)): ?>
                                <div class="overflow-x-auto">
                                    <table class="w-full">
                                        <thead>
                                            <tr class="border-b border-gray-200 bg-gray-50">
                                                <th class="px-6 py-3 text-left text-sm font-semibold text-gray-900">ID</th>
                                                <th class="px-6 py-3 text-left text-sm font-semibold text-gray-900">Parameter Name</th>
                                                <th class="px-6 py-3 text-left text-sm font-semibold text-gray-900">Sub-Params</th>
                                                <th class="px-6 py-3 text-left text-sm font-semibold text-gray-900">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($parameters as $param): ?>
                                                <tr class="border-b border-gray-200 hover:bg-gray-50">
                                                    <td class="px-6 py-4 text-sm text-gray-900"><?php echo $param['id']; ?></td>
                                                    <td class="px-6 py-4 text-sm text-gray-900">
                                                        <span class="param-view-name-<?php echo $param['id']; ?>">
                                                            <?php echo htmlspecialchars($param['parameter_name']); ?>
                                                        </span>
                                                        <input 
                                                            type="text" 
                                                            class="param-edit-input-<?php echo $param['id']; ?> hidden w-full px-3 py-1.5 border border-gray-300 rounded text-gray-900 focus:outline-none focus:ring-1 focus:ring-blue-500" 
                                                            value="<?php echo htmlspecialchars($param['parameter_name'], ENT_QUOTES, 'UTF-8'); ?>"
                                                        >
                                                    </td>
                                                    <td class="px-6 py-4 text-sm text-gray-900">
                                                        <button 
                                                            type="button"
                                                            data-param-id="<?php echo $param['id']; ?>"
                                                            data-param-name="<?php echo htmlspecialchars($param['parameter_name'], ENT_QUOTES, 'UTF-8'); ?>"
                                                            class="px-2.5 py-1 text-xs font-semibold bg-blue-50 text-blue-700 rounded-full hover:bg-blue-100 hover:text-blue-800 transition-colors focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-1 show-sub-params-btn"
                                                        >
                                                            <?php echo count($subParameters[$param['id']] ?? []); ?>
                                                        </button>
                                                    </td>
                                                    <td class="px-6 py-4 text-sm flex gap-2">
                                                        <!-- View Mode Actions -->
                                                        <div class="param-view-actions-<?php echo $param['id']; ?> flex gap-2">
                                                            <button 
                                                                type="button"
                                                                onclick="toggleParamEdit(<?php echo $param['id']; ?>, true)"
                                                                class="px-3 py-1 text-blue-600 bg-blue-50 rounded hover:bg-red-50 hover:text-blue-700 transition-colors"
                                                            >
                                                                Edit
                                                            </button>
                                                            <a href="setup_daily_surprise_visit.php?station_id=<?php echo $station_id; ?>&delete_param_id=<?php echo $param['id']; ?>" 
                                                               onclick="return confirm('Delete this parameter and all its sub-parameters?');"
                                                               class="px-3 py-1 text-red-600 bg-red-50 rounded hover:bg-red-100 transition-colors"
                                                            >
                                                                Delete
                                                            </a>
                                                        </div>
                                                        <!-- Edit Mode Actions -->
                                                        <div class="param-edit-actions-<?php echo $param['id']; ?> hidden flex gap-2">
                                                            <button 
                                                                type="button"
                                                                onclick="saveParamEdit(<?php echo $param['id']; ?>)"
                                                                class="px-3 py-1 text-green-600 bg-green-50 rounded hover:bg-green-100 transition-colors font-medium"
                                                            >
                                                                Save
                                                            </button>
                                                            <button 
                                                                type="button"
                                                                onclick="toggleParamEdit(<?php echo $param['id']; ?>, false)"
                                                                class="px-3 py-1 text-gray-600 bg-gray-50 rounded hover:bg-gray-100 transition-colors"
                                                            >
                                                                Cancel
                                                            </button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="px-6 py-8 text-center text-gray-600">
                                    No parameters added yet. Create one to get started!
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Add Sub-Parameters Form -->
                    <div>
                        <!-- Copy Parameters Section -->
                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8 mb-8">
                            <h2 class="text-xl font-bold text-gray-900 mb-6">Copy Parameters</h2>
                            
                            <form method="POST" class="space-y-4">
                                <input type="hidden" name="action" value="copy_parameters">
                                
                                <div>
                                    <label class="block text-sm font-bold text-gray-700 mb-2">Select Station to Copy FROM</label>
                                    <select name="source_station_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white text-gray-900 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <option value="">-- Choose a Station --</option>
                                        <?php 
                                        // Fetch all stations except current
                                        $stmtStations = $conn->prepare("SELECT station_id, station_name FROM pmc_station WHERE station_id != ? ORDER BY station_name");
                                        $stmtStations->bind_param('i', $station_id);
                                        $stmtStations->execute();
                                        $resStations = $stmtStations->get_result();
                                        while ($sRow = $resStations->fetch_assoc()): 
                                        ?>
                                            <option value="<?php echo $sRow['station_id']; ?>">
                                                <?php echo htmlspecialchars($sRow['station_name']); ?>
                                            </option>
                                        <?php endwhile; 
                                        $stmtStations->close();
                                        ?>
                                    </select>
                                </div>
                                
                                <button type="submit" class="w-full px-4 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700 font-medium transition-colors">
                                    Copy All Parameters
                                </button>
                            </form>
                        </div>

                        <!-- Add Sub-Parameters Form -->
                       
<div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
    <h2 class="text-xl font-bold text-gray-900 mb-6">Add Sub-Parameters</h2>

    <?php if (!empty($parameters)): ?>
        <form method="POST" class="space-y-4">
            <input type="hidden" name="action" value="add_sub_parameters">

            <div>
                <label class="block text-sm font-bold text-gray-700 mb-2">
                    Select Parameter
                </label>

                <select 
                    name="parameter_id" 
                    id="parameter_select" 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white text-gray-900 focus:outline-none focus:ring-2 focus:ring-blue-500"
                >
                    <option value="">-- Choose Parameter --</option>

                    <?php foreach ($parameters as $param): ?>
                        <option value="<?php echo $param['id']; ?>">
                            <?php echo htmlspecialchars($param['parameter_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Datalists -->
            <datalist id="sub_param_name_list">
                <?php foreach ($subParamSuggestions as $item): ?>
                    <option value="<?php echo htmlspecialchars($item); ?>">
                <?php endforeach; ?>
            </datalist>

            <datalist id="choice_1_list">
                <?php foreach ($choice1Suggestions as $item): ?>
                    <option value="<?php echo htmlspecialchars($item); ?>">
                <?php endforeach; ?>
            </datalist>

            <datalist id="choice_2_list">
                <?php foreach ($choice2Suggestions as $item): ?>
                    <option value="<?php echo htmlspecialchars($item); ?>">
                <?php endforeach; ?>
            </datalist>

            <!-- Sub Parameters Container -->
            <div id="sub_params_container" class="space-y-4 max-h-96 overflow-y-auto">

                <div class="sub-param-row p-3 border border-gray-300 rounded-lg bg-gray-50">

                    <div class="space-y-2 text-sm">

                        <!-- Sub Parameter -->
                        <input 
                            type="text" 
                            name="sub_param_name[]" 
                            list="sub_param_name_list"
                            placeholder="Sub-parameter name"
                            class="w-full px-3 py-2 border border-gray-300 rounded bg-white text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500"
                        >

                        <!-- Choice 1 -->
                        <input 
                            type="text" 
                            name="choice_1[]" 
                            list="choice_1_list"
                            placeholder="Choice 1"
                            class="w-full px-3 py-2 border border-gray-300 rounded bg-white text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500"
                        >

                        <!-- Choice 2 -->
                        <input 
                            type="text" 
                            name="choice_2[]" 
                            list="choice_2_list"
                            placeholder="Choice 2"
                            class="w-full px-3 py-2 border border-gray-300 rounded bg-white text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500"
                        >

                        <!-- Remove -->
                        <button 
                            type="button" 
                            class="w-full px-2 py-2 text-red-600 bg-red-50 rounded hover:bg-red-100 text-sm remove-row-btn"
                        >
                            Remove
                        </button>

                    </div>

                </div>

            </div>

            <!-- Add Row -->
            <button 
                type="button" 
                id="add_row_btn" 
                class="w-full px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 font-medium transition-colors text-sm"
            >
                + Add Row
            </button>

            <!-- Submit -->
            <button 
                type="submit" 
                class="w-full px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium transition-colors"
            >
                Save Sub-Parameters
            </button>

        </form>

    <?php else: ?>

        <p class="text-gray-500 text-sm">
            Add a parameter first to create sub-parameters.
        </p>

    <?php endif; ?>
</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('add_row_btn')?.addEventListener('click', function () {

    const container = document.getElementById('sub_params_container');

    const newRow = document.createElement('div');

    newRow.className =
        'sub-param-row p-3 border border-gray-300 rounded-lg bg-gray-50';

    newRow.innerHTML = `
        <div class="space-y-2 text-sm">

            <input 
                type="text" 
                name="sub_param_name[]" 
                list="sub_param_name_list"
                placeholder="Sub-parameter name"
                class="w-full px-3 py-2 border border-gray-300 rounded bg-white text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500"
            >

            <input 
                type="text" 
                name="choice_1[]" 
                list="choice_1_list"
                placeholder="Choice 1"
                class="w-full px-3 py-2 border border-gray-300 rounded bg-white text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500"
            >

            <input 
                type="text" 
                name="choice_2[]" 
                list="choice_2_list"
                placeholder="Choice 2"
                class="w-full px-3 py-2 border border-gray-300 rounded bg-white text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500"
            >

            <button 
                type="button" 
                class="w-full px-2 py-2 text-red-600 bg-red-50 rounded hover:bg-red-100 text-sm remove-row-btn"
            >
                Remove
            </button>

        </div>
    `;

    container.appendChild(newRow);

    attachRemoveListener(
        newRow.querySelector('.remove-row-btn')
    );
});

function attachRemoveListener(btn) {
    btn.addEventListener('click', function () {
        this.closest('.sub-param-row').remove();
    });
}

// Existing remove buttons
document.querySelectorAll('.remove-row-btn').forEach(btn => {
    attachRemoveListener(btn);
});

// Modal Logic
const subParamsData = <?php echo json_encode($subParameters); ?>;

function openSubParamsModal(paramId, paramName) {
    document.getElementById('modal-param-name').textContent = paramName;
    const tbody = document.getElementById('modal-sub-params-body');
    tbody.innerHTML = '';
    
    const subParams = subParamsData[paramId] || [];
    
    if (subParams.length === 0) {
        document.getElementById('no-sub-params-msg').classList.remove('hidden');
        tbody.parentElement.classList.add('hidden');
    } else {
        document.getElementById('no-sub-params-msg').classList.add('hidden');
        tbody.parentElement.classList.remove('hidden');
        
        subParams.forEach(sp => {
            const tr = document.createElement('tr');
            tr.className = 'bg-white border-b hover:bg-gray-50';
            
            const nameHtml = escapeHtml(sp.name || '');
            const choice1Html = escapeHtml(sp.choice_1 || '');
            const choice2Html = escapeHtml(sp.choice_2 || '');
            
            tr.innerHTML = `
                <td class="px-6 py-4 font-medium text-gray-900 whitespace-nowrap">${sp.id}</td>
                <td class="px-6 py-4 text-gray-700">
                    <span class="view-mode-${sp.id}">${nameHtml}</span>
                    <input type="text" class="edit-mode-${sp.id} hidden w-full px-2 py-1 border border-gray-300 rounded text-gray-900 focus:outline-none focus:ring-1 focus:ring-blue-500" list="sub_param_name_list" value="${escapeDoubleQuotes(sp.name || '')}">
                </td>
                <td class="px-6 py-4 text-gray-600">
                    <span class="view-mode-${sp.id}">${choice1Html}</span>
                    <input type="text" class="edit-mode-${sp.id} hidden w-full px-2 py-1 border border-gray-300 rounded text-gray-900 focus:outline-none focus:ring-1 focus:ring-blue-500" list="choice_1_list" value="${escapeDoubleQuotes(sp.choice_1 || '')}">
                </td>
                <td class="px-6 py-4 text-gray-600">
                    <span class="view-mode-${sp.id}">${choice2Html}</span>
                    <input type="text" class="edit-mode-${sp.id} hidden w-full px-2 py-1 border border-gray-300 rounded text-gray-900 focus:outline-none focus:ring-1 focus:ring-blue-500" list="choice_2_list" value="${escapeDoubleQuotes(sp.choice_2 || '')}">
                </td>
                <td class="px-6 py-4 text-sm text-right whitespace-nowrap">
                    <!-- View Mode Buttons -->
                    <div class="view-mode-buttons-${sp.id} flex justify-end gap-2">
                        <button type="button" onclick="toggleSubParamEdit(${sp.id}, true)" class="px-2 py-1 text-xs font-semibold text-blue-600 bg-blue-50 rounded hover:bg-blue-100 transition-colors">
                            Edit
                        </button>
                        <button type="button" onclick="deleteSubParam(${sp.id}, ${paramId})" class="px-2 py-1 text-xs font-semibold text-red-600 bg-red-50 rounded hover:bg-red-100 transition-colors">
                            Delete
                        </button>
                    </div>
                    <!-- Edit Mode Buttons -->
                    <div class="edit-mode-buttons-${sp.id} hidden flex justify-end gap-2">
                        <button type="button" onclick="saveSubParamEdit(${sp.id}, ${paramId})" class="px-2 py-1 text-xs font-semibold text-green-600 bg-green-50 rounded hover:bg-green-100 transition-colors">
                            Save
                        </button>
                        <button type="button" onclick="toggleSubParamEdit(${sp.id}, false)" class="px-2 py-1 text-xs font-semibold text-gray-600 bg-gray-50 rounded hover:bg-gray-100 transition-colors">
                            Cancel
                        </button>
                    </div>
                </td>
            `;
            tbody.appendChild(tr);
        });
    }
    
    document.getElementById('subParamsModal').classList.remove('hidden');
}

function closeSubParamsModal() {
    document.getElementById('subParamsModal').classList.add('hidden');
}

function escapeHtml(text) {
    const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    };
    return text.replace(/[&<>"']/g, function(m) { return map[m]; });
}

function escapeDoubleQuotes(str) {
    return str.replace(/"/g, '&quot;');
}

function toggleSubParamEdit(subParamId, isEdit) {
    const viewElements = document.querySelectorAll(`.view-mode-${subParamId}`);
    const editElements = document.querySelectorAll(`.edit-mode-${subParamId}`);
    const viewButtons = document.querySelector(`.view-mode-buttons-${subParamId}`);
    const editButtons = document.querySelector(`.edit-mode-buttons-${subParamId}`);
    
    if (isEdit) {
        viewElements.forEach(el => el.classList.add('hidden'));
        editElements.forEach(el => el.classList.remove('hidden'));
        viewButtons?.classList.add('hidden');
        editButtons?.classList.remove('hidden');
    } else {
        viewElements.forEach(el => el.classList.remove('hidden'));
        editElements.forEach(el => el.classList.add('hidden'));
        viewButtons?.classList.remove('hidden');
        editButtons?.classList.add('hidden');
    }
}

function saveSubParamEdit(subParamId, parentParamId) {
    const editInputs = document.querySelectorAll(`.edit-mode-${subParamId}`);
    if (editInputs.length >= 3) {
        const nameVal = editInputs[0].value.trim();
        const choice1Val = editInputs[1].value.trim();
        const choice2Val = editInputs[2].value.trim();
        
        if (nameVal === '') {
            alert('Sub-parameter name cannot be empty.');
            return;
        }
        
        const form = document.getElementById('editSubParamForm');
        form.querySelector('input[name="sub_param_id"]').value = subParamId;
        form.querySelector('input[name="parent_param_id"]').value = parentParamId;
        form.querySelector('input[name="sub_param_name"]').value = nameVal;
        form.querySelector('input[name="choice_1"]').value = choice1Val;
        form.querySelector('input[name="choice_2"]').value = choice2Val;
        form.submit();
    }
}

function deleteSubParam(subParamId, parentParamId) {
    if (confirm('Are you sure you want to delete this sub-parameter?')) {
        window.location.href = `setup_daily_surprise_visit.php?station_id=<?php echo $station_id; ?>&delete_sub_param_id=${subParamId}&parent_param_id=${parentParamId}`;
    }
}

function toggleParamEdit(paramId, isEdit) {
    const viewName = document.querySelector(`.param-view-name-${paramId}`);
    const editInput = document.querySelector(`.param-edit-input-${paramId}`);
    const viewActions = document.querySelector(`.param-view-actions-${paramId}`);
    const editActions = document.querySelector(`.param-edit-actions-${paramId}`);
    
    if (isEdit) {
        viewName?.classList.add('hidden');
        editInput?.classList.remove('hidden');
        viewActions?.classList.add('hidden');
        editActions?.classList.remove('hidden');
        editInput?.focus();
    } else {
        viewName?.classList.remove('hidden');
        editInput?.classList.add('hidden');
        viewActions?.classList.remove('hidden');
        editActions?.classList.add('hidden');
    }
}

function saveParamEdit(paramId) {
    const editInput = document.querySelector(`.param-edit-input-${paramId}`);
    if (editInput) {
        const nameVal = editInput.value.trim();
        if (nameVal === '') {
            alert('Parameter name cannot be empty.');
            return;
        }
        
        const form = document.getElementById('editParamForm');
        form.querySelector('input[name="param_id"]').value = paramId;
        form.querySelector('input[name="parameter_name"]').value = nameVal;
        form.submit();
    }
}

document.querySelectorAll('.show-sub-params-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        const paramId = this.getAttribute('data-param-id');
        const paramName = this.getAttribute('data-param-name');
        openSubParamsModal(paramId, paramName);
    });
});

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeSubParamsModal();
    }
});

document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    const openParamId = urlParams.get('open_param_id');
    if (openParamId) {
        const btn = document.querySelector(`.show-sub-params-btn[data-param-id="${openParamId}"]`);
        if (btn) {
            btn.click();
            // Clean up url parameters without reloading
            const cleanUrl = window.location.protocol + "//" + window.location.host + window.location.pathname + "?station_id=<?php echo $station_id; ?>";
            window.history.replaceState({path: cleanUrl}, '', cleanUrl);
        }
    }
});
</script>

<!-- Sub-Parameters Modal -->
<div id="subParamsModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
    <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
        <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" aria-hidden="true" onclick="closeSubParamsModal()"></div>
        <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
        <div class="inline-block align-middle bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-3xl sm:w-full">
            <div class="bg-white px-6 pt-5 pb-4 sm:p-6 sm:pb-4">
                <div class="flex justify-between items-center pb-4 border-b border-gray-200">
                    <h3 class="text-xl leading-6 font-bold text-gray-900" id="modal-title">
                        Sub-Parameters List
                    </h3>
                    <button type="button" class="text-gray-400 hover:text-gray-500 focus:outline-none" onclick="closeSubParamsModal()">
                        <span class="sr-only">Close</span>
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
                <div class="mt-4">
                    <p class="text-sm text-gray-500 mb-4">
                        Parameter: <strong id="modal-param-name" class="text-gray-900"></strong>
                    </p>
                    <div class="overflow-x-auto border border-gray-200 rounded-lg">
                        <table class="w-full text-sm text-left text-gray-500">
                            <thead class="text-xs text-gray-700 uppercase bg-gray-50 border-b border-gray-200">
                                <tr>
                                    <th scope="col" class="px-6 py-3 font-semibold text-gray-900">ID</th>
                                    <th scope="col" class="px-6 py-3 font-semibold text-gray-900">Sub-Parameter Name</th>
                                    <th scope="col" class="px-6 py-3 font-semibold text-gray-900">Choice 1</th>
                                    <th scope="col" class="px-6 py-3 font-semibold text-gray-900">Choice 2</th>
                                    <th scope="col" class="px-6 py-3 font-semibold text-gray-900 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="modal-sub-params-body">
                                <!-- Dynamic Rows -->
                            </tbody>
                        </table>
                    </div>
                    <div id="no-sub-params-msg" class="hidden text-center py-8 text-gray-500">
                        No sub-parameters configured for this parameter.
                    </div>
                </div>
            </div>
            <div class="bg-gray-50 px-6 py-3 flex justify-end gap-3">
                <button type="button" class="px-4 py-2 bg-gray-200 text-gray-800 rounded-lg hover:bg-gray-300 font-medium transition-colors text-sm focus:outline-none" onclick="closeSubParamsModal()">
                    Close
                </button>
            </div>
        </div>
    </div>
</div>

<form id="editSubParamForm" method="POST" class="hidden">
    <input type="hidden" name="action" value="edit_sub_parameter">
    <input type="hidden" name="sub_param_id" value="">
    <input type="hidden" name="parent_param_id" value="">
    <input type="hidden" name="sub_param_name" value="">
    <input type="hidden" name="choice_1" value="">
    <input type="hidden" name="choice_2" value="">
</form>

<form id="editParamForm" method="POST" class="hidden">
    <input type="hidden" name="action" value="edit_parameter">
    <input type="hidden" name="param_id" value="">
    <input type="hidden" name="parameter_name" value="">
</form>

</body>
</html>