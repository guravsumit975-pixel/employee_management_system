<?php
/**
 * Shared page layout.
 * Before including, a page may set:
 *   $portal  = true  -> employee-portal page (employees only)
 *   $anyRole = true  -> page open to both admins and employees
 *   (default)        -> admin-only page
 */
require_once __DIR__ . '/functions.php';
if (!empty($anyRole))     require_any();
elseif (!empty($portal))  require_employee();
else                      require_admin();

$current = basename($_SERVER['PHP_SELF']);
if (is_admin()) {
    $nav = [
        'Main' => [
            'dashboard.php'   => ['grid-1x2-fill', 'Dashboard'],
            'employees.php'   => ['people-fill', 'Employees'],
            'departments.php' => ['diagram-3-fill', 'Departments'],
            'recruitment.php' => ['briefcase-fill', 'Recruitment'],
        ],
        'HR Operations' => [
            'attendance.php'  => ['calendar-check-fill', 'Attendance'],
            'salary.php'      => ['cash-stack', 'Salary'],
            'leaves.php'      => ['envelope-paper-fill', 'Leave'],
            'performance.php' => ['star-fill', 'Performance'],
            'calendar.php'    => ['calendar3', 'Calendar'],
        ],
        'Smart Attendance' => [
            'qr_attendance.php'   => ['qr-code-scan', 'QR Scan'],
            'face_attendance.php' => ['person-bounding-box', 'Face Recognition'],
        ],
        'Analytics' => [
            'reports.php'  => ['file-earmark-bar-graph-fill', 'Reports'],
            'activity.php' => ['clock-history', 'Activity Log'],
        ],
    ];
    $activeMap = ['employee_form.php' => 'employees.php', 'employee_view.php' => 'employees.php',
                  'id_card.php' => 'employees.php', 'payslip.php' => 'salary.php'];
} else {
    $nav = [
        'My Workspace' => [
            'my_dashboard.php'  => ['grid-1x2-fill', 'Dashboard'],
            'my_attendance.php' => ['calendar-check-fill', 'My Attendance'],
            'my_leaves.php'     => ['envelope-paper-fill', 'My Leave'],
            'my_payslips.php'   => ['receipt', 'My Payslips'],
            'calendar.php'      => ['calendar3', 'Holiday Calendar'],
        ],
        'Account' => [
            'id_card.php' => ['person-vcard-fill', 'My ID Card'],
            'profile.php' => ['person-gear', 'My Profile'],
        ],
    ];
    $activeMap = ['payslip.php' => 'my_payslips.php'];
}
$activePage = $activeMap[$current] ?? $current;
$pendingLeaves = is_admin() ? (int)$pdo->query("SELECT COUNT(*) FROM leave_request WHERE status='Pending'")->fetchColumn() : 0;
$unread = unread_notifications();
$userInitials = strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(explode(' ', $_SESSION['user_name']), 0, 2))));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle ?? 'EMS') ?> | <?= e(APP_NAME) ?></title>
    <script>document.documentElement.dataset.bsTheme = (localStorage.getItem('ems-theme') || 'light');</script>
    <link rel="manifest" href="manifest.webmanifest">
    <meta name="theme-color" content="#4f46e5">
    <link rel="icon" href="assets/icons/icon-192.png">
    <link rel="apple-touch-icon" href="assets/icons/icon-192.png">
    <link href="assets/vendor/inter/inter.css" rel="stylesheet">
    <link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
<div class="app">
    <aside class="offcanvas-lg offcanvas-start sidebar d-print-none" id="sidebar" tabindex="-1">
        <div class="brand">
            <div class="brand-logo"><i class="bi bi-buildings-fill"></i></div>
            <div><div class="brand-name">EMS</div><div class="brand-sub"><?= is_admin() ? 'Admin Panel' : 'Employee Portal' ?></div></div>
            <button class="btn-close btn-close-white ms-auto d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#sidebar"></button>
        </div>
        <nav class="side-nav">
            <?php foreach ($nav as $group => $items): ?>
                <div class="nav-group"><?= $group ?></div>
                <?php foreach ($items as $file => [$icon, $label]): ?>
                    <a class="side-link <?= $activePage === $file ? 'active' : '' ?>" href="<?= $file ?>">
                        <i class="bi bi-<?= $icon ?>"></i><span><?= $label ?></span>
                        <?php if ($file === 'leaves.php' && $pendingLeaves): ?><span class="badge rounded-pill bg-warning text-dark ms-auto"><?= $pendingLeaves ?></span><?php endif; ?>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </nav>
        <div class="side-footer">
            <a href="logout.php" class="side-link"><i class="bi bi-box-arrow-left"></i><span>Logout</span></a>
        </div>
    </aside>

    <div class="main-wrap">
        <header class="topbar d-print-none">
            <button class="btn btn-light d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#sidebar"><i class="bi bi-list fs-5"></i></button>
            <div class="d-none d-md-block">
                <div class="fw-semibold"><?= e($pageTitle ?? '') ?></div>
                <small class="text-muted"><?= date('l, d F Y') ?></small>
            </div>
            <?php if (is_admin()): ?>
            <form action="employees.php" class="top-search ms-auto d-none d-sm-block">
                <i class="bi bi-search"></i><input name="q" class="form-control" placeholder="Search employees…">
            </form>
            <?php else: ?><div class="ms-auto"></div><?php endif; ?>
            <button type="button" class="icon-btn border-0" id="themeToggle" title="Toggle dark mode"><i class="bi bi-moon-stars"></i></button>
            <a href="notifications.php" class="icon-btn position-relative" title="Notifications">
                <i class="bi bi-bell"></i>
                <?php if ($unread): ?><span class="notif-count"><?= $unread > 9 ? '9+' : $unread ?></span><?php endif; ?>
            </a>
            <div class="dropdown">
                <a href="#" class="user-chip" data-bs-toggle="dropdown">
                    <?php if (is_employee()): ?>
                        <?= avatar(['name' => $_SESSION['user_name'], 'photo' => $_SESSION['photo'] ?? null], 36) ?>
                    <?php else: ?>
                        <span class="avatar avatar-initials" style="width:36px;height:36px;font-size:14px;background:#4f46e5"><?= e($userInitials) ?></span>
                    <?php endif; ?>
                    <span class="d-none d-md-block lh-sm"><span class="d-block fw-medium small"><?= e($_SESSION['user_name']) ?></span>
                        <small class="text-muted"><?= e($_SESSION['role'] ?? '') ?></small></span>
                    <i class="bi bi-chevron-down small text-muted"></i>
                </a>
                <ul class="dropdown-menu dropdown-menu-end shadow border-0">
                    <li><a class="dropdown-item" href="profile.php"><i class="bi bi-person-gear me-2"></i>My Profile</a></li>
                    <li><a class="dropdown-item" href="profile.php#password"><i class="bi bi-key me-2"></i>Change Password</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                </ul>
            </div>
        </header>
        <main class="content">
            <?= show_flash() ?>
