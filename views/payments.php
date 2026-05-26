<?php
declare(strict_types=1);
require_once __DIR__ . '/_layout.php';

$u = current_user();
$message = '';

// Customer options based on role
if (in_array($u['role'], ['superadmin', 'it specialist'])) {
  $customers = $pdo->query('SELECT id, first_name, last_name, email FROM customers ORDER BY created_at DESC LIMIT 500')->fetchAll();
} else {
  $stmt = $pdo->prepare('SELECT c.id, c.first_name, c.last_name, c.email FROM customers c JOIN leads l ON l.id = c.lead_id WHERE l.assigned_to = :id ORDER BY c.created_at DESC LIMIT 500');
  $stmt->execute([':id' => $u['profile_id']]);
  $customers = $stmt->fetchAll();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
  csrf_check();
  $data = [
    ':id' => uuid(),
    ':customer_id' => $_POST['customer_id'] ?? '',
    ':amount' => (float) ($_POST['amount'] ?? 0),
    ':currency' => $_POST['currency'] ?? 'USD',
    ':payment_date' => $_POST['payment_date'] ?: null,
    ':due_date' => $_POST['due_date'] ?: null,
    ':status' => $_POST['status'] ?? 'pending',
    ':payment_method' => $_POST['payment_method'] ?? '',
    ':notes' => $_POST['notes'] ?? '',
    ':created_by' => $u['profile_id'],
  ];
  if ($data[':customer_id'] && $data[':amount'] > 0) {
    $pdo->prepare('INSERT INTO payments (id, customer_id, amount, currency, payment_date, due_date, status, payment_method, notes, created_by) VALUES (:id,:customer_id,:amount,:currency,:payment_date,:due_date,:status,:payment_method,:notes,:created_by)')->execute($data);
    $message = 'Payment added';
  } else {
    $message = 'Customer and positive amount required';
  }
}

// Update/Delete payment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(($_POST['action'] ?? ''), ['update', 'delete'], true)) {
  csrf_check();
  $id = $_POST['id'] ?? '';
  $action = $_POST['action'];
  if ($id) {
    if (!in_array($u['role'], ['superadmin', 'it specialist'])) {
      $chk = $pdo->prepare('SELECT COUNT(1) as c FROM payments p JOIN customers c ON c.id = p.customer_id JOIN leads l ON l.id = c.lead_id WHERE p.id = :id AND l.assigned_to = :aid');
      $chk->execute([':id' => $id, ':aid' => $u['profile_id']]);
      if ((int) ($chk->fetch()['c'] ?? 0) === 0) {
        $message = 'Forbidden';
      }
    }
    if (empty($message)) {
      if ($action === 'update') {
        $data = [
          ':id' => $id,
          ':amount' => (float) ($_POST['amount'] ?? 0),
          ':currency' => $_POST['currency'] ?? 'USD',
          ':payment_date' => $_POST['payment_date'] ?: null,
          ':due_date' => $_POST['due_date'] ?: null,
          ':status' => $_POST['status'] ?? 'pending',
          ':payment_method' => $_POST['payment_method'] ?? '',
          ':notes' => $_POST['notes'] ?? '',
        ];
        $pdo->prepare('UPDATE payments SET amount=:amount, currency=:currency, payment_date=:payment_date, due_date=:due_date, status=:status, payment_method=:payment_method, notes=:notes, updated_at=CURRENT_TIMESTAMP WHERE id=:id')->execute($data);
        $message = 'Payment updated';
      } elseif ($action === 'delete') {
        $pdo->prepare('DELETE FROM payments WHERE id = :id')->execute([':id' => $id]);
        $message = 'Payment deleted';
      }
    }
  }
}

