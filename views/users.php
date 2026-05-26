<?php
declare(strict_types=1);
require_superadmin();
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../src/activity_logger.php';

$message = '';

// Load available roles from roles table, fallback to defaults
$roleRows = [];
try {
  $roleRows = $pdo->query('SELECT name FROM roles ORDER BY sort_order, name')->fetchAll();
} catch (Throwable $e) {
  $roleRows = [];
}
$roleOptions = array_map(fn($r) => (string) ($r['name'] ?? ''), $roleRows);
if (!$roleOptions) {
  $roleOptions = ['staff', 'superadmin', 'telecaller', 'recruiter'];
}

// Create staff
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
  csrf_check();
  $email = trim($_POST['email'] ?? '');
  $name = trim($_POST['full_name'] ?? '');
  $role = in_array(($_POST['role'] ?? ''), $roleOptions, true) ? $_POST['role'] : 'staff';
  $password = $_POST['password'] ?? '';
  if (!$email || !$password) {
    $message = 'Email and password are required';
  } else {
    try {
      $pdo->beginTransaction();
      $uid = uuid();
      $pid = uuid();
      $hash = password_hash($password, PASSWORD_BCRYPT);
      $pdo->prepare('INSERT INTO users (id, email, password_hash) VALUES (:id, :email, :hash)')
        ->execute([':id' => $uid, ':email' => $email, ':hash' => $hash]);
      $pdo->prepare('INSERT INTO profiles (id, user_id, email, full_name, role) VALUES (:id, :uid, :email, :name, :role)')
        ->execute([':id' => $pid, ':uid' => $uid, ':email' => $email, ':name' => $name, ':role' => $role]);
      $pdo->commit();
      log_activity($pdo, 'user_create', "Created user: $name ($email)", 'user', $pid, current_user());
      $message = 'User created';
    } catch (Throwable $e) {
      $pdo->rollBack();
      $message = 'Error: ' . e($e->getMessage());
    }
  }
}

