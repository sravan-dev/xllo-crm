<?php
declare(strict_types=1);
require_once __DIR__ . '/_layout.php';

$u       = current_user();
$isAdmin = in_array($u['role'], ['superadmin', 'it specialist']);

$selMonth = (int)($_GET['month'] ?? date('n'));
$selYear  = (int)($_GET['year']  ?? date('Y'));
$monthStart = sprintf('%04d-%02d-01', $selYear, $selMonth);
$monthEnd   = date('Y-m-t', strtotime($monthStart));

// Leads stats for selected month
$leadsReceived = (int)$pdo->prepare('SELECT COUNT(*) FROM leads WHERE DATE(created_at) BETWEEN :s AND :e')
    ->execute([':s'=>$monthStart,':e'=>$monthEnd]) ? $pdo->query("SELECT COUNT(*) FROM leads WHERE DATE(created_at) BETWEEN '$monthStart' AND '$monthEnd'")->fetchColumn() : 0;

$stLeads = $pdo->prepare('SELECT
    COUNT(*) AS total,
    SUM(CASE WHEN status != "new" THEN 1 ELSE 0 END) AS responded,
    SUM(CASE WHEN status = "closed_won" THEN 1 ELSE 0 END) AS closed_won,
    SUM(CASE WHEN status = "closed_lost" THEN 1 ELSE 0 END) AS closed_lost
    FROM leads WHERE DATE(created_at) BETWEEN :s AND :e');
$stLeads->execute([':s'=>$monthStart,':e'=>$monthEnd]);
$leadStats = $stLeads->fetch();

// Old customers follow-up & closed this month (payments made by existing customers)
$stCust = $pdo->prepare('SELECT COUNT(DISTINCT c.id) AS followup,
    SUM(CASE WHEN p.status="paid" THEN 1 ELSE 0 END) AS closed
    FROM customers c
    JOIN payments p ON p.customer_id = c.id
    WHERE DATE(p.created_at) BETWEEN :s AND :e
    AND c.created_at < :ms');
$stCust->execute([':s'=>$monthStart,':e'=>$monthEnd,':ms'=>$monthStart]);
$custStats = $stCust->fetch();

// Per-staff breakdown
$staffStats = $pdo->prepare('SELECT p.full_name,
    COUNT(l.id) AS total,
    SUM(CASE WHEN l.status != "new" THEN 1 ELSE 0 END) AS responded,
    SUM(CASE WHEN l.status = "closed_won" THEN 1 ELSE 0 END) AS closed
    FROM profiles p
    LEFT JOIN leads l ON l.assigned_to = p.id AND DATE(l.created_at) BETWEEN :s AND :e
    WHERE p.role != "superadmin"
    GROUP BY p.id, p.full_name ORDER BY total DESC');
$staffStats->execute([':s'=>$monthStart,':e'=>$monthEnd]);
$staffRows = $staffStats->fetchAll();

$months = ['January','February','March','April','May','June','July','August','September','October','November','December'];

render_header('Sales Report');
?>
<div class="card card-outline card-primary">
  <div class="card-header d-flex align-items-center justify-content-between flex-wrap">
    <h3 class="card-title mb-0"><i class="fas fa-chart-bar mr-2"></i>Sales Report</h3>
    <form method="get" class="form-inline mt-2 mt-md-0">
      <input type="hidden" name="page" value="sales_report">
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

<div class="row">
  <div class="col-6 col-md-3"><div class="small-box bg-info"><div class="inner"><h3><?= (int)$leadStats['total'] ?></h3><p>Leads Received</p></div><div class="icon"><i class="fas fa-user-plus"></i></div></div></div>
  <div class="col-6 col-md-3"><div class="small-box bg-warning"><div class="inner"><h3><?= (int)$leadStats['responded'] ?></h3><p>Responded</p></div><div class="icon"><i class="fas fa-phone"></i></div></div></div>
  <div class="col-6 col-md-3"><div class="small-box bg-success"><div class="inner"><h3><?= (int)$leadStats['closed_won'] ?></h3><p>Closed (Won)</p></div><div class="icon"><i class="fas fa-check-circle"></i></div></div></div>
  <div class="col-6 col-md-3"><div class="small-box bg-danger"><div class="inner"><h3><?= (int)$leadStats['closed_lost'] ?></h3><p>Closed (Lost)</p></div><div class="icon"><i class="fas fa-times-circle"></i></div></div></div>
</div>

<div class="row">
  <div class="col-6 col-md-3"><div class="small-box bg-primary"><div class="inner"><h3><?= (int)($custStats['followup'] ?? 0) ?></h3><p>Old Customers Followed Up</p></div><div class="icon"><i class="fas fa-users"></i></div></div></div>
  <div class="col-6 col-md-3"><div class="small-box bg-success"><div class="inner"><h3><?= (int)($custStats['closed'] ?? 0) ?></h3><p>Old Customers Closed</p></div><div class="icon"><i class="fas fa-handshake"></i></div></div></div>
</div>

<div class="card">
  <div class="card-header"><h3 class="card-title">Per-Staff Breakdown — <?= e($months[$selMonth-1] . ' ' . $selYear) ?></h3></div>
  <div class="card-body p-0">
    <table class="table table-striped mb-0">
      <thead class="thead-light"><tr><th>Staff</th><th>Leads Received</th><th>Responded</th><th>Closed (Won)</th><th>Conversion %</th></tr></thead>
      <tbody>
        <?php foreach ($staffRows as $r): ?>
          <tr>
            <td><?= e($r['full_name']) ?></td>
            <td><?= (int)$r['total'] ?></td>
            <td><?= (int)$r['responded'] ?></td>
            <td><?= (int)$r['closed'] ?></td>
            <td><?= $r['total'] > 0 ? round($r['closed']/$r['total']*100) . '%' : '—' ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$staffRows): ?><tr><td colspan="5" class="text-center text-muted">No data.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php render_footer(); ?>
