<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
$currentUser = require_login();
$pdo = get_db();

$canManage = in_array($currentUser['role'], ['admin', 'operator'], true);
$flashSuccess = '';
$flashError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!$canManage) {
        http_response_code(403);
        $flashError = 'Viewer accounts cannot add, edit, or delete monitoring locations.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'save_location') {
            $locId       = (int) ($_POST['location_id'] ?? 0);
            $locName     = trim((string) ($_POST['location_name'] ?? ''));
            $building    = trim((string) ($_POST['building'] ?? 'Main Building'));
            $floorLevel  = trim((string) ($_POST['floor_level'] ?? 'Ground Floor'));
            $roomNumber  = trim((string) ($_POST['room_number'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            $status      = ((string) ($_POST['status'] ?? 'active')) === 'inactive' ? 'inactive' : 'active';

            if ($locName === '' || $building === '' || $floorLevel === '') {
                $flashError = 'Location name, building, and floor level are required.';
            } else {
                if ($locId > 0) {
                    $pdo->prepare("
                        UPDATE monitoring_locations
                        SET location_name = :name, building = :bld, floor_level = :flr,
                            room_number = :rm, description = :desc, status = :st
                        WHERE id = :id
                    ")->execute([
                        ':name' => $locName,
                        ':bld'  => $building,
                        ':flr'  => $floorLevel,
                        ':rm'   => $roomNumber !== '' ? $roomNumber : null,
                        ':desc' => $description !== '' ? $description : null,
                        ':st'   => $status,
                        ':id'   => $locId,
                    ]);
                    log_user_activity($pdo, $currentUser['id'], 'LOCATION_UPDATE', 'Monitoring Locations', "Updated location {$locName}");
                    $flashSuccess = "Location {$locName} updated.";
                } else {
                    $pdo->prepare("
                        INSERT INTO monitoring_locations (location_name, building, floor_level, room_number, description, status)
                        VALUES (:name, :bld, :flr, :rm, :desc, :st)
                    ")->execute([
                        ':name' => $locName,
                        ':bld'  => $building,
                        ':flr'  => $floorLevel,
                        ':rm'   => $roomNumber !== '' ? $roomNumber : null,
                        ':desc' => $description !== '' ? $description : null,
                        ':st'   => $status,
                    ]);
                    log_user_activity($pdo, $currentUser['id'], 'LOCATION_CREATE', 'Monitoring Locations', "Added location {$locName}");
                    $flashSuccess = "Location {$locName} added.";
                }
            }
        } elseif ($action === 'delete_location') {
            $locId = (int) ($_POST['location_id'] ?? 0);
            if ($locId > 0) {
                $stmtChk = $pdo->prepare("SELECT COUNT(*) FROM devices WHERE location_id = :id");
                $stmtChk->execute([':id' => $locId]);
                $assignedDevices = (int) $stmtChk->fetchColumn();

                $stmtInc = $pdo->prepare("SELECT COUNT(*) FROM fire_incidents WHERE location_id = :id");
                $stmtInc->execute([':id' => $locId]);
                $linkedIncidents = (int) $stmtInc->fetchColumn();

                if ($assignedDevices > 0) {
                    $flashError = 'Cannot delete a location that currently has assigned devices. Reassign devices first.';
                } elseif ($linkedIncidents > 0) {
                    $flashError = 'Cannot delete a location with historical fire incidents. Set its status to inactive instead.';
                } else {
                    $pdo->prepare("DELETE FROM monitoring_locations WHERE id = :id")->execute([':id' => $locId]);
                    log_user_activity($pdo, $currentUser['id'], 'LOCATION_DELETE', 'Monitoring Locations', "Deleted location ID {$locId}");
                    $flashSuccess = 'Monitoring location deleted.';
                }
            }
        }
    }
}

