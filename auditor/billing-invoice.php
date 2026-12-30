<?php
session_save_path('/tmp');
session_start();

if (!isset($_SESSION['userId']) || empty($_SESSION['userId'])) {
    header('Location: ../login.php');
    exit();
}

require_once __DIR__ . '/../config.php';

$stationId = isset($_SESSION['stationId']) ? (int)$_SESSION['stationId'] : 0;
$invoiceMonth = isset($_GET['month']) ? trim((string)$_GET['month']) : date('Y-m');
$invoiceYear = substr($invoiceMonth, 0, 4);

$stationName = isset($_SESSION['stationName']) ? trim((string)$_SESSION['stationName']) : 'Sabarmati';
$divisionName = 'N/A';
$contractorName = 'N/A';

// Fetch station and contractor details
if ($stationId > 0) {
    $stationStmt = $conn->prepare('SELECT st.station_name, dv.division_name FROM pmc_station st LEFT JOIN pmc_division dv ON st.division_id = dv.division_id WHERE st.station_id = ? LIMIT 1');
    if ($stationStmt) {
        $stationStmt->bind_param('i', $stationId);
        $stationStmt->execute();
        $stationRes = $stationStmt->get_result();
        $stationRow = $stationRes ? $stationRes->fetch_assoc() : null;
        $stationStmt->close();

        if ($stationRow) {
            if (trim((string)($stationRow['station_name'] ?? '')) !== '') {
                $stationName = (string)$stationRow['station_name'];
            }
            if (trim((string)($stationRow['division_name'] ?? '')) !== '') {
                $divisionName = (string)$stationRow['division_name'];
            }
            $_SESSION['stationName'] = $stationName;
        }
    }

    $contractorStmt = $conn->prepare('SELECT contract FROM pmc_user WHERE id = ? LIMIT 1');
    if ($contractorStmt && isset($_SESSION['userId'])) {
        $userId = (int)$_SESSION['userId'];
        $contractorStmt->bind_param('i', $userId);
        $contractorStmt->execute();
        $contractorRes = $contractorStmt->get_result();
        $contractorRow = $contractorRes ? $contractorRes->fetch_assoc() : null;
        $contractorStmt->close();

        if ($contractorRow && trim((string)($contractorRow['contract'] ?? '')) !== '') {
            $contractorName = (string)$contractorRow['contract'];
        }
    }
}

// Load contract details from pmc_contract_details table
$billData = [
    'sanctioned_amount' => 0,
    'gst' => 0,
    'base_amount' => 0,
    'gst_amount' => 0,
    'date_range' => '',
    'no_of_days' => 0,
    'per_day_budget' => 0,
    'selected_month_budget' => 0,
    'selected_month_budget_with_gst' => 0,
    'selected_month_days' => 0,
    'contract_tenure_months' => 0,
    'selected_month_label' => '',
    'mo_to_be_provided' => 'MO-TO BE PROVIDED',
    'contract_letter_no' => '', 
    'contract_date' => '',
    'acceptance_letter_no' => '',
    'acceptance_letter_date' => '',
    'cost_of_work_per_month' => '0.00',
    'performance_guarantee' => '',
];

$invoiceStartDate = date('Y-m-01', strtotime($invoiceMonth . '-01'));
$invoiceEndDate = date('Y-m-t', strtotime($invoiceMonth . '-01'));
$billData['selected_month_label'] = date('F Y', strtotime($invoiceMonth . '-01'));

if ($stationId > 0) {
    $contractStmt = $conn->prepare(
        'SELECT sanctioned_amount, gst, year_of_contract, performance_guarantee, agreement_letter_no_dt, acceptance_letter_no_dt, period_of_contract_from, period_of_contract_to 
         FROM pmc_contract_details 
         WHERE station_id = ? 
         ORDER BY id DESC 
         LIMIT 1'
    );
    if ($contractStmt) {
        $contractStmt->bind_param('i', $stationId);
        $contractStmt->execute();
        $contractRes = $contractStmt->get_result();
        $contractRow = $contractRes ? $contractRes->fetch_assoc() : null;
        $contractStmt->close();

        if ($contractRow) {
            $billData['sanctioned_amount'] = (float)($contractRow['sanctioned_amount'] ?? 0);
            $billData['gst'] = (float)($contractRow['gst'] ?? 0);
            $billData['contract_letter_no'] = (string)($contractRow['agreement_letter_no_dt'] ?? '');
            $billData['contract_date'] = (string)($contractRow['year_of_contract'] ?? '');
            $billData['acceptance_letter_no'] = (string)($contractRow['acceptance_letter_no_dt'] ?? '');
            $billData['performance_guarantee'] = (string)($contractRow['performance_guarantee'] ?? '');
            
            // Calculate base amount and GST amount
            if ($billData['sanctioned_amount'] > 0 && $billData['gst'] > 0) {
                $billData['base_amount'] = round($billData['sanctioned_amount'] / (1 + $billData['gst'] / 100), 2);
                $billData['gst_amount'] = round($billData['sanctioned_amount'] - $billData['base_amount'], 2);
            } else {
                $billData['base_amount'] = $billData['sanctioned_amount'];
                $billData['gst_amount'] = 0;
            }
            
            // Calculate date range and number of days
            $fromDate = $contractRow['period_of_contract_from'];
            $toDate = $contractRow['period_of_contract_to'];
            if ($fromDate && $toDate) {
                $from = date('d.m.Y', strtotime($fromDate));
                $to = date('d.m.Y', strtotime($toDate));
                $billData['date_range'] = $from . ' to ' . $to;
                
                $dateFrom = new DateTime($fromDate);
                $dateTo = new DateTime($toDate);
                $interval = $dateFrom->diff($dateTo);
                $billData['no_of_days'] = $interval->days + 1;
                if ($billData['no_of_days'] > 0) {
                    $billData['per_day_budget'] = $billData['base_amount'] / $billData['no_of_days'];
                }
                $invoiceFrom = new DateTime($invoiceStartDate);
                $invoiceTo = new DateTime($invoiceEndDate);
                $monthDays = $invoiceFrom->diff($invoiceTo)->days + 1;
                $billData['selected_month_days'] = $monthDays;

                if ($stationId === 5) {
                    $billData['contract_tenure_months'] = 48;
                    $billData['selected_month_budget'] = round(
                        $billData['base_amount'] / $billData['contract_tenure_months'],
                        2
                    );
                } else {
                    $billData['selected_month_budget'] = $billData['per_day_budget'] * $monthDays;
                }

                $billData['selected_month_budget_with_gst'] = round(
                    $billData['selected_month_budget'] * (1 + $billData['gst'] / 100),
                    2
                );
            }
        }
    }
}

$payableItems = [];
$dailySurpriseOverallScore = 0.0;
$machineReportScore = 0.0;
$monthlyManpowerScore = 0.0;
$cleanlinessMonthlyFinalScore = 0.0;
$chemicalMonthlyScore = 0.0;
$feedbackMonthlyScore = 0.0;
$totalMonthPenalty = 0;
$totalMachineMonthPenalty = 0;

