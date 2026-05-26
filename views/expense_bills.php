<?php
declare(strict_types=1);
require_superadmin();
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../src/activity_logger.php';

$u   = current_user();
$now = date('Y-m-d H:i:s');
$message = ''; $msgType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $id       = trim($_POST['id'] ?? '');
        $billNo   = trim($_POST['bill_no'] ?? '') ?: null;
        $category = trim($_POST['category'] ?? '') ?: null;
        $amount   = (float)($_POST['amount'] ?? 0);
        $date     = trim($_POST['expense_date'] ?? date('Y-m-d'));
        $desc     = trim($_POST['description'] ?? '') ?: null;
        if ($id) {
            $pdo->prepare('UPDATE expense_bills SET bill_no=:bn,category=:c,amount=:a,expense_date=:d,description=:ds,updated_at=:ua WHERE id=:id')
                ->execute([':bn'=>$billNo,':c'=>$category,':a'=>$amount,':d'=>$date,':ds'=>$desc,':ua'=>$now,':id'=>$id]);
            $message = 'Expense updated.';
        } else {
            $pdo->prepare('INSERT INTO expense_bills (id,bill_no,category,amount,expense_date,description,created_by,created_at,updated_at) VALUES (:id,:bn,:c,:a,:d,:ds,:cb,:ca,:ua)')
                ->execute([':id'=>uuid(),':bn'=>$billNo,':c'=>$category,':a'=>$amount,':d'=>$date,':ds'=>$desc,':cb'=>$u['profile_id'],':ca'=>$now,':ua'=>$now]);
            $message = 'Expense added.';
        }
        log_activity($pdo, 'expense_bill_save', "Saved expense bill", null, null, $u);
    } elseif ($action === 'delete') {
        $pdo->prepare('DELETE FROM expense_bills WHERE id=:id')->execute([':id'=>$_POST['id']]);
        $message = 'Expense deleted.'; $msgType = 'warning';
    }
}

$selMonth = (int)($_GET['month'] ?? date('n'));
$selYear  = (int)($_GET['year']  ?? date('Y'));
$monthStart = sprintf('%04d-%02d-01', $selYear, $selMonth);
$monthEnd   = date('Y-m-t', strtotime($monthStart));
$currency   = get_setting($pdo, 'currency', 'AED');
$months     = ['January','February','March','April','May','June','July','August','September','October','November','December'];

$rows = $pdo->prepare('SELECT * FROM expense_bills WHERE expense_date BETWEEN :s AND :e ORDER BY expense_date DESC');
$rows->execute([':s'=>$monthStart,':e'=>$monthEnd]);
$rows  = $rows->fetchAll();
$total = array_sum(array_column($rows, 'amount'));

// Category totals
$catTotals = [];
foreach ($rows as $r) {
    $cat = $r['category'] ?? 'Uncategorized';
    $catTotals[$cat] = ($catTotals[$cat] ?? 0) + (float)$r['amount'];
}
arsort($catTotals);

render_header('Expense Bills');
?>
<?php if ($message): ?><div class="alert alert-<?= e($msgType) ?> alert-dismissible"><?= e($message) ?><button type="button" class="close" data-dismiss="alert"><span>&times;</span></button></div><?php endif; ?>

<div class="card card-outline card-primary">
  <div class="card-header d-flex align-items-center justify-content-between flex-wrap">
    <h3 class="card-title mb-0"><i class="fas fa-receipt mr-2"></i>Expense Bills</h3>
    <div class="d-flex align-items-center mt-2 mt-md-0">
      <form method="get" class="form-inline mr-2">
        <input type="hidden" name="page" value="expense_bills">
        <select name="month" class="form-control form-control-sm mr-1">
          <?php foreach ($months as $i => $m): ?><option value="<?= $i+1 ?>" <?= ($i+1)===$selMonth?'selected':'' ?>><?= $m ?></option><?php endforeach; ?>
        </select>
        <input type="number" name="year" value="<?= $selYear ?>" class="form-control form-control-sm mr-1" style="width:90px;" min="2020" max="2099">
        <button class="btn btn-sm btn-primary">Go</button>
      </form>
      <button class="btn btn-sm btn-success" data-toggle="modal" data-target="#expModal" id="addExpBtn"><i class="fas fa-plus mr-1"></i>Add Expense</button>
    </div>
  </div>
