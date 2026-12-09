<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
$currentUser = require_login();
$pdo = get_db();

$isAdmin = ($currentUser['role'] === 'admin');
$flashSuccess = '';
$flashError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'change_own_password') {
        $currentPw = (string) ($_POST['current_password'] ?? '');
        $newPw     = (string) ($_POST['new_password'] ?? '');
        $confirmPw = (string) ($_POST['confirm_password'] ?? '');

        $stmtMe = $pdo->prepare("SELECT password_hash FROM users WHERE id = :id LIMIT 1");
        $stmtMe->execute([':id' => $currentUser['id']]);
        $meRow = $stmtMe->fetch();

        if (!$meRow || !password_verify($currentPw, $meRow['password_hash'])) {
            $flashError = 'Current password is incorrect.';
        } elseif (strlen($newPw) < 6) {
            $flashError = 'New password must be at least 6 characters.';
        } elseif ($newPw !== $confirmPw) {
            $flashError = 'New password confirmation does not match.';
        } else {
            $pdo->prepare("UPDATE users SET password_hash = :hash WHERE id = :id")
                ->execute([':hash' => password_hash($newPw, PASSWORD_DEFAULT), ':id' => $currentUser['id']]);
            log_user_activity($pdo, $currentUser['id'], 'PASSWORD_CHANGE', 'User Management', 'Updated own account password');
            $flashSuccess = 'Your password has been updated.';
        }
    } elseif (!$isAdmin) {
        http_response_code(403);
        $flashError = 'Only administrators can manage other user accounts.';
    } elseif ($action === 'create_user') {
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $username = trim((string) ($_POST['username'] ?? ''));
        $email    = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $role     = (string) ($_POST['role'] ?? 'operator');

        if ($fullName === '' || $username === '' || $email === '' || strlen($password) < 6) {
            $flashError = 'Full name, username, valid email, and a password of at least 6 characters are required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $flashError = 'Enter a valid email address.';
        } elseif (!in_array($role, ['admin', 'operator', 'viewer'], true)) {
            $flashError = 'Select a valid role.';
        } else {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO users (full_name, username, email, password_hash, role, status)
                    VALUES (:fn, :un, :em, :pw, :role, 'active')
                ");
                $stmt->execute([
                    ':fn'   => $fullName,
                    ':un'   => $username,
                    ':em'   => $email,
                    ':pw'   => password_hash($password, PASSWORD_DEFAULT),
                    ':role' => $role,
                ]);
                log_user_activity($pdo, $currentUser['id'], 'USER_CREATE', 'User Management', "Created user {$username} ({$role})");
                $flashSuccess = "User {$username} added.";
            } catch (PDOException $e) {
                $flashError = 'Username or email already exists.';
            }
        }
    } elseif ($action === 'update_user') {
        $userId   = (int) ($_POST['user_id'] ?? 0);
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $email    = trim((string) ($_POST['email'] ?? ''));
        $role     = (string) ($_POST['role'] ?? 'operator');
        $status   = (string) ($_POST['status'] ?? 'active');
        $newPw    = (string) ($_POST['new_password'] ?? '');

        if ($userId <= 0 || $fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $flashError = 'Provide a valid full name and email address.';
        } elseif (!in_array($role, ['admin', 'operator', 'viewer'], true) || !in_array($status, ['active', 'inactive'], true)) {
            $flashError = 'Invalid role or account status.';
        } elseif ($userId === $currentUser['id'] && $status === 'inactive') {
            $flashError = 'You cannot deactivate your own active session account.';
        } else {
            try {
                $pdo->prepare("
                    UPDATE users
                    SET full_name = :fn, email = :em, role = :role, status = :st
                    WHERE id = :id
                ")->execute([
                    ':fn'   => $fullName,
                    ':em'   => $email,
                    ':role' => $role,
                    ':st'   => $status,
                    ':id'   => $userId,
                ]);

                if ($newPw !== '') {
                    if (strlen($newPw) < 6) {
                        $flashError = 'Details saved, but new password was skipped (must be at least 6 characters).';
                    } else {
                        $pdo->prepare("UPDATE users SET password_hash = :pw WHERE id = :id")
                            ->execute([':pw' => password_hash($newPw, PASSWORD_DEFAULT), ':id' => $userId]);
                    }
                }

                if ($flashError === '') {
                    log_user_activity($pdo, $currentUser['id'], 'USER_UPDATE', 'User Management', "Updated user ID {$userId} ({$role}, {$status})");
                    $flashSuccess = 'User account updated.';
                }
            } catch (PDOException $e) {
                $flashError = 'Could not update user. Email may already be in use.';
            }
        }
    } elseif ($action === 'toggle_status') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $targetStatus = ((string) ($_POST['target_status'] ?? 'active')) === 'inactive' ? 'inactive' : 'active';
        if ($userId === $currentUser['id'] && $targetStatus === 'inactive') {
            $flashError = 'You cannot deactivate your own account.';
        } elseif ($userId > 0) {
            $pdo->prepare("UPDATE users SET status = :st WHERE id = :id")
                ->execute([':st' => $targetStatus, ':id' => $userId]);
            log_user_activity($pdo, $currentUser['id'], 'USER_STATUS', 'User Management', "Set user ID {$userId} status to {$targetStatus}");
            $flashSuccess = "User status updated to {$targetStatus}.";
        }
    }
}

