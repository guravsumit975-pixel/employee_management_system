<?php
/** Public careers page – anyone can view open jobs and apply with a PDF resume (no login). */
require_once __DIR__ . '/includes/functions.php';

$jobs = $pdo->query("SELECT j.*, d.dept_name FROM job_opening j LEFT JOIN department d USING (dept_id) WHERE j.status='Open' ORDER BY j.created_at DESC")->fetchAll();
$applyId = (int)($_GET['apply'] ?? $_POST['job_id'] ?? 0);
$errors = []; $done = false; $form = ['full_name' => '', 'email' => '', 'phone' => '', 'cover_note' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($form as $k => $v) $form[$k] = trim($_POST[$k] ?? '');
    $job = array_values(array_filter($jobs, fn($j) => (int)$j['job_id'] === $applyId))[0] ?? null;
    if (!$job) $errors[] = 'This job is no longer open.';
    if ($form['full_name'] === '') $errors[] = 'Name is required.';
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email.';
    if (!preg_match('/^[0-9]{10}$/', $form['phone'])) $errors[] = 'Phone must be a 10-digit number.';
    if (!empty($_POST['website'])) $errors[] = 'Spam detected.';           // honeypot field, invisible to humans
    if (!$errors) {
        $dup = $pdo->prepare('SELECT COUNT(*) FROM applicant WHERE job_id=? AND email=?');
        $dup->execute([$applyId, $form['email']]);
        if ($dup->fetchColumn()) $errors[] = 'You have already applied for this job.';
    }
    if (!$errors) {
        [$resume, $err] = save_resume($_FILES['resume'] ?? []);
        if ($err) $errors[] = $err;
        elseif (!$resume) $errors[] = 'Please attach your resume (PDF).';
    }
    if (!$errors) {
        $pdo->prepare('INSERT INTO applicant (job_id, full_name, email, phone, resume, cover_note) VALUES (?,?,?,?,?,?)')
            ->execute([$applyId, $form['full_name'], $form['email'], $form['phone'], $resume, mb_substr($form['cover_note'], 0, 500)]);
        log_activity('Job application', $form['full_name'] . ' applied for ' . $job['title']);
        notify(null, $form['full_name'] . ' applied for ' . $job['title'], 'recruitment.php?job=' . $applyId);
        $done = $job['title'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Careers | <?= e(COMPANY_NAME) ?></title>
    <script>document.documentElement.dataset.bsTheme = (localStorage.getItem('ems-theme') || 'light');</script>
    <link rel="icon" href="assets/icons/icon-192.png">
    <link href="assets/vendor/inter/inter.css" rel="stylesheet">
    <link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
<div class="careers-hero text-white">
    <div class="container py-5">
        <a href="index.php" class="text-white-50 small text-decoration-none"><i class="bi bi-arrow-left"></i> Staff login</a>
        <div class="d-flex align-items-center gap-3 mt-3"><div class="brand-logo"><i class="bi bi-buildings-fill"></i></div><h1 class="fw-bold mb-0">Careers at <?= e(COMPANY_NAME) ?></h1></div>
        <p class="opacity-75 mt-2 mb-0">Join our team. <?= count($jobs) ?> open position(s).</p>
    </div>
</div>
<div class="container py-4" style="max-width:960px">
    <?php if ($done): ?>
        <div class="alert alert-success"><i class="bi bi-check-circle"></i> Thank you! Your application for <strong><?= e($done) ?></strong> has been received. We will contact you by email.</div>
    <?php endif; ?>
    <?php if (!$jobs): ?><div class="card p-5 text-center text-muted">No open positions right now. Please check back later.</div><?php endif; ?>
    <?php foreach ($jobs as $j): $open = $applyId === (int)$j['job_id'] && !$done; ?>
        <div class="card p-4 mb-3">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                <div><h5 class="fw-bold mb-1"><?= e($j['title']) ?></h5>
                    <div class="small text-muted"><i class="bi bi-diagram-3"></i> <?= e($j['dept_name'] ?? 'General') ?> &nbsp; <i class="bi bi-geo-alt"></i> <?= e($j['location']) ?> &nbsp; <i class="bi bi-clock"></i> <?= e($j['job_type']) ?> &nbsp; <i class="bi bi-people"></i> <?= (int)$j['vacancies'] ?> opening(s)</div></div>
                <?php if (!$open): ?><a href="?apply=<?= $j['job_id'] ?>#apply" class="btn btn-primary">Apply now</a><?php endif; ?>
            </div>
            <p class="mt-3 mb-0"><?= nl2br(e($j['description'])) ?></p>
            <?php if ($open): ?>
                <hr id="apply">
                <?php if ($errors): ?><div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
                <form method="post" enctype="multipart/form-data" class="row g-3">
                    <?= csrf_field() ?><input type="hidden" name="job_id" value="<?= $j['job_id'] ?>">
                    <input type="text" name="website" class="d-none" tabindex="-1" autocomplete="off">
                    <div class="col-md-6"><label class="form-label">Full Name *</label><input name="full_name" class="form-control" value="<?= e($form['full_name']) ?>" required></div>
                    <div class="col-md-6"><label class="form-label">Email *</label><input type="email" name="email" class="form-control" value="<?= e($form['email']) ?>" required></div>
                    <div class="col-md-6"><label class="form-label">Phone *</label><input name="phone" class="form-control" maxlength="10" pattern="[0-9]{10}" value="<?= e($form['phone']) ?>" required></div>
                    <div class="col-md-6"><label class="form-label">Resume (PDF, max 2 MB) *</label><input type="file" name="resume" accept="application/pdf" class="form-control" required></div>
                    <div class="col-12"><label class="form-label">Why are you a good fit?</label><textarea name="cover_note" class="form-control" rows="3" maxlength="500"><?= e($form['cover_note']) ?></textarea></div>
                    <div class="col-12"><button class="btn btn-primary"><i class="bi bi-send"></i> Submit Application</button> <a href="careers.php" class="btn btn-outline-secondary">Cancel</a></div>
                </form>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>
</body>
</html>
