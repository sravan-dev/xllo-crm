<?php
declare(strict_types=1);
require_once __DIR__ . '/_layout.php';

$selMonth = (int)($_GET['month'] ?? date('n'));
$selYear  = (int)($_GET['year']  ?? date('Y'));
$monthStart = sprintf('%04d-%02d-01', $selYear, $selMonth);
$monthEnd   = date('Y-m-t', strtotime($monthStart));

// Customers with payment activity this month who also had prior activity
$stmt = $pdo->prepare('SELECT c.id, c.first_name, c.last_name, c.email, c.phone,
    COUNT(p.id) AS payments_this_month,
    SUM(p.amount) AS total_this_month,
    MIN(p.payment_date) AS first_ever,
    (SELECT COUNT(*) FROM payments p2 WHERE p2.customer_id=c.id) AS total_payments
    FROM customers c
    JOIN payments p ON p.customer_id=c.id
    WHERE DATE(p.payment_date) BETWEEN :s AND :e
    GROUP BY c.id, c.first_name, c.last_name, c.email, c.phone
    HAVING total_payments > 1
    ORDER BY payments_this_month DESC');
$stmt->execute([':s'=>$monthStart,':e'=>$monthEnd]);
$rows = $stmt->fetchAll();

$currency = get_setting($pdo, 'currency', 'AED');
$months = ['January','February','March','April','May','June','July','August','September','October','November','December'];

render_header('Monthly Repeated Customers');
?>
<div class="card card-outline card-primary">
  <div class="card-header d-flex align-items-center justify-content-between flex-wrap">
    <h3 class="card-title mb-0"><i class="fas fa-user-clock mr-2"></i>Monthly Repeated Customers</h3>
    <form method="get" class="form-inline mt-2 mt-md-0">
      <input type="hidden" name="page" value="monthly_customers">
      <select name="month" class="form-control form-control-sm mr-1">
        <?php foreach ($months as $i => $m): ?>
          <option value="<?= $i+1 ?>" <?= ($i+1)===$selMonth?'selected':'' ?>><?= $m ?></option>
        <?php endforeach; ?>
      </select>
      <input type="number" name="year" value="<?= $selYear ?>" class="form-control form-control-sm mr-1" style="width:90px;" min="2020" max="2099">
      <button class="btn btn-sm btn-primary">Go</button>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <h3 class="card-title">Repeat Customers — <?= e($months[$selMonth-1] . ' ' . $selYear) ?></h3>
    <div class="card-tools"><span class="badge badge-primary"><?= count($rows) ?> customers</span></div>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-striped mb-0">
        <thead class="thead-light">
          <tr><th>Name</th><th>Phone</th><th>Email</th><th>Payments This Month</th><th>Amount This Month</th><th>Total All-Time Payments</th></tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><?= e(trim($r['first_name'].' '.$r['last_name']) ?: '—') ?></td>
              <td><?= e($r['phone'] ?? '—') ?></td>
              <td><?= e($r['email'] ?? '—') ?></td>
              <td><span class="badge badge-info"><?= (int)$r['payments_this_month'] ?></span></td>
              <td><?= e($currency) ?> <?= number_format((float)$r['total_this_month'], 2) ?></td>
              <td><?= (int)$r['total_payments'] ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$rows): ?>
            <tr><td colspan="6" class="text-center text-muted py-3">No repeated customers found for this month.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php render_footer(); ?>
