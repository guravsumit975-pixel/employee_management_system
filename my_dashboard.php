<?php
/** Employee portal – dashboard */
$portal = true;
require_once __DIR__ . '/includes/functions.php';
require_employee();
$eid = current_emp_id();

$me = $pdo->prepare('SELECT e.*, d.dept_name FROM employee e LEFT JOIN department d USING (dept_id) WHERE emp_id = ?');
$me->execute([$eid]); $me = $me->fetch();

$month = date('Y-m');
$a = $pdo->prepare("SELECT status, COUNT(*) FROM attendance WHERE emp_id = ? AND DATE_FORMAT(att_date,'%Y-%m') = ? GROUP BY status");
$a->execute([$eid, $month]); $att = $a->fetchAll(PDO::FETCH_KEY_PAIR);
$t = $pdo->prepare('SELECT * FROM attendance WHERE emp_id = ? AND att_date = CURDATE()');
$t->execute([$eid]); $today = $t->fetch();
$balance = leave_balance($pdo, $eid);
$ls = $pdo->prepare('SELECT * FROM salary WHERE emp_id = ? ORDER BY salary_month DESC LIMIT 1');
$ls->execute([$eid]); $lastSal = $ls->fetch();
$n = $pdo->prepare('SELECT * FROM notification WHERE emp_id = ? ORDER BY notif_id DESC LIMIT 5');
$n->execute([$eid]); $notes = $n->fetchAll();
$r = $pdo->prepare('SELECT * FROM performance WHERE emp_id = ? ORDER BY reviewed_on DESC LIMIT 1');
$r->execute([$eid]); $review = $r->fetch();
$nextHoliday = $pdo->query("SELECT * FROM holiday WHERE holiday_date >= CURDATE() ORDER BY holiday_date LIMIT 1")->fetch();
$workingSoFar = 0;
for ($d = new DateTime("$month-01"); $d <= new DateTime('today'); $d->modify('+1 day')) if (!in_array((int)$d->format('w'), WEEKLY_OFF, true)) $workingSoFar++;

