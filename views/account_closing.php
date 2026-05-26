<?php
declare(strict_types=1);
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../src/activity_logger.php';

$u       = current_user();
$isAdmin = in_array($u['role'], ['superadmin', 'it specialist']);
$message = ''; $msgType = 'success';
$now     = date('Y-m-d H:i:s');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $id          = trim($_POST['id'] ?? '');
        $closeDate   = trim($_POST['close_date'] ?? date('Y-m-d'));
        $openBal     = (float)($_POST['opening_balance'] ?? 0);
        $totalIncome = (float)($_POST['total_income'] ?? 0);
        $totalExp    = (float)($_POST['total_expense'] ?? 0);
        $closeBal    = $openBal + $totalIncome - $totalExp;
        $notes       = trim($_POST['notes'] ?? '') ?: null;

        if ($id) {
            $pdo->prepare('UPDATE account_closing SET closing_date=:cd,opening_balance=:ob,total_income=:ti,total_expense=:te,closing_balance=:cb2,notes=:n,updated_at=:ua WHERE id=:id')
                ->execute([':cd'=>$closeDate,':ob'=>$openBal,':ti'=>$totalIncome,':te'=>$totalExp,':cb2'=>$closeBal,':n'=>$notes,':ua'=>$now,':id'=>$id]);
            $message = 'Record updated.';
        } else {
            $pdo->prepare('INSERT INTO account_closing (id,closing_date,opening_balance,total_income,total_expense,closing_balance,notes,created_by,created_at,updated_at) VALUES (:id,:cd,:ob,:ti,:te,:cb2,:n,:cbr,:ca,:ua)')
                ->execute([':id'=>uuid(),':cd'=>$closeDate,':ob'=>$openBal,':ti'=>$totalIncome,':te'=>$totalExp,':cb2'=>$closeBal,':n'=>$notes,':cbr'=>$u['profile_id'],':ca'=>$now,':ua'=>$now]);
            $message = 'Closing entry added.';
        }
        log_activity($pdo, 'account_closing_save', "Saved account closing for $closeDate", null, null, $u);
    } elseif ($action === 'delete') {
        $pdo->prepare('DELETE FROM account_closing WHERE id=:id')->execute([':id'=>$_POST['id']]);
        $message = 'Record deleted.'; $msgType = 'warning';
    }
}

$selMonth = (int)($_GET['month'] ?? date('n'));
$selYear  = (int)($_GET['year']  ?? date('Y'));
$monthStart = sprintf('%04d-%02d-01', $selYear, $selMonth);
$monthEnd   = date('Y-m-t', strtotime($monthStart));
$currency   = get_setting($pdo, 'currency', 'AED');
$months     = ['January','February','March','April','May','June','July','August','September','October','November','December'];

$rows = $pdo->prepare('SELECT * FROM account_closing WHERE closing_date BETWEEN :s AND :e ORDER BY closing_date DESC');
$rows->execute([':s'=>$monthStart,':e'=>$monthEnd]);
$rows = $rows->fetchAll();

$totIncome  = array_sum(array_column($rows, 'total_income'));
$totExpense = array_sum(array_column($rows, 'total_expense'));
$netBalance = $totIncome - $totExpense;

render_header('Daily Closing of Accounts');
?>
<?php if ($message): ?><div class="alert alert-<?= e($msgType) ?> alert-dismissible"><?= e($message) ?><button type="button" class="close" data-dismiss="alert"><span>&times;</span></button></div><?php endif; ?>

<div class="card card-outline card-primary">
  <div class="card-header d-flex align-items-center justify-content-between flex-wrap">
    <h3 class="card-title mb-0"><i class="fas fa-cash-register mr-2"></i>Daily Closing of Accounts</h3>
    <div class="d-flex align-items-center mt-2 mt-md-0">
      <form method="get" class="form-inline mr-2">
        <input type="hidden" name="page" value="account_closing">
        <select name="month" class="form-control form-control-sm mr-1">
          <?php foreach ($months as $i => $m): ?><option value="<?= $i+1 ?>" <?= ($i+1)===$selMonth?'selected':'' ?>><?= $m ?></option><?php endforeach; ?>
        </select>
        <input type="number" name="year" value="<?= $selYear ?>" class="form-control form-control-sm mr-1" style="width:90px;" min="2020" max="2099">
        <button class="btn btn-sm btn-primary">Go</button>
      </form>
      <button class="btn btn-sm btn-success" data-toggle="modal" data-target="#closingModal" id="addClosingBtn"><i class="fas fa-plus mr-1"></i>Add Entry</button>
    </div>
  </div>
</div>

<div class="row">
  <div class="col-6 col-md-3">
    <div class="info-box"><span class="info-box-icon bg-success"><i class="fas fa-arrow-up"></i></span>
      <div class="info-box-content"><span class="info-box-text">Total Income</span>
        <span class="info-box-number"><?= e($currency) ?> <?= number_format($totIncome, 2) ?></span></div></div>
  </div>
  <div class="col-6 col-md-3">
    <div class="info-box"><span class="info-box-icon bg-danger"><i class="fas fa-arrow-down"></i></span>
      <div class="info-box-content"><span class="info-box-text">Total Expense</span>
        <span class="info-box-number"><?= e($currency) ?> <?= number_format($totExpense, 2) ?></span></div></div>
  </div>
  <div class="col-6 col-md-3">
    <div class="info-box"><span class="info-box-icon bg-<?= $netBalance >= 0 ? 'primary' : 'warning' ?>"><i class="fas fa-balance-scale"></i></span>
      <div class="info-box-content"><span class="info-box-text">Net Balance</span>
        <span class="info-box-number"><?= e($currency) ?> <?= number_format($netBalance, 2) ?></span></div></div>
  </div>
  <div class="col-6 col-md-3">
    <div class="info-box"><span class="info-box-icon bg-info"><i class="fas fa-calendar-check"></i></span>
      <div class="info-box-content"><span class="info-box-text">Entries</span>
        <span class="info-box-number"><?= count($rows) ?></span></div></div>
  </div>
