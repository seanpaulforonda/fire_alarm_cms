<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/auth.php';

$user = require_login();
verify_csrf();
$pdo  = get_db();

$notifId = (int) ($_POST['id'] ?? 0);
$markAll = (int) ($_POST['mark_all'] ?? 0);

if ($markAll === 1) {
    $pdo->prepare("
        UPDATE notifications
        SET is_read = 1, read_by = :uid, read_at = NOW()
        WHERE is_read = 0
    ")->execute([':uid' => $user['id']]);
    log_user_activity($pdo, $user['id'], 'NOTIF_READ_ALL', 'Notifications', 'Marked all notifications as read');
} elseif ($notifId > 0) {
    $pdo->prepare("
        UPDATE notifications
        SET is_read = 1, read_by = :uid, read_at = NOW()
        WHERE id = :id
    ")->execute([':uid' => $user['id'], ':id' => $notifId]);
}

echo json_encode(['ok' => true]);