$pageTitle = 'My Dashboard';
require __DIR__ . '/includes/header.php';
?>
<div class="card welcome p-4 mb-4">
    <div class="d-flex align-items-center gap-3 flex-wrap" style="position:relative;z-index:1">
        <?= avatar($me, 72) ?>
        <div class="flex-grow-1">
            <h4 class="fw-bold mb-1">Hello, <?= e($me['first_name']) ?> 👋</h4>
            <div class="opacity-75"><?= e($me['designation']) ?> · <?= e($me['dept_name']) ?> · <?= e($me['emp_code']) ?></div>
        </div>
        <div class="text-end">
            <div class="small opacity-75">Today</div>
            <?php if ($today): ?>
                <div class="fw-semibold"><?= e($today['status']) ?><?= $today['check_in'] ? ' · In ' . date('h:i A', strtotime($today['check_in'])) : '' ?><?= $today['check_out'] ? ' · Out ' . date('h:i A', strtotime($today['check_out'])) : '' ?></div>
            <?php else: ?><div class="fw-semibold">Not checked in yet</div><?php endif; ?>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3"><div class="card stat-card grad-2 p-3 h-100"><div class="label">Present this month</div><div class="value"><?= (int)($att['Present'] ?? 0) + 0.5 * (int)($att['Half Day'] ?? 0) ?></div><i class="bi bi-calendar-check icon"></i></div></div>
    <div class="col-6 col-xl-3"><div class="card stat-card grad-4 p-3 h-100"><div class="label">Absent this month</div><div class="value"><?= (int)($att['Absent'] ?? 0) ?></div><i class="bi bi-calendar-x icon"></i></div></div>
    <div class="col-6 col-xl-3"><div class="card stat-card grad-3 p-3 h-100"><div class="label">Leave balance (total)</div><div class="value"><?= array_sum(array_column($balance, 'left')) ?></div><i class="bi bi-envelope-paper icon"></i></div></div>
    <div class="col-6 col-xl-3"><div class="card stat-card grad-1 p-3 h-100"><div class="label">Last net salary</div><div class="value fs-4"><?= $lastSal ? money($lastSal['net_salary']) : '—' ?></div><i class="bi bi-cash-stack icon"></i></div></div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card p-3 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3"><h6 class="fw-semibold mb-0">Leave Balance <?= date('Y') ?></h6><a href="my_leaves.php" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg"></i> Apply Leave</a></div>
            <?php foreach ($balance as $type => $b): $pct = $b['quota'] ? round(($b['used'] + $b['pending']) / $b['quota'] * 100) : 0; ?>
                <div class="d-flex justify-content-between small"><span class="fw-medium"><?= $type ?></span><span><strong><?= $b['left'] ?></strong> of <?= $b['quota'] ?> left<?= $b['pending'] ? " · {$b['pending']} pending" : '' ?></span></div>
                <div class="progress mb-3" style="height:8px"><div class="progress-bar" style="width:<?= min(100, $pct) ?>%"></div></div>
            <?php endforeach; ?>
            <div class="small text-muted">Attendance this month: <?= (int)($att['Present'] ?? 0) ?> present, <?= (int)($att['Half Day'] ?? 0) ?> half day, <?= (int)($att['Leave'] ?? 0) ?> leave, <?= (int)($att['Absent'] ?? 0) ?> absent · <?= $workingSoFar ?> working days so far</div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card p-3 h-100">
            <div class="d-flex justify-content-between align-items-center mb-2"><h6 class="fw-semibold mb-0">Notifications</h6><a href="notifications.php" class="small">View all</a></div>
            <?php if (!$notes): ?><p class="small text-muted mb-0">Nothing new.</p><?php endif; ?>
            <?php foreach ($notes as $nt): ?>
                <a href="<?= e($nt['link'] ?: '#') ?>" class="d-flex gap-2 py-2 border-bottom text-decoration-none text-body small">
                    <i class="bi bi-<?= $nt['is_read'] ? 'bell' : 'bell-fill text-primary' ?>"></i>
                    <span class="flex-grow-1"><?= e($nt['message']) ?><br><span class="text-muted"><?= date('d M, h:i A', strtotime($nt['created_at'])) ?></span></span></a>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card p-3 h-100">
            <h6 class="fw-semibold mb-2">Latest Payslip</h6>
            <?php if ($lastSal): ?>
                <div class="fs-4 fw-bold"><?= money($lastSal['net_salary']) ?></div>
                <div class="small text-muted mb-2"><?= date('F Y', strtotime($lastSal['salary_month'] . '-01')) ?> · <?= badge($lastSal['payment_status']) ?></div>
                <a href="payslip.php?id=<?= $lastSal['salary_id'] ?>" class="btn btn-sm btn-outline-primary align-self-start"><i class="bi bi-file-earmark-pdf"></i> View payslip</a>
            <?php else: ?><p class="small text-muted mb-0">No payslips yet.</p><?php endif; ?>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card p-3 h-100">
            <h6 class="fw-semibold mb-2">Latest Performance Review</h6>
            <?php if ($review): ?>
                <div class="text-warning fs-4"><?= str_repeat('★', $review['rating']) . str_repeat('☆', 5 - $review['rating']) ?></div>
                <div class="small"><strong><?= e($review['review_period']) ?></strong> · <?= e($review['comments']) ?></div>
            <?php else: ?><p class="small text-muted mb-0">No reviews yet.</p><?php endif; ?>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card p-3 h-100">
            <h6 class="fw-semibold mb-2">Next Holiday</h6>
            <?php if ($nextHoliday): ?>
                <div class="d-flex align-items-center gap-3"><div class="date-tile"><div><?= date('d', strtotime($nextHoliday['holiday_date'])) ?></div><small><?= date('M', strtotime($nextHoliday['holiday_date'])) ?></small></div>
                    <div><div class="fw-semibold"><?= e($nextHoliday['name']) ?></div><small class="text-muted"><?= date('l', strtotime($nextHoliday['holiday_date'])) ?></small></div></div>
            <?php else: ?><p class="small text-muted mb-0">None scheduled.</p><?php endif; ?>
            <a href="id_card.php" class="small mt-3"><i class="bi bi-person-vcard"></i> View my ID card</a>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
