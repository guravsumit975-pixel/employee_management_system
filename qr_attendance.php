<?php
/** QR Code Attendance kiosk – scan an employee ID card with the webcam / phone camera */
require_once __DIR__ . '/includes/functions.php';
require_admin();

$today = $pdo->query("SELECT a.*, e.emp_code, e.first_name, e.last_name, e.photo FROM attendance a JOIN employee e USING (emp_id)
    WHERE a.att_date = CURDATE() AND a.method = 'QR' ORDER BY COALESCE(a.check_out, a.check_in) DESC")->fetchAll();
$pageTitle = 'QR Attendance';
$pageScripts = '<script src="assets/vendor/js/html5-qrcode.min.js"></script><script>const CSRF = ' . json_encode(csrf_token()) . ';</script><script src="assets/js/kiosk.js"></script><script src="assets/js/qr_attendance.js"></script>';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
    <div><h3 class="page-title mb-0">QR Code Attendance</h3><small class="text-muted">Employees show the QR code on their ID card. First scan = check-in, next scan = check-out.</small></div>
    <a href="employees.php" class="btn btn-outline-secondary"><i class="bi bi-person-vcard"></i> Print ID cards</a>
</div>
<div class="row g-3">
    <div class="col-lg-6">
        <div class="card p-3">
            <div id="reader" class="qr-reader"></div>
            <div class="small text-muted mt-2"><i class="bi bi-info-circle"></i> Allow camera access when the browser asks. Works on <code>localhost</code> or HTTPS.</div>
            <hr>
            <form id="manualForm" class="d-flex gap-2">
                <input id="manualCode" class="form-control" placeholder="No camera? Paste QR text, e.g. EMS|EMP001|…">
                <button class="btn btn-outline-primary text-nowrap">Submit</button>
            </form>
        </div>
    </div>
    <div class="col-lg-6">
        <div id="scanResult" class="card p-4 text-center scan-result mb-3">
            <i class="bi bi-qr-code-scan display-4 text-muted"></i>
            <div class="text-muted mt-2">Waiting for a scan…</div>
        </div>
        <div class="card p-0">
            <div class="p-3 border-bottom fw-semibold">Today’s QR check-ins</div>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0" id="todayTable">
                <thead><tr><th>Employee</th><th>In</th><th>Out</th></tr></thead>
                <tbody>
                <?php foreach ($today as $t): ?>
                    <tr><td><div class="d-flex align-items-center gap-2"><?= avatar($t, 30) ?><?= e($t['first_name'] . ' ' . $t['last_name']) ?></div></td>
                        <td><?= $t['check_in'] ? date('h:i A', strtotime($t['check_in'])) : '—' ?></td><td><?= $t['check_out'] ? date('h:i A', strtotime($t['check_out'])) : '—' ?></td></tr>
                <?php endforeach; ?>
                <?php if (!$today): ?><tr class="empty-row"><td colspan="3" class="text-muted text-center py-3">No QR check-ins yet today.</td></tr><?php endif; ?>
                </tbody></table></div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
