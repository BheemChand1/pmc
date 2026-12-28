<?php
session_save_path('/tmp');
session_start();

if (!isset($_SESSION['userId']) || empty($_SESSION['userId'])) {
	header('Location: ../login.php');
	exit();
}

require_once __DIR__ . '/../config.php';

$stationId = isset($_SESSION['stationId']) ? (int)$_SESSION['stationId'] : 0;
$userId = isset($_SESSION['userId']) ? (int)$_SESSION['userId'] : 0;

$fromDate = isset($_GET['from_date']) ? trim((string)$_GET['from_date']) : date('Y-m-d');
$toDate = isset($_GET['to_date']) ? trim((string)$_GET['to_date']) : date('Y-m-d');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
	$fromDate = date('Y-m-d');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
	$toDate = date('Y-m-d');
}
if ($fromDate > $toDate) {
	$tmpDate = $fromDate;
	$fromDate = $toDate;
	$toDate = $tmpDate;
}

$reportMeta = [
	'date' => date('d M Y'),
	'division' => 'N/A',
	'station' => 'N/A',
	'contractor' => 'N/A',
	'tokenId' => 'N/A',
	'auditor' => trim((string)($_SESSION['pmc_name'] ?? '')),
];

$shiftColumns = [
	1 => ['id' => 1, 'name' => 'Shift 1'],
	2 => ['id' => 2, 'name' => 'Shift 2'],
	3 => ['id' => 3, 'name' => 'Shift 3'],
];

$selectedToken = '';
$selectedReportDate = '';
$globalRemark = '';
$reportRows = [];
$dataMessage = '';
$remarkViewUrl = '';
$targetMonth = (int)date('n');
$targetYear = (int)date('Y');
$targetDate = date('Y-m-d');
$shiftAuditors = [
	1 => 'N/A',
	2 => 'N/A',
	3 => 'N/A',
];

$daySheets = [];

