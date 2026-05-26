<?php
declare(strict_types=1);
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../src/activity_logger.php';

$u       = current_user();
$isAdmin = in_array($u['role'], ['superadmin', 'it specialist']);
$message = '';
$msgType = 'success';
$now     = date('Y-m-d H:i:s');

// ── POST handlers ────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'mark' && $isAdmin) {
        $staffId     = trim($_POST['staff_id'] ?? '');
        $date        = trim($_POST['attendance_date'] ?? date('Y-m-d'));
        $status      = $_POST['status'] ?? 'present';
        $entry       = trim($_POST['entry_time'] ?? '') ?: null;
        $exit        = trim($_POST['exit_time'] ?? '') ?: null;
        $earlyExit   = isset($_POST['early_exit']) ? 1 : 0;
        $earlyReason = trim($_POST['early_exit_reason'] ?? '') ?: null;
        $notes       = trim($_POST['notes'] ?? '') ?: null;

        if (!$staffId) {
            $message = 'No staff selected.';
            $msgType = 'danger';
        } else {
            $chk = $pdo->prepare('SELECT id FROM attendance WHERE staff_id=:sid AND attendance_date=:dt');
            $chk->execute([':sid' => $staffId, ':dt' => $date]);
            $existing = $chk->fetch();
            if ($existing) {
                $pdo->prepare('UPDATE attendance SET status=:s,entry_time=:en,exit_time=:ex,early_exit=:ee,early_exit_reason=:eer,notes=:n,marked_by=:mb,updated_at=:ua WHERE id=:id')
                    ->execute([':s'=>$status,':en'=>$entry,':ex'=>$exit,':ee'=>$earlyExit,':eer'=>$earlyReason,':n'=>$notes,':mb'=>$u['profile_id'],':ua'=>$now,':id'=>$existing['id']]);
            } else {
                $pdo->prepare('INSERT INTO attendance (id,staff_id,attendance_date,status,entry_time,exit_time,early_exit,early_exit_reason,notes,marked_by,created_at,updated_at) VALUES (:id,:sid,:dt,:s,:en,:ex,:ee,:eer,:n,:mb,:ca,:ua)')
                    ->execute([':id'=>uuid(),':sid'=>$staffId,':dt'=>$date,':s'=>$status,':en'=>$entry,':ex'=>$exit,':ee'=>$earlyExit,':eer'=>$earlyReason,':n'=>$notes,':mb'=>$u['profile_id'],':ca'=>$now,':ua'=>$now]);
            }
            log_activity($pdo, 'attendance_mark', "Marked attendance ($status) for staff on $date", null, $staffId, $u);
            $message = 'Attendance saved.';
        }

    } elseif ($action === 'clock_in') {
        $date = date('Y-m-d');
        $time = date('H:i:s');
        $chk  = $pdo->prepare('SELECT id, entry_time FROM attendance WHERE staff_id=:sid AND attendance_date=:dt');
        $chk->execute([':sid' => $u['profile_id'], ':dt' => $date]);
        $row = $chk->fetch();
        if ($row) {
            if ($row['entry_time']) {
                $message = 'Already clocked in today at ' . date('h:i A', strtotime($row['entry_time']));
                $msgType = 'warning';
            } else {
                $pdo->prepare('UPDATE attendance SET entry_time=:t,status="present",updated_at=:ua WHERE id=:id')
                    ->execute([':t' => $time, ':ua' => $now, ':id' => $row['id']]);
                $message = 'Clocked in at ' . date('h:i A');
            }
        } else {
            $pdo->prepare('INSERT INTO attendance (id,staff_id,attendance_date,status,entry_time,marked_by,created_at,updated_at) VALUES (:id,:sid,:dt,"present",:t,:mb,:ca,:ua)')
                ->execute([':id'=>uuid(),':sid'=>$u['profile_id'],':dt'=>$date,':t'=>$time,':mb'=>$u['profile_id'],':ca'=>$now,':ua'=>$now]);
            $message = 'Clocked in at ' . date('h:i A');
        }

    } elseif ($action === 'clock_out') {
        $date        = date('Y-m-d');
        $time        = date('H:i:s');
        $earlyExit   = isset($_POST['early_exit']) ? 1 : 0;
        $earlyReason = trim($_POST['early_exit_reason'] ?? '') ?: null;
        $chk = $pdo->prepare('SELECT id, entry_time, exit_time FROM attendance WHERE staff_id=:sid AND attendance_date=:dt');
        $chk->execute([':sid' => $u['profile_id'], ':dt' => $date]);
        $row = $chk->fetch();
        if (!$row || !$row['entry_time']) {
            $message = 'Please clock in first before clocking out.';
            $msgType = 'warning';
        } elseif ($row['exit_time']) {
            $message = 'Already clocked out today at ' . date('h:i A', strtotime($row['exit_time']));
            $msgType = 'warning';
        } else {
            $pdo->prepare('UPDATE attendance SET exit_time=:t,early_exit=:ee,early_exit_reason=:eer,updated_at=:ua WHERE id=:id')
                ->execute([':t'=>$time,':ee'=>$earlyExit,':eer'=>$earlyReason,':ua'=>$now,':id'=>$row['id']]);
            $message = 'Clocked out at ' . date('h:i A') . ($earlyExit ? ' (Early Exit)' : '');
        }
    }
}