// Update user (name/role/password)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(($_POST['action'] ?? ''), ['update', 'delete'], true)) {
  csrf_check();
  $action = $_POST['action'];
  $profileId = $_POST['id'] ?? '';
  if ($profileId) {
    if ($action === 'update') {
      $name = trim($_POST['full_name'] ?? '');
      $email = trim($_POST['email'] ?? '');
      $role = in_array(($_POST['role'] ?? ''), $roleOptions, true) ? $_POST['role'] : 'staff';
      $password = trim($_POST['password'] ?? '');
      try {
        $pdo->beginTransaction();

        // Get user_id first
        $stmt = $pdo->prepare('SELECT user_id FROM profiles WHERE id = :id');
        $stmt->execute([':id' => $profileId]);
        $uid = $stmt->fetch()['user_id'] ?? null;

        // Update profile
        $pdo->prepare('UPDATE profiles SET full_name = :n, email = :e, role = :r, updated_at = CURRENT_TIMESTAMP WHERE id = :id')
          ->execute([':n' => $name, ':e' => $email, ':r' => $role, ':id' => $profileId]);

        // Update users table email
        if ($uid && $email) {
          $pdo->prepare('UPDATE users SET email = :e WHERE id = :uid')->execute([':e' => $email, ':uid' => $uid]);
        }

        // Update password if provided
        if ($password !== '' && $uid) {
          $hash = password_hash($password, PASSWORD_BCRYPT);
          $pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :uid')->execute([':h' => $hash, ':uid' => $uid]);
        }

        $pdo->commit();
        log_activity($pdo, 'user_update', "Updated user: $name ($email)", 'user', $profileId, current_user());
        $message = 'User updated';
      } catch (Throwable $e) {
        $pdo->rollBack();
        $message = 'Error: ' . e($e->getMessage());
      }
    } elseif ($action === 'delete') {
      // Prevent deleting yourself
      if ($profileId === (current_user()['profile_id'] ?? '')) {
        $message = 'You cannot delete your own account.';
      } else {
        try {
          $pdo->beginTransaction();
          $stmt = $pdo->prepare('SELECT user_id FROM profiles WHERE id = :id');
          $stmt->execute([':id' => $profileId]);
          $uid = $stmt->fetch()['user_id'] ?? null;
          // Nullify references that use SET NULL (may not cascade on older schema)
          foreach ([
            'UPDATE leads SET assigned_to=NULL WHERE assigned_to=:id',
            'UPDATE leads SET created_by=NULL WHERE created_by=:id',
            'UPDATE campaigns SET created_by=NULL WHERE created_by=:id',
            'UPDATE customers SET converted_by=NULL WHERE converted_by=:id',
            'UPDATE payments SET created_by=NULL WHERE created_by=:id',
            'UPDATE daily_reports SET staff_id=NULL WHERE staff_id=:id',
            'UPDATE daily_reports SET created_by=NULL WHERE created_by=:id',
            'UPDATE lead_notes SET created_by=NULL WHERE created_by=:id',
          ] as $sql) {
            try { $pdo->prepare($sql)->execute([':id' => $profileId]); } catch (Throwable $e2) { /* ignore missing columns */ }
          }
          // Delete records with non-nullable staff_id (no cascade)
          foreach ([
            'DELETE FROM attendance WHERE staff_id=:id',
            'DELETE FROM staff_salary WHERE staff_id=:id',
            'DELETE FROM staff_targets WHERE staff_id=:id',
            'DELETE FROM campaign_assignments WHERE staff_id=:id',
            'DELETE FROM tasks WHERE assigned_to=:id',
          ] as $sql) {
            try { $pdo->prepare($sql)->execute([':id' => $profileId]); } catch (Throwable $e2) { /* ignore missing table */ }
          }
          $pdo->prepare('DELETE FROM profiles WHERE id = :id')->execute([':id' => $profileId]);
          if ($uid) {
            $pdo->prepare('DELETE FROM users WHERE id = :uid')->execute([':uid' => $uid]);
          }
          $pdo->commit();
          log_activity($pdo, 'user_delete', "Deleted user ID: $profileId", 'user', $profileId, current_user());
          $message = 'User deleted';
        } catch (Throwable $e) {
          if ($pdo->inTransaction()) $pdo->rollBack();
          // 1615: re-prepare and retry once
          if ((int)$e->getCode() === 1615 || str_contains($e->getMessage(), '1615')) {
            try {
              $pdo->beginTransaction();
              $stmt = $pdo->prepare('SELECT user_id FROM profiles WHERE id = :id');
              $stmt->execute([':id' => $profileId]);
              $uid = $stmt->fetch()['user_id'] ?? null;
              foreach ([
                'UPDATE leads SET assigned_to=NULL WHERE assigned_to=:id',
                'UPDATE leads SET created_by=NULL WHERE created_by=:id',
                'UPDATE campaigns SET created_by=NULL WHERE created_by=:id',
                'UPDATE customers SET converted_by=NULL WHERE converted_by=:id',
                'UPDATE payments SET created_by=NULL WHERE created_by=:id',
                'UPDATE daily_reports SET staff_id=NULL WHERE staff_id=:id',
                'UPDATE daily_reports SET created_by=NULL WHERE created_by=:id',
                'UPDATE lead_notes SET created_by=NULL WHERE created_by=:id',
              ] as $sql) {
                try { $pdo->prepare($sql)->execute([':id' => $profileId]); } catch (Throwable $e3) {}
              }
              foreach ([
                'DELETE FROM attendance WHERE staff_id=:id',
                'DELETE FROM staff_salary WHERE staff_id=:id',
                'DELETE FROM staff_targets WHERE staff_id=:id',
                'DELETE FROM campaign_assignments WHERE staff_id=:id',
                'DELETE FROM tasks WHERE assigned_to=:id',
              ] as $sql) {
                try { $pdo->prepare($sql)->execute([':id' => $profileId]); } catch (Throwable $e3) {}
              }
              $pdo->prepare('DELETE FROM profiles WHERE id = :id')->execute([':id' => $profileId]);
              if ($uid) $pdo->prepare('DELETE FROM users WHERE id = :uid')->execute([':uid' => $uid]);
              $pdo->commit();
              log_activity($pdo, 'user_delete', "Deleted user ID: $profileId", 'user', $profileId, current_user());
              $message = 'User deleted';
            } catch (Throwable $e2) {
              if ($pdo->inTransaction()) $pdo->rollBack();
              $message = 'Error: ' . e($e2->getMessage());
            }
          } else {
            $message = 'Error: ' . e($e->getMessage());
          }
        }
      }
    }
  }
}

