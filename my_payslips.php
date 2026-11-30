<?php
/** Employee portal – payslip history */
$portal = true;
require_once __DIR__ . '/includes/functions.php';
require_employee();

$st = $pdo->prepare('SELECT * FROM salary WHERE emp_id = ? ORDER BY salary_month DESC');
$st->execute([current_emp_id()]);
$rows = $st->fetchAll();
$ytd = array_sum(array_map(fn($r) => str_starts_with($r['salary_month'], date('Y')) && $r['payment_status'] === 'Paid' ? $r['net_salary'] : 0, $rows));

$pageTitle = 'My Payslips';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head"><div><h3 class="page-title mb-0">My Payslips</h3><small class="text-muted">Paid this year: <strong><?= money($ytd) ?></strong></small></div></div>
<div class="card p-0"><div class="table-responsive"><table class="table align-middle table-hover">
    <thead><tr><th>Month</th><th>Gross</th><th>Deductions</th><th>Loss of Pay</th><th>Net Pay</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-4">No payslips yet.</td></tr><?php endif; ?>
    <?php foreach ($rows as $r): ?>
        <tr><td class="fw-medium"><?= date('F Y', strtotime($r['salary_month'] . '-01')) ?></td>
            <td><?= money($r['basic'] + $r['allowances']) ?></td><td><?= money($r['deductions']) ?></td>
            <td><?= $r['lop_amount'] > 0 ? '<span class="text-danger">' . money($r['lop_amount']) . '</span>' : '—' ?></td>
            <td class="fw-semibold"><?= money($r['net_salary']) ?></td><td><?= badge($r['payment_status']) ?></td>
            <td class="text-end"><a href="payslip.php?id=<?= $r['salary_id'] ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-file-earmark-pdf"></i> Payslip</a></td></tr>
    <?php endforeach; ?>
    </tbody></table></div></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