if ($stationId > 0) {
	$stationStmt = $conn->prepare("SELECT st.station_name, st.short_name, dv.division_name FROM pmc_station st LEFT JOIN pmc_division dv ON st.division_id = dv.division_id WHERE st.station_id = ? LIMIT 1");
	if ($stationStmt) {
		$stationStmt->bind_param('i', $stationId);
		$stationStmt->execute();
		$stationRes = $stationStmt->get_result();
		$stationRow = $stationRes ? $stationRes->fetch_assoc() : null;
		$stationStmt->close();

		if ($stationRow) {
			$stationName = trim((string)($stationRow['station_name'] ?? ''));
			$stationCode = trim((string)($stationRow['short_name'] ?? ''));
			$reportMeta['station'] = $stationName !== ''
				? $stationName . ($stationCode !== '' ? '-(' . $stationCode . ')' : '')
				: 'N/A';
			$reportMeta['division'] = trim((string)($stationRow['division_name'] ?? '')) !== '' ? (string)$stationRow['division_name'] : 'N/A';
		}
	}

	$shiftStmt = $conn->prepare("SELECT id, name FROM pmc_cleanliness_shift WHERE station_id = ? ORDER BY id ASC LIMIT 3");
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

	$shiftIdToSlot = [];
	$validShiftIds = [];
	for ($slot = 1; $slot <= 3; $slot++) {
		$currentShiftId = (int)$shiftColumns[$slot]['id'];
		$shiftIdToSlot[$currentShiftId] = $slot;
		if ($currentShiftId > 0) {
			$validShiftIds[] = $currentShiftId;
		}
	}

	$tokenStmt = $conn->prepare("SELECT token_id, report_date, auditor_name, user_id, MAX(created_at) AS latest_created FROM pmc_cleanliness_report WHERE station_id = ? AND report_date BETWEEN ? AND ? GROUP BY token_id, report_date, auditor_name, user_id ORDER BY report_date DESC, latest_created DESC LIMIT 1");
	if ($tokenStmt) {
		$tokenStmt->bind_param('iss', $stationId, $fromDate, $toDate);
		$tokenStmt->execute();
		$tokenRes = $tokenStmt->get_result();
		$tokenRow = $tokenRes ? $tokenRes->fetch_assoc() : null;
		$tokenStmt->close();

		if ($tokenRow) {
			$selectedToken = trim((string)($tokenRow['token_id'] ?? ''));
			$selectedReportDate = (string)($tokenRow['report_date'] ?? '');
			if ($selectedReportDate !== '') {
				$targetMonth = (int)date('n', strtotime($selectedReportDate));
				$targetYear = (int)date('Y', strtotime($selectedReportDate));
				$targetDate = $selectedReportDate;
			}
			$reportMeta['tokenId'] = $selectedToken !== '' ? $selectedToken : 'N/A';
			$reportMeta['date'] = $selectedReportDate !== '' ? date('d M Y', strtotime($selectedReportDate)) : $reportMeta['date'];
			if (trim((string)($tokenRow['auditor_name'] ?? '')) !== '') {
				$reportMeta['auditor'] = (string)$tokenRow['auditor_name'];
			}

			$reportUserId = isset($tokenRow['user_id']) ? (int)$tokenRow['user_id'] : 0;
			if ($reportUserId > 0) {
				$contractStmt = $conn->prepare("SELECT contract FROM pmc_user WHERE id = ? LIMIT 1");
				if ($contractStmt) {
					$contractStmt->bind_param('i', $reportUserId);
					$contractStmt->execute();
					$contractRes = $contractStmt->get_result();
					$contractRow = $contractRes ? $contractRes->fetch_assoc() : null;
					$contractStmt->close();

					if ($contractRow && trim((string)($contractRow['contract'] ?? '')) !== '') {
						$reportMeta['contractor'] = (string)$contractRow['contract'];
					}
				}
			}
		}
	}

	if ($reportMeta['contractor'] === 'N/A' && $userId > 0) {
		$selfContractStmt = $conn->prepare("SELECT contract FROM pmc_user WHERE id = ? LIMIT 1");
		if ($selfContractStmt) {
			$selfContractStmt->bind_param('i', $userId);
			$selfContractStmt->execute();
			$selfContractRes = $selfContractStmt->get_result();
			$selfContractRow = $selfContractRes ? $selfContractRes->fetch_assoc() : null;
			$selfContractStmt->close();

			if ($selfContractRow && trim((string)($selfContractRow['contract'] ?? '')) !== '') {
				$reportMeta['contractor'] = (string)$selfContractRow['contract'];
			}
		}
	}

	if ($selectedReportDate !== '') {
		$remarkStmt = $conn->prepare("SELECT remark FROM pmc_cleanliness_report WHERE station_id = ? AND report_date = ? AND remark IS NOT NULL AND remark <> '' ORDER BY id DESC LIMIT 1");
		if ($remarkStmt) {
			$remarkStmt->bind_param('is', $stationId, $selectedReportDate);
			$remarkStmt->execute();
			$remarkRes = $remarkStmt->get_result();
			$remarkRow = $remarkRes ? $remarkRes->fetch_assoc() : null;
			$remarkStmt->close();

			if ($remarkRow && trim((string)($remarkRow['remark'] ?? '')) !== '') {
				$globalRemark = (string)$remarkRow['remark'];
			}
		}
	}

	$parameterMap = [];
	if (!empty($validShiftIds)) {
		$placeholders = implode(',', array_fill(0, count($validShiftIds), '?'));
		$types = str_repeat('i', count($validShiftIds));
		$parameterSql = "SELECT DISTINCT cp.id, cp.description, cp.approx_quantity, cp.frequency, cp.percentage_weightage
			FROM pmc_cleanliness_parameters cp
			INNER JOIN pmc_cleanliness_shift_parameters csp ON csp.parameter_id = cp.id
			WHERE csp.shift_id IN ($placeholders)
			ORDER BY cp.id ASC";
		$parameterStmt = $conn->prepare($parameterSql);
		if ($parameterStmt) {
			$bindParams = [$types];
			foreach ($validShiftIds as $idx => $sid) {
				$bindParams[] = &$validShiftIds[$idx];
			}
			call_user_func_array([$parameterStmt, 'bind_param'], $bindParams);
			$parameterStmt->execute();
			$parameterResult = $parameterStmt->get_result();
			while ($parameterResult && ($param = $parameterResult->fetch_assoc())) {
				$parameterId = (int)$param['id'];
				$parameterMap[$parameterId] = [
					'description' => (string)$param['description'],
					'qty' => trim((string)($param['approx_quantity'] ?? '')) !== '' ? (string)$param['approx_quantity'] : 'N/A',
					'frequency' => trim((string)($param['frequency'] ?? '')) !== '' ? (string)$param['frequency'] : 'N/A',
					'weightage' => isset($param['percentage_weightage']) && $param['percentage_weightage'] !== null
						? number_format((float)$param['percentage_weightage'], 2) . '%'
						: 'N/A',
					'shift_values' => [],
				];
			}
			$parameterStmt->close();
		}
	}

	$targetMap = [];
	if ($stationId > 0 && !empty($parameterMap)) {
		$targetStmt = $conn->prepare("SELECT parameter_id, work_qty_sqft FROM pmc_cleanliness_target_daily WHERE station_id = ? AND target_date = ?");
		if ($targetStmt) {
			$targetStmt->bind_param('is', $stationId, $targetDate);
			$targetStmt->execute();
			$targetRes = $targetStmt->get_result();
			while ($targetRes && ($targetRow = $targetRes->fetch_assoc())) {
				$parameterId = (int)($targetRow['parameter_id'] ?? 0);
				if ($parameterId > 0) {
					$targetMap[$parameterId] = trim((string)($targetRow['work_qty_sqft'] ?? '')) !== ''
						? number_format((float)$targetRow['work_qty_sqft'], 2, '.', '')
						: '0.00';
				}
			}
			$targetStmt->close();
		}

		if (empty($targetMap)) {
			$latestTargetDate = '';
			$latestDateStmt = $conn->prepare("SELECT MAX(target_date) AS last_date FROM pmc_cleanliness_target_daily WHERE station_id = ? AND target_date <= ?");
			if ($latestDateStmt) {
				$latestDateStmt->bind_param('is', $stationId, $targetDate);
				$latestDateStmt->execute();
				$latestDateRes = $latestDateStmt->get_result();
				$latestDateRow = $latestDateRes ? $latestDateRes->fetch_assoc() : null;
				$latestDateStmt->close();
				if ($latestDateRow && trim((string)($latestDateRow['last_date'] ?? '')) !== '') {
					$latestTargetDate = (string)$latestDateRow['last_date'];
				}
			}

			if ($latestTargetDate !== '') {
				$carryTargetStmt = $conn->prepare("SELECT parameter_id, work_qty_sqft FROM pmc_cleanliness_target_daily WHERE station_id = ? AND target_date = ?");
				if ($carryTargetStmt) {
					$carryTargetStmt->bind_param('is', $stationId, $latestTargetDate);
					$carryTargetStmt->execute();
					$carryTargetRes = $carryTargetStmt->get_result();
					while ($carryTargetRes && ($targetRow = $carryTargetRes->fetch_assoc())) {
						$parameterId = (int)($targetRow['parameter_id'] ?? 0);
						if ($parameterId > 0) {
							$targetMap[$parameterId] = trim((string)($targetRow['work_qty_sqft'] ?? '')) !== ''
								? number_format((float)$targetRow['work_qty_sqft'], 2, '.', '')
								: '0.00';
						}
					}
					$carryTargetStmt->close();
				}
			}
		}

		// No legacy fallback - only use pmc_cleanliness_target_daily
	}

	// Build day-wise sheets for the requested date range
	$daySheets = [];
	$fromTs = strtotime($fromDate);
	$toTs = strtotime($toDate);
	for ($ts = $fromTs; $ts <= $toTs; $ts += 86400) {
		$sheetDate = date('Y-m-d', $ts);

		// copy parameter map and reset shift values per date
		$sheetParameterMap = [];
		foreach ($parameterMap as $pid => $prow) {
			$sheetParameterMap[$pid] = $prow;
			$sheetParameterMap[$pid]['shift_values'] = [];
		}

		// build list of tokens for this date; create a separate sheet per token
		$tokenList = [];
		$tokenListStmt = $conn->prepare("SELECT DISTINCT token_id FROM pmc_cleanliness_report WHERE station_id = ? AND report_date = ? ORDER BY id ASC");
		if ($tokenListStmt) {
			$tokenListStmt->bind_param('is', $stationId, $sheetDate);
			$tokenListStmt->execute();
			$tokenRes = $tokenListStmt->get_result();
			while ($tokenRes && ($trow = $tokenRes->fetch_assoc())) {
				$tid = trim((string)($trow['token_id'] ?? ''));
				if ($tid === '') $tid = 'N/A';
				$tokenList[] = $tid;
			}
			$tokenListStmt->close();
		}

		// build target map for this sheet date (use same-month latest fallback)


		if (empty($tokenList)) {
			// no tokens: build a single sheet (no data)
			$singleToken = 'N/A';
			// auditors for this date (no token scope)
			$sheetShiftAuditors = [1 => 'N/A', 2 => 'N/A', 3 => 'N/A'];
			$auditorStmt = $conn->prepare("SELECT cr.shift_id, cr.auditor_name, pu.name AS user_name FROM pmc_cleanliness_report cr LEFT JOIN pmc_user pu ON cr.user_id = pu.id WHERE cr.station_id = ? AND cr.report_date = ? ORDER BY cr.id DESC");
			if ($auditorStmt) {
				$auditorStmt->bind_param('is', $stationId, $sheetDate);
				$auditorStmt->execute();
				$auditorRes = $auditorStmt->get_result();
				while ($auditorRes && ($auditorRow = $auditorRes->fetch_assoc())) {
					$sid = (int)($auditorRow['shift_id'] ?? 0);
					if (!isset($shiftIdToSlot[$sid])) continue;
					$slot = (int)$shiftIdToSlot[$sid];
					if ($sheetShiftAuditors[$slot] !== 'N/A') continue;
					$auditorName = trim((string)($auditorRow['auditor_name'] ?? '')) ?: trim((string)($auditorRow['user_name'] ?? ''));
					if ($auditorName !== '') $sheetShiftAuditors[$slot] = $auditorName;
				}
				$auditorStmt->close();
			}

			// build reportRows (no report values)
			$sheetReportRows = [];
			foreach ($sheetParameterMap as $parameterId => $parameterRow) {
				$hasRemark = false;
				$remarkChkStmt = $conn->prepare("SELECT 1 FROM pmc_cleanliness_report WHERE station_id = ? AND report_date = ? AND parameter_id = ? AND remark IS NOT NULL AND remark <> '' LIMIT 1");
				if ($remarkChkStmt) {
					$remarkChkStmt->bind_param('isi', $stationId, $sheetDate, $parameterId);
					$remarkChkStmt->execute();
					$remarkChkRes = $remarkChkStmt->get_result();
					if ($remarkChkRes && $remarkChkRes->fetch_assoc()) {
						$hasRemark = true;
					}
					$remarkChkStmt->close();
				}

				$sheetReportRows[] = [
					'id' => $parameterId,
					'description' => $parameterRow['description'],
					'qty' => isset($sheetTargetMap[$parameterId]) ? $sheetTargetMap[$parameterId] : 'N/A',
					'frequency' => $parameterRow['frequency'],
					'weightage' => $parameterRow['weightage'],
					'shift1' => isset($parameterRow['shift_values'][$shiftColumns[1]['id']]) ? $parameterRow['shift_values'][$shiftColumns[1]['id']] : 'N',
					'shift2' => isset($parameterRow['shift_values'][$shiftColumns[2]['id']]) ? $parameterRow['shift_values'][$shiftColumns[2]['id']] : 'N',
					'shift3' => isset($parameterRow['shift_values'][$shiftColumns[3]['id']]) ? $parameterRow['shift_values'][$shiftColumns[3]['id']] : 'N',
					'remarks' => '',
					'has_remark' => $hasRemark,
				];
			}

			$daySheets[] = [
				'report_date' => $sheetDate,
				'tokenId' => $singleToken,
				'reportRows' => $sheetReportRows,
				'shiftAuditors' => $sheetShiftAuditors,
			];
		} else {
			// for each token, build token-scoped sheet
			foreach ($tokenList as $tokenId) {
				// reset parameter shift values per token
				$tokenParamMap = $sheetParameterMap;

				if (!empty($tokenParamMap)) {
					$reportStmt = $conn->prepare("SELECT parameter_id, shift_id, value FROM pmc_cleanliness_report WHERE station_id = ? AND report_date = ? AND token_id = ?");
					if ($reportStmt) {
						$reportStmt->bind_param('iss', $stationId, $sheetDate, $tokenId);
						$reportStmt->execute();
						$reportRes = $reportStmt->get_result();
						while ($reportRes && ($valueRow = $reportRes->fetch_assoc())) {
							$paramId = (int)$valueRow['parameter_id'];
							$shiftId = (int)$valueRow['shift_id'];
							if (isset($tokenParamMap[$paramId])) {
								$tokenParamMap[$paramId]['shift_values'][$shiftId] = ((int)$valueRow['value'] === 1) ? 'Y' : 'N';
							}
						}
						$reportStmt->close();
					}
				}

				// auditors for this token
				$sheetShiftAuditors = [1 => 'N/A', 2 => 'N/A', 3 => 'N/A'];
				$auditorStmt = $conn->prepare("SELECT cr.shift_id, cr.auditor_name, pu.name AS user_name FROM pmc_cleanliness_report cr LEFT JOIN pmc_user pu ON cr.user_id = pu.id WHERE cr.station_id = ? AND cr.report_date = ? AND cr.token_id = ? ORDER BY cr.id DESC");
				if ($auditorStmt) {
					$auditorStmt->bind_param('iss', $stationId, $sheetDate, $tokenId);
					$auditorStmt->execute();
					$auditorRes = $auditorStmt->get_result();
					while ($auditorRes && ($auditorRow = $auditorRes->fetch_assoc())) {
						$sid = (int)($auditorRow['shift_id'] ?? 0);
						if (!isset($shiftIdToSlot[$sid])) continue;
						$slot = (int)$shiftIdToSlot[$sid];
						if ($sheetShiftAuditors[$slot] !== 'N/A') continue;
						$auditorName = trim((string)($auditorRow['auditor_name'] ?? '')) ?: trim((string)($auditorRow['user_name'] ?? ''));
						if ($auditorName !== '') $sheetShiftAuditors[$slot] = $auditorName;
					}
					$auditorStmt->close();
				}

				// build reportRows for this token
				$sheetReportRows = [];
				foreach ($tokenParamMap as $parameterId => $parameterRow) {
					$hasRemark = false;
					$remarkChkStmt = $conn->prepare("SELECT 1 FROM pmc_cleanliness_report WHERE station_id = ? AND report_date = ? AND parameter_id = ? AND token_id = ? AND remark IS NOT NULL AND remark <> '' LIMIT 1");
					if ($remarkChkStmt) {
						$remarkChkStmt->bind_param('isis', $stationId, $sheetDate, $parameterId, $tokenId);
						$remarkChkStmt->execute();
						$remarkChkRes = $remarkChkStmt->get_result();
						if ($remarkChkRes && $remarkChkRes->fetch_assoc()) {
							$hasRemark = true;
						}
						$remarkChkStmt->close();
					}

					$sheetReportRows[] = [
						'id' => $parameterId,
						'description' => $parameterRow['description'],
						'qty' => isset($sheetTargetMap[$parameterId]) ? $sheetTargetMap[$parameterId] : 'N/A',
						'frequency' => $parameterRow['frequency'],
						'weightage' => $parameterRow['weightage'],
						'shift1' => isset($parameterRow['shift_values'][$shiftColumns[1]['id']]) ? $parameterRow['shift_values'][$shiftColumns[1]['id']] : 'N',
						'shift2' => isset($parameterRow['shift_values'][$shiftColumns[2]['id']]) ? $parameterRow['shift_values'][$shiftColumns[2]['id']] : 'N',
						'shift3' => isset($parameterRow['shift_values'][$shiftColumns[3]['id']]) ? $parameterRow['shift_values'][$shiftColumns[3]['id']] : 'N',
						'remarks' => '',
						'has_remark' => $hasRemark,
					];
				}

				$daySheets[] = [
					'report_date' => $sheetDate,
					'tokenId' => $tokenId,
					'reportRows' => $sheetReportRows,
					'shiftAuditors' => $sheetShiftAuditors,
				];
			}
		}
		$sheetTargetMap = [];
		$tstmt = $conn->prepare("SELECT parameter_id, work_qty_sqft FROM pmc_cleanliness_target_daily WHERE station_id = ? AND target_date = ?");
		if ($tstmt) {
			$tstmt->bind_param('is', $stationId, $sheetDate);
			$tstmt->execute();
			$tres = $tstmt->get_result();
			while ($tres && ($trow = $tres->fetch_assoc())) {
				$pid = (int)($trow['parameter_id'] ?? 0);
				if ($pid > 0) {
					$sheetTargetMap[$pid] = trim((string)($trow['work_qty_sqft'] ?? '')) !== '' ? number_format((float)$trow['work_qty_sqft'], 2, '.', '') : '0.00';
				}
			}
			$tstmt->close();
		}

		if (empty($sheetTargetMap)) {
			$latestTargetDate = '';
			$latestDateStmt = $conn->prepare("SELECT MAX(target_date) AS last_date FROM pmc_cleanliness_target_daily WHERE station_id = ? AND target_date <= ?");
			if ($latestDateStmt) {
				$latestDateStmt->bind_param('is', $stationId, $sheetDate);
				$latestDateStmt->execute();
				$latestDateRes = $latestDateStmt->get_result();
				$latestDateRow = $latestDateRes ? $latestDateRes->fetch_assoc() : null;
				$latestDateStmt->close();
				if ($latestDateRow && trim((string)($latestDateRow['last_date'] ?? '')) !== '') {
					$latestTargetDate = (string)$latestDateRow['last_date'];
				}
			}

			if ($latestTargetDate !== '') {
				$carryTargetStmt = $conn->prepare("SELECT parameter_id, work_qty_sqft FROM pmc_cleanliness_target_daily WHERE station_id = ? AND target_date = ?");
				if ($carryTargetStmt) {
					$carryTargetStmt->bind_param('is', $stationId, $latestTargetDate);
					$carryTargetStmt->execute();
					$carryTargetRes = $carryTargetStmt->get_result();
					while ($carryTargetRes && ($trow = $carryTargetRes->fetch_assoc())) {
						$pid = (int)($trow['parameter_id'] ?? 0);
						if ($pid > 0) {
							$sheetTargetMap[$pid] = trim((string)($trow['work_qty_sqft'] ?? '')) !== '' ? number_format((float)$trow['work_qty_sqft'], 2, '.', '') : '0.00';
						}
					}
					$carryTargetStmt->close();
				}
			}
		}


	}

	foreach ($parameterMap as $parameterId => $parameterRow) {
		$reportRows[] = [
			'id' => $parameterId,
			'description' => $parameterRow['description'],
			'qty' => isset($targetMap[$parameterId]) ? $targetMap[$parameterId] : 'N/A',
			'frequency' => $parameterRow['frequency'],
			'weightage' => $parameterRow['weightage'],
			'shift1' => isset($parameterRow['shift_values'][$shiftColumns[1]['id']]) ? $parameterRow['shift_values'][$shiftColumns[1]['id']] : 'N',
			'shift2' => isset($parameterRow['shift_values'][$shiftColumns[2]['id']]) ? $parameterRow['shift_values'][$shiftColumns[2]['id']] : 'N',
			'shift3' => isset($parameterRow['shift_values'][$shiftColumns[3]['id']]) ? $parameterRow['shift_values'][$shiftColumns[3]['id']] : 'N',
			'remarks' => '',
		];
	}

	if ($selectedReportDate === '') {
		$dataMessage = 'No report found in selected date range.';
	} elseif (empty($reportRows)) {
		$dataMessage = 'No cleanliness parameters available in master table.';
	}

	if ($globalRemark !== '' && !empty($reportRows)) {
		$reportRows[0]['remarks'] = $globalRemark;
	}

	if ($selectedReportDate !== '') {
		$tokenSummaryStmt = $conn->prepare("SELECT COUNT(DISTINCT token_id) AS token_count, MIN(token_id) AS first_token FROM pmc_cleanliness_report WHERE station_id = ? AND report_date = ?");
		if ($tokenSummaryStmt) {
			$tokenSummaryStmt->bind_param('is', $stationId, $selectedReportDate);
			$tokenSummaryStmt->execute();
			$tokenSummaryRes = $tokenSummaryStmt->get_result();
			$tokenSummaryRow = $tokenSummaryRes ? $tokenSummaryRes->fetch_assoc() : null;
			$tokenSummaryStmt->close();

			if ($tokenSummaryRow) {
				$tokenCount = (int)($tokenSummaryRow['token_count'] ?? 0);
				$firstToken = trim((string)($tokenSummaryRow['first_token'] ?? ''));
				if ($tokenCount > 1) {
					$reportMeta['tokenId'] = 'Multiple';
				} elseif ($tokenCount === 1) {
					$reportMeta['tokenId'] = $firstToken !== '' ? $firstToken : 'N/A';
				}
			}
		}
	}
} else {
	$dataMessage = 'Station is not mapped for this user.';
}