// Handle adding installment (linked to a payment)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'add_installment')) {
  csrf_check();
  $parentId = $_POST['payment_id'] ?? '';
  $amt = (float) ($_POST['installment_amount'] ?? 0);
  $pdate = $_POST['installment_date'] ?: null;
  $note = trim((string) ($_POST['installment_notes'] ?? ''));
  if ($parentId && $amt > 0) {
    // Insert as a separate payment record but link via parent_payment_id
    $stmt = $pdo->prepare('INSERT INTO payments (id, customer_id, amount, currency, payment_date, status, payment_method, notes, created_by, parent_payment_id) SELECT :id, customer_id, :amount, currency, :pdate, :status, :method, :notes, :created_by, :parent_insert FROM payments WHERE id = :parent_lookup');
    $stmt->execute([
      ':id' => uuid(),
      ':amount' => $amt,
      ':pdate' => $pdate,
      ':status' => 'paid',
      ':method' => 'Installment',
      ':notes' => $note !== '' ? $note : ('Installment for ' . $parentId),
      ':created_by' => $u['profile_id'],
      ':parent_insert' => $parentId,
      ':parent_lookup' => $parentId,
    ]);
    $message = 'Installment recorded';
  } else {
    $message = 'Invalid installment data';
  }
}

// List payments
if (in_array($u['role'], ['superadmin', 'it specialist'])) {
  $rows = $pdo->query('SELECT p.*, c.first_name, c.last_name FROM payments p LEFT JOIN customers c ON c.id = p.customer_id WHERE p.parent_payment_id IS NULL ORDER BY p.created_at DESC')->fetchAll();
} else {
  $stmt = $pdo->prepare('SELECT p.*, c.first_name, c.last_name FROM payments p JOIN customers c ON c.id = p.customer_id JOIN leads l ON l.id = c.lead_id WHERE l.assigned_to = :id AND p.parent_payment_id IS NULL ORDER BY p.created_at DESC');
  $stmt->execute([':id' => $u['profile_id']]);
  $rows = $stmt->fetchAll();
}

$rows = $rows ?? [];
$installmentsByParent = [];

if ($rows) {
  $ids = [];
  foreach ($rows as $row) {
    if (!empty($row['id'])) {
      $ids[$row['id']] = true;
    }
  }
  $ids = array_keys($ids);
  if ($ids) {
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $sql = 'SELECT parent_payment_id, id, amount, currency, payment_date, status, payment_method, notes, created_at FROM payments WHERE parent_payment_id IN (' . $placeholders . ') AND status = \'paid\' ORDER BY payment_date ASC, created_at ASC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($ids);
    foreach ($stmt->fetchAll() as $inst) {
      $installmentsByParent[$inst['parent_payment_id']][] = $inst;
    }
  }
}

render_header('Payments');
?>
<?php if ($message): ?>
  <div class="alert alert-success my-2"><?= e($message) ?></div><?php endif; ?>

