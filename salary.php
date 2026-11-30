<?php
/**
 * Salary Management Module
 * Net = Basic + Allowances − Deductions − Loss of Pay
 * Loss of Pay (LOP) = Basic ÷ Working days × LOP days   (LOP days come from attendance + unpaid leave)
 */
require_once __DIR__ . '/includes/functions.php';
require_admin();

$month = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');

/** Calculate LOP figures for one employee & month */
function calc_lop(PDO $pdo, int $empId, string $month, float $basic): array {
    $wd  = working_days($pdo, $month);
    $lop = min($wd, lop_days($pdo, $empId, $month));
    return [$wd, $lop, $wd ? round($basic / $wd * $lop, 2) : 0];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $empId = (int)$_POST['emp_id'];
        $m = preg_match('/^\d{4}-\d{2}$/', $_POST['salary_month'] ?? '') ? $_POST['salary_month'] : $month;
        $basic = (float)$_POST['basic']; $allow = (float)$_POST['allowances']; $ded = (float)$_POST['deductions'];
        if ($empId && $basic >= 0 && $allow >= 0 && $ded >= 0) {
            [$wd, $lop, $lopAmt] = !empty($_POST['apply_lop']) ? calc_lop($pdo, $empId, $m, $basic) : [working_days($pdo, $m), 0, 0];
            $pdo->prepare('INSERT INTO salary (emp_id, salary_month, basic, allowances, deductions, working_days, lop_days, lop_amount)
                VALUES (?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE basic=VALUES(basic), allowances=VALUES(allowances),
                deductions=VALUES(deductions), working_days=VALUES(working_days), lop_days=VALUES(lop_days), lop_amount=VALUES(lop_amount)')
                ->execute([$empId, $m, $basic, $allow, $ded, $wd, $lop, $lopAmt]);
            log_activity('Salary saved', "Employee #$empId for $m");
            flash('success', 'Salary record saved' . ($lop ? " (LOP: $lop day(s) = " . money($lopAmt) . ')' : '') . '.');
        } else flash('danger', 'Please enter valid salary amounts.');
        $month = $m;
    } elseif ($action === 'generate' || $action === 'recalc') {
        // generate: create missing rows for all active employees; recalc: refresh LOP on Pending rows
        $emps = $pdo->query("SELECT emp_id, basic_salary FROM employee WHERE status='Active'")->fetchAll();
        $exists = $pdo->prepare('SELECT salary_id, basic, payment_status FROM salary WHERE emp_id=? AND salary_month=?');
        $ins = $pdo->prepare('INSERT INTO salary (emp_id, salary_month, basic, allowances, deductions, working_days, lop_days, lop_amount) VALUES (?,?,?,?,?,?,?,?)');
        $upd = $pdo->prepare('UPDATE salary SET working_days=?, lop_days=?, lop_amount=? WHERE salary_id=?');
        $n = 0;
        foreach ($emps as $em) {
            $exists->execute([$em['emp_id'], $month]);
            $row = $exists->fetch();
            if ($action === 'generate' && !$row) {
                $b = (float)$em['basic_salary'];
                [$wd, $lop, $lopAmt] = calc_lop($pdo, (int)$em['emp_id'], $month, $b);
                $ins->execute([$em['emp_id'], $month, $b, round($b * ALLOWANCE_PERCENT / 100, 2), round($b * DEDUCTION_PERCENT / 100, 2), $wd, $lop, $lopAmt]);
                $n++;
            } elseif ($action === 'recalc' && $row && $row['payment_status'] === 'Pending') {
                $upd->execute([...calc_lop($pdo, (int)$em['emp_id'], $month, (float)$row['basic']), $row['salary_id']]);
                $n++;
            }
        }
        log_activity($action === 'generate' ? 'Payroll generated' : 'Payroll recalculated', "$n record(s) for $month");
        flash('success', $action === 'generate' ? "$n salary record(s) generated for $month with automatic loss-of-pay."
                                                 : "Loss-of-pay recalculated for $n pending record(s).");
    } elseif ($action === 'pay' || $action === 'pay_all') {
        $ids = $action === 'pay' ? [(int)$_POST['salary_id']]
             : $pdo->query("SELECT salary_id FROM salary WHERE payment_status='Pending' AND salary_month=" . $pdo->quote($month))->fetchAll(PDO::FETCH_COLUMN);
        $info = $pdo->prepare('SELECT emp_id, salary_month, net_salary FROM salary WHERE salary_id=?');
        foreach ($ids as $sid) {
            $pdo->prepare("UPDATE salary SET payment_status='Paid', payment_date=CURDATE() WHERE salary_id=? AND payment_status='Pending'")->execute([$sid]);
            $info->execute([$sid]); $r = $info->fetch();
            if ($r) notify((int)$r['emp_id'], 'Your payslip for ' . date('F Y', strtotime($r['salary_month'] . '-01')) . ' is ready (net ' . money($r['net_salary']) . ')',
                           'payslip.php?id=' . $sid, 'Payslip for ' . date('F Y', strtotime($r['salary_month'] . '-01')));
        }
        log_activity('Salary paid', count($ids) . " record(s) for $month");
        flash('success', count($ids) . ' salary record(s) marked as paid; employees notified.');
    } elseif ($action === 'delete') {
        $pdo->prepare('DELETE FROM salary WHERE salary_id=?')->execute([(int)$_POST['salary_id']]);
        log_activity('Salary deleted', 'Salary #' . (int)$_POST['salary_id']);
        flash('success', 'Salary record deleted.');
    }
    redirect('salary.php?month=' . $month);
}

$st = $pdo->prepare("SELECT s.*, e.emp_code, e.first_name, e.last_name, e.photo, e.designation
    FROM salary s JOIN employee e ON e.emp_id = s.emp_id WHERE s.salary_month = ? ORDER BY e.emp_code");
$st->execute([$month]);
$rows = $st->fetchAll();
$total = array_sum(array_column($rows, 'net_salary'));
$pending = count(array_filter($rows, fn($r) => $r['payment_status'] === 'Pending'));
$employees = all_employees($pdo);
$wdMonth = working_days($pdo, $month);

$pageTitle = 'Salary';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
    <div><h3 class="page-title mb-0">Salary Management</h3><small class="text-muted"><?= date('F Y', strtotime("$month-01")) ?> · <?= $wdMonth ?> working days (excludes weekly off &amp; holidays)</small></div>
    <div class="d-flex gap-2 flex-wrap">
        <form method="get" class="d-flex gap-2"><input type="month" name="month" class="form-control" value="<?= e($month) ?>"><button class="btn btn-outline-primary">Go</button></form>
        <form method="post" data-confirm="Generate salary for all active employees for <?= e($month) ?>? Loss-of-pay is calculated from attendance."><?= csrf_field() ?>
            <input type="hidden" name="action" value="generate"><button class="btn btn-success text-nowrap"><i class="bi bi-lightning"></i> Generate Payroll</button></form>
    </div>
</div>
<div class="row g-3">
    <div class="col-xl-4">
        <form method="post" class="card p-3" id="salForm">
            <?= csrf_field() ?><input type="hidden" name="action" value="save">
            <h6 class="section-label">Add / Update Salary</h6>
            <div class="mb-2"><label class="form-label">Employee</label>
                <select name="emp_id" id="empSel" class="form-select" required><option value="">— Select —</option>
                <?php foreach ($employees as $em): ?><option value="<?= $em['emp_id'] ?>" data-basic="<?= $em['basic_salary'] ?>"><?= e($em['emp_code'] . ' - ' . $em['name']) ?></option><?php endforeach; ?></select></div>
            <div class="mb-2"><label class="form-label">Month</label><input type="month" name="salary_month" class="form-control" value="<?= e($month) ?>" required></div>
            <div class="mb-2"><label class="form-label">Basic (₹)</label><input type="number" step="0.01" min="0" name="basic" class="form-control calc" required></div>
            <div class="row g-2 mb-2">
                <div class="col"><label class="form-label">Allowances (₹)</label><input type="number" step="0.01" min="0" name="allowances" class="form-control calc" value="0"></div>
                <div class="col"><label class="form-label">Deductions (₹)</label><input type="number" step="0.01" min="0" name="deductions" class="form-control calc" value="0"></div>
            </div>
            <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="apply_lop" value="1" id="lopChk" checked>
                <label class="form-check-label small" for="lopChk">Deduct loss-of-pay from attendance automatically</label></div>
            <div class="alert alert-light border py-2 mb-3 small">Before LOP: <strong id="net">₹0.00</strong><br><span class="text-muted">Allowances default to <?= ALLOWANCE_PERCENT ?>% and deductions to <?= DEDUCTION_PERCENT ?>% of basic.</span></div>
            <button class="btn btn-primary"><i class="bi bi-save"></i> Save</button>
        </form>
        <div class="card p-3 mt-3 small">
            <h6 class="section-label mb-2">How loss-of-pay works</h6>
            <div>LOP days = Absent + ½ × Half Day + Unpaid leave days</div>
            <div>LOP amount = Basic ÷ Working days × LOP days</div>
            <div class="text-muted mt-1">Use <em>Recalculate</em> after correcting attendance.</div>
        </div>
    </div>
    <div class="col-xl-8">
        <div class="card p-0">
            <div class="p-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div><strong>Payroll for <?= date('F Y', strtotime($month . '-01')) ?></strong> · Total Net: <strong><?= money($total) ?></strong></div>
                <?php if ($pending): ?><div class="d-flex gap-2">
                    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="recalc"><button class="btn btn-sm btn-outline-primary"><i class="bi bi-arrow-repeat"></i> Recalculate LOP</button></form>
                    <form method="post" data-confirm="Mark all <?= $pending ?> pending salaries as paid and notify employees?"><?= csrf_field() ?><input type="hidden" name="action" value="pay_all"><button class="btn btn-sm btn-success"><i class="bi bi-check2-all"></i> Pay all (<?= $pending ?>)</button></form>
                </div><?php endif; ?>
            </div>
            <div class="table-responsive"><table class="table align-middle mb-0">
                <thead><tr><th>Employee</th><th>Basic</th><th>Allow.</th><th>Deduct.</th><th>LOP</th><th>Net</th><th>Status</th><th></th></tr></thead>
                <tbody>
                <?php if (!$rows): ?><tr><td colspan="8" class="text-center text-muted py-4">No salary records for this month. Use “Generate Payroll”.</td></tr><?php endif; ?>
                <?php foreach ($rows as $r): ?>
                    <tr><td><div class="d-flex align-items-center gap-2"><?= avatar($r, 32) ?><div><?= e($r['first_name'] . ' ' . $r['last_name']) ?><br><small class="text-muted"><?= e($r['emp_code']) ?></small></div></div></td>
                        <td><?= money($r['basic']) ?></td><td><?= money($r['allowances']) ?></td><td><?= money($r['deductions']) ?></td>
                        <td class="text-nowrap"><?php if ($r['lop_days'] > 0): ?><span class="text-danger">−<?= money($r['lop_amount']) ?></span><br><small class="text-muted"><?= rtrim(rtrim($r['lop_days'], '0'), '.') ?>/<?= $r['working_days'] ?> days</small><?php else: ?><span class="text-muted">—</span><?php endif; ?></td>
                        <td class="fw-semibold"><?= money($r['net_salary']) ?></td>
                        <td><?= badge($r['payment_status']) ?><?php if ($r['payment_date']): ?><br><small class="text-muted"><?= date('d-m-Y', strtotime($r['payment_date'])) ?></small><?php endif; ?></td>
                        <td class="text-end text-nowrap">
                            <a href="payslip.php?id=<?= $r['salary_id'] ?>" class="btn btn-sm btn-outline-secondary" title="Payslip"><i class="bi bi-file-earmark-pdf"></i></a>
                            <?php if ($r['payment_status'] === 'Pending'): ?>
                            <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="pay"><input type="hidden" name="salary_id" value="<?= $r['salary_id'] ?>">
                                <button class="btn btn-sm btn-outline-success" title="Mark paid"><i class="bi bi-check2-circle"></i></button></form>
                            <?php endif; ?>
                            <form method="post" class="d-inline" data-confirm="Delete this salary record?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="salary_id" value="<?= $r['salary_id'] ?>">
                                <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
                        </td></tr>
                <?php endforeach; ?>
                </tbody></table></div>
        </div>
    </div>
</div>
<script>
const f = document.getElementById('salForm');
function calc(){const v=n=>parseFloat(f[n].value)||0;document.getElementById('net').textContent='₹'+(v('basic')+v('allowances')-v('deductions')).toFixed(2);}
document.querySelectorAll('.calc').forEach(i=>i.addEventListener('input',calc));
document.getElementById('empSel').addEventListener('change',e=>{const b=parseFloat(e.target.selectedOptions[0].dataset.basic);if(b){
    f.basic.value=b.toFixed(2); f.allowances.value=(b*<?= ALLOWANCE_PERCENT ?>/100).toFixed(2); f.deductions.value=(b*<?= DEDUCTION_PERCENT ?>/100).toFixed(2); calc();}});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
