<?php
declare(strict_types=1);
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../src/activity_logger.php';

$u       = current_user();
$isAdmin = in_array($u['role'], ['superadmin', 'it specialist']);
$message = ''; $msgType = 'success';
$now     = date('Y-m-d H:i:s');

$selMonth = (int)($_GET['month'] ?? date('n'));
$selYear  = (int)($_GET['year']  ?? date('Y'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'save' && $isAdmin) {
        $staffId    = trim($_POST['staff_id'] ?? '');
        $basic      = (float)($_POST['basic_salary'] ?? 0);
        $incentives = (float)($_POST['incentives'] ?? 0);
        $deductions = (float)($_POST['deductions'] ?? 0);
        $notes      = trim($_POST['notes'] ?? '') ?: null;
        $month      = (int)($_POST['month'] ?? $selMonth);
        $year       = (int)($_POST['year']  ?? $selYear);

        $chk = $pdo->prepare('SELECT id FROM staff_salary WHERE staff_id=:sid AND month=:m AND year=:y');
        $chk->execute([':sid'=>$staffId,':m'=>$month,':y'=>$year]);
        $existing = $chk->fetch();
        if ($existing) {
            $pdo->prepare('UPDATE staff_salary SET basic_salary=:b,incentives=:i,deductions=:d,notes=:n,updated_at=:ua WHERE id=:id')
                ->execute([':b'=>$basic,':i'=>$incentives,':d'=>$deductions,':n'=>$notes,':ua'=>$now,':id'=>$existing['id']]);
        } else {
            $pdo->prepare('INSERT INTO staff_salary (id,staff_id,month,year,basic_salary,incentives,deductions,notes,created_by,created_at,updated_at) VALUES (:id,:sid,:m,:y,:b,:i,:d,:n,:cb,:ca,:ua)')
                ->execute([':id'=>uuid(),':sid'=>$staffId,':m'=>$month,':y'=>$year,':b'=>$basic,':i'=>$incentives,':d'=>$deductions,':n'=>$notes,':cb'=>$u['profile_id'],':ca'=>$now,':ua'=>$now]);
        }
        log_activity($pdo, 'salary_save', "Saved salary for staff month $month/$year", null, $staffId, $u);
        $message = 'Salary saved.';
    } elseif ($action === 'delete' && $isAdmin) {
        $pdo->prepare('DELETE FROM staff_salary WHERE id=:id')->execute([':id'=>$_POST['id']]);
        $message = 'Record deleted.';
    }
}

$currency = get_setting($pdo, 'currency', 'AED');
$months   = ['January','February','March','April','May','June','July','August','September','October','November','December'];

// Staff list — admin sees all, staff sees only own row
if ($isAdmin) {
    $staffList = $pdo->query("SELECT id, full_name FROM profiles ORDER BY full_name")->fetchAll();
    $salStmt = $pdo->prepare('SELECT ss.*, p.full_name FROM staff_salary ss JOIN profiles p ON p.id=ss.staff_id WHERE ss.month=:m AND ss.year=:y ORDER BY p.full_name');
    $salStmt->execute([':m'=>$selMonth,':y'=>$selYear]);
} else {
    $myId = $u['profile_id'];
    $sl = $pdo->prepare("SELECT id, full_name FROM profiles WHERE id=:id");
    $sl->execute([':id'=>$myId]);
    $staffList = $sl->fetchAll();
    $salStmt = $pdo->prepare('SELECT ss.*, p.full_name FROM staff_salary ss JOIN profiles p ON p.id=ss.staff_id WHERE ss.month=:m AND ss.year=:y AND ss.staff_id=:sid ORDER BY p.full_name');
    $salStmt->execute([':m'=>$selMonth,':y'=>$selYear,':sid'=>$myId]);
}
$salMap = [];
foreach ($salStmt->fetchAll() as $r) $salMap[$r['staff_id']] = $r;

render_header('Salary & Incentives');
?>
<?php if ($message): ?><div class="alert alert-<?= e($msgType) ?> alert-dismissible"><?= e($message) ?><button type="button" class="close" data-dismiss="alert"><span>&times;</span></button></div><?php endif; ?>

