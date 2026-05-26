<?php
declare(strict_types=1);

// Suppress all error output — any text before JSON breaks DataTables
ini_set('display_errors', '0');
error_reporting(0);
ob_start();

// Always return HTTP 200 so DataTables gets JSON, never a browser error page
http_response_code(200);
header('Content-Type: application/json');

// Last-resort shutdown handler: if PHP dies (fatal/OOM) flush clean JSON error
register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        ob_end_clean();
        echo json_encode([
            'draw' => (int) ($_GET['draw'] ?? 0),
            'recordsTotal' => 0,
            'recordsFiltered' => 0,
            'data' => [],
            'error' => $err['message'] . ' in ' . $err['file'] . ':' . $err['line'],
        ]);
    }
});

if (!function_exists('lead_normalize_str')) {
  function lead_normalize_str($value): string
  {
    $s = strtolower(trim((string) $value));
    if ($s === '' || in_array($s, ['nil', 'nill', 'null', 'na', 'n/a', '-'], true)) {
      return '';
    }
    return trim((string) $value);
  }
}

if (!function_exists('lead_display_name')) {
  function lead_display_name(array $row): string
  {
    $first = lead_normalize_str($row['first_name'] ?? '');
    $last = lead_normalize_str($row['last_name'] ?? '');
    $email = lead_normalize_str($row['email'] ?? '');
    $phone = lead_normalize_str($row['phone'] ?? '');
    $full = trim($first . ' ' . $last);
    if ($full !== '') {
      return $full;
    }
    if ($email !== '') {
      return $email;
    }
    if ($phone !== '') {
      return $phone;
    }
    return 'N/A';
  }
}

