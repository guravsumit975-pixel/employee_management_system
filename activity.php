<?php
/** Activity Log – audit trail of who did what and when */
require_once __DIR__ . '/includes/functions.php';
require_admin();

$q    = trim($_GET['q'] ?? '');
$type = $_GET['type'] ?? '';
$date = $_GET['date'] ?? '';
$where = []; $params = [];
if ($q !== '')  { $where[] = '(user_name LIKE ? OR action LIKE ? OR details LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%"); }
if (in_array($type, ['Admin','Employee','System','Public'], true)) { $where[] = 'user_type = ?'; $params[] = $type; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { $where[] = 'DATE(created_at) = ?'; $params[] = $date; }
$st = $pdo->prepare('SELECT * FROM activity_log' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY log_id DESC LIMIT 300');
$st->execute($params);
$rows = $st->fetchAll();

$icons = ['Login'=>'box-arrow-in-right text-success','Logout'=>'box-arrow-right text-secondary','Deleted'=>'trash text-danger',
          'Added'=>'plus-circle text-primary','Updated'=>'pencil text-info','Attendance'=>'calendar-check text-success'];
$pageTitle = 'Activity Log';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head"><div><h3 class="page-title mb-0">Activity Log</h3><small class="text-muted">Audit trail of all actions in the system (latest 300)</small></div></div>
<form class="card p-3 mb-3" method="get">
    <div class="row g-2">
        <div class="col-md-5"><input name="q" class="form-control" placeholder="Search user, action or details" value="<?= e($q) ?>"></div>
        <div class="col-md-3"><select name="type" class="form-select"><option value="">All users</option>
            <?php foreach (['Admin','Employee','Public','System'] as $t): ?><option <?= $type === $t ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></div>
        <div class="col-md-2"><input type="date" name="date" class="form-control" value="<?= e($date) ?>"></div>
        <div class="col-md-2 d-flex gap-2"><button class="btn btn-outline-primary flex-fill"><i class="bi bi-funnel"></i></button><a href="activity.php" class="btn btn-outline-secondary"><i class="bi bi-x-lg"></i></a></div>
    </div>
</form>
<div class="card p-0"><div class="table-responsive"><table class="table table-hover align-middle">
    <thead><tr><th>When</th><th>User</th><th>Action</th><th>Details</th><th>IP</th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="5" class="text-center text-muted py-4">No activity found.</td></tr><?php endif; ?>
    <?php foreach ($rows as $r): $ic = 'dot'; foreach ($icons as $k => $v) if (stripos($r['action'], $k) !== false) { $ic = $v; break; } ?>
        <tr><td class="small text-nowrap"><?= date('d M Y', strtotime($r['created_at'])) ?><br><span class="text-muted"><?= date('h:i:s A', strtotime($r['created_at'])) ?></span></td>
            <td><span class="fw-medium"><?= e($r['user_name']) ?></span><br><small class="text-muted"><?= e($r['user_type']) ?></small></td>
            <td class="text-nowrap"><i class="bi bi-<?= $ic ?> me-1"></i><?= e($r['action']) ?></td>
            <td class="small"><?= e($r['details']) ?></td>
            <td class="small text-muted"><?= e($r['ip_address']) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