</div>

<?php if ($catTotals): ?>
<div class="row">
  <?php foreach ($catTotals as $cat => $amt): ?>
    <div class="col-6 col-md-3">
      <div class="info-box"><span class="info-box-icon bg-warning"><i class="fas fa-tag"></i></span>
        <div class="info-box-content"><span class="info-box-text"><?= e($cat) ?></span>
          <span class="info-box-number"><?= e($currency) ?> <?= number_format($amt,2) ?></span></div></div>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-header d-flex justify-content-between">
    <h3 class="card-title"><?= e($months[$selMonth-1].' '.$selYear) ?></h3>
    <span class="badge badge-danger" style="font-size:1rem;">Total: <?= e($currency) ?> <?= number_format($total,2) ?></span>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-striped mb-0">
        <thead class="thead-light"><tr><th>Date</th><th>Bill No</th><th>Category</th><th>Amount</th><th>Description</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><?= e(date('d M Y', strtotime($r['expense_date']))) ?></td>
              <td><?= e($r['bill_no'] ?? '—') ?></td>
              <td><?= e($r['category'] ?? '—') ?></td>
              <td><strong><?= e($currency) ?> <?= number_format((float)$r['amount'],2) ?></strong></td>
              <td class="small text-muted"><?= e($r['description'] ?? '') ?></td>
              <td>
                <button class="btn btn-xs btn-outline-primary edit-exp"
                  data-id="<?= e($r['id']) ?>" data-billno="<?= e($r['bill_no']??'') ?>"
                  data-cat="<?= e($r['category']??'') ?>" data-amount="<?= e($r['amount']) ?>"
                  data-date="<?= e($r['expense_date']) ?>" data-desc="<?= e($r['description']??'') ?>"
                  data-toggle="modal" data-target="#expModal"><i class="fas fa-edit"></i></button>
                <form method="post" style="display:inline;" onsubmit="return confirm('Delete?')">
                  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                  <button class="btn btn-xs btn-outline-danger"><i class="fas fa-trash"></i></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-muted py-3">No expenses this month.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="modal fade" id="expModal" tabindex="-1" role="dialog">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title" id="expModalTitle">Add Expense</h5>
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button></div>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" id="expId">
        <div class="modal-body">
          <div class="form-row">
            <div class="form-group col-6"><label>Bill No</label><input type="text" class="form-control" name="bill_no" id="expBillNo" placeholder="EXP-001"></div>
            <div class="form-group col-6"><label>Date</label><input type="date" class="form-control" name="expense_date" id="expDate" value="<?= date('Y-m-d') ?>" required></div>
          </div>
          <div class="form-row">
            <div class="form-group col-6"><label>Category</label><input type="text" class="form-control" name="category" id="expCat" placeholder="e.g. Travel, Food"></div>
            <div class="form-group col-6"><label>Amount (<?= e($currency) ?>)</label><input type="number" step="0.01" class="form-control" name="amount" id="expAmount" min="0" required></div>
          </div>
          <div class="form-group"><label>Description</label><textarea class="form-control" name="description" id="expDesc" rows="2"></textarea></div>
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
document.getElementById('addExpBtn').addEventListener('click',function(){
  document.getElementById('expId').value='';
  document.getElementById('expModalTitle').textContent='Add Expense';
  ['expBillNo','expCat','expAmount','expDesc'].forEach(function(id){document.getElementById(id).value='';});
  document.getElementById('expDate').value='<?= date('Y-m-d') ?>';
});
document.querySelectorAll('.edit-exp').forEach(function(btn){
  btn.addEventListener('click',function(){
    document.getElementById('expId').value=this.dataset.id;
    document.getElementById('expModalTitle').textContent='Edit Expense';
    document.getElementById('expBillNo').value=this.dataset.billno;
    document.getElementById('expDate').value=this.dataset.date;
    document.getElementById('expCat').value=this.dataset.cat;
    document.getElementById('expAmount').value=this.dataset.amount;
    document.getElementById('expDesc').value=this.dataset.desc;
  });
});
</script>
<?php render_footer(); ?>
