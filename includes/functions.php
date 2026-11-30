<?php
/**
 * Application Layer helpers: session, roles/auth, CSRF, flash messages, escaping,
 * notifications, e-mail, activity log, payroll and leave calculations.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/mail.php';

function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function redirect(string $url): void { header("Location: $url"); exit; }

/* ---------------- Roles & authentication ----------------
 * $_SESSION['user_type'] = 'admin' | 'employee'
 */
function is_logged_in(): bool { return !empty($_SESSION['user_type']); }
function is_admin(): bool     { return ($_SESSION['user_type'] ?? '') === 'admin'; }
function is_employee(): bool  { return ($_SESSION['user_type'] ?? '') === 'employee'; }
function current_emp_id(): int { return is_employee() ? (int)$_SESSION['emp_id'] : 0; }
function home_url(): string   { return is_employee() ? 'my_dashboard.php' : 'dashboard.php'; }

/** Admin-only pages */
function require_admin(): void {
    if (!is_logged_in()) redirect('index.php');
    if (!is_admin()) { flash('warning', 'That page is for administrators only.'); redirect('my_dashboard.php'); }
}
/** Kept for older pages: same as require_admin() */
function require_login(): void { require_admin(); }
/** Employee portal pages */
function require_employee(): void {
    if (!is_logged_in()) redirect('index.php');
    if (!is_employee()) redirect('dashboard.php');
}
/** Pages both roles can open (calendar, profile, payslip, ID card, notifications) */
function require_any(): void { if (!is_logged_in()) redirect('index.php'); }

function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function show_flash(): string {
    $out = '';
    foreach ($_SESSION['flash'] ?? [] as [$type, $msg]) {
        $out .= '<div class="alert alert-' . e($type) . ' alert-dismissible fade show">' . e($msg)
              . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
    unset($_SESSION['flash']);
    return $out;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function verify_csrf(): void {
    $sent = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals($_SESSION['csrf'] ?? '', $sent)) {
        http_response_code(400); die('Invalid request token. Please go back and try again.');
    }
}

function money($n): string { return '₹' . number_format((float)$n, 2); }

function badge(string $status): string {
    $map = ['Active'=>'success','Inactive'=>'secondary','Present'=>'success','Absent'=>'danger',
            'Half Day'=>'warning','Leave'=>'info','Pending'=>'warning','Approved'=>'success',
            'Rejected'=>'danger','Paid'=>'success','Open'=>'success','Closed'=>'secondary',
            'Applied'=>'secondary','Shortlisted'=>'info','Interview'=>'primary','Selected'=>'success',
            'Hired'=>'dark','Manual'=>'light text-dark border','QR'=>'primary','Face'=>'info'];
    return '<span class="badge bg-' . ($map[$status] ?? 'secondary') . '">' . e($status) . '</span>';
}

/* ---------------- Employee photo helpers ---------------- */
const PHOTO_DIR = __DIR__ . '/../uploads/employees/';
const PHOTO_URL = 'uploads/employees/';

/** Round avatar: photo if uploaded, otherwise coloured initials. */
function avatar(array $emp, int $size = 40): string {
    $name = trim(($emp['first_name'] ?? '') . ' ' . ($emp['last_name'] ?? '')) ?: ($emp['name'] ?? $emp['full_name'] ?? '?');
    $style = "width:{$size}px;height:{$size}px;font-size:" . round($size * 0.4) . 'px';
    if (!empty($emp['photo']) && is_file(PHOTO_DIR . $emp['photo'])) {
        return '<img src="' . PHOTO_URL . e($emp['photo']) . '" class="avatar" style="' . $style . '" alt="' . e($name) . '">';
    }
    $parts = preg_split('/\s+/', $name);
    $initials = strtoupper(mb_substr($parts[0], 0, 1) . (count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));
    $colors = ['#6366f1','#0ea5e9','#10b981','#f59e0b','#ef4444','#8b5cf6','#ec4899','#14b8a6'];
    $bg = $colors[crc32($name) % count($colors)];
    return '<span class="avatar avatar-initials" style="' . $style . ";background:$bg\">" . e($initials) . '</span>';
}

/**
 * Validate & save an uploaded photo. Returns [newFileName|null, errorMessage|null].
 * Accepts JPG / PNG / WEBP up to 2 MB; image is re-encoded (strips any hidden code)
 * and resized to max 400x400.
 */
function save_photo(array $file): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [null, null];
    if ($file['error'] !== UPLOAD_ERR_OK)           return [null, 'Photo upload failed (error ' . $file['error'] . ').'];
    if ($file['size'] > 2 * 1024 * 1024)            return [null, 'Photo must be 2 MB or smaller.'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($allowed[$mime]))                     return [null, 'Photo must be a JPG, PNG or WEBP image.'];
    if (!is_dir(PHOTO_DIR)) mkdir(PHOTO_DIR, 0775, true);
    $name = 'emp_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];

    if (function_exists('imagecreatefromstring')) {
        $src = @imagecreatefromstring(file_get_contents($file['tmp_name']));
        if (!$src) return [null, 'The photo file is not a valid image.'];
        [$w, $h] = [imagesx($src), imagesy($src)];
        $scale = min(1, 400 / max($w, $h));
        $nw = (int)round($w * $scale); $nh = (int)round($h * $scale);
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false); imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $ok = match ($mime) {
            'image/png'  => imagepng($dst, PHOTO_DIR . $name, 6),
            'image/webp' => imagewebp($dst, PHOTO_DIR . $name, 85),
            default      => imagejpeg($dst, PHOTO_DIR . $name, 85),
        };
        imagedestroy($src); imagedestroy($dst);
        if (!$ok) return [null, 'Could not save the photo. Check folder permissions of uploads/employees.'];
    } elseif (!move_uploaded_file($file['tmp_name'], PHOTO_DIR . $name)) {
        return [null, 'Could not save the photo. Check folder permissions of uploads/employees.'];
    }
    return [$name, null];
}

