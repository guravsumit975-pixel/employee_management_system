<?php
$pageTitle = 'Dashboard';
require __DIR__ . '/includes/header.php';

$today = date('Y-m-d');
$stats = [
    ['Total Employees', $pdo->query("SELECT COUNT(*) FROM employee")->fetchColumn(), 'people', 'primary'],
    ['Active Employees', $pdo->query("SELECT COUNT(*) FROM employee WHERE status='Active'")->fetchColumn(), 'person-check', 'success'],
    ['Departments', $pdo->query("SELECT COUNT(*) FROM department")->fetchColumn(), 'diagram-3', 'info'],
    ['Pending Leaves', $pdo->query("SELECT COUNT(*) FROM leave_request WHERE status='Pending'")->fetchColumn(), 'envelope-paper', 'warning'],
];
$st = $pdo->prepare("SELECT status, COUNT(*) c FROM attendance WHERE att_date = ? GROUP BY status");
$st->execute([$today]);
$todayAtt = $st->fetchAll(PDO::FETCH_KEY_PAIR);

$byDept = $pdo->query("SELECT COALESCE(d.dept_name,'Unassigned') dept, COUNT(e.emp_id) c
    FROM employee e LEFT JOIN department d ON d.dept_id = e.dept_id GROUP BY dept ORDER BY c DESC")->fetchAll();
$recent = $pdo->query("SELECT v.*, e.first_name, e.last_name, e.photo FROM v_employee_details v JOIN employee e USING (emp_id) ORDER BY emp_id DESC LIMIT 5")->fetchAll();
$pending = $pdo->query("SELECT l.*, CONCAT(e.first_name,' ',e.last_name) name FROM leave_request l
    JOIN employee e ON e.emp_id = l.emp_id WHERE l.status='Pending' ORDER BY l.from_date LIMIT 5")->fetchAll();
$maxDept = max(array_column($byDept, 'c') ?: [1]);

// ---- Chart data ----
$att7 = $pdo->query("SELECT att_date, SUM(status='Present') p, SUM(status='Absent') a, SUM(status='Half Day') h, SUM(status='Leave') l
    FROM attendance WHERE att_date >= CURDATE() - INTERVAL 6 DAY GROUP BY att_date")->fetchAll(PDO::FETCH_UNIQUE);
$attChart = ['labels' => [], 'p' => [], 'a' => [], 'h' => [], 'l' => []];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i day"));
    $attChart['labels'][] = date('D d', strtotime($d));
    foreach (['p','a','h','l'] as $k) $attChart[$k][] = (int)($att7[$d][$k] ?? 0);
}
$pay = $pdo->query("SELECT salary_month, SUM(net_salary) t FROM salary GROUP BY salary_month ORDER BY salary_month DESC LIMIT 6")->fetchAll(PDO::FETCH_KEY_PAIR);
ksort($pay);
$payChart = ['labels' => array_map(fn($m) => date('M Y', strtotime("$m-01")), array_keys($pay)), 'data' => array_map('floatval', array_values($pay))];
$deptChart = ['labels' => array_column($byDept, 'dept'), 'data' => array_map('intval', array_column($byDept, 'c'))];
$birthdays = $pdo->query("SELECT emp_id, first_name, last_name, photo, dob FROM employee WHERE status='Active' AND dob IS NOT NULL
    AND DAYOFYEAR(DATE_ADD(dob, INTERVAL YEAR(CURDATE()) - YEAR(dob) YEAR)) BETWEEN DAYOFYEAR(CURDATE()) AND DAYOFYEAR(CURDATE()) + 30
    ORDER BY DATE_FORMAT(dob, '%m-%d') LIMIT 5")->fetchAll();
$nextHoliday = $pdo->query("SELECT * FROM holiday WHERE holiday_date >= CURDATE() ORDER BY holiday_date LIMIT 1")->fetch();
$pageScripts = '<script src="assets/vendor/js/chart.umd.min.js"></script><script>const CHART = ' . json_encode(['att' => $attChart, 'pay' => $payChart, 'dept' => $deptChart]) . ';</script><script src="assets/js/dashboard.js"></script>';
?>
<div class="card welcome p-4 mb-4">
    <div style="position:relative;z-index:1">
        <h4 class="fw-bold mb-1">Hello, <?= e(explode(' ', $_SESSION['user_name'])[0]) ?> 👋</h4>
        <p class="mb-3 opacity-75">Here's what's happening in your organization today.</p>
        <a href="employee_form.php" class="btn btn-light btn-sm"><i class="bi bi-person-plus"></i> Add Employee</a>
        <a href="attendance.php" class="btn btn-outline-light btn-sm"><i class="bi bi-calendar-check"></i> Mark Attendance</a>
    </div>
</div>
<div class="row g-3 mb-4">
    <?php foreach ($stats as $i => [$label, $val, $icon, $color]): ?>
    <div class="col-6 col-xl-3">
        <div class="card stat-card grad-<?= $i + 1 ?> p-3 h-100">
            <div class="label"><?= $label ?></div>
            <div class="value"><?= (int)$val ?></div>
            <i class="bi bi-<?= $icon ?> icon"></i>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card p-3 h-100">
            <h6 class="fw-semibold mb-3">Today's Attendance <small class="text-muted">(<?= date('d M Y') ?>)</small></h6>
            <?php if (!$todayAtt): ?>
                <p class="text-muted mb-2">Attendance not marked yet today.</p>
                <a href="attendance.php" class="btn btn-sm btn-primary align-self-start">Mark Attendance</a>
            <?php else: ?>
                <div class="d-flex gap-3 flex-wrap mt-2">
                <?php foreach (['Present','Absent','Half Day','Leave'] as $s): ?>
                    <div class="text-center"><div class="fs-4 fw-bold"><?= (int)($todayAtt[$s] ?? 0) ?></div><?= badge($s) ?></div>
                <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card p-3 h-100">
            <h6 class="fw-semibold mb-3">Employees by Department</h6>
            <div style="height:220px"><canvas id="deptChart"></canvas></div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card p-3 h-100">
            <h6 class="fw-semibold mb-3">Attendance – Last 7 Days</h6>
            <div style="height:260px"><canvas id="attChart"></canvas></div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card p-3 h-100">
            <h6 class="fw-semibold mb-3">Monthly Payroll (Net)</h6>
            <div style="height:260px"><canvas id="payChart"></canvas></div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card p-3 h-100">
            <h6 class="fw-semibold mb-3">Recently Added Employees</h6>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                <thead><tr><th>Code</th><th>Name</th><th>Department</th><th>Designation</th></tr></thead>
                <tbody><?php foreach ($recent as $r): ?>
                    <tr><td><?= e($r['emp_code']) ?></td><td><a href="employee_view.php?id=<?= $r['emp_id'] ?>" class="d-flex align-items-center gap-2 text-body text-decoration-none"><?= avatar($r, 32) ?> <?= e($r['full_name']) ?></a></td>
                        <td><?= e($r['dept_name']) ?></td><td><?= e($r['designation']) ?></td></tr>
                <?php endforeach; ?></tbody></table></div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card p-3 h-100">
            <h6 class="fw-semibold mb-3">Pending Leave Requests</h6>
            <?php if (!$pending): ?><p class="text-muted mb-0">No pending requests.</p><?php endif; ?>
            <ul class="list-group list-group-flush">
            <?php foreach ($pending as $p): ?>
                <li class="list-group-item px-0 d-flex justify-content-between">
                    <span><?= e($p['name']) ?> <small class="text-muted">· <?= e($p['leave_type']) ?></small></span>
                    <small><?= date('d M', strtotime($p['from_date'])) ?> – <?= date('d M', strtotime($p['to_date'])) ?></small>
                </li>
            <?php endforeach; ?>
            </ul>
            <a href="leaves.php" class="small mt-2">Manage leaves →</a>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card p-3 h-100">
            <h6 class="fw-semibold mb-3"><i class="bi bi-cake2 text-danger"></i> Upcoming Birthdays (30 days)</h6>
            <?php if (!$birthdays): ?><p class="text-muted small mb-0">No birthdays in the next 30 days.</p><?php endif; ?>
            <?php foreach ($birthdays as $bd): ?>
                <div class="d-flex align-items-center gap-2 py-1"><?= avatar($bd, 34) ?><span class="flex-grow-1"><?= e($bd['first_name'] . ' ' . $bd['last_name']) ?></span>
                    <span class="badge bg-light text-dark border"><?= date('d M', strtotime($bd['dob'])) ?></span></div>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card p-3 h-100">
            <h6 class="fw-semibold mb-3"><i class="bi bi-flag-fill text-success"></i> Next Holiday</h6>
            <?php if ($nextHoliday): ?>
                <div class="d-flex align-items-center gap-3"><div class="date-tile"><div><?= date('d', strtotime($nextHoliday['holiday_date'])) ?></div><small><?= date('M', strtotime($nextHoliday['holiday_date'])) ?></small></div>
                    <div><div class="fw-semibold"><?= e($nextHoliday['name']) ?></div><small class="text-muted"><?= date('l, d F Y', strtotime($nextHoliday['holiday_date'])) ?></small></div></div>
            <?php else: ?><p class="text-muted small mb-0">No upcoming holidays.</p><?php endif; ?>
            <a href="calendar.php" class="small mt-3">Open calendar →</a>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
