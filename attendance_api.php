<?php
/**
 * Check-in / check-out endpoint used by QR and face-recognition attendance (admin kiosk).
 * POST: mode=qr&code=EMS|EMP001|token   or   mode=face&emp_id=1
 * Response JSON: { ok, action: "in"|"out"|"done", name, code, time, photo, message }
 */
require_once __DIR__ . '/includes/functions.php';
header('Content-Type: application/json');

if (!is_admin()) { http_response_code(403); echo json_encode(['ok' => false, 'message' => 'Admin login required']); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['ok' => false, 'message' => 'POST only']); exit; }
verify_csrf();

$mode = $_POST['mode'] ?? '';
if ($mode === 'qr') {
    $parts = explode('|', trim($_POST['code'] ?? ''));
    if (count($parts) !== 3 || $parts[0] !== 'EMS') { echo json_encode(['ok' => false, 'message' => 'Not an EMS ID card QR code']); exit; }
    $st = $pdo->prepare("SELECT * FROM employee WHERE emp_code = ? AND status = 'Active'");
    $st->execute([$parts[1]]);
    $emp = $st->fetch();
    if (!$emp || !hash_equals($emp['qr_token'], $parts[2])) { echo json_encode(['ok' => false, 'message' => 'Invalid or outdated ID card']); exit; }
    $method = 'QR';
} elseif ($mode === 'face') {
    $st = $pdo->prepare("SELECT * FROM employee WHERE emp_id = ? AND status = 'Active'");
    $st->execute([(int)($_POST['emp_id'] ?? 0)]);
    $emp = $st->fetch();
    if (!$emp) { echo json_encode(['ok' => false, 'message' => 'Employee not found']); exit; }
    $method = 'Face';
} else { echo json_encode(['ok' => false, 'message' => 'Unknown mode']); exit; }

$now = date('H:i:s');
$name = $emp['first_name'] . ' ' . $emp['last_name'];
$row = $pdo->prepare('SELECT * FROM attendance WHERE emp_id = ? AND att_date = CURDATE()');
$row->execute([$emp['emp_id']]);
$att = $row->fetch();

if (!$att) {
    $late = substr($now, 0, 5) > OFFICE_START;
    $pdo->prepare("INSERT INTO attendance (emp_id, att_date, status, check_in, method, remarks) VALUES (?, CURDATE(), 'Present', ?, ?, ?)")
        ->execute([$emp['emp_id'], $now, $method, $late ? 'Late check-in' : null]);
    $action = 'in'; $msg = 'Checked in' . ($late ? ' (late)' : '');
} elseif (!$att['check_out'] && $att['check_in'] && strtotime($now) - strtotime($att['check_in']) >= 60) {
    $pdo->prepare('UPDATE attendance SET check_out = ? WHERE att_id = ?')->execute([$now, $att['att_id']]);
    $action = 'out'; $msg = 'Checked out';
} elseif (!$att['check_in']) {
    $pdo->prepare("UPDATE attendance SET check_in = ?, status = 'Present', method = ? WHERE att_id = ?")->execute([$now, $method, $att['att_id']]);
    $action = 'in'; $msg = 'Checked in';
} else {
    echo json_encode(['ok' => true, 'action' => 'done', 'name' => $name, 'code' => $emp['emp_code'],
        'time' => date('h:i A'), 'photo' => $emp['photo'] ? PHOTO_URL . $emp['photo'] : null,
        'message' => $att['check_out'] ? 'Already checked out today' : 'Already checked in (scan again after a minute to check out)']);
    exit;
}
log_activity('Attendance ' . $method, "$name ({$emp['emp_code']}) $msg at " . date('h:i A'));
echo json_encode(['ok' => true, 'action' => $action, 'name' => $name, 'code' => $emp['emp_code'], 'time' => date('h:i A'),
    'photo' => $emp['photo'] ? PHOTO_URL . $emp['photo'] : null, 'message' => $msg]);
