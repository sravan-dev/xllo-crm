<?php
declare(strict_types=1);
require_once __DIR__ . '/_layout.php';

$u = current_user();
$isSuperadmin = in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist']);
$message = $_GET['msg'] ?? '';
$jsAlert = null;
if ($message === 'No report found for selected date.') {
  $jsAlert = $message;
  $message = '';
}
$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && in_array(strtolower((string) $_SERVER['HTTP_X_REQUESTED_WITH']), ['xmlhttprequest', 'fetch'], true);
$ajaxPayload = null;

// Normalize helper
function _nr($v): int
{
  $s = strtolower(trim((string) $v));
  if ($s === '' || $s === 'nil' || $s === 'nill' || $s === 'null' || $s === '-')
    return 0;
  return (int) $v;
}

function daily_report_payload(array $row): array
{
  $clean = static function ($value, $fallback = '') {
    if ($value === null)
      return $fallback;
    $trimmed = trim((string) $value);
    return $trimmed === '' ? $fallback : $trimmed;
  };
  $remarks = trim((string) ($row['remarks'] ?? ''));
  $staffName = trim((string) ($row['staff_name'] ?? ''));
  return [
    'id' => (string) ($row['id'] ?? ''),
    'report_date' => $clean($row['report_date'] ?? ''),
    'report_date_edit' => substr((string) ($row['report_date'] ?? ''), 0, 10),
    'staff_id' => (string) ($row['staff_id'] ?? ''),
    'staff_name' => $staffName,
    'staff_name_raw' => $staffName,
    'staff_label' => $staffName !== '' ? $staffName : '-',
    'calls_made' => (int) ($row['calls_made'] ?? 0),
    'calls_answered' => (int) ($row['calls_answered'] ?? 0),
    'calls_unattended' => (int) ($row['calls_unattended'] ?? 0),
    'interested_clients' => (int) ($row['interested_clients'] ?? 0),
    'not_interested_clients' => (int) ($row['not_interested_clients'] ?? 0),
    'followups_scheduled' => (int) ($row['followups_scheduled'] ?? 0),
    'new_leads_generated' => $clean($row['new_leads_generated'] ?? '', '-'),
    'new_leads_generated_raw' => trim((string) ($row['new_leads_generated'] ?? '')),
    'applications_collected' => (int) ($row['applications_collected'] ?? 0),
    'payments_received' => $clean($row['payments_received'] ?? '', '-'),
    'payments_received_raw' => trim((string) ($row['payments_received'] ?? '')),
    'mode_of_payment' => $clean($row['mode_of_payment'] ?? '', '-'),
    'mode_of_payment_raw' => trim((string) ($row['mode_of_payment'] ?? '')),
    'documents_collected' => (int) ($row['documents_collected'] ?? 0),
    'issues_faced' => $clean($row['issues_faced'] ?? '', '-'),
    'issues_faced_raw' => trim((string) ($row['issues_faced'] ?? '')),
    'remarks' => $remarks,
    'remarks_raw' => $remarks,
    'has_remarks' => $remarks !== '',
  ];
}

// Load staff list
if (in_array($u['role'], ['superadmin', 'it specialist'])) {
  $staff = $pdo->query('SELECT id, full_name, email FROM profiles ORDER BY full_name, email')->fetchAll();
} else {
  $stmt = $pdo->prepare('SELECT id, full_name, email FROM profiles WHERE id = :id');
  $stmt->execute([':id' => $u['profile_id']]);
  $staff = $stmt->fetchAll();
}