function delete_photo(?string $name): void {
    if ($name && basename($name) === $name && is_file(PHOTO_DIR . $name)) @unlink(PHOTO_DIR . $name);
}

function all_employees(PDO $pdo, bool $activeOnly = true): array {
    $sql = "SELECT emp_id, emp_code, CONCAT(first_name,' ',last_name) AS name, basic_salary
            FROM employee" . ($activeOnly ? " WHERE status='Active'" : '') . " ORDER BY emp_code";
    return $pdo->query($sql)->fetchAll();
}


/* ---------------- Activity log ---------------- */
function log_activity(string $action, string $details = ''): void {
    global $pdo;
    $type = is_admin() ? 'Admin' : (is_employee() ? 'Employee' : 'Public');
    $name = $_SESSION['user_name'] ?? 'Guest';
    try {
        $pdo->prepare('INSERT INTO activity_log (user_type, user_name, action, details, ip_address) VALUES (?,?,?,?,?)')
            ->execute([$type, $name, $action, mb_substr($details, 0, 255), $_SERVER['REMOTE_ADDR'] ?? 'cli']);
    } catch (PDOException $e) { /* never block the main action because of logging */ }
}

/* ---------------- Notifications + e-mail ---------------- */
/** $empId = null sends to administrators. Also e-mails the employee when mail is enabled. */
function notify(?int $empId, string $message, string $link = '', ?string $emailSubject = null): void {
    global $pdo;
    $pdo->prepare('INSERT INTO notification (emp_id, message, link) VALUES (?,?,?)')->execute([$empId, $message, $link]);
    if ($emailSubject) {
        if ($empId) {
            $s = $pdo->prepare("SELECT email, CONCAT(first_name,' ',last_name) FROM employee WHERE emp_id=?");
            $s->execute([$empId]);
            [$to, $name] = $s->fetch(PDO::FETCH_NUM) ?: [null, null];
        } else {
            $to = $pdo->query("SELECT email FROM admin WHERE email IS NOT NULL ORDER BY admin_id LIMIT 1")->fetchColumn();
            $name = 'Admin';
        }
        if ($to) send_mail($to, $name, $emailSubject, '<p>Hello ' . e($name) . ',</p><p>' . e($message) . '</p><p>— ' . e(COMPANY_NAME) . '</p>');
    }
}

