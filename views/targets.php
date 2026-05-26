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
        $staffId  = trim($_POST['staff_id'] ?? '');
        $tLeads   = (int)($_POST['target_leads'] ?? 0);
        $aLeads   = (int)($_POST['achieved_leads'] ?? 0);
        $tSales   = (float)($_POST['target_sales'] ?? 0);
        $aSales   = (float)($_POST['achieved_sales'] ?? 0);
        $notes    = trim($_POST['notes'] ?? '') ?: null;
        $month    = (int)($_POST['month'] ?? $selMonth);
        $year     = (int)($_POST['year']  ?? $selYear);

        $chk = $pdo->prepare('SELECT id FROM staff_targets WHERE staff_id=:sid AND month=:m AND year=:y');
        $chk->execute([':sid'=>$staffId,':m'=>$month,':y'=>$year]);
        $existing = $chk->fetch();
        if ($existing) {
            $pdo->prepare('UPDATE staff_targets SET target_leads=:tl,achieved_leads=:al,target_sales=:ts,achieved_sales=:as,notes=:n,updated_at=:ua WHERE id=:id')
                ->execute([':tl'=>$tLeads,':al'=>$aLeads,':ts'=>$tSales,':as'=>$aSales,':n'=>$notes,':ua'=>$now,':id'=>$existing['id']]);
        } else {
            $pdo->prepare('INSERT INTO staff_targets (id,staff_id,month,year,target_leads,achieved_leads,target_sales,achieved_sales,notes,created_by,created_at,updated_at) VALUES (:id,:sid,:m,:y,:tl,:al,:ts,:as,:n,:cb,:ca,:ua)')
                ->execute([':id'=>uuid(),':sid'=>$staffId,':m'=>$month,':y'=>$year,':tl'=>$tLeads,':al'=>$aLeads,':ts'=>$tSales,':as'=>$aSales,':n'=>$notes,':cb'=>$u['profile_id'],':ca'=>$now,':ua'=>$now]);
        }
        log_activity($pdo, 'target_save', "Saved targets for staff $month/$year", null, $staffId, $u);
        $message = 'Target saved.';
    } elseif ($action === 'delete' && $isAdmin) {
        $pdo->prepare('DELETE FROM staff_targets WHERE id=:id')->execute([':id'=>$_POST['id']]);
        $message = 'Record deleted.';
    }
}

$currency  = get_setting($pdo, 'currency', 'AED');
$months    = ['January','February','March','April','May','June','July','August','September','October','November','December'];

if ($isAdmin) {
    $staffList = $pdo->query("SELECT id, full_name FROM profiles ORDER BY full_name")->fetchAll();
    $tgStmt = $pdo->prepare('SELECT st.*, p.full_name FROM staff_targets st JOIN profiles p ON p.id=st.staff_id WHERE st.month=:m AND st.year=:y ORDER BY p.full_name');
    $tgStmt->execute([':m'=>$selMonth,':y'=>$selYear]);
} else {
    $myId = $u['profile_id'];
    $staffList = $pdo->prepare("SELECT id, full_name FROM profiles WHERE id=:id");
    $staffList->execute([':id'=>$myId]);
    $staffList = $staffList->fetchAll();
    $tgStmt = $pdo->prepare('SELECT st.*, p.full_name FROM staff_targets st JOIN profiles p ON p.id=st.staff_id WHERE st.month=:m AND st.year=:y AND st.staff_id=:sid ORDER BY p.full_name');
    $tgStmt->execute([':m'=>$selMonth,':y'=>$selYear,':sid'=>$myId]);
}
$tgMap = [];
foreach ($tgStmt->fetchAll() as $r) $tgMap[$r['staff_id']] = $r;

function pct(float $achieved, float $target): string {
    if ($target <= 0) return '—';
    $p = min(100, round($achieved / $target * 100));
    $cls = $p >= 100 ? 'success' : ($p >= 50 ? 'warning' : 'danger');
    return '<div class="progress" style="height:18px;"><div class="progress-bar bg-'.$cls.'" style="width:'.$p.'%">'.$p.'%</div></div>';
}

render_header('Targets');
?>
<?php if ($message): ?><div class="alert alert-<?= e($msgType) ?> alert-dismissible"><?= e($message) ?><button type="button" class="close" data-dismiss="alert"><span>&times;</span></button></div><?php endif; ?>