// Handle Create
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
  csrf_check();
  $reportDate = $_POST['report_date'] ?: date('Y-m-d');
  $staffId = $_POST['staff_id'] ?? '';
  $staffName = trim($_POST['staff_name'] ?? '');
  if (!$staffName && $staffId) {
    $stmt = $pdo->prepare('SELECT COALESCE(NULLIF(TRIM(full_name),""), email) as name FROM profiles WHERE id = :id');
    $stmt->execute([':id' => $staffId]);
    $staffName = (string) ($stmt->fetch()['name'] ?? '');
  }
  if (!$staffName) {
    $staffName = (string) ($u['full_name'] ?? $u['email'] ?? '');
  }

  $newId = uuid();
  $data = [
    ':id' => $newId,
    ':report_date' => $reportDate,
    ':staff_id' => $staffId ?: null,
    ':staff_name' => $staffName,
    ':calls_made' => _nr($_POST['calls_made'] ?? 0),
    ':calls_answered' => _nr($_POST['calls_answered'] ?? 0),
    ':calls_unattended' => _nr($_POST['calls_unattended'] ?? 0),
    ':interested_clients' => _nr($_POST['interested_clients'] ?? 0),
    ':not_interested_clients' => _nr($_POST['not_interested_clients'] ?? 0),
    ':followups_scheduled' => _nr($_POST['followups_scheduled'] ?? 0),
    ':new_leads_generated' => trim((string) ($_POST['new_leads_generated'] ?? '')) ?: null,
    ':applications_collected' => _nr($_POST['applications_collected'] ?? 0),
    ':payments_received' => trim((string) ($_POST['payments_received'] ?? '')) ?: null,
    ':mode_of_payment' => trim((string) ($_POST['mode_of_payment'] ?? '')) ?: null,
    ':documents_collected' => _nr($_POST['documents_collected'] ?? 0),
    ':issues_faced' => trim((string) ($_POST['issues_faced'] ?? '')) ?: null,
    ':remarks' => trim((string) ($_POST['remarks'] ?? '')) ?: null,
    ':created_by' => $u['profile_id'] ?? null,
  ];

  $pdo->prepare('INSERT INTO daily_reports (
        id, report_date, staff_id, staff_name,
        calls_made, calls_answered, calls_unattended,
        interested_clients, not_interested_clients, followups_scheduled,
        new_leads_generated, applications_collected, payments_received,
        mode_of_payment, documents_collected, issues_faced, remarks, created_by
    ) VALUES (
        :id, :report_date, :staff_id, :staff_name,
        :calls_made, :calls_answered, :calls_unattended,
        :interested_clients, :not_interested_clients, :followups_scheduled,
        :new_leads_generated, :applications_collected, :payments_received,
        :mode_of_payment, :documents_collected, :issues_faced, :remarks, :created_by
    )')->execute($data);
  $message = 'Daily report added';
  if ($isAjax) {
    $stmt = $pdo->prepare('SELECT * FROM daily_reports WHERE id = :id');
    $stmt->execute([':id' => $newId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $ajaxPayload = [
      'ok' => true,
      'message' => $message,
      'report' => daily_report_payload($row),
    ];
  }
}

// Handle Update/Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(($_POST['action'] ?? ''), ['update', 'delete'], true)) {
  csrf_check();
  $id = $_POST['id'] ?? '';
  $action = $_POST['action'];
  if ($id) {
    if (!in_array($u['role'], ['superadmin', 'it specialist'])) {
      $chk = $pdo->prepare('SELECT COUNT(1) as c FROM daily_reports WHERE id = :id AND COALESCE(staff_id, created_by) = :aid');
      $chk->execute([':id' => $id, ':aid' => $u['profile_id']]);
      if ((int) ($chk->fetch()['c'] ?? 0) === 0) {
        $message = 'Forbidden';
      }
    }
    if (empty($message)) {
      if ($action === 'update') {
        $data = [
          ':id' => $id,
          ':report_date' => $_POST['report_date'] ?: date('Y-m-d'),
          ':staff_id' => $_POST['staff_id'] ?: null,
          ':staff_name' => trim((string) ($_POST['staff_name'] ?? '')),
          ':calls_made' => _nr($_POST['calls_made'] ?? 0),
          ':calls_answered' => _nr($_POST['calls_answered'] ?? 0),
          ':calls_unattended' => _nr($_POST['calls_unattended'] ?? 0),
          ':interested_clients' => _nr($_POST['interested_clients'] ?? 0),
          ':not_interested_clients' => _nr($_POST['not_interested_clients'] ?? 0),
          ':followups_scheduled' => _nr($_POST['followups_scheduled'] ?? 0),
          ':new_leads_generated' => trim((string) ($_POST['new_leads_generated'] ?? '')) ?: null,
          ':applications_collected' => _nr($_POST['applications_collected'] ?? 0),
          ':payments_received' => trim((string) ($_POST['payments_received'] ?? '')) ?: null,
          ':mode_of_payment' => trim((string) ($_POST['mode_of_payment'] ?? '')) ?: null,
          ':documents_collected' => _nr($_POST['documents_collected'] ?? 0),
          ':issues_faced' => trim((string) ($_POST['issues_faced'] ?? '')) ?: null,
          ':remarks' => trim((string) ($_POST['remarks'] ?? '')) ?: null,
        ];
        $pdo->prepare('UPDATE daily_reports SET 
                    report_date=:report_date, staff_id=:staff_id, staff_name=:staff_name,
                    calls_made=:calls_made, calls_answered=:calls_answered, calls_unattended=:calls_unattended,
                    interested_clients=:interested_clients, not_interested_clients=:not_interested_clients,
                    followups_scheduled=:followups_scheduled, new_leads_generated=:new_leads_generated,
                    applications_collected=:applications_collected, payments_received=:payments_received,
                    mode_of_payment=:mode_of_payment, documents_collected=:documents_collected,
                    issues_faced=:issues_faced, remarks=:remarks, updated_at=CURRENT_TIMESTAMP
                    WHERE id=:id')->execute($data);
        $message = 'Daily report updated';
        if ($isAjax) {
          $stmt = $pdo->prepare('SELECT * FROM daily_reports WHERE id = :id');
          $stmt->execute([':id' => $id]);
          $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
          $ajaxPayload = [
            'ok' => true,
            'message' => $message,
            'report' => daily_report_payload($row),
          ];
        }
      } elseif ($action === 'delete') {
        $pdo->prepare('DELETE FROM daily_reports WHERE id = :id')->execute([':id' => $id]);
        $message = 'Daily report deleted';
        if ($isAjax) {
          $ajaxPayload = ['ok' => true, 'message' => $message, 'id' => $id];
        }
      }
    }
  }
}

if ($isAjax && $ajaxPayload === null && $message !== '') {
  $ajaxPayload = ['ok' => false, 'message' => $message];
}
if ($isAjax && $ajaxPayload !== null) {
  header('Content-Type: application/json');
  echo json_encode($ajaxPayload);
  exit;
}

// Fetch Data
$calendarEvents = [];
$rows = [];

if (in_array($u['role'], ['superadmin', 'it specialist'])) {
  // Get latest report for each staff for Grid View
  $rows = $pdo->query('
      SELECT dr.* 
      FROM daily_reports dr
      INNER JOIN (
          SELECT staff_id, MAX(report_date) as max_date
          FROM daily_reports
          WHERE staff_id IS NOT NULL
          GROUP BY staff_id
      ) latest ON dr.staff_id = latest.staff_id AND dr.report_date = latest.max_date
      ORDER BY dr.staff_name ASC
  ')->fetchAll();
} else {
  // For staff, fetch ALL reports for Calendar View
  $stmt = $pdo->prepare('SELECT id, report_date FROM daily_reports WHERE staff_id = :id');
  $stmt->execute([':id' => $u['profile_id']]);
  $rawEvents = $stmt->fetchAll(PDO::FETCH_ASSOC);

  foreach ($rawEvents as $e) {
    $calendarEvents[] = [
      'title' => 'Report Submitted',
      'start' => substr($e['report_date'], 0, 10),
      'url' => '?page=report_dashboard&id=' . $e['id'],
      'backgroundColor' => '#28a745',
      'borderColor' => '#28a745',
      'allDay' => true
    ];
  }
}

render_header('Daily Reports');
if ($jsAlert) {
  echo "<script>alert('" . e($jsAlert) . "'); window.history.replaceState(null, '', '?page=daily_reports');</script>";
}
$flashClass = $message ? 'alert-success' : 'd-none';

// Colors for small boxes
$colors = ['bg-info', 'bg-success', 'bg-warning', 'bg-danger', 'bg-primary', 'bg-indigo', 'bg-navy', 'bg-purple', 'bg-teal'];
?>
<div id="dailyReportFlash" class="alert <?= $flashClass ?> my-2" role="alert" <?= $message ? '' : ' aria-hidden="true"' ?>><?= $message ? e($message) : '' ?></div>

<div class="d-flex align-items-center mb-2">
  <?php if ($isSuperadmin): ?>
    <button class="btn btn-primary ml-auto" type="button" data-toggle="modal" data-target="#drModal">
      <i class="fas fa-plus"></i> Add Daily Report
    </button>
  <?php else: ?>
    <!-- Staff can add report via calendar click, but keep button as backup -->
    <button class="btn btn-primary ml-auto" type="button" data-toggle="modal" data-target="#drModal">
      <i class="fas fa-plus"></i> Add Daily Report
    </button>
  <?php endif; ?>
</div>

<?php if ($isSuperadmin): ?>
  <!-- Superadmin Grid View -->
  <div class="card card-primary mb-3">
    <div class="card-body p-3">
      <div id="dailyReportsGrid" class="row">
        <?php foreach ($rows as $i => $r):
          $color = $colors[$i % count($colors)];
          ?>
          <div class="col-md-4 col-lg-3 mb-4 report-card-container" data-report-id="<?= e($r['id']) ?>">
            <div class="small-box <?= $color ?> h-100 position-relative">
              <div class="inner">
                <h3 style="font-size: 1.5rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                  <?= e($r['staff_name'] ?: 'Unknown') ?>
                </h3>
                <p><?= e(date('M j, Y', strtotime($r['report_date']))) ?></p>
              </div>
              <div class="icon">
                <i class="fas fa-user"></i>
              </div>
              <a href="?page=report_dashboard&id=<?= e($r['id']) ?>" class="small-box-footer">
                More info <i class="fas fa-arrow-circle-right"></i>
              </a>

              <div class="dropdown position-absolute" style="top: 5px; right: 10px;">
                <button class="btn btn-link text-white p-0" type="button" data-toggle="dropdown" aria-haspopup="true"
                  aria-expanded="false">
                  <i class="fas fa-ellipsis-v"></i>
                </button>
                <div class="dropdown-menu dropdown-menu-right">
                  <a class="dropdown-item" href="#" data-toggle="modal" data-target="#editDR<?= e($r['id']) ?>"><i
                      class="fas fa-edit mr-2"></i> Edit Latest</a>
                  <a class="dropdown-item text-danger" href="#" data-toggle="modal"
                    data-target="#deleteDR<?= e($r['id']) ?>"><i class="fas fa-trash mr-2"></i> Delete Latest</a>
                </div>
              </div>
            </div>
          </div>

          <!-- Edit/Delete Modals (Only needed for Superadmin grid items) -->
          <!-- ... (omitted for brevity, but logic is handled by JS for dynamic updates anyway) ... -->
          <!-- Actually, we need to render them if we want them to work immediately without JS re-render -->
          <div class="modal fade" id="editDR<?= e($r['id']) ?>" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog modal-xl" role="document">
              <div class="modal-content">
                <form method="post" class="dr-form" data-action="update">
                  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="update">
                  <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                  <div class="modal-header">
                    <h5 class="modal-title">Edit Daily Report</h5><button type="button" class="close"
                      data-dismiss="modal"><span>&times;</span></button>
                  </div>
                  <div class="modal-body">
                    <div class="form-row">
                      <div class="form-group col-12 col-md-3"><label>Date</label><input class="form-control" type="date"
                          name="report_date" value="<?= e(substr($r['report_date'], 0, 10)) ?>" <?= $isSuperadmin ? '' : ' readonly' ?> required></div>
                      <div class="form-group col-12 col-md-4"><label>Staff</label>
                        <select class="form-control" name="staff_id">
                          <option value="">- Select -</option>
                          <?php foreach ($staff as $s):
                            $nm = trim(($s['full_name'] ?? '') ?: ($s['email'] ?? ''));
                            $sel = (($r['staff_id'] ?? '') === $s['id']) ? 'selected' : ''; ?>
                            <option value="<?= e($s['id']) ?>" <?= $sel ?>><?= e($nm) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                      <div class="form-group col-12 col-md-5"><label>Staff Name (override)</label><input
                          class="form-control" name="staff_name" value="<?= e($r['staff_name'] ?? '') ?>"></div>
                      <!-- Fields -->
                      <div class="form-group col-6 col-md-3"><label>Total Calls</label><input class="form-control"
                          type="number" name="calls_made" value="<?= e($r['calls_made']) ?>" required></div>
                      <div class="form-group col-6 col-md-3"><label>Answered</label><input class="form-control"
                          type="number" name="calls_answered" value="<?= e($r['calls_answered']) ?>" required></div>
                      <div class="form-group col-6 col-md-3"><label>Unattended</label><input class="form-control"
                          type="number" name="calls_unattended" value="<?= e($r['calls_unattended']) ?>" required></div>
                      <div class="form-group col-6 col-md-3"><label>Interested</label><input class="form-control"
                          type="number" name="interested_clients" value="<?= e($r['interested_clients']) ?>" required></div>
                      <div class="form-group col-6 col-md-3"><label>Not Interested</label><input class="form-control"
                          type="number" name="not_interested_clients" value="<?= e($r['not_interested_clients']) ?>"
                          required></div>
                      <div class="form-group col-6 col-md-3"><label>Follow-Ups Scheduled</label><input class="form-control"
                          type="number" name="followups_scheduled" value="<?= e($r['followups_scheduled']) ?>" required>
                      </div>
                      <div class="form-group col-6 col-md-3"><label>New Leads Generated</label><input class="form-control"
                          name="new_leads_generated" value="<?= e($r['new_leads_generated'] ?? '') ?>"></div>
                      <div class="form-group col-6 col-md-3"><label>Applications Collected</label><input
                          class="form-control" type="number" name="applications_collected"
                          value="<?= e($r['applications_collected']) ?>" required></div>
                      <div class="form-group col-6 col-md-3"><label>Payments Received</label><input class="form-control"
                          name="payments_received" value="<?= e($r['payments_received'] ?? '') ?>"></div>
                      <div class="form-group col-6 col-md-3"><label>Mode of Payment</label><input class="form-control"
                          name="mode_of_payment" value="<?= e($r['mode_of_payment'] ?? '') ?>"></div>
                      <div class="form-group col-6 col-md-3"><label>Documents Collected</label><input class="form-control"
                          type="number" name="documents_collected" value="<?= e($r['documents_collected']) ?>" required>
                      </div>
                      <div class="form-group col-12 col-md-6"><label>Any Issues Faced</label><input class="form-control"
                          name="issues_faced" value="<?= e($r['issues_faced'] ?? '') ?>"></div>
                      <div class="form-group col-12"><label>Remarks / Action Required</label><textarea class="form-control"
                          name="remarks" rows="2"><?= e($r['remarks'] ?? '') ?></textarea></div>
                    </div>
                  </div>
                  <div class="modal-footer"><button type="button" class="btn btn-secondary"
                      data-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save</button></div>
                </form>
              </div>
            </div>
          </div>
          <div class="modal fade" id="deleteDR<?= e($r['id']) ?>" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog" role="document">
              <div class="modal-content">
                <form method="post" class="dr-form" data-action="delete">
                  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                  <div class="modal-header">
                    <h5 class="modal-title">Delete report</h5><button type="button" class="close"
                      data-dismiss="modal"><span>&times;</span></button>
                  </div>
                  <div class="modal-body">Delete this daily report for <strong><?= e($r['staff_name'] ?? '-') ?></strong> on
                    <strong><?= e($r['report_date'] ?? '-') ?></strong>?
                  </div>
                  <div class="modal-footer"><button type="button" class="btn btn-secondary"
                      data-dismiss="modal">Cancel</button><button class="btn btn-danger" type="submit">Delete</button></div>
                </form>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
<?php else: ?>
  <!-- Staff Calendar View -->
  <div class="card card-primary">
    <div class="card-header border-0 pb-0">
      <div class="d-flex justify-content-between align-items-center position-relative">
        <h3 class="card-title">My Reports Calendar</h3>

        <div class="position-absolute w-100 d-flex justify-content-center pointer-events-none"
          style="left: 0; pointer-events: none;">
          <div class="input-group input-group-sm" style="width: 150px; pointer-events: auto;">
            <div class="input-group-prepend">
              <span class="input-group-text"><i class="far fa-calendar-alt"></i></span>
            </div>
            <input type="month" id="calendarMonthPicker" class="form-control" value="<?= date('Y-m') ?>">
          </div>
        </div>

        <div class="card-tools">
          <!-- Empty tools for now, but keeps layout balanced if needed -->
        </div>
      </div>
    </div>
    <div class="card-body p-0">
      <div id="calendar"></div>
    </div>
  </div>
<?php endif; ?>

<!-- Add Daily Report Modal -->
<div class="modal fade" id="drModal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-xl" role="document">
    <div class="modal-content">
      <form method="post" class="dr-form" data-action="create">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="create">
        <div class="modal-header">
          <h5 class="modal-title">Add Daily Report</h5>
          <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span
              aria-hidden="true">&times;</span></button>
        </div>
        <div class="modal-body">
          <div class="form-row">
            <div class="form-group col-12 col-md-3">
              <label>Date</label>
              <input class="form-control" type="date" name="report_date" id="modalReportDate"
                value="<?= e(date('Y-m-d')) ?>" <?= $isSuperadmin ? '' : ' readonly' ?> required>
            </div>
            <div class="form-group col-12 col-md-4">
              <label>Staff</label>
              <select class="form-control" name="staff_id">
                <option value="">- Select -</option>
                <?php foreach ($staff as $s):
                  $nm = trim(($s['full_name'] ?? '') ?: ($s['email'] ?? '')); ?>
                  <option value="<?= e($s['id']) ?>" <?= ($u['profile_id'] ?? '') === $s['id'] ? 'selected' : '' ?>>
                    <?= e($nm) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group col-12 col-md-5">
              <label>Staff Name (override)</label>
              <input class="form-control" type="text" name="staff_name" placeholder="e.g. Akash kumar">
            </div>

            <div class="form-group col-6 col-md-3"><label>Total Calls</label><input class="form-control" type="number"
                name="calls_made" required></div>
            <div class="form-group col-6 col-md-3"><label>Answered</label><input class="form-control" type="number"
                name="calls_answered" required></div>
            <div class="form-group col-6 col-md-3"><label>Unattended</label><input class="form-control" type="number"
                name="calls_unattended" required></div>
            <div class="form-group col-6 col-md-3"><label>Interested</label><input class="form-control" type="number"
                name="interested_clients" required></div>
            <div class="form-group col-6 col-md-3"><label>Not Interested</label><input class="form-control"
                type="number" name="not_interested_clients" required></div>
            <div class="form-group col-6 col-md-3"><label>Follow-Ups Scheduled</label><input class="form-control"
                type="number" name="followups_scheduled" required></div>
            <div class="form-group col-6 col-md-3"><label>New Leads Generated</label><input class="form-control"
                type="text" name="new_leads_generated" placeholder="e.g. 0 or Nil"></div>
            <div class="form-group col-6 col-md-3"><label>Applications Collected</label><input class="form-control"
                type="number" name="applications_collected" required></div>
            <div class="form-group col-6 col-md-3"><label>Payments Received</label><input class="form-control"
                type="text" name="payments_received" placeholder="e.g. 0 or Nil"></div>
            <div class="form-group col-6 col-md-3"><label>Mode of Payment</label><input class="form-control" type="text"
                name="mode_of_payment" placeholder="e.g. Cash / UPI / Nil"></div>
            <div class="form-group col-6 col-md-3"><label>Documents Collected</label><input class="form-control"
                type="number" name="documents_collected" required></div>
            <div class="form-group col-12 col-md-6"><label>Any Issues Faced</label><input class="form-control"
                type="text" name="issues_faced" placeholder="e.g. No"></div>
            <div class="form-group col-12"><label>Remarks / Action Required</label><textarea class="form-control"
                name="remarks" rows="2" placeholder="e.g. Nil"></textarea></div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
          <button class="btn btn-primary" type="submit">Submit Report</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php
$staffOptionsForJs = [];
foreach ($staff as $s) {
  $name = trim((string) (($s['full_name'] ?? '') !== '' ? $s['full_name'] : ($s['email'] ?? '')));
  $staffOptionsForJs[] = [
    'id' => (string) ($s['id'] ?? ''),
    'label' => $name !== '' ? $name : '-',
  ];
}
?>

<?php if (!$isSuperadmin): ?>
  <!-- FullCalendar CSS/JS -->
  <script src='https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.js'></script>
<?php endif; ?>

<script>
  document.addEventListener('DOMContentLoaded', function () {
    const staffOptions = <?= json_encode($staffOptionsForJs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const isSuperadmin = <?= $isSuperadmin ? 'true' : 'false' ?>;
    const flashEl = document.getElementById('dailyReportFlash');
    const gridContainer = document.getElementById('dailyReportsGrid');
    const modalHost = document.body;
    const csrfField = document.querySelector('form.dr-form input[name="csrf"]');
    const csrfToken = csrfField ? csrfField.value : '';

    // Colors for JS dynamic cards
    const colors = ['bg-info', 'bg-success', 'bg-warning', 'bg-danger', 'bg-primary', 'bg-indigo', 'bg-navy', 'bg-purple', 'bg-teal'];

    // Calendar Logic for Staff
    if (!isSuperadmin) {
      const calendarEl = document.getElementById('calendar');
      const monthPicker = document.getElementById('calendarMonthPicker');

      if (calendarEl) {
        const calendar = new FullCalendar.Calendar(calendarEl, {
          initialView: 'dayGridMonth',
          headerToolbar: {
            left: 'prev,next today',
            center: 'title',
            right: 'dayGridMonth,listWeek'
          },
          themeSystem: 'bootstrap',
          events: <?= json_encode($calendarEvents) ?>,
          datesSet: function (info) {
            // Update picker when calendar is navigated
            if (monthPicker) {
              const date = info.view.currentStart;
              const month = (date.getMonth() + 1).toString().padStart(2, '0');
              const year = date.getFullYear();
              monthPicker.value = `${year}-${month}`;
            }
          },
          dateClick: function (info) {
            // Check if there is already an event on this day
            // We can do this by checking if any event in 'events' matches the date
            // But 'events' is the static array. Better to check calendar.getEvents()
            const events = calendar.getEvents();
            const hasEvent = events.some(e => {
              // Simple date comparison (YYYY-MM-DD)
              return e.startStr === info.dateStr;
            });

            if (!hasEvent) {
              // Open Add Modal
              const modal = document.getElementById('drModal');
              const dateInput = document.getElementById('modalReportDate');
              if (modal && dateInput) {
                dateInput.value = info.dateStr;
                // Show modal using jQuery if available (AdminLTE standard)
                if (typeof window.jQuery !== 'undefined') {
                  window.jQuery(modal).modal('show');
                }
              }
            }
          }
        });
        calendar.render();

        // Update calendar when picker changes
        if (monthPicker) {
          monthPicker.addEventListener('change', function () {
            if (this.value) {
              calendar.gotoDate(this.value + '-01');
            }
          });
        }
      }
    }

    function showFlash(message, ok = true) {
      if (!flashEl) return;
      flashEl.textContent = message;
      flashEl.classList.remove('d-none', 'alert-success', 'alert-danger');
      flashEl.classList.add(ok ? 'alert-success' : 'alert-danger');
      if (ok) {
        flashEl.setAttribute('role', 'alert');
      }
      flashEl.removeAttribute('aria-hidden');
    }

    function hideModal(node) {
      if (!node) return;
      if (typeof window.jQuery !== 'undefined' && typeof window.jQuery(node).modal === 'function') {
        window.jQuery(node).modal('hide');
        return;
      }
      node.classList.remove('show');
      node.setAttribute('aria-hidden', 'true');
      node.style.display = 'none';
      const backdrop = document.querySelector('.modal-backdrop');
      if (backdrop) {
        backdrop.parentNode.removeChild(backdrop);
      }
      document.body.classList.remove('modal-open');
    }

    function escapeHtml(value) {
      if (value === null || value === undefined) {
        return '';
      }
      return String(value).replace(/[&<>"']/g, function (c) {
        switch (c) {
          case '&': return '&amp;';
          case '<': return '&lt;';
          case '>': return '&gt;';
          case '"': return '&quot;';
          case "'": return '&#39;';
          default: return c;
        }
      });
    }

    function dataSelector(id) {
      if (window.CSS && CSS.escape) {
        return '.report-card-container[data-report-id="' + CSS.escape(id) + '"]';
      }
      return '.report-card-container[data-report-id="' + id.replace(/"/g, '\\"') + '"]';
    }

    function populateStaffSelect(select, selectedId) {
      if (!select) return;
      select.innerHTML = '';
      const blank = document.createElement('option');
      blank.value = '';
      blank.textContent = '- Select -';
      select.appendChild(blank);
      staffOptions.forEach(function (opt) {
        const option = document.createElement('option');
        option.value = opt.id;
        option.textContent = opt.label || '-';
        if (opt.id === (selectedId || '')) {
          option.selected = true;
        }
        select.appendChild(option);
      });
    }

    function renderCardHtml(report) {
      const idEsc = escapeHtml(report.id);
      const color = colors[Math.floor(Math.random() * colors.length)];

      let dateDisplay = report.report_date;
      try {
        const d = new Date(report.report_date);
        if (!isNaN(d.getTime())) {
          const options = { year: 'numeric', month: 'short', day: 'numeric' };
          dateDisplay = d.toLocaleDateString('en-US', options);
        }
      } catch (e) { }

      return `
      <div class="small-box ${color} h-100 position-relative">
        <div class="inner">
          <h3 style="font-size: 1.5rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(report.staff_label || 'Unknown')}</h3>
          <p>${escapeHtml(dateDisplay)}</p>
        </div>
        <div class="icon">
          <i class="fas fa-user"></i>
        </div>
        <a href="?page=report_dashboard&id=${idEsc}" class="small-box-footer">
          More info <i class="fas fa-arrow-circle-right"></i>
        </a>
        <div class="dropdown position-absolute" style="top: 5px; right: 10px;">
          <button class="btn btn-link text-white p-0" type="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
            <i class="fas fa-ellipsis-v"></i>
          </button>
          <div class="dropdown-menu dropdown-menu-right">
            <a class="dropdown-item" href="#" data-toggle="modal" data-target="#editDR${idEsc}"><i class="fas fa-edit mr-2"></i> Edit Latest</a>
            <a class="dropdown-item text-danger" href="#" data-toggle="modal" data-target="#deleteDR${idEsc}"><i class="fas fa-trash mr-2"></i> Delete Latest</a>
          </div>
        </div>
      </div>`;
    }

    function buildEditModal(report) {
      const modal = document.createElement('div');
      modal.className = 'modal fade';
      modal.id = 'editDR' + report.id;
      modal.setAttribute('tabindex', '-1');
      modal.setAttribute('role', 'dialog');
      modal.setAttribute('aria-hidden', 'true');
      modal.innerHTML = '\
      <div class="modal-dialog modal-xl" role="document">\
        <div class="modal-content">\
          <form method="post" class="dr-form" data-action="update">\
            <input type="hidden" name="csrf" value="">\
            <input type="hidden" name="action" value="update">\
            <input type="hidden" name="id" value="">\
            <div class="modal-header"><h5 class="modal-title">Edit Daily Report</h5><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button></div>\
            <div class="modal-body">\
              <div class="form-row">\
                <div class="form-group col-12 col-md-3"><label>Date</label><input class="form-control" type="date" name="report_date"' + (isSuperadmin ? '' : ' readonly') + ' required></div>\
                <div class="form-group col-12 col-md-4"><label>Staff</label><select class="form-control" name="staff_id"></select></div>\
                <div class="form-group col-12 col-md-5"><label>Staff Name (override)</label><input class="form-control" name="staff_name"></div>\
                <div class="form-group col-6 col-md-3"><label>Total Calls</label><input class="form-control" type="number" name="calls_made" required></div>\
                <div class="form-group col-6 col-md-3"><label>Answered</label><input class="form-control" type="number" name="calls_answered" required></div>\
                <div class="form-group col-6 col-md-3"><label>Unattended</label><input class="form-control" type="number" name="calls_unattended" required></div>\
                <div class="form-group col-6 col-md-3"><label>Interested</label><input class="form-control" type="number" name="interested_clients" required></div>\
                <div class="form-group col-6 col-md-3"><label>Not Interested</label><input class="form-control" type="number" name="not_interested_clients" required></div>\
                <div class="form-group col-6 col-md-3"><label>Follow-Ups Scheduled</label><input class="form-control" type="number" name="followups_scheduled" required></div>\
                <div class="form-group col-6 col-md-3"><label>New Leads Generated</label><input class="form-control" type="text" name="new_leads_generated"></div>\
                <div class="form-group col-6 col-md-3"><label>Applications Collected</label><input class="form-control" type="number" name="applications_collected" required></div>\
                <div class="form-group col-6 col-md-3"><label>Payments Received</label><input class="form-control" type="text" name="payments_received"></div>\
                <div class="form-group col-6 col-md-3"><label>Mode of Payment</label><input class="form-control" type="text" name="mode_of_payment"></div>\
                <div class="form-group col-6 col-md-3"><label>Documents Collected</label><input class="form-control" type="number" name="documents_collected" required></div>\
                <div class="form-group col-12 col-md-6"><label>Any Issues Faced</label><input class="form-control" type="text" name="issues_faced"></div>\
                <div class="form-group col-12"><label>Remarks / Action Required</label><textarea class="form-control" name="remarks" rows="2"></textarea></div>\
              </div>\
            </div>\
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save</button></div>\
          </form>\
        </div>\
      </div>';
      const form = modal.querySelector('form');
      form.querySelector('input[name="csrf"]').value = csrfToken;
      form.querySelector('input[name="id"]').value = report.id;
      form.querySelector('input[name="report_date"]').value = report.report_date_edit || '';
      populateStaffSelect(form.querySelector('select[name="staff_id"]'), report.staff_id || '');
      form.querySelector('input[name="staff_name"]').value = report.staff_name_raw || '';
      form.querySelector('input[name="calls_made"]').value = report.calls_made;
      form.querySelector('input[name="calls_answered"]').value = report.calls_answered;
      form.querySelector('input[name="calls_unattended"]').value = report.calls_unattended;
      form.querySelector('input[name="interested_clients"]').value = report.interested_clients;
      form.querySelector('input[name="not_interested_clients"]').value = report.not_interested_clients;
      form.querySelector('input[name="followups_scheduled"]').value = report.followups_scheduled;
      form.querySelector('input[name="new_leads_generated"]').value = report.new_leads_generated_raw || '';
      form.querySelector('input[name="applications_collected"]').value = report.applications_collected;
      form.querySelector('input[name="payments_received"]').value = report.payments_received_raw || '';
      form.querySelector('input[name="mode_of_payment"]').value = report.mode_of_payment_raw || '';
      form.querySelector('input[name="documents_collected"]').value = report.documents_collected;
      form.querySelector('input[name="issues_faced"]').value = report.issues_faced_raw || '';
      form.querySelector('textarea[name="remarks"]').value = report.remarks_raw || '';
      return modal;
    }

    function buildDeleteModal(report) {
      const modal = document.createElement('div');
      modal.className = 'modal fade';
      modal.id = 'deleteDR' + report.id;
      modal.setAttribute('tabindex', '-1');
      modal.setAttribute('role', 'dialog');
      modal.setAttribute('aria-hidden', 'true');
      modal.innerHTML = '\
      <div class="modal-dialog" role="document">\
        <div class="modal-content">\
          <form method="post" class="dr-form" data-action="delete">\
            <input type="hidden" name="csrf" value="">\
            <input type="hidden" name="action" value="delete">\
            <input type="hidden" name="id" value="">\
            <div class="modal-header"><h5 class="modal-title">Delete daily report</h5><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button></div>\
            <div class="modal-body">Delete report <strong class="dr-delete-summary"></strong>? This cannot be undone.</div>\
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button><button class="btn btn-danger" type="submit">Delete</button></div>\
          </form>\
        </div>\
      </div>';
      const form = modal.querySelector('form');
      form.querySelector('input[name="csrf"]').value = csrfToken;
      form.querySelector('input[name="id"]').value = report.id;
      const summary = modal.querySelector('.dr-delete-summary');
      summary.textContent = (report.staff_label || '-') + ' (' + (report.report_date || '-') + ')';
      return modal;
    }

    function replaceModal(id, modalEl) {
      const existing = document.getElementById(id);
      if (existing && existing.parentNode) {
        existing.parentNode.removeChild(existing);
      }
      if (modalEl) {
        modalHost.appendChild(modalEl);
        modalEl.querySelectorAll('form.dr-form').forEach(attachForm);
      }
    }

    function removeModal(id) {
      const existing = document.getElementById(id);
      if (existing && existing.parentNode) {
        existing.parentNode.removeChild(existing);
      }
    }

    function createOrUpdateReport(report, isNew = false) {
      // If we are in Calendar view (staff), we should reload the page to update the calendar
      // because re-rendering the whole calendar from a single event is complex.
      if (!isSuperadmin) {
        window.location.reload();
        return;
      }

      if (!report || !report.id) {
        return;
      }
      const selector = dataSelector(report.id);
      let container = document.querySelector(selector);

      if (!container) {
        // Create new col container
        container = document.createElement('div');
        container.className = 'col-md-4 col-lg-3 mb-4 report-card-container';
        container.dataset.reportId = report.id;
        container.innerHTML = renderCardHtml(report);
        if (gridContainer) {
          gridContainer.prepend(container);
        }
      } else {
        // Update existing container content
        container.innerHTML = renderCardHtml(report);
      }

      replaceModal('editDR' + report.id, buildEditModal(report));
      replaceModal('deleteDR' + report.id, buildDeleteModal(report));
    }

    function removeReport(id) {
      if (!isSuperadmin) {
        window.location.reload();
        return;
      }
      if (!id) return;
      const selector = dataSelector(id);
      const container = document.querySelector(selector);
      if (container && container.parentNode) {
        container.parentNode.removeChild(container);
      }
      removeModal('editDR' + id);
      removeModal('deleteDR' + id);
    }

    function attachForm(form) {
      if (!form || form.dataset.ajaxBound === '1') {
        return;
      }
      form.dataset.ajaxBound = '1';
      form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        const formData = new FormData(form);
        fetch(window.location.href, {
          method: 'POST',
          headers: {
            'X-Requested-With': 'fetch'
          },
          body: formData
        })
          .then(function (res) {
            if (!res.ok) {
              throw new Error('HTTP ' + res.status);
            }
            return res.json();
          })
          .then(function (payload) {
            if (!payload || payload.ok === false) {
              showFlash(payload && payload.message ? payload.message : 'Something went wrong', false);
              return;
            }

            const modal = form.closest('.modal');
            hideModal(modal);

            if (form.dataset.action === 'create' && payload.report) {
              createOrUpdateReport(payload.report, true);
              form.reset();
              const dateInput = form.querySelector('input[name="report_date"]');
              if (dateInput && payload.report.report_date_edit) {
                dateInput.value = payload.report.report_date_edit;
              }
              const staffSelect = form.querySelector('select[name="staff_id"]');
              if (staffSelect) {
                populateStaffSelect(staffSelect, payload.report.staff_id || '');
              }
            } else if (form.dataset.action === 'update' && payload.report) {
              createOrUpdateReport(payload.report, false);
            } else if (form.dataset.action === 'delete' && payload.id) {
              removeReport(payload.id);
            }

            showFlash(payload.message || 'Done');
          })
          .catch(function (err) {
            console.error(err);
            showFlash('Request failed. Please try again.', false);
          });
      });
    }

    document.querySelectorAll('form.dr-form').forEach(attachForm);
  });
</script>

<?php render_footer();