// ── Helpers ──────────────────────────────────────────────────────────────────
function fmt_time(?string $t): string {
    if (!$t) return '—';
    return date('h:i A', strtotime($t));
}

function att_badge(string $status): string {
    return match ($status) {
        'present'  => '<span class="badge badge-success">Present</span>',
        'absent'   => '<span class="badge badge-danger">Absent</span>',
        'half_day' => '<span class="badge badge-warning text-dark">Half Day</span>',
        'late'     => '<span class="badge badge-info">Late</span>',
        default    => '<span class="badge badge-secondary">' . e($status) . '</span>',
    };
}

// ── Data ─────────────────────────────────────────────────────────────────────
$selDate = $_GET['date'] ?? date('Y-m-d');
$prevDay = date('Y-m-d', strtotime($selDate . ' -1 day'));
$nextDay = date('Y-m-d', strtotime($selDate . ' +1 day'));

if ($isAdmin) {
    $staffList = $pdo->query("SELECT id, full_name, role FROM profiles ORDER BY full_name")->fetchAll();

    $attStmt = $pdo->prepare('SELECT a.*, p.full_name FROM attendance a JOIN profiles p ON p.id=a.staff_id WHERE a.attendance_date=:dt');
    $attStmt->execute([':dt' => $selDate]);
    $attMap = [];
    foreach ($attStmt->fetchAll() as $r) $attMap[$r['staff_id']] = $r;

    $totalStaff    = count($staffList);
    $marked        = count($attMap);
    $presentCount  = 0; $absentCount = 0; $earlyExitCount = 0; $lateCount = 0;
    foreach ($attMap as $r) {
        if (in_array($r['status'], ['present', 'late', 'half_day'])) $presentCount++;
        if ($r['status'] === 'absent') $absentCount++;
        if ($r['early_exit']) $earlyExitCount++;
        if ($r['status'] === 'late') $lateCount++;
    }
} else {
    $todayStmt = $pdo->prepare('SELECT * FROM attendance WHERE staff_id=:sid AND attendance_date=:dt');
    $todayStmt->execute([':sid' => $u['profile_id'], ':dt' => date('Y-m-d')]);
    $myToday = $todayStmt->fetch() ?: null;

    $histStmt = $pdo->prepare('SELECT * FROM attendance WHERE staff_id=:sid ORDER BY attendance_date DESC LIMIT 30');
    $histStmt->execute([':sid' => $u['profile_id']]);
    $myHistory = $histStmt->fetchAll();
}

render_header('Daily Attendance');
?>

<?php if ($message): ?>
  <div class="alert alert-<?= e($msgType) ?> alert-dismissible">
    <?= e($message) ?>
    <button type="button" class="close" data-dismiss="alert"><span>&times;</span></button>
  </div>
<?php endif; ?>

<?php if ($isAdmin): ?>
<!-- ══════════════════════════════════════════════════════ ADMIN VIEW -->