if ($stationId > 0) {
    $daysInSelectedMonth = (int)date('t', strtotime($invoiceStartDate));
    $dailyAchievableTotal = 0;
    $monthlyAchievableTotal = 0;

    $targetStmt = $conn->prepare('SELECT COUNT(*) AS item_count FROM pmc_surprise_sub_parameter WHERE station_id = ?');
    if ($targetStmt) {
        $targetStmt->bind_param('i', $stationId);
        $targetStmt->execute();
        $targetRes = $targetStmt->get_result();
        $targetRow = $targetRes ? $targetRes->fetch_assoc() : null;
        $targetStmt->close();

        $itemCount = (int)($targetRow['item_count'] ?? 0);
        $dailyAchievableTotal = $itemCount > 0 ? ($itemCount * 10) : 0;
        $monthlyAchievableTotal = $dailyAchievableTotal * $daysInSelectedMonth;
    }

    $scoreStmt = $conn->prepare(
        'SELECT
            SUM(CASE WHEN value REGEXP "^-?[0-9]+(\\.[0-9]+)?$" THEN CAST(value AS DECIMAL(10,2)) ELSE 0 END) AS score_sum,
            SUM(CASE WHEN value REGEXP "^-?[0-9]+(\\.[0-9]+)?$" THEN 10 ELSE 0 END) AS total_possible,
            COUNT(DISTINCT token_id) AS active_reports
         FROM pmc_surprise_report
         WHERE station_id = ?
           AND DATE(created_at) BETWEEN ? AND ?'
    );
    if ($scoreStmt) {
        $scoreStmt->bind_param('iss', $stationId, $invoiceStartDate, $invoiceEndDate);
        $scoreStmt->execute();
        $scoreRes = $scoreStmt->get_result();
        $scoreRow = $scoreRes ? $scoreRes->fetch_assoc() : null;
        $scoreStmt->close();

        if ($scoreRow) {
            $scoreSum = (float)($scoreRow['score_sum'] ?? 0);
            $availablePossibleSum = (float)($scoreRow['total_possible'] ?? 0);
            $activeReports = (int)($scoreRow['active_reports'] ?? 0);
            $possibleSum = ($dailyAchievableTotal > 0 && $activeReports > 0) ? (float)($dailyAchievableTotal * $activeReports) : $availablePossibleSum;
            $dailySurpriseOverallScore = $possibleSum > 0 ? round(($scoreSum / $possibleSum) * 100, 2) : 0.0;
        }
    }

    // Load Machine Report Score
    $machineRows = [];
    $machineStmt = $conn->prepare('SELECT id FROM pmc_machine_parameters WHERE station_id = ? AND is_active = 1');
    if ($machineStmt) {
        $machineStmt->bind_param('i', $stationId);
        $machineStmt->execute();
        $machineRes = $machineStmt->get_result();
        while ($machineRes && ($machineRow = $machineRes->fetch_assoc())) {
            $machineRows[] = (int)($machineRow['id'] ?? 0);
        }
        $machineStmt->close();
    }

    if (!empty($machineRows)) {
        $dailyMap = [];
        $targetRows = [];

        $dailyStmt = $conn->prepare('SELECT report_date, machine_id, shift_id, used_status FROM pmc_machine_report_daily WHERE station_id = ? AND report_date BETWEEN ? AND ? ORDER BY report_date ASC');
        if ($dailyStmt) {
            $dailyStmt->bind_param('iss', $stationId, $invoiceStartDate, $invoiceEndDate);
            $dailyStmt->execute();
            $dailyRes = $dailyStmt->get_result();
            while ($dailyRes && ($dailyRow = $dailyRes->fetch_assoc())) {
                $reportDate = (string)($dailyRow['report_date'] ?? '');
                $machineId = (int)($dailyRow['machine_id'] ?? 0);
                $shiftId = (int)($dailyRow['shift_id'] ?? 0);
                if ($reportDate === '' || $machineId <= 0 || $shiftId <= 0) {
                    continue;
                }
                if (!isset($dailyMap[$reportDate])) {
                    $dailyMap[$reportDate] = [];
                }
                if (!isset($dailyMap[$reportDate][$machineId])) {
                    $dailyMap[$reportDate][$machineId] = [];
                }
                $dailyMap[$reportDate][$machineId][$shiftId] = strtoupper((string)($dailyRow['used_status'] ?? 'N')) === 'Y' ? 'Y' : 'N';
            }
            $dailyStmt->close();
        }

        $targetStmt = $conn->prepare('SELECT target_month, machine_id, shift_id, nominated_area, penalty_amount FROM pmc_machine_target_monthly WHERE station_id = ? AND target_month <= ? ORDER BY target_month DESC, updated_at DESC, id DESC');
        if ($targetStmt) {
            $targetStmt->bind_param('is', $stationId, $invoiceStartDate);
            $targetStmt->execute();
            $targetRes = $targetStmt->get_result();
            while ($targetRes && ($targetRow = $targetRes->fetch_assoc())) {
                $targetRows[] = [
                    'target_month' => (string)($targetRow['target_month'] ?? ''),
                    'machine_id' => (int)($targetRow['machine_id'] ?? 0),
                    'shift_id' => (int)($targetRow['shift_id'] ?? 0),
                    'nominated_area' => strtoupper((string)($targetRow['nominated_area'] ?? 'N')) === 'Y' ? 'Y' : 'N',
                    'penalty_amount' => max(0, (int)($targetRow['penalty_amount'] ?? 0)),
                ];
            }
            $targetStmt->close();
        }

        $totalScore = 0.0;
        $targetMapCache = [];
        for ($day = 1; $day <= $daysInSelectedMonth; $day++) {
            $dateIso = sprintf('%s-%02d', substr($invoiceStartDate, 0, 7), $day);
            $monthKey = substr($invoiceStartDate, 0, 7) . '-01';
            $hasDailyData = isset($dailyMap[$dateIso]) && !empty($dailyMap[$dateIso]);

            if (!isset($targetMapCache[$monthKey])) {
                $effectiveTargetMap = [];
                foreach ($targetRows as $targetRow) {
                    $rowTargetMonth = (string)($targetRow['target_month'] ?? '');
                    if ($rowTargetMonth === '' || $rowTargetMonth > $monthKey) {
                        continue;
                    }
                    $machineId = (int)($targetRow['machine_id'] ?? 0);
                    $shiftId = (int)($targetRow['shift_id'] ?? 0);
                    if ($machineId <= 0 || $shiftId <= 0) {
                        continue;
                    }
                    $lookupKey = $machineId . '|' . $shiftId;
                    if (!isset($effectiveTargetMap[$lookupKey])) {
                        $effectiveTargetMap[$lookupKey] = [
                            'nominated_area' => (string)($targetRow['nominated_area'] ?? 'N'),
                            'penalty_amount' => (int)($targetRow['penalty_amount'] ?? 0),
                        ];
                    }
                }
                $targetMapCache[$monthKey] = $effectiveTargetMap;
            }

            $monthTargetMap = $targetMapCache[$monthKey];
            $usedSlots = 0;
            $targetSlots = 0;

            if ($hasDailyData) {
                foreach ($machineRows as $machineId) {
                    $shiftStmt = $conn->prepare('SELECT id FROM pmc_machine_shift WHERE station_id = ? LIMIT 3');
                    if ($shiftStmt) {
                        $shiftStmt->bind_param('i', $stationId);
                        $shiftStmt->execute();
                        $shiftRes = $shiftStmt->get_result();
                        while ($shiftRes && ($shiftRow = $shiftRes->fetch_assoc())) {
                            $shiftId = (int)($shiftRow['id'] ?? 0);
                            $lookupKey = $machineId . '|' . $shiftId;
                            if (!isset($monthTargetMap[$lookupKey])) {
                                continue;
                            }
                            $nominatedArea = (string)$monthTargetMap[$lookupKey]['nominated_area'];
                            $usedStatus = (string)($dailyMap[$dateIso][$machineId][$shiftId] ?? 'N');
                            $targetSlots++;
                            $isFailed = ($nominatedArea === 'Y' && $usedStatus !== 'Y');
                            if (!$isFailed) {
                                $usedSlots++;
                            }
                        }
                        $shiftStmt->close();
                    }
                }
            }

            $score = $targetSlots > 0 ? round(($usedSlots / $targetSlots) * 100, 2) : 0.0;
            $totalScore += $score;
        }

        $machineReportScore = $daysInSelectedMonth > 0 ? round($totalScore / $daysInSelectedMonth, 2) : 0.0;

        // Calculate Machine Penalty
        $penaltyType = 'non_floating';
        $penaltyTypeStmt = $conn->prepare('SELECT penalty_type FROM pmc_machine_penalty_type WHERE station_id = ? LIMIT 1');
        if ($penaltyTypeStmt) {
            $penaltyTypeStmt->bind_param('i', $stationId);
            $penaltyTypeStmt->execute();
            $penaltyTypeRes = $penaltyTypeStmt->get_result();
            $penaltyTypeRow = $penaltyTypeRes ? $penaltyTypeRes->fetch_assoc() : null;
            $penaltyTypeStmt->close();

            if ($penaltyTypeRow && in_array((string)($penaltyTypeRow['penalty_type'] ?? ''), ['floating', 'non_floating'], true)) {
                $penaltyType = (string)$penaltyTypeRow['penalty_type'];
            }
        }

        $totalMachineMonthPenalty = 0;
        $penaltyTargetMapCache = [];
        for ($day = 1; $day <= $daysInSelectedMonth; $day++) {
            $dateIso = sprintf('%s-%02d', substr($invoiceStartDate, 0, 7), $day);
            $monthKey = substr($invoiceStartDate, 0, 7) . '-01';
            $hasDailyData = isset($dailyMap[$dateIso]) && !empty($dailyMap[$dateIso]);

            if (!isset($penaltyTargetMapCache[$monthKey])) {
                $effectiveTargetMap = [];
                foreach ($targetRows as $targetRow) {
                    $rowTargetMonth = (string)($targetRow['target_month'] ?? '');
                    if ($rowTargetMonth === '' || $rowTargetMonth > $monthKey) {
                        continue;
                    }
                    $machineId = (int)($targetRow['machine_id'] ?? 0);
                    $shiftId = (int)($targetRow['shift_id'] ?? 0);
                    if ($machineId <= 0 || $shiftId <= 0) {
                        continue;
                    }
                    $lookupKey = $machineId . '|' . $shiftId;
                    if (!isset($effectiveTargetMap[$lookupKey])) {
                        $effectiveTargetMap[$lookupKey] = [
                            'nominated_area' => (string)($targetRow['nominated_area'] ?? 'N'),
                            'penalty_amount' => (int)($targetRow['penalty_amount'] ?? 0),
                        ];
                    }
                }
                $penaltyTargetMapCache[$monthKey] = $effectiveTargetMap;
            }

            $monthTargetMapPenalty = $penaltyTargetMapCache[$monthKey];
            $dayPenalty = 0;

            if ($hasDailyData) {
                foreach ($machineRows as $machineId) {
                    $machineHasMiss = false;
                    $machinePenaltyAmount = 0;

                    $shiftStmt = $conn->prepare('SELECT id FROM pmc_machine_shift WHERE station_id = ? LIMIT 3');
                    if ($shiftStmt) {
                        $shiftStmt->bind_param('i', $stationId);
                        $shiftStmt->execute();
                        $shiftRes = $shiftStmt->get_result();
                        while ($shiftRes && ($shiftRow = $shiftRes->fetch_assoc())) {
                            $shiftId = (int)($shiftRow['id'] ?? 0);
                            $lookupKey = $machineId . '|' . $shiftId;
                            if (!isset($monthTargetMapPenalty[$lookupKey])) {
                                continue;
                            }

                            $nominatedArea = (string)$monthTargetMapPenalty[$lookupKey]['nominated_area'];
                            $penaltyAmount = (int)$monthTargetMapPenalty[$lookupKey]['penalty_amount'];
                            $usedStatus = (string)($dailyMap[$dateIso][$machineId][$shiftId] ?? 'N');

                            if ($nominatedArea === 'Y' && $usedStatus !== 'Y') {
                                if ($penaltyType === 'floating') {
                                    $machineHasMiss = true;
                                    if ($penaltyAmount > $machinePenaltyAmount) {
                                        $machinePenaltyAmount = $penaltyAmount;
                                    }
                                } else {
                                    $dayPenalty += $penaltyAmount;
                                }
                            }
                        }
                        $shiftStmt->close();
                    }

                    if ($penaltyType === 'floating' && $machineHasMiss) {
                        $dayPenalty += $machinePenaltyAmount;
                    }
                }
            }

            $totalMachineMonthPenalty += $dayPenalty;
        }
    } else {
        $totalMachineMonthPenalty = 0;
    }

    $monthStart = $invoiceStartDate;
    $monthEnd = $invoiceEndDate;

    $roleTemplates = [
        ['shift' => 'General (Round the clock)', 'description' => 'Project Manager', 'default_norms' => 1],
        ['shift' => 'General (Round the clock)', 'description' => 'Driver', 'default_norms' => 1],
        ['shift' => 'General (Round the clock)', 'description' => 'Pest Control', 'default_norms' => 1],
        ['shift' => 'Shift 1', 'description' => 'Supervisor', 'default_norms' => 2],
        ['shift' => 'Shift 1', 'description' => 'Housekeeper', 'default_norms' => 45],
        ['shift' => 'Shift 2', 'description' => 'Supervisor', 'default_norms' => 2],
        ['shift' => 'Shift 2', 'description' => 'Housekeeper', 'default_norms' => 28],
        ['shift' => 'Shift 3', 'description' => 'Supervisor', 'default_norms' => 1],
        ['shift' => 'Shift 3', 'description' => 'Housekeeper', 'default_norms' => 10],
    ];

    $defaultNormsByRoleKey = [];
    foreach ($roleTemplates as $roleTemplate) {
        $templateKey = trim((string)$roleTemplate['shift']) . '|' . trim((string)$roleTemplate['description']);
        $defaultNormsByRoleKey[$templateKey] = (int)($roleTemplate['default_norms'] ?? 0);
    }

    $targetHistoryByRole = [];
    $targetStmt = $conn->prepare('SELECT t.target_date, s.shift_name, t.manpower_type AS description, t.target_qty AS norms_qty FROM pmc_manpower_target t INNER JOIN pmc_manpower_shift s ON s.id = t.shift_id WHERE t.station_id = ? AND t.target_date <= ? ORDER BY t.target_date ASC, t.id ASC');
    if ($targetStmt) {
        $targetStmt->bind_param('is', $stationId, $monthEnd);
        $targetStmt->execute();
        $targetRes = $targetStmt->get_result();
        while ($targetRes && ($row = $targetRes->fetch_assoc())) {
            $roleKey = trim((string)($row['shift_name'] ?? '')) . '|' . trim((string)($row['description'] ?? ''));
            $normsQty = isset($row['norms_qty']) ? (float)$row['norms_qty'] : 0.0;
            $effectiveFrom = (string)($row['target_date'] ?? '');
            if ($effectiveFrom !== '' && $roleKey !== '|') {
                if (!isset($targetHistoryByRole[$roleKey])) {
                    $targetHistoryByRole[$roleKey] = [];
                }
                $targetHistoryByRole[$roleKey][] = [
                    'effective_from' => $effectiveFrom,
                    'norms_qty' => $normsQty,
                ];
            }
        }
        $targetStmt->close();
    }

    $shiftNameById = [];
    $roleInfoByShiftTypeKey = [];
    $roleInfoByShiftNameTypeKey = [];
    $stationRolesByKey = [];

    $shiftStmt = $conn->prepare('SELECT id, shift_name FROM pmc_manpower_shift WHERE station_id = ?');
    if ($shiftStmt) {
        $shiftStmt->bind_param('i', $stationId);
        $shiftStmt->execute();
        $shiftRes = $shiftStmt->get_result();
        while ($shiftRes && ($shiftRow = $shiftRes->fetch_assoc())) {
            $sid = (int)($shiftRow['id'] ?? 0);
            $shiftName = trim((string)($shiftRow['shift_name'] ?? ''));
            if ($sid > 0 && $shiftName !== '') {
                $shiftNameById[$sid] = $shiftName;
            }
        }
        $shiftStmt->close();
    }

    $roleMapStmt = $conn->prepare('SELECT s.id AS shift_id, s.shift_name, t.id AS manpower_type_id, t.type_name FROM pmc_manpower_shift s INNER JOIN pmc_manpower_shift_type_map m ON m.shift_id = s.id AND m.station_id = s.station_id INNER JOIN pmc_manpower_type t ON t.id = m.manpower_type_id AND t.is_active = 1 WHERE s.station_id = ? ORDER BY s.shift_name ASC, t.type_name ASC');
    if ($roleMapStmt) {
        $roleMapStmt->bind_param('i', $stationId);
        $roleMapStmt->execute();
        $roleMapRes = $roleMapStmt->get_result();
        while ($roleMapRes && ($roleMapRow = $roleMapRes->fetch_assoc())) {
            $sid = (int)($roleMapRow['shift_id'] ?? 0);
            $shiftName = trim((string)($roleMapRow['shift_name'] ?? ''));
            $typeId = (int)($roleMapRow['manpower_type_id'] ?? 0);
            $typeName = trim((string)($roleMapRow['type_name'] ?? ''));
            if ($sid <= 0 || $typeId <= 0 || $shiftName === '' || $typeName === '') {
                continue;
            }

            $roleKey = $shiftName . '|' . $typeName;
            $roleInfo = [
                'shift' => $shiftName,
                'description' => $typeName,
                'manpower_type_id' => $typeId,
                'role_key' => $roleKey,
            ];

            $roleInfoByShiftTypeKey[$sid . '|' . $typeId] = $roleInfo;

            $nameTypeKey = strtolower($shiftName) . '|' . $typeId;
            if (!isset($roleInfoByShiftNameTypeKey[$nameTypeKey])) {
                $roleInfoByShiftNameTypeKey[$nameTypeKey] = $roleInfo;
            }

            if (!isset($stationRolesByKey[$roleKey])) {
                $stationRolesByKey[$roleKey] = [
                    'shift' => $shiftName,
                    'description' => $typeName,
                    'manpower_type_id' => $typeId,
                ];
            }
        }
        $roleMapStmt->close();
    }

    foreach ($roleTemplates as $roleTemplate) {
        $roleKey = trim((string)$roleTemplate['shift']) . '|' . trim((string)$roleTemplate['description']);
    }

    $providedParameterId = 0;
    $absentParameterId = 0;
    $withoutDressParameterId = 0;
    $withoutGearParameterId = 0;

    $parameterRows = [];
    $paramRes = $conn->query('SELECT id, parameter_name FROM pmc_manpower_parameters ORDER BY id ASC');
    while ($paramRes && ($paramRow = $paramRes->fetch_assoc())) {
        $parameterRows[] = $paramRow;
    }

    foreach ($parameterRows as $paramRow) {
        $pid = (int)($paramRow['id'] ?? 0);
        $pname = trim((string)($paramRow['parameter_name'] ?? ''));
        if ($pid <= 0 || $pname === '') {
            continue;
        }

        $normalized = strtolower($pname);
        if ($providedParameterId === 0 && strpos($normalized, 'contractor') !== false) {
            $providedParameterId = $pid;
        }
        if ($absentParameterId === 0 && strpos($normalized, 'absent') !== false) {
            $absentParameterId = $pid;
        }
        if ($withoutDressParameterId === 0 && (strpos($normalized, 'dress') !== false || strpos($normalized, 'id card') !== false || strpos($normalized, 'batch') !== false)) {
            $withoutDressParameterId = $pid;
        }
        if ($withoutGearParameterId === 0 && (strpos($normalized, 'protective') !== false || strpos($normalized, 'gear') !== false)) {
            $withoutGearParameterId = $pid;
        }
    }

    $reportByDateRole = [];
    $reportStmt = $conn->prepare(
        'SELECT r.report_date, r.shift_id, r.manpower_type_id, r.parameter_id, r.quantity
         FROM pmc_manpower_report r
         INNER JOIN (
             SELECT report_date, shift_id, manpower_type_id, parameter_id, MAX(id) AS max_id
             FROM pmc_manpower_report
             WHERE station_id = ? AND report_date BETWEEN ? AND ?
             GROUP BY report_date, shift_id, manpower_type_id, parameter_id
         ) x ON x.max_id = r.id
         WHERE r.station_id = ?
         ORDER BY r.report_date ASC, r.shift_id ASC, r.manpower_type_id ASC, r.parameter_id ASC'
    );
    if ($reportStmt) {
        $reportStmt->bind_param('issi', $stationId, $monthStart, $monthEnd, $stationId);
        $reportStmt->execute();
        $reportRes = $reportStmt->get_result();
        while ($reportRes && ($reportRow = $reportRes->fetch_assoc())) {
            $dateIso = (string)($reportRow['report_date'] ?? '');
            $sid = (int)($reportRow['shift_id'] ?? 0);
            $typeId = (int)($reportRow['manpower_type_id'] ?? 0);
            $parameterId = (int)($reportRow['parameter_id'] ?? 0);
            $qty = max(0, (int)round((float)($reportRow['quantity'] ?? 0)));
            if ($dateIso === '' || $sid <= 0 || $typeId <= 0 || $parameterId <= 0) {
                continue;
            }

            $roleInfo = null;
            $shiftTypeKey = $sid . '|' . $typeId;
            if (isset($roleInfoByShiftTypeKey[$shiftTypeKey])) {
                $roleInfo = $roleInfoByShiftTypeKey[$shiftTypeKey];
            } elseif (isset($shiftNameById[$sid])) {
                $nameTypeKey = strtolower(trim((string)$shiftNameById[$sid])) . '|' . $typeId;
                if (isset($roleInfoByShiftNameTypeKey[$nameTypeKey])) {
                    $roleInfo = $roleInfoByShiftNameTypeKey[$nameTypeKey];
                }
            }

            if (!$roleInfo || !isset($roleInfo['role_key'])) {
                continue;
            }

            $roleKey = (string)$roleInfo['role_key'];
            if (!isset($reportByDateRole[$dateIso])) {
                $reportByDateRole[$dateIso] = [];
            }
            if (!isset($reportByDateRole[$dateIso][$roleKey])) {
                $reportByDateRole[$dateIso][$roleKey] = [
                    'provided' => 0,
                    'absent' => 0,
                    'without_dress' => 0,
                    'without_gear' => 0,
                ];
            }

            if ($providedParameterId > 0 && $parameterId === $providedParameterId) {
                $reportByDateRole[$dateIso][$roleKey]['provided'] = $qty;
            } elseif ($absentParameterId > 0 && $parameterId === $absentParameterId) {
                $reportByDateRole[$dateIso][$roleKey]['absent'] = $qty;
            } elseif ($withoutDressParameterId > 0 && $parameterId === $withoutDressParameterId) {
                $reportByDateRole[$dateIso][$roleKey]['without_dress'] = $qty;
            } elseif ($withoutGearParameterId > 0 && $parameterId === $withoutGearParameterId) {
                $reportByDateRole[$dateIso][$roleKey]['without_gear'] = $qty;
            }
        }
        $reportStmt->close();
    }

    $penaltyHistoryByTypeId = [];
    $penaltyHistoryByTypeName = [];
    if ($stationId > 0) {
        $penaltyStmt = $conn->prepare('SELECT manpower_type_id, manpower_type, absent_penalty, dress_code_penalty, gears_penalty, effective_from FROM pmc_manpower_penalty WHERE station_id = ? AND effective_from <= ? ORDER BY manpower_type_id ASC, manpower_type ASC, effective_from ASC, id ASC');
        if ($penaltyStmt) {
            $penaltyStmt->bind_param('is', $stationId, $monthEnd);
            $penaltyStmt->execute();
            $penaltyRes = $penaltyStmt->get_result();
            while ($penaltyRes && ($penaltyRow = $penaltyRes->fetch_assoc())) {
                $typeId = (int)($penaltyRow['manpower_type_id'] ?? 0);
                $typeName = trim((string)($penaltyRow['manpower_type'] ?? ''));
                $effectiveFrom = (string)($penaltyRow['effective_from'] ?? '');
                if ($effectiveFrom === '') {
                    continue;
                }

                $entry = [
                    'effective_from' => $effectiveFrom,
                    'absent_penalty' => (int)round((float)($penaltyRow['absent_penalty'] ?? 0)),
                    'dress_code_penalty' => (int)round((float)($penaltyRow['dress_code_penalty'] ?? 0)),
                    'gears_penalty' => (int)round((float)($penaltyRow['gears_penalty'] ?? 0)),
                ];

                if ($typeId > 0) {
                    if (!isset($penaltyHistoryByTypeId[$typeId])) {
                        $penaltyHistoryByTypeId[$typeId] = [];
                    }
                    $penaltyHistoryByTypeId[$typeId][] = $entry;
                }

                if ($typeName !== '') {
                    if (!isset($penaltyHistoryByTypeName[$typeName])) {
                        $penaltyHistoryByTypeName[$typeName] = [];
                    }
                    $penaltyHistoryByTypeName[$typeName][] = $entry;
                }
            }
            $penaltyStmt->close();
        }
    }

    if (!function_exists('resolveAbsentPenaltyRate')) {
        function resolveAbsentPenaltyRate(array $penaltyHistoryByTypeId, array $penaltyHistoryByTypeName, int $typeId, string $typeName, string $dateIso, int $fallbackRate): int
        {
            $selected = $fallbackRate;

            if ($typeId > 0 && isset($penaltyHistoryByTypeId[$typeId]) && is_array($penaltyHistoryByTypeId[$typeId])) {
                foreach ($penaltyHistoryByTypeId[$typeId] as $entry) {
                    $effectiveFrom = (string)($entry['effective_from'] ?? '');
                    if ($effectiveFrom !== '' && $effectiveFrom <= $dateIso) {
                        $selected = isset($entry['absent_penalty']) ? (int)$entry['absent_penalty'] : $selected;
                    }
                }
                return $selected;
            }

            if (isset($penaltyHistoryByTypeName[$typeName]) && is_array($penaltyHistoryByTypeName[$typeName])) {
                foreach ($penaltyHistoryByTypeName[$typeName] as $entry) {
                    $effectiveFrom = (string)($entry['effective_from'] ?? '');
                    if ($effectiveFrom !== '' && $effectiveFrom <= $dateIso) {
                        $selected = isset($entry['absent_penalty']) ? (int)$entry['absent_penalty'] : $selected;
                    }
                }
            }

            return $selected;
        }
    }

    if (!function_exists('resolvePenaltyRate')) {
        function resolvePenaltyRate(array $penaltyHistoryByTypeId, array $penaltyHistoryByTypeName, int $typeId, string $typeName, string $dateIso, string $fieldName, int $fallbackRate): int
        {
            $selected = $fallbackRate;

            if ($typeId > 0 && isset($penaltyHistoryByTypeId[$typeId]) && is_array($penaltyHistoryByTypeId[$typeId])) {
                foreach ($penaltyHistoryByTypeId[$typeId] as $entry) {
                    $effectiveFrom = (string)($entry['effective_from'] ?? '');
                    if ($effectiveFrom !== '' && $effectiveFrom <= $dateIso) {
                        $selected = isset($entry[$fieldName]) ? (int)$entry[$fieldName] : $selected;
                    }
                }

                return $selected;
            }

            if (isset($penaltyHistoryByTypeName[$typeName]) && is_array($penaltyHistoryByTypeName[$typeName])) {
                foreach ($penaltyHistoryByTypeName[$typeName] as $entry) {
                    $effectiveFrom = (string)($entry['effective_from'] ?? '');
                    if ($effectiveFrom !== '' && $effectiveFrom <= $dateIso) {
                        $selected = isset($entry[$fieldName]) ? (int)$entry[$fieldName] : $selected;
                    }
                }
            }

            return $selected;
        }
    }

    if (!function_exists('resolveTargetNorms')) {
        function resolveTargetNorms(array $targetHistoryByRole, string $roleKey, string $dateIso, int $fallbackNorms): int
        {
            if (!isset($targetHistoryByRole[$roleKey]) || !is_array($targetHistoryByRole[$roleKey])) {
                return $fallbackNorms;
            }

            $selected = $fallbackNorms;
            foreach ($targetHistoryByRole[$roleKey] as $entry) {
                $effectiveFrom = (string)($entry['effective_from'] ?? '');
                if ($effectiveFrom !== '' && $effectiveFrom <= $dateIso) {
                    $selected = isset($entry['norms_qty']) ? (int)round((float)$entry['norms_qty']) : $selected;
                }
            }

            return $selected;
        }
    }

    $totalMonthPenalty = 0;
    $totalMonthNorms = 0;
    $totalMonthActual = 0;

    $selectedYear = (int)substr($monthStart, 0, 4);
    $selectedMonth = (int)substr($monthStart, 5, 2);

    for ($day = 1; $day <= $daysInSelectedMonth; $day++) {
        $dateIso = sprintf('%04d-%02d-%02d', $selectedYear, $selectedMonth, $day);
        $hasReportData = isset($reportByDateRole[$dateIso]);

        $totalNorms = 0;
        $totalActual = 0;
        $totalAbsent = 0;
        $withoutDress = 0;
        $withoutGear = 0;
        $dayPenalty = 0;

        foreach ($stationRolesByKey as $roleKey => $roleMeta) {
            $norms = resolveTargetNorms($targetHistoryByRole, (string)$roleKey, (string)$dateIso, 0);
            if ($norms < 0) {
                $norms = 0;
            }

            $roleDayData = isset($reportByDateRole[$dateIso][$roleKey]) ? $reportByDateRole[$dateIso][$roleKey] : null;
            $provided = $roleDayData ? (int)($roleDayData['provided'] ?? 0) : 0;
            $absent = $roleDayData ? (int)($roleDayData['absent'] ?? 0) : 0;
            $roleWithoutDress = $roleDayData ? (int)($roleDayData['without_dress'] ?? 0) : 0;
            $roleWithoutGear = $roleDayData ? (int)($roleDayData['without_gear'] ?? 0) : 0;

            $actual = max(0, $provided - $absent);

            $typeId = isset($roleMeta['manpower_type_id']) ? (int)$roleMeta['manpower_type_id'] : 0;
            $typeName = isset($roleMeta['description']) ? (string)$roleMeta['description'] : '';
            $absentRate = resolveAbsentPenaltyRate($penaltyHistoryByTypeId, $penaltyHistoryByTypeName, $typeId, $typeName, (string)$dateIso, 0);
            $dressRate = resolvePenaltyRate($penaltyHistoryByTypeId, $penaltyHistoryByTypeName, $typeId, $typeName, (string)$dateIso, 'dress_code_penalty', 0);
            $gearRate = resolvePenaltyRate($penaltyHistoryByTypeId, $penaltyHistoryByTypeName, $typeId, $typeName, (string)$dateIso, 'gears_penalty', 0);
            $dayPenalty += ($absent * $absentRate);
            $dayPenalty += ($roleWithoutDress * $dressRate);
            $dayPenalty += ($roleWithoutGear * $gearRate);

            $totalNorms += $norms;
            $totalActual += $actual;
            $totalAbsent += $absent;
            $withoutDress += $roleWithoutDress;
            $withoutGear += $roleWithoutGear;
        }

        // No report submitted for this date: keep report-driven values at zero.
        if (!$hasReportData) {
            $totalActual = 0;
            $totalAbsent = 0;
            $withoutDress = 0;
            $withoutGear = 0;
            $dayPenalty = 0;
        }

        $totalMonthPenalty += $dayPenalty;
        $totalMonthNorms += $totalNorms;
        $totalMonthActual += $totalActual;
    }

    $monthlyManpowerScore = $totalMonthNorms > 0 ? round(($totalMonthActual / $totalMonthNorms) * 100, 2) : 0.0;

    $cleanlinessMonthStart = $invoiceStartDate;
    $cleanlinessMonthEnd = $invoiceEndDate;

    $cleanlinessShiftMap = [
        1 => ['id' => 1, 'name' => 'Shift 1'],
        2 => ['id' => 2, 'name' => 'Shift 2'],
        3 => ['id' => 3, 'name' => 'Shift 3'],
    ];

    $cleanlinessShiftIdToSlot = [
        1 => 1,
        2 => 2,
        3 => 3,
    ];

    if ($stationId > 0) {
        $shiftStmt = $conn->prepare("SELECT id, name FROM pmc_cleanliness_shift WHERE station_id = ? ORDER BY id ASC LIMIT 3");
        if ($shiftStmt) {
            $shiftStmt->bind_param('i', $stationId);
            $shiftStmt->execute();
            $shiftRes = $shiftStmt->get_result();
            $slot = 1;
            while ($shiftRes && ($shiftRow = $shiftRes->fetch_assoc()) && $slot <= 3) {
                $shiftName = trim((string)($shiftRow['name'] ?? ''));
                $cleanlinessShiftMap[$slot] = [
                    'id' => (int)$shiftRow['id'],
                    'name' => $shiftName !== '' ? $shiftName : ('Shift ' . $slot),
                ];
                $cleanlinessShiftIdToSlot[(int)$cleanlinessShiftMap[$slot]['id']] = $slot;
                $slot++;
            }
            $shiftStmt->close();

            while ($slot <= 3) {
                $cleanlinessShiftMap[$slot] = ['id' => 0, 'name' => 'Shift ' . $slot];
                $slot++;
            }
        }
    }

    $cleanlinessParameterMap = [];
    if ($stationId > 0) {
        $hasParameterTypeColumn = false;
        $columnResult = $conn->query("SHOW COLUMNS FROM pmc_cleanliness_parameters LIKE 'parameter_type'");
        if ($columnResult && $columnResult->num_rows > 0) {
            $hasParameterTypeColumn = true;
        }

        if ($hasParameterTypeColumn) {
            $parameterSql = "SELECT p.id, p.description, p.frequency, p.percentage_weightage, p.parameter_type
                FROM pmc_cleanliness_parameters p
                INNER JOIN pmc_cleanliness_shift_parameters sp ON sp.parameter_id = p.id
                INNER JOIN pmc_cleanliness_shift s ON s.id = sp.shift_id AND s.station_id = ?
                GROUP BY p.id
                ORDER BY p.id ASC";
        } else {
            $parameterSql = "SELECT p.id, p.description, p.frequency, p.percentage_weightage
                FROM pmc_cleanliness_parameters p
                INNER JOIN pmc_cleanliness_shift_parameters sp ON sp.parameter_id = p.id
                INNER JOIN pmc_cleanliness_shift s ON s.id = sp.shift_id AND s.station_id = ?
                GROUP BY p.id
                ORDER BY p.id ASC";
        }

        $paramStmt = $conn->prepare($parameterSql);
        if ($paramStmt) {
            $paramStmt->bind_param('i', $stationId);
            $paramStmt->execute();
            $parameterResult = $paramStmt->get_result();
            while ($param = $parameterResult->fetch_assoc()) {
                $parameterId = (int)$param['id'];
                $parameterType = strtolower(trim((string)($param['parameter_type'] ?? 'non_floating')));
                if ($parameterType !== 'floating') {
                    $parameterType = 'non_floating';
                }

                $cleanlinessParameterMap[$parameterId] = [
                    'description' => (string)$param['description'],
                    'frequency' => trim((string)($param['frequency'] ?? '')) !== '' ? (string)$param['frequency'] : 'N/A',
                    'weightage' => isset($param['percentage_weightage']) && $param['percentage_weightage'] !== null
                        ? (float)$param['percentage_weightage']
                        : 0.0,
                    'parameter_type' => $parameterType,
                    'target_1' => 0.0,
                    'target_2' => 0.0,
                    'target_3' => 0.0,
                    'achieved_1' => 0.0,
                    'achieved_2' => 0.0,
                    'achieved_3' => 0.0,
                ];
            }
            $paramStmt->close();
        }
    }

    $cleanlinessTargetMap = [];
    $cleanlinessEffectiveTargetByDateParam = [];
    $cleanlinessTargetHistoryByParam = [];
    if ($stationId > 0 && !empty($cleanlinessParameterMap)) {
        $targetStmt = $conn->prepare("SELECT parameter_id, target_date, target_total, work_qty_sqft, shift_1, shift_2, shift_3 FROM pmc_cleanliness_target_daily WHERE station_id = ? AND target_date <= ? ORDER BY parameter_id ASC, target_date ASC");
        if ($targetStmt) {
            $targetStmt->bind_param('is', $stationId, $cleanlinessMonthEnd);
            $targetStmt->execute();
            $targetRes = $targetStmt->get_result();
            while ($targetRes && ($targetRow = $targetRes->fetch_assoc())) {
                $parameterId = (int)($targetRow['parameter_id'] ?? 0);
                $targetDate = trim((string)($targetRow['target_date'] ?? ''));
                if ($parameterId <= 0 || $targetDate === '' || !isset($cleanlinessParameterMap[$parameterId])) {
                    continue;
                }

                $parameterType = (string)$cleanlinessParameterMap[$parameterId]['parameter_type'];

                if (!isset($cleanlinessTargetHistoryByParam[$parameterId])) {
                    $cleanlinessTargetHistoryByParam[$parameterId] = [];
                }

                $cleanlinessTargetHistoryByParam[$parameterId][] = [
                    'target_date' => $targetDate,
                    'parameter_type' => $parameterType,
                    'target_total' => (float)($targetRow['target_total'] ?? 0),
                    'work_qty_sqft' => (float)($targetRow['work_qty_sqft'] ?? 0),
                    'shift_1' => (float)($targetRow['shift_1'] ?? 0),
                    'shift_2' => (float)($targetRow['shift_2'] ?? 0),
                    'shift_3' => (float)($targetRow['shift_3'] ?? 0),
                ];
            }
            $targetStmt->close();
        }

        $selectedMonth = (int)date('n', strtotime($invoiceStartDate));
        $selectedYear = (int)date('Y', strtotime($invoiceStartDate));
        $daysInMonth = $daysInSelectedMonth;

        foreach ($cleanlinessParameterMap as $parameterId => $_) {
            if (empty($cleanlinessTargetHistoryByParam[$parameterId])) {
                continue;
            }

            $history = array_values($cleanlinessTargetHistoryByParam[$parameterId]);
            $historyIndex = 0;
            $historyCount = count($history);
            $activeTarget = null;

            for ($day = 1; $day <= $daysInMonth; $day++) {
                $dateIso = sprintf('%04d-%02d-%02d', $selectedYear, $selectedMonth, $day);

                while ($historyIndex < $historyCount && $history[$historyIndex]['target_date'] <= $dateIso) {
                    $activeTarget = $history[$historyIndex];
                    $historyIndex++;
                }

                if ($activeTarget === null) {
                    continue;
                }

                $cleanlinessEffectiveTargetByDateParam[$parameterId][$dateIso] = $activeTarget;

                if (!isset($cleanlinessTargetMap[$parameterId])) {
                    $cleanlinessTargetMap[$parameterId] = [
                        'parameter_type' => $activeTarget['parameter_type'],
                        'target_total' => 0.0,
                        'shift_1' => 0.0,
                        'shift_2' => 0.0,
                        'shift_3' => 0.0,
                        'work_qty_sqft' => 0.0,
                    ];
                }

                $cleanlinessTargetMap[$parameterId]['parameter_type'] = $activeTarget['parameter_type'];
                $cleanlinessTargetMap[$parameterId]['work_qty_sqft'] += (float)$activeTarget['work_qty_sqft'];

                if ($activeTarget['parameter_type'] === 'floating') {
                    $cleanlinessTargetMap[$parameterId]['target_total'] += (float)$activeTarget['target_total'];
                } else {
                    $cleanlinessTargetMap[$parameterId]['shift_1'] += (float)$activeTarget['shift_1'];
                    $cleanlinessTargetMap[$parameterId]['shift_2'] += (float)$activeTarget['shift_2'];
                    $cleanlinessTargetMap[$parameterId]['shift_3'] += (float)$activeTarget['shift_3'];
                }
            }
        }
    }

    $cleanlinessAchievementMap = [];
    $floatingDailyContributionMap = [];
    if ($stationId > 0 && !empty($cleanlinessParameterMap)) {
        $achievementStmt = $conn->prepare("SELECT parameter_id, shift_id, report_date, value, COALESCE(work_done_qty, 0) AS work_done_qty FROM pmc_cleanliness_report WHERE station_id = ? AND report_date BETWEEN ? AND ?");
        if ($achievementStmt) {
            $achievementStmt->bind_param('iss', $stationId, $cleanlinessMonthStart, $cleanlinessMonthEnd);
            $achievementStmt->execute();
            $achievementRes = $achievementStmt->get_result();
            while ($achievementRes && ($achievementRow = $achievementRes->fetch_assoc())) {
                $parameterId = (int)($achievementRow['parameter_id'] ?? 0);
                $shiftId = (int)($achievementRow['shift_id'] ?? 0);
                $reportDate = trim((string)($achievementRow['report_date'] ?? ''));
                $ynValue = (int)($achievementRow['value'] ?? 0);
                $workDoneQty = (float)($achievementRow['work_done_qty'] ?? 0);

                if ($parameterId <= 0 || !isset($cleanlinessParameterMap[$parameterId]) || !isset($cleanlinessShiftIdToSlot[$shiftId])) {
                    continue;
                }

                $slot = (int)$cleanlinessShiftIdToSlot[$shiftId];
                if (!isset($cleanlinessAchievementMap[$parameterId])) {
                    $cleanlinessAchievementMap[$parameterId] = [1 => 0.0, 2 => 0.0, 3 => 0.0];
                }

                $activeTarget = isset($cleanlinessEffectiveTargetByDateParam[$parameterId][$reportDate])
                    ? $cleanlinessEffectiveTargetByDateParam[$parameterId][$reportDate]
                    : null;
                $parameterType = $activeTarget !== null
                    ? (string)($activeTarget['parameter_type'] ?? 'non_floating')
                    : (string)($cleanlinessParameterMap[$parameterId]['parameter_type'] ?? 'non_floating');

                $contribution = 0.0;
                if ($parameterType === 'floating') {
                    $contribution = $ynValue === 1 ? 1.0 : 0.0;
                    if ($contribution === 0.0 && $workDoneQty > 0) {
                        $targetWorkQty = $activeTarget !== null ? (float)($activeTarget['work_qty_sqft'] ?? 0) : 0.0;
                        if ($targetWorkQty > 0) {
                            $contribution = min(1.0, round($workDoneQty / $targetWorkQty, 4));
                        }
                    }

                    if ($contribution > 0.0 && $reportDate !== '') {
                        if (!isset($floatingDailyContributionMap[$parameterId])) {
                            $floatingDailyContributionMap[$parameterId] = [];
                        }
                        $existing = isset($floatingDailyContributionMap[$parameterId][$reportDate])
                            ? (float)$floatingDailyContributionMap[$parameterId][$reportDate]
                            : 0.0;
                        if ($contribution > $existing) {
                            $floatingDailyContributionMap[$parameterId][$reportDate] = $contribution;
                        }
                    }
                    continue;
                } else {
                    if ($ynValue === 1 && $activeTarget !== null) {
                        $contribution = max(0.0, (float)($activeTarget['shift_' . $slot] ?? 0));
                    }
                }

                $cleanlinessAchievementMap[$parameterId][$slot] += $contribution;
            }
            $achievementStmt->close();
        }

        foreach ($floatingDailyContributionMap as $parameterId => $dateMap) {
            if (!isset($cleanlinessAchievementMap[$parameterId])) {
                $cleanlinessAchievementMap[$parameterId] = [1 => 0.0, 2 => 0.0, 3 => 0.0];
            }
            foreach ($dateMap as $dailyContribution) {
                $cleanlinessAchievementMap[$parameterId][1] += (float)$dailyContribution;
            }
        }
    }

    $cleanlinessMonthlyFinalScore = 0.0;
    foreach ($cleanlinessParameterMap as $parameterId => $parameterRow) {
        $targetRow = isset($cleanlinessTargetMap[$parameterId])
            ? $cleanlinessTargetMap[$parameterId]
            : ['parameter_type' => 'non_floating', 'target_total' => 0.0, 'shift_1' => 0.0, 'shift_2' => 0.0, 'shift_3' => 0.0, 'work_qty_sqft' => 0.0];
        $achievementRow = isset($cleanlinessAchievementMap[$parameterId]) ? $cleanlinessAchievementMap[$parameterId] : [1 => 0.0, 2 => 0.0, 3 => 0.0];

        $parameterType = (string)$targetRow['parameter_type'];
        $targetTotal = 0.0;
        $achievedTotal = 0.0;

        if ($parameterType === 'floating') {
            $targetTotal = (float)$targetRow['target_total'];
            $achievedTotal = (float)$achievementRow[1] + (float)$achievementRow[2] + (float)$achievementRow[3];
        } else {
            $t1 = (float)$targetRow['shift_1'];
            $t2 = (float)$targetRow['shift_2'];
            $t3 = (float)$targetRow['shift_3'];
            $a1 = min((float)$achievementRow[1], $t1);
            $a2 = min((float)$achievementRow[2], $t2);
            $a3 = min((float)$achievementRow[3], $t3);
            $targetTotal = $t1 + $t2 + $t3;
            $achievedTotal = $a1 + $a2 + $a3;
        }

        $finalScore = $targetTotal > 0 ? min(100.0, round(($achievedTotal / $targetTotal) * 100, 2)) : 0.0;
        $weightageAchieved = round($finalScore * ((float)$parameterRow['weightage'] / 100), 2);
        $cleanlinessMonthlyFinalScore += $weightageAchieved;
    }
}