function unread_notifications(): int {
    global $pdo;
    $s = is_employee()
        ? $pdo->prepare('SELECT COUNT(*) FROM notification WHERE emp_id = ? AND is_read = 0')
        : $pdo->prepare('SELECT COUNT(*) FROM notification WHERE emp_id IS NULL AND is_read = 0 AND ? = 0');
    $s->execute([current_emp_id()]);
    return (int)$s->fetchColumn();
}

/** Sends mail through PHPMailer. Returns true on success; failures are logged, never fatal. */
function send_mail(string $to, string $toName, string $subject, string $html): bool {
    if (!MAIL_ENABLED) return false;
    require_once __DIR__ . '/../lib/PHPMailer/Exception.php';
    require_once __DIR__ . '/../lib/PHPMailer/PHPMailer.php';
    require_once __DIR__ . '/../lib/PHPMailer/SMTP.php';
    $m = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $m->isSMTP();
        $m->Host = MAIL_HOST; $m->Port = MAIL_PORT; $m->SMTPAuth = true;
        $m->Username = MAIL_USERNAME; $m->Password = MAIL_PASSWORD;
        $m->SMTPSecure = MAIL_PORT == 465 ? 'ssl' : 'tls';
        $m->CharSet = 'UTF-8';
        $m->setFrom(MAIL_FROM, MAIL_FROM_NAME);
        $m->addAddress($to, $toName);
        $m->isHTML(true);
        $m->Subject = $subject;
        $m->Body = '<div style="font-family:Arial,sans-serif;font-size:14px">' . $html . '</div>';
        $m->AltBody = strip_tags($html);
        $m->send();
        return true;
    } catch (Throwable $ex) {
        log_activity('Mail failed', $to . ': ' . $m->ErrorInfo);
        return false;
    }
}

/* ---------------- Payroll: working days & loss of pay ---------------- */
function working_days(PDO $pdo, string $month): int {
    $hol = $pdo->prepare("SELECT holiday_date FROM holiday WHERE DATE_FORMAT(holiday_date,'%Y-%m') = ?");
    $hol->execute([$month]);
    $holidays = array_flip($hol->fetchAll(PDO::FETCH_COLUMN));
    $days = 0;
    $d = new DateTime("$month-01"); $end = (clone $d)->modify('last day of this month');
    for (; $d <= $end; $d->modify('+1 day')) {
        if (!in_array((int)$d->format('w'), WEEKLY_OFF, true) && !isset($holidays[$d->format('Y-m-d')])) $days++;
    }
    return $days;
}

