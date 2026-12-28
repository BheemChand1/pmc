<?php
session_start();
require_once __DIR__ . '/../../config.php';

$paymentId = isset($_GET['payment_id']) ? trim((string)$_GET['payment_id']) : '';
$payment = null;
if ($paymentId !== '') {
    $stmt = $conn->prepare('SELECT * FROM pmc_station_payments WHERE payment_id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('s', $paymentId);
        $stmt->execute();
        $res = $stmt->get_result();
        $payment = $res ? $res->fetch_assoc() : null;
        $stmt->close();
    }
}

include __DIR__ . '/../header.php';
?>
<div class="container-fluid px-4 py-5">
  <div class="card mx-auto" style="max-width:720px">
    <div class="card-body text-center">
      <h3 class="mb-3 text-success"><i class="bi bi-check-circle-fill"></i> Payment Successful</h3>
      <?php if ($payment): ?>
        <p class="mb-2">Payment ID: <strong><?php echo htmlspecialchars($payment['payment_id']); ?></strong></p>
        <p class="mb-2">Amount: &#8377; <?php echo htmlspecialchars(number_format((float)$payment['amount'], 2)); ?></p>
        <p class="mb-2">Station ID: <?php echo htmlspecialchars((int)$payment['station_id']); ?></p>
        <p class="mb-4">Thank you — your subscription has been activated.</p>
      <?php else: ?>
        <p class="mb-3">Payment recorded. Refresh the dashboard to see the updated status.</p>
      <?php endif; ?>
      <a href="../subscription_view.php" class="btn btn-primary">Back to Subscription</a>
      <a href="../index.php" class="btn btn-secondary ms-2">Dashboard</a>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../footer.php'; ?>