$locations = $pdo->query("
    SELECT l.*,
           (SELECT COUNT(*) FROM devices d WHERE d.location_id = l.id) AS device_count,
           (SELECT COUNT(*) FROM fire_incidents i WHERE i.location_id = l.id) AS incident_count
    FROM monitoring_locations l
    ORDER BY l.id ASC
")->fetchAll();

$pageTitle = 'Monitoring Locations';
require __DIR__ . '/includes/header.php';
?>

<div class="cms-page-head">
    <h2 class="cms-page-title">Monitoring locations</h2>
    <?php if ($canManage): ?>
        <button type="button" class="btn-tactile-primary" data-bs-toggle="modal" data-bs-target="#locationModal" onclick="openAddLocationModal()">
            Add location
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

<div class="cms-card">
    <div class="cms-card-header">
        <h3 class="cms-card-title">Configured locations</h3>
        <span class="cms-count-meta"><?= count($locations) ?> zones</span>
    </div>

    <?php if (empty($locations)): ?>
        <div class="cms-card-body">
            <div class="cms-empty-state">
                <div class="cms-empty-state-title">No monitoring locations configured</div>
                <p class="mb-0" style="font-size: 12.5px;">Add a monitoring room or building zone before registering devices.</p>
            </div>
        </div>
    <?php else: ?>
        <div class="cms-table-wrap border-0 shadow-none">
            <table class="cms-table">
                <thead>
                    <tr>
                        <th>Location name</th>
                        <th>Building &amp; floor</th>
                        <th>Room</th>
                        <th>Devices</th>
                        <th>Incidents</th>
                        <th>Status</th>
                        <?php if ($canManage): ?>
                            <th>Actions</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($locations as $loc): ?>
                        <tr>
                            <td>
                                <div><?= h($loc['location_name']) ?></div>
                                <?php if ($loc['description']): ?>
                                    <div style="font-size: 12px; color: var(--root-ink-10);"><?= h($loc['description']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= h($loc['building']) ?> / <?= h($loc['floor_level']) ?></td>
                            <td class="cms-mono"><?= $loc['room_number'] ? h($loc['room_number']) : '--' ?></td>
                            <td class="cms-mono"><?= (int) $loc['device_count'] ?></td>
                            <td class="cms-mono"><?= (int) $loc['incident_count'] ?></td>
                            <td>
                                <span class="cms-pill <?= $loc['status'] === 'active' ? 'cms-pill-online' : 'cms-pill-neutral' ?>">
                                    <?= h(ucfirst($loc['status'])) ?>
                                </span>
                            </td>
                            <?php if ($canManage): ?>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <button
                                            type="button"
                                            class="btn-tactile btn-tactile-compact"
                                            data-bs-toggle="modal"
                                            data-bs-target="#locationModal"
                                            data-id="<?= (int) $loc['id'] ?>"
                                            data-name="<?= h($loc['location_name']) ?>"
                                            data-building="<?= h($loc['building']) ?>"
                                            data-floor="<?= h($loc['floor_level']) ?>"
                                            data-room="<?= h($loc['room_number'] ?? '') ?>"
                                            data-desc="<?= h($loc['description'] ?? '') ?>"
                                            data-status="<?= h($loc['status']) ?>"
                                            onclick="openEditLocationModal(this)"
                                        >
                                            Edit
                                        </button>
                                        <?php if ((int) $loc['device_count'] === 0 && (int) $loc['incident_count'] === 0): ?>
                                            <form method="POST" action="locations.php" class="d-inline" onsubmit="return confirm('Delete this monitoring location?');">
                                                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="delete_location">
                                                <input type="hidden" name="location_id" value="<?= (int) $loc['id'] ?>">
                                                <button type="submit" class="btn-tactile btn-tactile-danger btn-tactile-compact">Delete</button>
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
    <?php endif; ?>
</div>

<?php if ($canManage): ?>
<div class="modal fade" id="locationModal" tabindex="-1" aria-labelledby="locationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content cms-card">
            <form method="POST" action="locations.php">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="save_location">
                <input type="hidden" name="location_id" id="loc_id" value="0">
                <div class="modal-header border-bottom">
                    <h4 class="modal-title cms-card-title" id="locationModalLabel">Add monitoring location</h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="loc_name" class="form-label">Location name</label>
                        <input type="text" id="loc_name" name="location_name" class="form-control" placeholder="Chemistry Lab" required>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-sm-6">
                            <label for="loc_building" class="form-label">Building</label>
                            <input type="text" id="loc_building" name="building" class="form-control" value="Engineering Building" required>
                        </div>
                        <div class="col-sm-6">
                            <label for="loc_floor" class="form-label">Floor level</label>
                            <input type="text" id="loc_floor" name="floor_level" class="form-control" value="Ground Floor" required>
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-sm-6">
                            <label for="loc_room" class="form-label">Room number</label>
                            <input type="text" id="loc_room" name="room_number" class="form-control" placeholder="Room 204">
                        </div>
                        <div class="col-sm-6">
                            <label for="loc_status" class="form-label">Status</label>
                            <select id="loc_status" name="status" class="form-select">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label for="loc_desc" class="form-label">Description</label>
                        <textarea id="loc_desc" name="description" class="form-control" rows="2" placeholder="Optional zone notes"></textarea>
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn-tactile" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-tactile-primary">Save location</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php
$extraScripts = <<<'HTML'
<script>
function openAddLocationModal() {
    document.getElementById('locationModalLabel').textContent = 'Add monitoring location';
    document.getElementById('loc_id').value = '0';
    document.getElementById('loc_name').value = '';
    document.getElementById('loc_building').value = 'Engineering Building';
    document.getElementById('loc_floor').value = 'Ground Floor';
    document.getElementById('loc_room').value = '';
    document.getElementById('loc_desc').value = '';
    document.getElementById('loc_status').value = 'active';
}

function openEditLocationModal(btn) {
    document.getElementById('locationModalLabel').textContent = 'Edit monitoring location';
    document.getElementById('loc_id').value = btn.dataset.id || '0';
    document.getElementById('loc_name').value = btn.dataset.name || '';
    document.getElementById('loc_building').value = btn.dataset.building || '';
    document.getElementById('loc_floor').value = btn.dataset.floor || '';
    document.getElementById('loc_room').value = btn.dataset.room || '';
    document.getElementById('loc_desc').value = btn.dataset.desc || '';
    document.getElementById('loc_status').value = btn.dataset.status || 'active';
}
</script>
HTML;
require __DIR__ . '/includes/footer.php';
?>
