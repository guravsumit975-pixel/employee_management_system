<?php
/** Department management */
require_once __DIR__ . '/includes/functions.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $name = trim($_POST['dept_name'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    try {
        if ($action === 'save' && $name !== '') {
            if (!empty($_POST['dept_id'])) {
                $pdo->prepare('UPDATE department SET dept_name=?, description=? WHERE dept_id=?')->execute([$name, $desc, (int)$_POST['dept_id']]);
                log_activity('Department updated', $name);
                flash('success', 'Department updated.');
            } else {
                $pdo->prepare('INSERT INTO department (dept_name, description) VALUES (?, ?)')->execute([$name, $desc]);
                log_activity('Department added', $name);
                flash('success', 'Department added.');
            }
        } elseif ($action === 'delete') {
            $pdo->prepare('DELETE FROM department WHERE dept_id=?')->execute([(int)$_POST['dept_id']]);
            log_activity('Department deleted', 'ID ' . (int)$_POST['dept_id']);
            flash('success', 'Department deleted. Its employees are now unassigned.');
        } else {
            flash('danger', 'Department name is required.');
        }
    } catch (PDOException $ex) {
        flash('danger', $ex->getCode() == 23000 ? 'A department with that name already exists.' : 'Database error.');
    }
    redirect('departments.php');
}

$edit = null;
if (isset($_GET['edit'])) {
    $s = $pdo->prepare('SELECT * FROM department WHERE dept_id=?'); $s->execute([(int)$_GET['edit']]); $edit = $s->fetch();
}
$departments = $pdo->query("SELECT d.*, COUNT(e.emp_id) total FROM department d LEFT JOIN employee e ON e.dept_id = d.dept_id
    GROUP BY d.dept_id ORDER BY d.dept_name")->fetchAll();

$pageTitle = 'Departments';
require __DIR__ . '/includes/header.php';
?>
<h3 class="page-title mb-3">Departments</h3>
<div class="row g-3">
    <div class="col-lg-4">
        <form method="post" class="card p-3">
            <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="dept_id" value="<?= e($edit['dept_id'] ?? '') ?>">
            <h6><?= $edit ? 'Edit' : 'Add' ?> Department</h6>
            <div class="mb-2"><label class="form-label">Name *</label><input name="dept_name" class="form-control" required value="<?= e($edit['dept_name'] ?? '') ?>"></div>
            <div class="mb-3"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="2"><?= e($edit['description'] ?? '') ?></textarea></div>
            <div><button class="btn btn-primary"><i class="bi bi-save"></i> Save</button>
                <?php if ($edit): ?><a href="departments.php" class="btn btn-outline-secondary">Cancel</a><?php endif; ?></div>
        </form>
    </div>
    <div class="col-lg-8">
        <div class="card p-0"><table class="table align-middle mb-0">
            <thead><tr><th>Department</th><th>Description</th><th>Employees</th><th class="text-end">Actions</th></tr></thead>
            <tbody><?php foreach ($departments as $d): ?>
                <tr><td class="fw-semibold"><?= e($d['dept_name']) ?></td><td class="small"><?= e($d['description']) ?></td><td><?= $d['total'] ?></td>
                    <td class="text-end text-nowrap">
                        <a href="?edit=<?= $d['dept_id'] ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
                        <form method="post" class="d-inline" data-confirm="Delete this department?">
                            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="dept_id" value="<?= $d['dept_id'] ?>">
                            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
                    </td></tr>
            <?php endforeach; ?></tbody></table></div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
