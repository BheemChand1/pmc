<?php
session_start();

if (empty($_SESSION['admin_logged_in']) || strtolower($_SESSION['admin_user_type'] ?? '') !== 'admin') {
	header('Location: login.php');
	exit();
}

require_once __DIR__ . '/../config.php';

$stationId = isset($_GET['station_id']) ? (int)$_GET['station_id'] : 0;

if ($stationId <= 0) {
	http_response_code(400);
	echo 'Invalid station ID.';
	exit();
}

$auditorStmt = $conn->prepare('SELECT id, name, login_username, user_type, station_id, division_id FROM pmc_user WHERE LOWER(user_type) = "auditor" AND status = "Active" AND station_id = ? ORDER BY id ASC LIMIT 1');
if (!$auditorStmt) {
	http_response_code(500);
	echo 'Unable to prepare auditor lookup.';
	exit();
}

$auditorStmt->bind_param('i', $stationId);
$auditorStmt->execute();
$auditorResult = $auditorStmt->get_result();
$auditor = $auditorResult ? $auditorResult->fetch_assoc() : null;
$auditorStmt->close();

if (!$auditor) {
	http_response_code(404);
	echo 'No active auditor account is assigned to this station.';
	exit();
}

$stationStmt = $conn->prepare('SELECT s.station_name, s.short_name, d.division_name, d.short_name AS division_short_name FROM pmc_station s LEFT JOIN pmc_division d ON s.division_id = d.division_id WHERE s.station_id = ? LIMIT 1');
$stationName = '';
$stationCode = '';
$divisionName = '';
$divisionCode = '';
if ($stationStmt) {
	$stationStmt->bind_param('i', $stationId);
	$stationStmt->execute();
	$stationResult = $stationStmt->get_result();
	$station = $stationResult ? $stationResult->fetch_assoc() : null;
	$stationStmt->close();

	if ($station) {
		$stationName = (string)$station['station_name'];
		$stationCode = (string)$station['short_name'];
		$divisionName = (string)$station['division_name'];
		$divisionCode = (string)$station['division_short_name'];
	}
}

session_regenerate_id(true);
$_SESSION['pmc_logged_in'] = true;
$_SESSION['userId'] = (int)$auditor['id'];
$_SESSION['pmc_name'] = (string)$auditor['name'];
$_SESSION['pmc_username'] = (string)$auditor['login_username'];
$_SESSION['pmc_user_type'] = (string)$auditor['user_type'];
$_SESSION['db_usertype'] = (string)$auditor['user_type'];
$_SESSION['stationId'] = $stationId;
if (!empty($auditor['division_id'])) {
	$_SESSION['divisionId'] = (int)$auditor['division_id'];
}
if ($stationName !== '') {
	$_SESSION['stationName'] = $stationName;
}
if ($stationCode !== '') {
	$_SESSION['stationCode'] = $stationCode;
}
if ($divisionName !== '') {
	$_SESSION['divisionName'] = $divisionName;
}
if ($divisionCode !== '') {
	$_SESSION['divisionCode'] = $divisionCode;
}

header('Location: ../auditor/index.php');
exit();
