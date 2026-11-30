<?php
/**
 * Face Recognition Attendance kiosk.
 * Uses face-api.js (bundled in assets/vendor/face-api) entirely in the browser:
 *  1. builds a face "fingerprint" (128-number descriptor) from each employee's profile photo,
 *  2. compares the webcam face to them and marks attendance for the closest match.
 */
require_once __DIR__ . '/includes/functions.php';
require_admin();

$emps = $pdo->query("SELECT emp_id, emp_code, first_name, last_name, photo FROM employee WHERE status='Active' AND photo IS NOT NULL")->fetchAll();
$known = [];
foreach ($emps as $e) if (is_file(PHOTO_DIR . $e['photo'])) $known[] = ['id' => (int)$e['emp_id'], 'name' => $e['first_name'] . ' ' . $e['last_name'], 'code' => $e['emp_code'], 'photo' => PHOTO_URL . $e['photo']];
$withoutPhoto = (int)$pdo->query("SELECT COUNT(*) FROM employee WHERE status='Active' AND photo IS NULL")->fetchColumn();
$today = $pdo->query("SELECT a.*, e.first_name, e.last_name, e.photo FROM attendance a JOIN employee e USING (emp_id)
    WHERE a.att_date = CURDATE() AND a.method = 'Face' ORDER BY COALESCE(a.check_out, a.check_in) DESC")->fetchAll();

$pageTitle = 'Face Recognition Attendance';
$pageScripts = '<script src="assets/vendor/face-api/face-api.js"></script><script>const CSRF = ' . json_encode(csrf_token())
    . '; const KNOWN = ' . json_encode($known) . ';</script><script src="assets/js/kiosk.js"></script><script src="assets/js/face_attendance.js"></script>';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
    <div><h3 class="page-title mb-0">Face Recognition Attendance</h3><small class="text-muted">Look at the camera – attendance is marked automatically. First match = check-in, later match = check-out.</small></div>
</div>
<?php if (!$known): ?>
    <div class="alert alert-warning">No employee photos found. Add clear, front-facing photos on <a href="employees.php">Employees → Edit</a> to use face recognition.</div>
<?php elseif ($withoutPhoto): ?>
    <div class="alert alert-info small"><?= $withoutPhoto ?> active employee(s) have no photo and cannot be recognised. Add their photos for face attendance.</div>
<?php endif; ?>
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card p-3">
            <div class="face-stage">
                <video id="video" autoplay muted playsinline></video>
                <canvas id="overlay"></canvas>
                <div id="loader" class="face-loader"><div class="spinner-border text-primary"></div><div id="loaderText" class="mt-2 small">Loading face models…</div></div>
            </div>
            <div class="d-flex justify-content-between align-items-center mt-2 small flex-wrap gap-2">
                <span id="status" class="text-muted">Starting…</span>
                <span class="d-flex align-items-center gap-2">Match strictness
                    <input type="range" id="threshold" min="0.35" max="0.6" step="0.01" value="0.5" style="width:110px"><span id="thVal">0.50</span></span>
            </div>
        </div>
        <div class="small text-muted mt-2"><i class="bi bi-shield-check"></i> Faces are processed only in this browser; no images are uploaded. Recognition accuracy depends on photo quality and lighting.</div>
    </div>
    <div class="col-lg-5">
        <div id="scanResult" class="card p-4 text-center scan-result mb-3">
            <i class="bi bi-person-bounding-box display-4 text-muted"></i><div class="text-muted mt-2">Waiting for a face…</div>
        </div>
        <div class="card p-0">
            <div class="p-3 border-bottom fw-semibold">Today’s face check-ins</div>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0" id="todayTable">
                <thead><tr><th>Employee</th><th>In</th><th>Out</th></tr></thead>
                <tbody>
                <?php foreach ($today as $t): ?>
                    <tr><td><div class="d-flex align-items-center gap-2"><?= avatar($t, 30) ?><?= e($t['first_name'] . ' ' . $t['last_name']) ?></div></td>
                        <td><?= $t['check_in'] ? date('h:i A', strtotime($t['check_in'])) : '—' ?></td><td><?= $t['check_out'] ? date('h:i A', strtotime($t['check_out'])) : '—' ?></td></tr>
                <?php endforeach; ?>
                <?php if (!$today): ?><tr class="empty-row"><td colspan="3" class="text-muted text-center py-3">No face check-ins yet today.</td></tr><?php endif; ?>
                </tbody></table></div>
        </div>
        <div class="card p-3 mt-3 small"><h6 class="section-label mb-2">Registered faces (<span id="faceCount"><?= count($known) ?></span>)</h6><div id="faceList" class="d-flex flex-wrap gap-1"></div></div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
