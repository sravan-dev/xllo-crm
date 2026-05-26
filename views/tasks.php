<?php
declare(strict_types=1);
require_once __DIR__ . '/_layout.php';

$u = current_user();
$message = '';
$toast = null; // for clickable toast notifications

// Fetch staff list
$staff = $pdo->query('SELECT id, full_name, email, role FROM profiles WHERE role IN ("staff","telecaller","recruiter","superadmin","it specialist") ORDER BY full_name')->fetchAll();

// Helper: permission check for staff on a task
function can_edit_task_status(PDO $pdo, array $user, string $taskId): bool
{
  if (in_array(($user['role'] ?? 'staff'), ['superadmin', 'it specialist']))
    return true;
  $stmt = $pdo->prepare('SELECT COUNT(1) as c FROM tasks WHERE id = :id AND assigned_to = :aid');
  $stmt->execute([':id' => $taskId, ':aid' => $user['profile_id'] ?? '']);
  return ((int) ($stmt->fetch()['c'] ?? 0)) > 0;
}

// Create task (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
  csrf_check();
  if (!in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist'])) {
    $message = 'Forbidden';
  } else {
    $title = trim($_POST['title'] ?? '');
    $assigned = trim($_POST['assigned_to'] ?? '');
    $deadline = trim($_POST['deadline'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    if ($title === '' || $assigned === '') {
      $message = 'Title and Assignee are required';
    } else {
      $pdo->prepare('INSERT INTO tasks (id, title, description, assigned_to, status, deadline, created_by) VALUES (:id,:t,:d,:a,:s,:dl,:by)')->execute([
        ':id' => uuid(),
        ':t' => $title,
        ':d' => $desc ?: null,
        ':a' => $assigned,
        ':s' => 'new',
        ':dl' => $deadline ?: null,
        ':by' => $u['profile_id'] ?? null,
      ]);
      $message = 'Task created';
    }
  }
}

// Update task (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update') {
  csrf_check();
  if (($u['role'] ?? 'staff') !== 'superadmin') {
    $message = 'Forbidden';
  } else {
    $id = $_POST['id'] ?? '';
    if ($id) {
      $title = trim($_POST['title'] ?? '');
      $assigned = trim($_POST['assigned_to'] ?? '');
      $deadline = trim($_POST['deadline'] ?? '');
      $desc = trim($_POST['description'] ?? '');
      $status = trim($_POST['status'] ?? 'new');
      $pdo->prepare('UPDATE tasks SET title=:t, description=:d, assigned_to=:a, status=:s, deadline=:dl, updated_at=CURRENT_TIMESTAMP WHERE id=:id')->execute([
        ':id' => $id,
        ':t' => $title,
        ':d' => $desc ?: null,
        ':a' => $assigned,
        ':s' => $status,
        ':dl' => $deadline ?: null,
      ]);
      $message = 'Task updated';
    }
  }
}

// Delete task (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
  csrf_check();
  if (($u['role'] ?? 'staff') !== 'superadmin') {
    $message = 'Forbidden';
  } else {
    $id = $_POST['id'] ?? '';
    if ($id) {
      $pdo->prepare('DELETE FROM tasks WHERE id = :id')->execute([':id' => $id]);
      $message = 'Task deleted';
    }
  }
}

// Update status (staff can update their tasks; admin any)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'status') {
  csrf_check();
  $id = $_POST['id'] ?? '';
  $newStatus = $_POST['new_status'] ?? 'new';
  if ($id) {
    if (!in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist']) && !can_edit_task_status($pdo, $u, $id)) {
      $message = 'Forbidden';
    } else {
      $pdo->prepare('UPDATE tasks SET status = :s, updated_at = CURRENT_TIMESTAMP WHERE id = :id')->execute([':s' => $newStatus, ':id' => $id]);
      $message = 'Status updated';
    }
  }
}

// Add comment (staff on their tasks; admin any)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_comment') {
  csrf_check();
  $taskId = $_POST['task_id'] ?? '';
  $comment = trim($_POST['comment'] ?? '');
  if ($taskId && $comment !== '') {
    if (!in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist']) && !can_edit_task_status($pdo, $u, $taskId)) {
      $message = 'Forbidden';
    } else {
      $pdo->prepare('INSERT INTO task_comments (id, task_id, comment, created_by) VALUES (:id,:tid,:c,:by)')->execute([
        ':id' => uuid(),
        ':tid' => $taskId,
        ':c' => $comment,
        ':by' => $u['profile_id'] ?? null,
      ]);
      $message = 'Comment added';
      // Build a toast message for staff
      if (!in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist'])) {
        try {
          $trow = $pdo->prepare('SELECT title FROM tasks WHERE id = :id');
          $trow->execute([':id' => $taskId]);
          $tTitle = (string) ($trow->fetch()['title'] ?? 'Task');
        } catch (Throwable $e) {
          $tTitle = 'Task';
        }
        $staffName = trim((string) ($u['full_name'] ?? $u['email'] ?? 'Staff'));
        $toast = [
          'title' => 'Staff Added',
          'text' => $staffName . ' added a comment for "' . $tTitle . '"',
          'href' => '?page=tasks',
        ];
      }
    }
  }
}

