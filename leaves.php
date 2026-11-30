<?php
/** Leave Management Module: record applications, approve / reject */
require_once __DIR__ . '/includes/functions.php';
require_login();

$types = ['Casual','Sick','Earned','Unpaid'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'apply') {
        $err = apply_leave($pdo, (int)($_POST['emp_id'] ?? 0), $_POST['leave_type'] ?? '', $_POST['from_date'] ?? '',
                           $_POST['to_date'] ?? '', trim($_POST['reason'] ?? ''), 'Admin');
        if ($err) flash('danger', $err);
        else { log_activity('Leave added', 'Leave recorded for employee #' . (int)$_POST['emp_id']); flash('success', 'Leave application recorded.'); }
    } elseif (in_array($action, ['Approved','Rejected'], true)) {
        $lv = $pdo->prepare("SELECT l.*, CONCAT(e.first_name,' ',e.last_name) name FROM leave_request l JOIN employee e USING (emp_id) WHERE leave_id=?");
        $lv->execute([(int)$_POST['leave_id']]);
        if ($l = $lv->fetch()) {
            $pdo->prepare('UPDATE leave_request SET status=? WHERE leave_id=?')->execute([$action, $l['leave_id']]);
            $period = date('d M', strtotime($l['from_date'])) . ' – ' . date('d M Y', strtotime($l['to_date']));
            notify((int)$l['emp_id'], "Your {$l['leave_type']} leave ($period) was " . strtolower($action), 'my_leaves.php',
                   "Leave request " . strtolower($action));
            log_activity('Leave ' . strtolower($action), "{$l['name']}: {$l['leave_type']} $period");
            flash('success', 'Leave ' . strtolower($action) . ' and employee notified.');
        }
    } elseif ($action === 'delete') {
        $pdo->prepare('DELETE FROM leave_request WHERE leave_id=?')->execute([(int)$_POST['leave_id']]);
        log_activity('Leave deleted', 'Leave #' . (int)$_POST['leave_id']);
        flash('success', 'Leave record deleted.');
    }
    redirect('leaves.php' . (isset($_GET['filter']) ? '?filter=' . urlencode($_GET['filter']) : ''));
}

$filter = $_GET['filter'] ?? '';
$sql = "SELECT l.*, e.emp_code, CONCAT(e.first_name,' ',e.last_name) name, DATEDIFF(l.to_date, l.from_date) + 1 days
        FROM leave_request l JOIN employee e ON e.emp_id = l.emp_id";
$params = [];
if (in_array($filter, ['Pending','Approved','Rejected'], true)) { $sql .= ' WHERE l.status = ?'; $params[] = $filter; }
$st = $pdo->prepare($sql . ' ORDER BY l.applied_on DESC'); $st->execute($params);
$rows = $st->fetchAll();
$employees = all_employees($pdo);
// Leave balance for the employee picked in the form (AJAX-free: data for all employees)
$balances = [];
foreach ($employees as $em) $balances[$em['emp_id']] = leave_balance($pdo, (int)$em['emp_id']);

