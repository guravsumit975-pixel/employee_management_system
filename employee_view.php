<?php
/** Employee profile: personal details + attendance, salary, leave, performance history */
require_once __DIR__ . '/includes/functions.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT e.*, d.dept_name FROM employee e LEFT JOIN department d ON d.dept_id = e.dept_id WHERE e.emp_id = ?');
$st->execute([$id]);
$emp = $st->fetch();
if (!$emp) { flash('warning', 'Employee not found.'); redirect('employees.php'); }

$q = fn($sql) => (function () use ($pdo, $sql, $id) { $s = $pdo->prepare($sql); $s->execute([$id]); return $s->fetchAll(); })();
$attSummary = $q("SELECT status, COUNT(*) c FROM attendance WHERE emp_id = ? GROUP BY status");
$balance    = leave_balance($pdo, $id);
$salaries   = $q("SELECT * FROM salary WHERE emp_id = ? ORDER BY salary_month DESC LIMIT 6");
$leaves     = $q("SELECT * FROM leave_request WHERE emp_id = ? ORDER BY from_date DESC LIMIT 6");
$reviews    = $q("SELECT * FROM performance WHERE emp_id = ? ORDER BY reviewed_on DESC");

$pageTitle = 'Employee Profile';
require __DIR__ . '/includes/header.php';
?>
<div class="card profile-hero mb-3">
    <div class="profile-cover"></div>
    <div class="d-flex align-items-end gap-3 px-4 pb-3 flex-wrap profile-body">
        <div class="profile-photo"><?= avatar($emp, 120) ?></div>
        <div class="flex-grow-1">
            <h3 class="mb-0"><?= e($emp['first_name'] . ' ' . $emp['last_name']) ?> <?= badge($emp['status']) ?></h3>
            <div class="text-muted"><?= e($emp['designation']) ?> · <?= e($emp['dept_name'] ?? 'Unassigned') ?> · <span class="fw-medium"><?= e($emp['emp_code']) ?></span></div>
        </div>
        <div class="d-print-none">
            <a href="id_card.php?id=<?= $id ?>" class="btn btn-outline-secondary"><i class="bi bi-person-vcard"></i> ID Card</a>
            <button onclick="window.print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i> Print</button>
            <a href="employee_form.php?id=<?= $id ?>" class="btn btn-primary"><i class="bi bi-pencil"></i> Edit</a>
        </div>
    </div>
</div>
<div class="row g-3">
    <div class="col-lg-4">
        <div class="card p-3 h-100">
            <h6 class="section-label">Details</h6>
            <table class="table table-sm mb-0">
                <?php foreach (['Department'=>$emp['dept_name'] ?? '—','Designation'=>$emp['designation'],'Gender'=>$emp['gender'],
                    'Date of Birth'=>$emp['dob'] ? date('d-m-Y', strtotime($emp['dob'])) : '—','Email'=>$emp['email'],'Phone'=>$emp['phone'],
                    'Address'=>$emp['address'],'Joined'=>date('d-m-Y', strtotime($emp['date_joined'])),'Basic Salary'=>money($emp['basic_salary'])] as $k => $v): ?>
                    <tr><th class="fw-normal text-muted"><?= $k ?></th><td><?= e($v) ?></td></tr>
                <?php endforeach; ?>
                <tr><th class="fw-normal text-muted">Status</th><td><?= badge($emp['status']) ?></td></tr>
            </table>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card p-3 mb-3">
            <h6 class="section-label">Attendance Summary</h6>
            <div class="d-flex gap-4 flex-wrap">
                <?php $m = array_column($attSummary, 'c', 'status'); foreach (['Present','Absent','Half Day','Leave'] as $s): ?>
                    <div class="text-center"><div class="fs-4 fw-bold"><?= (int)($m[$s] ?? 0) ?></div><?= badge($s) ?></div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="card p-3 mb-3">
            <h6 class="section-label">Recent Salary</h6>
            <table class="table table-sm mb-0"><thead><tr><th>Month</th><th>Basic</th><th>Allow.</th><th>Deduct.+LOP</th><th>Net</th><th>Status</th></tr></thead><tbody>
            <?php foreach ($salaries as $s): ?><tr><td><?= e($s['salary_month']) ?></td><td><?= money($s['basic']) ?></td><td><?= money($s['allowances']) ?></td>
                <td><?= money($s['deductions'] + $s['lop_amount']) ?></td><td class="fw-semibold"><?= money($s['net_salary']) ?></td><td><?= badge($s['payment_status']) ?> <a href="payslip.php?id=<?= $s['salary_id'] ?>" class="ms-1" title="Payslip"><i class="bi bi-file-earmark-pdf"></i></a></td></tr><?php endforeach; ?>
            <?php if (!$salaries): ?><tr><td colspan="6" class="text-muted">No salary records.</td></tr><?php endif; ?>
            </tbody></table>
        </div>
        <div class="row g-3">
            <div class="col-md-6"><div class="card p-3 h-100">
                <h6 class="section-label">Leave Balance <?= date('Y') ?></h6>
                <div class="d-flex gap-3 mb-3 small"><?php foreach ($balance as $t => $b): ?><div><strong><?= $b['left'] ?></strong>/<?= $b['quota'] ?> <span class="text-muted"><?= $t ?></span></div><?php endforeach; ?></div>
                <h6 class="section-label">Leave History</h6>
                <?php foreach ($leaves as $l): ?><div class="small d-flex justify-content-between border-bottom py-1">
                    <span><?= e($l['leave_type']) ?>: <?= date('d M', strtotime($l['from_date'])) ?>–<?= date('d M y', strtotime($l['to_date'])) ?></span><?= badge($l['status']) ?></div><?php endforeach; ?>
                <?php if (!$leaves): ?><span class="text-muted small">No leave records.</span><?php endif; ?>
            </div></div>
            <div class="col-md-6"><div class="card p-3 h-100">
                <h6 class="section-label">Performance Reviews</h6>
                <?php foreach ($reviews as $r): ?><div class="small border-bottom py-1"><strong><?= e($r['review_period']) ?></strong>
                    <span class="text-warning"><?= str_repeat('★', $r['rating']) . str_repeat('☆', 5 - $r['rating']) ?></span><br><?= e($r['comments']) ?></div><?php endforeach; ?>
                <?php if (!$reviews): ?><span class="text-muted small">No reviews yet.</span><?php endif; ?>
            </div></div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
