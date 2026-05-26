<?php
declare(strict_types=1);
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../src/activity_logger.php';

require_superadmin();

$u       = current_user();
$message = ''; $msgType = 'success';
$now     = date('Y-m-d H:i:s');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $id   = trim($_POST['id'] ?? '');
        $name = trim($_POST['name'] ?? '');
        if ($name === '') {
            $message = 'Name is required.'; $msgType = 'danger';
        } elseif ($id) {
            $pdo->prepare('UPDATE sales_types SET name=:n WHERE id=:id')
                ->execute([':n'=>$name,':id'=>$id]);
            $message = 'Sales type updated.';
        } else {
            $chk = $pdo->prepare('SELECT id FROM sales_types WHERE name=:n');
            $chk->execute([':n'=>$name]);
            if ($chk->fetch()) {
                $message = 'This sales type already exists.'; $msgType = 'warning';
            } else {
                $pdo->prepare('INSERT INTO sales_types (id,name,created_by,created_at,updated_at) VALUES (:id,:n,:cb,:ca,:ua)')
                    ->execute([':id'=>uuid(),':n'=>$name,':cb'=>$u['profile_id'],':ca'=>$now,':ua'=>$now]);
                $message = 'Sales type added.';
            }
        }
        log_activity($pdo, 'sales_type_save', "Saved sales type: $name", null, null, $u);
    } elseif ($action === 'delete') {
        $pdo->prepare('DELETE FROM sales_types WHERE id=:id')->execute([':id'=>$_POST['id']]);
        $message = 'Sales type deleted.'; $msgType = 'warning';
    }
}

$rows = $pdo->query('SELECT * FROM sales_types ORDER BY name')->fetchAll();

render_header('Sales Types');
?>
<?php if ($message): ?><div class="alert alert-<?= e($msgType) ?> alert-dismissible"><?= e($message) ?><button type="button" class="close" data-dismiss="alert"><span>&times;</span></button></div><?php endif; ?>

<div class="card card-outline card-primary">
  <div class="card-header d-flex align-items-center justify-content-between">
    <h3 class="card-title mb-0"><i class="fas fa-tags mr-2"></i>Sales Types</h3>
    <button class="btn btn-sm btn-success" data-toggle="modal" data-target="#stModal" id="addStBtn"><i class="fas fa-plus mr-1"></i>Add</button>
  </div>
</div>

<div class="card">
  <div class="card-body p-0">
    <table class="table table-striped mb-0">
      <thead class="thead-light"><tr><th>#</th><th>Name</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($rows as $i => $r): ?>
          <tr>
            <td><?= $i+1 ?></td>
            <td><?= e($r['name']) ?></td>
            <td>
              <button class="btn btn-xs btn-outline-primary edit-st"
                data-id="<?= e($r['id']) ?>" data-name="<?= e($r['name']) ?>"
                data-toggle="modal" data-target="#stModal"><i class="fas fa-edit"></i></button>
              <form method="post" style="display:inline;" onsubmit="return confirm('Delete this sales type?')">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                <button class="btn btn-xs btn-outline-danger"><i class="fas fa-trash"></i></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="3" class="text-center text-muted py-3">No sales types yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal fade" id="stModal" tabindex="-1" role="dialog">
  <div class="modal-dialog modal-sm" role="document">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title" id="stModalTitle">Add Sales Type</h5>
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button></div>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" id="stId">
        <div class="modal-body">
          <div class="form-group mb-0">
            <label>Name</label>
            <input type="text" class="form-control" name="name" id="stName" placeholder="e.g. Direct, Referral, Online" required>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i>Save</button>
        </div>
      </form>
    </div>
  </div>
</div>
<script>
document.getElementById('addStBtn').addEventListener('click',function(){
  document.getElementById('stId').value='';
  document.getElementById('stModalTitle').textContent='Add Sales Type';
  document.getElementById('stName').value='';
});
document.querySelectorAll('.edit-st').forEach(function(btn){
  btn.addEventListener('click',function(){
    document.getElementById('stId').value=this.dataset.id;
    document.getElementById('stModalTitle').textContent='Edit Sales Type';
    document.getElementById('stName').value=this.dataset.name;
  });
});
</script>
<?php render_footer(); ?>
