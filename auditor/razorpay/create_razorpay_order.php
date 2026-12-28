<?php
session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/config_razorpay.php';

$stationId = isset($_SESSION['stationId']) ? (int)$_SESSION['stationId'] : 0;
// Allow station_id override for testing
if (isset($_POST['station_id'])) {
    $stationId = (int)$_POST['station_id'];
}

if ($stationId <= 0) {
    echo json_encode(['error' => 'Invalid station id']);
    exit();
}

// Load latest subscription for station
$stmt = $conn->prepare('SELECT subscription_id, subscription_amount, subscription_months FROM pmc_station_subscription WHERE station_id = ? ORDER BY subscription_id DESC LIMIT 1');
if (!$stmt) {
    echo json_encode(['error' => 'DB prepare failed']);
    exit();
}
$stmt->bind_param('i', $stationId);
$stmt->execute();
$res = $stmt->get_result();
$sub = $res ? $res->fetch_assoc() : null;
$stmt->close();

if (!$sub) {
    echo json_encode(['error' => 'No subscription found for this station']);
    exit();
}

$amount = (float)$sub['subscription_amount'];
$subscriptionId = (int)$sub['subscription_id'];

if ($amount <= 0) {
    echo json_encode(['error' => 'Invalid amount']);
    exit();
}

// Razorpay expects amount in paise
$amountPaise = (int)round($amount * 100);

$receipt = 'sub_' . $subscriptionId . '_st_' . $stationId . '_' . time();

$postData = json_encode([
    'amount' => $amountPaise,
    'currency' => RAZORPAY_CURRENCY,
    'receipt' => $receipt,
    'payment_capture' => 1
]);

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, 'https://api.razorpay.com/v1/orders');
curl_setopt($ch, CURLOPT_USERPWD, RAZORPAY_KEY_ID . ':' . RAZORPAY_KEY_SECRET);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
$resp = curl_exec($ch);
$err = curl_error($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($resp === false || $httpCode >= 400) {
    echo json_encode(['error' => 'Razorpay API error', 'details' => $err ?: $resp]);
    exit();
}

$order = json_decode($resp, true);
if (!isset($order['id'])) {
    echo json_encode(['error' => 'Invalid order response', 'raw' => $order]);
    exit();
}

// Return order info to client
echo json_encode([
    'order_id' => $order['id'],
    'amount' => $amountPaise,
    'currency' => $order['currency'] ?? RAZORPAY_CURRENCY,
    'subscription_id' => $subscriptionId,
    'station_id' => $stationId,
    'key' => RAZORPAY_KEY_ID,
]);

exit();