// Calculate Chemical Monthly Score
if ($stationId > 0) {
    $shiftColumns = [
        1 => ['id' => 1, 'name' => 'Shift 1'],
        2 => ['id' => 2, 'name' => 'Shift 2'],
        3 => ['id' => 3, 'name' => 'Shift 3'],
    ];

    $shiftStmt = $conn->prepare('SELECT id, name FROM pmc_chemical_shift WHERE station_id = ? ORDER BY id ASC LIMIT 3');
    if ($shiftStmt) {
        $shiftStmt->bind_param('i', $stationId);
        $shiftStmt->execute();
        $shiftRes = $shiftStmt->get_result();
        $shiftColumns = [];
        $slot = 1;
        while ($shiftRes && ($shiftRow = $shiftRes->fetch_assoc()) && $slot <= 3) {
            $shiftColumns[$slot] = [
                'id' => (int)$shiftRow['id'],
                'name' => trim((string)$shiftRow['name']) !== '' ? (string)$shiftRow['name'] : ('Shift ' . $slot),
            ];
            $slot++;
        }
        $shiftStmt->close();

        while ($slot <= 3) {
            $shiftColumns[$slot] = ['id' => 0, 'name' => 'Shift ' . $slot];
            $slot++;
        }
    }

    $validShiftIds = [];
    $shiftIdToSlot = [];
    for ($slot = 1; $slot <= 3; $slot++) {
        $shiftId = (int)$shiftColumns[$slot]['id'];
        if ($shiftId > 0) {
            $validShiftIds[$slot] = $shiftId;
            $shiftIdToSlot[$shiftId] = $slot;
        }
    }

    $chemicalMaterialRows = [];
    if ($stationId > 0 && !empty($validShiftIds)) {
        $placeholders = implode(',', array_fill(0, count($validShiftIds), '?'));
        $types = str_repeat('i', count($validShiftIds));
        $sql = "SELECT DISTINCT cp.id, cp.description_of_material, cp.units
                FROM pmc_chemical_parameters cp
                INNER JOIN pmc_chemical_shift_parameters csp ON csp.chemical_parameter_id = cp.id
                WHERE csp.shift_id IN ($placeholders)
                ORDER BY cp.id ASC";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $params = array_values($validShiftIds);
            $bind = [$types];
            foreach ($params as $k => $v) {
                $bind[] = &$params[$k];
            }
            call_user_func_array([$stmt, 'bind_param'], $bind);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($result && ($row = $result->fetch_assoc())) {
                $chemicalMaterialRows[] = [
                    'id' => (int)$row['id'],
                    'description_of_material' => (string)$row['description_of_material'],
                    'units' => trim((string)($row['units'] ?? '')) !== '' ? (string)$row['units'] : 'Ltrs / Kgs',
                ];
            }
            $stmt->close();
        }
    }

    if (empty($chemicalMaterialRows)) {
        $fallbackResult = $conn->query('SELECT id, description_of_material, units FROM pmc_chemical_parameters ORDER BY id ASC');
        if ($fallbackResult) {
            while ($row = $fallbackResult->fetch_assoc()) {
                $chemicalMaterialRows[] = [
                    'id' => (int)$row['id'],
                    'description_of_material' => (string)$row['description_of_material'],
                    'units' => trim((string)($row['units'] ?? '')) !== '' ? (string)$row['units'] : 'Ltrs / Kgs',
                ];
            }
        }
    }

    $chemicalTargetMap = [];
    $chemicalTargetStmt = $conn->prepare('SELECT chemical_parameter_id, monthly_target, penalty FROM pmc_chemical_target WHERE station_id = ? AND target_year = ? AND target_month = ?');
    if ($chemicalTargetStmt) {
        $selectedMonthNum = (int)date('n', strtotime($invoiceStartDate));
        $selectedYearNum = (int)date('Y', strtotime($invoiceStartDate));
        $chemicalTargetStmt->bind_param('iii', $stationId, $selectedYearNum, $selectedMonthNum);
        $chemicalTargetStmt->execute();
        $chemicalTargetRes = $chemicalTargetStmt->get_result();
        while ($chemicalTargetRes && ($chemicalTargetRow = $chemicalTargetRes->fetch_assoc())) {
            $chemicalTargetMap[(int)$chemicalTargetRow['chemical_parameter_id']] = [
                'monthly_target' => (float)($chemicalTargetRow['monthly_target'] ?? 0),
                'penalty' => (float)($chemicalTargetRow['penalty'] ?? 0),
            ];
        }
        $chemicalTargetStmt->close();
    }

    $chemicalUsedMap = [];
    $chemicalUsedStmt = $conn->prepare('SELECT chemical_parameter_id, shift_id, SUM(quantity_used) AS qty FROM pmc_chemical_report WHERE station_id = ? AND MONTH(report_date) = ? AND YEAR(report_date) = ? GROUP BY chemical_parameter_id, shift_id');
    if ($chemicalUsedStmt) {
        $selectedMonthNum = (int)date('n', strtotime($invoiceStartDate));
        $selectedYearNum = (int)date('Y', strtotime($invoiceStartDate));
        $chemicalUsedStmt->bind_param('iii', $stationId, $selectedMonthNum, $selectedYearNum);
        $chemicalUsedStmt->execute();
        $chemicalUsedRes = $chemicalUsedStmt->get_result();
        while ($chemicalUsedRes && ($chemicalUsedRow = $chemicalUsedRes->fetch_assoc())) {
            $parameterId = (int)$chemicalUsedRow['chemical_parameter_id'];
            $shiftId = (int)$chemicalUsedRow['shift_id'];
            $slot = isset($shiftIdToSlot[$shiftId]) ? (int)$shiftIdToSlot[$shiftId] : 0;
            if ($slot > 0) {
                $chemicalUsedMap[$parameterId][$slot] = (float)($chemicalUsedRow['qty'] ?? 0);
            }
        }
        $chemicalUsedStmt->close();
    }

    $chemicalMonthlyScore = 0.0;
    $chemicalScoreCount = 0;
    foreach ($chemicalMaterialRows as $material) {
        $parameterId = (int)($material['id'] ?? 0);
        $targetQty = isset($chemicalTargetMap[$parameterId]['monthly_target']) ? (float)$chemicalTargetMap[$parameterId]['monthly_target'] : 0.0;
        $shift1Qty = isset($chemicalUsedMap[$parameterId][1]) ? (float)$chemicalUsedMap[$parameterId][1] : 0.0;
        $shift2Qty = isset($chemicalUsedMap[$parameterId][2]) ? (float)$chemicalUsedMap[$parameterId][2] : 0.0;
        $shift3Qty = isset($chemicalUsedMap[$parameterId][3]) ? (float)$chemicalUsedMap[$parameterId][3] : 0.0;
        $totalQty = $shift1Qty + $shift2Qty + $shift3Qty;

        if ($targetQty > 0) {
            $chemicalAchievedPercent = ($totalQty / $targetQty) * 100;
            if ($chemicalAchievedPercent > 100) {
                $chemicalAchievedPercent = 100;
            }
            $chemicalMonthlyScore += $chemicalAchievedPercent;
            $chemicalScoreCount++;
        }
    }
    if ($chemicalScoreCount > 0) {
        $chemicalMonthlyScore = $chemicalMonthlyScore / $chemicalScoreCount;
    } else {
        $chemicalMonthlyScore = 0;
    }

    // Compute total chemical penalty for parameters that have chemical report entries
    $chemicalTotalPenalty = 0.0;
    foreach ($chemicalMaterialRows as $material) {
        $pid = (int)($material['id'] ?? 0);
        $penaltyPerUnit = isset($chemicalTargetMap[$pid]['penalty']) ? (float)$chemicalTargetMap[$pid]['penalty'] : 0.0;
        $targetQty = isset($chemicalTargetMap[$pid]['monthly_target']) ? (float)$chemicalTargetMap[$pid]['monthly_target'] : 0.0;
        $shift1Qty = isset($chemicalUsedMap[$pid][1]) ? (float)$chemicalUsedMap[$pid][1] : 0.0;
        $shift2Qty = isset($chemicalUsedMap[$pid][2]) ? (float)$chemicalUsedMap[$pid][2] : 0.0;
        $shift3Qty = isset($chemicalUsedMap[$pid][3]) ? (float)$chemicalUsedMap[$pid][3] : 0.0;
        $totalQty = $shift1Qty + $shift2Qty + $shift3Qty;
        $shortfall = $targetQty - $totalQty;
        if ($shortfall > 0 && $penaltyPerUnit > 0) {
            $chemicalTotalPenalty += $shortfall * $penaltyPerUnit;
        }
    }

    // Calculate Feedback Monthly Score
    if ($stationId > 0) {
        // Fetch station feedback target and rating parameters
        $feedbackStationStmt = $conn->prepare('SELECT feedback_target FROM feedback_stations WHERE id = ?');
        if ($feedbackStationStmt) {
            $feedbackStationStmt->bind_param('i', $stationId);
            $feedbackStationStmt->execute();
            $feedbackStationRes = $feedbackStationStmt->get_result();
            $feedbackStationRow = $feedbackStationRes ? $feedbackStationRes->fetch_assoc() : null;
            $feedbackStationStmt->close();

            $dailyFeedbackTarget = (int)($feedbackStationRow['feedback_target'] ?? 0);
        } else {
            $dailyFeedbackTarget = 0;
        }

        // Fetch max rating score
        $feedbackRatingStmt = $conn->prepare('SELECT value FROM feedback_rating_parameters WHERE station_id = ?');
        if ($feedbackRatingStmt) {
            $feedbackRatingStmt->bind_param('i', $stationId);
            $feedbackRatingStmt->execute();
            $feedbackRatingRes = $feedbackRatingStmt->get_result();
            $feedbackRatingRow = $feedbackRatingRes ? $feedbackRatingRes->fetch_assoc() : null;
            $feedbackRatingStmt->close();

            $maxFeedbackRatingScore = (int)($feedbackRatingRow['value'] ?? 3);
        } else {
            $maxFeedbackRatingScore = 3;
        }

        // Fetch feedback data for the month
        $feedbackDataStmt = $conn->prepare('
            SELECT 
                ff.id AS form_id,
                GROUP_CONCAT(CONCAT(fa.rating)) AS ratings
            FROM feedback_form ff
            LEFT JOIN feedback_answers fa ON ff.id = fa.feedback_form_id
            WHERE ff.station_id = ?
            AND MONTH(ff.created_at) = ?
            AND YEAR(ff.created_at) = ?
            GROUP BY ff.id
        ');
        if ($feedbackDataStmt) {
            $feedbackMonthNum = (int)date('n', strtotime($invoiceStartDate));
            $feedbackYearNum = (int)date('Y', strtotime($invoiceStartDate));
            $feedbackDataStmt->bind_param('iii', $stationId, $feedbackMonthNum, $feedbackYearNum);
            $feedbackDataStmt->execute();
            $feedbackDataRes = $feedbackDataStmt->get_result();

            $totalFeedbacks = 0;
            $totalFeedbackScore = 0.0;
            $daysInMonth = (int)date('t', strtotime($invoiceStartDate));

            while ($feedbackDataRes && ($feedbackDataRow = $feedbackDataRes->fetch_assoc())) {
                $totalFeedbacks++;
                
                if (!empty($feedbackDataRow['ratings'])) {
                    $ratings = array_filter(explode(',', $feedbackDataRow['ratings']));
                    if (!empty($ratings)) {
                        $ratingSum = array_sum(array_map('intval', $ratings));
                        $ratingCount = count($ratings);
                        $individualScore = $ratingCount > 0 ? $ratingSum / $ratingCount : 0;
                        $totalFeedbackScore += $individualScore;
                    }
                }
            }
            $feedbackDataStmt->close();

            // Calculate feedback PSI
            $averageFeedbackScore = $totalFeedbacks > 0 ? $totalFeedbackScore / $totalFeedbacks : 0;
            $feedbackQualityPsi = ($averageFeedbackScore / $maxFeedbackRatingScore) * 100;
            
            // Expected feedbacks = daily target × days in month
            $totalExpectedFeedbacks = $daysInMonth * $dailyFeedbackTarget;
            
            // Quantity achievement capped at 100%
            $feedbackQuantityAchievement = $totalExpectedFeedbacks > 0 ? min(1.0, $totalFeedbacks / $totalExpectedFeedbacks) : 0;
            
            // Final PSI = Quality PSI × Quantity Achievement
            $feedbackMonthlyScore = $feedbackQualityPsi * $feedbackQuantityAchievement;
        }
    }
}