<!-- Date navigation -->
<div class="card card-outline card-primary mb-3">
  <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
    <h3 class="card-title mb-0"><i class="fas fa-calendar-check mr-2"></i>Daily Attendance</h3>
    <div class="d-flex align-items-center">
      <a href="?page=attendance&date=<?= e($prevDay) ?>" class="btn btn-sm btn-outline-secondary mr-1">
        <i class="fas fa-chevron-left"></i>
      </a>
      <form method="get" class="d-inline-flex">
        <input type="hidden" name="page" value="attendance">
        <input type="date" name="date" value="<?= e($selDate) ?>" class="form-control form-control-sm"
          style="width:160px;" onchange="this.form.submit()">
      </form>
      <a href="?page=attendance&date=<?= e($nextDay) ?>" class="btn btn-sm btn-outline-secondary ml-1">
        <i class="fas fa-chevron-right"></i>
      </a>
      <a href="?page=attendance" class="btn btn-sm btn-outline-primary ml-2">Today</a>
    </div>
  </div>
</div>

<!-- Summary cards -->
<div class="row">
  <div class="col-6 col-md-3">
    <div class="small-box bg-success">
      <div class="inner"><h3><?= $presentCount ?></h3><p>Present</p></div>
      <div class="icon"><i class="fas fa-user-check"></i></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="small-box bg-danger">
      <div class="inner"><h3><?= $absentCount ?></h3><p>Absent</p></div>
      <div class="icon"><i class="fas fa-user-times"></i></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="small-box bg-warning">
      <div class="inner"><h3><?= $earlyExitCount ?></h3><p>Early Exit</p></div>
      <div class="icon"><i class="fas fa-door-open"></i></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="small-box bg-secondary">
      <div class="inner"><h3><?= $totalStaff - $marked ?></h3><p>Not Marked</p></div>
      <div class="icon"><i class="fas fa-question-circle"></i></div>
    </div>
  </div>
</div>

<!-- Staff attendance table -->
<div class="card">
  <div class="card-header">
    <h3 class="card-title">
      <i class="fas fa-list mr-1"></i>
      Staff — <?= e(date('D, d M Y', strtotime($selDate))) ?>
    </h3>
    <div class="card-tools">
      <span class="badge badge-light border"><?= $marked ?> / <?= $totalStaff ?> marked</span>
    </div>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-striped table-hover mb-0">
        <thead class="thead-light">
          <tr>
            <th>Staff Member</th>
            <th>Role</th>
            <th>Status</th>
            <th>Entry</th>
            <th>Exit</th>
            <th>Early Exit</th>
            <th>Notes</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($staffList as $staff): ?>
            <?php $att = $attMap[$staff['id']] ?? null; ?>
            <tr>
              <td><strong><?= e($staff['full_name']) ?></strong></td>
              <td><span class="badge badge-light border"><?= e($staff['role']) ?></span></td>
              <td><?= $att ? att_badge($att['status']) : '<span class="text-muted small">—</span>' ?></td>
              <td><?= $att ? fmt_time($att['entry_time']) : '—' ?></td>
              <td><?= $att ? fmt_time($att['exit_time']) : '—' ?></td>
              <td>
                <?php if ($att && $att['early_exit']): ?>
                  <span class="badge badge-warning text-dark"
                    title="<?= e($att['early_exit_reason'] ?? '') ?>">
                    <i class="fas fa-sign-out-alt"></i> Yes
                  </span>
                <?php else: ?>
                  <span class="text-muted">—</span>
                <?php endif; ?>
              </td>
              <td class="small text-muted"><?= $att && $att['notes'] ? e(mb_strimwidth($att['notes'], 0, 40, '…')) : '' ?></td>
              <td>
                <button class="btn btn-xs <?= $att ? 'btn-outline-primary' : 'btn-primary' ?> mark-btn"
                  data-id="<?= e($staff['id']) ?>"
                  data-name="<?= e($staff['full_name']) ?>"
                  data-status="<?= e($att['status'] ?? 'present') ?>"
                  data-entry="<?= e($att['entry_time'] ?? '') ?>"
                  data-exit="<?= e($att['exit_time'] ?? '') ?>"
                  data-early="<?= (int)($att['early_exit'] ?? 0) ?>"
                  data-early-reason="<?= e($att['early_exit_reason'] ?? '') ?>"
                  data-notes="<?= e($att['notes'] ?? '') ?>"
                  data-toggle="modal" data-target="#markModal">
                  <i class="fas fa-<?= $att ? 'edit' : 'plus' ?>"></i>
                  <?= $att ? 'Edit' : 'Mark' ?>
                </button>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$staffList): ?>
            <tr><td colspan="8" class="text-center text-muted py-3">No staff found.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Mark/Edit Modal -->
