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
        $vendor   = trim($_POST['vendor'] ?? '') ?: null;
        $amount   = (float)($_POST['amount'] ?? 0);
        $date     = trim($_POST['bill_date'] ?? date('Y-m-d'));
        $category = trim($_POST['category'] ?? '') ?: null;
        $desc     = trim($_POST['description'] ?? '') ?: null;
        if ($id) {
            $pdo->prepare('UPDATE purchase_bills SET bill_no=:bn,vendor=:v,amount=:a,bill_date=:d,category=:c,description=:ds,updated_at=:ua WHERE id=:id')
                ->execute([':bn'=>$billNo,':v'=>$vendor,':a'=>$amount,':d'=>$date,':c'=>$category,':ds'=>$desc,':ua'=>$now,':id'=>$id]);
            $message = 'Bill updated.';
        } else {
            $pdo->prepare('INSERT INTO purchase_bills (id,bill_no,vendor,amount,bill_date,category,description,created_by,created_at,updated_at) VALUES (:id,:bn,:v,:a,:d,:c,:ds,:cb,:ca,:ua)')
                ->execute([':id'=>uuid(),':bn'=>$billNo,':v'=>$vendor,':a'=>$amount,':d'=>$date,':c'=>$category,':ds'=>$desc,':cb'=>$u['profile_id'],':ca'=>$now,':ua'=>$now]);
            $message = 'Bill added.';
        }
        log_activity($pdo, 'purchase_bill_save', "Saved purchase bill", null, null, $u);
    } elseif ($action === 'delete') {
        $pdo->prepare('DELETE FROM purchase_bills WHERE id=:id')->execute([':id'=>$_POST['id']]);
        $message = 'Bill deleted.'; $msgType = 'warning';
    }
}

$selMonth = (int)($_GET['month'] ?? date('n'));
$selYear  = (int)($_GET['year']  ?? date('Y'));
$monthStart = sprintf('%04d-%02d-01', $selYear, $selMonth);
$monthEnd   = date('Y-m-t', strtotime($monthStart));
$currency   = get_setting($pdo, 'currency', 'AED');
$months     = ['January','February','March','April','May','June','July','August','September','October','November','December'];

$rows = $pdo->prepare('SELECT * FROM purchase_bills WHERE bill_date BETWEEN :s AND :e ORDER BY bill_date DESC');
$rows->execute([':s'=>$monthStart,':e'=>$monthEnd]);
$rows = $rows->fetchAll();
$total = array_sum(array_column($rows, 'amount'));

render_header('Purchase Bills');
?>
<?php if ($message): ?><div class="alert alert-<?= e($msgType) ?> alert-dismissible"><?= e($message) ?><button type="button" class="close" data-dismiss="alert"><span>&times;</span></button></div><?php endif; ?>

