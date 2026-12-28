<?php
$contactError = '';
$contactSuccess = '';
$fields = ['name' => '', 'email' => '', 'station' => '', 'phone' => '', 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($fields as $field => $_value) {
        $fields[$field] = trim((string) ($_POST[$field] ?? ''));
    }
    if ($fields['name'] === '' || $fields['email'] === '' || $fields['message'] === '') {
        $contactError = 'Name, email and message are required.';
    } elseif (!filter_var($fields['email'], FILTER_VALIDATE_EMAIL)) {
        $contactError = 'Please enter a valid email address.';
    } else {
        $host = preg_replace('/[^a-z0-9.-]/i', '', $_SERVER['SERVER_NAME'] ?? 'localhost');
        $message = "Name: {$fields['name']}\nEmail: {$fields['email']}\nStation / Division: {$fields['station']}\nPhone: {$fields['phone']}\n\nMessage:\n{$fields['message']}";
        $headers = ['MIME-Version: 1.0', 'Content-Type: text/plain; charset=UTF-8', "From: PMC Website <no-reply@{$host}>", "Reply-To: {$fields['email']}"];
        if (mail('info@beatleanalytics.com', 'New PMC website enquiry', $message, implode("\r\n", $headers))) {
            $contactSuccess = 'Thank you. Your enquiry has been sent successfully.';
            $fields = array_fill_keys(array_keys($fields), '');
        } else {
            $contactError = 'Mail sending failed. Please try again later.';
        }
    }
}
function contactEscape(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Contact PMC</title><link rel="stylesheet" href="css/style.css"></head><body>
<header class="site-header"><div class="container nav"><a class="brand" href="index.html"><img src="assets/railway-logo.png" alt="Indian Railway logo"><span>INDIAN RAILWAY</span></a><button class="menu-toggle" aria-label="Toggle navigation">Menu</button><nav class="nav-links"><a href="index.html">Home</a><a href="about.html">About</a><a href="how-it-works.html">How It Works</a><a href="features.html">Features</a><a class="active" href="contact.php">Contact</a><a class="btn small" href="login.php">Login</a></nav></div></header>
<main><section class="page-hero"><div class="container"><div class="eyebrow">Contact</div><h1>Ready to Modernize<br><span class="gradient-text">Station Cleanliness?</span></h1><p>Tell us how we can help with your PMC operations.</p></div></section><section class="section" style="padding-top:20px"><div class="container contact-grid"><aside class="glass-card contact-card"><div class="eyebrow">PMC Support</div><h3>Let's build a cleaner, more measurable operation.</h3><div class="contact-list"><div class="contact-item"><div class="contact-dot">Email</div><div><strong>Email</strong><br><span style="color:#8ea7bb">info@beatleanalytics.com</span></div></div><div class="contact-item"><div class="contact-dot">Org</div><div><strong>Organization</strong><br><span style="color:#8ea7bb">Beatle Analytics</span></div></div></div></aside><form class="glass-card form-card" method="post" action="contact.php"><?php if ($contactSuccess !== ''): ?><div class="mock-note form-message" role="status"><?php echo contactEscape($contactSuccess); ?></div><?php endif; ?><?php if ($contactError !== ''): ?><div class="mock-note form-message" role="alert"><?php echo contactEscape($contactError); ?></div><?php endif; ?><div class="grid-2"><div class="field"><label for="name">Name</label><input id="name" name="name" required placeholder="Your name" value="<?php echo contactEscape($fields['name']); ?>"></div><div class="field"><label for="email">Email</label><input id="email" name="email" type="email" required placeholder="you@example.com" value="<?php echo contactEscape($fields['email']); ?>"></div></div><div class="grid-2"><div class="field"><label for="station">Station / Division</label><input id="station" name="station" placeholder="Station or division" value="<?php echo contactEscape($fields['station']); ?>"></div><div class="field"><label for="phone">Phone</label><input id="phone" name="phone" placeholder="Contact number" value="<?php echo contactEscape($fields['phone']); ?>"></div></div><div class="field"><label for="message">Message</label><textarea id="message" name="message" rows="6" required placeholder="Tell us about your requirement"><?php echo contactEscape($fields['message']); ?></textarea></div><button class="btn primary" type="submit">Send Enquiry</button></form></div></section></main>
<footer class="footer"><div class="container footer-inner"><span>PMC - Platform Mechanized Cleaning System</span><span>Powered by Beatle Analytics</span></div></footer><script src="js/main.js"></script></body></html>
