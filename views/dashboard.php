<?php
declare(strict_types=1);
require_once __DIR__ . '/_layout.php';

$u = current_user();
$profileId = $u['profile_id'] ?? null;
$isSuperadmin = in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist']);

// Stats
if ($isSuperadmin) {
  $closedSales = (int) ($pdo->query('SELECT COUNT(1) as c FROM leads WHERE status = "closed_won"')->fetch()['c'] ?? 0);
  $leads = (int) ($pdo->query('SELECT COUNT(1) as c FROM leads')->fetch()['c'] ?? 0);
  $customers = (int) ($pdo->query('SELECT COUNT(1) as c FROM customers')->fetch()['c'] ?? 0);
  $paymentsSum = (float) ($pdo->query('SELECT IFNULL(SUM(amount),0) as s FROM payments WHERE status = "paid"')->fetch()['s'] ?? 0);
} else {
  if ($profileId) {
    $stmtClosed = $pdo->prepare('SELECT COUNT(1) as c FROM leads WHERE assigned_to = :id AND status = "closed_won"');
    $stmtClosed->execute([':id' => $profileId]);
    $closedSales = (int) ($stmtClosed->fetch()['c'] ?? 0);

    $stmtLeads = $pdo->prepare('SELECT COUNT(1) as c FROM leads WHERE assigned_to = :id');
    $stmtLeads->execute([':id' => $profileId]);
    $leads = (int) ($stmtLeads->fetch()['c'] ?? 0);

    $stmtCustomers = $pdo->prepare('SELECT COUNT(1) as c FROM customers c JOIN leads l ON l.id = c.lead_id WHERE l.assigned_to = :id');
    $stmtCustomers->execute([':id' => $profileId]);
    $customers = (int) ($stmtCustomers->fetch()['c'] ?? 0);

    $stmtPayments = $pdo->prepare('SELECT IFNULL(SUM(p.amount),0) as s FROM payments p JOIN customers c ON c.id = p.customer_id JOIN leads l ON l.id = c.lead_id WHERE p.status = "paid" AND l.assigned_to = :id');
    $stmtPayments->execute([':id' => $profileId]);
    $paymentsSum = (float) ($stmtPayments->fetch()['s'] ?? 0);
  } else {
    $closedSales = $leads = $customers = 0;
    $paymentsSum = 0.0;
  }
}

$currency = app_setting('currency', 'AED');
$symbol = currency_symbol($currency);



// Chart data: Paid amounts by month (last 12 months)
$monthlyPaid = [];
$drv = db_driver_name($pdo);
if ($drv === 'mysql') {
  $expr = "DATE_FORMAT(COALESCE(p.payment_date, p.created_at), '%Y-%m')";
} else {
  $expr = "strftime('%Y-%m', COALESCE(p.payment_date, p.created_at))";
}
if ($isSuperadmin) {
  $sql = "SELECT {$expr} as ym, IFNULL(SUM(p.amount),0) as total FROM payments p WHERE p.status='paid' GROUP BY {$expr} ORDER BY ym";
  $stmt = $pdo->query($sql);
} elseif ($profileId) {
  $sql = "SELECT {$expr} as ym, IFNULL(SUM(p.amount),0) as total FROM payments p JOIN customers c ON c.id = p.customer_id JOIN leads l ON l.id = c.lead_id WHERE p.status='paid' AND l.assigned_to = :id GROUP BY {$expr} ORDER BY ym";
  $stmt = $pdo->prepare($sql);
  $stmt->execute([':id' => $profileId]);
} else {
  $stmt = null;
}
if ($stmt) {
  foreach ($stmt->fetchAll() as $r) {
    if (!empty($r['ym'])) {
      $monthlyPaid[$r['ym']] = (float) $r['total'];
    }
  }
}

$labelsMonths = [];
$dataMonths = [];
$dt = new DateTime('first day of -11 months');
for ($i = 0; $i < 12; $i++) {
  $key = $dt->format('Y-m');
  $labelsMonths[] = $dt->format('M y');
  $dataMonths[] = isset($monthlyPaid[$key]) ? (float) $monthlyPaid[$key] : 0.0;
  $dt->modify('+1 month');
}

// Fetch Reminders for Dashboard List
$reminders = [];
try {
  $today = date('Y-m-d');
  $sqlRem = "SELECT r.*, l.first_name, l.last_name, l.phone 
             FROM lead_reminders r 
             LEFT JOIN leads l ON l.id = r.lead_id 
             WHERE r.is_completed = 0 ";
  
  $paramsRem = [];
  if (!$isSuperadmin) {
    // Staff see their own reminders OR reminders on their assigned leads
    $sqlRem .= " AND (r.created_by = :uid OR l.assigned_to = :aid) ";
    $paramsRem[':uid'] = $profileId;
    $paramsRem[':aid'] = $profileId;
  }
  
  $sqlRem .= " ORDER BY r.reminder_date ASC LIMIT 10";
  
  $stmtRem = $pdo->prepare($sqlRem);
  $stmtRem->execute($paramsRem);
  $reminders = $stmtRem->fetchAll();
} catch (Throwable $e) { /* ignore table missing */ }

