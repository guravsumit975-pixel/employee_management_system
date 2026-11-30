<?php
/** My Profile + Change Password (both admins and employees) */
$anyRole = true;
require_once __DIR__ . '/includes/functions.php';
require_any();

if (is_admin()) {
    $st = $pdo->prepare('SELECT * FROM admin WHERE admin_id = ?'); $st->execute([$_SESSION['admin_id']]);
} else {
    $st = $pdo->prepare('SELECT e.*, d.dept_name FROM employee e LEFT JOIN department d USING (dept_id) WHERE emp_id = ?'); $st->execute([current_emp_id()]);
}
$me = $st->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (($_POST['action'] ?? '') === 'password') {
        $cur = $_POST['current'] ?? ''; $new = $_POST['new'] ?? ''; $conf = $_POST['confirm'] ?? '';
        if (!password_verify($cur, $me['password'] ?? '')) flash('danger', 'Current password is incorrect.');
        elseif (strlen($new) < 6) flash('danger', 'New password must be at least 6 characters.');
        elseif ($new !== $conf) flash('danger', 'New password and confirmation do not match.');
        else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            if (is_admin()) $pdo->prepare('UPDATE admin SET password=? WHERE admin_id=?')->execute([$hash, $me['admin_id']]);
            else $pdo->prepare('UPDATE employee SET password=? WHERE emp_id=?')->execute([$hash, $me['emp_id']]);
            log_activity('Password changed', 'Changed own password');
            flash('success', 'Password changed successfully.');
        }
    } else {
        if (is_admin()) {
            $name = trim($_POST['full_name'] ?? ''); $user = trim($_POST['username'] ?? ''); $email = trim($_POST['email'] ?? '');
            if ($name === '' || $user === '') flash('danger', 'Name and username are required.');
            elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) flash('danger', 'Enter a valid email.');
            else {
                try {
                    $pdo->prepare('UPDATE admin SET full_name=?, username=?, email=? WHERE admin_id=?')->execute([$name, $user, $email ?: null, $me['admin_id']]);
                    $_SESSION['user_name'] = $name;
                    log_activity('Profile updated', 'Admin profile updated');
                    flash('success', 'Profile updated.');
                } catch (PDOException $ex) { flash('danger', 'That username is already taken.'); }
            }
        } else {
            $phone = trim($_POST['phone'] ?? ''); $addr = trim($_POST['address'] ?? '');
            if (!preg_match('/^[0-9]{10}$/', $phone)) flash('danger', 'Phone must be a 10-digit number.');
            else {
                $photo = $me['photo'];
                [$newPhoto, $err] = save_photo($_FILES['photo'] ?? []);
                if ($err) flash('danger', $err);
                else {
                    if ($newPhoto) { delete_photo($photo); $photo = $newPhoto; $_SESSION['photo'] = $photo; }
                    $pdo->prepare('UPDATE employee SET phone=?, address=?, photo=? WHERE emp_id=?')->execute([$phone, $addr, $photo, $me['emp_id']]);
                    log_activity('Profile updated', 'Employee updated contact details');
                    flash('success', 'Profile updated.');
                }
            }
        }
    }
    redirect('profile.php');
}

$pageTitle = 'My Profile';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head"><div><h3 class="page-title mb-0">My Profile</h3><small class="text-muted">Update your details and password</small></div></div>
<div class="row g-3">
    <div class="col-lg-7">
        <form method="post" enctype="multipart/form-data" class="card p-4 h-100">
            <?= csrf_field() ?><input type="hidden" name="action" value="profile">
            <h6 class="section-label">Profile</h6>
            <?php if (is_admin()): ?>
                <div class="mb-3"><label class="form-label">Full Name</label><input name="full_name" class="form-control" value="<?= e($me['full_name']) ?>" required></div>
                <div class="mb-3"><label class="form-label">Username</label><input name="username" class="form-control" value="<?= e($me['username']) ?>" required></div>
                <div class="mb-3"><label class="form-label">Email (receives admin email notifications)</label><input type="email" name="email" class="form-control" value="<?= e($me['email']) ?>"></div>
                <p class="small text-muted">Role: <?= e($me['role']) ?> · Last login: <?= $me['last_login'] ? date('d M Y, h:i A', strtotime($me['last_login'])) : '—' ?></p>
            <?php else: ?>
                <div class="d-flex align-items-center gap-3 mb-3">
                    <div id="photoPreview"><?= avatar($me, 80) ?></div>
                    <div><div class="fw-semibold"><?= e($me['first_name'] . ' ' . $me['last_name']) ?></div>
                        <div class="small text-muted"><?= e($me['emp_code']) ?> · <?= e($me['designation']) ?> · <?= e($me['dept_name']) ?></div>
                        <input type="file" name="photo" id="photoInput" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm mt-2" style="max-width:260px"></div>
                </div>
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">Email</label><input class="form-control" value="<?= e($me['email']) ?>" disabled></div>
                    <div class="col-md-6"><label class="form-label">Phone</label><input name="phone" class="form-control" maxlength="10" value="<?= e($me['phone']) ?>" required></div>
                    <div class="col-12"><label class="form-label">Address</label><input name="address" class="form-control" value="<?= e($me['address']) ?>"></div>
                </div>
                <p class="small text-muted mt-2 mb-0">Contact HR to change your name, email, department or salary.</p>
            <?php endif; ?>
            <div class="mt-3"><button class="btn btn-primary"><i class="bi bi-save"></i> Save Profile</button></div>
        </form>
    </div>
    <div class="col-lg-5" id="password">
        <form method="post" class="card p-4 h-100">
            <?= csrf_field() ?><input type="hidden" name="action" value="password">
            <h6 class="section-label">Change Password</h6>
            <div class="mb-3"><label class="form-label">Current Password</label><input type="password" name="current" class="form-control" required></div>
            <div class="mb-3"><label class="form-label">New Password</label><input type="password" name="new" class="form-control" minlength="6" required></div>
            <div class="mb-3"><label class="form-label">Confirm New Password</label><input type="password" name="confirm" class="form-control" minlength="6" required></div>
            <div><button class="btn btn-primary"><i class="bi bi-key"></i> Change Password</button></div>
        </form>
    </div>
</div>
<script>
const pi = document.getElementById('photoInput');
if (pi) pi.addEventListener('change', e => { const f = e.target.files[0]; if (!f) return;
    const r = new FileReader(); r.onload = ev => document.getElementById('photoPreview').innerHTML = '<img src="' + ev.target.result + '" class="avatar" style="width:80px;height:80px">'; r.readAsDataURL(f); });
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