// Delete comment (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_comment') {
  csrf_check();
  if (($u['role'] ?? 'staff') !== 'superadmin') {
    $message = 'Forbidden';
  } else {
    $cid = $_POST['comment_id'] ?? '';
    if ($cid) {
      $pdo->prepare('DELETE FROM task_comments WHERE id = :id')->execute([':id' => $cid]);
      $message = 'Comment deleted';
    }
  }
}

// Send due-tomorrow reminders (single shot when viewing this page)
try {
  $today = new DateTime('today');
  $tomorrowStart = $today->modify('+1 day')->format('Y-m-d 00:00:00');
  $tomorrowEnd = (new DateTime('tomorrow +1 day'))->format('Y-m-d 00:00:00');
  $stmt = $pdo->prepare('SELECT t.*, p.email, p.full_name FROM tasks t LEFT JOIN profiles p ON p.id = t.assigned_to WHERE t.deadline >= :s AND t.deadline < :e AND t.status NOT IN ("done","cancelled") AND (t.reminder_sent_at IS NULL OR t.reminder_sent_at = "")');
  $stmt->execute([':s' => $tomorrowStart, ':e' => $tomorrowEnd]);
  $due = $stmt->fetchAll();
  foreach ($due as $t) {
    if (!empty($t['email'])) {
      $subject = 'Task due tomorrow: ' . ($t['title'] ?? 'Task');
      $dl = $t['deadline'] ? date('d M Y H:i', strtotime((string) $t['deadline'])) : 'tomorrow';
      $html = '<p>Hi ' . e($t['full_name'] ?? '') . ',</p>' .
        '<p><strong>' . e($t['title'] ?? '') . '</strong> is due on <strong>' . e($dl) . '</strong>.</p>' .
        '<p>' . nl2br(e($t['description'] ?? '')) . '</p>';
      $err = null;
      if (send_smtp_mail($pdo, (string) $t['email'], (string) ($t['full_name'] ?? ''), $subject, $html, $err)) {
        $pdo->prepare('UPDATE tasks SET reminder_sent_at = CURRENT_TIMESTAMP WHERE id = :id')->execute([':id' => $t['id']]);
      }
    }
  }
} catch (Throwable $e) { /* ignore if mail not configured */
}

// Fetch tasks for view
if (in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist'])) {
  $tasks = $pdo->query('SELECT t.*, p.full_name as assignee FROM tasks t LEFT JOIN profiles p ON p.id = t.assigned_to ORDER BY COALESCE(t.deadline, t.created_at) ASC')->fetchAll();
} else {
  $stmt = $pdo->prepare('SELECT t.*, p.full_name as assignee FROM tasks t LEFT JOIN profiles p ON p.id = t.assigned_to WHERE t.assigned_to = :id ORDER BY COALESCE(t.deadline, t.created_at) ASC');
  $stmt->execute([':id' => $u['profile_id']]);
  $tasks = $stmt->fetchAll();
}

render_header('Tasks');
?>
<?php if ($message): ?>
  <div class="alert alert-info my-2"><?= e($message) ?></div><?php endif; ?>
<?php if ($toast): ?>
  <div aria-live="polite" aria-atomic="true" style="position: fixed; top: 16px; right: 16px; z-index: 2000;">
    <div id="taskToast" class="toast" role="alert" aria-live="assertive" aria-atomic="true" data-delay="5000"
      style="cursor:pointer; min-width:280px;">
      <div class="toast-header">
        <i class="fas fa-info-circle text-primary mr-2"></i>
        <strong class="mr-auto"><?= e($toast['title']) ?></strong>
        <small>now</small>
        <button type="button" class="ml-2 mb-1 close" data-dismiss="toast" aria-label="Close"><span
            aria-hidden="true">&times;</span></button>
      </div>
      <div class="toast-body">
        <?= e($toast['text']) ?>
      </div>
    </div>
  </div>
  <script>
    (function () {
      var $t = window.jQuery ? jQuery('#taskToast') : null;
      if ($t && $t.toast) { $t.toast('show'); $t.on('click', function () { window.location = '<?= e($toast['href']) ?>'; }); }
    })();
  </script>
