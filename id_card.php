<?php
/** Printable employee ID card with QR code (used by QR attendance). Admin: any employee; employee: own card. */
$anyRole = true;
require_once __DIR__ . '/includes/functions.php';
require_any();

$id = is_employee() ? current_emp_id() : (int)($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT e.*, d.dept_name FROM employee e LEFT JOIN department d USING (dept_id) WHERE emp_id = ?');
$st->execute([$id]);
$emp = $st->fetch();
if (!$emp) { flash('warning', 'Employee not found.'); redirect('employees.php'); }

$qrData = 'EMS|' . $emp['emp_code'] . '|' . $emp['qr_token'];
$pageTitle = 'ID Card ' . $emp['emp_code'];
$pageScripts = '<script src="assets/vendor/js/qrcode.js"></script><script>
const qr = qrcode(0, "M"); qr.addData(' . json_encode($qrData) . '); qr.make();
document.getElementById("qr").innerHTML = qr.createSvgTag({cellSize: 3, margin: 0, scalable: true});
</script>';
require __DIR__ . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3 d-print-none flex-wrap gap-2">
    <div><h3 class="page-title mb-0">Employee ID Card</h3><small class="text-muted">Print on card stock, or save as PDF. The QR code is used for QR attendance.</small></div>
    <div><?php if (is_admin()): ?><a href="employee_view.php?id=<?= $id ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Back</a><?php endif; ?>
        <button onclick="window.print()" class="btn btn-primary"><i class="bi bi-printer"></i> Print / PDF</button></div>
</div>
<div class="d-flex gap-4 flex-wrap justify-content-center id-print">
    <!-- FRONT -->
    <div class="id-card">
        <div class="id-top">
            <div class="d-flex align-items-center gap-2"><i class="bi bi-buildings-fill"></i><span class="fw-bold small"><?= e(COMPANY_NAME) ?></span></div>
        </div>
        <div class="id-photo"><?= avatar($emp, 96) ?></div>
        <div class="text-center px-3">
            <div class="fw-bold fs-6 mt-2"><?= e($emp['first_name'] . ' ' . $emp['last_name']) ?></div>
            <div class="text-primary small fw-medium"><?= e($emp['designation']) ?></div>
            <div class="small text-muted"><?= e($emp['dept_name'] ?? '') ?></div>
        </div>
        <div class="id-code"><?= e($emp['emp_code']) ?></div>
    </div>
    <!-- BACK -->
    <div class="id-card id-back">
        <div class="id-top"><span class="fw-bold small">EMPLOYEE IDENTITY CARD</span></div>
        <div id="qr" class="id-qr"></div>
        <div class="small px-3 id-info">
            <div><span>Joined</span><?= date('d-m-Y', strtotime($emp['date_joined'])) ?></div>
            <div><span>Phone</span><?= e($emp['phone']) ?></div>
            <div><span>Email</span><?= e($emp['email']) ?></div>
        </div>
        <div class="id-foot">If found, please return to:<br><?= e(COMPANY_ADDRESS) ?></div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
