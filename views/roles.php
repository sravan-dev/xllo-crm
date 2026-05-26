<?php
declare(strict_types=1);
require_superadmin();
require_once __DIR__ . '/_layout.php';

$message = '';

// Create role
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    csrf_check();
    $name = strtolower(trim((string)($_POST['name'] ?? '')));
    $desc = trim((string)($_POST['description'] ?? ''));
    $order = (int)($_POST['sort_order'] ?? 0);
    if ($name === '') {
        $message = 'Role name is required';
    } else {
        try {
            $pdo->prepare('INSERT INTO roles (id,name,description,sort_order) VALUES (:id,:n,:d,:o)')
                ->execute([':id'=>uuid(), ':n'=>$name, ':d'=>$desc, ':o'=>$order]);
            $message = 'Role added';
        } catch (Throwable $e) {
            $message = 'Error: ' . e($e->getMessage());
        }
    }
}

// Update/Delete role
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(($_POST['action'] ?? ''), ['update','delete'], true)) {
    csrf_check();
    $id = $_POST['id'] ?? '';
    if ($id) {
        if (($_POST['action'] ?? '') === 'update') {
            $name = strtolower(trim((string)($_POST['name'] ?? '')));
            $desc = trim((string)($_POST['description'] ?? ''));
            $order = (int)($_POST['sort_order'] ?? 0);
            try {
                $pdo->prepare('UPDATE roles SET name=:n, description=:d, sort_order=:o, updated_at=CURRENT_TIMESTAMP WHERE id=:id')
                    ->execute([':n'=>$name, ':d'=>$desc, ':o'=>$order, ':id'=>$id]);
                $message = 'Role updated';
            } catch (Throwable $e) {
                $message = 'Error: ' . e($e->getMessage());
            }
        } else {
            // Prevent delete if any profile uses the role
            $stmt = $pdo->prepare('SELECT COUNT(1) as c FROM profiles WHERE role = (SELECT name FROM roles WHERE id = :id)');
            $stmt->execute([':id'=>$id]);
            if ((int)($stmt->fetch()['c'] ?? 0) > 0) {
                $message = 'Cannot delete a role in use by staff';
            } else {
                $pdo->prepare('DELETE FROM roles WHERE id = :id')->execute([':id'=>$id]);
                $message = 'Role deleted';
            }
        }
    }
}

// List roles
$rows = $pdo->query('SELECT * FROM roles ORDER BY sort_order, name')->fetchAll();

render_header('User Roles');
?>
  <?php if ($message): ?><div class="alert alert-success my-2"><?= e($message) ?></div><?php endif; ?>

  <div class="card card-primary mb-3">
    <div class="card-header d-flex align-items-center">
      <h3 class="card-title">Roles</h3>
      <button class="btn btn-primary btn-sm ml-auto" data-toggle="modal" data-target="#addRole"><i class="fas fa-plus"></i> Add User Roles</button>
    </div>
    <div class="card-body p-0">
      <table class="table table-striped mb-0">
        <tr><th>Name</th><th>Description</th><th>Sort</th><th>Created</th><th class="text-right">Actions</th></tr>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><?= e(ucfirst($r['name'] ?? '')) ?></td>
            <td><?= e($r['description'] ?? '') ?></td>
            <td><?= e((string)($r['sort_order'] ?? 0)) ?></td>
            <td><?= e($r['created_at'] ?? '') ?></td>
            <td class="text-right pr-2">
              <button class="btn btn-sm btn-outline-primary" data-toggle="modal" data-target="#editRole<?= e($r['id']) ?>"><i class="fas fa-edit"></i></button>
              <button class="btn btn-sm btn-outline-danger" data-toggle="modal" data-target="#deleteRole<?= e($r['id']) ?>"><i class="fas fa-trash"></i></button>
            </td>
          </tr>
          <!-- Edit Role Modal -->
          <div class="modal fade" id="editRole<?= e($r['id']) ?>" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog" role="document">
              <div class="modal-content">
                <form method="post">
                  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="update">
                  <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                  <div class="modal-header"><h5 class="modal-title">Edit role</h5><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button></div>
                  <div class="modal-body">
                    <div class="form-group"><label>Name</label><input class="form-control" name="name" value="<?= e($r['name'] ?? '') ?>" required></div>
                    <div class="form-group"><label>Description</label><input class="form-control" name="description" value="<?= e($r['description'] ?? '') ?>"></div>
                    <div class="form-group"><label>Sort order</label><input class="form-control" type="number" name="sort_order" value="<?= e((string)($r['sort_order'] ?? 0)) ?>"></div>
                  </div>
                  <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save</button></div>
                </form>
              </div>
            </div>
          </div>
          <!-- Delete Role Modal -->
          <div class="modal fade" id="deleteRole<?= e($r['id']) ?>" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog" role="document">
              <div class="modal-content">
                <form method="post">
                  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                  <div class="modal-header"><h5 class="modal-title">Delete role</h5><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button></div>
                  <div class="modal-body">Delete role <strong><?= e(ucfirst($r['name'] ?? '')) ?></strong>? This is blocked if any staff uses it.</div>
                  <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button><button class="btn btn-danger" type="submit">Delete</button></div>
                </form>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </table>
    </div>
  </div>

  <!-- Add Role Modal -->
  <div class="modal fade" id="addRole" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
      <div class="modal-content">
        <form method="post">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="create">
          <div class="modal-header"><h5 class="modal-title">Add User Role</h5><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button></div>
          <div class="modal-body">
            <div class="form-group"><label>Name</label><input class="form-control" name="name" placeholder="e.g. telecaller" required></div>
            <div class="form-group"><label>Description</label><input class="form-control" name="description" placeholder="optional"></div>
            <div class="form-group"><label>Sort order</label><input class="form-control" type="number" name="sort_order" value="10"></div>
          </div>
          <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Add</button></div>
        </form>
      </div>
    </div>
  </div>

<?php render_footer();

