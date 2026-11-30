<?php
/** Recruitment Module: job openings, applicants pipeline, interview scheduling, hire → employee */
require_once __DIR__ . '/includes/functions.php';
require_admin();

$statuses = ['Applied','Shortlisted','Interview','Selected','Rejected','Hired'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $a = $_POST['action'] ?? '';
    if ($a === 'save_job') {
        $title = trim($_POST['title'] ?? '');
        if ($title === '') flash('danger', 'Job title is required.');
        else {
            $data = [$title, ($_POST['dept_id'] ?? '') ?: null, trim($_POST['location'] ?? '') ?: 'Kolhapur',
                     in_array($_POST['job_type'] ?? '', ['Full-time','Part-time','Internship'], true) ? $_POST['job_type'] : 'Full-time',
                     max(1, (int)($_POST['vacancies'] ?? 1)), trim($_POST['description'] ?? '')];
            if (!empty($_POST['job_id'])) {
                $data[] = (int)$_POST['job_id'];
                $pdo->prepare('UPDATE job_opening SET title=?, dept_id=?, location=?, job_type=?, vacancies=?, description=? WHERE job_id=?')->execute($data);
                log_activity('Job updated', $title); flash('success', 'Job opening updated.');
            } else {
                $pdo->prepare('INSERT INTO job_opening (title, dept_id, location, job_type, vacancies, description) VALUES (?,?,?,?,?,?)')->execute($data);
                log_activity('Job added', $title); flash('success', 'Job opening published on the careers page.');
            }
        }
    } elseif ($a === 'toggle_job') {
        $pdo->prepare("UPDATE job_opening SET status = IF(status='Open','Closed','Open') WHERE job_id=?")->execute([(int)$_POST['job_id']]);
        log_activity('Job status changed', 'Job #' . (int)$_POST['job_id']); flash('success', 'Job status changed.');
    } elseif ($a === 'delete_job') {
        $files = $pdo->prepare('SELECT resume FROM applicant WHERE job_id=? AND resume IS NOT NULL');
        $files->execute([(int)$_POST['job_id']]);
        foreach ($files->fetchAll(PDO::FETCH_COLUMN) as $f) if (basename($f) === $f) @unlink(RESUME_DIR . $f);
        $pdo->prepare('DELETE FROM job_opening WHERE job_id=?')->execute([(int)$_POST['job_id']]);
        log_activity('Job deleted', 'Job #' . (int)$_POST['job_id']); flash('success', 'Job and its applicants deleted.');
    } elseif ($a === 'update_app') {
        $st = in_array($_POST['status'] ?? '', $statuses, true) ? $_POST['status'] : 'Applied';
        $iv = ($_POST['interview_date'] ?? '') ?: null;
        $pdo->prepare('UPDATE applicant SET status=?, interview_date=? WHERE app_id=?')->execute([$st, $iv, (int)$_POST['app_id']]);
        $ap = $pdo->prepare('SELECT a.full_name, a.email, j.title FROM applicant a JOIN job_opening j USING (job_id) WHERE app_id=?');
        $ap->execute([(int)$_POST['app_id']]);
        if ($x = $ap->fetch()) {
            log_activity('Applicant updated', "{$x['full_name']} → $st");
            if ($st === 'Interview' && $iv) send_mail($x['email'], $x['full_name'], 'Interview scheduled – ' . $x['title'],
                '<p>Dear ' . e($x['full_name']) . ',</p><p>Your interview for <b>' . e($x['title']) . '</b> is scheduled on <b>' . date('d M Y, h:i A', strtotime($iv)) . '</b>.</p><p>— ' . e(COMPANY_NAME) . '</p>');
        }
        flash('success', 'Applicant updated.');
    } elseif ($a === 'delete_app') {
        $f = $pdo->prepare('SELECT resume FROM applicant WHERE app_id=?'); $f->execute([(int)$_POST['app_id']]);
        if (($r = $f->fetchColumn()) && basename($r) === $r) @unlink(RESUME_DIR . $r);
        $pdo->prepare('DELETE FROM applicant WHERE app_id=?')->execute([(int)$_POST['app_id']]);
        log_activity('Applicant deleted', 'Applicant #' . (int)$_POST['app_id']); flash('success', 'Applicant deleted.');
    }
    redirect('recruitment.php' . (isset($_GET['job']) ? '?job=' . (int)$_GET['job'] : ''));
}