<div class="modal fade" id="markModal" tabindex="-1" role="dialog">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title">
          <i class="fas fa-calendar-check mr-1"></i>
          Attendance — <span id="modalStaffName"></span>
        </h5>
        <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
      </div>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="mark">
        <input type="hidden" name="staff_id" id="modalStaffId">
        <input type="hidden" name="attendance_date" value="<?= e($selDate) ?>">
        <div class="modal-body">
          <div class="form-group">
            <label>Status</label>
            <select class="form-control" name="status" id="modalStatus">
              <option value="present">Present</option>
              <option value="absent">Absent</option>
              <option value="half_day">Half Day</option>
              <option value="late">Late</option>
            </select>
          </div>
          <div class="form-row">
            <div class="form-group col-6">
              <label>Entry Time</label>
              <input type="time" class="form-control" name="entry_time" id="modalEntry">
            </div>
            <div class="form-group col-6">
              <label>Exit Time</label>
              <input type="time" class="form-control" name="exit_time" id="modalExit">
            </div>
          </div>
          <div class="form-group">
            <div class="custom-control custom-checkbox">
              <input type="checkbox" class="custom-control-input" name="early_exit" id="modalEarlyExit" value="1">
              <label class="custom-control-label" for="modalEarlyExit">Early Exit</label>
            </div>
          </div>
          <div class="form-group" id="earlyReasonGroup" style="display:none;">
            <label>Early Exit Reason</label>
            <input type="text" class="form-control" name="early_exit_reason" id="modalEarlyReason"
              placeholder="Reason for early exit" maxlength="255">
          </div>
          <div class="form-group">
            <label>Notes <span class="text-muted small">(optional)</span></label>
            <textarea class="form-control" name="notes" id="modalNotes" rows="2" placeholder="Additional notes"></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">
            <i class="fas fa-save mr-1"></i> Save Attendance
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
document.querySelectorAll('.mark-btn').forEach(function (btn) {
  btn.addEventListener('click', function () {
    document.getElementById('modalStaffId').value      = this.dataset.id;
    document.getElementById('modalStaffName').textContent = this.dataset.name;
    document.getElementById('modalStatus').value       = this.dataset.status;
    document.getElementById('modalEntry').value        = (this.dataset.entry || '').substring(0, 5);
    document.getElementById('modalExit').value         = (this.dataset.exit  || '').substring(0, 5);
    var ee = this.dataset.early === '1';
    document.getElementById('modalEarlyExit').checked  = ee;
    document.getElementById('modalEarlyReason').value  = this.dataset.earlyReason || '';
    document.getElementById('earlyReasonGroup').style.display = ee ? 'block' : 'none';
    document.getElementById('modalNotes').value        = this.dataset.notes || '';
  });
});
document.getElementById('modalEarlyExit').addEventListener('change', function () {
  document.getElementById('earlyReasonGroup').style.display = this.checked ? 'block' : 'none';
});
</script>

<?php else: ?>
<!-- ══════════════════════════════════════════════════════ STAFF VIEW -->

