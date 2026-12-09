<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
$currentUser = require_login();
$pdo = get_db();

$filterUser   = (int) ($_GET['user_id'] ?? 0);
$filterAction = trim((string) ($_GET['action_type'] ?? ''));
$filterDate   = trim((string) ($_GET['date'] ?? ''));

$where = [];
$params = [];

if ($filterUser > 0) {
    $where[] = 'l.user_id = :uid';
    $params[':uid'] = $filterUser;
}
if ($filterAction !== '') {
    $where[] = 'l.action_type = :act';
    $params[':act'] = $filterAction;
}
if ($filterDate !== '') {
    $where[] = 'DATE(l.created_at) = :dt';
    $params[':dt'] = $filterDate;
}

$whereSql = count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("
    SELECT l.*, u.full_name, u.username, u.role
    FROM user_activity_logs l
    LEFT JOIN users u ON u.id = l.user_id
    {$whereSql}
    ORDER BY l.id DESC
    LIMIT 200
");
$stmt->execute($params);
$logs = $stmt->fetchAll();

$usersList = $pdo->query("SELECT id, full_name, username FROM users ORDER BY full_name ASC")->fetchAll();
$actionTypes = $pdo->query("SELECT DISTINCT action_type FROM user_activity_logs ORDER BY action_type ASC")->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'User Activity Logs';
require __DIR__ . '/includes/header.php';
?>

<div class="cms-card mb-3">
    <div class="cms-card-body">
        <form method="GET" action="activity_logs.php" class="row g-3 align-items-end">
            <div class="col-sm-4 col-md-3">
                <label for="a_user" class="form-label">User</label>
                <select id="a_user" name="user_id" class="form-select">
                    <option value="0">All users</option>
                    <?php foreach ($usersList as $u): ?>
                        <option value="<?= (int) $u['id'] ?>" <?= $filterUser === (int) $u['id'] ? 'selected' : '' ?>>
                            <?= h($u['full_name'] . ' (@' . $u['username'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-4 col-md-3">
                <label for="a_type" class="form-label">Action type</label>
                <select id="a_type" name="action_type" class="form-select">
                    <option value="">All action types</option>
                    <?php foreach ($actionTypes as $at): ?>
                        <option value="<?= h($at) ?>" <?= $filterAction === $at ? 'selected' : '' ?>><?= h($at) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-4 col-md-3">
                <label for="a_date" class="form-label">Date</label>
                <input type="date" id="a_date" name="date" class="form-control" value="<?= h($filterDate) ?>">
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn-tactile-primary">Filter</button>
                <a href="activity_logs.php" class="btn-tactile">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="cms-card">
    <div class="cms-card-header">
        <h3 class="cms-card-title">Activity history</h3>
        <span class="cms-count-meta"><?= count($logs) ?> records</span>
    </div>

    <?php if (empty($logs)): ?>
        <div class="cms-card-body">
            <div class="cms-empty-state">
                <div class="cms-empty-state-title">No activity logs match your filter</div>
                <p class="mb-0" style="font-size: 12.5px;">Clear the filters or perform an action in the CMS to record audit events.</p>
            </div>
        </div>
    <?php else: ?>
        <div class="cms-table-wrap border-0 shadow-none">
            <table class="cms-table">
                <thead>
                    <tr>
                        <th>Timestamp</th>
                        <th>User</th>
                        <th>Role</th>
                        <th>Module</th>
                        <th>Action type</th>
                        <th>Description</th>
                        <th>IP address</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $row): ?>
                        <tr>
                            <td class="cms-mono"><?= h($row['created_at']) ?></td>
                            <td>
                                <?php if ($row['username']): ?>
                                    <div><?= h($row['full_name']) ?></div>
                                    <div class="cms-mono" style="font-size: 11.5px; color: var(--root-ink-10);">@<?= h($row['username']) ?></div>
                                <?php else: ?>
                                    System / Hardware
                                <?php endif; ?>
                            </td>
                            <td><?= $row['role'] ? h(ucfirst($row['role'])) : '--' ?></td>
                            <td><?= h($row['module_name']) ?></td>
                            <td><span class="cms-pill cms-pill-neutral cms-mono"><?= h($row['action_type']) ?></span></td>
                            <td><?= h($row['description']) ?></td>
                            <td class="cms-mono"><?= h($row['ip_address'] ?? '--') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