<div class="card card-outline card-primary">
  <div class="card-header d-flex align-items-center justify-content-between flex-wrap">
    <h3 class="card-title mb-0"><i class="fas fa-money-bill-wave mr-2"></i>Salary & Incentives</h3>
    <div class="d-flex align-items-center mt-2 mt-md-0">
      <form method="get" class="form-inline mr-2">
        <input type="hidden" name="page" value="salary">
        <select name="month" class="form-control form-control-sm mr-1">
          <?php foreach ($months as $i => $m): ?><option value="<?= $i+1 ?>" <?= ($i+1)===$selMonth?'selected':'' ?>><?= $m ?></option><?php endforeach; ?>
        </select>
        <input type="number" name="year" value="<?= $selYear ?>" class="form-control form-control-sm mr-1" style="width:90px;" min="2020" max="2099">
        <button class="btn btn-sm btn-primary">Go</button>
      </form>
      <?php if ($isAdmin): ?>
        <button class="btn btn-sm btn-success" data-toggle="modal" data-target="#salaryModal" id="addSalaryBtn"><i class="fas fa-plus mr-1"></i>Add</button>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-header"><h3 class="card-title"><?= e($months[$selMonth-1].' '.$selYear) ?></h3></div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-striped mb-0">
        <thead class="thead-light"><tr><th>Staff</th><th>Basic Salary</th><th>Incentives</th><th>Deductions</th><th>Net Pay</th><th>Notes</th><?php if($isAdmin):?><th></th><?php endif;?></tr></thead>
        <tbody>
          <?php foreach ($staffList as $s): $sal = $salMap[$s['id']] ?? null; $net = $sal ? ($sal['basic_salary']+$sal['incentives']-$sal['deductions']) : null; ?>
            <tr>
              <td><?= e($s['full_name']) ?></td>
              <td><?= $sal ? e($currency).' '.number_format((float)$sal['basic_salary'],2) : '<span class="text-muted">—</span>' ?></td>
              <td><?= $sal ? '<span class="text-success">'.e($currency).' '.number_format((float)$sal['incentives'],2).'</span>' : '<span class="text-muted">—</span>' ?></td>
              <td><?= $sal && $sal['deductions']>0 ? '<span class="text-danger">'.e($currency).' '.number_format((float)$sal['deductions'],2).'</span>' : '<span class="text-muted">—</span>' ?></td>
              <td><?= $net!==null ? '<strong>'.e($currency).' '.number_format($net,2).'</strong>' : '<span class="text-muted">—</span>' ?></td>
              <td class="small text-muted"><?= $sal ? e($sal['notes'] ?? '') : '' ?></td>
              <?php if ($isAdmin): ?>
                <td>
                  <?php if ($sal): ?>
                    <button class="btn btn-xs btn-outline-primary edit-sal"
                      data-id="<?= e($sal['id']) ?>" data-staff="<?= e($s['id']) ?>" data-name="<?= e($s['full_name']) ?>"
                      data-basic="<?= e($sal['basic_salary']) ?>" data-inc="<?= e($sal['incentives']) ?>"
                      data-ded="<?= e($sal['deductions']) ?>" data-notes="<?= e($sal['notes']??'') ?>"
                      data-toggle="modal" data-target="#salaryModal"><i class="fas fa-edit"></i></button>
                    <form method="post" style="display:inline;" onsubmit="return confirm('Delete?')">
                      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= e($sal['id']) ?>">
                      <button class="btn btn-xs btn-outline-danger"><i class="fas fa-trash"></i></button>
                    </form>
                  <?php else: ?>
                    <button class="btn btn-xs btn-primary add-sal" data-staff="<?= e($s['id']) ?>" data-name="<?= e($s['full_name']) ?>" data-toggle="modal" data-target="#salaryModal"><i class="fas fa-plus"></i></button>
                  <?php endif; ?>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php if ($isAdmin): ?>
<div class="modal fade" id="salaryModal" tabindex="-1" role="dialog">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title">Salary Entry — <span id="salModalName"></span></h5>
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button></div>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="staff_id" id="salStaffId">
        <input type="hidden" name="month" value="<?= $selMonth ?>">
        <input type="hidden" name="year" value="<?= $selYear ?>">
        <div class="modal-body">
          <div class="form-row">
            <div class="form-group col-4"><label>Basic Salary</label><input type="number" step="0.01" class="form-control" name="basic_salary" id="salBasic" min="0"></div>
            <div class="form-group col-4"><label>Incentives</label><input type="number" step="0.01" class="form-control" name="incentives" id="salInc" min="0" value="0"></div>
            <div class="form-group col-4"><label>Deductions</label><input type="number" step="0.01" class="form-control" name="deductions" id="salDed" min="0" value="0"></div>
          </div>
          <div class="form-group"><label>Notes</label><textarea class="form-control" name="notes" id="salNotes" rows="2"></textarea></div>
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
document.querySelectorAll('.edit-sal,.add-sal').forEach(function(btn){
  btn.addEventListener('click',function(){
    document.getElementById('salStaffId').value=this.dataset.staff||'';
    document.getElementById('salModalName').textContent=this.dataset.name||'';
    document.getElementById('salBasic').value=this.dataset.basic||'';
    document.getElementById('salInc').value=this.dataset.inc||0;
    document.getElementById('salDed').value=this.dataset.ded||0;
    document.getElementById('salNotes').value=this.dataset.notes||'';
  });
});
document.getElementById('addSalaryBtn')?.addEventListener('click',function(){
  document.getElementById('salStaffId').value='';
  document.getElementById('salModalName').textContent='Select staff below';
  document.getElementById('salBasic').value='';
  document.getElementById('salInc').value=0;
  document.getElementById('salDed').value=0;
  document.getElementById('salNotes').value='';
});
</script>
<?php endif; ?>
<?php render_footer(); ?>