if ($selectedReportDate !== '') {
	$remarkViewUrl = 'daily_performance_remark.php?report_date=' . urlencode($selectedReportDate)
		. '&from_date=' . urlencode($fromDate)
		. '&to_date=' . urlencode($toDate);
	if ($selectedToken !== '') {
		$remarkViewUrl .= '&token_id=' . urlencode($selectedToken);
	}
}
?>
<!doctype html>
<html lang="en">
<head>
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
	<title>Daily Performance Report</title>
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css" integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" />
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css" integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg=" crossorigin="anonymous" />
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI=" crossorigin="anonymous" />
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css" />
	<style>
		.report-page,
		.report-page table,
		.report-page button,
		.report-page input {
			font-family: Arial, Helvetica, sans-serif;
		}

		.report-page {
			padding: 12px;
		}

		.toolbar-box {
			display: flex;
			align-items: center;
			justify-content: center;
			gap: 8px;
			flex-wrap: nowrap;
			margin-bottom: 10px;
			overflow-x: auto;
		}

		.toolbar-box form {
			display: flex;
			align-items: center;
			justify-content: center;
			gap: 8px;
			flex-wrap: nowrap;
			white-space: nowrap;
		}

		.toolbar-box .form-control {
			max-width: 155px;
			border-radius: 6px;
			height: 32px;
			font-size: 12px;
			padding: 4px 8px;
		}

		.action-btn {
			height: 32px;
			border: 0;
			border-radius: 5px;
			color: #fff;
			font-size: 12px;
			font-weight: 600;
			padding: 0 14px;
			display: inline-flex;
			align-items: center;
			justify-content: center;
			text-decoration: none;
		}

		.btn-go,
		.btn-summary,
		.btn-target {
			background: #198754;
		}

		.btn-print {
			background: #2f80d8;
		}

		.btn-summary:hover,
		.btn-summary:focus,
		.btn-summary:active {
			color: #fff;
		}

		.report-title {
			text-align: center;
			color: #6c7a89;
			font-size: 24px;
			font-weight: 300;
			margin: 8px 0 12px;
		}

		.report-subtitle {
			text-align: center;
			color: #6b7280;
			font-size: 14px;
			font-weight: 400;
			margin: 6px 0 8px;
		}

		.meta-strip {
			background: #eceff3;
			border: 1px solid #d7dbe0;
			text-align: center;
			padding: 5px 8px;
			font-size: 12px;
			font-weight: 600;
			margin-bottom: 10px;
			white-space: normal;
			overflow: visible;
			word-break: break-word;
		}

		.report-alert {
			background: #fff3cd;
			border: 1px solid #f2d699;
			color: #664d03;
			padding: 8px 10px;
			font-size: 12px;
			border-radius: 6px;
			margin-bottom: 10px;
		}

		.report-table-wrap {
			background: #fff;
			border: 1px solid #444;
			overflow-x: hidden;
		}

		.report-table {
			width: 100%;
			border-collapse: collapse;
			min-width: 0;
			table-layout: fixed;
		}

		.report-table th,
		.report-table td {
			border: 1px solid #444;
			padding: 3px 4px;
			font-size: 11px;
			line-height: 1.15;
			vertical-align: middle;
			word-break: break-word;
			overflow-wrap: anywhere;
		}

		.report-table th {
			background: #f4f6f8;
			text-align: center;
			font-weight: 600;
		}

		.col-sno {
			width: 3%;
			text-align: center;
		}

		.col-desc {
			width: 44%;
		}

		.col-qty {
			width: 8%;
			text-align: center;
		}

		.col-frequency {
			width: 24%;
			text-align: center;
		}

		.col-weight {
			width: 7%;
			text-align: center;
		}

		.col-shift,
		.col-remarks {
			width: 4.67%;
			text-align: center;
		}

		.signature-row td {
			font-weight: 700;
			text-align: center;
			background: #fafafa;
			font-size: 11px;
			padding-top: 5px;
			padding-bottom: 5px;
		}

		.signature-label {
			text-align: center;
		}

		.remark-eye-btn {
			display: inline-flex;
			align-items: center;
			justify-content: center;
			width: 16px;
			height: 16px;
			color: #0066cc;
			text-decoration: none;
			font-size: 11px;
			line-height: 1;
		}

		.remark-eye-btn:hover,
		.remark-eye-btn:focus {
			color: #0052a3;
		}

		@media (max-width: 991px) {
			.report-page {
				padding: 10px;
			}

			.report-title,
			.report-subtitle {
				font-size: 12px;
			}

			.meta-strip {
				font-size: 11px;
				text-align: left;
			}

			.report-table th,
			.report-table td {
				font-size: 10px;
				padding: 3px 4px;
			}

			.btn-print {
				margin-left: 0;
			}
		}

		@media print {
			@page {
				margin: 8mm;
			}

			html,
			body,
			.app-wrapper,
			.app-main,
			.app-content,
			.container-fluid,
			.report-page {
				display: block !important;
				height: auto !important;
				min-height: 0 !important;
				overflow: visible !important;
				position: static !important;
				width: auto !important;
				max-width: none !important;
				left: auto !important;
				right: auto !important;
				transform: none !important;
			}

			.app-wrapper {
				display: block !important;
			}

			.app-main {
				margin-left: 0 !important;
				margin-right: 0 !important;
				width: auto !important;
			}

			.report-page {
				box-sizing: border-box !important;
				padding: 0 !important;
			}

			.toolbar-box,
			.app-header,
			.app-sidebar,
			.app-footer {
				display: none !important;
			}

			html,
			body,
			body.bg-body-tertiary,
			.bg-body-tertiary,
			.bg-body-secondary,
			.app-wrapper {
				background-color: #fff !important;
				background: #fff !important;
			}

			body,
			.app-wrapper,
			.app-main,
			.app-content,
			.report-page,
			.report-table-wrap,
			.meta-strip,
			.report-table th,
			.signature-row td {
				background: #fff !important;
			}

			.app-main,
			.app-content,
			.container-fluid,
			.report-page {
				margin: 0 !important;
				padding: 0 !important;
			}
		}
		@media print {
            .no-print,
            .app-footer,
            .main-header,
            .main-sidebar {
                display: none !important;
            }
            .report-frame {
                max-height: none;
                overflow: visible;
            }
            .report-container {
                width: 100%;
                page-break-after: always;
            }
            .report-container:last-child {
                page-break-after: auto;
            }
        }

       
	</style>