<!-- Today clock-in/out card -->
<div class="card">
  <div class="card-header">
    <h3 class="card-title">
      <i class="fas fa-clock mr-2"></i>Today — <?= date('D, d M Y') ?>
    </h3>
    <div class="card-tools">
      <?= $myToday ? att_badge($myToday['status']) : '' ?>
      <?php if ($myToday && $myToday['early_exit']): ?>
        <span class="badge badge-warning text-dark ml-1">Early Exit</span>
      <?php endif; ?>
    </div>
  </div>
  <div class="card-body">
    <div class="row mb-3">
      <div class="col-sm-6 mb-3 mb-sm-0">
        <div class="info-box mb-0">
          <span class="info-box-icon <?= $myToday && $myToday['entry_time'] ? 'bg-success' : 'bg-gray' ?>">
            <i class="fas fa-sign-in-alt"></i>
          </span>
          <div class="info-box-content">
            <span class="info-box-text">Entry Time</span>
            <span class="info-box-number">
              <?= $myToday && $myToday['entry_time'] ? fmt_time($myToday['entry_time']) : 'Not recorded' ?>
            </span>
          </div>
        </div>
      </div>
      <div class="col-sm-6">
        <div class="info-box mb-0">
          <span class="info-box-icon <?= $myToday && $myToday['exit_time'] ? 'bg-danger' : 'bg-gray' ?>">
            <i class="fas fa-sign-out-alt"></i>
          </span>
          <div class="info-box-content">
            <span class="info-box-text">Exit Time</span>
            <span class="info-box-number">
              <?= $myToday && $myToday['exit_time'] ? fmt_time($myToday['exit_time']) : 'Not recorded' ?>
            </span>
          </div>
        </div>
      </div>
    </div>

    <div class="d-flex flex-wrap" style="gap:8px;">
      <?php if (!$myToday || !$myToday['entry_time']): ?>
        <form method="post">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="clock_in">
          <button class="btn btn-success btn-lg">
            <i class="fas fa-sign-in-alt mr-1"></i> Clock In
          </button>
        </form>
      <?php endif; ?>

      <?php if ($myToday && $myToday['entry_time'] && !$myToday['exit_time']): ?>
        <button class="btn btn-danger btn-lg" data-toggle="modal" data-target="#clockOutModal">
          <i class="fas fa-sign-out-alt mr-1"></i> Clock Out
        </button>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Attendance history table -->
<div class="card">
  <div class="card-header">
    <h3 class="card-title">My Attendance — Last 30 Days</h3>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-striped mb-0">
        <thead class="thead-light">
          <tr>
            <th>Date</th>
            <th>Status</th>
            <th>Entry</th>
            <th>Exit</th>
            <th>Early Exit</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($myHistory as $h): ?>
            <tr>
              <td><?= e(date('D, d M Y', strtotime($h['attendance_date']))) ?></td>
              <td><?= att_badge($h['status']) ?></td>
              <td><?= fmt_time($h['entry_time']) ?></td>
              <td><?= fmt_time($h['exit_time']) ?></td>
              <td>
                <?php if ($h['early_exit']): ?>
                  <span class="badge badge-warning text-dark"
                    title="<?= e($h['early_exit_reason'] ?? '') ?>">Yes</span>
                <?php else: ?>
                  <span class="text-muted">—</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$myHistory): ?>
            <tr><td colspan="5" class="text-center text-muted py-3">No attendance records yet.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Clock Out Modal -->
<div class="modal fade" id="clockOutModal" tabindex="-1" role="dialog">
  <div class="modal-dialog modal-sm" role="document">
    <div class="modal-content">
      <div class="modal-header bg-danger text-white">
        <h5 class="modal-title"><i class="fas fa-sign-out-alt mr-1"></i> Clock Out</h5>
        <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
      </div>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="clock_out">
        <div class="modal-body">
          <div class="custom-control custom-checkbox mb-2">
            <input type="checkbox" class="custom-control-input" name="early_exit" id="earlyExitCheck" value="1">
            <label class="custom-control-label" for="earlyExitCheck">Early Exit</label>
          </div>
          <div id="earlyReasonWrap" style="display:none;">
            <div class="form-group mb-0">
              <label>Reason</label>
              <input type="text" class="form-control" name="early_exit_reason"
                placeholder="Reason for early exit" maxlength="255">
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-danger">
            <i class="fas fa-sign-out-alt mr-1"></i> Clock Out Now
          </button>
        </div>
      </form>
    </div>
  </div>
</div>
<script>
document.getElementById('earlyExitCheck').addEventListener('change', function () {
  document.getElementById('earlyReasonWrap').style.display = this.checked ? 'block' : 'none';
});
</script>

<?php endif; ?>

<?php render_footer(); ?>