if ($stationId > 0) {
    $billingStmt = $conn->prepare(
        'SELECT id, report_key, report_name, weightage, display_order FROM pmc_billing WHERE station_id = ? AND enabled = 1 ORDER BY display_order ASC'
    );
    if ($billingStmt) {
        $billingStmt->bind_param('i', $stationId);
        $billingStmt->execute();
        $billingRes = $billingStmt->get_result();
        $sno = 1;
        $stationFourMergedRows = [];
        $stationThreeFixedWeight = 10.0;
        // Station 8: Chemical Report and Daily Machine Report share one combined 10% weightage.
        $stationEightMergedRows = [];
        $stationEightCombinedWeight = 10.0;
        while ($billingRes && ($billingRow = $billingRes->fetch_assoc())) {
            $weightage = (float)($billingRow['weightage'] ?? 0);
            $amount = 0;
            if ($billData['selected_month_budget'] > 0 && $weightage > 0) {
                $amount = ($billData['selected_month_budget'] * $weightage) / 100;
            }

            $score = 0;
            $reportKey = (string)($billingRow['report_key'] ?? '');
            if (stripos($reportKey, 'surprise') !== false) {
                $score = $dailySurpriseOverallScore;
            } elseif (stripos($reportKey, 'machine') !== false) {
                $score = $machineReportScore;
            } elseif (stripos($reportKey, 'manpower') !== false) {
                $score = $monthlyManpowerScore;
            } elseif (stripos($reportKey, 'cleanliness') !== false) {
                $score = $cleanlinessMonthlyFinalScore;
            } elseif (stripos($reportKey, 'chemical') !== false) {
                $score = $chemicalMonthlyScore;
            } elseif (stripos($reportKey, 'feedback') !== false) {
                $score = $feedbackMonthlyScore;
            }

            if ($stationId === 3 && in_array($reportKey, ['daily_machine_report', 'chemical_report'], true)) {
                $stationFourMergedRows[$reportKey] = [
                    'item' => (string)($billingRow['report_name'] ?? 'Report'),
                    'weightage' => $stationThreeFixedWeight,
                    'score' => $score,
                    'amount' => $billData['selected_month_budget'] > 0 ? round(($billData['selected_month_budget'] * $stationThreeFixedWeight) / 100, 2) : 0,
                ];
                continue;
            }

            if ($stationId === 8 && in_array($reportKey, ['daily_machine_report', 'chemical_report'], true)) {
                $stationEightMergedRows[$reportKey] = [
                    'item' => (string)($billingRow['report_name'] ?? 'Report'),
                    'score' => $score,
                ];
                continue;
            }

            $payableItems[] = [
                'sno' => $sno++,
                'item' => (string)($billingRow['report_name'] ?? 'Report'),
                'weightage' => $weightage,
                'score' => $score,
                'amount' => $amount,
            ];
        }

        if ($stationId === 3 && !empty($stationFourMergedRows)) {
            $machineRow = $stationFourMergedRows['daily_machine_report'] ?? null;
            $chemicalRow = $stationFourMergedRows['chemical_report'] ?? null;

            if ($machineRow && $chemicalRow) {
                $payableItems[] = [
                    'sno' => $sno++,
                    'item' => 'Daily Machine Report + Chemical Report',
                    'weightage' => $stationThreeFixedWeight * 2,
                    'score' => round(((float)$machineRow['score'] + (float)$chemicalRow['score']) / 2, 2),
                    'amount' => $billData['selected_month_budget'] > 0 ? round(($billData['selected_month_budget'] * ($stationThreeFixedWeight * 2)) / 100, 2) : 0,
                ];
            } else {
                foreach ($stationFourMergedRows as $row) {
                    $payableItems[] = [
                        'sno' => $sno++,
                        'item' => (string)$row['item'],
                        'weightage' => (float)$row['weightage'],
                        'score' => (float)$row['score'],
                        'amount' => (float)$row['amount'],
                    ];
                }
            }
        }

        // Static Station 8 rule: both reports together contribute exactly 10%.
        if ($stationId === 8 && !empty($stationEightMergedRows)) {
            $machineRow = $stationEightMergedRows['daily_machine_report'] ?? null;
            $chemicalRow = $stationEightMergedRows['chemical_report'] ?? null;

            if ($machineRow && $chemicalRow) {
                $payableItems[] = [
                    'sno' => $sno++,
                    'item' => 'Daily Machine Report + Chemical Report',
                    'weightage' => $stationEightCombinedWeight,
                    'score' => round(((float)$machineRow['score'] + (float)$chemicalRow['score']) / 2, 2),
                    'amount' => $billData['selected_month_budget'] > 0 ? round(($billData['selected_month_budget'] * $stationEightCombinedWeight) / 100, 2) : 0,
                ];
            } else {
                foreach ($stationEightMergedRows as $row) {
                    $payableItems[] = [
                        'sno' => $sno++,
                        'item' => (string)$row['item'],
                        'weightage' => $stationEightCombinedWeight,
                        'score' => (float)$row['score'],
                        'amount' => $billData['selected_month_budget'] > 0 ? round(($billData['selected_month_budget'] * $stationEightCombinedWeight) / 100, 2) : 0,
                    ];
                }
            }
        }

        $billingStmt->close();
    }
}