<div class="card">
  <div class="card-header d-flex align-items-center">
    <h3 class="card-title">All payments</h3>
    <button class="btn btn-primary btn-sm ml-auto" type="button" data-toggle="modal" data-target="#addPaymentModal"><i
        class="fas fa-plus"></i> Add Payment</button>
  </div>
  <div class="card-body p-0">
    <table class="table table-striped mb-0">
      <tr>
        <th>Customer</th>
        <th>Amount</th>
        <th>Currency</th>
        <th>Status</th>
        <th>Dates</th>
        <th class="text-right">Actions</th>
      </tr>
      <?php $modals = '';
      foreach ($rows as $r): ?>
        <tr>
          <td><?= e(trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''))) ?></td>
          <td><?= number_format((float) $r['amount'], 2) ?></td>
          <td><?= e($r['currency']) ?></td>
          <td><?= e(ucfirst($r['status'])) ?></td>
          <td class="muted">Payment: <?= e($r['payment_date'] ?? '-') ?> | Due: <?= e($r['due_date'] ?? '-') ?></td>
          <td class="text-right pr-2">
            <?php if (!empty($installmentsByParent[$r['id']] ?? [])): ?>
              <button class="btn btn-sm btn-outline-info" data-toggle="modal" data-target="#viewInst<?= e($r['id']) ?>"><i
                  class="fas fa-list"></i> View Paid</button>
            <?php endif; ?>
            <?php if (empty($r['parent_payment_id'])): ?>
              <button class="btn btn-sm btn-outline-success" data-toggle="modal" data-target="#addInst<?= e($r['id']) ?>"><i
                  class="fas fa-hand-holding-usd"></i> Add Installment</button>
            <?php endif; ?>
            <button class="btn btn-sm btn-outline-primary" data-toggle="modal"
              data-target="#editPayment<?= e($r['id']) ?>"><i class="fas fa-edit"></i></button>
            <button class="btn btn-sm btn-outline-danger" data-toggle="modal"
              data-target="#deletePayment<?= e($r['id']) ?>"><i class="fas fa-trash"></i></button>
          </td>
        </tr>
        <?php ob_start(); ?>
        <?php if (empty($r['parent_payment_id'])): ?>
          <!-- Add Installment modal -->
          <div class="modal fade" id="addInst<?= e($r['id']) ?>" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog" role="document">
              <div class="modal-content">
                <form method="post">
                  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="add_installment">
                  <input type="hidden" name="payment_id" value="<?= e($r['id']) ?>">
                  <div class="modal-header">
                    <h5 class="modal-title">Add Installment</h5><button type="button" class="close"
                      data-dismiss="modal"><span>&times;</span></button>
                  </div>
                  <div class="modal-body">
                    <div class="form-group"><label>Amount</label><input class="form-control" type="number" step="0.01"
                        name="installment_amount" required></div>
                    <div class="form-group"><label>Payment date</label><input class="form-control" type="date"
                        name="installment_date"></div>
                    <div class="form-group"><label>Notes</label><textarea class="form-control" name="installment_notes"
                        rows="3" placeholder="Optional notes for this installment"></textarea></div>
                  </div>
                  <div class="modal-footer"><button type="button" class="btn btn-secondary"
                      data-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Add</button></div>
                </form>
              </div>
            </div>
          </div>
        <?php endif; ?>

        <?php if (!empty($installmentsByParent[$r['id']] ?? [])): ?>
          <!-- View Paid Installments modal -->
          <div class="modal fade" id="viewInst<?= e($r['id']) ?>" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog modal-lg" role="document">
              <div class="modal-content">
                <div class="modal-header">
                  <h5 class="modal-title">Paid Installments</h5><button type="button" class="close"
                    data-dismiss="modal"><span>&times;</span></button>
                </div>
                <div class="modal-body">
                  <div class="table-responsive">
                    <table class="table table-sm table-striped mb-0">
                      <thead>
                        <tr>
                          <th>Amount</th>
                          <th>Currency</th>
                          <th>Payment Date</th>
                          <th>Method</th>
                          <th>Notes</th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php $totalInst = 0.0;
                        foreach ($installmentsByParent[$r['id']] as $inst):
                          $totalInst += (float) ($inst['amount'] ?? 0); ?>
                          <tr>
                            <td><?= number_format((float) ($inst['amount'] ?? 0), 2) ?></td>
                            <td><?= e($inst['currency'] ?? '') ?></td>
                            <td><?= e($inst['payment_date'] ?? '-') ?></td>
                            <td><?= e($inst['payment_method'] ?? '') ?></td>
                            <td><?= e($inst['notes'] ?? '') ?></td>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                  <div class="mt-2 text-right font-weight-bold">Total: <?= number_format($totalInst, 2) ?>
                    <?= e($r['currency']) ?></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary"
                    data-dismiss="modal">Close</button></div>
              </div>
            </div>
          </div>
        <?php endif; ?>

        <!-- Edit payment modal -->
        <div class="modal fade" id="editPayment<?= e($r['id']) ?>" tabindex="-1" role="dialog" aria-hidden="true">
          <div class="modal-dialog" role="document">
            <div class="modal-content">
              <form method="post">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                <div class="modal-header">
                  <h5 class="modal-title">Edit payment</h5><button type="button" class="close"
                    data-dismiss="modal"><span>&times;</span></button>
                </div>
                <div class="modal-body">
                  <div class="form-row">
                    <div class="form-group col-12 col-md-6"><label>Amount</label><input class="form-control" type="number"
                        step="0.01" name="amount" value="<?= e($r['amount']) ?>" required></div>
                    <div class="form-group col-12 col-md-6"><label>Currency</label>
                      <select class="form-control" name="currency">
                        <?php foreach (["USD", "EUR", "GBP", "AED", "SAR", "INR"] as $cur): ?>
                          <option value="<?= $cur ?>" <?= ($r['currency'] ?? '') === $cur ? 'selected' : '' ?>><?= $cur ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="form-group col-12 col-md-6"><label>Payment date</label><input class="form-control"
                        type="date" name="payment_date" value="<?= e(substr($r['payment_date'] ?? '', 0, 10)) ?>"></div>
                    <div class="form-group col-12 col-md-6"><label>Due date</label><input class="form-control" type="date"
                        name="due_date" value="<?= e(substr($r['due_date'] ?? '', 0, 10)) ?>"></div>
                    <div class="form-group col-12 col-md-6"><label>Status</label>
                      <select class="form-control" name="status">
                        <?php foreach (["pending", "paid", "overdue", "cancelled"] as $st): ?>
                          <option value="<?= $st ?>" <?= ($r['status'] ?? '') === $st ? 'selected' : '' ?>><?= ucfirst($st) ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="form-group col-12 col-md-6"><label>Method</label><input class="form-control"
                        name="payment_method" value="<?= e($r['payment_method'] ?? '') ?>"></div>
                    <div class="form-group col-12"><label>Notes</label><textarea class="form-control"
                        name="notes"><?= e($r['notes'] ?? '') ?></textarea></div>
                  </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary"
                    data-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save</button></div>
              </form>
            </div>
          </div>
        </div>

        <!-- Delete payment modal -->
        <div class="modal fade" id="deletePayment<?= e($r['id']) ?>" tabindex="-1" role="dialog" aria-hidden="true">
          <div class="modal-dialog" role="document">
            <div class="modal-content">
              <form method="post">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                <div class="modal-header">
                  <h5 class="modal-title">Delete payment</h5><button type="button" class="close"
                    data-dismiss="modal"><span>&times;</span></button>
                </div>
                <div class="modal-body">Delete this payment of
                  <strong><?= e(number_format((float) $r['amount'], 2) . ' ' . $r['currency']) ?></strong>?</div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary"
                    data-dismiss="modal">Cancel</button><button class="btn btn-danger" type="submit">Delete</button></div>
              </form>
            </div>
          </div>
        </div>
        <?php $modals .= ob_get_clean(); ?>
      <?php endforeach; ?>
    </table>
  </div>
