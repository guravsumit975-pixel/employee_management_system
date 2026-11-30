<?php
/** Employee portal – my attendance by month */
$portal = true;
require_once __DIR__ . '/includes/functions.php';
require_employee();
$eid = current_emp_id();

$month = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');
$st = $pdo->prepare("SELECT * FROM attendance WHERE emp_id = ? AND DATE_FORMAT(att_date,'%Y-%m') = ?");
$st->execute([$eid, $month]);
$rows = [];
foreach ($st->fetchAll() as $r) $rows[$r['att_date']] = $r;
$h = $pdo->prepare("SELECT holiday_date, name FROM holiday WHERE DATE_FORMAT(holiday_date,'%Y-%m') = ?");
$h->execute([$month]); $hol = $h->fetchAll(PDO::FETCH_KEY_PAIR);

$counts = array_count_values(array_column($rows, 'status'));
$wd = working_days($pdo, $month);
$lop = lop_days($pdo, $eid, $month);

$pageTitle = 'My Attendance';
require __DIR__ . '/includes/header.php';
$first = new DateTime("$month-01"); $last = (clone $first)->modify('last day of this month');
if ($last > new DateTime('today')) $last = new DateTime('today');
?>
<div class="page-head">
    <div><h3 class="page-title mb-0">My Attendance</h3><small class="text-muted"><?= $first->format('F Y') ?> · <?= $wd ?> working days in month</small></div>
    <form class="d-flex gap-2"><input type="month" name="month" class="form-control" value="<?= e($month) ?>" max="<?= date('Y-m') ?>"><button class="btn btn-outline-primary">Go</button></form>
</div>
<div class="row g-3 mb-3">
    <?php foreach (['Present' => 'grad-2', 'Half Day' => 'grad-4', 'Leave' => 'grad-3', 'Absent' => 'grad-1'] as $s => $g): ?>
        <div class="col-6 col-md-3"><div class="card stat-card <?= $g ?> p-3"><div class="label"><?= $s ?></div><div class="value"><?= (int)($counts[$s] ?? 0) ?></div></div></div>
    <?php endforeach; ?>
</div>
<?php if ($lop > 0): ?><div class="alert alert-warning small"><i class="bi bi-exclamation-triangle"></i> <?= $lop ?> loss-of-pay day(s) this month (absent / half day / unpaid leave).</div><?php endif; ?>
<div class="card p-0"><div class="table-responsive"><table class="table align-middle">
    <thead><tr><th>Date</th><th>Day</th><th>Status</th><th>Check In</th><th>Check Out</th><th>Hours</th><th>Via</th></tr></thead>
    <tbody>
    <?php for ($d = clone $last; $d >= $first; $d->modify('-1 day')): $k = $d->format('Y-m-d'); $r = $rows[$k] ?? null;
        $off = in_array((int)$d->format('w'), WEEKLY_OFF, true); ?>
        <tr class="<?= $off || isset($hol[$k]) ? 'table-light' : '' ?>">
            <td><?= $d->format('d M Y') ?></td><td><?= $d->format('D') ?></td>
            <td><?php if ($r) echo badge($r['status']); elseif (isset($hol[$k])) echo '<span class="text-success small"><i class="bi bi-flag-fill"></i> ' . e($hol[$k]) . '</span>';
                elseif ($off) echo '<span class="text-muted small">Weekly off</span>'; else echo '<span class="text-muted small">Not marked</span>'; ?></td>
            <td><?= $r && $r['check_in'] ? date('h:i A', strtotime($r['check_in'])) . (substr($r['check_in'], 0, 5) > OFFICE_START ? ' <span class="badge bg-warning text-dark">Late</span>' : '') : '—' ?></td>
            <td><?= $r && $r['check_out'] ? date('h:i A', strtotime($r['check_out'])) : '—' ?></td>
            <td><?= $r && $r['check_in'] && $r['check_out'] ? round((strtotime($r['check_out']) - strtotime($r['check_in'])) / 3600, 1) . ' h' : '—' ?></td>
            <td><?= $r ? badge($r['method']) : '' ?></td>
        </tr>
    <?php endfor; ?>
    </tbody></table></div></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
