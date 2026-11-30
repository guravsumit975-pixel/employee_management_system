<?php
/** Notifications list (admins see admin notifications, employees see their own) */
$anyRole = true;
require_once __DIR__ . '/includes/functions.php';
require_any();

$where = is_employee() ? 'emp_id = ' . current_emp_id() : 'emp_id IS NULL';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $pdo->exec("UPDATE notification SET is_read = 1 WHERE $where");
    redirect('notifications.php');
}
$rows = $pdo->query("SELECT * FROM notification WHERE $where ORDER BY created_at DESC, notif_id DESC LIMIT 100")->fetchAll();

$pageTitle = 'Notifications';
require __DIR__ . '/includes/header.php';
// mark as read after rendering the header (so the list still highlights new ones)
$pdo->exec("UPDATE notification SET is_read = 1 WHERE $where");
?>
<div class="page-head">
    <div><h3 class="page-title mb-0">Notifications</h3><small class="text-muted">Latest updates for you</small></div>
    <form method="post"><?= csrf_field() ?><button class="btn btn-outline-primary btn-sm"><i class="bi bi-check2-all"></i> Mark all read</button></form>
</div>
<div class="card p-0">
    <?php if (!$rows): ?><div class="text-center text-muted py-5"><i class="bi bi-bell-slash fs-1 d-block mb-2"></i>No notifications yet.</div><?php endif; ?>
    <div class="list-group list-group-flush">
    <?php foreach ($rows as $n): ?>
        <a href="<?= e($n['link'] ?: '#') ?>" class="list-group-item list-group-item-action d-flex gap-3 py-3 <?= $n['is_read'] ? '' : 'notif-new' ?>">
            <i class="bi bi-<?= $n['is_read'] ? 'bell' : 'bell-fill text-primary' ?> fs-5"></i>
            <div class="flex-grow-1"><div class="<?= $n['is_read'] ? '' : 'fw-semibold' ?>"><?= e($n['message']) ?></div>
                <small class="text-muted"><?= date('d M Y, h:i A', strtotime($n['created_at'])) ?></small></div>
        </a>
    <?php endforeach; ?>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