$currency = app_setting('currency', 'AED');
$symbol = currency_symbol($currency);

render_header('Dashboard');
?>
<div class="row">
  <div class="col-lg-3 col-6">
    <div class="small-box bg-info">
      <div class="inner">
        <h3><?= $closedSales ?></h3>
        <p>Sales (Closed Won)</p>
      </div>
      <div class="icon"><i class="fas fa-chart-line"></i></div>
      <a href="?page=sales_report" class="small-box-footer">More info <i class="fas fa-arrow-circle-right"></i></a>
    </div>
  </div>
  <div class="col-lg-3 col-6">
    <div class="small-box bg-success">
      <div class="inner">
        <h3><?= $leads ?></h3>
        <p>Leads</p>
      </div>
      <div class="icon"><i class="fas fa-user-plus"></i></div>
      <a href="?page=leads" class="small-box-footer">More info <i class="fas fa-arrow-circle-right"></i></a>
    </div>
  </div>
  <div class="col-lg-3 col-6">
    <div class="small-box bg-warning">
      <div class="inner">
        <h3><?= $customers ?></h3>
        <p>Customers</p>
      </div>
      <div class="icon"><i class="fas fa-users"></i></div>
      <a href="?page=customers" class="small-box-footer">More info <i class="fas fa-arrow-circle-right"></i></a>
    </div>
  </div>
  <div class="col-lg-3 col-6">
    <div class="small-box bg-primary">
      <div class="inner">
        <h3><?= e($symbol) ?><?= number_format($paymentsSum, 0) ?></h3>
        <p>Paid Amount (<?= e($currency) ?>)</p>
      </div>
      <div class="icon"><i class="fas fa-credit-card"></i></div>
      <a href="?page=payments" class="small-box-footer">More info <i class="fas fa-arrow-circle-right"></i></a>
    </div>
  </div>
</div>

<div class="row">
  <div class="col-lg-6">
    <div class="card">
      <div class="card-header border-0">
        <h3 class="card-title"><i class="fas fa-bell mr-1"></i> Upcoming Reminders</h3>
      </div>
      <div class="card-body p-0">
        <?php if (!$reminders): ?>
          <div class="p-4 text-center text-muted">No upcoming reminders.</div>
        <?php else: ?>
          <ul class="list-group list-group-flush">
            <?php foreach ($reminders as $rem): 
              $rDate = $rem['reminder_date'];
              $isToday = ($rDate === date('Y-m-d'));
              $isPast = ($rDate < date('Y-m-d'));
              $dateBadgeClass = $isPast ? 'badge-danger' : ($isToday ? 'badge-warning' : 'badge-light');
              $dateText = $isToday ? 'Today' : date('d M', strtotime($rDate));
              $leadName = trim(($rem['first_name'] ?? '') . ' ' . ($rem['last_name'] ?? '')) ?: ($rem['phone'] ?? 'Lead');
            ?>
            <li class="list-group-item d-flex align-items-center">
              <span class="badge <?= $dateBadgeClass ?> mr-3" style="width:60px;"><?= $dateText ?></span>
              <div class="flex-grow-1" style="line-height:1.2;">
                <span class="d-block font-weight-bold" style="font-size:0.95rem;"><?= e($rem['reminder_note'] ?: 'Reminder') ?></span>
                <small class="text-muted">
                  <i class="fas fa-user-tag text-xs mr-1"></i> 
                  <a href="?page=leads&search[value]=<?= urlencode($rem['phone'] ?? $leadName) ?>" class="text-muted">
                    <?= e($leadName) ?>
                  </a>
                </small>
              </div>
              <a href="?page=leads" class="btn btn-xs btn-outline-primary"><i class="fas fa-arrow-right"></i></a>
            </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="card">
      <div class="card-header border-0">
        <h3 class="card-title">Paid Amount by Month (<?= e($currency) ?>)</h3>
      </div>
      <div class="card-body">
        <canvas id="chartPaid" height="140"></canvas>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
  (function () {
    new Chart(document.getElementById('chartPaid'), {
      type: 'line',
      data: {
        labels: <?= json_encode($labelsMonths) ?>,
        datasets: [{
          label: 'Paid (<?= e($currency) ?>)',
          data: <?= json_encode($dataMonths) ?>,
          fill: true,
          borderColor: '#0b5fff',
          backgroundColor: 'rgba(11,95,255,0.15)',
          tension: .3,
        }]
      },
      options: { scales: { y: { beginAtZero: true } }, plugins: { legend: { display: true } } }
    });
  })();
</script>
<?php render_footer();
