<?php
session_save_path('/tmp');
session_start();

if (!isset($_SESSION['userId']) || empty($_SESSION['userId'])) {
    header('Location: ../login.php');
    exit();
}

require_once __DIR__ . '/../config.php';

$stationId = (int)($_SESSION['stationId'] ?? $_SESSION['pmc_station_id'] ?? 0);
$stationName = trim((string)($_SESSION['stationName'] ?? ''));
$csrfToken = $_SESSION['auditor_users_csrf'] ?? '';
if (!is_string($csrfToken) || $csrfToken === '') {
    $csrfToken = bin2hex(random_bytes(32));
    $_SESSION['auditor_users_csrf'] = $csrfToken;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $flash = ['type' => 'danger', 'message' => 'Unable to process the request. Please try again.'];
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    $targetUserId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
    $newPassword = (string)($_POST['new_password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');

    if (!hash_equals($csrfToken, $postedToken)) {
        $flash['message'] = 'Your session has expired. Refresh the page and try again.';
    } else {
        $name = trim((string)($_POST['name'] ?? ''));
        $username = trim((string)($_POST['login_username'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $phone = trim((string)($_POST['phone_number'] ?? ''));
        $designation = trim((string)($_POST['designation'] ?? ''));
        $type = (string)($_POST['user_type'] ?? '');
        $allowedTypes = ['Auditor', 'Viewer'];
        if ($action === 'update_profile') {
            $targetUserId = (int)($_SESSION['userId'] ?? 0);
            if ($name === '' || $username === '') $flash['message'] = 'Name and username are required.';
            else {
                $sql = $newPassword !== '' ? "UPDATE pmc_user SET name = ?, login_username = ?, password = ? WHERE id = ? AND user_type = 'Chi'" : "UPDATE pmc_user SET name = ?, login_username = ? WHERE id = ? AND user_type = 'Chi'";
                $stmt = $conn->prepare($sql);
                if ($newPassword !== '') { $hash = password_hash($newPassword, PASSWORD_DEFAULT); $stmt->bind_param('sssi', $name, $username, $hash, $targetUserId); }
                else $stmt->bind_param('ssi', $name, $username, $targetUserId);
                $flash = $stmt->execute() ? ['type' => 'success', 'message' => 'Chi profile updated successfully.'] : ['type' => 'danger', 'message' => 'Username may already be in use.'];
                $stmt->close();
            }
        } elseif ($action === 'save_user' && $stationId > 0 && in_array($type, $allowedTypes, true) && $name !== '' && $username !== '') {
            if ($targetUserId > 0) {
                $stmt = $conn->prepare("UPDATE pmc_user SET name = ?, login_username = ?, user_type = ? WHERE id = ? AND station_id = ? AND user_type IN ('Auditor','Viewer')");
                $stmt->bind_param('sssii', $name, $username, $type, $targetUserId, $stationId);
            } else {
                if ($newPassword === '' || strlen($newPassword) < 8 || $newPassword !== $confirmPassword) { $flash['message'] = 'Enter matching password of at least 8 characters.'; goto finish_request; }
                $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO pmc_user (name, login_username, password, email, phone_number, designation, user_type, station_id, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Active')");
                $stmt->bind_param('sssssssi', $name, $username, $hash, $email, $phone, $designation, $type, $stationId);
            }
            $flash = $stmt->execute() ? ['type' => 'success', 'message' => 'User saved successfully.'] : ['type' => 'danger', 'message' => 'Unable to save user. Username may already be in use.']; $stmt->close();
        } elseif ($action === 'change_password' && $targetUserId > 0 && strlen($newPassword) >= 8 && $newPassword === $confirmPassword) {
            $hash = password_hash($newPassword, PASSWORD_DEFAULT); $stmt = $conn->prepare("UPDATE pmc_user SET password = ? WHERE id = ? AND station_id = ? AND user_type IN ('Auditor','Viewer')"); $stmt->bind_param('sii', $hash, $targetUserId, $stationId); $flash = $stmt->execute() ? ['type' => 'success', 'message' => 'Password updated successfully.'] : $flash; $stmt->close();
        } else { $flash['message'] = 'Please complete all required fields.'; }
    }

    finish_request:
    $_SESSION['auditor_users_flash'] = $flash;
    header('Location: users.php');
    exit();
}

$flash = $_SESSION['auditor_users_flash'] ?? null;
unset($_SESSION['auditor_users_flash']);

$users = [];
$chiUser = null;
$loadError = '';
if ($stationId > 0) {
    $chiStmt = $conn->prepare("SELECT id, name, login_username FROM pmc_user WHERE id = ? AND user_type = 'Chi' LIMIT 1");
    $chiId = (int)($_SESSION['userId'] ?? 0); $chiStmt->bind_param('i', $chiId); $chiStmt->execute(); $chiUser = $chiStmt->get_result()->fetch_assoc(); $chiStmt->close();
    $usersStmt = $conn->prepare("SELECT id, name, login_username, email, phone_number, designation, status, user_type FROM pmc_user WHERE station_id = ? AND user_type IN ('Auditor','Viewer') ORDER BY user_type ASC, name ASC, id ASC");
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
        .users-toolbar { background: linear-gradient(135deg,#0d6efd,#284b9b); color:#fff; border-radius:14px; padding:20px; }
        .users-toolbar .form-control { max-width:320px; }
        .serial-link { border:0; background:transparent; color:#0d6efd; font-weight:700; }
        .serial-link:hover { text-decoration:underline; }
    </style>
</head>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
<div class="app-wrapper">
    <?php include 'header.php'; ?>
    <main class="app-main">
        <div class="app-content">
            <div class="container-fluid users-page">
                <div class="users-shell">
                    <div class="users-toolbar d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                        <div>
                            <h1 class="h3 mb-1">Station Users</h1>
                            <p class="mb-0 opacity-75">
                                Users for <?php echo htmlspecialchars($stationName !== '' ? $stationName : 'this station', ENT_QUOTES, 'UTF-8'); ?>
                            </p>
                        </div><input id="userSearch" class="form-control" type="search" placeholder="Search users..." aria-label="Search users">
                    </div>

                    <?php if (is_array($flash)): ?>
                        <div class="alert alert-<?php echo htmlspecialchars((string)($flash['type'] ?? 'info'), ENT_QUOTES, 'UTF-8'); ?>" role="alert">
                            <?php echo htmlspecialchars((string)($flash['message'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    <?php endif; ?>

                    <div class="card mb-3">
                        <div class="card-header"><strong>Admin Account</strong></div>
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center"><div><h5 class="mb-1"><?php echo htmlspecialchars((string)($chiUser['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></h5><span class="text-secondary">Username: <?php echo htmlspecialchars((string)($chiUser['login_username'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></span></div><button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#editAdminModal"><i class="bi bi-pencil me-1"></i>Edit Account</button></div>
                        </div>
                    </div>

                    <div class="card mb-3"><div class="card-header d-flex justify-content-between align-items-center"><strong>Station Users</strong><div><button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#addUserModal" data-user-type="Auditor">Add Auditor</button> <button class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#addUserModal" data-user-type="Viewer">Add Viewer</button></div></div></div>

                    <?php if ($loadError !== ''): ?>
                        <div class="alert alert-danger" role="alert"><?php echo htmlspecialchars($loadError, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php else: ?>
                        <div class="card">
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-striped table-hover users-table mb-0">
                                        <thead>
                                            <tr>
                                                <th>S.No.</th><th>Name</th>
                                                <th>Username</th>
                                                <th>Email</th>
                                                <th>Phone</th>
                                                <th>Designation</th>
                                                <th>User Type</th>
                                                <th>Status</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($users)): ?>
                                                <tr>
                                                    <td colspan="9" class="text-center text-secondary py-4">No Auditor or Viewer users found for this station.</td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($users as $user): ?>
                                                    <tr data-user-row>
                                                        <td><button type="button" class="serial-link" data-bs-toggle="modal" data-bs-target="#editUserModal" data-user-id="<?php echo (int)$user['id']; ?>" data-user-name="<?php echo htmlspecialchars((string)$user['name'], ENT_QUOTES, 'UTF-8'); ?>" data-user-username="<?php echo htmlspecialchars((string)$user['login_username'], ENT_QUOTES, 'UTF-8'); ?>" data-user-type="<?php echo htmlspecialchars((string)$user['user_type'], ENT_QUOTES, 'UTF-8'); ?>"></button></td>
                                                        <td><?php echo htmlspecialchars((string)($user['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                                        <td><?php echo htmlspecialchars((string)($user['login_username'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                                        <td><?php echo htmlspecialchars((string)($user['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                                        <td><?php echo htmlspecialchars((string)($user['phone_number'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                                        <td><?php echo htmlspecialchars((string)($user['designation'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                                        <td><?php echo htmlspecialchars((string)($user['user_type'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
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
                                                            <button type="button" class="btn btn-sm btn-outline-secondary ms-1" data-bs-toggle="modal" data-bs-target="#editUserModal" data-user-id="<?php echo (int)$user['id']; ?>" data-user-name="<?php echo htmlspecialchars((string)$user['name'], ENT_QUOTES, 'UTF-8'); ?>" data-user-username="<?php echo htmlspecialchars((string)$user['login_username'], ENT_QUOTES, 'UTF-8'); ?>" data-user-type="<?php echo htmlspecialchars((string)$user['user_type'], ENT_QUOTES, 'UTF-8'); ?>"><i class="bi bi-pencil me-1"></i>Edit</button>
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

    <div class="modal fade" id="addUserModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content"><form method="post" action="users.php"><div class="modal-header"><h2 class="modal-title fs-5" id="addUserTitle">Add User</h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><input type="hidden" name="action" value="save_user"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>"><input type="hidden" name="user_type" id="addUserType"><div class="row g-3"><div class="col-md-6"><label class="form-label">Name</label><input class="form-control" name="name" required></div><div class="col-md-6"><label class="form-label">Username</label><input class="form-control" name="login_username" required></div><div class="col-md-6"><label class="form-label">Email</label><input class="form-control" type="email" name="email" required></div><div class="col-md-6"><label class="form-label">Phone Number</label><input class="form-control" name="phone_number" required></div><div class="col-md-6"><label class="form-label">Designation</label><input class="form-control" name="designation" required></div><div class="col-md-6"><label class="form-label">Password</label><input class="form-control" type="password" name="new_password" minlength="8" required></div><div class="col-md-6"><label class="form-label">Confirm Password</label><input class="form-control" type="password" name="confirm_password" minlength="8" required></div></div></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Create User</button></div></form></div></div></div>

    <div class="modal fade" id="editUserModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form method="post" action="users.php">
            <div class="modal-header"><h2 class="modal-title fs-5">Edit User</h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <input type="hidden" name="action" value="save_user"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>"><input type="hidden" name="user_id" id="editUserId">
                <div class="mb-3"><label class="form-label">Name</label><input class="form-control" name="name" id="editUserName" required></div>
                <div class="mb-3"><label class="form-label">Username</label><input class="form-control" name="login_username" id="editUserUsername" required></div>
                <div><label class="form-label">User Type</label><select class="form-select" name="user_type" id="editUserType"><option value="Auditor">Auditor</option><option value="Viewer">Viewer</option></select></div>
            </div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save Changes</button></div>
        </form></div></div>
    </div>

    <div class="modal fade" id="editAdminModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form method="post" action="users.php"><div class="modal-header"><h2 class="modal-title fs-5">Edit Admin Account</h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><input type="hidden" name="action" value="update_profile"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>"><div class="mb-3"><label class="form-label">Name</label><input class="form-control" name="name" value="<?php echo htmlspecialchars((string)($chiUser['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" required></div><div class="mb-3"><label class="form-label">Username</label><input class="form-control" name="login_username" value="<?php echo htmlspecialchars((string)($chiUser['login_username'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" required></div><div><label class="form-label">New Password (optional)</label><input class="form-control" type="password" name="new_password" minlength="8"></div></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save Changes</button></div></form></div></div></div>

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
    const userRows = Array.from(document.querySelectorAll('[data-user-row]'));
    const userSearch = document.getElementById('userSearch');
    const pageSize = 10;
    let currentPage = 1;
    function renderUsers() {
        const query = (userSearch ? userSearch.value : '').toLowerCase().trim();
        const filtered = userRows.filter(row => row.textContent.toLowerCase().includes(query));
        const pages = Math.max(1, Math.ceil(filtered.length / pageSize));
        currentPage = Math.min(currentPage, pages);
        userRows.forEach(row => row.style.display = 'none');
        filtered.slice((currentPage - 1) * pageSize, currentPage * pageSize).forEach((row, index) => {
            row.style.display = '';
            const serial = row.querySelector('.serial-link');
            if (serial) serial.textContent = String((currentPage - 1) * pageSize + index + 1);
        });
        let pager = document.getElementById('usersPager');
        if (!pager) { pager = document.createElement('div'); pager.id = 'usersPager'; pager.className = 'd-flex justify-content-end gap-2 p-3'; document.querySelector('.users-table').parentElement.parentElement.appendChild(pager); }
        pager.innerHTML = `<button class="btn btn-sm btn-outline-primary" ${currentPage <= 1 ? 'disabled' : ''}>Previous</button><span class="align-self-center small">Page ${currentPage} of ${pages}</span><button class="btn btn-sm btn-outline-primary" ${currentPage >= pages ? 'disabled' : ''}>Next</button>`;
        pager.children[0].onclick = () => { currentPage--; renderUsers(); }; pager.children[2].onclick = () => { currentPage++; renderUsers(); };
    }
    if (userSearch) userSearch.addEventListener('input', () => { currentPage = 1; renderUsers(); });
    renderUsers();

    const changePasswordModal = document.getElementById('changePasswordModal');
    changePasswordModal.addEventListener('show.bs.modal', function (event) {
        const button = event.relatedTarget;
        changePasswordModal.querySelector('form').reset();
        document.getElementById('changePasswordUserId').value = button.dataset.userId;
        document.getElementById('changePasswordUserName').textContent = button.dataset.userName;
    });
    const editUserModal = document.getElementById('editUserModal');
    editUserModal.addEventListener('show.bs.modal', function (event) {
        const button = event.relatedTarget;
        document.getElementById('editUserId').value = button.dataset.userId;
        document.getElementById('editUserName').value = button.dataset.userName;
        document.getElementById('editUserUsername').value = button.dataset.userUsername;
        document.getElementById('editUserType').value = button.dataset.userType;
    });
    document.getElementById('addUserModal').addEventListener('show.bs.modal', function (event) {
        const type = event.relatedTarget.dataset.userType;
        document.getElementById('addUserType').value = type;
        document.getElementById('addUserTitle').textContent = 'Add ' + type;
    });
</script>
</body>
</html>
