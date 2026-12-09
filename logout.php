<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';

if (!empty($_SESSION['user_id'])) {
    $pdo = get_db();
    log_user_activity($pdo, (int) $_SESSION['user_id'], 'LOGOUT', 'Authentication', 'User signed out of CMS');
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}
session_destroy();

header('Location: login.php');
exit;
