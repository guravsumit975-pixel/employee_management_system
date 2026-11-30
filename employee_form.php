<?php
/** Employee Registration (add) and Update Module */
require_once __DIR__ . '/includes/functions.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$emp = [
    'emp_code' => '', 'first_name' => '', 'last_name' => '', 'gender' => 'Male', 'dob' => '',
    'email' => '', 'phone' => '', 'address' => '', 'dept_id' => '', 'designation' => '',
    'date_joined' => date('Y-m-d'), 'basic_salary' => '', 'status' => 'Active', 'photo' => null,
];
if ($id) {
    $st = $pdo->prepare('SELECT * FROM employee WHERE emp_id = ?');
    $st->execute([$id]);
    $emp = $st->fetch() ?: redirect('employees.php');
} else {
    // Suggest next employee code
    $last = $pdo->query("SELECT MAX(CAST(SUBSTRING(emp_code,4) AS UNSIGNED)) FROM employee WHERE emp_code LIKE 'EMP%'")->fetchColumn();
    $emp['emp_code'] = sprintf('EMP%03d', (int)$last + 1);
}

// Hiring from Recruitment: prefill from a selected applicant
$fromApplicant = (int)($_GET['from_applicant'] ?? $_POST['from_applicant'] ?? 0);
if (!$id && $fromApplicant && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $a = $pdo->prepare('SELECT a.*, j.title, j.dept_id FROM applicant a JOIN job_opening j USING (job_id) WHERE app_id = ?');
    $a->execute([$fromApplicant]);
    if ($ap = $a->fetch()) {
        $parts = preg_split('/\s+/', trim($ap['full_name']), 2);
        $emp = array_merge($emp, ['first_name' => $parts[0], 'last_name' => $parts[1] ?? '', 'email' => $ap['email'],
            'phone' => $ap['phone'], 'dept_id' => $ap['dept_id'], 'designation' => $ap['title']]);
    }
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach (array_keys($emp) as $k) {
        if ($k !== 'photo' && array_key_exists($k, $_POST)) $emp[$k] = trim((string)$_POST[$k]);
    }
    // ---- Validation (Application Layer) ----
    foreach (['emp_code'=>'Employee code','first_name'=>'First name','last_name'=>'Last name','email'=>'Email',
              'phone'=>'Phone','designation'=>'Designation','date_joined'=>'Joining date'] as $f => $label) {
        if ($emp[$f] === '') $errors[] = "$label is required.";
    }
    if ($emp['email'] !== '' && !filter_var($emp['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';
    if ($emp['phone'] !== '' && !preg_match('/^[0-9]{10}$/', $emp['phone'])) $errors[] = 'Phone must be a 10-digit number.';
    if ($emp['basic_salary'] === '' || !is_numeric($emp['basic_salary']) || $emp['basic_salary'] < 0) $errors[] = 'Basic salary must be a positive number.';
    if (!in_array($emp['gender'], ['Male','Female','Other'], true)) $errors[] = 'Select a gender.';
    if (!in_array($emp['status'], ['Active','Inactive'], true)) $emp['status'] = 'Active';

    // Duplicate check
    $dup = $pdo->prepare('SELECT COUNT(*) FROM employee WHERE (emp_code = ? OR email = ?) AND emp_id <> ?');
    $dup->execute([$emp['emp_code'], $emp['email'], $id]);
    if ($dup->fetchColumn()) $errors[] = 'Employee code or email already exists.';

    // Photo upload (validated only when the rest of the form is valid, so the file isn't orphaned)
    $oldPhoto = $emp['photo'];
    if (!$errors) {
        [$newPhoto, $photoErr] = save_photo($_FILES['photo'] ?? []);
        if ($photoErr) $errors[] = $photoErr;
        elseif ($newPhoto) $emp['photo'] = $newPhoto;
        elseif (!empty($_POST['remove_photo'])) $emp['photo'] = null;
    }

    if (!$errors) {
        $data = [$emp['emp_code'], $emp['first_name'], $emp['last_name'], $emp['gender'], $emp['dob'] ?: null,
                 $emp['email'], $emp['phone'], $emp['address'], $emp['dept_id'] ?: null, $emp['designation'],
                 $emp['date_joined'], $emp['basic_salary'], $emp['photo'], $emp['status']];
        $portalPw = $_POST['portal_password'] ?? '';
        if ($id) {
            $data[] = $id;
            $pdo->prepare('UPDATE employee SET emp_code=?, first_name=?, last_name=?, gender=?, dob=?, email=?, phone=?,
                address=?, dept_id=?, designation=?, date_joined=?, basic_salary=?, photo=?, status=? WHERE emp_id=?')->execute($data);
            if ($oldPhoto !== $emp['photo']) delete_photo($oldPhoto);
            if ($portalPw !== '') $pdo->prepare('UPDATE employee SET password=? WHERE emp_id=?')->execute([password_hash($portalPw, PASSWORD_DEFAULT), $id]);
            log_activity('Employee updated', $emp['emp_code'] . ' - ' . $emp['first_name'] . ' ' . $emp['last_name']);
            flash('success', 'Employee updated successfully.' . ($portalPw !== '' ? ' Portal password changed.' : ''));
        } else {
            $data[] = password_hash($portalPw !== '' ? $portalPw : DEFAULT_EMP_PASSWORD, PASSWORD_DEFAULT);
            $data[] = bin2hex(random_bytes(8));
            $pdo->prepare('INSERT INTO employee (emp_code, first_name, last_name, gender, dob, email, phone, address,
                dept_id, designation, date_joined, basic_salary, photo, status, password, qr_token) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute($data);
            if ($fromApplicant) $pdo->prepare("UPDATE applicant SET status='Hired' WHERE app_id=?")->execute([$fromApplicant]);
            log_activity('Employee added', $emp['emp_code'] . ' - ' . $emp['first_name'] . ' ' . $emp['last_name']);
            flash('success', 'Employee registered. Portal login: ' . $emp['emp_code'] . ' / '
                . ($portalPw !== '' ? '(the password you set)' : DEFAULT_EMP_PASSWORD));
        }
        redirect('employees.php');
    }
}
$departments = $pdo->query('SELECT * FROM department ORDER BY dept_name')->fetchAll();
$pageTitle = $id ? 'Edit Employee' : 'Add Employee';
require __DIR__ . '/includes/header.php';
?>
<h3 class="page-title mb-3"><?= $pageTitle ?></h3>
<?php if ($errors): ?><div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="card p-4">
    <?= csrf_field() ?>
    <div class="d-flex align-items-center gap-4 mb-4 flex-wrap">
        <div class="photo-picker">
            <div id="photoPreview"><?= avatar($emp, 110) ?></div>
            <label for="photoInput" class="photo-btn" title="Upload photo"><i class="bi bi-camera-fill"></i></label>
        </div>
        <div>
            <h6 class="mb-1">Employee Photo</h6>
            <input type="file" name="photo" id="photoInput" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm" style="max-width:280px">
            <div class="form-text">JPG, PNG or WEBP · max 2 MB · resized to 400px</div>
            <?php if (!empty($emp['photo'])): ?>
                <div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="remove_photo" value="1" id="rmPhoto">
                    <label class="form-check-label small text-danger" for="rmPhoto">Remove current photo</label></div>
            <?php endif; ?>
        </div>
    </div>
    <h6 class="section-label">Personal Details</h6>
    <div class="row g-3 mb-3">
        <div class="col-md-3"><label class="form-label">Employee Code *</label><input name="emp_code" class="form-control" value="<?= e($emp['emp_code']) ?>" required></div>
        <div class="col-md-3"><label class="form-label">First Name *</label><input name="first_name" class="form-control" value="<?= e($emp['first_name']) ?>" required></div>
        <div class="col-md-3"><label class="form-label">Last Name *</label><input name="last_name" class="form-control" value="<?= e($emp['last_name']) ?>" required></div>
        <div class="col-md-3"><label class="form-label">Gender *</label><select name="gender" class="form-select">
            <?php foreach (['Male','Female','Other'] as $g): ?><option <?= $emp['gender'] === $g ? 'selected' : '' ?>><?= $g ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label">Date of Birth</label><input type="date" name="dob" class="form-control" value="<?= e($emp['dob']) ?>"></div>
        <div class="col-md-3"><label class="form-label">Email *</label><input type="email" name="email" class="form-control" value="<?= e($emp['email']) ?>" required></div>
        <div class="col-md-3"><label class="form-label">Phone *</label><input name="phone" class="form-control" maxlength="10" pattern="[0-9]{10}" value="<?= e($emp['phone']) ?>" required></div>
        <div class="col-md-3"><label class="form-label">Address</label><input name="address" class="form-control" value="<?= e($emp['address']) ?>"></div>
    </div>
    <h6 class="section-label">Job Details</h6>
    <div class="row g-3">
        <div class="col-md-3"><label class="form-label">Department</label><select name="dept_id" class="form-select"><option value="">— Select —</option>
            <?php foreach ($departments as $d): ?><option value="<?= $d['dept_id'] ?>" <?= $emp['dept_id'] == $d['dept_id'] ? 'selected' : '' ?>><?= e($d['dept_name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label">Designation *</label><input name="designation" class="form-control" value="<?= e($emp['designation']) ?>" required></div>
        <div class="col-md-2"><label class="form-label">Joining Date *</label><input type="date" name="date_joined" class="form-control" value="<?= e($emp['date_joined']) ?>" required></div>
        <div class="col-md-2"><label class="form-label">Basic Salary (₹) *</label><input type="number" step="0.01" min="0" name="basic_salary" class="form-control" value="<?= e($emp['basic_salary']) ?>" required></div>
        <div class="col-md-2"><label class="form-label">Status</label><select name="status" class="form-select">
            <?php foreach (['Active','Inactive'] as $s): ?><option <?= $emp['status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></div>
    </div>
    <h6 class="section-label mt-4">Employee Portal Login</h6>
    <div class="row g-3">
        <div class="col-md-4"><label class="form-label">Portal Password</label>
            <input type="text" name="portal_password" class="form-control" autocomplete="new-password" minlength="6"
                   placeholder="<?= $id ? 'Leave blank to keep current' : 'Leave blank for default: ' . DEFAULT_EMP_PASSWORD ?>"></div>
        <div class="col-md-8 small text-muted d-flex align-items-end">The employee logs in on the Employee tab with their code (<?= e($emp['emp_code']) ?>) or email.</div>
    </div>
    <input type="hidden" name="from_applicant" value="<?= $fromApplicant ?>">
    <div class="mt-4">
        <button class="btn btn-primary"><i class="bi bi-save"></i> <?= $id ? 'Update' : 'Save' ?></button>
        <a href="employees.php" class="btn btn-outline-secondary">Cancel</a>
    </div>
</form>
<script>
document.getElementById('photoInput').addEventListener('change', e => {
    const f = e.target.files[0]; if (!f) return;
    if (f.size > 2 * 1024 * 1024) { alert('Photo must be 2 MB or smaller.'); e.target.value = ''; return; }
    const r = new FileReader();
    r.onload = ev => document.getElementById('photoPreview').innerHTML =
        '<img src="' + ev.target.result + '" class="avatar" style="width:110px;height:110px">';
    r.readAsDataURL(f);
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
