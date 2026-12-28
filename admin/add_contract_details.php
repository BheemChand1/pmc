<?php
include 'include/config.php';

$success_msg = '';
$error_msg = '';

$station_id = isset($_GET['station_id']) ? (int)$_GET['station_id'] : 0;
if ($station_id <= 0) {
    header('Location: view_station.php');
    exit;
}

$station = null;
$station_stmt = $conn->prepare('SELECT station_id, station_name, short_name FROM pmc_station WHERE station_id = ? LIMIT 1');
if ($station_stmt) {
    $station_stmt->bind_param('i', $station_id);
    $station_stmt->execute();
    $station_result = $station_stmt->get_result();
    $station = $station_result ? $station_result->fetch_assoc() : null;
    $station_stmt->close();
}

if (!$station) {
    header('Location: view_station.php');
    exit;
}

$existing_contract_id = 0;
$contract = null;
$existing_stmt = $conn->prepare('SELECT id FROM pmc_contract_details WHERE station_id = ? ORDER BY id DESC LIMIT 1');
if ($existing_stmt) {
    $existing_stmt->bind_param('i', $station_id);
    $existing_stmt->execute();
    $existing_result = $existing_stmt->get_result();
    $existing_row = $existing_result ? $existing_result->fetch_assoc() : null;
    $existing_contract_id = $existing_row ? (int)$existing_row['id'] : 0;
    $existing_stmt->close();
}

if ($existing_contract_id > 0) {
    $contract_stmt = $conn->prepare('SELECT * FROM pmc_contract_details WHERE id = ? LIMIT 1');
    if ($contract_stmt) {
        $contract_stmt->bind_param('i', $existing_contract_id);
        $contract_stmt->execute();
        $contract_result = $contract_stmt->get_result();
        $contract = $contract_result ? $contract_result->fetch_assoc() : null;
        $contract_stmt->close();
    }
}

include 'include/head.php';

$station_name = $station['station_name'];
$short_name = $station['short_name'];