</div>

<div class="card">
  <div class="card-header d-flex justify-content-between">
    <h3 class="card-title"><?= e($months[$selMonth-1].' '.$selYear) ?></h3>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-striped mb-0">
        <thead class="thead-light"><tr><th>Date</th><th>Opening Balance</th><th>Total Income</th><th>Total Expense</th><th>Closing Balance</th><th>Notes</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><?= e(date('d M Y', strtotime($r['closing_date']))) ?></td>
              <td><?= e($currency) ?> <?= number_format((float)$r['opening_balance'], 2) ?></td>
              <td class="text-success"><strong><?= e($currency) ?> <?= number_format((float)$r['total_income'], 2) ?></strong></td>
              <td class="text-danger"><strong><?= e($currency) ?> <?= number_format((float)$r['total_expense'], 2) ?></strong></td>
              <td><strong><?= e($currency) ?> <?= number_format((float)$r['closing_balance'], 2) ?></strong></td>
              <td class="small text-muted"><?= e($r['notes'] ?? '') ?></td>
              <td>
                <button class="btn btn-xs btn-outline-primary edit-closing"
                  data-id="<?= e($r['id']) ?>" data-date="<?= e($r['closing_date']) ?>"
                  data-ob="<?= e($r['opening_balance']) ?>" data-ti="<?= e($r['total_income']) ?>"
                  data-te="<?= e($r['total_expense']) ?>" data-notes="<?= e($r['notes']??'') ?>"
                  data-toggle="modal" data-target="#closingModal"><i class="fas fa-edit"></i></button>
                <form method="post" style="display:inline;" onsubmit="return confirm('Delete this entry?')">
                  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                  <button class="btn btn-xs btn-outline-danger"><i class="fas fa-trash"></i></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-3">No entries this month.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="modal fade" id="closingModal" tabindex="-1" role="dialog">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title" id="closingModalTitle">Add Closing Entry</h5>
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button></div>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" id="closingId">
        <div class="modal-body">
          <div class="form-group">
            <label>Date</label>
            <input type="date" class="form-control" name="close_date" id="closingDate" value="<?= date('Y-m-d') ?>" required>
          </div>
          <div class="form-row">
            <div class="form-group col-6">
              <label>Opening Balance (<?= e($currency) ?>)</label>
              <input type="number" step="0.01" class="form-control" name="opening_balance" id="closingOB" min="0" value="0">
            </div>
            <div class="form-group col-6">
              <label>Total Income (<?= e($currency) ?>)</label>
              <input type="number" step="0.01" class="form-control" name="total_income" id="closingTI" min="0" value="0" oninput="calcClosing()">
            </div>
          </div>
          <div class="form-row">
            <div class="form-group col-6">
              <label>Total Expense (<?= e($currency) ?>)</label>
              <input type="number" step="0.01" class="form-control" name="total_expense" id="closingTE" min="0" value="0" oninput="calcClosing()">
            </div>
            <div class="form-group col-6">
              <label>Closing Balance (<?= e($currency) ?>)</label>
              <input type="number" step="0.01" class="form-control" name="closing_balance_display" id="closingCB" readonly style="background:#f4f6f9;">
            </div>
          </div>
          <div class="form-group">
            <label>Notes</label>
            <textarea class="form-control" name="notes" id="closingNotes" rows="2"></textarea>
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
function calcClosing(){
  var ob = parseFloat(document.getElementById('closingOB').value)||0;
  var ti = parseFloat(document.getElementById('closingTI').value)||0;
  var te = parseFloat(document.getElementById('closingTE').value)||0;
  document.getElementById('closingCB').value = (ob+ti-te).toFixed(2);
}
document.getElementById('closingOB').addEventListener('input', calcClosing);

document.getElementById('addClosingBtn').addEventListener('click',function(){
  document.getElementById('closingId').value='';
  document.getElementById('closingModalTitle').textContent='Add Closing Entry';
  document.getElementById('closingDate').value='<?= date('Y-m-d') ?>';
  ['closingOB','closingTI','closingTE'].forEach(function(id){document.getElementById(id).value='0';});
  document.getElementById('closingCB').value='0.00';
  document.getElementById('closingNotes').value='';
});
document.querySelectorAll('.edit-closing').forEach(function(btn){
  btn.addEventListener('click',function(){
    document.getElementById('closingId').value=this.dataset.id;
    document.getElementById('closingModalTitle').textContent='Edit Closing Entry';
    document.getElementById('closingDate').value=this.dataset.date;
    document.getElementById('closingOB').value=this.dataset.ob;
    document.getElementById('closingTI').value=this.dataset.ti;
    document.getElementById('closingTE').value=this.dataset.te;
    document.getElementById('closingNotes').value=this.dataset.notes;
    calcClosing();
  });
});
</script>
<?php render_footer(); ?>