// List all users
$rows = $pdo->query("SELECT p.id, p.full_name, p.email, p.role, u.created_at, u.id as user_id FROM profiles p LEFT JOIN users u ON u.id = p.user_id WHERE (p.full_name IS NOT NULL AND TRIM(p.full_name) != '' OR p.email IS NOT NULL AND TRIM(p.email) != '') ORDER BY u.created_at DESC")->fetchAll();

render_header('Staff');
?>
<?php if ($message): ?>
  <div class="alert alert-<?= str_starts_with($message,'Error') ? 'danger' : 'success' ?> alert-dismissible">
    <?= e($message) ?>
    <button type="button" class="close" data-dismiss="alert"><span>&times;</span></button>
  </div>
<?php endif; ?>
<div class="card">
  <div class="card-header">
    <h3 class="card-title">Staff List</h3>
    <div class="card-tools">
      <button class="btn btn-primary btn-sm" data-toggle="modal" data-target="#addStaffModal"><i
          class="fas fa-plus"></i> Add Staff</button>
    </div>
  </div>
  <div class="card-body p-0">
    <table class="table table-striped mb-0">
      <tr>
        <th>Name</th>
        <th>Email</th>
        <th>Role</th>
        <th>Created</th>
        <th class="text-right">Actions</th>
      </tr>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= e($r['full_name'] ?? '') ?></td>
          <td><?= e($r['email'] ?? '') ?></td>
          <td><?= e($r['role'] ?? '') ?></td>
          <td><?= e($r['created_at'] ?? '') ?></td>
          <td class="text-right pr-2">
            <button class="btn btn-sm btn-outline-primary" data-toggle="modal"
              data-target="#editUser<?= e($r['id']) ?>"><i class="fas fa-edit"></i></button>
            <button class="btn btn-sm btn-outline-danger" data-toggle="modal"
              data-target="#deleteUser<?= e($r['id']) ?>"><i class="fas fa-trash"></i></button>
          </td>
        </tr>
        <!-- Edit User Modal -->
        <div class="modal fade" id="editUser<?= e($r['id']) ?>" tabindex="-1" role="dialog" aria-hidden="true">
          <div class="modal-dialog" role="document">
            <div class="modal-content">
              <form method="post">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                <div class="modal-header">
                  <h5 class="modal-title">Edit user</h5><button type="button" class="close"
                    data-dismiss="modal"><span>&times;</span></button>
                </div>
                <div class="modal-body">
                  <div class="form-group"><label>Full name</label><input class="form-control" name="full_name"
                      value="<?= e($r['full_name'] ?? '') ?>"></div>
                  <div class="form-group"><label>Email</label><input class="form-control" name="email"
                      value="<?= e($r['email'] ?? '') ?>"></div>
                  <div class="form-group"><label>Role</label>
                    <select class="form-control" name="role">
                      <?php foreach ($roleOptions as $opt): ?>
                        <option value="<?= e($opt) ?>" <?= ($r['role'] ?? '') === $opt ? 'selected' : '' ?>>
                          <?= e(ucfirst($opt)) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="form-group"><label>New password (optional)</label><input class="form-control"
                      type="password" name="password" id="editUserPassword<?= e($r['id']) ?>"
                      placeholder="Leave blank to keep current"></div>
                  <div class="form-group" style="margin-top:-8px;">
                    <label
                      style="display:flex; align-items:center; gap:8px; font-size:13px; color:#6b7280; cursor:pointer; user-select:none;">
                      <input type="checkbox" id="showEditPassword<?= e($r['id']) ?>"
                        style="width:16px; height:16px; cursor:pointer;">
                      <i class="far fa-eye" id="editEyeIcon<?= e($r['id']) ?>" style="font-size:14px; color:#9ca3af;"></i>
                      <span>Show Password</span>
                    </label>
                  </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary"
                    data-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save</button></div>
              </form>
            </div>
          </div>
        </div>
        <!-- Delete User Modal -->
        <div class="modal fade" id="deleteUser<?= e($r['id']) ?>" tabindex="-1" role="dialog" aria-hidden="true">
          <div class="modal-dialog" role="document">
            <div class="modal-content">
              <form method="post">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                <div class="modal-header">
                  <h5 class="modal-title">Delete user</h5><button type="button" class="close"
                    data-dismiss="modal"><span>&times;</span></button>
                </div>
                <div class="modal-body">Delete user <strong><?= e($r['full_name'] ?: $r['email']) ?></strong>? This
                  removes login and profile.</div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary"
                    data-dismiss="modal">Cancel</button><button class="btn btn-danger" type="submit">Delete</button></div>
              </form>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </table>
  </div>
