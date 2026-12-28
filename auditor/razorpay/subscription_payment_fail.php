<?php
session_start();
require_once __DIR__ . '/../../config.php';
include __DIR__ . '/../header.php';
?>
<div class="container-fluid px-4 py-5">
  <div class="card mx-auto" style="max-width:720px">
    <div class="card-body text-center">
      <h3 class="mb-3 text-danger"><i class="bi bi-x-circle-fill"></i> Payment Failed</h3>
      <p class="mb-3">There was a problem processing your payment. Please try again or contact support.</p>
      <a href="../subscription_view.php" class="btn btn-primary">Try Again</a>
      <a href="../index.php" class="btn btn-secondary ms-2">Dashboard</a>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../footer.php'; ?>
