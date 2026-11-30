<?php
/** Employee portal – leave balance, apply for leave, cancel pending requests */
$portal = true;
require_once __DIR__ . '/includes/functions.php';
require_employee();
$eid = current_emp_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (($_POST['action'] ?? '') === 'cancel') {
        $del = $pdo->prepare("DELETE FROM leave_request WHERE leave_id = ? AND emp_id = ? AND status = 'Pending'");
        $del->execute([(int)$_POST['leave_id'], $eid]);
        if ($del->rowCount()) { log_activity('Leave cancelled', 'Cancelled own leave #' . (int)$_POST['leave_id']); flash('success', 'Leave request cancelled.'); }
    } else {
        $type = $_POST['leave_type'] ?? ''; $from = $_POST['from_date'] ?? ''; $to = $_POST['to_date'] ?? '';
        $err = apply_leave($pdo, $eid, $type, $from, $to, trim($_POST['reason'] ?? ''), 'Employee');
        if ($err) flash('danger', $err);
        else {
            $period = date('d M', strtotime($from)) . ' – ' . date('d M', strtotime($to));
            notify(null, $_SESSION['user_name'] . " applied for $type leave ($period)", 'leaves.php?filter=Pending', 'New leave request');
            log_activity('Leave applied', "$type leave $period");
            flash('success', 'Leave request submitted. You will be notified when HR responds.');
        }
    }
    redirect('my_leaves.php');
}

$balance = leave_balance($pdo, $eid);
$st = $pdo->prepare('SELECT *, DATEDIFF(to_date, from_date) + 1 days FROM leave_request WHERE emp_id = ? ORDER BY applied_on DESC');
$st->execute([$eid]);
$rows = $st->fetchAll();

$pageTitle = 'My Leave';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head"><div><h3 class="page-title mb-0">My Leave</h3><small class="text-muted">Balance, applications and history for <?= date('Y') ?></small></div></div>
<div class="row g-3 mb-3">
    <?php $g = ['Casual' => 'grad-1', 'Sick' => 'grad-4', 'Earned' => 'grad-2']; foreach ($balance as $t => $b): ?>
        <div class="col-md-4"><div class="card stat-card <?= $g[$t] ?? 'grad-3' ?> p-3">
            <div class="label"><?= $t ?> leave</div><div class="value"><?= $b['left'] ?> <small class="fs-6 opacity-75">/ <?= $b['quota'] ?> left</small></div>
            <div class="small opacity-75">Used <?= $b['used'] ?> · Pending <?= $b['pending'] ?></div><i class="bi bi-envelope-paper icon"></i></div></div>
    <?php endforeach; ?>
</div>
<div class="row g-3">
    <div class="col-lg-4">
        <form method="post" class="card p-3">
            <?= csrf_field() ?><h6 class="section-label">Apply for Leave</h6>
            <div class="mb-2"><label class="form-label">Leave Type</label><select name="leave_type" class="form-select">
                <?php foreach (array_merge(array_keys(LEAVE_QUOTA), ['Unpaid']) as $t): ?><option><?= $t ?></option><?php endforeach; ?></select></div>
            <div class="row g-2 mb-2"><div class="col"><label class="form-label">From</label><input type="date" name="from_date" class="form-control" min="<?= date('Y-m-d') ?>" required></div>
                <div class="col"><label class="form-label">To</label><input type="date" name="to_date" class="form-control" min="<?= date('Y-m-d') ?>" required></div></div>
            <div class="mb-3"><label class="form-label">Reason</label><textarea name="reason" class="form-control" rows="3" required></textarea></div>
            <button class="btn btn-primary"><i class="bi bi-send"></i> Submit Request</button>
            <div class="small text-muted mt-2">Unpaid leave has no limit but is deducted from salary.</div>
        </form>
    </div>
    <div class="col-lg-8">
        <div class="card p-0"><div class="table-responsive"><table class="table align-middle">
            <thead><tr><th>Type</th><th>Period</th><th>Days</th><th>Reason</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-muted py-4">No leave requests yet.</td></tr><?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr><td><?= e($r['leave_type']) ?></td>
                    <td class="small text-nowrap"><?= date('d M Y', strtotime($r['from_date'])) ?><br><?= date('d M Y', strtotime($r['to_date'])) ?></td>
                    <td><?= $r['days'] ?></td><td class="small"><?= e($r['reason']) ?></td><td><?= badge($r['status']) ?></td>
                    <td><?php if ($r['status'] === 'Pending'): ?><form method="post" data-confirm="Cancel this leave request?"><?= csrf_field() ?>
                        <input type="hidden" name="action" value="cancel"><input type="hidden" name="leave_id" value="<?= $r['leave_id'] ?>">
                        <button class="btn btn-sm btn-outline-danger">Cancel</button></form><?php endif; ?></td></tr>
            <?php endforeach; ?>
            </tbody></table></div></div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