<?php endif; ?>

<div class="card">
  <div class="card-header d-flex align-items-center justify-content-between">
    <h3 class="card-title mb-0">Tasks</h3>
    <?php if (in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist'])): ?>
      <button class="btn btn-sm btn-primary" data-toggle="modal" data-target="#createTaskModal"><i
          class="fas fa-plus"></i> New Task</button>
    <?php endif; ?>
  </div>
  <div class="card-body p-0">
    <table id="tasksTable" class="table table-striped mb-0">
      <thead>
        <tr>
          <th>Title</th>
          <th>Assigned</th>
          <th>Deadline</th>
          <th>Status</th>
          <th class="text-right">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($tasks as $t): ?>
          <tr>
            <td><?= e($t['title'] ?? '') ?></td>
            <td><?= e($t['assignee'] ?? '') ?></td>
            <td><?php $dl = $t['deadline'] ?? '';
            echo $dl ? date('d/m/Y H:i', strtotime($dl)) : '-'; ?></td>
            <td>
              <form method="post" style="display:inline;">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="status">
                <input type="hidden" name="id" value="<?= e($t['id']) ?>">
                <select name="new_status" onchange="this.form.submit()" <?= (!in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist']) && ($t['assigned_to'] ?? '') !== ($u['profile_id'] ?? '')) ? 'disabled' : '' ?>>
                  <?php foreach (["new", "in_progress", "blocked", "done", "cancelled"] as $st): ?>
                    <option value="<?= e($st) ?>" <?= $st === ($t['status'] ?? 'new') ? 'selected' : '' ?>>
                      <?= e(ucwords(str_replace('_', ' ', $st))) ?></option>
                  <?php endforeach; ?>
                </select>
              </form>
            </td>
            <td class="text-right">
              <button class="btn btn-sm btn-outline-secondary" data-toggle="modal"
                data-target="#comments<?= e($t['id']) ?>"><i class="fas fa-comments"></i> Comments</button>
              <?php if (in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist'])): ?>
                <button class="btn btn-sm btn-outline-primary" data-toggle="modal" data-target="#edit<?= e($t['id']) ?>"><i
                    class="fas fa-edit"></i></button>
                <button class="btn btn-sm btn-outline-danger" data-toggle="modal" data-target="#del<?= e($t['id']) ?>"><i
                    class="fas fa-trash"></i></button>
              <?php endif; ?>
            </td>
          </tr>
          <!-- Edit modal (admin) -->
          <?php if (in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist'])): ?>
            <div class="modal fade" id="edit<?= e($t['id']) ?>" tabindex="-1" role="dialog" aria-hidden="true">
              <div class="modal-dialog" role="document">
                <div class="modal-content">
                  <form method="post">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="id" value="<?= e($t['id']) ?>">
                    <div class="modal-header">
                      <h5 class="modal-title">Edit Task</h5><button type="button" class="close"
                        data-dismiss="modal"><span>&times;</span></button>
                    </div>
                    <div class="modal-body">
                      <div class="form-group"><label>Title</label><input class="form-control" name="title"
                          value="<?= e($t['title']) ?>" required></div>
                      <div class="form-group"><label>Assign to</label>
                        <select class="form-control" name="assigned_to" required>
                          <?php foreach ($staff as $s): ?>
                            <option value="<?= e($s['id']) ?>" <?= ($s['id'] === $t['assigned_to']) ? 'selected' : '' ?>>
                              <?= e($s['full_name'] ?: $s['email']) ?></option><?php endforeach; ?>
                        </select>
                      </div>
                      <div class="form-group"><label>Deadline</label><input class="form-control" type="datetime-local"
                          name="deadline"
                          value="<?= $t['deadline'] ? e(date('Y-m-d\TH:i', strtotime($t['deadline']))) : '' ?>"></div>
                      <div class="form-group"><label>Status</label>
                        <select class="form-control" name="status">
                          <?php foreach (["new", "in_progress", "blocked", "done", "cancelled"] as $st): ?>
                            <option value="<?= e($st) ?>" <?= $st === ($t['status'] ?? 'new') ? 'selected' : '' ?>>
                              <?= e(ucwords(str_replace('_', ' ', $st))) ?></option><?php endforeach; ?>
                        </select>
                      </div>
                      <div class="form-group"><label>Task</label><textarea class="form-control" name="description"
                          rows="5"><?= e($t['description'] ?? '') ?></textarea></div>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-secondary"
                        data-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save</button>
                    </div>
                  </form>
                </div>
              </div>
            </div>
            <div class="modal fade" id="del<?= e($t['id']) ?>" tabindex="-1" role="dialog" aria-hidden="true">
              <div class="modal-dialog" role="document">
                <div class="modal-content">
                  <form method="post">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= e($t['id']) ?>">
                    <div class="modal-header">
                      <h5 class="modal-title">Delete Task</h5><button type="button" class="close"
                        data-dismiss="modal"><span>&times;</span></button>
                    </div>
                    <div class="modal-body">Delete task "<?= e($t['title']) ?>"?</div>
                    <div class="modal-footer"><button type="button" class="btn btn-secondary"
                        data-dismiss="modal">Cancel</button><button class="btn btn-danger" type="submit">Delete</button>
                    </div>
                  </form>
                </div>
              </div>
            </div>
          <?php endif; ?>
          <!-- Comments modal -->
          <?php $cm = $pdo->prepare('SELECT c.*, p.full_name FROM task_comments c LEFT JOIN profiles p ON p.id = c.created_by WHERE c.task_id = :id ORDER BY c.created_at DESC');
          $cm->execute([':id' => $t['id']]);
          $comments = $cm->fetchAll(); ?>
          <div class="modal fade" id="comments<?= e($t['id']) ?>" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog modal-lg" role="document">
              <div class="modal-content">
                <div class="modal-header">
                  <h5 class="modal-title">Comments — <?= e($t['title']) ?></h5><button type="button" class="close"
                    data-dismiss="modal"><span>&times;</span></button>
                </div>
                <div class="modal-body">
                  <div class="mb-3">
                    <?php if ($comments):
                      foreach ($comments as $c): ?>
                        <div class="border rounded p-2 mb-2">
                          <div class="small text-muted">By <?= e($c['full_name'] ?: 'Unknown') ?> on
                            <?= e(date('d/m/Y H:i', strtotime($c['created_at'] ?? 'now'))) ?></div>
                          <div><?= nl2br(e($c['comment'] ?? '')) ?></div>
                          <?php if (in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist'])): ?>
                            <form method="post" class="mt-1">
                              <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                              <input type="hidden" name="action" value="delete_comment">
                              <input type="hidden" name="comment_id" value="<?= e($c['id']) ?>">
                              <button class="btn btn-sm btn-outline-danger" type="submit"><i class="fas fa-trash"></i>
                                Delete</button>
                            </form>
                          <?php endif; ?>
                        </div>
                      <?php endforeach; else: ?>
                      <div class="text-muted">No comments yet.</div>
                    <?php endif; ?>
                  </div>
                  <form method="post">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="add_comment">
                    <input type="hidden" name="task_id" value="<?= e($t['id']) ?>">
                    <div class="form-group">
                      <label>Add comment</label>
                      <textarea class="form-control" name="comment" rows="3" required></textarea>
                    </div>
                    <button class="btn btn-primary" type="submit">Add Comment</button>
                  </form>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if (in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist'])): ?>
  <!-- Create Task Modal -->
  <div class="modal fade" id="createTaskModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
      <div class="modal-content">
        <form method="post">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="create">
          <div class="modal-header">
            <h5 class="modal-title">New Task</h5><button type="button" class="close"
              data-dismiss="modal"><span>&times;</span></button>
          </div>
          <div class="modal-body">
            <div class="form-group"><label>Task title</label><input class="form-control" name="title" required></div>
            <div class="form-group"><label>Assign to</label>
              <select class="form-control" name="assigned_to" required>
                <option value="">Select staff...</option>
                <?php foreach ($staff as $s):
                  if (($s['role'] ?? 'staff') !== 'superadmin' || true): ?>
                    <option value="<?= e($s['id']) ?>"><?= e($s['full_name'] ?: $s['email']) ?></option>
                  <?php endif; endforeach; ?>
              </select>
            </div>
            <div class="form-group"><label>Deadline</label><input class="form-control" type="datetime-local"
                name="deadline"></div>
            <div class="form-group"><label>Task</label><textarea class="form-control" name="description"
                rows="5"></textarea></div>
          </div>
          <div class="modal-footer"><button type="button" class="btn btn-secondary"
              data-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Create</button></div>
        </form>
      </div>
    </div>
  </div>
<?php endif; ?>

<script>
  (function () {
    function initDT() {
      if (window.jQuery && jQuery.fn && jQuery.fn.DataTable) {
        jQuery('#tasksTable').DataTable({
          pageLength: 10,
          order: [],
          lengthMenu: [[10, 25, 50, -1], [10, 25, 50, 'All']],
          autoWidth: false,
          retrieve: true,
          language: { emptyTable: 'No tasks found.' },
        });
        return true;
      }
      return false;
    }
    if (!initDT()) { window.addEventListener('load', function () { setTimeout(initDT, 0); }); }
  })();
</script>

<?php render_footer();
