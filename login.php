<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$usernameInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $usernameInput = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($usernameInput === '' || $password === '') {
        $error = 'Enter both your username and password.';
    } else {
        $pdo = get_db();
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = :u AND status = 'active' LIMIT 1");
        $stmt->execute([':u' => $usernameInput]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id']   = (int) $user['id'];
            $_SESSION['username']  = $user['username'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role']      = $user['role'];

            $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = :id")
                ->execute([':id' => (int) $user['id']]);

            log_user_activity($pdo, (int) $user['id'], 'LOGIN', 'Authentication', 'User signed in to CMS');

            header('Location: dashboard.php');
            exit;
        }

        $error = 'Invalid username or password, or account is inactive.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= h(csrf_token()) ?>">
    <title>Sign in | Fire Alarm CMS</title>
    <link rel="stylesheet" href="assets/vendor/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/custom.css">
</head>
<body class="cms-body">
<main class="min-vh-100 d-flex align-items-center justify-content-center p-3">
    <div class="w-100" style="max-width: 420px;">
        <div class="cms-card p-4">
            <div class="d-flex align-items-center gap-3 mb-4">
                <span class="cms-brand-mark" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 16 16" fill="none">
                        <path d="M8.3 2.1c.2 1.9-.9 3-1.9 4.1-1 1.1-1.6 2.1-1.6 3.5a3.2 3.2 0 1 0 6.4 0c0-1.6-.9-2.8-1.6-3.7-.2.9-.7 1.4-1.3 1.7.4-1.3.7-2.9 0-5.6Z" fill="currentColor"/>
                    </svg>
                </span>
                <div>
                    <h1 class="cms-page-title" style="font-size: 18px; line-height: 24px;">Fire Alarm CMS</h1>
                </div>
            </div>

            <?php if ($error !== ''): ?>
                <div class="cms-pill cms-pill-danger w-100 justify-content-start py-2 px-3 mb-3" style="border-radius: var(--radius-control); white-space: normal;" role="alert">
                    <?= h($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="login.php" novalidate>
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">

                <div class="mb-3">
                    <label for="username" class="form-label">Username</label>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        class="form-control"
                        value="<?= h($usernameInput) ?>"
                        autocomplete="username"
                        required
                        autofocus
                    >
                </div>

                <div class="mb-4">
                    <label for="password" class="form-label">Password</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        class="form-control"
                        autocomplete="current-password"
                        required
                    >
                </div>

                <button type="submit" class="btn-tactile-primary w-100">
                    Sign in
                </button>
            </form>
        </div>
    </div>
</main>
<script src="assets/vendor/bootstrap.bundle.min.js"></script>
</body>
</html>