/** Loss-of-pay days = Absent + ½ × Half Day + approved Unpaid leave days (working days only). */
function lop_days(PDO $pdo, int $empId, string $month): float {
    $s = $pdo->prepare("SELECT SUM(status='Absent') + 0.5 * SUM(status='Half Day') FROM attendance
                        WHERE emp_id = ? AND DATE_FORMAT(att_date,'%Y-%m') = ?");
    $s->execute([$empId, $month]);
    $lop = (float)$s->fetchColumn();
    // Unpaid leave days not already marked Absent/Half Day in attendance
    $l = $pdo->prepare("SELECT from_date, to_date FROM leave_request WHERE emp_id = ? AND status='Approved' AND leave_type='Unpaid'
                        AND from_date <= LAST_DAY(?) AND to_date >= ?");
    $l->execute([$empId, "$month-01", "$month-01"]);
    $marked = $pdo->prepare("SELECT COUNT(*) FROM attendance WHERE emp_id=? AND att_date=? AND status IN ('Absent','Half Day')");
    foreach ($l->fetchAll() as $lv) {
        $d = new DateTime(max($lv['from_date'], "$month-01"));
        $end = new DateTime(min($lv['to_date'], date('Y-m-t', strtotime("$month-01"))));
        for (; $d <= $end; $d->modify('+1 day')) {
            if (in_array((int)$d->format('w'), WEEKLY_OFF, true)) continue;
            $marked->execute([$empId, $d->format('Y-m-d')]);
            if (!$marked->fetchColumn()) $lop += 1;
        }
    }
    return $lop;
}

/* ---------------- Leave balance ---------------- */
/** Returns ['Casual' => ['quota'=>12,'used'=>2,'pending'=>1,'left'=>9], ...] for the given year. */
function leave_balance(PDO $pdo, int $empId, ?int $year = null): array {
    $year = $year ?: (int)date('Y');
    $s = $pdo->prepare("SELECT leave_type, status, SUM(DATEDIFF(to_date, from_date) + 1) days FROM leave_request
                        WHERE emp_id = ? AND YEAR(from_date) = ? AND status IN ('Approved','Pending') GROUP BY leave_type, status");
    $s->execute([$empId, $year]);
    $out = [];
    foreach (LEAVE_QUOTA as $type => $q) $out[$type] = ['quota' => $q, 'used' => 0, 'pending' => 0];
    foreach ($s->fetchAll() as $r) {
        if (!isset($out[$r['leave_type']])) continue;
        $out[$r['leave_type']][$r['status'] === 'Approved' ? 'used' : 'pending'] = (int)$r['days'];
    }
    foreach ($out as &$b) $b['left'] = max(0, $b['quota'] - $b['used'] - $b['pending']);
    return $out;
}

/** Validates and inserts a leave request. Returns error message or null on success. */
function apply_leave(PDO $pdo, int $empId, string $type, string $from, string $to, string $reason, string $by): ?string {
    if (!$empId || !in_array($type, ['Casual','Sick','Earned','Unpaid'], true) || !$from || !$to) return 'Please fill all required fields.';
    if ($to < $from) return '“To” date cannot be before “From” date.';
    if (substr($from, 0, 4) !== substr($to, 0, 4)) return 'A leave request cannot span two calendar years. Please split it.';
    $overlap = $pdo->prepare("SELECT COUNT(*) FROM leave_request WHERE emp_id=? AND status IN ('Pending','Approved') AND from_date <= ? AND to_date >= ?");
    $overlap->execute([$empId, $to, $from]);
    if ($overlap->fetchColumn()) return 'There is already a leave request covering some of these dates.';
    $days = (new DateTime($from))->diff(new DateTime($to))->days + 1;
    if (isset(LEAVE_QUOTA[$type])) {
        $bal = leave_balance($pdo, $empId, (int)substr($from, 0, 4))[$type];
        if ($days > $bal['left']) return "Not enough $type leave balance: requested $days day(s), only {$bal['left']} left.";
    }
    $pdo->prepare('INSERT INTO leave_request (emp_id, leave_type, from_date, to_date, reason, applied_by) VALUES (?,?,?,?,?,?)')
        ->execute([$empId, $type, $from, $to, $reason, $by]);
    return null;
}

/* ---------------- Uploaded PDF (resumes) ---------------- */
const RESUME_DIR = __DIR__ . '/../uploads/resumes/';
function save_resume(array $file): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [null, null];
    if ($file['error'] !== UPLOAD_ERR_OK)  return [null, 'Resume upload failed.'];
    if ($file['size'] > 2 * 1024 * 1024)   return [null, 'Resume must be 2 MB or smaller.'];
    if ((new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) !== 'application/pdf') return [null, 'Resume must be a PDF file.'];
    if (!is_dir(RESUME_DIR)) mkdir(RESUME_DIR, 0775, true);
    $name = 'cv_' . bin2hex(random_bytes(8)) . '.pdf';
    return move_uploaded_file($file['tmp_name'], RESUME_DIR . $name) ? [$name, null] : [null, 'Could not save the resume.'];
}
