<?php
// Razorpay configuration - copy these values into this file or set them in an environment safe place.
// Replace the placeholders with your Razorpay credentials.
define('RAZORPAY_KEY_ID', 'rzp_test_your_key');
define('RAZORPAY_KEY_SECRET', 'your_key_secret');

// Optionally set currency
define('RAZORPAY_CURRENCY', 'INR');

// Webhook secret (set this in Razorpay dashboard when configuring webhook)
define('RAZORPAY_WEBHOOK_SECRET', 'your_webhook_secret');

// NOTE: Keep this file outside version control in production and populate values from env vars.
?>