<div class="card card-outline card-primary">
  <div class="card-header d-flex align-items-center justify-content-between flex-wrap">
    <h3 class="card-title mb-0"><i class="fas fa-file-invoice mr-2"></i>Purchase Bills</h3>
    <div class="d-flex align-items-center mt-2 mt-md-0">
      <form method="get" class="form-inline mr-2">
        <input type="hidden" name="page" value="purchase_bills">
        <select name="month" class="form-control form-control-sm mr-1">
          <?php foreach ($months as $i => $m): ?><option value="<?= $i+1 ?>" <?= ($i+1)===$selMonth?'selected':'' ?>><?= $m ?></option><?php endforeach; ?>
        </select>
        <input type="number" name="year" value="<?= $selYear ?>" class="form-control form-control-sm mr-1" style="width:90px;" min="2020" max="2099">
        <button class="btn btn-sm btn-primary">Go</button>
      </form>
      <button class="btn btn-sm btn-success" data-toggle="modal" data-target="#billModal" id="addBillBtn"><i class="fas fa-plus mr-1"></i>Add Bill</button>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-header d-flex justify-content-between">
    <h3 class="card-title"><?= e($months[$selMonth-1].' '.$selYear) ?></h3>
    <span class="badge badge-danger" style="font-size:1rem;">Total: <?= e($currency) ?> <?= number_format($total,2) ?></span>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-striped mb-0">
        <thead class="thead-light"><tr><th>Date</th><th>Bill No</th><th>Vendor</th><th>Category</th><th>Amount</th><th>Description</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><?= e(date('d M Y', strtotime($r['bill_date']))) ?></td>
              <td><?= e($r['bill_no'] ?? '—') ?></td>
              <td><?= e($r['vendor'] ?? '—') ?></td>
              <td><?= e($r['category'] ?? '—') ?></td>
              <td><strong><?= e($currency) ?> <?= number_format((float)$r['amount'],2) ?></strong></td>
              <td class="small text-muted"><?= e($r['description'] ?? '') ?></td>
              <td>
                <button class="btn btn-xs btn-outline-primary edit-bill"
                  data-id="<?= e($r['id']) ?>" data-billno="<?= e($r['bill_no']??'') ?>"
                  data-vendor="<?= e($r['vendor']??'') ?>" data-amount="<?= e($r['amount']) ?>"
                  data-date="<?= e($r['bill_date']) ?>" data-cat="<?= e($r['category']??'') ?>"
                  data-desc="<?= e($r['description']??'') ?>" data-toggle="modal" data-target="#billModal"><i class="fas fa-edit"></i></button>
                <form method="post" style="display:inline;" onsubmit="return confirm('Delete?')">
                  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                  <button class="btn btn-xs btn-outline-danger"><i class="fas fa-trash"></i></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-3">No bills this month.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="modal fade" id="billModal" tabindex="-1" role="dialog">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title" id="billModalTitle">Add Purchase Bill</h5>
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button></div>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" id="billId">
        <div class="modal-body">
          <div class="form-row">
            <div class="form-group col-6"><label>Bill No</label><input type="text" class="form-control" name="bill_no" id="billNo" placeholder="INV-001"></div>
            <div class="form-group col-6"><label>Date</label><input type="date" class="form-control" name="bill_date" id="billDate" value="<?= date('Y-m-d') ?>" required></div>
          </div>
          <div class="form-row">
            <div class="form-group col-6"><label>Vendor</label><input type="text" class="form-control" name="vendor" id="billVendor" placeholder="Vendor name"></div>
            <div class="form-group col-6"><label>Amount (<?= e($currency) ?>)</label><input type="number" step="0.01" class="form-control" name="amount" id="billAmount" min="0" required></div>
          </div>
          <div class="form-group"><label>Category</label><input type="text" class="form-control" name="category" id="billCat" placeholder="e.g. Office Supplies"></div>
          <div class="form-group"><label>Description</label><textarea class="form-control" name="description" id="billDesc" rows="2"></textarea></div>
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
document.getElementById('addBillBtn').addEventListener('click',function(){
  document.getElementById('billId').value='';
  document.getElementById('billModalTitle').textContent='Add Purchase Bill';
  document.getElementById('billNo').value='';
  document.getElementById('billDate').value='<?= date('Y-m-d') ?>';
  document.getElementById('billVendor').value='';
  document.getElementById('billAmount').value='';
  document.getElementById('billCat').value='';
  document.getElementById('billDesc').value='';
});
document.querySelectorAll('.edit-bill').forEach(function(btn){
  btn.addEventListener('click',function(){
    document.getElementById('billId').value=this.dataset.id;
    document.getElementById('billModalTitle').textContent='Edit Purchase Bill';
    document.getElementById('billNo').value=this.dataset.billno;
    document.getElementById('billDate').value=this.dataset.date;
    document.getElementById('billVendor').value=this.dataset.vendor;
    document.getElementById('billAmount').value=this.dataset.amount;
    document.getElementById('billCat').value=this.dataset.cat;
    document.getElementById('billDesc').value=this.dataset.desc;
  });
});
</script>
<?php render_footer(); ?>