<div class="card card-outline card-primary">
  <div class="card-header d-flex align-items-center justify-content-between flex-wrap">
    <h3 class="card-title mb-0"><i class="fas fa-bullseye mr-2"></i>Target Achieved</h3>
    <div class="d-flex align-items-center mt-2 mt-md-0">
      <form method="get" class="form-inline mr-2">
        <input type="hidden" name="page" value="targets">
        <select name="month" class="form-control form-control-sm mr-1">
          <?php foreach ($months as $i => $m): ?><option value="<?= $i+1 ?>" <?= ($i+1)===$selMonth?'selected':'' ?>><?= $m ?></option><?php endforeach; ?>
        </select>
        <input type="number" name="year" value="<?= $selYear ?>" class="form-control form-control-sm mr-1" style="width:90px;" min="2020" max="2099">
        <button class="btn btn-sm btn-primary">Go</button>
      </form>
      <?php if ($isAdmin): ?><button class="btn btn-sm btn-success" data-toggle="modal" data-target="#targetModal"><i class="fas fa-plus mr-1"></i>Add</button><?php endif; ?>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-header"><h3 class="card-title"><?= e($months[$selMonth-1].' '.$selYear) ?></h3></div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-striped mb-0">
        <thead class="thead-light"><tr><th>Staff</th><th>Leads Target</th><th>Leads Achieved</th><th>Leads Progress</th><th>Sales Target</th><th>Sales Achieved</th><th>Sales Progress</th><?php if($isAdmin):?><th></th><?php endif;?></tr></thead>
        <tbody>
          <?php foreach ($staffList as $s): $t = $tgMap[$s['id']] ?? null; ?>
            <tr>
              <td><?= e($s['full_name']) ?></td>
              <td><?= $t ? (int)$t['target_leads'] : '—' ?></td>
              <td><?= $t ? (int)$t['achieved_leads'] : '—' ?></td>
              <td><?= $t ? pct((float)$t['achieved_leads'],(float)$t['target_leads']) : '—' ?></td>
              <td><?= $t ? e($currency).' '.number_format((float)$t['target_sales'],2) : '—' ?></td>
              <td><?= $t ? e($currency).' '.number_format((float)$t['achieved_sales'],2) : '—' ?></td>
              <td><?= $t ? pct((float)$t['achieved_sales'],(float)$t['target_sales']) : '—' ?></td>
              <?php if ($isAdmin): ?>
                <td>
                  <?php if ($t): ?>
                    <button class="btn btn-xs btn-outline-primary edit-tg"
                      data-id="<?= e($t['id']) ?>" data-staff="<?= e($s['id']) ?>" data-name="<?= e($s['full_name']) ?>"
                      data-tl="<?= (int)$t['target_leads'] ?>" data-al="<?= (int)$t['achieved_leads'] ?>"
                      data-ts="<?= e($t['target_sales']) ?>" data-as2="<?= e($t['achieved_sales']) ?>"
                      data-notes="<?= e($t['notes']??'') ?>" data-toggle="modal" data-target="#targetModal"><i class="fas fa-edit"></i></button>
                    <form method="post" style="display:inline;" onsubmit="return confirm('Delete?')">
                      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= e($t['id']) ?>">
                      <button class="btn btn-xs btn-outline-danger"><i class="fas fa-trash"></i></button>
                    </form>
                  <?php else: ?>
                    <button class="btn btn-xs btn-primary add-tg" data-staff="<?= e($s['id']) ?>" data-name="<?= e($s['full_name']) ?>" data-toggle="modal" data-target="#targetModal"><i class="fas fa-plus"></i></button>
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
<div class="modal fade" id="targetModal" tabindex="-1" role="dialog">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title">Set Target — <span id="tgModalName"></span></h5>
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button></div>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="staff_id" id="tgStaffId">
        <input type="hidden" name="month" value="<?= $selMonth ?>">
        <input type="hidden" name="year" value="<?= $selYear ?>">
        <div class="modal-body">
          <div class="form-row">
            <div class="form-group col-6"><label>Target Leads</label><input type="number" class="form-control" name="target_leads" id="tgTL" min="0" value="0"></div>
            <div class="form-group col-6"><label>Achieved Leads</label><input type="number" class="form-control" name="achieved_leads" id="tgAL" min="0" value="0"></div>
          </div>
          <div class="form-row">
            <div class="form-group col-6"><label>Target Sales (<?= e($currency) ?>)</label><input type="number" step="0.01" class="form-control" name="target_sales" id="tgTS" min="0" value="0"></div>
            <div class="form-group col-6"><label>Achieved Sales (<?= e($currency) ?>)</label><input type="number" step="0.01" class="form-control" name="achieved_sales" id="tgAS" min="0" value="0"></div>
          </div>
          <div class="form-group"><label>Notes</label><textarea class="form-control" name="notes" id="tgNotes" rows="2"></textarea></div>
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
document.querySelectorAll('.edit-tg,.add-tg').forEach(function(btn){
  btn.addEventListener('click',function(){
    document.getElementById('tgStaffId').value=this.dataset.staff||'';
    document.getElementById('tgModalName').textContent=this.dataset.name||'';
    document.getElementById('tgTL').value=this.dataset.tl||0;
    document.getElementById('tgAL').value=this.dataset.al||0;
    document.getElementById('tgTS').value=this.dataset.ts||0;
    document.getElementById('tgAS').value=this.dataset.as2||0;
    document.getElementById('tgNotes').value=this.dataset.notes||'';
  });
});
</script>
<?php endif; ?>
<?php render_footer(); ?>