$pageTitle = 'Leave';
require __DIR__ . '/includes/header.php';
?>
<h3 class="page-title mb-3">Leave Management</h3>
<div class="row g-3">
    <div class="col-lg-4">
        <form method="post" class="card p-3">
            <?= csrf_field() ?><input type="hidden" name="action" value="apply">
            <h6>New Leave Application</h6>
            <div class="mb-2"><label class="form-label">Employee *</label><select name="emp_id" id="leaveEmp" class="form-select" required><option value="">— Select —</option>
                <?php foreach ($employees as $em): ?><option value="<?= $em['emp_id'] ?>"><?= e($em['emp_code'] . ' - ' . $em['name']) ?></option><?php endforeach; ?></select></div>
            <div class="mb-2"><label class="form-label">Leave Type *</label><select name="leave_type" class="form-select">
                <?php foreach ($types as $t): ?><option><?= $t ?></option><?php endforeach; ?></select></div>
            <div class="row g-2 mb-2"><div class="col"><label class="form-label">From *</label><input type="date" name="from_date" class="form-control" required></div>
                <div class="col"><label class="form-label">To *</label><input type="date" name="to_date" class="form-control" required></div></div>
            <div class="mb-3"><label class="form-label">Reason</label><textarea name="reason" class="form-control" rows="2"></textarea></div>
            <div id="balBox" class="small mb-3 d-none"></div>
            <button class="btn btn-primary"><i class="bi bi-send"></i> Submit</button>
        </form>
        <div class="card p-3 mt-3 small"><h6 class="section-label mb-2">Yearly quota</h6>
            <?php foreach (LEAVE_QUOTA as $t => $q): ?><div class="d-flex justify-content-between"><span><?= $t ?></span><span><?= $q ?> days</span></div><?php endforeach; ?>
            <div class="d-flex justify-content-between"><span>Unpaid</span><span>No limit (loss of pay)</span></div>
            <div class="text-muted mt-1">Change in config/app.php</div></div>
    </div>
    <div class="col-lg-8">
        <div class="card p-0">
            <div class="p-2 border-bottom">
                <?php foreach (['' => 'All', 'Pending' => 'Pending', 'Approved' => 'Approved', 'Rejected' => 'Rejected'] as $k => $v): ?>
                    <a href="?filter=<?= $k ?>" class="btn btn-sm <?= $filter === $k ? 'btn-primary' : 'btn-outline-primary' ?>"><?= $v ?></a>
                <?php endforeach; ?>
            </div>
            <div class="table-responsive"><table class="table align-middle mb-0">
                <thead><tr><th>Employee</th><th>Type</th><th>Period</th><th>Days</th><th>Reason</th><th>Status</th><th></th></tr></thead>
                <tbody>
                <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-4">No leave records.</td></tr><?php endif; ?>
                <?php foreach ($rows as $r): ?>
                    <tr><td><?= e($r['emp_code']) ?> · <?= e($r['name']) ?><?php if ($r['applied_by'] === 'Employee'): ?><br><small class="text-muted"><i class="bi bi-person-badge"></i> via portal</small><?php endif; ?></td><td><?= e($r['leave_type']) ?></td>
                        <td class="small text-nowrap"><?= date('d-m-Y', strtotime($r['from_date'])) ?><br><?= date('d-m-Y', strtotime($r['to_date'])) ?></td>
                        <td><?= $r['days'] ?></td><td class="small"><?= e($r['reason']) ?></td><td><?= badge($r['status']) ?></td>
                        <td class="text-end text-nowrap">
                        <?php if ($r['status'] === 'Pending'): foreach (['Approved' => 'check-lg text-success', 'Rejected' => 'x-lg text-danger'] as $act => $ic): ?>
                            <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="leave_id" value="<?= $r['leave_id'] ?>"><input type="hidden" name="action" value="<?= $act ?>">
                                <button class="btn btn-sm btn-light" title="<?= $act === 'Approved' ? 'Approve' : 'Reject' ?>"><i class="bi bi-<?= $ic ?>"></i></button></form>
                        <?php endforeach; endif; ?>
                            <form method="post" class="d-inline" data-confirm="Delete this leave record?"><?= csrf_field() ?><input type="hidden" name="leave_id" value="<?= $r['leave_id'] ?>"><input type="hidden" name="action" value="delete">
                                <button class="btn btn-sm btn-light"><i class="bi bi-trash"></i></button></form>
                        </td></tr>
                <?php endforeach; ?>
                </tbody></table></div>
        </div>
    </div>
</div>
<script>
const BAL = <?= json_encode($balances) ?>;
document.getElementById('leaveEmp').addEventListener('change', e => {
    const b = BAL[e.target.value], box = document.getElementById('balBox');
    if (!b) { box.classList.add('d-none'); return; }
    box.innerHTML = '<strong>Balance:</strong> ' + Object.entries(b).map(([t, v]) => `${t} <span class="badge bg-${v.left ? 'success' : 'danger'}">${v.left}/${v.quota}</span>`).join(' ');
    box.classList.remove('d-none');
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
