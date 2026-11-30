<?php
/** Report Generation Module: employee, attendance, salary and leave reports (view, print, CSV) */
require_once __DIR__ . '/includes/functions.php';
require_admin();
require_once __DIR__ . '/includes/xlsx.php';

$type  = $_GET['type'] ?? 'employee';
$from  = $_GET['from'] ?? date('Y-m-01');
$to    = $_GET['to']   ?? date('Y-m-d');
$month = $_GET['month'] ?? date('Y-m');
$dept  = (int)($_GET['dept'] ?? 0);
foreach (['from', 'to'] as $v) if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $$v)) $$v = date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');

$deptSql = $dept ? ' AND e.dept_id = ' . $dept : '';
switch ($type) {
    case 'attendance':
        $title = "Attendance Report ($from to $to)";
        $headers = ['Code','Name','Department','Present','Absent','Half Day','Leave','Attendance %'];
        $st = $pdo->prepare("SELECT e.emp_code, CONCAT(e.first_name,' ',e.last_name), d.dept_name,
                SUM(a.status='Present'), SUM(a.status='Absent'), SUM(a.status='Half Day'), SUM(a.status='Leave'),
                CONCAT(ROUND(IFNULL((SUM(a.status='Present') + 0.5*SUM(a.status='Half Day')) / NULLIF(COUNT(a.att_id),0) * 100, 0), 1), '%')
            FROM employee e LEFT JOIN department d ON d.dept_id = e.dept_id
            LEFT JOIN attendance a ON a.emp_id = e.emp_id AND a.att_date BETWEEN ? AND ?
            WHERE e.status='Active' $deptSql GROUP BY e.emp_id ORDER BY e.emp_code");
        $st->execute([$from, $to]);
        break;
    case 'salary':
        $title = 'Salary Report (' . date('F Y', strtotime("$month-01")) . ')';
        $headers = ['Code','Name','Department','Basic','Allowances','Deductions','Loss of Pay','Net Salary','Status'];
        $st = $pdo->prepare("SELECT e.emp_code, CONCAT(e.first_name,' ',e.last_name), d.dept_name, s.basic, s.allowances,
                s.deductions, s.lop_amount, s.net_salary, s.payment_status
            FROM salary s JOIN employee e ON e.emp_id = s.emp_id LEFT JOIN department d ON d.dept_id = e.dept_id
            WHERE s.salary_month = ? $deptSql ORDER BY e.emp_code");
        $st->execute([$month]);
        break;
    case 'leave':
        $title = "Leave Report ($from to $to)";
        $headers = ['Code','Name','Department','Type','From','To','Days','Status'];
        $st = $pdo->prepare("SELECT e.emp_code, CONCAT(e.first_name,' ',e.last_name), d.dept_name, l.leave_type,
                l.from_date, l.to_date, DATEDIFF(l.to_date, l.from_date)+1, l.status
            FROM leave_request l JOIN employee e ON e.emp_id = l.emp_id LEFT JOIN department d ON d.dept_id = e.dept_id
            WHERE l.from_date <= ? AND l.to_date >= ? $deptSql ORDER BY l.from_date");
        $st->execute([$to, $from]);
        break;
    default:
        $type = 'employee';
        $title = 'Employee Information Report';
        $headers = ['Code','Name','Gender','Department','Designation','Email','Phone','Joined','Basic Salary','Status'];
        $st = $pdo->prepare("SELECT e.emp_code, CONCAT(e.first_name,' ',e.last_name), e.gender, d.dept_name, e.designation,
                e.email, e.phone, e.date_joined, e.basic_salary, e.status
            FROM employee e LEFT JOIN department d ON d.dept_id = e.dept_id WHERE 1 $deptSql ORDER BY e.emp_code");
        $st->execute();
}
$rows = $st->fetchAll(PDO::FETCH_NUM);

// Excel export
if (($_GET['export'] ?? '') === 'xlsx' && class_exists('ZipArchive')) {
    log_activity('Report exported', "$title (Excel)");
    send_xlsx($type . '_report_' . date('Ymd') . '.xlsx', $title, $headers, $rows);
}
// CSV export
if (isset($_GET['export'])) {
    log_activity('Report exported', "$title (CSV)");
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $type . '_report_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, [$title]);
    fputcsv($out, $headers);
    foreach ($rows as $r) fputcsv($out, $r);
    exit;
}

$departments = $pdo->query('SELECT * FROM department ORDER BY dept_name')->fetchAll();
$pageTitle = 'Reports';
require __DIR__ . '/includes/header.php';
$moneyCols = $type === 'salary' ? [3,4,5,6,7] : ($type === 'employee' ? [8] : []);
?>
<h3 class="page-title mb-3 d-print-none">Reports</h3>
<form class="card p-3 mb-3 d-print-none" method="get">
    <div class="row g-2 align-items-end">
        <div class="col-md-3"><label class="form-label">Report Type</label><select name="type" class="form-select" onchange="this.form.submit()">
            <?php foreach (['employee'=>'Employee Information','attendance'=>'Attendance','salary'=>'Salary / Payroll','leave'=>'Leave'] as $k => $v): ?>
                <option value="<?= $k ?>" <?= $type === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
        <?php if (in_array($type, ['attendance','leave'])): ?>
            <div class="col-md-2"><label class="form-label">From</label><input type="date" name="from" class="form-control" value="<?= e($from) ?>"></div>
            <div class="col-md-2"><label class="form-label">To</label><input type="date" name="to" class="form-control" value="<?= e($to) ?>"></div>
        <?php elseif ($type === 'salary'): ?>
            <div class="col-md-2"><label class="form-label">Month</label><input type="month" name="month" class="form-control" value="<?= e($month) ?>"></div>
        <?php endif; ?>
        <div class="col-md-2"><label class="form-label">Department</label><select name="dept" class="form-select"><option value="">All</option>
            <?php foreach ($departments as $d): ?><option value="<?= $d['dept_id'] ?>" <?= $dept == $d['dept_id'] ? 'selected' : '' ?>><?= e($d['dept_name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3 d-flex gap-2">
            <button class="btn btn-primary"><i class="bi bi-funnel"></i> Generate</button>
            <div class="btn-group">
                <button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown"><i class="bi bi-download"></i> Export</button>
                <ul class="dropdown-menu">
                    <li><button name="export" value="xlsx" class="dropdown-item"><i class="bi bi-file-earmark-excel text-success me-2"></i>Excel (.xlsx)</button></li>
                    <li><button name="export" value="csv" class="dropdown-item"><i class="bi bi-filetype-csv text-primary me-2"></i>CSV</button></li>
                    <li><button type="button" onclick="window.print()" class="dropdown-item"><i class="bi bi-file-earmark-pdf text-danger me-2"></i>PDF (Print → Save as PDF)</button></li>
                </ul>
            </div>
        </div>
    </div>
</form>
<div class="card p-3">
    <div class="text-center mb-3">
        <div class="fw-semibold text-muted small"><?= e(COMPANY_NAME) ?></div>
        <h5 class="mb-0"><?= e($title) ?></h5>
        <small class="text-muted">Generated on <?= date('d M Y, h:i A') ?> by <?= e($_SESSION['user_name']) ?></small>
    </div>
    <div class="table-responsive"><table class="table table-bordered table-sm mb-0">
        <thead><tr><th>#</th><?php foreach ($headers as $h): ?><th><?= $h ?></th><?php endforeach; ?></tr></thead>
        <tbody>
        <?php if (!$rows): ?><tr><td colspan="<?= count($headers) + 1 ?>" class="text-center text-muted py-3">No data for the selected filters.</td></tr><?php endif; ?>
        <?php foreach ($rows as $i => $r): ?><tr><td><?= $i + 1 ?></td>
            <?php foreach ($r as $c => $v): ?><td><?= in_array($c, $moneyCols) ? money($v) : e($v) ?></td><?php endforeach; ?></tr>
        <?php endforeach; ?>
        </tbody>
        <?php if ($type === 'salary' && $rows): ?><tfoot><tr class="fw-bold"><td colspan="8" class="text-end">Total Net Payroll</td><td><?= money(array_sum(array_column($rows, 7))) ?></td><td></td></tr></tfoot><?php endif; ?>
    </table></div>
    <div class="small text-muted mt-2"><?= count($rows) ?> record(s)</div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