if (empty($payableItems)) {
    $payableItems = [
        ['sno' => 1, 'item' => 'NO BILLING RECORDS FOUND', 'weightage' => 0, 'score' => 0, 'amount' => 0],
    ];
}

$deductionItems = [];
if ($stationId > 0) {
    $deductionStmt = $conn->prepare(
        'SELECT 
            COALESCE(NULLIF(TRIM(pr.penalty_name), ""), NULLIF(TRIM(pp.penalty_name), ""), "Penalty") AS deduction_name,
            SUM(pr.penalty_amount) AS total_amount,
            MIN(pr.penalty_date) AS first_date
         FROM pmc_penalty_records pr
         LEFT JOIN pmc_penalty_parameters pp ON pp.id = pr.penalty_parameter_id
         WHERE pr.station_id = ? AND pr.penalty_date BETWEEN ? AND ?
         GROUP BY deduction_name
         ORDER BY first_date ASC, deduction_name ASC'
    );
    if ($deductionStmt) {
        $deductionStmt->bind_param('iss', $stationId, $invoiceStartDate, $invoiceEndDate);
        $deductionStmt->execute();
        $deductionRes = $deductionStmt->get_result();
        $sno = 1;
        while ($deductionRes && ($deductionRow = $deductionRes->fetch_assoc())) {
            $deductionItems[] = [
                'sno' => $sno++,
                'item' => (string)($deductionRow['deduction_name'] ?? 'Penalty'),
                'amount' => (float)($deductionRow['total_amount'] ?? 0),
            ];
        }
        $deductionStmt->close();
    }

    // Add Manpower Penalty only if manpower is enabled for billing
    $manpowerEnabled = false;
    $manpowerCheckStmt = $conn->prepare('SELECT id FROM pmc_billing WHERE station_id = ? AND enabled = 1 AND report_key LIKE ?');
    if ($manpowerCheckStmt) {
        $manpowerCheckKey = '%manpower%';
        $manpowerCheckStmt->bind_param('is', $stationId, $manpowerCheckKey);
        $manpowerCheckStmt->execute();
        $manpowerCheckRes = $manpowerCheckStmt->get_result();
        $manpowerEnabled = $manpowerCheckRes && $manpowerCheckRes->num_rows > 0;
        $manpowerCheckStmt->close();
    }

    if ($manpowerEnabled && $totalMonthPenalty > 0) {
        $deductionItems[] = [
            'sno' => count($deductionItems) + 1,
            'item' => 'Manpower Penalty',
            'amount' => (float)$totalMonthPenalty,
        ];
    }

    // Add Machine Penalty only if machine is enabled for billing
    $machineEnabled = false;
    $machineCheckStmt = $conn->prepare('SELECT id FROM pmc_billing WHERE station_id = ? AND enabled = 1 AND report_key LIKE ?');
    if ($machineCheckStmt) {
        $machineCheckKey = '%machine%';
        $machineCheckStmt->bind_param('is', $stationId, $machineCheckKey);
        $machineCheckStmt->execute();
        $machineCheckRes = $machineCheckStmt->get_result();
        $machineEnabled = $machineCheckRes && $machineCheckRes->num_rows > 0;
        $machineCheckStmt->close();
    }

    if ($machineEnabled && $totalMachineMonthPenalty > 0) {
        $deductionItems[] = [
            'sno' => count($deductionItems) + 1,
            'item' => 'Machine Penalty',
            'amount' => (float)$totalMachineMonthPenalty,
        ];
    }

    // Add Chemical Penalty only if chemical billing is enabled and there are chemical reports
    $chemicalEnabled = false;
    $chemicalCheckStmt = $conn->prepare('SELECT id FROM pmc_billing WHERE station_id = ? AND enabled = 1 AND report_key LIKE ?');
    if ($chemicalCheckStmt) {
        $chemicalCheckKey = '%chemical%';
        $chemicalCheckStmt->bind_param('is', $stationId, $chemicalCheckKey);
        $chemicalCheckStmt->execute();
        $chemicalCheckRes = $chemicalCheckStmt->get_result();
        $chemicalEnabled = $chemicalCheckRes && $chemicalCheckRes->num_rows > 0;
        $chemicalCheckStmt->close();
    }

    if ($chemicalEnabled && isset($chemicalTotalPenalty) && $chemicalTotalPenalty > 0) {
        $deductionItems[] = [
            'sno' => count($deductionItems) + 1,
            'item' => 'Chemical Penalty',
            'amount' => (float)$chemicalTotalPenalty,
        ];
    }
}