$jobFilter = (int)($_GET['job'] ?? 0);
$stFilter = in_array($_GET['status'] ?? '', $statuses, true) ? $_GET['status'] : '';
$edit = null;
if (isset($_GET['edit'])) { $s = $pdo->prepare('SELECT * FROM job_opening WHERE job_id=?'); $s->execute([(int)$_GET['edit']]); $edit = $s->fetch(); }

$jobs = $pdo->query("SELECT j.*, d.dept_name, COUNT(a.app_id) apps, SUM(a.status IN ('Selected','Hired')) selected
    FROM job_opening j LEFT JOIN department d USING (dept_id) LEFT JOIN applicant a USING (job_id) GROUP BY j.job_id ORDER BY j.status DESC, j.created_at DESC")->fetchAll();
$sql = 'SELECT a.*, j.title FROM applicant a JOIN job_opening j USING (job_id) WHERE 1';
$params = [];
if ($jobFilter) { $sql .= ' AND a.job_id = ?'; $params[] = $jobFilter; }
if ($stFilter)  { $sql .= ' AND a.status = ?'; $params[] = $stFilter; }
$ap = $pdo->prepare($sql . ' ORDER BY a.applied_on DESC'); $ap->execute($params);
$applicants = $ap->fetchAll();
$pipeline = $pdo->query('SELECT status, COUNT(*) FROM applicant GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
$departments = $pdo->query('SELECT * FROM department ORDER BY dept_name')->fetchAll();

$pageTitle = 'Recruitment';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
    <div><h3 class="page-title mb-0">Recruitment</h3><small class="text-muted">Post jobs, track applicants and hire</small></div>
    <a href="careers.php" target="_blank" class="btn btn-outline-primary"><i class="bi bi-box-arrow-up-right"></i> Public careers page</a>
</div>
<div class="pipeline mb-3">
    <?php foreach ($statuses as $s): ?>
        <a href="?status=<?= $s ?>" class="pipe-step <?= $stFilter === $s ? 'active' : '' ?>"><div class="fs-4 fw-bold"><?= (int)($pipeline[$s] ?? 0) ?></div><div class="small"><?= $s ?></div></a>
    <?php endforeach; ?>
</div>
<div class="row g-3">
    <div class="col-xl-4">
        <form method="post" class="card p-3 mb-3">
            <?= csrf_field() ?><input type="hidden" name="action" value="save_job"><input type="hidden" name="job_id" value="<?= e($edit['job_id'] ?? '') ?>">
            <h6 class="section-label"><?= $edit ? 'Edit' : 'New' ?> Job Opening</h6>
            <div class="mb-2"><input name="title" class="form-control" placeholder="Job title *" value="<?= e($edit['title'] ?? '') ?>" required></div>
            <div class="row g-2 mb-2">
                <div class="col-6"><select name="dept_id" class="form-select"><option value="">Department</option>
                    <?php foreach ($departments as $d): ?><option value="<?= $d['dept_id'] ?>" <?= ($edit['dept_id'] ?? '') == $d['dept_id'] ? 'selected' : '' ?>><?= e($d['dept_name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-6"><select name="job_type" class="form-select"><?php foreach (['Full-time','Part-time','Internship'] as $t): ?><option <?= ($edit['job_type'] ?? '') === $t ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></div>
                <div class="col-8"><input name="location" class="form-control" placeholder="Location" value="<?= e($edit['location'] ?? '') ?>"></div>
                <div class="col-4"><input type="number" name="vacancies" min="1" class="form-control" title="Vacancies" value="<?= e($edit['vacancies'] ?? 1) ?>"></div>
            </div>
            <div class="mb-2"><textarea name="description" class="form-control" rows="3" placeholder="Description / requirements"><?= e($edit['description'] ?? '') ?></textarea></div>
            <div><button class="btn btn-primary btn-sm"><i class="bi bi-save"></i> <?= $edit ? 'Update' : 'Publish' ?></button>
                <?php if ($edit): ?><a href="recruitment.php" class="btn btn-sm btn-outline-secondary">Cancel</a><?php endif; ?></div>
        </form>
        <div class="card p-0">
            <div class="p-3 border-bottom fw-semibold d-flex justify-content-between">Job Openings <?php if ($jobFilter): ?><a href="recruitment.php" class="small fw-normal">Show all</a><?php endif; ?></div>
            <?php foreach ($jobs as $j): ?>
                <div class="p-3 border-bottom <?= $jobFilter == $j['job_id'] ? 'bg-primary-subtle' : '' ?>">
                    <div class="d-flex justify-content-between"><a href="?job=<?= $j['job_id'] ?>" class="fw-semibold text-decoration-none"><?= e($j['title']) ?></a><?= badge($j['status']) ?></div>
                    <div class="small text-muted"><?= e($j['dept_name'] ?? '—') ?> · <?= e($j['job_type']) ?> · <?= e($j['location']) ?> · <?= (int)$j['vacancies'] ?> post(s)</div>
                    <div class="small mt-1"><i class="bi bi-people"></i> <?= (int)$j['apps'] ?> applicant(s) · <?= (int)$j['selected'] ?> selected</div>
                    <div class="mt-2 d-flex gap-1">
                        <a href="?edit=<?= $j['job_id'] ?>" class="btn btn-sm btn-light"><i class="bi bi-pencil"></i></a>
                        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_job"><input type="hidden" name="job_id" value="<?= $j['job_id'] ?>">
                            <button class="btn btn-sm btn-light"><?= $j['status'] === 'Open' ? 'Close' : 'Reopen' ?></button></form>
                        <form method="post" data-confirm="Delete this job and all its applicants?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_job"><input type="hidden" name="job_id" value="<?= $j['job_id'] ?>">
                            <button class="btn btn-sm btn-light text-danger"><i class="bi bi-trash"></i></button></form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="col-xl-8">
        <div class="card p-0">
            <div class="p-3 border-bottom fw-semibold">Applicants <?= $jobFilter || $stFilter ? '<span class="text-muted fw-normal small">(filtered)</span>' : '' ?></div>
            <div class="table-responsive"><table class="table align-middle mb-0">
                <thead><tr><th>Candidate</th><th>Job</th><th>Resume</th><th>Status / Interview</th><th></th></tr></thead>
                <tbody>
                <?php if (!$applicants): ?><tr><td colspan="5" class="text-center text-muted py-4">No applicants.</td></tr><?php endif; ?>
                <?php foreach ($applicants as $x): ?>
                    <tr>
                        <td><div class="fw-medium"><?= e($x['full_name']) ?></div><div class="small text-muted"><?= e($x['email']) ?> · <?= e($x['phone']) ?></div>
                            <?php if ($x['cover_note']): ?><div class="small fst-italic text-muted">“<?= e($x['cover_note']) ?>”</div><?php endif; ?>
                            <div class="small text-muted">Applied <?= date('d M Y', strtotime($x['applied_on'])) ?></div></td>
                        <td class="small"><?= e($x['title']) ?></td>
                        <td><?= $x['resume'] ? '<a href="resume.php?id=' . $x['app_id'] . '" target="_blank" class="btn btn-sm btn-outline-danger"><i class="bi bi-file-earmark-pdf"></i></a>' : '<span class="text-muted small">—</span>' ?></td>
                        <td style="min-width:230px">
                            <form method="post" class="d-flex flex-column gap-1"><?= csrf_field() ?><input type="hidden" name="action" value="update_app"><input type="hidden" name="app_id" value="<?= $x['app_id'] ?>">
                                <div class="d-flex gap-1"><select name="status" class="form-select form-select-sm"><?php foreach ($statuses as $s): ?><option <?= $x['status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select>
                                    <button class="btn btn-sm btn-primary"><i class="bi bi-check-lg"></i></button></div>
                                <input type="datetime-local" name="interview_date" class="form-control form-control-sm" value="<?= $x['interview_date'] ? date('Y-m-d\TH:i', strtotime($x['interview_date'])) : '' ?>" title="Interview date">
                            </form>
                        </td>
                        <td class="text-nowrap">
                            <?php if ($x['status'] === 'Selected'): ?><a href="employee_form.php?from_applicant=<?= $x['app_id'] ?>" class="btn btn-sm btn-success" title="Create employee record"><i class="bi bi-person-check"></i> Hire</a><?php endif; ?>
                            <form method="post" class="d-inline" data-confirm="Delete this applicant?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_app"><input type="hidden" name="app_id" value="<?= $x['app_id'] ?>">
                                <button class="btn btn-sm btn-light text-danger"><i class="bi bi-trash"></i></button></form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody></table></div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
