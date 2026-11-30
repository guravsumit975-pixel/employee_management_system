<?php
/** Employee Management + Search Module */
require_once __DIR__ . '/includes/functions.php';
require_login();

// Delete (POST only, CSRF-protected)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    verify_csrf();
    $ph = $pdo->prepare("SELECT photo, CONCAT(emp_code,' - ',first_name,' ',last_name) FROM employee WHERE emp_id = ?");
    $ph->execute([(int)$_POST['delete_id']]);
    [$photo, $label] = $ph->fetch(PDO::FETCH_NUM) ?: [null, '#' . (int)$_POST['delete_id']];
    $pdo->prepare('DELETE FROM employee WHERE emp_id = ?')->execute([(int)$_POST['delete_id']]);
    delete_photo($photo ?: null);
    log_activity('Employee deleted', $label);
    flash('success', 'Employee deleted successfully.');
    redirect('employees.php');
}

$q      = trim($_GET['q'] ?? '');
$dept   = (int)($_GET['dept'] ?? 0);
$status = $_GET['status'] ?? '';
$view   = ($_GET['view'] ?? '') === 'grid' ? 'grid' : 'list';

$where = []; $params = [];
if ($q !== '') {
    $where[] = "(e.emp_code LIKE ? OR CONCAT(e.first_name,' ',e.last_name) LIKE ? OR e.email LIKE ? OR e.phone LIKE ?)";
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
if ($dept)   { $where[] = 'e.dept_id = ?'; $params[] = $dept; }
if (in_array($status, ['Active','Inactive'], true)) { $where[] = 'e.status = ?'; $params[] = $status; }

$sql = "SELECT e.*, d.dept_name FROM employee e LEFT JOIN department d ON d.dept_id = e.dept_id"
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY e.emp_code';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$employees = $stmt->fetchAll();
$departments = $pdo->query('SELECT * FROM department ORDER BY dept_name')->fetchAll();

$pageTitle = 'Employees';
require __DIR__ . '/includes/header.php';
?>
<?php $qs = fn($v) => '?' . http_build_query(array_merge($_GET, ['view' => $v])); ?>
<div class="page-head">
    <div><h3 class="page-title mb-0">Employees</h3><small class="text-muted">Manage, search and update employee records</small></div>
    <div class="d-flex gap-2">
        <div class="btn-group">
            <a href="<?= e($qs('list')) ?>" class="btn btn-outline-primary <?= $view === 'list' ? 'active' : '' ?>" title="List view"><i class="bi bi-list-ul"></i></a>
            <a href="<?= e($qs('grid')) ?>" class="btn btn-outline-primary <?= $view === 'grid' ? 'active' : '' ?>" title="Card view"><i class="bi bi-grid-3x3-gap"></i></a>
        </div>
        <a href="employee_form.php" class="btn btn-primary"><i class="bi bi-person-plus"></i> Add Employee</a>
    </div>
</div>

<form class="card p-3 mb-3" method="get">
    <input type="hidden" name="view" value="<?= $view ?>">
    <div class="row g-2">
        <div class="col-md-5"><input name="q" class="form-control" placeholder="Search by ID, name, email or phone" value="<?= e($q) ?>"></div>
        <div class="col-md-3"><select name="dept" class="form-select"><option value="">All Departments</option>
            <?php foreach ($departments as $d): ?><option value="<?= $d['dept_id'] ?>" <?= $dept == $d['dept_id'] ? 'selected' : '' ?>><?= e($d['dept_name']) ?></option><?php endforeach; ?>
        </select></div>
        <div class="col-md-2"><select name="status" class="form-select"><option value="">Any Status</option>
            <?php foreach (['Active','Inactive'] as $s): ?><option <?= $status === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?>
        </select></div>
        <div class="col-md-2 d-flex gap-2"><button class="btn btn-outline-primary flex-fill"><i class="bi bi-search"></i> Search</button>
            <a href="employees.php?view=<?= $view ?>" class="btn btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a></div>
    </div>
</form>

<?php if ($view === 'grid'): ?>
<div class="row g-3">
    <?php if (!$employees): ?><div class="col-12 text-center text-muted py-5">No employees found.</div><?php endif; ?>
    <?php foreach ($employees as $emp): ?>
    <div class="col-sm-6 col-lg-4 col-xxl-3">
        <div class="card emp-card h-100 text-center p-3">
            <div class="position-absolute top-0 end-0 m-2"><?= badge($emp['status']) ?></div>
            <a href="employee_view.php?id=<?= $emp['emp_id'] ?>" class="mx-auto mt-2"><?= avatar($emp, 88) ?></a>
            <h6 class="mt-3 mb-0"><?= e($emp['first_name'] . ' ' . $emp['last_name']) ?></h6>
            <div class="text-primary small fw-medium"><?= e($emp['designation']) ?></div>
            <div class="text-muted small mb-2"><?= e($emp['emp_code']) ?> · <?= e($emp['dept_name'] ?? 'Unassigned') ?></div>
            <div class="small text-muted text-truncate"><i class="bi bi-envelope"></i> <?= e($emp['email']) ?></div>
            <div class="small text-muted mb-3"><i class="bi bi-telephone"></i> <?= e($emp['phone']) ?></div>
            <div class="mt-auto d-flex justify-content-center gap-1">
                <a href="employee_view.php?id=<?= $emp['emp_id'] ?>" class="btn btn-sm btn-outline-info"><i class="bi bi-eye"></i></a>
                <a href="employee_form.php?id=<?= $emp['emp_id'] ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
                <form method="post" class="d-inline" data-confirm="Delete this employee and all related records?">
                    <?= csrf_field() ?><input type="hidden" name="delete_id" value="<?= $emp['emp_id'] ?>">
                    <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                </form>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<div class="p-2 small text-muted"><?= count($employees) ?> record(s)</div>
<?php else: ?>
<div class="card p-0">
    <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Code</th><th>Name</th><th>Department</th><th>Designation</th><th>Phone</th><th>Joined</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
        <tbody>
        <?php if (!$employees): ?><tr><td colspan="8" class="text-center text-muted py-4">No employees found.</td></tr><?php endif; ?>
        <?php foreach ($employees as $emp): ?>
            <tr>
                <td><?= e($emp['emp_code']) ?></td>
                <td><div class="d-flex align-items-center gap-2"><?= avatar($emp, 38) ?>
                    <div><a href="employee_view.php?id=<?= $emp['emp_id'] ?>" class="fw-medium text-body text-decoration-none"><?= e($emp['first_name'] . ' ' . $emp['last_name']) ?></a><br><small class="text-muted"><?= e($emp['email']) ?></small></div></div></td>
                <td><?= e($emp['dept_name'] ?? '—') ?></td>
                <td><?= e($emp['designation']) ?></td>
                <td><?= e($emp['phone']) ?></td>
                <td><?= date('d-m-Y', strtotime($emp['date_joined'])) ?></td>
                <td><?= badge($emp['status']) ?></td>
                <td class="text-end text-nowrap">
                    <a href="employee_view.php?id=<?= $emp['emp_id'] ?>" class="btn btn-sm btn-outline-info" title="View"><i class="bi bi-eye"></i></a>
                    <a href="employee_form.php?id=<?= $emp['emp_id'] ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="bi bi-pencil"></i></a>
                    <a href="id_card.php?id=<?= $emp['emp_id'] ?>" class="btn btn-sm btn-outline-secondary" title="ID Card"><i class="bi bi-person-vcard"></i></a>
                    <form method="post" class="d-inline" data-confirm="Delete this employee and all related records?">
                        <?= csrf_field() ?><input type="hidden" name="delete_id" value="<?= $emp['emp_id'] ?>">
                        <button class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <div class="p-2 small text-muted"><?= count($employees) ?> record(s)</div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
