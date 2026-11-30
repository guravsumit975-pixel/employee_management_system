<?php
/** Attendance Management Module: mark daily attendance for all active employees */
require_once __DIR__ . '/includes/functions.php';
require_login();

$date = $_GET['date'] ?? $_POST['att_date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');
$statuses = ['Present','Absent','Half Day','Leave'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $stmt = $pdo->prepare('INSERT INTO attendance (emp_id, att_date, status, check_in, check_out, remarks)
        VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status), check_in=VALUES(check_in),
        check_out=VALUES(check_out), remarks=VALUES(remarks)');
    $pdo->beginTransaction();
    foreach ($_POST['status'] ?? [] as $empId => $status) {
        if (!in_array($status, $statuses, true)) continue;
        $in  = $_POST['check_in'][$empId]  ?? '';
        $out = $_POST['check_out'][$empId] ?? '';
        $stmt->execute([(int)$empId, $date, $status, $in ?: null, $out ?: null, trim($_POST['remarks'][$empId] ?? '')]);
    }
    $pdo->commit();
    log_activity('Attendance saved', 'Manual attendance for ' . $date);
    flash('success', 'Attendance saved for ' . date('d M Y', strtotime($date)) . '.');
    redirect('attendance.php?date=' . $date);
}

$st = $pdo->prepare("SELECT e.emp_id, e.emp_code, e.first_name, e.last_name, e.photo, CONCAT(e.first_name,' ',e.last_name) name, d.dept_name,
        a.status, a.check_in, a.check_out, a.remarks, a.method,
        EXISTS(SELECT 1 FROM leave_request l WHERE l.emp_id=e.emp_id AND l.status='Approved' AND ? BETWEEN l.from_date AND l.to_date) on_leave
    FROM employee e LEFT JOIN department d ON d.dept_id = e.dept_id
    LEFT JOIN attendance a ON a.emp_id = e.emp_id AND a.att_date = ?
    WHERE e.status = 'Active' ORDER BY e.emp_code");
$st->execute([$date, $date]);
$rows = $st->fetchAll();

$pageTitle = 'Attendance';
require __DIR__ . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div><h3 class="page-title mb-0">Attendance</h3><small class="text-muted">Mark manually, or use <a href="qr_attendance.php">QR scan</a> / <a href="face_attendance.php">face recognition</a></small></div>
    <form class="d-flex gap-2" method="get">
        <input type="date" name="date" class="form-control" value="<?= e($date) ?>" max="<?= date('Y-m-d') ?>">
        <button class="btn btn-outline-primary">Go</button>
    </form>
</div>
<form method="post" class="card p-0">
    <?= csrf_field() ?><input type="hidden" name="att_date" value="<?= e($date) ?>">
    <div class="p-3 d-flex justify-content-between align-items-center border-bottom flex-wrap gap-2">
        <strong><?= date('l, d F Y', strtotime($date)) ?></strong>
        <div class="btn-group btn-group-sm">
            <?php foreach ($statuses as $s): ?><button type="button" class="btn btn-outline-secondary" onclick="markAll('<?= $s ?>')">All <?= $s ?></button><?php endforeach; ?>
        </div>
    </div>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Code</th><th>Name</th><th>Department</th><th>Status</th><th>Via</th><th>Check In</th><th>Check Out</th><th>Remarks</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): $cur = $r['status'] ?? ($r['on_leave'] ? 'Leave' : 'Present'); ?>
            <tr>
                <td><?= e($r['emp_code']) ?></td>
                <td><span class="d-inline-flex align-items-center gap-2"><?= avatar($r, 32) ?> <?= e($r['name']) ?></span><?php if ($r['on_leave']): ?> <span class="badge bg-info">On approved leave</span><?php endif; ?></td>
                <td><?= e($r['dept_name']) ?></td>
                <td><select name="status[<?= $r['emp_id'] ?>]" class="form-select form-select-sm att-status">
                    <?php foreach ($statuses as $s): ?><option <?= $cur === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></td>
                <td><?= $r['method'] ? badge($r['method']) : '<span class="text-muted small">—</span>' ?></td>
                <td><input type="time" name="check_in[<?= $r['emp_id'] ?>]" class="form-control form-control-sm" value="<?= e(substr($r['check_in'] ?? '', 0, 5)) ?>"></td>
                <td><input type="time" name="check_out[<?= $r['emp_id'] ?>]" class="form-control form-control-sm" value="<?= e(substr($r['check_out'] ?? '', 0, 5)) ?>"></td>
                <td><input name="remarks[<?= $r['emp_id'] ?>]" class="form-control form-control-sm" value="<?= e($r['remarks']) ?>"></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <div class="p-3"><button class="btn btn-primary"><i class="bi bi-save"></i> Save Attendance</button></div>
</form>
<script>function markAll(s){document.querySelectorAll('.att-status').forEach(x=>x.value=s);}</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
