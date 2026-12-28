<?php
session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/config_razorpay.php';

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$razorpay_payment_id = $input['razorpay_payment_id'] ?? '';
$razorpay_order_id = $input['razorpay_order_id'] ?? '';
$razorpay_signature = $input['razorpay_signature'] ?? '';
$subscription_id = isset($input['subscription_id']) ? (int)$input['subscription_id'] : 0;
$station_id = isset($input['station_id']) ? (int)$input['station_id'] : 0;

if ($razorpay_payment_id === '' || $razorpay_order_id === '' || $razorpay_signature === '') {
    echo json_encode(['error' => 'Missing payment parameters']);
    exit();
}

$generated_signature = hash_hmac('sha256', $razorpay_order_id . '|' . $razorpay_payment_id, RAZORPAY_KEY_SECRET);
if (!hash_equals($generated_signature, $razorpay_signature)) {
    echo json_encode(['error' => 'Invalid signature']);
    exit();
}

// store payment record
$amount = 0.00;
$stmt = $conn->prepare('SELECT subscription_amount FROM pmc_station_subscription WHERE subscription_id = ? LIMIT 1');
if ($stmt) {
    $stmt->bind_param('i', $subscription_id);
    $stmt->execute();
    $r = $stmt->get_result();
    $row = $r ? $r->fetch_assoc() : null;
    $stmt->close();
    if ($row) $amount = (float)$row['subscription_amount'];
}

$payment_id = $razorpay_payment_id;
$ins = $conn->prepare('INSERT INTO pmc_station_payments (payment_id, station_id, subscription_id, razorpay_order_id, amount, status) VALUES (?, ?, ?, ?, ?, ?)');
if ($ins) {
    $status = 'Captured';
    $amountVal = number_format($amount, 2, '.', '');
    $ins->bind_param('siisds', $payment_id, $station_id, $subscription_id, $razorpay_order_id, $amountVal, $status);
    $ok = $ins->execute();
    $ins->close();
    if (!$ok) {
        echo json_encode(['error' => 'DB insert failed']);
        exit();
    }
}

// mark subscription active
$upd = $conn->prepare('UPDATE pmc_station_subscription SET status = ? WHERE subscription_id = ?');
if ($upd) {
    $active = 'Active';
    $upd->bind_param('si', $active, $subscription_id);
    $upd->execute();
    $upd->close();
}

// Return success and redirect URL to show confirmation (relative to auditor folder)
echo json_encode([
    'success' => true,
    'payment_id' => $payment_id,
    'redirect_url' => 'razorpay/subscription_payment_success.php?payment_id=' . urlencode($payment_id)
]);
exit();

// fallback
echo json_encode(['success' => false]);
exit();
