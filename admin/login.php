<?php
session_start();
include 'include/config.php';

if (!empty($_SESSION['admin_logged_in'])) {
    header("Location: index.php");
    exit();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login_username = trim($_POST['login_username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($login_username === '' || $password === '') {
        $error = 'Username and password are required.';
    } else {
        $stmt = $conn->prepare("SELECT id, name, login_username, password, user_type, status FROM pmc_user WHERE login_username = ? AND LOWER(user_type) = 'admin' AND status = 'Active' LIMIT 1");
        $stmt->bind_param("s", $login_username);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();

        if ($user && (password_verify($password, $user['password']) || $password === $user['password'])) {
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_id'] = (int)$user['id'];
            $_SESSION['admin_name'] = $user['name'];
            $_SESSION['admin_username'] = $user['login_username'];
            $_SESSION['admin_user_type'] = $user['user_type'];

            header("Location: index.php");
            exit();
        }

        $error = 'Invalid admin credentials.';
    }
}

include 'include/head.php';
?>
<div class="min-h-screen flex items-center justify-center p-6 lg:p-10 bg-gray-100">
    <div class="w-full max-w-5xl bg-white rounded-2xl shadow-xl border border-gray-200 overflow-hidden">
        <div class="grid grid-cols-1 lg:grid-cols-2 min-h-[620px]">
            <div class="hidden lg:flex flex-col justify-between bg-blue-700 text-white p-10">
                <div>
                    <div class="inline-flex items-center gap-3 px-4 py-2 rounded-lg bg-white/10 border border-white/20">
                        <div class="w-9 h-9 rounded-lg bg-white/20 flex items-center justify-center">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h5M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                            </svg>
                        </div>
                        <div>
                            <p class="text-xs uppercase tracking-wider text-blue-100">Station Cleaning</p>
                            <p class="font-semibold">Admin Panel</p>
                        </div>
                    </div>

                    <h2 class="text-4xl font-bold leading-tight mt-10">Welcome Back</h2>
                    <p class="text-blue-100 mt-4 text-base leading-relaxed">
                        Secure access for monitoring station cleanliness operations, team activity, and feedback systems.
                    </p>
                </div>

                <div class="space-y-3 text-sm text-blue-100">
                    <div class="flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-green-300"></span>
                        Centralized station management
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-green-300"></span>
                        Feedback users and question control
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-green-300"></span>
                        Role-based admin access
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-center p-6 sm:p-10 bg-white">
                <div class="w-full max-w-md">
                    <div class="mb-8 text-center lg:text-left">
                        <p class="text-xs font-semibold uppercase tracking-widest text-blue-600">Secure Sign In</p>
                        <h1 class="text-3xl font-bold text-gray-900 mt-2">Admin Login</h1>
                        <p class="text-gray-600 mt-2">Sign in to continue to the Station Cleaning dashboard</p>
                    </div>

                    <?php if ($error): ?>
                        <div class="mb-5 p-3.5 bg-red-50 border border-red-200 text-red-700 rounded-lg text-sm font-medium">
                            <?php echo htmlspecialchars($error); ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" class="space-y-5">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Username</label>
                            <input
                                type="text"
                                name="login_username"
                                required
                                class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-transparent transition"
                                placeholder="Enter username"
                                value="<?php echo htmlspecialchars($_POST['login_username'] ?? ''); ?>">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Password</label>
                            <input
                                type="password"
                                name="password"
                                required
                                class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-transparent transition"
                                placeholder="Enter password">
                        </div>

                        <button
                            type="submit"
                            class="w-full px-4 py-3 bg-blue-600 text-white rounded-xl hover:bg-blue-700 font-semibold transition">
                            Sign In
                        </button>
                    </form>

                    <p class="text-xs text-gray-500 mt-6 text-center lg:text-left">
                        Authorized administrators only.
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>