</head>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
<div class="app-wrapper">
	<?php include 'header.php'; ?>

	<main class="app-main">
		<div class="app-content">
			<div class="container-fluid report-page">
				<div class="toolbar-box">
					<form method="GET" action="">
						<input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($fromDate); ?>" aria-label="From Date">
						<input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($toDate); ?>" aria-label="To Date">
						<button type="submit" class="action-btn btn-go">Go</button>
						<a href="daily_performance_summary.php" class="action-btn btn-summary" target="_blank" rel="noopener noreferrer">Summary</a>
						<a href="cleanliness_report_target.php" class="action-btn btn-target" target="_blank" rel="noopener noreferrer">Cleanliness report Target</a>
						<button type="button" class="action-btn btn-print" onclick="openPrintPage();">Print</button>
					</form>
				</div>

				<div id="reportFrame">
				<p class="report-subtitle">Daily performance log book for cleaning schedule for environmental sanitation, mechanized cleaning and housekeeping contract at <?= htmlspecialchars($reportMeta['station']); ?> Railway Station</p>


				<?php foreach ($daySheets as $sheet): ?>
				<?php
					$reportRows = $sheet['reportRows'];
					$sheetDateIso = $sheet['report_date'];
					$sheetToken = $sheet['tokenId'] ?? 'N/A';
					$shiftAuditors = $sheet['shiftAuditors'];
					$remarkViewUrl = 'daily_performance_remark.php?report_date=' . urlencode($sheetDateIso) . '&from_date=' . urlencode($fromDate) . '&to_date=' . urlencode($toDate);
					if ($sheetToken !== '' && $sheetToken !== 'N/A') {
						$remarkViewUrl .= '&token_id=' . urlencode($sheetToken);
					}
				?>
				<div class="meta-strip" style="margin-top:18px;">
					Date:<?= htmlspecialchars(date('d M Y', strtotime($sheetDateIso))); ?> &nbsp;&nbsp; Division:<?= htmlspecialchars($reportMeta['division']); ?> &nbsp;&nbsp; Station:<?= htmlspecialchars($reportMeta['station']); ?> &nbsp;&nbsp; Contractor:<?= htmlspecialchars($reportMeta['contractor']); ?> &nbsp;&nbsp; TokenId:<?= htmlspecialchars($sheetToken); ?>
				</div>

				<div class="report-table-wrap" style="margin-bottom:18px;">
					<table class="report-table" aria-label="Daily performance table">
						<thead>
						<tr>
							<th rowspan="2" class="col-sno">S.No</th>
							<th rowspan="2" class="col-desc">Description of Items</th>
							<th rowspan="2" class="col-frequency">Frequency</th>
							<th rowspan="2" class="col-weight">Percentage Weightage</th>
							<th colspan="3">Shifts</th>
							<th rowspan="2" class="col-remarks">Remarks</th>
						</tr>
						<tr>
							<th class="col-shift"><?= htmlspecialchars($shiftColumns[1]['name']); ?><br>(Y/N)</th>
							<th class="col-shift"><?= htmlspecialchars($shiftColumns[2]['name']); ?><br>(Y/N)</th>
							<th class="col-shift"><?= htmlspecialchars($shiftColumns[3]['name']); ?><br>(Y/N)</th>
						</tr>
						</thead>
						<tbody>
						<?php foreach ($reportRows as $index => $row): ?>
							<tr>
								<td class="col-sno"><?= $index + 1; ?></td>
								<td class="col-desc"><?= htmlspecialchars($row['description']); ?></td>
								<td class="col-frequency"><?= htmlspecialchars($row['frequency']); ?></td>
								<td class="col-weight"><?= htmlspecialchars($row['weightage']); ?></td>
								<td class="col-shift"><?= htmlspecialchars($row['shift1']); ?></td>
								<td class="col-shift"><?= htmlspecialchars($row['shift2']); ?></td>
								<td class="col-shift"><?= htmlspecialchars($row['shift3']); ?></td>
								<td class="col-remarks">
									<?php if (!empty($row['has_remark'])): ?>
										<a class="remark-eye-btn" href="<?= htmlspecialchars($remarkViewUrl . '&parameter_id=' . urlencode((string)$row['id'])); ?>" title="View parameter remark">
											<i class="bi bi-eye"></i>
										</a>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
						<tr class="signature-row">
							<td colspan="4" class="signature-label">Name of Auditor</td>
							<td><?= htmlspecialchars($shiftAuditors[1]); ?></td>
							<td><?= htmlspecialchars($shiftAuditors[2]); ?></td>
							<td><?= htmlspecialchars($shiftAuditors[3]); ?></td>
							<td></td>
						</tr>
						<tr class="signature-row">
							<td colspan="4" class="signature-label">Signature of On DUTY SUPERVISOR</td>
							<td colspan="3"></td>
							<td></td>
						</tr>
						</tbody>
					</table>
				</div>
				<?php endforeach; ?>
				</div>
			</div>
		</div>
	</main>

	<?php include 'footer.php'; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/browser/overlayscrollbars.browser.es6.min.js" integrity="sha256-dghWARbRe2eLlIJ56wNB+b760ywulqK3DzZYEpsg2fQ=" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js" integrity="sha384-I7E8VVD/ismYTF4hNIPjVp/Zjvgyol6VFvRkX/vR+Vc4jQkC+hVqc2pM8ODewa9r" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.min.js" integrity="sha384-0pUGZvbkm6XF6gxjEnlmuGrJXVbNuzT9qBBavbLwCsOGabYfZo0T0to5eqruptLy" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/js/adminlte.js"></script>
