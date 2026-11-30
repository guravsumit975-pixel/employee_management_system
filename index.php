<?php
/** Login Module – Admin and Employee (self-service) login */
require_once __DIR__ . '/includes/functions.php';
if (is_logged_in()) redirect(home_url());

$error = '';
$type = ($_POST['login_type'] ?? $_GET['as'] ?? 'admin') === 'employee' ? 'employee' : 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    // Simple brute-force protection: 5 failed attempts -> wait 2 minutes
    $_SESSION['fails'] = array_filter($_SESSION['fails'] ?? [], fn($t) => $t > time() - 120);
    if (count($_SESSION['fails']) >= 5) {
        $error = 'Too many failed attempts. Please wait 2 minutes and try again.';
    } elseif ($type === 'admin') {
        $stmt = $pdo->prepare('SELECT * FROM admin WHERE username = ?');
        $stmt->execute([$username]);
        $u = $stmt->fetch();
        if ($u && password_verify($password, $u['password'])) {
            session_regenerate_id(true);
            $_SESSION = ['user_type' => 'admin', 'admin_id' => $u['admin_id'], 'user_name' => $u['full_name'],
                         'role' => $u['role'], 'csrf' => bin2hex(random_bytes(32))];
            $pdo->prepare('UPDATE admin SET last_login = NOW() WHERE admin_id = ?')->execute([$u['admin_id']]);
            log_activity('Login', 'Admin logged in');
            redirect('dashboard.php');
        }
    } else {
        $stmt = $pdo->prepare("SELECT * FROM employee WHERE (emp_code = ? OR email = ?) AND status = 'Active'");
        $stmt->execute([$username, $username]);
        $u = $stmt->fetch();
        if ($u && $u['password'] && password_verify($password, $u['password'])) {
            session_regenerate_id(true);
            $_SESSION = ['user_type' => 'employee', 'emp_id' => $u['emp_id'], 'user_name' => $u['first_name'] . ' ' . $u['last_name'],
                         'role' => $u['designation'], 'photo' => $u['photo'], 'csrf' => bin2hex(random_bytes(32))];
            $pdo->prepare('UPDATE employee SET last_login = NOW() WHERE emp_id = ?')->execute([$u['emp_id']]);
            log_activity('Login', 'Employee ' . $u['emp_code'] . ' logged in');
            redirect('my_dashboard.php');
        }
    }
    if (!$error) {
        $_SESSION['fails'][] = time();
        $error = 'Invalid ' . ($type === 'admin' ? 'username' : 'employee code / email') . ' or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login | <?= e(APP_NAME) ?></title>
    <script>document.documentElement.dataset.bsTheme = (localStorage.getItem('ems-theme') || 'light');</script>
    <link rel="manifest" href="manifest.webmanifest">
    <meta name="theme-color" content="#4f46e5">
    <link rel="icon" href="assets/icons/icon-192.png">
    <link href="assets/vendor/inter/inter.css" rel="stylesheet">
    <link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
<div class="login-page">
    <div class="login-art d-none d-lg-flex">
        <div style="position:relative;z-index:1;max-width:460px">
            <div class="brand-logo mb-4" style="width:56px;height:56px;font-size:1.7rem"><i class="bi bi-buildings-fill"></i></div>
            <h1 class="fw-bold mb-3"><?= e(APP_NAME) ?></h1>
            <p class="opacity-75 mb-4">One centralized place to manage employee records, attendance, payroll, leave and performance.</p>
            <div class="feature"><i class="bi bi-people-fill"></i> Employee records with photos &amp; ID cards</div>
            <div class="feature"><i class="bi bi-qr-code-scan"></i> QR &amp; face-recognition attendance</div>
            <div class="feature"><i class="bi bi-cash-stack"></i> Automatic payroll &amp; PDF payslips</div>
            <div class="feature"><i class="bi bi-person-badge"></i> Employee self-service portal</div>
            <a href="careers.php" class="btn btn-outline-light btn-sm mt-3 position-relative" style="z-index:1"><i class="bi bi-briefcase"></i> View job openings</a>
            <p class="small opacity-50 mt-5 mb-0">Dept. of Computer Science &amp; Engineering · DYP ATU, Talsande</p>
        </div>
    </div>
    <div class="login-form-side">
        <div style="width:100%;max-width:360px">
            <div class="d-lg-none text-center mb-4"><div class="brand-logo mx-auto mb-2"><i class="bi bi-buildings-fill"></i></div><h5 class="fw-bold"><?= e(APP_NAME) ?></h5></div>
            <h3 class="fw-bold mb-1">Welcome back 👋</h3>
            <p class="text-muted mb-3">Sign in to continue</p>
            <div class="nav nav-pills nav-fill login-tabs mb-4">
                <a class="nav-link <?= $type === 'admin' ? 'active' : '' ?>" href="?as=admin"><i class="bi bi-shield-lock"></i> Admin</a>
                <a class="nav-link <?= $type === 'employee' ? 'active' : '' ?>" href="?as=employee"><i class="bi bi-person-badge"></i> Employee</a>
            </div>
            <?php if ($error): ?><div class="alert alert-danger py-2"><i class="bi bi-exclamation-circle"></i> <?= e($error) ?></div><?php endif; ?>
            <form method="post" novalidate>
                <?= csrf_field() ?><input type="hidden" name="login_type" value="<?= $type ?>">
                <div class="mb-3">
                    <label class="form-label"><?= $type === 'admin' ? 'Username' : 'Employee Code or Email' ?></label>
                    <input name="username" class="form-control" placeholder="<?= $type === 'admin' ? 'Enter username' : 'e.g. EMP001' ?>" required autofocus value="<?= e($_POST['username'] ?? '') ?>">
                </div>
                <div class="mb-4">
                    <label class="form-label">Password</label>
                    <div class="position-relative">
                        <input type="password" name="password" id="pwd" class="form-control pe-5" placeholder="Enter password" required>
                        <button type="button" class="btn btn-sm position-absolute top-50 end-0 translate-middle-y me-1 text-muted" onclick="const p=document.getElementById('pwd');p.type=p.type==='password'?'text':'password';this.firstElementChild.classList.toggle('bi-eye');this.firstElementChild.classList.toggle('bi-eye-slash')"><i class="bi bi-eye"></i></button>
                    </div>
                </div>
                <button class="btn btn-primary w-100 py-2"><i class="bi bi-box-arrow-in-right"></i> Sign In</button>
            </form>
            <div class="alert alert-light border small mt-4 mb-0"><i class="bi bi-info-circle"></i> Demo:
                <?= $type === 'admin' ? '<strong>admin</strong> / <strong>admin123</strong>' : '<strong>EMP001</strong> / <strong>emp123</strong>' ?></div>
        </div>
    </div>
</div>
<script>
if ('serviceWorker' in navigator && (location.protocol === 'https:' || ['localhost','127.0.0.1'].includes(location.hostname)))
    navigator.serviceWorker.register('sw.js').catch(() => {});
</script>
</body>
</html>