</div>

<?php // output per-row modals after table to keep HTML valid
echo $modals ?? '';
?>

<!-- Add Payment Modal -->
<div class="modal fade" id="addPaymentModal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="create">
        <div class="modal-header">
          <h5 class="modal-title">Add payment</h5><button type="button" class="close"
            data-dismiss="modal"><span>&times;</span></button>
        </div>
        <div class="modal-body">
          <div class="form-row">
            <div class="form-group col-12 col-md-6">
              <label>Customer</label>
              <select class="form-control" name="customer_id" required>
                <option value="">—</option>
                <?php foreach ($customers as $c): ?>
                  <option value="<?= e($c['id']) ?>">
                    <?= e(trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? '')) ?: ($c['email'] ?? '')) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group col-12 col-md-3"><label>Amount</label><input class="form-control" type="number"
                step="0.01" name="amount" required></div>
            <div class="form-group col-12 col-md-3"><label>Currency</label>
              <select class="form-control" name="currency">
                <?php foreach (["USD", "EUR", "GBP", "AED", "SAR", "INR"] as $cur): ?>
                  <option value="<?= $cur ?>"><?= $cur ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="form-group col-12 col-md-4"><label>Payment date</label><input class="form-control" type="date"
                name="payment_date"></div>
            <div class="form-group col-12 col-md-4"><label>Due date</label><input class="form-control" type="date"
                name="due_date"></div>
            <div class="form-group col-12 col-md-4">
              <label>Status</label>
              <select class="form-control" name="status">
                <?php foreach (["pending", "paid", "overdue", "cancelled"] as $st): ?>
                  <option value="<?= $st ?>"><?= ucfirst($st) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="form-group col-12 col-md-6"><label>Method</label><input class="form-control"
                name="payment_method" placeholder="Card, Bank, Cash..."></div>
            <div class="form-group col-12">
              <label>Notes</label>
              <textarea class="form-control" name="notes"></textarea>
            </div>
          </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary"
            data-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Add payment</button></div>
      </form>
    </div>
  </div>
</div>

<?php render_footer();