</div>

<!-- Add Staff Modal -->
<div class="modal fade" id="addStaffModal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="create">
        <div class="modal-header">
          <h5 class="modal-title">Add Staff</h5><button type="button" class="close"
            data-dismiss="modal"><span>&times;</span></button>
        </div>
        <div class="modal-body">
          <div class="form-group"><label>Full name</label><input class="form-control" name="full_name"
              placeholder="Jane Doe"></div>
          <div class="form-group"><label>Email</label><input class="form-control" type="email" name="email" required>
          </div>
          <div class="form-group"><label>Password</label><input class="form-control" type="password" name="password"
              id="addStaffPassword" required></div>
          <div class="form-group" style="margin-top:-8px;">
            <label
              style="display:flex; align-items:center; gap:8px; font-size:13px; color:#6b7280; cursor:pointer; user-select:none;">
              <input type="checkbox" id="showAddStaffPassword" style="width:16px; height:16px; cursor:pointer;">
              <i class="far fa-eye" id="addStaffEyeIcon" style="font-size:14px; color:#9ca3af;"></i>
              <span>Show Password</span>
            </label>
          </div>
          <div class="form-group"><label>Role</label>
            <select class="form-control" name="role">
              <?php foreach ($roleOptions as $opt): ?>
                <option value="<?= e($opt) ?>" <?= $opt === 'staff' ? 'selected' : '' ?>><?= e(ucfirst($opt)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary"
            data-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Create</button></div>
      </form>
    </div>
  </div>
</div>

<script>
  // Show/Hide Password Toggle for Add Staff Modal
  (function () {
    const addCheckbox = document.getElementById('showAddStaffPassword');
    const addPasswordField = document.getElementById('addStaffPassword');
    const addEyeIcon = document.getElementById('addStaffEyeIcon');

    if (addCheckbox && addPasswordField && addEyeIcon) {
      addCheckbox.addEventListener('change', function () {
        if (this.checked) {
          addPasswordField.type = 'text';
          addEyeIcon.classList.remove('fa-eye');
          addEyeIcon.classList.add('fa-eye-slash');
        } else {
          addPasswordField.type = 'password';
          addEyeIcon.classList.remove('fa-eye-slash');
          addEyeIcon.classList.add('fa-eye');
        }
      });
    }
  })();

  // Show/Hide Password Toggle for Edit User Modals (using event delegation)
  (function () {
    document.addEventListener('change', function (e) {
      if (e.target && e.target.id && e.target.id.startsWith('showEditPassword')) {
        const userId = e.target.id.replace('showEditPassword', '');
        const passwordField = document.getElementById('editUserPassword' + userId);
        const eyeIcon = document.getElementById('editEyeIcon' + userId);

        if (passwordField && eyeIcon) {
          if (e.target.checked) {
            passwordField.type = 'text';
            eyeIcon.classList.remove('fa-eye');
            eyeIcon.classList.add('fa-eye-slash');
          } else {
            passwordField.type = 'password';
            eyeIcon.classList.remove('fa-eye-slash');
            eyeIcon.classList.add('fa-eye');
          }
        }
      }
    });
  })();
</script>

<?php render_footer();
