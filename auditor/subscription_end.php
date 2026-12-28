<?php
// Styled subscription expired page — does not include header to avoid redirect loops.
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Subscription Expired</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css">
  <style>
    html,body{height:100%;}
    body{font-family: "Source Sans 3", system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial; background: radial-gradient(circle at top, #f7fbff 0%, #eef4f9 48%, #e8eef5 100%); display:flex; align-items:center; justify-content:center; padding:24px;}
    .expiry-shell{width:100%;max-width:980px}
    .card-expiry{background:#fff;border:1px solid #e6eef6;border-radius:20px;box-shadow:0 20px 60px rgba(15,23,42,0.10);overflow:hidden}
    .card-header{background:linear-gradient(135deg,#3c8dbc 0%,#2f78a5 100%);color:#fff;padding:24px 28px;display:flex;gap:16px;align-items:center}
    .card-header .icon{width:60px;height:60px;border-radius:16px;background:rgba(255,255,255,0.14);display:flex;align-items:center;justify-content:center;font-size:28px;flex-shrink:0}
    .card-body{padding:30px 28px 32px}
    .lead{color:#0f172a;font-size:20px;font-weight:700;margin:0 0 12px}
    .muted{color:#64748b;margin-bottom:0;max-width:760px}
    .actions{margin-top:24px;display:flex;gap:12px;flex-wrap:wrap}
    .btn-secondary{background:#ffffff;color:#334155;border:1px solid #cbd5e1;border-radius:12px;padding:12px 18px;text-decoration:none;display:inline-flex;align-items:center;gap:8px;font-weight:600}
    .btn-primary{background:linear-gradient(135deg,#3c8dbc 0%,#2f78a5 100%);color:#fff;border-radius:12px;padding:12px 18px;text-decoration:none;display:inline-flex;align-items:center;gap:8px;font-weight:700;box-shadow:0 10px 24px rgba(60,141,188,0.24)}
    .small-note{font-size:13px;color:#94a3b8;margin-top:16px}
    .status-pill{display:inline-flex;align-items:center;gap:8px;background:rgba(255,255,255,0.16);border:1px solid rgba(255,255,255,0.2);border-radius:999px;padding:8px 14px;font-size:13px;font-weight:700;letter-spacing:.2px}
  </style>
</head>
<body>
  <div class="expiry-shell">
    <div class="card-expiry">
      <div class="card-header">
        <div class="icon"><i class="bi bi-lock-fill"></i></div>
        <div>
          <h2 style="margin:0;font-size:20px">Subscription Expired or Disabled</h2>
          <div style="opacity:0.95;font-size:13px">Access restricted — reports are locked</div>
        </div>
      </div>
      <div class="card-body">
        <div class="status-pill" style="background:#eff6ff;color:#1d4ed8;border-color:#bfdbfe;margin-bottom:18px;">
          <i class="bi bi-exclamation-triangle-fill"></i>
          Subscription renewal required
        </div>

        <p class="lead">Your station subscription is currently inactive or has expired.</p>
        <p class="muted">All reporting and data entry functionality has been temporarily disabled for this station. Renew the subscription to restore access immediately.</p>

        <div class="actions">
          <a class="btn-primary" href="subscription_view.php"><i class="bi bi-credit-card-2-front"></i>Pay Now</a>
          <a class="btn-secondary" href="../logout.php"><i class="bi bi-box-arrow-right"></i>Sign out</a>
        </div>

        <div class="small-note">If you believe this is an error, please provide your station code and any relevant details when contacting support.</div>
      </div>
    </div>
  </div>
</body>
</html>