$users = [];
if ($isAdmin) {
    $users = $pdo->query("SELECT id, full_name, username, email, role, status, last_login, created_at FROM users ORDER BY id ASC")->fetchAll();
} else {
    $stmtMe = $pdo->prepare("SELECT id, full_name, username, email, role, status, last_login, created_at FROM users WHERE id = :id LIMIT 1");
    $stmtMe->execute([':id' => $currentUser['id']]);
    $row = $stmtMe->fetch();
    if ($row) {
        $users = [$row];
    }
}

$pageTitle = 'User Management';
require __DIR__ . '/includes/header.php';
?>

<div class="cms-page-head">
    <h2 class="cms-page-title"><?= $isAdmin ? 'User management' : 'My account' ?></h2>
    <?php if ($isAdmin): ?>
        <button type="button" class="btn-tactile-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
            Add user
        </button>
    <?php endif; ?>
</div>

<?php if ($flashSuccess !== ''): ?>
    <div class="cms-pill cms-pill-success w-100 justify-content-start py-2 px-3 mb-3" style="border-radius: var(--radius-control); white-space: normal;" role="status">
        <?= h($flashSuccess) ?>
    </div>
<?php endif; ?>
<?php if ($flashError !== ''): ?>
    <div class="cms-pill cms-pill-danger w-100 justify-content-start py-2 px-3 mb-3" style="border-radius: var(--radius-control); white-space: normal;" role="alert">
        <?= h($flashError) ?>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="<?= $isAdmin ? 'col-12' : 'col-lg-8' ?>">
        <div class="cms-card">
            <div class="cms-card-header">
                <h3 class="cms-card-title"><?= $isAdmin ? 'Registered users' : 'Account details' ?></h3>
                <span class="cms-count-meta"><?= count($users) ?> total</span>
            </div>
            <div class="cms-table-wrap border-0 shadow-none">
                <table class="cms-table">
                    <thead>
                        <tr>
                            <th>Full name</th>
                            <th>Username</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Last sign in</th>
                            <?php if ($isAdmin): ?>
                                <th>Actions</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $u): ?>
                            <tr>
                                <td><?= h($u['full_name']) ?></td>
                                <td class="cms-mono"><?= h($u['username']) ?></td>
                                <td><?= h($u['email']) ?></td>
                                <td>
                                    <span class="cms-pill cms-pill-<?= $u['role'] === 'admin' ? 'info' : 'neutral' ?>">
                                        <?= h(ucfirst($u['role'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="cms-pill <?= $u['status'] === 'active' ? 'cms-pill-online' : 'cms-pill-neutral' ?>">
                                        <span class="cms-dot <?= $u['status'] === 'active' ? 'cms-dot-green' : 'cms-dot-neutral' ?>" aria-hidden="true"></span>
                                        <?= h(ucfirst($u['status'])) ?>
                                    </span>
                                </td>
                                <td class="cms-mono"><?= $u['last_login'] ? h($u['last_login']) : 'Never' ?></td>
                                <?php if ($isAdmin): ?>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <button
                                                type="button"
                                                class="btn-tactile btn-tactile-compact"
                                                data-bs-toggle="modal"
                                                data-bs-target="#editUserModal"
                                                data-id="<?= (int) $u['id'] ?>"
                                                data-name="<?= h($u['full_name']) ?>"
                                                data-email="<?= h($u['email']) ?>"
                                                data-role="<?= h($u['role']) ?>"
                                                data-status="<?= h($u['status']) ?>"
                                                onclick="populateEditUserModal(this)"
                                            >
                                                Edit
                                            </button>
                                            <?php if ((int) $u['id'] !== $currentUser['id']): ?>
                                                <form method="POST" action="users.php" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="toggle_status">
                                                    <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                                    <input type="hidden" name="target_status" value="<?= $u['status'] === 'active' ? 'inactive' : 'active' ?>">
                                                    <button type="submit" class="btn-tactile btn-tactile-compact">
                                                        <?= $u['status'] === 'active' ? 'Deactivate' : 'Activate' ?>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="<?= $isAdmin ? 'col-lg-5' : 'col-lg-4' ?>">
        <div class="cms-card">
            <div class="cms-card-header">
                <h3 class="cms-card-title">Change my password</h3>
            </div>
            <div class="cms-card-body">
                <form method="POST" action="users.php">
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="action" value="change_own_password">

                    <div class="mb-3">
                        <label for="current_password" class="form-label">Current password</label>
                        <input type="password" id="current_password" name="current_password" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label for="new_password_self" class="form-label">New password</label>
                        <input type="password" id="new_password_self" name="new_password" class="form-control" minlength="6" required>
                    </div>
                    <div class="mb-3">
                        <label for="confirm_password" class="form-label">Confirm new password</label>
                        <input type="password" id="confirm_password" name="confirm_password" class="form-control" minlength="6" required>
                    </div>
                    <button type="submit" class="btn-tactile-primary">Update password</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php if ($isAdmin): ?>
<div class="modal fade" id="addUserModal" tabindex="-1" aria-labelledby="addUserModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content cms-card">
            <form method="POST" action="users.php">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="create_user">
                <div class="modal-header border-bottom">
                    <h4 class="modal-title cms-card-title" id="addUserModalLabel">Add user account</h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="add_full_name" class="form-label">Full name</label>
                        <input type="text" id="add_full_name" name="full_name" class="form-control" placeholder="Your Name" required>
                    </div>
                    <div class="mb-3">
                        <label for="add_username" class="form-label">Username</label>
                        <input type="text" id="add_username" name="username" class="form-control" placeholder="operator1" required>
                    </div>
                    <div class="mb-3">
                        <label for="add_email" class="form-label">Email address</label>
                        <input type="email" id="add_email" name="email" class="form-control" placeholder="email@example.com" required>
                    </div>
                    <div class="mb-3">
                        <label for="add_role" class="form-label">Role</label>
                        <select id="add_role" name="role" class="form-select">
                            <option value="operator">Operator (Monitor and reset alarms)</option>
                            <option value="admin">Admin (Full system and user access)</option>
                            <option value="viewer">Viewer (Read only monitoring)</option>
                        </select>
                    </div>
                    <div>
                        <label for="add_password" class="form-label">Initial password</label>
                        <input type="password" id="add_password" name="password" class="form-control" minlength="6" required>
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn-tactile" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-tactile-primary">Create user</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="editUserModal" tabindex="-1" aria-labelledby="editUserModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content cms-card">
            <form method="POST" action="users.php">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="update_user">
                <input type="hidden" name="user_id" id="edit_user_id" value="">
                <div class="modal-header border-bottom">
                    <h4 class="modal-title cms-card-title" id="editUserModalLabel">Edit user account</h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="edit_full_name" class="form-label">Full name</label>
                        <input type="text" id="edit_full_name" name="full_name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label for="edit_email" class="form-label">Email address</label>
                        <input type="email" id="edit_email" name="email" class="form-control" required>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label for="edit_role" class="form-label">Role</label>
                            <select id="edit_role" name="role" class="form-select">
                                <option value="admin">Admin</option>
                                <option value="operator">Operator</option>
                                <option value="viewer">Viewer</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label for="edit_status" class="form-label">Status</label>
                            <select id="edit_status" name="status" class="form-select">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label for="edit_new_password" class="form-label">Reset password (optional)</label>
                        <input type="password" id="edit_new_password" name="new_password" class="form-control" placeholder="Leave blank to keep current password">
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn-tactile" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-tactile-primary">Save changes</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php
$extraScripts = <<<'HTML'
<script>
function populateEditUserModal(btn) {
    document.getElementById('edit_user_id').value = btn.dataset.id || '';
    document.getElementById('edit_full_name').value = btn.dataset.name || '';
    document.getElementById('edit_email').value = btn.dataset.email || '';
    document.getElementById('edit_role').value = btn.dataset.role || 'operator';
    document.getElementById('edit_status').value = btn.dataset.status || 'active';
    document.getElementById('edit_new_password').value = '';
}
</script>
HTML;
require __DIR__ . '/includes/footer.php';
?>
