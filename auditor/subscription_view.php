<?php
session_save_path('/tmp');
session_start();

if (!isset($_SESSION['userId']) || empty($_SESSION['userId'])) {
    header('Location: ../login.php');
    exit();
}

require_once __DIR__ . '/../config.php';

$stationId = isset($_SESSION['stationId']) ? (int)$_SESSION['stationId'] : 0;
$stationName = isset($_SESSION['stationName']) ? trim((string)$_SESSION['stationName']) : '';

$subscription = null;
if ($stationId > 0) {
  $stmt = $conn->prepare('SELECT subscription_id, subscription_amount, subscription_months, status, created_at FROM pmc_station_subscription WHERE station_id = ? ORDER BY subscription_id DESC LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $stationId);
        $stmt->execute();
        $res = $stmt->get_result();
        $subscription = $res ? $res->fetch_assoc() : null;
        $stmt->close();
    }
}

?>
<!doctype html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Subscription</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css">

    <style>
      .subscription-hero { max-width:980px; margin:28px auto; }
      .price-box { background: linear-gradient(135deg,#f8fafc,#eef2ff); border-radius:12px; padding:24px; box-shadow:0 8px 24px rgba(15,23,42,0.06); }
      .price-amount { font-size:34px; font-weight:800; }
      .muted-sm { color:#6b7280; }
      .feature-list li { margin-bottom:8px; }
    </style>
  </head>
  <body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
  <div class="app-wrapper">
    <?php include "header.php"; ?>

    <main class="app-main">
      <div class="app-content">
        <div class="container-fluid dashboard-wrap">

          <div class="subscription-hero">
            <div class="card">
              <div class="card-body">
                <div class="d-flex flex-column flex-md-row align-items-start gap-4">
                  <div class="flex-grow-1">
                    <h2 class="mb-1">Station Subscription</h2>
                    <div class="muted-sm mb-3">Station: <?php echo htmlspecialchars($stationName ?: 'Unknown'); ?></div>
                    <?php if ($subscription): ?>
                      <div class="mb-3">
                        <span class="badge bg-success me-2"><?php echo htmlspecialchars($subscription['status'] ?? 'Active'); ?></span>
                        <small class="text-muted">Added: <?php echo htmlspecialchars($subscription['created_at'] ?? ''); ?></small>
                      </div>

                      <p class="mb-3">Your current subscription provides access to reporting and dashboard features for the selected station. Below are the subscription details.</p>

                      <ul class="list-unstyled feature-list mb-0">
                        <li><strong>Duration:</strong> <?php echo htmlspecialchars((int)$subscription['subscription_months']); ?> month(s)</li>
                        <li><strong>Amount:</strong> &#8377; <?php echo htmlspecialchars(number_format((float)$subscription['subscription_amount'], 2)); ?></li>
                        <li><strong>Status:</strong> <?php echo htmlspecialchars($subscription['status'] ?? 'N/A'); ?></li>
                      </ul>

                    <?php else: ?>
                      <div class="alert alert-info">No subscription found for this station. Please contact the administrator to set up a subscription.</div>
                    <?php endif; ?>
                  </div>

                  <div style="min-width:240px;">
                    <div class="price-box text-center">
                          <?php if ($subscription): ?>
                            <div class="price-amount">&#8377; <?php echo htmlspecialchars(number_format((float)$subscription['subscription_amount'], 2)); ?></div>
                            <div class="muted-sm">for <?php echo htmlspecialchars((int)$subscription['subscription_months']); ?> month(s)</div>
                            <div class="mt-3">
                              <button id="rzp-pay-btn" data-subscription-id="<?php echo htmlspecialchars($subscription['subscription_id']); ?>" class="btn btn-primary btn-lg w-100"><i class="bi bi-credit-card-2-front me-2"></i>Make Payment</button>
                            </div>
                            <div class="mt-2 text-muted-sm small">Secure payment via Razorpay. Confirmation will appear after payment.</div>
                          <?php else: ?>
                            <div class="price-amount">No Plan</div>
                            <div class="muted-sm">Contact admin to assign a subscription</div>
                          <?php endif; ?>
                        </div>
                  </div>
                </div>
              </div>
            </div>
          </div>

        </div>
      </div>
    </main>

    <?php include "footer.php"; ?>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/browser/overlayscrollbars.browser.es6.min.js" crossorigin="anonymous"></script>
  <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js" crossorigin="anonymous"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.min.js" crossorigin="anonymous"></script>
  <script src="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/js/adminlte.js"></script>
  <script>
    (function(){
      const payBtn = document.getElementById('rzp-pay-btn');
      if (!payBtn) return;
      payBtn.addEventListener('click', async function(e){
        e.preventDefault();
        const subscriptionId = this.dataset.subscriptionId;
        this.disabled = true;
        this.textContent = 'Preparing...';

        try {
          const resp = await fetch('razorpay/create_razorpay_order.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ subscription_id: subscriptionId })
          });
          const data = await resp.json();
          if (data.error) throw new Error(data.error || 'Order creation failed');

          // load Razorpay script if not present
          if (typeof Razorpay === 'undefined') {
            await new Promise((resolve, reject) => {
              const s = document.createElement('script');
              s.src = 'https://checkout.razorpay.com/v1/checkout.js';
              s.onload = resolve; s.onerror = reject; document.head.appendChild(s);
            });
          }

          const options = {
            key: data.key,
            amount: data.amount,
            currency: data.currency || 'INR',
            order_id: data.order_id,
            prefill: {
              name: '<?php echo htmlspecialchars($_SESSION["pmc_name"] ?? $_SESSION["pmc_username"] ?? ""); ?>'
            },
            handler: async function(response){
              // verify payment on server
              const verifyResp = await fetch('razorpay/verify_razorpay_payment.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                  razorpay_payment_id: response.razorpay_payment_id,
                  razorpay_order_id: response.razorpay_order_id,
                  razorpay_signature: response.razorpay_signature,
                  subscription_id: data.subscription_id,
                  station_id: data.station_id
                })
              });
              const verifyData = await verifyResp.json();
              if (verifyData.success) {
                // redirect to friendly success page
                if (verifyData.redirect_url) {
                  window.location.href = verifyData.redirect_url;
                } else {
                  window.location.reload();
                }
              } else {
                // redirect to failure page or show message
                const failUrl = 'razorpay/subscription_payment_fail.php';
                window.location.href = failUrl;
              }
            },
            modal: { ondismiss: function(){ payBtn.disabled = false; payBtn.textContent = 'Make Payment'; } }
          };

          const rzp = new Razorpay(options);
          rzp.open();
          payBtn.textContent = 'Processing...';

        } catch (err) {
          console.error(err);
          alert('Payment setup failed: ' + err.message);
          payBtn.disabled = false;
          payBtn.textContent = 'Make Payment';
        }
      });
    })();
  </script>
  </body>
  </html>

