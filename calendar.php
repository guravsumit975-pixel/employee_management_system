<?php
/** Holiday calendar: holidays, approved leaves and birthdays. Admins can add/remove holidays. */
$anyRole = true;
require_once __DIR__ . '/includes/functions.php';
require_any();

$month = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_admin()) {
    verify_csrf();
    if (($_POST['action'] ?? '') === 'delete') {
        $pdo->prepare('DELETE FROM holiday WHERE holiday_id=?')->execute([(int)$_POST['holiday_id']]);
        log_activity('Holiday deleted', 'Holiday #' . (int)$_POST['holiday_id']);
        flash('success', 'Holiday removed.');
    } else {
        $d = $_POST['holiday_date'] ?? ''; $n = trim($_POST['name'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || $n === '') flash('danger', 'Enter a date and holiday name.');
        else {
            try {
                $pdo->prepare('INSERT INTO holiday (holiday_date, name) VALUES (?,?)')->execute([$d, $n]);
                log_activity('Holiday added', "$n on $d");
                flash('success', 'Holiday added.');
            } catch (PDOException $ex) { flash('danger', 'A holiday already exists on that date.'); }
        }
    }
    redirect('calendar.php?month=' . $month);
}

$first = new DateTime("$month-01");
$last  = (clone $first)->modify('last day of this month');
$events = [];   // 'Y-m-d' => [[type, text], ...]
$h = $pdo->prepare('SELECT * FROM holiday WHERE holiday_date BETWEEN ? AND ?');
$h->execute([$first->format('Y-m-d'), $last->format('Y-m-d')]);
$holidays = $h->fetchAll();
foreach ($holidays as $x) $events[$x['holiday_date']][] = ['holiday', $x['name']];

$lvSql = "SELECT l.*, e.first_name, e.last_name FROM leave_request l JOIN employee e USING (emp_id)
          WHERE l.status='Approved' AND l.from_date <= ? AND l.to_date >= ?" . (is_employee() ? ' AND l.emp_id = ' . current_emp_id() : '');
$lv = $pdo->prepare($lvSql);
$lv->execute([$last->format('Y-m-d'), $first->format('Y-m-d')]);
foreach ($lv->fetchAll() as $l) {
    $d = new DateTime(max($l['from_date'], $first->format('Y-m-d')));
    $end = new DateTime(min($l['to_date'], $last->format('Y-m-d')));
    for (; $d <= $end; $d->modify('+1 day')) $events[$d->format('Y-m-d')][] = ['leave', $l['first_name'] . ' (' . $l['leave_type'] . ')'];
}
$b = $pdo->prepare("SELECT first_name, last_name, DAY(dob) d FROM employee WHERE status='Active' AND MONTH(dob) = ?");
$b->execute([(int)$first->format('n')]);
foreach ($b->fetchAll() as $x) $events[$first->format('Y-m-') . sprintf('%02d', $x['d'])][] = ['birthday', $x['first_name'] . ' ' . $x['last_name']];

$prev = (clone $first)->modify('-1 month')->format('Y-m');
$next = (clone $first)->modify('+1 month')->format('Y-m');
$upcoming = $pdo->query("SELECT * FROM holiday WHERE holiday_date >= CURDATE() ORDER BY holiday_date LIMIT 6")->fetchAll();

$pageTitle = 'Calendar';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
    <div><h3 class="page-title mb-0">Holiday Calendar</h3><small class="text-muted">Holidays, approved leave<?= is_employee() ? ' (yours)' : '' ?> and birthdays</small></div>
    <div class="d-flex gap-2 align-items-center">
        <a href="?month=<?= $prev ?>" class="btn btn-outline-primary"><i class="bi bi-chevron-left"></i></a>
        <div class="fw-semibold px-2" style="min-width:140px;text-align:center"><?= $first->format('F Y') ?></div>
        <a href="?month=<?= $next ?>" class="btn btn-outline-primary"><i class="bi bi-chevron-right"></i></a>
        <a href="calendar.php" class="btn btn-light">Today</a>
    </div>
</div>
<div class="row g-3">
    <div class="col-xl-9">
        <div class="card p-3">
            <div class="cal-grid cal-head"><?php foreach (['Sun','Mon','Tue','Wed','Thu','Fri','Sat'] as $dn): ?><div><?= $dn ?></div><?php endforeach; ?></div>
            <div class="cal-grid">
                <?php for ($i = 0; $i < (int)$first->format('w'); $i++): ?><div class="cal-cell empty"></div><?php endfor; ?>
                <?php for ($d = clone $first; $d <= $last; $d->modify('+1 day')):
                    $key = $d->format('Y-m-d'); $off = in_array((int)$d->format('w'), WEEKLY_OFF, true);
                    $isHol = !empty(array_filter($events[$key] ?? [], fn($ev) => $ev[0] === 'holiday')); ?>
                    <div class="cal-cell <?= $key === date('Y-m-d') ? 'today' : '' ?> <?= $off || $isHol ? 'off' : '' ?>">
                        <div class="cal-day"><?= $d->format('j') ?></div>
                        <?php foreach ($events[$key] ?? [] as [$t, $txt]): ?>
                            <div class="cal-ev ev-<?= $t ?>" title="<?= e($txt) ?>"><i class="bi bi-<?= ['holiday'=>'flag-fill','leave'=>'airplane','birthday'=>'cake2'][$t] ?>"></i> <?= e($txt) ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php endfor; ?>
            </div>
            <div class="d-flex gap-3 small mt-3 flex-wrap">
                <span><span class="cal-ev ev-holiday d-inline">Holiday</span></span><span><span class="cal-ev ev-leave d-inline">Approved leave</span></span>
                <span><span class="cal-ev ev-birthday d-inline">Birthday</span></span><span class="text-muted">Shaded = weekly off / holiday</span>
            </div>
        </div>
    </div>
    <div class="col-xl-3">
        <?php if (is_admin()): ?>
        <form method="post" class="card p-3 mb-3">
            <?= csrf_field() ?><h6 class="section-label">Add Holiday</h6>
            <div class="mb-2"><input type="date" name="holiday_date" class="form-control" required></div>
            <div class="mb-2"><input name="name" class="form-control" placeholder="e.g. Diwali" required></div>
            <button class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Add</button>
            <div class="small text-muted mt-2">Holidays are excluded from working days in payroll.</div>
        </form>
        <?php endif; ?>
        <div class="card p-3 mb-3">
            <h6 class="section-label">This month’s holidays</h6>
            <?php if (!$holidays): ?><span class="small text-muted">None</span><?php endif; ?>
            <?php foreach ($holidays as $x): ?>
                <div class="d-flex justify-content-between align-items-center small py-1 border-bottom">
                    <span><strong><?= date('d M', strtotime($x['holiday_date'])) ?></strong> · <?= e($x['name']) ?></span>
                    <?php if (is_admin()): ?><form method="post" data-confirm="Remove this holiday?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="holiday_id" value="<?= $x['holiday_id'] ?>">
                        <button class="btn btn-sm btn-link text-danger p-0"><i class="bi bi-x-circle"></i></button></form><?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="card p-3">
            <h6 class="section-label">Upcoming holidays</h6>
            <?php foreach ($upcoming as $x): ?><div class="small py-1"><strong><?= date('d M Y', strtotime($x['holiday_date'])) ?></strong> · <?= e($x['name']) ?></div><?php endforeach; ?>
            <?php if (!$upcoming): ?><span class="small text-muted">None scheduled</span><?php endif; ?>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