try {
  $draw = (int) ($_GET['draw'] ?? $_POST['draw'] ?? 0);
  $user = current_user();
  if (!$user) {
    throw new RuntimeException('Unauthenticated');
  }

  $pdo = $GLOBALS['pdo'] ?? null;
  if (!($pdo instanceof PDO)) {
    throw new RuntimeException('Database connection unavailable');
  }

  $staff = $pdo->query('SELECT id, full_name, email, role FROM profiles ORDER BY full_name')->fetchAll();

  $userRole = strtolower(trim((string) ($user['role'] ?? 'staff')));
  $isSuperadmin = in_array($userRole, ['superadmin', 'hr', 'it specialist']);
  $start = max(0, (int) ($_GET['start'] ?? $_POST['start'] ?? 0));
  $lengthRaw = (int) ($_GET['length'] ?? $_POST['length'] ?? 10);

  $searchValue = trim((string) ($_GET['search']['value'] ?? $_POST['search']['value'] ?? ''));
  $statusFilter = trim((string) ($_GET['status'] ?? $_POST['status'] ?? ''));
  $dateFrom = trim((string) ($_GET['date_from'] ?? $_POST['date_from'] ?? ''));
  $dateTo = trim((string) ($_GET['date_to'] ?? $_POST['date_to'] ?? ''));
  $assignedToFilter = trim((string) ($_GET['assigned_to'] ?? $_POST['assigned_to'] ?? ''));

  // Build WHERE with positional placeholders so we can reuse
  // the same search value across multiple LIKE conditions.
  // Handle archiving filter
  $showArchived = isset($_GET['show_archived']) && $_GET['show_archived'] === '1';
  $where = $showArchived ? ["l.status = 'archived'"] : ["l.status != 'deleted' AND l.status != 'archived'"];
  $params = [];
  if (!$isSuperadmin) {
    $where[] = 'l.assigned_to = ?';
    $params[] = $user['profile_id'] ?? '';
  } else {
    // For superadmin, apply assigned_to filter if specified
    if ($assignedToFilter !== '') {
      $where[] = 'l.assigned_to = ?';
      $params[] = $assignedToFilter;
    }
  }
  if ($searchValue !== '') {
    $where[] = '(
            LOWER(l.first_name) LIKE ? OR
            LOWER(l.last_name) LIKE ? OR
            LOWER(l.email) LIKE ? OR
            LOWER(l.phone) LIKE ?
        )';
    $searchParam = '%' . strtolower($searchValue) . '%';
    // Same value used for each LIKE
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
  }
  if ($statusFilter !== '') {
    $where[] = 'l.status = ?';
    $params[] = $statusFilter;
  }
  // Date range filters
  if ($dateFrom !== '') {
    $where[] = 'DATE(l.created_at) >= ?';
    $params[] = $dateFrom;
  }
  if ($dateTo !== '') {
    $where[] = 'DATE(l.created_at) <= ?';
    $params[] = $dateTo;
  }
  $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

  // Total records without search filter (but honoring visibility)
  if ($isSuperadmin) {
    $stmtTotal = $pdo->prepare("SELECT COUNT(1) FROM leads l WHERE l.status != 'deleted'");
    $totalParams = [];
  } else {
    $stmtTotal = $pdo->prepare("SELECT COUNT(1) FROM leads l WHERE l.assigned_to = :assigned_to AND l.status != 'deleted'");
    $totalParams = [':assigned_to' => $user['profile_id'] ?? ''];
  }
  foreach ($totalParams as $k => $v) {
    $stmtTotal->bindValue($k, $v, PDO::PARAM_STR);
  }
  $stmtTotal->execute();
  $recordsTotal = (int) $stmtTotal->fetchColumn();

  // Records after filtering (search + visibility)
  $stmtFiltered = $pdo->prepare('SELECT COUNT(1) FROM leads l' . $whereSql);
  foreach ($params as $idx => $v) {
    $stmtFiltered->bindValue($idx + 1, $v, PDO::PARAM_STR);
  }
  $stmtFiltered->execute();
  $recordsFiltered = (int) $stmtFiltered->fetchColumn();
  if ($lengthRaw === -1) {
    $length = $recordsFiltered;
  } elseif ($lengthRaw <= 0) {
    $length = 10;
  } else {
    $length = min($lengthRaw, 100);
  }

  $orderColumnIndex = (int) ($_GET['order'][0]['column'] ?? $_POST['order'][0]['column'] ?? 2);
  $orderDir = strtolower((string) ($_GET['order'][0]['dir'] ?? $_POST['order'][0]['dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
  // DataTables column index → SQL sort expression
  // 0 = checkbox (not sortable)
  // 1 = lead name, 2 = created_at, 3 = campaign, 4 = created_by, 5 = assigned, 6 = assigned_at, 7 = status
  $columnMap = [
    1 => 'l.first_name',
    2 => 'l.created_at',
    3 => 'creator.full_name',
    4 => 'l.assigned_to IS NOT NULL',
    5 => 'l.assigned_at',
    6 => 'l.status',
  ];
  $orderBy = $columnMap[$orderColumnIndex] ?? 'l.created_at';

  $sql = 'SELECT l.*, p.full_name AS assignee, creator.full_name AS creator_name
            FROM leads l
            LEFT JOIN profiles p ON p.id = l.assigned_to
            LEFT JOIN profiles creator ON creator.id = l.created_by'
    . $whereSql .
    ' ORDER BY ' . $orderBy . ' ' . $orderDir .
    ' LIMIT ? OFFSET ?';

  // Data query uses the same WHERE params plus limit/offset at the end
  $dataParams = $params;
  $dataParams[] = (int) $length;
  $dataParams[] = (int) $start;

  $stmtData = $pdo->prepare($sql);
  $whereCount = count($params);
  foreach ($dataParams as $idx => $v) {
    $type = ($idx < $whereCount) ? PDO::PARAM_STR : PDO::PARAM_INT;
    $stmtData->bindValue($idx + 1, $v, $type);
  }
  $stmtData->execute();
  $rows = $stmtData->fetchAll();

  $data = [];
  $modalsHtml = '';
  foreach ($rows as $row) {
    // Normalize placeholders for consistency with leads view
    foreach (['first_name', 'last_name', 'email', 'phone', 'company', 'position', 'notes'] as $field) {
      if (array_key_exists($field, $row)) {
        $row[$field] = lead_normalize_str($row[$field]);
      }
    }

    $checkbox = ($isSuperadmin || ($user['role'] ?? '') === 'staff') ? '<input type="checkbox" class="sel" name="ids[]" value="' . e($row['id']) . '">' : '';

    // Status cell (form with select)
    ob_start();
    ?>
    <form method="post" style="display:inline;" class="status-form">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="status">
      <input type="hidden" name="lead_id" value="<?= e($row['id']) ?>">
      <select name="new_status">
        <?php foreach (["new", "contacted", "callback", "interested", "potential", "not_attended", "not_interested", "pay_later", "qualified", "proposal", "negotiation", "closed_won", "closed_lost"] as $st): ?>
          <option value="<?= e($st) ?>" <?= $st === ($row['status'] ?? '') ? 'selected' : '' ?>>
            <?= e(ucwords(str_replace('_', ' ', $st))) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </form>
    <?php
    $statusCell = trim(ob_get_clean());

    // Actions cell (convert + modal triggers)
    ob_start();
    ?>
    <?php if (($row['status'] ?? '') !== 'closed_won'): ?>
      <form method="post" style="display:inline;" class="convert-form">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="convert">
        <input type="hidden" name="lead_id" value="<?= e($row['id']) ?>">
        <button class="btn btn-success btn-sm" type="submit">Convert</button>
      </form>
    <?php else: ?>
      <span class="muted">Converted</span>
    <?php endif; ?>
    <?php
      $waPhone = preg_replace('/[^0-9]/', '', $row['phone'] ?? '');
      if ($waPhone):
    ?>
      <a href="https://wa.me/<?= e($waPhone) ?>" target="_blank" class="btn btn-sm btn-outline-success" title="Chat on WhatsApp">
        <i class="fab fa-whatsapp"></i>
      </a>
    <?php endif; ?>
    <button class="btn btn-sm btn-outline-secondary" data-toggle="modal" data-target="#notesLead<?= e($row['id']) ?>"><i
        class="fas fa-sticky-note"></i> Add Notes</button>
    <button class="btn btn-sm btn-outline-warning" data-toggle="modal" data-target="#reminderLead<?= e($row['id']) ?>"
      title="Set Reminder"><i class="fas fa-bell"></i></button>
    <button class="btn btn-sm btn-outline-primary" data-toggle="modal" data-target="#editLead<?= e($row['id']) ?>"><i
        class="fas fa-edit"></i></button>
    <button class="btn btn-sm btn-outline-danger" data-toggle="modal" data-target="#deleteLead<?= e($row['id']) ?>"><i
        class="fas fa-trash"></i></button>
    <?php
    $actionsCell = trim(ob_get_clean());

    // Per-lead modals rendered outside the table; appended into modals_html
    ob_start();
    ?>
    <!-- Edit lead modal (AJAX-loaded) -->
    <div class="modal fade" id="editLead<?= e($row['id']) ?>" tabindex="-1" role="dialog" aria-hidden="true">
      <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
          <form method="post" class="lead-edit-form">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" value="<?= e($row['id']) ?>">
            <div class="modal-header">
              <h5 class="modal-title">Edit lead</h5><button type="button" class="close"
                data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
              <div class="form-row">
                <div class="form-group col-md-6"><label>First name</label><input class="form-control" name="first_name"
                    value="<?= e($row['first_name'] ?? '') ?>"></div>
                <div class="form-group col-md-6"><label>Last name</label><input class="form-control" name="last_name"
                    value="<?= e($row['last_name'] ?? '') ?>"></div>
                <div class="form-group col-md-6"><label>Email</label><input class="form-control" type="email" name="email"
                    value="<?= e($row['email'] ?? '') ?>"></div>
                <div class="form-group col-md-6"><label>Phone</label><input class="form-control" name="phone"
                    value="<?= e($row['phone'] ?? '') ?>"></div>
                <div class="form-group col-md-6"><label>Company</label><input class="form-control" name="company"
                    value="<?= e($row['company'] ?? '') ?>"></div>
                <div class="form-group col-md-6"><label>Position</label><input class="form-control" name="position"
                    value="<?= e($row['position'] ?? '') ?>"></div>
                <div class="form-group col-md-6"><label>Assign to</label>
                  <?php if (in_array(($user['role'] ?? 'staff'), ['superadmin', 'hr', 'it specialist'])): ?>
                    <select class="form-control" name="assigned_to">
                      <option value="">—</option>
                      <?php foreach ($staff as $s): ?>
                        <option value="<?= e($s['id']) ?>" <?= ($row['assigned_to'] ?? '') === $s['id'] ? 'selected' : '' ?>>
                          <?= e($s['full_name'] ?: $s['email']) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  <?php else: ?>
                    <input class="form-control" value="<?= e($row['assignee'] ?? '') ?>" readonly>
                    <input type="hidden" name="assigned_to" value="<?= e($row['assigned_to'] ?? '') ?>">
                  <?php endif; ?>
                </div>
                <div class="form-group col-md-6"><label>Status</label>
                  <select class="form-control" name="status">
                    <?php foreach (["new", "contacted", "callback", "interested", "potential", "not_attended", "not_interested", "pay_later", "qualified", "proposal", "negotiation", "closed_won", "closed_lost"] as $st): ?>
                      <option value="<?= e($st) ?>" <?= ($row['status'] ?? '') === $st ? 'selected' : '' ?>>
                        <?= e(ucwords(str_replace('_', ' ', $st))) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="form-group col-12"><label>Notes</label><textarea class="form-control"
                    name="notes"><?= e($row['notes'] ?? '') ?></textarea></div>
              </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary"
                data-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save</button></div>
          </form>
        </div>
      </div>
    </div>
    <?php
    // Notes modal
    $notesStmt = $pdo->prepare('SELECT ln.*, pr.full_name, pr.email FROM lead_notes ln LEFT JOIN profiles pr ON pr.id = ln.created_by WHERE ln.lead_id = :lid ORDER BY ln.created_at DESC');
    $notesStmt->execute([':lid' => $row['id']]);
    $leadNotes = $notesStmt->fetchAll();
    ?>
    <div class="modal fade" id="notesLead<?= e($row['id']) ?>" tabindex="-1" role="dialog" aria-hidden="true">
      <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
          <form method="post" class="lead-notes-form">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="add_note">
            <input type="hidden" name="lead_id" value="<?= e($row['id']) ?>">
            <div class="modal-header">
              <h5 class="modal-title">Notes — <?= e(trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''))) ?>
              </h5><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
              <div class="form-group">
                <label>Add note</label>
                <textarea class="form-control" name="note" required rows="3" maxlength="1000"
                  placeholder="Write a follow-up or reminder..."></textarea>
              </div>
              <hr>
              <div class="lead-notes-followups" data-lead-id="<?= e($row['id']) ?>">
                <?php if (!$leadNotes): ?>
                  <div class="text-muted small">No notes yet.</div>
                <?php else: ?>
                  <div class="text-muted mb-2">Follow-ups</div>
                  <ul class="list-group">
                    <?php foreach ($leadNotes as $n): ?>
                      <li class="list-group-item d-flex justify-content-between align-items-start">
                        <div>
                          <div class="small text-muted"><?= e($n['created_at']) ?> ·
                            <?= e($n['full_name'] ?: ($n['email'] ?? '')) ?>
                          </div>
                          <div><?= nl2br(e($n['note'])) ?></div>
                        </div>
                        <?php if (in_array(($user['role'] ?? 'staff'), ['superadmin', 'hr', 'it specialist'])): ?>
                          <form method="post" class="m-0">
                            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="delete_note">
                            <input type="hidden" name="note_id" value="<?= e($n['id']) ?>">
                            <button class="btn btn-sm btn-outline-danger" title="Delete"
                              onclick="return confirm('Delete this note?')"><i class="fas fa-trash"></i></button>
                          </form>
                        <?php endif; ?>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                <?php endif; ?>
              </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary"
                data-dismiss="modal">Close</button><button class="btn btn-primary" type="submit">Add Note</button></div>
          </form>
        </div>
      </div>
    </div>
    <!-- Delete lead modal -->
    <div class="modal fade" id="deleteLead<?= e($row['id']) ?>" tabindex="-1" role="dialog" aria-hidden="true">
      <div class="modal-dialog" role="document">
        <div class="modal-content">
          <form method="post" class="delete-lead-form">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= e($row['id']) ?>">
            <div class="modal-header">
              <h5 class="modal-title">Delete lead</h5><button type="button" class="close"
                data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">Delete lead
              <strong><?= e(trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''))) ?></strong>?
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary"
                data-dismiss="modal">Cancel</button><button class="btn btn-danger" type="submit">Delete</button></div>
          </form>
        </div>
      </div>
    </div>
    <!-- Set Reminder modal -->
    <div class="modal fade" id="reminderLead<?= e($row['id']) ?>" tabindex="-1" role="dialog" aria-hidden="true">
      <div class="modal-dialog" role="document">
        <div class="modal-content">
          <form method="post" class="lead-reminder-form">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="set_reminder">
            <input type="hidden" name="lead_id" value="<?= e($row['id']) ?>">
            <div class="modal-header bg-warning">
              <h5 class="modal-title"><i class="fas fa-bell"></i> Set Reminder —
                <?= e(trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''))) ?>
              </h5><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
              <div class="form-group">
                <label><i class="fas fa-calendar"></i> Reminder Date</label>
                <input class="form-control" type="date" name="reminder_date" required min="<?= date('Y-m-d') ?>">
              </div>
              <div class="form-group">
                <label><i class="fas fa-sticky-note"></i> Note / Event</label>
                <input class="form-control" type="text" name="reminder_note" placeholder="e.g. Follow-up call, Meeting, Send proposal..." maxlength="255">
              </div>
              <div class="alert alert-info small mb-0">
                <i class="fas fa-info-circle"></i> You will be notified <strong>2 days before</strong>, <strong>1 day before</strong>, and on the <strong>reminder date</strong>.
              </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary"
                data-dismiss="modal">Cancel</button><button class="btn btn-warning" type="submit"><i class="fas fa-bell"></i> Set Reminder</button></div>
          </form>
        </div>
      </div>
    </div>
    <?php
    $modalsHtml .= ob_get_clean();

    $data[] = [
      $checkbox,
      e(lead_display_name($row)),
      $row['created_at'] ? e(date('d/m/Y', strtotime((string) $row['created_at']))) : '-',


      e($row['assignee'] ?? ''),
      $statusCell,
      $actionsCell,
    ];
  }

  ob_end_clean(); // discard any accidental output before JSON
  echo json_encode([
    'draw' => $draw,
    'recordsTotal' => $recordsTotal,
    'recordsFiltered' => $recordsFiltered,
    'data' => $data,
    'modals_html' => $modalsHtml,
  ]);
} catch (Throwable $e) {
  ob_end_clean();
  error_log('leads_data error: ' . $e->getMessage());
  echo json_encode([
    'draw' => (int) ($_GET['draw'] ?? $_POST['draw'] ?? 0),
    'recordsTotal' => 0,
    'recordsFiltered' => 0,
    'data' => [],
    'error' => $e->getMessage(),
  ]);
}