$sanctioned_amount = (string)($contract['sanctioned_amount'] ?? '');
$year_of_contract = (string)($contract['year_of_contract'] ?? '');
$performance_guarantee = (string)($contract['performance_guarantee'] ?? '');
$agreement_letter_no_dt = (string)($contract['agreement_letter_no_dt'] ?? '');
$acceptance_letter_no_dt = (string)($contract['acceptance_letter_no_dt'] ?? '');
$period_of_contract_from = (string)($contract['period_of_contract_from'] ?? '');
$period_of_contract_to = (string)($contract['period_of_contract_to'] ?? '');
$gst = (string)($contract['gst'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $station_id_post = isset($_POST['station_id']) ? (int)$_POST['station_id'] : 0;
    $contract_id_post = isset($_POST['contract_id']) ? (int)$_POST['contract_id'] : 0;
    $sanctioned_amount = trim((string)($_POST['sanctioned_amount'] ?? ''));
    $year_of_contract = trim((string)($_POST['year_of_contract'] ?? ''));
    $performance_guarantee = trim((string)($_POST['performance_guarantee'] ?? ''));
    $agreement_letter_no_dt = trim((string)($_POST['agreement_letter_no_dt'] ?? ''));
    $acceptance_letter_no_dt = trim((string)($_POST['acceptance_letter_no_dt'] ?? ''));
    $period_of_contract_from = trim((string)($_POST['period_of_contract_from'] ?? ''));
    $period_of_contract_to = trim((string)($_POST['period_of_contract_to'] ?? ''));
    $gst = trim((string)($_POST['gst'] ?? ''));

    if ($station_id_post !== $station_id) {
        $error_msg = 'Invalid station selected.';
    } elseif ($sanctioned_amount === '' || $year_of_contract === '' || $performance_guarantee === '' || $agreement_letter_no_dt === '' || $acceptance_letter_no_dt === '' || $period_of_contract_from === '' || $period_of_contract_to === '' || $gst === '') {
        $error_msg = 'All fields are required!';
    } elseif (!is_numeric($sanctioned_amount)) {
        $error_msg = 'Sanctioned amount must be a valid number.';
    } elseif (!is_numeric($gst)) {
        $error_msg = 'GST must be a valid number.';
    } else {
        if ($contract_id_post > 0) {
            $stmt = $conn->prepare('UPDATE pmc_contract_details SET sanctioned_amount = ?, year_of_contract = ?, performance_guarantee = ?, agreement_letter_no_dt = ?, acceptance_letter_no_dt = ?, period_of_contract_from = ?, period_of_contract_to = ?, gst = ? WHERE id = ? AND station_id = ?');
            if ($stmt) {
                $stmt->bind_param(
                    'dssssssdii',
                    $sanctioned_amount,
                    $year_of_contract,
                    $performance_guarantee,
                    $agreement_letter_no_dt,
                    $acceptance_letter_no_dt,
                    $period_of_contract_from,
                    $period_of_contract_to,
                    $gst,
                    $contract_id_post,
                    $station_id_post
                );

                if ($stmt->execute()) {
                    $success_msg = 'Contract details updated successfully!';
                    $existing_contract_id = $contract_id_post;
                    $contract_stmt = $conn->prepare('SELECT * FROM pmc_contract_details WHERE id = ? LIMIT 1');
                    if ($contract_stmt) {
                        $contract_stmt->bind_param('i', $contract_id_post);
                        $contract_stmt->execute();
                        $contract_result = $contract_stmt->get_result();
                        $contract = $contract_result ? $contract_result->fetch_assoc() : $contract;
                        $contract_stmt->close();
                    }
                } else {
                    $error_msg = 'Error: ' . $stmt->error;
                }
                $stmt->close();
            } else {
                $error_msg = 'Error: ' . $conn->error;
            }
        } else {
            $stmt = $conn->prepare('INSERT INTO pmc_contract_details (station_id, sanctioned_amount, year_of_contract, performance_guarantee, agreement_letter_no_dt, acceptance_letter_no_dt, period_of_contract_from, period_of_contract_to, gst) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            if ($stmt) {
                $stmt->bind_param(
                    'idssssssd',
                    $station_id_post,
                    $sanctioned_amount,
                    $year_of_contract,
                    $performance_guarantee,
                    $agreement_letter_no_dt,
                    $acceptance_letter_no_dt,
                    $period_of_contract_from,
                    $period_of_contract_to,
                    $gst
                );

                if ($stmt->execute()) {
                    $success_msg = 'Contract details saved successfully!';
                    $existing_contract_id = $stmt->insert_id;
                    $contract_id_post = $existing_contract_id;
                    $contract_stmt = $conn->prepare('SELECT * FROM pmc_contract_details WHERE id = ? LIMIT 1');
                    if ($contract_stmt) {
                        $contract_stmt->bind_param('i', $existing_contract_id);
                        $contract_stmt->execute();
                        $contract_result = $contract_stmt->get_result();
                        $contract = $contract_result ? $contract_result->fetch_assoc() : $contract;
                        $contract_stmt->close();
                    }
                } else {
                    $error_msg = 'Error: ' . $stmt->error;
                }
                $stmt->close();
            } else {
                $error_msg = 'Error: ' . $conn->error;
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
                        <span class="text-gray-900 font-medium">Add Contract Details</span>
                    </div>

                    <div class="bg-white rounded-lg p-8 shadow-sm border border-gray-200 mb-8">
                        <h2 class="text-2xl font-bold text-gray-900 mb-2"><?php echo $existing_contract_id > 0 ? 'Edit Contract Details' : 'Add Contract Details'; ?></h2>
                        <p class="text-gray-600 mb-8">Station: <?php echo htmlspecialchars($station_name . ' (' . $short_name . ')'); ?></p>

                        <?php if ($existing_contract_id > 0): ?>
                            <div class="mb-6 p-4 bg-yellow-50 border border-yellow-200 rounded-lg text-yellow-800">
                                Existing contract details were found for this station. You are editing the saved record below.
                            </div>
                        <?php endif; ?>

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
                            <input type="hidden" name="station_id" value="<?php echo (int)$station_id; ?>">
                            <input type="hidden" name="contract_id" value="<?php echo (int)$existing_contract_id; ?>">

                            <div class="mb-8">
                                <label class="block text-gray-900 font-semibold mb-2">Station</label>
                                <input type="text" value="<?php echo htmlspecialchars($station_name . ' - ' . $short_name); ?>" class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-gray-100 text-gray-700" readonly>
                            </div>

                            <div class="grid grid-cols-2 gap-8">
                                <div class="mb-8">
                                    <label class="block text-gray-900 font-semibold mb-2">Sanctioned Amount <span class="text-red-600">*</span></label>
                                    <input type="number" step="0.01" name="sanctioned_amount" value="<?php echo htmlspecialchars($sanctioned_amount); ?>" class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-gray-50 text-gray-900 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent" required>
                                </div>

                                <div class="mb-8">
                                    <label class="block text-gray-900 font-semibold mb-2">Year Of Contract <span class="text-red-600">*</span></label>
                                    <input type="text" name="year_of_contract" value="<?php echo htmlspecialchars($year_of_contract); ?>" placeholder="e.g. 2026-27" class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-gray-50 text-gray-900 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent" required>
                                </div>

                                <div class="mb-8">
                                    <label class="block text-gray-900 font-semibold mb-2">Performance Guarantee <span class="text-red-600">*</span></label>
                                    <input type="text" name="performance_guarantee" value="<?php echo htmlspecialchars($performance_guarantee); ?>" class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-gray-50 text-gray-900 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent" required>
                                </div>

                                <div class="mb-8">
                                    <label class="block text-gray-900 font-semibold mb-2">Agreement Letter No / Dt <span class="text-red-600">*</span></label>
                                    <input type="text" name="agreement_letter_no_dt" value="<?php echo htmlspecialchars($agreement_letter_no_dt); ?>" class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-gray-50 text-gray-900 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent" required>
                                </div>

                                <div class="mb-8">
                                    <label class="block text-gray-900 font-semibold mb-2">Acceptance Letter No / Dt <span class="text-red-600">*</span></label>
                                    <input type="text" name="acceptance_letter_no_dt" value="<?php echo htmlspecialchars($acceptance_letter_no_dt); ?>" class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-gray-50 text-gray-900 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent" required>
                                </div>

                                <div class="mb-8">
                                    <label class="block text-gray-900 font-semibold mb-2">Period Of Contract From <span class="text-red-600">*</span></label>
                                    <input type="date" name="period_of_contract_from" value="<?php echo htmlspecialchars($period_of_contract_from); ?>" class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-gray-50 text-gray-900 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent" required>
                                </div>

                                <div class="mb-8">
                                    <label class="block text-gray-900 font-semibold mb-2">Period Of Contract To <span class="text-red-600">*</span></label>
                                    <input type="date" name="period_of_contract_to" value="<?php echo htmlspecialchars($period_of_contract_to); ?>" class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-gray-50 text-gray-900 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent" required>
                                </div>

                                <div class="mb-8">
                                    <label class="block text-gray-900 font-semibold mb-2">GST (%) <span class="text-red-600">*</span></label>
                                    <input type="number" step="0.01" name="gst" value="<?php echo htmlspecialchars($gst); ?>" class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-gray-50 text-gray-900 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent" required>
                                </div>
                            </div>

                            <div class="flex items-center gap-4">
                                <a href="view_station.php" class="px-6 py-3 border border-blue-600 text-blue-600 font-medium rounded-lg hover:bg-blue-50 transition-colors">Cancel</a>
                                <button type="submit" class="px-6 py-3 bg-blue-600 text-white font-medium rounded-lg hover:bg-blue-700 transition-colors flex items-center gap-2">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                                    </svg>
                                    <?php echo $existing_contract_id > 0 ? 'Update Contract Details' : 'Save Contract Details'; ?>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>