<script>
	function openPrintPage() {
		const reportMarkup = document.getElementById('reportFrame').innerHTML;
		const printWindow = window.open('', '_blank');

		if (!printWindow) {
			window.print();
			return;
		}

		printWindow.document.write(`
			<html>
				<head>
					<title>Print Daily Performance Report</title>
					<style>
						@page { margin: 5mm; }
						body { font-family: Arial, Helvetica, sans-serif; color: #111827; margin: 0; }
						.report-subtitle { text-align: center; color: #6b7280; font-size: 13px; margin: 0 0 5px; }
						.meta-strip { background: #fff; border: 1px solid #444; text-align: center; padding: 3px 6px; font-size: 11px; font-weight: 600; margin: 0 0 5px; }
						.report-table-wrap { border: 1px solid #444; margin: 0 0 5px; }
						.report-table-wrap + .meta-strip { break-before: page; page-break-before: always; margin-top: 10px; }
						.report-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
						.report-table th, .report-table td { border: 1px solid #444; padding: 2px 3px; font-size: 11px; line-height: 1.02; vertical-align: middle; word-break: break-word; overflow-wrap: anywhere; }
						.report-table th { background: #f4f6f8; text-align: center; font-weight: 600; }
						.report-table thead { display: table-header-group; }
						.report-table tbody { display: table-row-group; }
						.col-sno { width: 3%; text-align: center; }
						.col-desc { width: 44%; }
						.col-frequency { width: 24%; text-align: center; }
						.col-weight { width: 7%; text-align: center; }
						.col-shift, .col-remarks { width: 4.67%; text-align: center; }
						.signature-row td { font-weight: 700; text-align: center; background: #fafafa; font-size: 10px; padding-top: 3px; padding-bottom: 3px; }
						.remark-eye-btn { color: #0066cc; text-decoration: none; }
						.report-table-wrap { break-inside: auto; page-break-inside: auto; }
						.report-table tr { break-inside: avoid; page-break-inside: avoid; }
					</style>
				</head>
				<body>
					${reportMarkup}
					<script>window.onload = function () { window.print(); };<\/script>
				</body>
			</html>
		`);
		printWindow.document.close();
	}

	const SELECTOR_SIDEBAR_WRAPPER = '.sidebar-wrapper';
	document.addEventListener('DOMContentLoaded', function () {
		const sidebarWrapper = document.querySelector(SELECTOR_SIDEBAR_WRAPPER);
		if (sidebarWrapper && typeof OverlayScrollbarsGlobal?.OverlayScrollbars !== 'undefined') {
			OverlayScrollbarsGlobal.OverlayScrollbars(sidebarWrapper, {
				scrollbars: {
					theme: 'os-theme-light',
					autoHide: 'leave',
					clickScroll: true,
				},
			});
		}
	});
</script>
</body>
</html>
