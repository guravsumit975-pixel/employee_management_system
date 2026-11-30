<?php
/** Performance Management: periodic ratings (1-5) per employee */
require_once __DIR__ . '/includes/functions.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (($_POST['action'] ?? '') === 'delete') {
        $pdo->prepare('DELETE FROM performance WHERE perf_id=?')->execute([(int)$_POST['perf_id']]);
        log_activity('Review deleted', 'Review #' . (int)$_POST['perf_id']);
        flash('success', 'Review deleted.');
    } else {
        $rating = (int)($_POST['rating'] ?? 0);
        $period = trim($_POST['review_period'] ?? '');
        if ((int)$_POST['emp_id'] && $rating >= 1 && $rating <= 5 && $period !== '') {
            $pdo->prepare('INSERT INTO performance (emp_id, review_period, rating, comments, reviewed_on) VALUES (?,?,?,?,CURDATE())')
                ->execute([(int)$_POST['emp_id'], $period, $rating, trim($_POST['comments'] ?? '')]);
            log_activity('Review added', "Employee #" . (int)$_POST['emp_id'] . " rated $rating/5 for $period");
            notify((int)$_POST['emp_id'], "You received a performance rating of $rating/5 for $period", 'my_dashboard.php');
            flash('success', 'Performance review added.');
        } else flash('danger', 'Select an employee, period and a rating between 1 and 5.');
    }
    redirect('performance.php');
}

$rows = $pdo->query("SELECT p.*, e.emp_code, CONCAT(e.first_name,' ',e.last_name) name FROM performance p
    JOIN employee e ON e.emp_id = p.emp_id ORDER BY p.reviewed_on DESC, p.perf_id DESC")->fetchAll();
$top = $pdo->query("SELECT CONCAT(e.first_name,' ',e.last_name) name, ROUND(AVG(p.rating),1) avg_rating, COUNT(*) n
    FROM performance p JOIN employee e ON e.emp_id = p.emp_id GROUP BY p.emp_id ORDER BY avg_rating DESC LIMIT 5")->fetchAll();
$employees = all_employees($pdo);
$q = (int)ceil(date('n') / 3);

$pageTitle = 'Performance';
require __DIR__ . '/includes/header.php';
?>
<h3 class="page-title mb-3">Performance Management</h3>
<div class="row g-3">
    <div class="col-lg-4">
        <form method="post" class="card p-3 mb-3">
            <?= csrf_field() ?>
            <h6>Add Review</h6>
            <div class="mb-2"><label class="form-label">Employee *</label><select name="emp_id" class="form-select" required><option value="">— Select —</option>
                <?php foreach ($employees as $em): ?><option value="<?= $em['emp_id'] ?>"><?= e($em['emp_code'] . ' - ' . $em['name']) ?></option><?php endforeach; ?></select></div>
            <div class="mb-2"><label class="form-label">Review Period *</label><input name="review_period" class="form-control" value="<?= date('Y') . '-Q' . $q ?>" required></div>
            <div class="mb-2"><label class="form-label">Rating *</label><select name="rating" class="form-select">
                <?php foreach ([5=>'Outstanding',4=>'Very Good',3=>'Good',2=>'Needs Improvement',1=>'Poor'] as $v => $l): ?><option value="<?= $v ?>"><?= $v ?> – <?= $l ?></option><?php endforeach; ?></select></div>
            <div class="mb-3"><label class="form-label">Comments</label><textarea name="comments" class="form-control" rows="2"></textarea></div>
            <button class="btn btn-primary"><i class="bi bi-save"></i> Save</button>
        </form>
        <div class="card p-3"><h6>Top Performers</h6>
            <?php foreach ($top as $t): ?><div class="d-flex justify-content-between small border-bottom py-1"><span><?= e($t['name']) ?></span><span class="text-warning">★ <?= $t['avg_rating'] ?></span></div><?php endforeach; ?>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card p-0"><div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr><th>Employee</th><th>Period</th><th>Rating</th><th>Comments</th><th>Date</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr><td><?= e($r['emp_code']) ?> · <?= e($r['name']) ?></td><td><?= e($r['review_period']) ?></td>
                    <td class="text-warning text-nowrap"><?= str_repeat('★', $r['rating']) . str_repeat('☆', 5 - $r['rating']) ?></td>
                    <td class="small"><?= e($r['comments']) ?></td><td class="small"><?= date('d-m-Y', strtotime($r['reviewed_on'])) ?></td>
                    <td><form method="post" data-confirm="Delete this review?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="perf_id" value="<?= $r['perf_id'] ?>">
                        <button class="btn btn-sm btn-light"><i class="bi bi-trash"></i></button></form></td></tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-muted py-4">No reviews yet.</td></tr><?php endif; ?>
            </tbody></table></div></div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
