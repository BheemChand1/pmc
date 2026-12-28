<?php
session_save_path('/tmp');
session_start();

if (!isset($_SESSION['userId']) || empty($_SESSION['userId'])) {
    header('Location: ../login.php');
    exit();
}

if (strtolower((string)($_SESSION['db_usertype'] ?? $_SESSION['pmc_user_type'] ?? '')) !== 'auditor') {
    http_response_code(403);
    exit('Access denied.');
}

require_once __DIR__ . '/../config.php';

$stationId = (int)($_SESSION['stationId'] ?? $_SESSION['pmc_station_id'] ?? 0);
$stationName = trim((string)($_SESSION['stationName'] ?? ''));
$csrfToken = $_SESSION['auditor_users_csrf'] ?? '';
if (!is_string($csrfToken) || $csrfToken === '') {
    $csrfToken = bin2hex(random_bytes(32));
    $_SESSION['auditor_users_csrf'] = $csrfToken;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_password') {
    $flash = ['type' => 'danger', 'message' => 'Unable to change the password. Please try again.'];
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    $targetUserId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
    $oldPassword = (string)($_POST['old_password'] ?? '');
    $newPassword = (string)($_POST['new_password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');

    if (!hash_equals($csrfToken, $postedToken)) {
        $flash['message'] = 'Your session has expired. Refresh the page and try again.';
    } elseif ($stationId <= 0 || !$targetUserId || $targetUserId <= 0) {
        $flash['message'] = 'The selected user is not available for this station.';
    } elseif ($oldPassword === '' || $newPassword === '' || $confirmPassword === '') {
        $flash['message'] = 'Please enter the old password and complete both new password fields.';
    } elseif (strlen($newPassword) < 8) {
        $flash['message'] = 'The new password must be at least 8 characters long.';
    } elseif ($newPassword !== $confirmPassword) {
        $flash['message'] = 'The new password fields do not match.';
    } elseif ($newPassword === $oldPassword) {
        $flash['message'] = 'The new password must be different from the old password.';
    } else {
        $lookupStmt = $conn->prepare("SELECT password FROM pmc_user WHERE id = ? AND station_id = ? AND user_type = 'Auditor' LIMIT 1");
        if (!$lookupStmt) {
            error_log('Unable to prepare auditor password lookup: ' . $conn->error);
            $flash['message'] = 'Unable to verify the selected user right now.';
        } else {
            $lookupStmt->bind_param('ii', $targetUserId, $stationId);
            if (!$lookupStmt->execute()) {
                error_log('Unable to execute auditor password lookup: ' . $lookupStmt->error);
                $flash['message'] = 'Unable to verify the selected user right now.';
                $lookupStmt->close();
            } else {
                $userResult = $lookupStmt->get_result();
                $targetUser = $userResult ? $userResult->fetch_assoc() : null;
                $lookupStmt->close();

                if (!$targetUser) {
                    $flash['message'] = 'The selected user is not available for this station.';
                } else {
                    $storedPassword = (string)$targetUser['password'];
                    $oldPasswordMatches = password_verify($oldPassword, $storedPassword)
                        || hash_equals($storedPassword, $oldPassword);

                    if (!$oldPasswordMatches) {
                        $flash['message'] = 'The old password is incorrect.';
                    } else {
                        $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
                        $updateStmt = $conn->prepare("UPDATE pmc_user SET password = ? WHERE id = ? AND station_id = ? AND user_type = 'Auditor' AND password = ?");
                        if (!$updateStmt) {
                            error_log('Unable to prepare auditor password update: ' . $conn->error);
                            $flash['message'] = 'Unable to update the password right now.';
                        } else {
                            $updateStmt->bind_param('siis', $passwordHash, $targetUserId, $stationId, $storedPassword);
                            if (!$updateStmt->execute()) {
                                error_log('Unable to execute auditor password update: ' . $updateStmt->error);
                                $flash['message'] = 'Unable to update the password right now.';
                            } elseif ($updateStmt->affected_rows === 1) {
                                $flash = ['type' => 'success', 'message' => 'Password changed successfully.'];
                            } else {
                                $flash['message'] = 'The password changed before this request completed. Refresh the page and try again.';
                            }
                            $updateStmt->close();
                        }
                    }
                }
            }
        }
    }

    $_SESSION['auditor_users_flash'] = $flash;
    header('Location: users.php');
    exit();
}

$flash = $_SESSION['auditor_users_flash'] ?? null;
unset($_SESSION['auditor_users_flash']);

$users = [];
$loadError = '';
if ($stationId > 0) {
    $usersStmt = $conn->prepare("SELECT id, name, login_username, email, phone_number, designation, status FROM pmc_user WHERE station_id = ? AND user_type = 'Auditor' ORDER BY name ASC, id ASC");
    if (!$usersStmt) {
        error_log('Unable to prepare station auditor listing: ' . $conn->error);
        $loadError = 'Unable to load users right now.';
    } else {
        $usersStmt->bind_param('i', $stationId);
        if (!$usersStmt->execute()) {
            error_log('Unable to execute station auditor listing: ' . $usersStmt->error);
            $loadError = 'Unable to load users right now.';
        } else {
            $usersResult = $usersStmt->get_result();
            while ($usersResult && ($user = $usersResult->fetch_assoc())) {
                $users[] = $user;
            }
        }
        $usersStmt->close();
    }
} else {
    $loadError = 'No station is associated with this session.';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Auditor Users</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/css/adminlte.css">
    <style>
        .users-page { padding: 24px 16px; }
        .users-shell { max-width: 1100px; margin: 0 auto; }
        .users-table th { white-space: nowrap; }
        .users-table td { vertical-align: middle; }
    </style>
</head>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
<div class="app-wrapper">
    <?php include 'header.php'; ?>
    <main class="app-main">
        <div class="app-content">
            <div class="container-fluid users-page">
                <div class="users-shell">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <div>
                            <h1 class="h3 mb-1">Auditor Users</h1>
                            <p class="text-secondary mb-0">
                                Users for <?php echo htmlspecialchars($stationName !== '' ? $stationName : 'this station', ENT_QUOTES, 'UTF-8'); ?>
                            </p>
                        </div>
                    </div>

                    <?php if (is_array($flash)): ?>
                        <div class="alert alert-<?php echo htmlspecialchars((string)($flash['type'] ?? 'info'), ENT_QUOTES, 'UTF-8'); ?>" role="alert">
                            <?php echo htmlspecialchars((string)($flash['message'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($loadError !== ''): ?>
                        <div class="alert alert-danger" role="alert"><?php echo htmlspecialchars($loadError, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php else: ?>
                        <div class="card">
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-striped table-hover users-table mb-0">
                                        <thead>
                                            <tr>
                                                <th>Name</th>
                                                <th>Username</th>
                                                <th>Email</th>
                                                <th>Phone</th>
                                                <th>Designation</th>
                                                <th>Status</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($users)): ?>
                                                <tr>
                                                    <td colspan="7" class="text-center text-secondary py-4">No auditor users found for this station.</td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($users as $user): ?>
                                                    <tr>
                                                        <td><?php echo htmlspecialchars((string)($user['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                                        <td><?php echo htmlspecialchars((string)($user['login_username'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                                        <td><?php echo htmlspecialchars((string)($user['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                                        <td><?php echo htmlspecialchars((string)($user['phone_number'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                                        <td><?php echo htmlspecialchars((string)($user['designation'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                                        <td><?php echo htmlspecialchars((string)($user['status'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                                        <td>
                                                            <button
                                                                type="button"
                                                                class="btn btn-sm btn-primary"
                                                                data-bs-toggle="modal"
                                                                data-bs-target="#changePasswordModal"
                                                                data-user-id="<?php echo (int)$user['id']; ?>"
                                                                data-user-name="<?php echo htmlspecialchars((string)($user['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                                                                <i class="bi bi-key me-1"></i>Change Password
                                                            </button>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>

    <div class="modal fade" id="changePasswordModal" tabindex="-1" aria-labelledby="changePasswordModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="users.php">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5" id="changePasswordModalLabel">Change Password</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p>Changing password for <strong id="changePasswordUserName"></strong>.</p>
                        <input type="hidden" name="action" value="change_password">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="user_id" id="changePasswordUserId" value="">
                        <div class="mb-3">
                            <label for="oldPassword" class="form-label">Old password</label>
                            <input type="password" class="form-control" id="oldPassword" name="old_password" autocomplete="current-password" required>
                        </div>
                        <div class="mb-3">
                            <label for="newPassword" class="form-label">New password</label>
                            <input type="password" class="form-control" id="newPassword" name="new_password" autocomplete="new-password" minlength="8" required>
                        </div>
                        <div>
                            <label for="confirmPassword" class="form-label">Confirm new password</label>
                            <input type="password" class="form-control" id="confirmPassword" name="confirm_password" autocomplete="new-password" minlength="8" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Password</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?php include 'footer.php'; ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/browser/overlayscrollbars.browser.es6.min.js" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.min.js" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0-beta3/dist/js/adminlte.js"></script>
<script>
    const changePasswordModal = document.getElementById('changePasswordModal');
    changePasswordModal.addEventListener('show.bs.modal', function (event) {
        const button = event.relatedTarget;
        changePasswordModal.querySelector('form').reset();
        document.getElementById('changePasswordUserId').value = button.dataset.userId;
        document.getElementById('changePasswordUserName').textContent = button.dataset.userName;
    });
</script>
</body>
</html>
