<?php
session_save_path('/tmp');
session_start();
require_once __DIR__ . '/../config.php';

$loginError = '';
$loginUsername = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $loginUsername = trim($_POST['login_username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($loginUsername === '' || $password === '') {
        $loginError = 'Username and password are required.';
    } else {
        $stmt = $conn->prepare("SELECT id, name, login_username, password, user_type, station_id, division_id, status FROM pmc_user WHERE login_username = ? AND status = 'Active' LIMIT 1");
        if (!$stmt) {
            $loginError = 'Unable to process login query right now.';
        } else {
            $stmt->bind_param('s', $loginUsername);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result ? $result->fetch_assoc() : null;
            $stmt->close();

            if (!$user || !(password_verify($password, $user['password']) || hash_equals((string) $user['password'], $password))) {
                $loginError = 'Invalid credentials.';
            } else {
                session_regenerate_id(true);
                $userType = strtolower((string) $user['user_type']);
                $_SESSION['pmc_logged_in'] = true;
                $_SESSION['pmc_user_id'] = (int) $user['id'];
                $_SESSION['pmc_name'] = $user['name'];
                $_SESSION['pmc_username'] = $user['login_username'];
                $_SESSION['pmc_user_type'] = $user['user_type'];
                $_SESSION['pmc_station_id'] = $user['station_id'] !== null ? (int) $user['station_id'] : null;

                if ($userType === 'admin') {
                    $_SESSION['admin_logged_in'] = true;
                    $_SESSION['admin_id'] = (int) $user['id'];
                    $_SESSION['admin_name'] = $user['name'];
                    $_SESSION['admin_username'] = $user['login_username'];
                    $_SESSION['admin_user_type'] = $user['user_type'];
                    header('Location: ../admin/index.php');
                    exit();
                }
                if ($userType === 'chi' || $userType === 'viewer') {
                    $_SESSION['userId'] = (int) $user['id'];
                    $_SESSION['stationId'] = $user['station_id'] !== null ? (int) $user['station_id'] : '';
                    $_SESSION['db_usertype'] = $user['user_type'];
                    header('Location: ../auditor/index.php');
                    exit();
                }
                if ($userType === 'division') {
                    $_SESSION['userId'] = (int) $user['id'];
                    $_SESSION['stationId'] = $user['station_id'] !== null ? (int) $user['station_id'] : '';
                    $_SESSION['divisionId'] = $user['division_id'] !== null ? (int) $user['division_id'] : '';
                    $_SESSION['db_usertype'] = $user['user_type'];
                    header('Location: ../division/index.php');
                    exit();
                }
                $loginError = 'Login is only enabled for Admin, Chi, Division, and Viewer users.';
            }
        }
    }
}

function websiteEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>PMC Login</title>
    <link rel="stylesheet" href="css/style.css">
</head>

<body>
    <header class="site-header">
        <div class="container nav"><a class="brand" href="index.html"><img src="assets/railway-logo.png" alt="Indian Railway logo"><span>INDIAN RAILWAY</span></a><button class="menu-toggle" aria-label="Toggle navigation">Menu</button>
            <nav class="nav-links"><a href="index.html">Home</a><a href="about.html">About</a><a href="how-it-works.html">How It Works</a><a href="features.html">Features</a><a href="contact.php">Contact</a><a class="btn small" href="login.php">Login</a></nav>
        </div>
    </header>
    <main class="login-page">
        <section class="login-shell">
            <div class="login-art"><img src="assets/login-security.jpg" alt="Secure PMC login graphic"></div>
            <form class="login-panel" method="post" action="login.php">
                <div class="eyebrow">Secure Access</div>
                <h2>Welcome Back!</h2>
                <p>Login to your PMC Dashboard</p><?php if ($loginError !== ''): ?><div class="mock-note form-message" role="alert"><?php echo websiteEscape($loginError); ?></div><?php endif; ?><div class="field"><label for="login_username">Username</label><input id="login_username" name="login_username" autocomplete="username" placeholder="Username" value="<?php echo websiteEscape($loginUsername); ?>" required></div>
                <div class="field"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" placeholder="Password" required></div>
                <div class="login-meta"><label><input type="checkbox" name="remember"> Remember Me</label><a href="#">Forgot Password?</a></div><button class="btn primary" type="submit">Login</button>
                <div class="helper-note">Secure. Smart. Transparent.<br>Cleaner Platforms, Better Journeys.</div>
            </form>
        </section>
    </main>
    <footer class="footer">
        <div class="container footer-inner"><span>PMC - Platform Mechanized Cleaning System</span><span>Powered by Beatle Analytics</span></div>
    </footer>
    <script src="js/main.js"></script>
</body>

</html>