if (empty($deductionItems)) {
    $deductionItems = [
        ['sno' => 1, 'item' => 'NO PENALTY RECORDS FOUND', 'amount' => 0],
    ];
}

$totalPayable = array_sum(array_column($payableItems, 'amount'));
$earningsGstAmount = 0.0;
if ($stationId === 5) {
    $earningsGstAmount = round($billData['selected_month_budget'] * ($billData['gst'] / 100), 2);
    $totalPayable = round($totalPayable + $earningsGstAmount, 2);
}
$totalDeductions = array_sum(array_column($deductionItems, 'amount'));
$taxableAmount = $totalPayable - $totalDeductions;

// GST calculation will be done AFTER score-based deductions are applied
$finalGstAmount = 0;
$finalAmount = 0;

function numberToWords($num) {
    $ones = ['', 'ONE', 'TWO', 'THREE', 'FOUR', 'FIVE', 'SIX', 'SEVEN', 'EIGHT', 'NINE'];
    $teens = ['TEN', 'ELEVEN', 'TWELVE', 'THIRTEEN', 'FOURTEEN', 'FIFTEEN', 'SIXTEEN', 'SEVENTEEN', 'EIGHTEEN', 'NINETEEN'];
    $tens = ['', '', 'TWENTY', 'THIRTY', 'FORTY', 'FIFTY', 'SIXTY', 'SEVENTY', 'EIGHTY', 'NINETY'];
    $scales = ['', 'HUNDRED', 'THOUSAND', 'LAKH', 'CRORE'];
    
    if ($num == 0) return 'ZERO';
    
    $num = (int)$num;
    $words = '';
    
    if ($num >= 10000000) {
        $crore = intdiv($num, 10000000);
        $words .= numberToWords($crore) . ' CRORE ';
        $num %= 10000000;
    }
    
    if ($num >= 100000) {
        $lakh = intdiv($num, 100000);
        $words .= numberToWords($lakh) . ' LAKH ';
        $num %= 100000;
    }
    
    if ($num >= 1000) {
        $thousand = intdiv($num, 1000);
        $words .= numberToWords($thousand) . ' THOUSAND ';
        $num %= 1000;
    }
    
    if ($num >= 100) {
        $hundred = intdiv($num, 100);
        $words .= $ones[$hundred] . ' HUNDRED ';
        $num %= 100;
    }
    
    if ($num >= 20) {
        $ten = intdiv($num, 10);
        $words .= $tens[$ten] . ' ';
        $num %= 10;
        if ($num > 0) {
            $words .= $ones[$num] . ' ';
        }
    } elseif ($num >= 10) {
        $words .= $teens[$num - 10] . ' ';
    } elseif ($num > 0) {
        $words .= $ones[$num] . ' ';
    }
    
    return trim($words);
}

