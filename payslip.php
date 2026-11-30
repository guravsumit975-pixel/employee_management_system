<?php
/** Salary slip – printable / "Save as PDF". Admins see any slip; employees only their own. */
$anyRole = true;
require_once __DIR__ . '/includes/functions.php';
require_any();

$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare("SELECT s.*, e.emp_code, e.first_name, e.last_name, e.designation, e.date_joined, e.email, e.photo, d.dept_name
    FROM salary s JOIN employee e USING (emp_id) LEFT JOIN department d ON d.dept_id = e.dept_id WHERE s.salary_id = ?");
$st->execute([$id]);
$s = $st->fetch();
if (!$s || (is_employee() && (int)$s['emp_id'] !== current_emp_id())) { flash('warning', 'Payslip not found.'); redirect(is_employee() ? 'my_payslips.php' : 'salary.php'); }

/** Indian-style amount in words, e.g. 47500 -> "Forty Seven Thousand Five Hundred" */
function in_words(int $n): string {
    $ones = ['', 'One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten','Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen','Eighteen','Nineteen'];
    $tens = ['', '', 'Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];
    $two = fn($x) => $x < 20 ? $ones[$x] : trim($tens[intdiv($x, 10)] . ' ' . $ones[$x % 10]);
    if ($n === 0) return 'Zero';
    $out = [];
    foreach ([[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand'], [100, 'Hundred']] as [$div, $word]) {
        if ($n >= $div) { $out[] = ($div === 100 ? $ones[intdiv($n, $div)] : in_words(intdiv($n, $div))) . " $word"; $n %= $div; }
    }
    if ($n) $out[] = $two($n);
    return implode(' ', $out);
}

$monthLabel = date('F Y', strtotime($s['salary_month'] . '-01'));
$gross = $s['basic'] + $s['allowances'];
$totalDed = $s['deductions'] + $s['lop_amount'];
$net = (float)$s['net_salary'];
$rupees = (int)floor($net); $paise = (int)round(($net - $rupees) * 100);

$pageTitle = 'Payslip ' . $s['emp_code'] . ' ' . $monthLabel;
require __DIR__ . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3 d-print-none flex-wrap gap-2">
    <a href="<?= is_employee() ? 'my_payslips.php' : 'salary.php?month=' . e($s['salary_month']) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Back</a>
    <button onclick="window.print()" class="btn btn-primary"><i class="bi bi-file-earmark-pdf"></i> Download PDF / Print</button>
</div>
<p class="small text-muted d-print-none">Tip: in the print dialog choose <strong>“Save as PDF”</strong> as the destination to download the payslip.</p>
<div class="card payslip p-4 mx-auto">
    <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-3">
        <div class="d-flex gap-3 align-items-center">
            <div class="brand-logo"><i class="bi bi-buildings-fill"></i></div>
            <div><h5 class="mb-0 fw-bold"><?= e(COMPANY_NAME) ?></h5><small class="text-muted"><?= e(COMPANY_ADDRESS) ?></small></div>
        </div>
        <div class="text-end"><h5 class="mb-0 text-primary fw-bold">PAYSLIP</h5><small class="text-muted"><?= e($monthLabel) ?></small></div>
    </div>
    <div class="row g-2 small mb-3">
        <div class="col-6"><table class="table table-sm table-borderless mb-0">
            <tr><th class="text-muted fw-normal">Employee Name</th><td class="fw-semibold"><?= e($s['first_name'] . ' ' . $s['last_name']) ?></td></tr>
            <tr><th class="text-muted fw-normal">Employee Code</th><td><?= e($s['emp_code']) ?></td></tr>
            <tr><th class="text-muted fw-normal">Designation</th><td><?= e($s['designation']) ?></td></tr>
            <tr><th class="text-muted fw-normal">Department</th><td><?= e($s['dept_name'] ?? '—') ?></td></tr>
        </table></div>
        <div class="col-6"><table class="table table-sm table-borderless mb-0">
            <tr><th class="text-muted fw-normal">Date of Joining</th><td><?= date('d-m-Y', strtotime($s['date_joined'])) ?></td></tr>
            <tr><th class="text-muted fw-normal">Working Days</th><td><?= (int)$s['working_days'] ?></td></tr>
            <tr><th class="text-muted fw-normal">Paid Days</th><td><?= rtrim(rtrim(number_format($s['working_days'] - $s['lop_days'], 1), '0'), '.') ?></td></tr>
            <tr><th class="text-muted fw-normal">Payment</th><td><?= badge($s['payment_status']) ?> <?= $s['payment_date'] ? date('d-m-Y', strtotime($s['payment_date'])) : '' ?></td></tr>
        </table></div>
    </div>
    <div class="row g-0 border rounded overflow-hidden">
        <div class="col-6 border-end">
            <div class="ps-head">Earnings</div>
            <div class="ps-row"><span>Basic Salary</span><span><?= money($s['basic']) ?></span></div>
            <div class="ps-row"><span>Allowances (HRA etc.)</span><span><?= money($s['allowances']) ?></span></div>
            <div class="ps-row fw-semibold ps-total"><span>Gross Earnings</span><span><?= money($gross) ?></span></div>
        </div>
        <div class="col-6">
            <div class="ps-head">Deductions</div>
            <div class="ps-row"><span>PF / Tax / Other</span><span><?= money($s['deductions']) ?></span></div>
            <div class="ps-row"><span>Loss of Pay (<?= rtrim(rtrim($s['lop_days'], '0'), '.') ?: 0 ?> days)</span><span><?= money($s['lop_amount']) ?></span></div>
            <div class="ps-row fw-semibold ps-total"><span>Total Deductions</span><span><?= money($totalDed) ?></span></div>
        </div>
    </div>
    <div class="net-box mt-3 d-flex justify-content-between align-items-center">
        <div><div class="small opacity-75">Net Pay</div><div class="small">Rupees <?= in_words($rupees) ?><?= $paise ? ' and ' . in_words($paise) . ' Paise' : '' ?> Only</div></div>
        <div class="fs-3 fw-bold"><?= money($net) ?></div>
    </div>
    <p class="small text-muted text-center mt-4 mb-0">This is a computer-generated payslip and does not require a signature. · Generated on <?= date('d M Y') ?></p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
