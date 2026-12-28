<?php
// Expects $conn and $stationId to be available.
// Sets: $dailySurpriseOverallScore, $machineReportScore, $monthlyManpowerScore,
// $cleanlinessMonthlyFinalScore, $chemicalMonthlyScore, $feedbackMonthlyScore

if (!isset($stationId)) {
    $stationId = isset($_SESSION['stationId']) ? (int)$_SESSION['stationId'] : 0;
}

$invoiceMonth = isset($_GET['month']) ? trim((string)$_GET['month']) : date('Y-m');
$invoiceStartDate = date('Y-m-01', strtotime($invoiceMonth . '-01'));
$invoiceEndDate = date('Y-m-t', strtotime($invoiceMonth . '-01'));

$dailySurpriseOverallScore = 0.0;
$machineReportScore = 0.0;
$monthlyManpowerScore = 0.0;
$cleanlinessMonthlyFinalScore = 0.0;
$chemicalMonthlyScore = 0.0;
$feedbackMonthlyScore = 0.0;

if ($stationId > 0) {
    $daysInSelectedMonth = (int)date('t', strtotime($invoiceStartDate));

    // Daily surprise
    $targetStmt = $conn->prepare('SELECT COUNT(*) AS item_count FROM pmc_surprise_sub_parameter WHERE station_id = ?');
    $dailyAchievableTotal = 0;
    $monthlyAchievableTotal = 0;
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

    // Machine score (simplified copy from billing-invoice)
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

        $targetRows = [];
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
    }

    // --- Manpower calculations (Aligned with manpower_summary.php) ---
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

    // --- Cleanliness calculations (Aligned with daily_performance_summary.php) ---
    $cleanlinessMonthlyFinalScore = 0.0;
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

    // --- Chemical calculations (Aligned with chemical_summary.php) ---
    $chemicalMonthlyScore = 0.0;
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
    }


    // Feedback
    $feedbackMonthlyScore = 0.0;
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

        $averageFeedbackScore = $totalFeedbacks > 0 ? $totalFeedbackScore / $totalFeedbacks : 0;
        $feedbackQualityPsi = ($averageFeedbackScore / $maxFeedbackRatingScore) * 100;
        $totalExpectedFeedbacks = $daysInMonth * $dailyFeedbackTarget;
        $feedbackQuantityAchievement = $totalExpectedFeedbacks > 0 ? min(1.0, $totalFeedbacks / $totalExpectedFeedbacks) : 0;
        $feedbackMonthlyScore = $feedbackQualityPsi * $feedbackQuantityAchievement;
    }

        // --- Feedback Trend (last 7 days) ---
        $feedbackTrend = [];
        $trendDates = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $trendDates[] = $d;
            $feedbackTrend[$d] = 0.0;
        }

        $trendStart = $trendDates[0];
        $trendEnd = end($trendDates);

        $formTrendStmt = $conn->prepare(
            'SELECT ff.id AS form_id, DATE(ff.created_at) AS d, GROUP_CONCAT(fa.rating) AS ratings
             FROM feedback_form ff
             LEFT JOIN feedback_answers fa ON ff.id = fa.feedback_form_id
             WHERE ff.station_id = ?
               AND DATE(ff.created_at) BETWEEN ? AND ?
             GROUP BY ff.id'
        );
        if ($formTrendStmt) {
            $formTrendStmt->bind_param('iss', $stationId, $trendStart, $trendEnd);
            $formTrendStmt->execute();
            $formTrendRes = $formTrendStmt->get_result();

            $sumByDate = [];
            $countByDate = [];
            while ($formTrendRes && ($frow = $formTrendRes->fetch_assoc())) {
                $d = (string)($frow['d'] ?? '');
                if ($d === '') continue;
                $ratings = [];
                if (!empty($frow['ratings'])) {
                    $parts = array_filter(explode(',', $frow['ratings']));
                    foreach ($parts as $p) {
                        $ratings[] = (int)$p;
                    }
                }
                if (empty($ratings)) continue;
                $mean = array_sum($ratings) / count($ratings);
                $percent = $maxFeedbackRatingScore > 0 ? ($mean / $maxFeedbackRatingScore) * 100 : 0;

                if (!isset($sumByDate[$d])) { $sumByDate[$d] = 0; $countByDate[$d] = 0; }
                $sumByDate[$d] += $percent;
                $countByDate[$d]++;
            }
            $formTrendStmt->close();

            foreach ($trendDates as $d) {
                if (isset($sumByDate[$d]) && $countByDate[$d] > 0) {
                    $feedbackTrend[$d] = round($sumByDate[$d] / $countByDate[$d], 2);
                } else {
                    $feedbackTrend[$d] = 0.0;
                }
            }
        }

        // --- Score Distribution for the selected month ---
        $feedbackDistribution = [
            'Excellent' => 0,
            'Very Good' => 0,
            'Good' => 0,
            'Average' => 0,
        ];

        $distStmt = $conn->prepare(
            'SELECT ff.id AS form_id, GROUP_CONCAT(fa.rating) AS ratings
             FROM feedback_form ff
             LEFT JOIN feedback_answers fa ON ff.id = fa.feedback_form_id
             WHERE ff.station_id = ?
               AND DATE(ff.created_at) BETWEEN ? AND ?
             GROUP BY ff.id'
        );
        if ($distStmt) {
            $distStart = $invoiceStartDate;
            $distEnd = $invoiceEndDate;
            $distStmt->bind_param('iss', $stationId, $distStart, $distEnd);
            $distStmt->execute();
            $distRes = $distStmt->get_result();
            while ($distRes && ($drow = $distRes->fetch_assoc())) {
                $ratings = [];
                if (!empty($drow['ratings'])) {
                    $parts = array_filter(explode(',', $drow['ratings']));
                    foreach ($parts as $p) { $ratings[] = (int)$p; }
                }
                if (empty($ratings)) continue;
                $mean = array_sum($ratings) / count($ratings);
                $percent = $maxFeedbackRatingScore > 0 ? ($mean / $maxFeedbackRatingScore) * 100 : 0;

                if ($percent >= 90) {
                    $feedbackDistribution['Excellent']++;
                } elseif ($percent >= 75) {
                    $feedbackDistribution['Very Good']++;
                } elseif ($percent >= 60) {
                    $feedbackDistribution['Good']++;
                } else {
                    $feedbackDistribution['Average']++;
                }
            }
            $distStmt->close();
        }
}

// Expose mapped variable names used by the dashboard
$dailySurpriseOverallScore = isset($dailySurpriseOverallScore) ? $dailySurpriseOverallScore : 0.0;
$machineReportScore = isset($machineReportScore) ? $machineReportScore : 0.0;
$monthlyManpowerScore = isset($monthlyManpowerScore) ? $monthlyManpowerScore : 0.0;
$cleanlinessMonthlyFinalScore = isset($cleanlinessMonthlyFinalScore) ? $cleanlinessMonthlyFinalScore : 0.0;
$chemicalMonthlyScore = isset($chemicalMonthlyScore) ? $chemicalMonthlyScore : 0.0;
$feedbackMonthlyScore = isset($feedbackMonthlyScore) ? $feedbackMonthlyScore : 0.0;

?>