// Calculate totals for earnings section
$totalWeightage = 0;
$totalScored = 0;
foreach ($payableItems as $item) {
    if (isset($item['weightage']) && isset($item['score'])) {
        $totalWeightage += (float)$item['weightage'];
        $totalScored += (float)$item['score'];
    }
}
// Average the scored values if there are multiple items
$avgTotalScored = !empty($payableItems) ? ($totalScored / count($payableItems)) : 0;

// ===== APPLY SCORE-BASED DEDUCTIONS =====
// Use the avgTotalScored (from payable items) as the totalCalculatedScore
$totalCalculatedScore = round($avgTotalScored, 2);
$scoreDeductionPercentage = 0.0;
$appliedScoreCondition = null;
$scoreConditionApplied = false;
$scoreBasedDeductionAmount = 0.0;
$scoreBonusApplied = false;
$scoreBonusAmount = 0.0;

if ($stationId > 0 && $totalCalculatedScore > 0) {
    // Load and apply billing score conditions
    $conditionStmt = $conn->prepare(
        'SELECT id, min_score, max_score, deduction_percentage, description 
         FROM pmc_billing_score_conditions 
         WHERE station_id = ? AND is_active = 1 
         ORDER BY min_score DESC 
         LIMIT 10'
    );
    
    if ($conditionStmt) {
        $conditionStmt->bind_param('i', $stationId);
        $conditionStmt->execute();
        $conditionRes = $conditionStmt->get_result();
        
        while ($conditionRes && ($conditionRow = $conditionRes->fetch_assoc())) {
            $minScore = (float)($conditionRow['min_score'] ?? 0);
            $maxScore = (float)($conditionRow['max_score'] ?? 100);
            $deductionPercentage = (float)($conditionRow['deduction_percentage'] ?? 0);
            $description = (string)($conditionRow['description'] ?? '');
            
            // Check if total score falls within this range
            if ($totalCalculatedScore >= $minScore && $totalCalculatedScore <= $maxScore) {
                $scoreDeductionPercentage = $deductionPercentage;
                $appliedScoreCondition = [
                    'min_score' => $minScore,
                    'max_score' => $maxScore,
                    'deduction_percentage' => $deductionPercentage,
                    'description' => $description,
                ];
                $scoreConditionApplied = true;
                break;
            }
        }
        $conditionStmt->close();
    }
    
    // Calculate and apply score-based deduction to taxable amount
    if ($scoreConditionApplied && $scoreDeductionPercentage > 0) {
        $scoreBasedDeductionAmount = round($taxableAmount * ($scoreDeductionPercentage / 100), 2);
        $taxableAmount = round($taxableAmount - $scoreBasedDeductionAmount, 2);
    }

    // Station 3 bonus: apply a 5% uplift when the calculated score is above 95%.
    if ($stationId === 3 && $totalCalculatedScore > 95) {
        $scoreBonusAmount = round($taxableAmount * 0.05, 2);
        $taxableAmount = round($taxableAmount + $scoreBonusAmount, 2);
        $scoreBonusApplied = true;
    }
}

// ===== CALCULATE FINAL GST AND AMOUNT AFTER ALL DEDUCTIONS =====
// Now calculate GST on the final taxable amount (after all deductions including score-based)
$finalGstAmount = $stationId === 5
    ? 0.0
    : round($taxableAmount * ($billData['gst'] / 100), 2);
$finalAmount = $taxableAmount + $finalGstAmount;

