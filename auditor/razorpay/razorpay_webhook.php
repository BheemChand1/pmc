<?php
// Razorpay webhook receiver
// Configure the webhook URL in Razorpay dashboard and set the same secret in config_razorpay.php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/config_razorpay.php';

$payload = @file_get_contents('php://input');
$signature = isset($_SERVER['HTTP_X_RAZORPAY_SIGNATURE']) ? $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] : '';

if ($signature === '') {
    http_response_code(400);
    echo 'Missing signature';
    exit();
}

$expected = hash_hmac('sha256', $payload, RAZORPAY_WEBHOOK_SECRET);
if (!hash_equals($expected, $signature)) {
    http_response_code(400);
    echo 'Invalid signature';
    exit();
}

$data = json_decode($payload, true);
if (!$data) {
    http_response_code(400);
    echo 'Invalid payload';
    exit();
}

$event = $data['event'] ?? '';

// Handle a few events
if ($event === 'payment.captured' || $event === 'payment.failed') {
    $paymentEntity = $data['payload']['payment']['entity'] ?? null;
    if ($paymentEntity && isset($paymentEntity['id'])) {
        $paymentId = $paymentEntity['id'];
        $status = $paymentEntity['status'] ?? '';
        // Update payment record if exists
        $upd = $conn->prepare('UPDATE pmc_station_payments SET status = ? WHERE payment_id = ?');
        if ($upd) {
            $upd->bind_param('ss', $status, $paymentId);
            $upd->execute();
            $upd->close();
        }

        // If captured, try to mark subscription active if possible
        if ($status === 'captured') {
            // find payment row to get subscription_id
            $stmt = $conn->prepare('SELECT subscription_id FROM pmc_station_payments WHERE payment_id = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('s', $paymentId);
                $stmt->execute();
                $res = $stmt->get_result();
                $row = $res ? $res->fetch_assoc() : null;
                $stmt->close();
                if ($row && !empty($row['subscription_id'])) {
                    $subId = (int)$row['subscription_id'];
                    $u2 = $conn->prepare('UPDATE pmc_station_subscription SET status = ? WHERE subscription_id = ?');
                    if ($u2) {
                        $s = 'Active';
                        $u2->bind_param('si', $s, $subId);
                        $u2->execute();
                        $u2->close();
                    }
                }
            }
        }
    }
}

// Always respond 200 to acknowledge
http_response_code(200);
echo 'OK';
exit();