$amountInWords = numberToWords((int)$finalAmount);
// ===== END SCORE-BASED DEDUCTIONS =====
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Billing Invoice</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css" integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css" integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css" />
    <style>
        .billing-page,
        .billing-page table,
        .billing-page input,
        .billing-page button {
            font-family: Arial, Helvetica, sans-serif;
        }

        .billing-page {
            padding: 12px;
            background: #f4f6f8;
        }

        .billing-toolbar {
            display: flex;
            justify-content: center;
            margin-bottom: 8px;
        }

        .billing-toolbar form {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            background: #edf1f5;
            border-radius: 10px;
            padding: 10px 14px;
            border: 1px solid #d2d8df;
        }

        .billing-toolbar label {
            font-size: 12px;
            font-weight: 700;
        }

        .billing-toolbar input {
            height: 30px;
            border: 1px solid #bbc5d0;
            border-radius: 6px;
            padding: 3px 8px;
            font-size: 12px;
        }

        .billing-btn {
            height: 30px;
            border: 0;
            border-radius: 6px;
            background: #3c8dbc;
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            padding: 0 12px;
            cursor: pointer;
        }

        .billing-btn:hover {
            background: #2d6a8f;
        }

        .billing-sheet {
            background: #fff;
            border: 1px solid #222;
            padding: 8px 10px;
            max-width: 190mm;
            margin: 0 auto;
            overflow: hidden;
            box-sizing: border-box;
            box-shadow: 0 4px 18px rgba(0, 0, 0, 0.08);
        }

        .sheet-heading {
            text-align: center;
            font-weight: 700;
            font-size: 15px;
            margin-bottom: 2px;
            color: #000;
        }

        .sheet-subtitle {
            text-align: center;
            font-size: 11px;
            font-weight: 700;
            margin-bottom: 4px;
            border-bottom: 1px solid #222;
            padding-bottom: 2px;
            color: #000;
        }

        .sheet-meta {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 6px;
            margin: 4px 0 6px;
            font-size: 10px;
        }

        .meta-block {
            border: 1px solid #222;
            padding: 5px 6px;
        }

        .meta-block-title {
            font-size: 9px;
            font-weight: 700;
            letter-spacing: 0.2px;
            margin-bottom: 3px;
            padding-bottom: 2px;
            border-bottom: 1px solid #999;
            text-transform: uppercase;
        }

        .meta-list {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .meta-row {
            display: flex;
            justify-content: flex-start;
            align-items: flex-start;
            gap: 6px;
            flex-wrap: nowrap;
            line-height: 1.1;
            border-bottom: 1px dotted #bbb;
            padding-bottom: 1px;
        }

        .meta-label {
            min-width: 0;
            flex: 0 0 42%;
            color: #000;
            font-weight: 700;
        }

        .meta-value {
            flex: 1;
            min-width: 0;
            text-align: right;
            font-weight: 700;
        }

        .billing-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 6px;
            font-size: 11px;
        }

        .billing-table th,
        .billing-table td {
            border: 1px solid #111;
            padding: 3px 4px;
            text-align: center;
        }

        .billing-table th {
            background: #f2f2f2;
            font-weight: 700;
            color: #000;
        }

        .billing-table td {
            height: 18px;
        }

        .col-item {
            text-align: left;
            padding-left: 4px;
        }

        .col-amount {
            text-align: right;
            padding-right: 4px;
        }

        .section-title {
            font-weight: 700;
            font-size: 11px;
            margin: 4px 0 3px 0;
            background: #f2f2f2;
            padding: 3px 4px;
            border: 1px solid #222;
            color: #000;
        }

        .total-row {
            font-weight: 700;
            background: #f7f7f7;
        }

        .summary-box {
            margin-top: 6px;
            font-size: 11px;
            font-weight: 700;
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            border-bottom: 1px solid #111;
            padding: 2px 0;
        }

        .summary-total {
            font-size: 12px;
            margin-top: 3px;
            padding: 4px;
            border: 1px solid #222;
            background: #f7f7f7;
        }

        .in-words {
            margin-top: 3px;
            font-size: 10px;
            text-align: center;
            font-weight: 700;
        }

        .footer-note {
            margin-top: 3px;
            text-align: center;
            font-size: 10px;
            color: #555;
        }

        @media (max-width: 991px) {
            .billing-page {
                padding: 8px;
            }

            .sheet-meta {
                grid-template-columns: 1fr;
            }

            .meta-label {
                flex-basis: 48%;
            }

            .billing-table th,
            .billing-table td,
            .section-title {
                font-size: 10px;
            }
        }

       @media print {
    @page {
        size: A4 portrait;
                margin: 8mm;
    }

    html,
    body {
        background: #fff !important;
        color: #000 !important;
        margin: 0 !important;
        padding: 0 !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    body * {
        visibility: hidden !important;
    }

    .billing-sheet,
    .billing-sheet * {
        visibility: visible !important;
    }

    .app-header,
    .app-sidebar,
    .app-footer,
    .billing-toolbar,
    .no-print {
        display: none !important;
    }

    .app-wrapper,
    .app-main,
    .app-content,
    .container-fluid,
    .billing-page {
        margin: 0 !important;
        padding: 0 !important;
        background: #fff !important;
        color: #000 !important;
        box-shadow: none !important;
        min-height: 0 !important;
        height: auto !important;
    }

    .billing-sheet {
        position: absolute !important;
        left: 0 !important;
        top: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
        padding: 4mm !important;
        margin: 0 !important;
        border: 1px solid #000 !important;
        overflow: visible !important;
        background: #fff !important;
        color: #000 !important;
        box-shadow: none !important;
        background-image: none !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .billing-sheet *,
    .billing-table *,
    .section-title,
    .summary-total,
    .total-row {
        background: #fff !important;
        background-image: none !important;
        color: #000 !important;
        box-shadow: none !important;
        text-shadow: none !important;
    }

    .billing-table,
    .billing-table th,
    .billing-table td,
    .section-title,
    .summary-total,
    .summary-row,
    .total-row {
        border-color: #000 !important;
    }

    .sheet-heading,
    .sheet-subtitle {
        color: #000 !important;
        border-color: #000 !important;
    }

    .sheet-meta {
        grid-template-columns: 1fr 1fr !important;
                gap: 6px !important;
        margin: 5mm 0 6mm !important;
    }

            .meta-block {
                border-color: #000 !important;
                padding: 5px 6px !important;
            }

            .meta-block-title {
                border-color: #000 !important;
                margin-bottom: 4px !important;
                padding-bottom: 3px !important;
            }

    .meta-row {
        border-bottom: 1px dotted #777 !important;
    }

    .billing-table {
        border-collapse: collapse !important;
        margin-bottom: 8px !important;
    }

    .section-title {
        padding: 3px 5px !important;
    }

    .summary-box {
        margin-top: 8px !important;
    }

    .footer-note {
        color: #000 !important;
    }
}
    </style>
</head>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
<div class="app-wrapper">
    <?php include 'header.php'; ?>

    <main class="app-main">
        <div class="app-content">
            <div class="container-fluid billing-page">
                <div class="billing-toolbar">
                    <form method="GET">
                        <label for="month">Month:</label>
                        <input id="month" type="month" name="month" value="<?= htmlspecialchars($invoiceMonth); ?>">
                        <button class="billing-btn" type="submit">Show Invoice</button>
                        <?php if (empty($isViewer)): ?><button class="billing-btn" type="button" onclick="window.location.href='impose_penalty.php'">Impose Penalty</button><?php endif; ?>
                        <button class="billing-btn" type="button" onclick="window.print()">Print</button>
                    </form>
                </div>

                <div class="billing-sheet">
                    <div class="sheet-heading">PMC BILL INVOICE</div>
                    
                    <div class="sheet-subtitle">PAYABLE AMOUNT DESCRIPTION OF SANITATION WORK AT <?= htmlspecialchars(strtoupper($stationName)); ?></div>

                    <div class="sheet-meta">
                        <div class="meta-block">
                            <div class="meta-block-title">Billing Summary</div>
                            <div class="meta-list">
                                <div class="meta-row">
                                    <span class="meta-label">Sanctioned Amount (Total)</span>
                                    <span class="meta-value"><?= htmlspecialchars(number_format($billData['sanctioned_amount'], 2)); ?></span>
                                </div>
                                <div class="meta-row">
                                    <span class="meta-label">Base Amount</span>
                                    <span class="meta-value"><?= htmlspecialchars(number_format($billData['base_amount'], 2)); ?></span>
                                </div>
                                <div class="meta-row">
                                    <span class="meta-label">GST (<?= htmlspecialchars(number_format($billData['gst'], 2)); ?>%)</span>
                                    <span class="meta-value"><?= htmlspecialchars(number_format($billData['gst_amount'], 2)); ?></span>
                                </div>
                                <div class="meta-row">
                                    <span class="meta-label">Contract Period</span>
                                    <span class="meta-value"><?= htmlspecialchars($billData['date_range']); ?></span>
                                </div>
                                <div class="meta-row">
                                    <span class="meta-label">No. of Days</span>
                                    <span class="meta-value"><?= htmlspecialchars($billData['no_of_days']); ?></span>
                                </div>
                                <?php if ($stationId === 5 && $billData['contract_tenure_months'] > 0): ?>
                                    <div class="meta-row">
                                        <span class="meta-label">Tenure in Months</span>
                                        <span class="meta-value"><?= htmlspecialchars($billData['contract_tenure_months']); ?></span>
                                    </div>
                                <?php endif; ?>
                                <div class="meta-row">
                                    <span class="meta-label">Per Day Budget</span>
                                    <span class="meta-value"><?= htmlspecialchars(number_format($billData['per_day_budget'], 2)); ?></span>
                                </div>
                                <div class="meta-row">
                                    <span class="meta-label">Billing Month</span>
                                    <span class="meta-value"><?= htmlspecialchars($billData['selected_month_label']); ?></span>
                                </div>
                                <div class="meta-row">
                                    <span class="meta-label">Monthly Budget</span>
                                    <span class="meta-value"><?= htmlspecialchars(number_format($billData['selected_month_budget'], 2)); ?> (<?= htmlspecialchars($billData['selected_month_days']); ?> days)</span>
                                </div>
                                <?php if ($stationId === 5): ?>
                                    <div class="meta-row">
                                        <span class="meta-label">Monthly Cost with GST</span>
                                        <span class="meta-value"><?= htmlspecialchars(number_format($billData['selected_month_budget_with_gst'], 2)); ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="meta-block">
                            <div class="meta-block-title">Contract Details</div>
                            <div class="meta-list">
                                <div class="meta-row">
                                    <span class="meta-label">M.O.</span>
                                    <span class="meta-value"><?= !empty(trim((string)$billData['mo_to_be_provided'])) && $billData['mo_to_be_provided'] !== 'MO-TO BE PROVIDED' ? htmlspecialchars($billData['mo_to_be_provided']) : 'N/A'; ?></span>
                                </div>
                                <div class="meta-row">
                                    <span class="meta-label">M.E. No.</span>
                                    <span class="meta-value">N/A</span>
                                </div>
                                <div class="meta-row">
                                    <span class="meta-label">Performance Guarantee</span>
                                    <span class="meta-value"><?= !empty(trim((string)$billData['performance_guarantee'])) ? htmlspecialchars($billData['performance_guarantee']) : 'N/A'; ?></span>
                                </div>
                                <div class="meta-row">
                                    <span class="meta-label">Contract Letter No.</span>
                                    <span class="meta-value"><?= !empty(trim((string)$billData['contract_letter_no'])) ? htmlspecialchars($billData['contract_letter_no']) : 'N/A'; ?></span>
                                </div>
                                <div class="meta-row">
                                    <span class="meta-label">Acceptance Letter No.</span>
                                    <span class="meta-value"><?= !empty(trim((string)$billData['acceptance_letter_no'])) ? htmlspecialchars($billData['acceptance_letter_no']) : 'N/A'; ?></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Payable Amount Section -->
                    <div class="section-title">S.NO | EARNINGS | WEIGHTAGE | SCORED | AMOUNT</div>

                    <table class="billing-table" aria-label="Payable amount details">
                        <thead>
                        <tr>
                            <th style="width: 5%;">S.NO</th>
                            <th style="width: 55%;">EARNINGS</th>
                            <th style="width: 10%;">WEIGHTAGE</th>
                            <th style="width: 10%;">SCORED</th>
                            <th style="width: 20%;">AMOUNT</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($payableItems as $item): ?>
                            <tr>
                                <td><?= $item['sno']; ?></td>
                                <td class="col-item"><?= htmlspecialchars($item['item']); ?></td>
                                <td><?= number_format($item['weightage'], 2); ?>%</td>
                                <td><?= number_format($item['score'], 2); ?>%</td>
                                <td class="col-amount"><?= number_format($item['amount'], 2); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($stationId === 5): ?>
                            <tr>
                                <td></td>
                                <td class="col-item">GST (<?= number_format($billData['gst'], 2); ?>%)</td>
                                <td></td>
                                <td></td>
                                <td class="col-amount"><?= number_format($earningsGstAmount, 2); ?></td>
                            </tr>
                        <?php endif; ?>
                        <tr class="total-row">
                            <td colspan="2" class="col-item"><strong>TOTAL</strong></td>
                            <td><strong><?= number_format($totalWeightage, 2); ?>%</strong></td>
                            <td><strong><?= number_format($avgTotalScored, 2); ?>%</strong></td>
                            <td class="col-amount"><strong><?= number_format($totalPayable, 2); ?></strong></td>
                        </tr>
                        </tbody>
                    </table>

                    <!-- Deductions Section -->
                    <div class="section-title">S.NO | DEDUCTIONS | AMOUNT</div>

                    <table class="billing-table" aria-label="Deductions details">
                        <thead>
                        <tr>
                            <th style="width: 5%;">S.NO</th>
                            <th style="width: 80%;">DEDUCTIONS</th>
                            <th style="width: 15%;">AMOUNT</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($deductionItems as $item): ?>
                            <tr>
                                <td><?= $item['sno']; ?></td>
                                <td class="col-item"><?= htmlspecialchars($item['item']); ?></td>
                                <td class="col-amount"><?= number_format($item['amount'], 2); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="total-row">
                            <td colspan="2" class="col-item"><strong>TOTAL</strong></td>
                            <td class="col-amount"><strong><?= number_format($totalDeductions, 2); ?></strong></td>
                        </tr>
                        </tbody>
                    </table>

                    <!-- Summary Section -->
                    <div class="summary-box">
                        <!-- Score Performance Section -->
                        <?php if ($totalCalculatedScore > 0 || $scoreConditionApplied): ?>
                            <div style="background-color: #f9f9f9; padding: 6px; margin-bottom: 8px; border: 1px solid #ddd; border-radius: 4px;">
                                <div style="font-weight: bold; margin-bottom: 4px; color: #333; font-size: 10px;">PERFORMANCE SCORE ANALYSIS</div>
                                <div style="font-size: 10px; line-height: 1.4; color: #555;">
                                    <div style="display: flex; justify-content: space-between; margin-bottom: 2px;">
                                        <span>Total Calculated Score:</span>
                                        <span style="font-weight: bold; color: #007bff;"><?= number_format($totalCalculatedScore, 2); ?>%</span>
                                    </div>
                                    <?php if ($scoreConditionApplied && $appliedScoreCondition): ?>
                                        <div style="display: flex; justify-content: space-between; margin-bottom: 2px;">
                                            <span>Applicable Range:</span>
                                            <span><?= number_format($appliedScoreCondition['min_score'], 2); ?> - <?= number_format($appliedScoreCondition['max_score'], 2); ?>%</span>
                                        </div>
                                        <div style="display: flex; justify-content: space-between; margin-bottom: 2px;">
                                            <span>Description:</span>
                                            <span><?= htmlspecialchars($appliedScoreCondition['description']); ?></span>
                                        </div>
                                        <div style="display: flex; justify-content: space-between; margin-bottom: 2px; border-top: 1px solid #ddd; padding-top: 2px;">
                                            <span><strong>Deduction Applied:</strong></span>
                                            <span style="font-weight: bold; color: #dc3545;"><?= number_format($appliedScoreCondition['deduction_percentage'], 2); ?>%</span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="summary-row">
                            <span>TOTAL PAYABLE AMOUNT:</span>
                            <span><?= number_format($totalPayable, 2); ?></span>
                        </div>
                        <div class="summary-row">
                            <span>Less: DEDUCTIONS:</span>
                            <span><?= number_format($totalDeductions, 2); ?></span>
                        </div>
                        <?php if ($scoreConditionApplied && $scoreBasedDeductionAmount > 0): ?>
                            <div class="summary-row">
                                <span>Less: SCORE-BASED DEDUCTION (<?= number_format($appliedScoreCondition['deduction_percentage'], 2); ?>%):</span>
                                <span style="color: #dc3545;"><?= number_format($scoreBasedDeductionAmount, 2); ?></span>
                            </div>
                        <?php endif; ?>
                        <?php if ($scoreBonusApplied && $scoreBonusAmount > 0): ?>
                            <div class="summary-row">
                                <span>Add: SCORE BONUS (5%):</span>
                                <span style="color: #198754;">+<?= number_format($scoreBonusAmount, 2); ?></span>
                            </div>
                        <?php endif; ?>
                        <div class="summary-row">
                            <span>TAXABLE AMOUNT (After Deductions):</span>
                            <span><?= number_format($taxableAmount, 2); ?></span>
                        </div>
                        <div class="summary-row">
                            <span><?= $stationId === 5 ? 'GST (included in earnings total):' : 'GST (' . htmlspecialchars(number_format($billData['gst'], 2)) . '%) on Taxable Amount:'; ?></span>
                            <span><?= number_format($finalGstAmount, 2); ?></span>
                        </div>
                        <div class="summary-row" style="border-top: 2px solid #000; padding-top: 8px; font-weight: bold;">
                            <span>TOTAL PAYABLE AMOUNT:</span>
                            <span><?= number_format($finalAmount, 2); ?></span>
                        </div>
                        <div class="summary-row">
                            <span>TOTAL ROUND OFF OF PAYABLE AMOUNT:</span>
                            <span><?= number_format($finalAmount, 0); ?></span>
                        </div>
                    </div>

                    <div class="in-words">
                        IN WORDS: <?= htmlspecialchars($amountInWords); ?> RUPEES
                    </div>

                    <div class="footer-note">
                        THIS IS A COMPUTER GENERATED INVOICE AND NO SIGNATURE IS REQUIRED.
                    </div>

                    <div style="text-align: center; margin-top: 20px;">
                        <button class="billing-btn" onclick="window.print()" style="margin-right: 10px;">Print</button>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <?php include 'footer.php'; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/browser/overlayscrollbars.browser.es6.min.js" integrity="sha256-H2VM8BBeqN4Z4amoQvWDZNWQpjyGcxd//DJw2a0f2mQ=" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js" integrity="sha256-whL0tQWoY1Ku1iskjFecJ8pN4P+xgoI6d8x0Gn8ZsTs=" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.min.js" integrity="sha256-3gQJlmmLWy+8mPLbtQQcSa5s9/wXagEj+qr74E2ZkeU=" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/js/adminlte.js"></script>
</body>
</html>
