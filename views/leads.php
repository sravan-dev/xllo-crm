<?php
declare(strict_types=1);
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../src/activity_logger.php';

$u = current_user();
$uRole = strtolower(trim((string) ($u['role'] ?? 'staff')));
$u['role'] = $uRole; // Normalize globally for this script

// Export CSV
if (($_GET['action'] ?? '') === 'export_xls') {
  $isSuperadmin = in_array(($u['role'] ?? 'staff'), ['superadmin', 'hr', 'it specialist']);
  $statusFilter = trim($_GET['status'] ?? '');
  $dateFrom = trim($_GET['date_from'] ?? '');
  $dateTo = trim($_GET['date_to'] ?? '');
  $assignedToFilter = trim($_GET['assigned_to'] ?? '');

  $where = [];
  $params = [];
  if (!$isSuperadmin) {
    $where[] = 'l.assigned_to = ?';
    $params[] = $u['profile_id'] ?? '';
  } else {
    if ($assignedToFilter !== '') {
      $where[] = 'l.assigned_to = ?';
      $params[] = $assignedToFilter;
    }
  }
  if ($statusFilter !== '') {
    $where[] = 'l.status = ?';
    $params[] = $statusFilter;
  }
  if ($dateFrom !== '') {
    $where[] = 'DATE(l.created_at) >= ?';
    $params[] = $dateFrom;
  }
  if ($dateTo !== '') {
    $where[] = 'DATE(l.created_at) <= ?';
    $params[] = $dateTo;
  }
  $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

  $sql = 'SELECT l.*, p.full_name AS assignee, creator.full_name AS creator_name
            FROM leads l
            LEFT JOIN profiles p ON p.id = l.assigned_to
            LEFT JOIN profiles creator ON creator.id = l.created_by'
    . $whereSql .
    ' ORDER BY l.created_at DESC';

  $stmt = $pdo->prepare($sql);
  $stmt->execute($params);
  $rows = $stmt->fetchAll();

  $filename = 'leads_export_' . date('Y-m-d_His') . '.csv';
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="' . $filename . '"');
  
  // Output CSV header
  $output = fopen('php://output', 'w');
  fputcsv($output, ['Name', 'Email', 'Phone', 'Company', 'Position', 'Status', 'Assigned To', 'Created Date', 'Notes']);
  
  // Output CSV rows
  foreach ($rows as $row) {
    fputcsv($output, [
      lead_display_name($row),
      $row['email'] ?? '',
      $row['phone'] ?? '',
      $row['company'] ?? '',
      $row['position'] ?? '',
      ucwords(str_replace('_', ' ', $row['status'] ?? '')),
      $row['assignee'] ?? '',
      $row['created_at'] ?? '',
      $row['notes'] ?? ''
    ]);
  }
  
  fclose($output);
  exit;
}
$message = '';
$import_result = '';
$undoLink = '';

// Treat common placeholder strings as empty
function lead_normalize_str($value): string
{
  $s = strtolower(trim((string) $value));
  if ($s === '' || in_array($s, ['nil', 'nill', 'null', 'na', 'n/a', '-'], true)) {
    return '';
  }
  return trim((string) $value);
}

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

// Fetch options
$staff = $pdo->query('SELECT id, full_name, email, role FROM profiles ORDER BY full_name')->fetchAll();

// Create lead
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
  csrf_check();
  $data = [
    ':id' => uuid(),
    ':first_name' => trim($_POST['first_name'] ?? ''),
    ':last_name' => trim($_POST['last_name'] ?? ''),
    ':email' => trim($_POST['email'] ?? ''),
    ':phone' => trim($_POST['phone'] ?? ''),
    ':company' => trim($_POST['company'] ?? ''),
    ':position' => trim($_POST['position'] ?? ''),
    ':status' => $_POST['status'] ?? 'new',
    ':notes' => trim($_POST['notes'] ?? ''),
    ':assigned_to' => $_POST['assigned_to'] ?: null,
    ':created_by' => $u['profile_id'] ?? null,
  ];
  $leadId = $data[':id'];
  $pdo->prepare('INSERT INTO leads (id, first_name, last_name, email, phone, company, position, status, notes, assigned_to, created_by) VALUES (:id,:first_name,:last_name,:email,:phone,:company,:position,:status,:notes,:assigned_to,:created_by)')->execute($data);
  $leadName = trim(($data[':first_name'] . ' ' . $data[':last_name']));
  log_activity($pdo, 'lead_create', "Created lead: $leadName", 'lead', $leadId, $u);
  $message = 'Lead created';
}

// Block CSV import for staff
if (
  $_SERVER['REQUEST_METHOD'] === 'POST'
  && (($_POST['action'] ?? '') === 'import')
  && !in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist'])
) {
  csrf_check();
  $message = 'Forbidden';
}

// Import leads from CSV/XLSX (superadmin only)
elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'import') {
  csrf_check();
  $defaultStatus = $_POST['status'] ?? 'new';
  $assignedTo = $_POST['assigned_to'] ?: null;
  $ok = 0;
  $skipped = 0;
  $errors = 0;
  $allowDuplicates = isset($_POST['allow_duplicates']) && $_POST['allow_duplicates'] === '1';

  // Prepare existing keys for duplicate detection: normalized full name + digits-only phone
  $existingKeys = [];
  if (!$allowDuplicates) {
    try {
      $all = $pdo->query('SELECT first_name, last_name, phone FROM leads')->fetchAll();
      foreach ($all as $L) {
        $fn = strtolower(trim((string) ($L['first_name'] ?? '')));
        $ln = strtolower(trim((string) ($L['last_name'] ?? '')));
        $full = trim($fn . ' ' . $ln);
        $digits = preg_replace('/[^0-9]/', '', (string) ($L['phone'] ?? ''));
        if ($full !== '' && $digits !== '') {
          $existingKeys[$full . '|' . $digits] = true;
        }
      }
    } catch (Throwable $e) { /* ignore */
    }
  }
  $seenKeys = [];
  $farr = $_FILES['leads_file'] ?? $_FILES['csv_file'] ?? null;
  if (!$farr || ($farr['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    $message = 'Please select a CSV or XLSX file to upload.';
  } else {
    $tmp = $farr['tmp_name'];
    $name = (string) ($farr['name'] ?? 'upload');
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $rows = [];
    if ($ext === 'csv') {
      if (($fh = fopen($tmp, 'r')) !== false) {
        $header = null;
        $rowNum = 0;
        $csvRows = [];
        while (($row = fgetcsv($fh)) !== false) {
          if (++$rowNum === 1) {
            $header = $row;
          } else {
            $csvRows[] = $row;
          }
        }
        fclose($fh);
        if ($header) {
          $rows[] = $header;
          foreach ($csvRows as $r) {
            $rows[] = $r;
          }
        }
      }
    } elseif ($ext === 'xlsx') {
      if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($tmp) === true) {
          $shared = [];
          if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $sx = @simplexml_load_string($xml);
            if ($sx && isset($sx->si)) {
              foreach ($sx->si as $si) {
                $shared[] = (string) ($si->t ?? '');
              }
            }
          }
          $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
          if ($sheetXml !== false) {
            $sx = @simplexml_load_string($sheetXml);
            if ($sx && isset($sx->sheetData->row)) {
              foreach ($sx->sheetData->row as $r) {
                $rowData = [];
                $maxCol = 0;

                // First pass: collect all cell values with their column indices
                foreach ($r->c as $c) {
                  $cellRef = (string) $c['r']; // e.g., "A1", "B1", "C1"
                  $colLetter = preg_replace('/[0-9]+/', '', $cellRef); // Extract column letter

                  // Convert column letter to index (A=0, B=1, C=2, etc.)
                  $colIndex = 0;
                  for ($i = 0; $i < strlen($colLetter); $i++) {
                    $colIndex = $colIndex * 26 + (ord($colLetter[$i]) - ord('A'));
                  }

                  $t = (string) $c['t'];
                  $v = (string) $c->v;

                  if ($t === 's') {
                    // Shared string reference
                    $v = $shared[(int) $v] ?? '';
                  } elseif ($t === 'inlineStr') {
                    // Inline string
                    $v = (string) $c->is->t;
                  } elseif ($t === 'str') {
                    // Formula string result
                    $v = (string) $c->v;
                  }
                  // For numeric cells, $v already contains the value

                  $rowData[$colIndex] = $v;
                  $maxCol = max($maxCol, $colIndex);
                }

                // Second pass: build array with empty cells filled in
                $row = [];
                for ($i = 0; $i <= $maxCol; $i++) {
                  $row[] = $rowData[$i] ?? '';
                }

                $rows[] = $row;
              }
            }
          }
          $zip->close();
        }
      } else {
        $message = 'XLSX support requires ZipArchive extension.';
      }
    } else {
      $message = 'Unsupported file type. Upload .csv or .xlsx';
    }

    if (empty($message) && count($rows) > 0) {
      $importId = uuid();
      $header = array_map(function ($h) {
        return strtolower(trim((string) $h));
      }, $rows[0]);
      // Cache staff name → profile id for "assigned to" column lookup
      $staffNameCache = [];
      foreach ($pdo->query("SELECT id, full_name FROM profiles")->fetchAll() as $p) {
        $staffNameCache[strtolower(trim($p['full_name']))] = $p['id'];
      }
      for ($i = 1; $i < count($rows); $i++) {
        $row = $rows[$i];
        if (!is_array($row))
          continue;
        $map = [];
        foreach ($row as $idx => $val) {
          $map[$header[$idx] ?? ('c' . $idx)] = trim((string) $val);
        }
        // Handle single "name" column — split on first space
        $rawName = $map['name'] ?? '';
        if ($rawName !== '') {
          $parts = explode(' ', $rawName, 2);
          $first = $parts[0];
          $last  = $parts[1] ?? '';
        } else {
          $first = $map['first name'] ?? $map['first'] ?? $map['firstname'] ?? '';
          $last  = $map['last name']  ?? $map['last']  ?? $map['lastname']  ?? '';
        }
        $email    = $map['email'] ?? $map['e-mail'] ?? $map['email id'] ?? '';
        $phone    = $map['phone'] ?? $map['phone 1 - value'] ?? $map['mobile'] ?? '';
        $company  = $map['company'] ?? $map['organization'] ?? '';
        $position = $map['position'] ?? $map['job title'] ?? '';
        $status   = $map['status'] ?? $defaultStatus;
        $notes    = $map['notes'] ?? $map['remark'] ?? $map['remarks'] ?? '';
        // Resolve "assigned to" from CSV column, fall back to form selection
        $csvAssignedName = strtolower(trim($map['assigned to'] ?? $map['assigned_to'] ?? ''));
        $rowAssignedTo = $assignedTo;
        if ($csvAssignedName !== '' && isset($staffNameCache[$csvAssignedName])) {
          $rowAssignedTo = $staffNameCache[$csvAssignedName];
        }
        if ($first === '' && $phone === '' && $email === '') {
          $skipped++;
          continue;
        }
        // Normalize for duplication check: full name + digits-only phone
        $fullNorm = trim(strtolower(trim($first) . ' ' . trim($last)));
        $digitsOnly = preg_replace('/[^0-9]/', '', $phone);
        // Skip duplicates where both name and number match existing or seen in this upload
        if ($fullNorm !== '' && $digitsOnly !== '') {
          $k = $fullNorm . '|' . $digitsOnly;
          if (isset($existingKeys[$k]) || isset($seenKeys[$k])) {
            $skipped++;
            continue;
          }
          $seenKeys[$k] = true;
        }
        // Store with a light phone normalization for display/storage
        $phoneNorm = preg_replace('/\s+/', ' ', $phone);
        try {
          $pdo->prepare('INSERT INTO leads (id, first_name, last_name, email, phone, company, position, status, notes, assigned_to, import_id, created_by) VALUES (:id,:first_name,:last_name,:email,:phone,:company,:position,:status,:notes,:assigned_to,:import_id,:created_by)')->execute([
            ':id' => uuid(),
            ':first_name' => $first,
            ':last_name' => $last,
            ':email' => $email ?: null,
            ':phone' => $phoneNorm,
            ':company' => $company ?: null,
            ':position' => $position ?: null,
            ':status' => $status ?: $defaultStatus,
            ':notes' => $notes,
            ':assigned_to' => $rowAssignedTo,
            ':import_id' => $importId,
            ':created_by' => $u['profile_id'] ?? null,
          ]);
          $ok++;
        } catch (Throwable $e) {
          $errors++;
        }
      }
      // Save import summary
      try {
        $pdo->prepare('INSERT INTO lead_imports (id, filename, filetype, rows_ok, rows_skipped, rows_errors, created_by) VALUES (:id,:fn,:ft,:ok,:sk,:er,:by)')->execute([
          ':id' => $importId,
          ':fn' => $name,
          ':ft' => strtoupper($ext),
          ':ok' => $ok,
          ':sk' => $skipped,
          ':er' => $errors,
          ':by' => $u['profile_id'] ?? null,
        ]);
        log_activity($pdo, 'lead_import', "Imported $ok leads from file: $name (Skipped: $skipped, Errors: $errors)", null, null, $u);
      } catch (Throwable $e) { /* ignore */
      }
      // Auto-create customers for Closed Won
      $stmt = $pdo->query('SELECT l.* FROM leads l LEFT JOIN customers c ON c.lead_id = l.id WHERE l.status = "closed_won" AND c.id IS NULL');
      $created = 0;
      foreach ($stmt->fetchAll() as $L) {
        $pdo->prepare('INSERT INTO customers (id, lead_id, first_name, last_name, email, phone, company, position, notes, converted_at, converted_by) VALUES (:id,:lid,:fn,:ln,:em,:ph,:co,:po,:no,CURRENT_TIMESTAMP,:by)')->execute([
          ':id' => uuid(),
          ':lid' => $L['id'],
          ':fn' => $L['first_name'],
          ':ln' => $L['last_name'],
          ':em' => $L['email'],
          ':ph' => $L['phone'],
          ':co' => $L['company'],
          ':po' => $L['position'],
          ':no' => $L['notes'],
          ':by' => $u['profile_id']
        ]);
        $created++;
      }
      $import_result = "Imported {$ok}, skipped {$skipped}, errors {$errors}. Created customers: {$created}.";
      $message = $message ?: 'Import processed.';
    }
  }
}

// Update status
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'status') {
  csrf_check();
  $leadId = $_POST['lead_id'] ?? '';
  $newStatus = $_POST['new_status'] ?? 'new';
  $old = $pdo->prepare('SELECT status FROM leads WHERE id = :id');
  $old->execute([':id' => $leadId]);
  $oldStatus = ($old->fetch()['status'] ?? '') ?: null;
  $pdo->beginTransaction();
  $pdo->prepare('UPDATE leads SET status = :s, updated_at = CURRENT_TIMESTAMP WHERE id = :id')
    ->execute([':s' => $newStatus, ':id' => $leadId]);
  $pdo->prepare('INSERT INTO lead_status_history (id, lead_id, old_status, new_status, changed_by) VALUES (:id,:lid,:o,:n,:by)')
    ->execute([':id' => uuid(), ':lid' => $leadId, ':o' => $oldStatus, ':n' => $newStatus, ':by' => $u['profile_id']]);
  // Auto-create customer if moved to Closed Won and not already converted
  if ($newStatus === 'closed_won') {
    $exists = $pdo->prepare('SELECT COUNT(1) AS c FROM customers WHERE lead_id = :id');
    $exists->execute([':id' => $leadId]);
    if ((int) ($exists->fetch()['c'] ?? 0) === 0) {
      $leadRow = $pdo->prepare('SELECT * FROM leads WHERE id = :id');
      $leadRow->execute([':id' => $leadId]);
      if ($L = $leadRow->fetch()) {
        $pdo->prepare('INSERT INTO customers (id, lead_id, first_name, last_name, email, phone, company, position, notes, converted_at, converted_by) VALUES (:id,:lid,:fn,:ln,:em,:ph,:co,:po,:no,CURRENT_TIMESTAMP,:by)')
          ->execute([
            ':id' => uuid(),
            ':lid' => $L['id'],
            ':fn' => $L['first_name'],
            ':ln' => $L['last_name'],
            ':em' => $L['email'],
            ':ph' => $L['phone'],
            ':co' => $L['company'],
            ':po' => $L['position'],
            ':no' => $L['notes'],
            ':by' => $u['profile_id'],
          ]);
      }
    }
  }
  $pdo->commit();
  $message = 'Status updated';

  // AJAX response
  $isAjax = (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest')
    || (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false);
  if ($isAjax) {
    header('Content-Type: application/json');
    echo json_encode([
      'success' => ($message === 'Status updated'),
      'message' => $message ?: 'Unable to update status',
    ]);
    exit;
  }
}

// Convert to customer
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'convert') {
  csrf_check();
  $leadId = $_POST['lead_id'] ?? '';
  $lead = $pdo->prepare('SELECT * FROM leads WHERE id = :id');
  $lead->execute([':id' => $leadId]);
  if ($row = $lead->fetch()) {
    $pdo->beginTransaction();
    $cid = uuid();
    $pdo->prepare('INSERT INTO customers (id, lead_id, first_name, last_name, email, phone, company, position, notes, converted_at, converted_by) VALUES (:id,:lid,:fn,:ln,:em,:ph,:co,:po,:no,CURRENT_TIMESTAMP,:by)')
      ->execute([
        ':id' => $cid,
        ':lid' => $row['id'],
        ':fn' => $row['first_name'],
        ':ln' => $row['last_name'],
        ':em' => $row['email'],
        ':ph' => $row['phone'],
        ':co' => $row['company'],
        ':po' => $row['position'],
        ':no' => $row['notes'],
        ':by' => $u['profile_id'],
      ]);
    $pdo->prepare('UPDATE leads SET status = :s WHERE id = :id')->execute([':s' => 'closed_won', ':id' => $row['id']]);
    $pdo->commit();
    $message = 'Lead converted to customer';
  }
  
  // AJAX response
  $isAjax = (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest')
    || (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false);
  if ($isAjax) {
    header('Content-Type: application/json');
    echo json_encode([
      'success' => ($message === 'Lead converted to customer'),
      'message' => $message ?: 'Unable to convert lead',
    ]);
    exit;
  }
}

// Update lead (via modal)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update') {
  csrf_check();
  $id = $_POST['id'] ?? '';
  if ($id) {
    // permission check for staff
    if (!in_array($u['role'], ['superadmin', 'it specialist'])) {
      $chk = $pdo->prepare('SELECT COUNT(1) as c FROM leads WHERE id = :id AND assigned_to = :aid');
      $chk->execute([':id' => $id, ':aid' => $u['profile_id']]);
      if ((int) ($chk->fetch()['c'] ?? 0) === 0) {
        $message = 'Forbidden';
      }
    }
    if (empty($message)) {
      // Check if assigned_to is changing
      $prevLead = $pdo->prepare('SELECT assigned_to, status, first_name, last_name, email, phone FROM leads WHERE id = :id');
      $prevLead->execute([':id' => $id]);
      $oldLead = $prevLead->fetch();
      $oldAssignedTo = $oldLead['assigned_to'] ?? null;
      $oldStatus = $oldLead['status'] ?? null;

      $newAssignedTo = $_POST['assigned_to'] ?: null;
      $assignedAtUpdate = '';

      // If assignment is changing (from null to someone, or from someone to someone else)
      if ($oldAssignedTo !== $newAssignedTo && $newAssignedTo !== null) {
        $assignedAtUpdate = ', assigned_at=CURRENT_TIMESTAMP';
      }

      $data = [
        ':id' => $id,
        ':first_name' => trim($_POST['first_name'] ?? ''),
        ':last_name' => trim($_POST['last_name'] ?? ''),
        ':email' => trim($_POST['email'] ?? ''),
        ':phone' => trim($_POST['phone'] ?? ''),
        ':company' => trim($_POST['company'] ?? ''),
        ':position' => trim($_POST['position'] ?? ''),
        ':status' => $_POST['status'] ?? 'new',
        ':notes' => trim($_POST['notes'] ?? ''),
        ':assigned_to' => $newAssignedTo,
      ];
      $pdo->beginTransaction();
      $pdo->prepare('UPDATE leads SET first_name=:first_name, last_name=:last_name, email=:email, phone=:phone, company=:company, position=:position, status=:status, notes=:notes, assigned_to=:assigned_to' . $assignedAtUpdate . ', updated_at=CURRENT_TIMESTAMP WHERE id=:id')->execute($data);
      if ($oldStatus && $oldStatus !== $data[':status']) {
        $pdo->prepare('INSERT INTO lead_status_history (id, lead_id, old_status, new_status, changed_by) VALUES (:id,:lid,:o,:n,:by)')->
          execute([':id' => uuid(), ':lid' => $id, ':o' => $oldStatus, ':n' => $data[':status'], ':by' => $u['profile_id']]);
      }
      $pdo->commit();
      log_activity($pdo, 'lead_update', "Updated lead: " . lead_display_name($oldLead), 'lead', $id, $u);
      $message = 'Lead updated';
    }
  }

  // Check if AJAX request
  $isAjax = (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest')
    || (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false);
  if ($isAjax) {
    header('Content-Type: application/json');
    echo json_encode([
      'success' => ($message === 'Lead updated'),
      'message' => $message ?: 'Unable to update lead',
    ]);
    exit;
  }
}

// Delete lead
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
  csrf_check();
  $id = $_POST['id'] ?? '';
  if ($id) {
    if (!in_array($u['role'], ['superadmin', 'it specialist'])) {
      $chk = $pdo->prepare('SELECT COUNT(1) as c FROM leads WHERE id = :id AND assigned_to = :aid');
      $chk->execute([':id' => $id, ':aid' => $u['profile_id']]);
      if ((int) ($chk->fetch()['c'] ?? 0) === 0) {
        $message = 'Forbidden';
      }
    }
    if (empty($message)) {
      $pdo->prepare('DELETE FROM leads WHERE id = :id')->execute([':id' => $id]);
      log_activity($pdo, 'lead_delete', "Deleted lead ID: $id", 'lead', $id, $u);
      $message = 'Lead deleted';
    }
  }
  
  // AJAX response
  $isAjax = (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest')
    || (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false);

  if ($isAjax) {
    header('Content-Type: application/json');
    echo json_encode([
      'success' => ($message === 'Lead deleted'),
      'message' => $message ?: 'Unable to delete lead',
    ]);
    exit;
  }
}

// Set lead reminder
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'set_reminder') {
  csrf_check();
  $leadId = $_POST['lead_id'] ?? '';
  $reminderDate = $_POST['reminder_date'] ?? '';
  $reminderNote = trim($_POST['reminder_note'] ?? '');

  if ($leadId && $reminderDate) {
    try {
      // Create lead_reminders table if not exists
      $pdo->exec("CREATE TABLE IF NOT EXISTS lead_reminders (
        id VARCHAR(64) PRIMARY KEY,
        lead_id VARCHAR(64) NOT NULL,
        reminder_date DATE NOT NULL,
        reminder_note TEXT,
        created_by VARCHAR(64),
        is_completed TINYINT(1) DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
      )");

      // Delete existing reminder for this lead (only one active reminder per lead)
      $pdo->prepare('DELETE FROM lead_reminders WHERE lead_id = :lid AND is_completed = 0')->execute([':lid' => $leadId]);

      // Insert new reminder
      $reminderId = uuid();
      $stmt = $pdo->prepare('INSERT INTO lead_reminders (id, lead_id, reminder_date, reminder_note, created_by) VALUES (:id, :lead_id, :date, :note, :by)');
      $stmt->execute([
        ':id' => $reminderId,
        ':lead_id' => $leadId,
        ':date' => $reminderDate,
        ':note' => $reminderNote ?: 'Call reminder',
        ':by' => $u['profile_id']
      ]);

      $message = 'Reminder set for ' . date('d M Y', strtotime($reminderDate));
    } catch (Throwable $e) {
      $message = 'Error setting reminder: ' . $e->getMessage();
    }
  } else {
    $message = 'Please select a date for the reminder';
  }

  // Handle AJAX response
  $isAjax = (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest')
    || (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false);

  if ($isAjax) {
    header('Content-Type: application/json');
    echo json_encode([
      'success' => (strpos($message, 'Reminder set') !== false),
      'message' => $message
    ]);
    exit;
  }
}

// Bulk assign selected to staff (superadmin and hr)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bulk_assign') {
  csrf_check();
  if (!in_array(($u['role'] ?? 'staff'), ['superadmin', 'hr', 'it specialist'])) {
    $message = 'Forbidden';
  } else {
    $ids = $_POST['ids'] ?? [];
    $assignee = trim((string) ($_POST['assigned_to'] ?? ''));
    $defaultStatus = trim((string) ($_POST['default_status'] ?? ''));
    if (!is_array($ids) || count($ids) === 0) {
      $message = 'Select at least one lead';
    } elseif ($assignee === '') {
      $message = 'Please select a staff member';
    } else {
      // Validate assignee exists in profiles
      $chk = $pdo->prepare('SELECT id FROM profiles WHERE id = :id LIMIT 1');
      $chk->execute([':id' => $assignee]);
      if (!$chk->fetch()) {
        $message = 'Invalid assignee selected';
      } else {
        $ids = array_values(array_filter(array_map(function ($v) {
          return substr((string) $v, 0, 64);
        }, $ids)));
        if (count($ids) > 0) {
          $placeholders = implode(',', array_fill(0, count($ids), '?'));
          
          // Build SQL based on whether status is being changed
          if ($defaultStatus !== '') {
            $sql = "UPDATE leads SET assigned_to = ?, status = ?, assigned_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id IN ($placeholders)";
            $params = array_merge([$assignee, $defaultStatus], $ids);
          } else {
            $sql = "UPDATE leads SET assigned_to = ?, assigned_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id IN ($placeholders)";
            $params = array_merge([$assignee], $ids);
          }
          
          $stmt = $pdo->prepare($sql);
          $stmt->execute($params);
          $count = (int) $stmt->rowCount();
          
          // Log status history if status was changed
          if ($defaultStatus !== '') {
            foreach ($ids as $leadId) {
              $old = $pdo->prepare('SELECT status FROM leads WHERE id = :id');
              $old->execute([':id' => $leadId]);
              $oldStatus = ($old->fetch()['status'] ?? '') ?: null;
              
              if ($oldStatus !== $defaultStatus) {
                $pdo->prepare('INSERT INTO lead_status_history (id, lead_id, old_status, new_status, changed_by) VALUES (:id,:lid,:o,:n,:by)')
                  ->execute([':id' => uuid(), ':lid' => $leadId, ':o' => $oldStatus, ':n' => $defaultStatus, ':by' => $u['profile_id']]);
              }
            }
          }
          
          $activityMsg = "Bulk assigned $count lead(s) to staff";
          if ($defaultStatus !== '') {
            $activityMsg .= " and changed status to $defaultStatus";
          }
          log_activity($pdo, 'lead_bulk_assign', $activityMsg, null, null, $u);
          $message = "Assigned $count lead(s)";
        }
      }
    }
  }
  
  // AJAX response
  $isAjax = (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest')
    || (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false);
  if ($isAjax) {
    header('Content-Type: application/json');
    echo json_encode([
      'success' => (strpos($message, 'Assigned') !== false),
      'message' => $message ?: 'Unable to assign leads',
    ]);
    exit;
  }
}

// Bulk change status (superadmin, hr, and it specialist)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bulk_change_status') {
  csrf_check();
  if (!in_array(($u['role'] ?? 'staff'), ['superadmin', 'hr', 'it specialist'])) {
    $message = 'Forbidden';
  } else {
    $ids = $_POST['ids'] ?? [];
    $newStatus = trim((string) ($_POST['new_status'] ?? ''));
    if (!is_array($ids) || count($ids) === 0) {
      $message = 'Select at least one lead';
    } elseif ($newStatus === '') {
      $message = 'Please select a status';
    } else {
      $ids = array_values(array_filter(array_map(function ($v) {
        return substr((string) $v, 0, 64);
      }, $ids)));
      if (count($ids) > 0) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "UPDATE leads SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id IN ($placeholders)";
        $params = array_merge([$newStatus], $ids);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $count = (int) $stmt->rowCount();
        
        // Log status history for each lead
        foreach ($ids as $leadId) {
          $old = $pdo->prepare('SELECT status FROM leads WHERE id = :id');
          $old->execute([':id' => $leadId]);
          $oldStatus = ($old->fetch()['status'] ?? '') ?: null;
          
          $pdo->prepare('INSERT INTO lead_status_history (id, lead_id, old_status, new_status, changed_by) VALUES (:id,:lid,:o,:n,:by)')
            ->execute([':id' => uuid(), ':lid' => $leadId, ':o' => $oldStatus, ':n' => $newStatus, ':by' => $u['profile_id']]);
        }
        
        log_activity($pdo, 'lead_bulk_status_change', "Bulk changed status of $count lead(s) to $newStatus", null, null, $u);
        $message = "Changed status of $count lead(s)";
      }
    }
  }
  
  // AJAX response
  $isAjax = (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest')
    || (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false);
  if ($isAjax) {
    header('Content-Type: application/json');
    echo json_encode([
      'success' => (strpos($message, 'Changed status') !== false),
      'message' => $message ?: 'Unable to change status',
    ]);
    exit;
  }
}


// Bulk archive (superadmin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bulk_archive') {
  csrf_check();
  if (!in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist', 'staff'])) {
    $message = 'Forbidden';
  } else {
    $ids = $_POST['ids'] ?? [];
    if (!is_array($ids) || count($ids) === 0) {
      $message = 'Select at least one lead';
    } else {
      $ids = array_values(array_filter(array_map(function ($v) {
        return substr((string) $v, 0, 64);
      }, $ids)));
      if (count($ids) > 0) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $extraSql = "";
        $params = $ids;
        if (!in_array(($u['role'] ?? ''), ['superadmin', 'it specialist'])) {
             $extraSql = " AND assigned_to = ?";
             $params[] = $u['profile_id'];
        }
        $stmt = $pdo->prepare("UPDATE leads SET status = 'archived' WHERE id IN ($ph) $extraSql");
        $stmt->execute($params);
        $archived = (int) $stmt->rowCount();
        log_activity($pdo, 'lead_bulk_archive', "Bulk archived $archived lead(s)", null, null, $u);
        $message = "Archived {$archived} lead(s)";

        // AJAX response
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
          header('Content-Type: application/json');
          echo json_encode(['success' => true, 'message' => $message]);
          exit;
        }
      }
    }
  }
}


// Bulk unarchive (superadmin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bulk_unarchive') {
  csrf_check();
  if (!in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist', 'staff'])) {
    $message = 'Forbidden';
  } else {
    $ids = $_POST['ids'] ?? [];
    if (!is_array($ids) || count($ids) === 0) {
      $message = 'Select at least one lead';
    } else {
      $ids = array_values(array_filter(array_map(function ($v) {
        return substr((string) $v, 0, 64);
      }, $ids)));
      if (count($ids) > 0) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        // Restore to 'new' status
        $extraSql = "";
        $params = $ids;
        if (!in_array(($u['role'] ?? ''), ['superadmin', 'it specialist'])) {
             $extraSql = " AND assigned_to = ?";
             $params[] = $u['profile_id'];
        }
        $stmt = $pdo->prepare("UPDATE leads SET status = 'new' WHERE id IN ($ph) $extraSql");
        $stmt->execute($params);
        $restored = (int) $stmt->rowCount();
        log_activity($pdo, 'lead_bulk_restore', "Bulk restored $restored lead(s)", null, null, $u);
        $message = "Restored {$restored} lead(s)";
        
        // AJAX response
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
          header('Content-Type: application/json');
          echo json_encode(['success' => true, 'message' => $message]);
          exit;
        }
      }
    }
  }
}

// Bulk delete (superadmin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bulk_delete') {
  csrf_check();
  if (!in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist'])) {
    $message = 'Forbidden';
  } else {
    $ids = $_POST['ids'] ?? [];
    if (!is_array($ids) || count($ids) === 0) {
      $message = 'Select at least one lead';
    } else {
      // sanitize ids to strings and keep reasonable limit
      $ids = array_values(array_filter(array_map(function ($v) {
        return substr((string) $v, 0, 64);
      }, $ids)));
      if (count($ids) > 0) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $sql = "DELETE FROM leads WHERE id IN ($ph)";
        $stmt = $pdo->prepare($sql);
        try {
          $stmt->execute($ids);
        } catch (PDOException $e) {
          if ((int)$e->getCode() === 1615 || str_contains($e->getMessage(), '1615')) {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($ids);
          } else { throw $e; }
        }
        $deleted = (int) $stmt->rowCount();
        log_activity($pdo, 'lead_bulk_delete', "Bulk deleted $deleted lead(s)", null, null, $u);
        $message = "Deleted {$deleted} lead(s)";
      }
    }
  }
}

// Delete all leads (superadmin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_all') {
  csrf_check();
  if (!in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist'])) {
    $message = 'Forbidden';
  } else {
    $deleted = (int) $pdo->exec('DELETE FROM leads');
    $message = "Deleted {$deleted} lead(s)";
  }
}

// Delete leads by staff (superadmin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_assigned_leads') {
  csrf_check();
  if (!in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist'])) {
    $message = 'Forbidden';
  } else {
    $staffId = $_POST['assigned_to'] ?? '';
    if (!$staffId) {
      $message = 'Staff member is required';
    } else {
      // Validate staff exists
      $chk = $pdo->prepare('SELECT full_name FROM profiles WHERE id = :id');
      $chk->execute([':id' => $staffId]);
      if ($s = $chk->fetch()) {
        // Soft delete: Update status to 'deleted' and save previous status
        $deleteDate = $_POST['delete_date'] ?? '';
        $sql = "UPDATE leads SET previous_status = status, status = 'deleted', deleted_at = NOW() WHERE assigned_to = :id AND status != 'deleted'";
        $params = [':id' => $staffId];

        if ($deleteDate) {
          $sql .= " AND DATE(created_at) = :ddate";
          $params[':ddate'] = $deleteDate;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $deleted = $stmt->rowCount();

        if ($deleted > 0) {
          log_activity($pdo, 'lead_bulk_delete_staff', "Soft deleted $deleted lead(s) assigned to " . ($s['full_name'] ?? 'Staff'), null, null, $u);
          $message = "Deleted $deleted lead(s).";

          // Generate Undo Link
          $undoLink = '<form method="post" class="d-inline ml-3">
                   <input type="hidden" name="csrf" value="' . e(csrf_token()) . '">
                   <input type="hidden" name="action" value="undo_delete_assigned_leads">
                   <input type="hidden" name="assigned_to" value="' . e($staffId) . '">
                   <button type="submit" class="btn btn-sm btn-dark"><i class="fas fa-undo"></i> Undo</button>
               </form>';
        } else {
          $message = "No leads found to delete for this staff member.";
        }
      } else {
        $message = 'Invalid staff member';
      }
    }
  }
}

// Undo delete leads by staff (superadmin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'undo_delete_assigned_leads') {
  csrf_check();
  if (!in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist'])) {
    $message = 'Forbidden';
  } else {
    $staffId = $_POST['assigned_to'] ?? '';
    if ($staffId) {
      // Validate staff
      $chk = $pdo->prepare('SELECT full_name FROM profiles WHERE id = :id');
      $chk->execute([':id' => $staffId]);
      if ($s = $chk->fetch()) {
        // Restore: Update status back to previous_status
        $stmt = $pdo->prepare("UPDATE leads SET status = previous_status, previous_status = NULL, deleted_at = NULL WHERE assigned_to = :id AND status = 'deleted'");
        $stmt->execute([':id' => $staffId]);
        $restored = $stmt->rowCount();

        if ($restored > 0) {
          log_activity($pdo, 'lead_bulk_restore_staff', "Restored $restored lead(s) assigned to " . ($s['full_name'] ?? 'Staff'), null, null, $u);
          $message = "Restored $restored lead(s).";
        } else {
          $message = "Nothing to undo.";
        }
      } else {
        $message = 'Invalid staff member';
      }
    } else {
      $message = 'Staff member is required';
    }
  }
}

// Remove duplicate leads by Name + Number (superadmin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'dedupe') {
  csrf_check();
  if (!in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist'])) {
    $message = 'Forbidden';
  } else {
    $toDelete = [];
    try {
      // Keep earliest entries, remove later duplicates
      $rows = $pdo->query('SELECT id, first_name, last_name, phone, created_at FROM leads ORDER BY created_at ASC')->fetchAll();
    } catch (Throwable $e) {
      // Fallback if created_at not available
      $rows = $pdo->query('SELECT id, first_name, last_name, phone FROM leads')->fetchAll();
    }
    $seen = [];
    foreach ($rows as $r) {
      $fn = strtolower(trim((string) ($r['first_name'] ?? '')));
      $ln = strtolower(trim((string) ($r['last_name'] ?? '')));
      $full = trim($fn . ' ' . $ln);
      $digits = preg_replace('/[^0-9]/', '', (string) ($r['phone'] ?? ''));
      if ($full === '' || $digits === '')
        continue; // Only dedupe when both present
      $k = $full . '|' . $digits;
      if (!isset($seen[$k])) {
        $seen[$k] = $r['id'];
      } else {
        $toDelete[] = (string) $r['id'];
      }
    }
    $deleted = 0;
    if ($toDelete) {
      // Delete in chunks to avoid parameter limits
      $chunk = 500;
      for ($i = 0; $i < count($toDelete); $i += $chunk) {
        $batch = array_slice($toDelete, $i, $chunk);
        $ph = implode(',', array_fill(0, count($batch), '?'));
        $stmt = $pdo->prepare("DELETE FROM leads WHERE id IN ($ph)");
        $stmt->execute($batch);
        $deleted += (int) $stmt->rowCount();
      }
    }
    $message = 'Removed ' . (int) $deleted . ' duplicate lead(s)';
  }
}

// Add a follow-up note (staff can add on their leads; admin on any)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_note') {
  csrf_check();
  $leadId = $_POST['lead_id'] ?? '';
  $content = trim($_POST['note'] ?? '');
  $notePayload = null;

  if ($leadId && $content !== '') {
    if (!in_array($u['role'], ['superadmin', 'it specialist'])) {
      $chk = $pdo->prepare('SELECT COUNT(1) as c FROM leads WHERE id = :id AND assigned_to = :aid');
      $chk->execute([':id' => $leadId, ':aid' => $u['profile_id']]);
      if ((int) ($chk->fetch()['c'] ?? 0) === 0) {
        $message = 'Forbidden';
      }
    }
    if (empty($message)) {
      $newId = uuid();
      $pdo->prepare('INSERT INTO lead_notes (id, lead_id, note, created_by) VALUES (:id,:lid,:note,:by)')
        ->execute([':id' => $newId, ':lid' => $leadId, ':note' => $content, ':by' => $u['profile_id']]);
      $message = 'Note added';
      // Load the created note for AJAX payload
      $stmt = $pdo->prepare('SELECT ln.*, pr.full_name, pr.email FROM lead_notes ln LEFT JOIN profiles pr ON pr.id = ln.created_by WHERE ln.id = :id');
      $stmt->execute([':id' => $newId]);
      if ($row = $stmt->fetch()) {
        $notePayload = [
          'id' => (string) ($row['id'] ?? ''),
          'created_at' => (string) ($row['created_at'] ?? ''),
          'author' => (string) ($row['full_name'] ?: ($row['email'] ?? '')),
          'note' => (string) ($row['note'] ?? ''),
          'can_delete' => in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist']),
        ];
      }
    }
  } else {
    $message = 'Note text is required';
  }

  $isAjax = (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest')
    || (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false);
  if ($isAjax) {
    header('Content-Type: application/json');
    echo json_encode([
      'success' => ($message === 'Note added'),
      'message' => $message ?: 'Unable to add note',
      'note' => $notePayload,
    ]);
    exit;
  }
}

// Delete a note (superadmin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_note') {
  csrf_check();
  if (in_array($u['role'], ['superadmin', 'it specialist'])) {
    $noteId = $_POST['note_id'] ?? '';
    if ($noteId) {
      $pdo->prepare('DELETE FROM lead_notes WHERE id = :id')->execute([':id' => $noteId]);
      $message = 'Note deleted';
    }
  } else {
    $message = 'Forbidden';
  }
}

// Send payment reminder email
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'send_reminder') {
  csrf_check();
  $leadId = $_POST['lead_id'] ?? '';
  $email = trim($_POST['email'] ?? '');
  $subject = trim($_POST['subject'] ?? 'Payment Reminder');
  $messageBody = trim($_POST['message'] ?? '');
  if ($leadId && $email) {
    // Access: staff can only send for their assigned leads
    if (!in_array($u['role'], ['superadmin', 'it specialist'])) {
      $chk = $pdo->prepare('SELECT COUNT(1) as c FROM leads WHERE id = :id AND assigned_to = :aid');
      $chk->execute([':id' => $leadId, ':aid' => $u['profile_id']]);
      if ((int) ($chk->fetch()['c'] ?? 0) === 0) {
        $message = 'Forbidden';
      }
    }
    if (empty($message)) {
      $lead = $pdo->prepare('SELECT first_name, last_name FROM leads WHERE id = :id');
      $lead->execute([':id' => $leadId]);
      $row = $lead->fetch();
      $name = lead_display_name($row);
      $err = null;
      if (send_smtp_mail($pdo, $email, $name, $subject, nl2br($messageBody), $err)) {
        $message = 'Payment reminder sent';
      } else {
        $message = 'Email failed: ' . e((string) $err);
      }
    }
  } else {
    $message = 'Missing email address';
  }
}

render_header('Leads');
?>
<?php if ($message): ?>
  <div class="alert alert-info my-2 d-flex align-items-center justify-content-between">
    <div><?= e($message) ?>   <?= e($import_result) ?></div>
    <?php if ($undoLink): ?>     <?= $undoLink ?>   <?php endif; ?>
  </div>
<?php endif; ?>

<?php if (in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist']) && (!isset($_GET['show_archived']) || $_GET['show_archived'] != '1')): ?>
  <div class="card card-primary mb-3">
    <div class="card-header d-flex align-items-center">
      <h3 class="card-title mb-0">Import leads (CSV/XLSX)</h3>
    </div>
    <div class="card-body">
      <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="import">
        <div class="form-row align-items-end">
          <div class="form-group col-12 col-md-4">
            <label>File</label>
            <input class="form-control" type="file" name="leads_file" accept=".csv,.xlsx" required>
          </div>
          <div class="form-group col-12 col-md-3">
            <label>Default status</label>
            <select class="form-control" name="status">
              <?php foreach (["new", "contacted", "callback", "interested", "potential", "not_attended", "not_interested", "pay_later", "qualified", "proposal", "negotiation", "closed_won", "closed_lost"] as $st): ?>
                <option value="<?= e($st) ?>"><?= e(ucwords(str_replace('_', ' ', $st))) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group col-12 col-md-2">
            <label>Assign to</label>
            <select class="form-control" name="assigned_to">
              <option value="">-</option>
              <?php foreach ($staff as $s): ?>
                <option value="<?= e($s['id']) ?>"><?= e($s['full_name'] ?: $s['email']) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="form-group">
          <div class="custom-control custom-checkbox">
            <input type="checkbox" class="custom-control-input" id="allowDuplicates" name="allow_duplicates" value="1">
            <label class="custom-control-label" for="allowDuplicates">
              Allow duplicate imports (skip duplicate detection)
            </label>
          </div>
          <small class="form-text text-muted">
            By default, leads with matching name + phone are skipped. Check this to import them anyway.
          </small>
        </div>
        <button class="btn btn-primary" type="submit"><i class="fas fa-file-upload"></i> Import</button>
      </form>
    </div>
  </div>
<?php endif; ?>


<div class="card">
  <div class="card-header">
    <!-- Row 1: Action Buttons and Title -->
    <div class="d-flex align-items-center justify-content-between mb-3">
      <div>
        <?php if (!isset($_GET['show_archived']) || $_GET['show_archived'] != '1'): ?>
        <button class="btn btn-sm btn-success mr-3" data-toggle="modal" data-target="#createLeadModal">
          <i class="fas fa-plus"></i> Create Lead
        </button>
        <?php endif; ?>
        <?php if (!isset($_GET['show_archived']) || $_GET['show_archived'] != '1'): ?>
          <?php if (in_array(($u['role'] ?? 'staff'), ['superadmin', 'hr', 'it specialist'])): ?>
            <button id="btnAssign" class="btn btn-sm btn-warning mr-3">
              <i class="fas fa-user-check"></i> Assign Selected
            </button>
            <button id="btnChangeStatus" class="btn btn-sm btn-info mr-3">
              <i class="fas fa-exchange-alt"></i> Change Status
            </button>
          <?php endif; ?>
          <?php if (in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist'])): ?>
            <button id="btnDedupe" class="btn btn-sm btn-outline-primary mr-3">
              <i class="fas fa-broom"></i> Remove Duplicates
            </button>
            <button id="btnBulkDelete" class="btn btn-sm btn-danger mr-3">
              <i class="fas fa-trash"></i> Delete Selected
            </button>
            <button id="btnDeleteAll" class="btn btn-sm btn-outline-danger">
              <i class="fas fa-trash-alt"></i> Delete All
            </button>
            <button id="btnDeleteByStaff" class="btn btn-sm btn-danger ml-3">
              <i class="fas fa-user-times"></i> Delete by Staff
            </button>
          <?php endif; ?>
        <?php endif; ?>
        <?php if (in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist', 'staff'])): ?>
          <?php if (!isset($_GET['show_archived']) || $_GET['show_archived'] != '1'): ?>
            <button id="btnBulkArchive" class="btn btn-sm btn-secondary ml-3">
              <i class="fas fa-archive"></i> Add to Archive
            </button>
          <?php else: ?>
            <button id="btnBulkUnarchive" class="btn btn-sm btn-success ml-3">
              <i class="fas fa-box-open"></i> Unarchive Selected
            </button>
          <?php endif; ?>
        <?php endif; ?>
        <button id="btnExportFollowUp" class="btn btn-sm btn-info ml-3" data-toggle="modal"
          data-target="#exportFollowUpModal" style="display:none;">
          <i class="fas fa-file-export"></i> Export Follow Up
        </button>
      </div>
      <h3 class="card-title mb-0"><?= (isset($_GET['show_archived']) && $_GET['show_archived'] == '1') ? 'Archived Leads' : '' ?></h3>
    </div>

    <!-- Row 2: Filters -->
    <div class="d-flex align-items-center">
      <div class="form-inline">
        <div class="input-group input-group-sm mr-3">
          <div class="input-group-prepend">
            <span class="input-group-text"><i class="fas fa-filter"></i> Status</span>
          </div>
          <select id="statusFilter" class="form-control form-control-sm" style="min-width: 140px;">
            <option value="">All</option>
            <?php foreach (["new", "contacted", "callback", "interested", "potential", "not_attended", "not_interested", "pay_later", "qualified", "proposal", "negotiation", "closed_won", "closed_lost"] as $st): ?>
              <option value="<?= e($st) ?>">
                <?= e(ucwords(str_replace('_', ' ', $st))) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <?php if (in_array(($u['role'] ?? 'staff'), ['superadmin', 'hr'])): ?>
          <div class="input-group input-group-sm mr-3">
            <div class="input-group-prepend">
              <span class="input-group-text"><i class="fas fa-calendar-alt"></i> From</span>
            </div>
            <input type="date" id="dateFrom" class="form-control form-control-sm" style="width: 150px;">
          </div>

          <div class="input-group input-group-sm mr-3">
            <div class="input-group-prepend">
              <span class="input-group-text"><i class="fas fa-calendar-alt"></i> To</span>
            </div>
            <input type="date" id="dateTo" class="form-control form-control-sm" style="width: 150px;">
          </div>
        <?php endif; ?>

        <?php if (in_array(($u['role'] ?? 'staff'), ['superadmin', 'hr'])): ?>
          <div class="input-group input-group-sm mr-3">
            <div class="input-group-prepend">
              <span class="input-group-text"><i class="fas fa-user"></i> Assigned</span>
            </div>
            <select id="assignedFilter" class="form-control form-control-sm" style="min-width: 160px;">
              <option value="">All</option>
              <?php foreach ($staff as $s): ?>
                <option value="<?= e($s['id']) ?>"><?= e($s['full_name'] ?: $s['email']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>

        <button id="btnExportCSV" class="btn btn-sm btn-success mr-2" title="Export filtered leads to CSV">
          <i class="fas fa-file-csv"></i> Export CSV
        </button>
        <button id="btnClearFilters" class="btn btn-sm btn-outline-secondary" title="Clear all filters">
          <i class="fas fa-times-circle"></i> Clear Filters
        </button>
      </div>
    </div>
  </div>
  <div class="card-body p-0">
    <table id="leadsTable" class="table table-striped mb-0">
      <thead>
        <tr>
          <th style="width:36px"><?php if (in_array(($u['role'] ?? 'staff'), ['superadmin', 'hr', 'staff'])): ?><input
                type="checkbox" id="selectAll"><?php endif; ?></th>
          <th>Name</th>
          <th>Date</th>

          <th>Assigned</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody></tbody>
    </table>
    <div id="lead-modals-container"></div>
  </div>
</div>

<!-- Import CSV Modal -->
<div class="modal fade" id="importCsvModal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="import">
        <div class="modal-header">
          <h5 class="modal-title">Import leads from CSV</h5><button type="button" class="close"
            data-dismiss="modal"><span>&times;</span></button>
        </div>
        <div class="modal-body">
          <div class="form-group"><label>CSV file</label><input type="file" name="csv_file" accept=".csv,text/csv"
              required class="form-control-file"></div>
          <div class="form-row">
            <div class="form-group col-md-6">
              <label>Default status</label>
              <select class="form-control" name="status" required>
                <?php foreach (["new", "contacted", "callback", "interested", "potential", "not_attended", "not_interested", "pay_later", "qualified", "proposal", "negotiation", "closed_won", "closed_lost"] as $st): ?>
                  <option value="<?= e($st) ?>"><?= e(ucwords(str_replace('_', ' ', $st))) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group col-md-6">
              <label>Assign to</label>
              <select class="form-control" name="assigned_to" required>
                <option value="">—</option>
                <?php foreach ($staff as $s): ?>
                  <option value="<?= e($s['id']) ?>"><?= e($s['full_name'] ?: $s['email']) ?></option><?php endforeach; ?>
              </select>
            </div>
          </div>
          <small class="text-muted">Expected columns: First Name, Middle Name, Phone 1 - Label, Phone 1 - Value. Header
            row is auto-detected.</small>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary"
            data-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Import</button></div>
      </form>
    </div>
  </div>
</div>

<!-- Assign Selected Modal (superadmin and hr) -->
<?php if (in_array(($u['role'] ?? 'staff'), ['superadmin', 'hr'])): ?>
  <div class="modal fade" id="assignModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
      <div class="modal-content">
        <form id="assignForm" method="post">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="bulk_assign">
          <div id="assignIds"></div>
          <div class="modal-header">
            <h5 class="modal-title">Assign selected leads</h5><button type="button" class="close"
              data-dismiss="modal"><span>&times;</span></button>
          </div>
          <div class="modal-body">
            <div class="form-group">
              <label>Assign to staff</label>
              <select class="form-control" name="assigned_to" required>
                <option value="">Select staff...</option>
                <?php foreach ($staff as $s): ?>
                  <option value="<?= e($s['id']) ?>"><?= e($s['full_name'] ?: $s['email']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label>Default status (Optional)</label>
              <select class="form-control" name="default_status">
                <option value="">Keep current status</option>
                <?php foreach (["new", "contacted", "callback", "interested", "potential", "not_attended", "not_interested", "pay_later", "qualified", "proposal", "negotiation", "closed_won", "closed_lost"] as $st): ?>
                  <option value="<?= e($st) ?>"><?= e(ucwords(str_replace('_', ' ', $st))) ?></option>
                <?php endforeach; ?>
              </select>
              <small class="form-text text-muted">Optionally change status for all assigned leads</small>
            </div>
          </div>
          <div class="modal-footer"><button type="button" class="btn btn-secondary"
              data-dismiss="modal">Cancel</button><button class="btn btn-warning" type="submit">Assign</button></div>
        </form>
      </div>
    </div>
  </div>
<?php endif; ?>

<!-- Change Status Modal (superadmin, hr, and it specialist) -->
<?php if (in_array(($u['role'] ?? 'staff'), ['superadmin', 'hr', 'it specialist'])): ?>
  <div class="modal fade" id="changeStatusModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
      <div class="modal-content">
        <form id="changeStatusForm" method="post">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="bulk_change_status">
          <div id="changeStatusIds"></div>
          <div class="modal-header">
            <h5 class="modal-title">Change status of selected leads</h5><button type="button" class="close"
              data-dismiss="modal"><span>&times;</span></button>
          </div>
          <div class="modal-body">
            <div class="form-group">
              <label>Status</label>
              <select class="form-control" name="new_status" required>
                <option value="">Select status...</option>
                <?php foreach (["new", "contacted", "callback", "interested", "potential", "not_attended", "not_interested", "pay_later", "qualified", "proposal", "negotiation", "closed_won", "closed_lost"] as $st): ?>
                  <option value="<?= e($st) ?>"><?= e(ucwords(str_replace('_', ' ', $st))) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="modal-footer"><button type="button" class="btn btn-secondary"
              data-dismiss="modal">Cancel</button><button class="btn btn-info" type="submit">Change Status</button></div>
        </form>
      </div>
    </div>
  </div>
<?php endif; ?>

<!-- Hidden bulk form to avoid nested forms in table rows -->
<form id="bulkForm" method="post" style="display:none;">
  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
  <input type="hidden" name="action" value="">
</form>

<!-- Delete by Staff Modal (superadmin only) -->
<?php if (in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist'])): ?>
  <div class="modal fade" id="deleteByStaffModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
      <div class="modal-content border-danger">
        <form id="deleteByStaffForm" method="post">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="delete_assigned_leads">
          <div class="modal-header bg-danger text-white">
            <h5 class="modal-title">Delete Leads by Staff</h5><button type="button" class="close text-white"
              data-dismiss="modal"><span>&times;</span></button>
          </div>
          <div class="modal-body">
            <div class="alert alert-warning">
              <i class="fas fa-exclamation-triangle"></i> Warning: This will permanently delete ALL leads assigned to the
              selected staff member. This action cannot be undone.
            </div>
            <div class="form-group">
              <label>Select Staff Member</label>
              <select class="form-control" name="assigned_to" required id="deleteStaffSelect">
                <option value="">Select staff...</option>
                <?php foreach ($staff as $s): ?>
                  <option value="<?= e($s['id']) ?>"><?= e($s['full_name'] ?: $s['email']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label>Select Date (Optional)</label>
              <input type="date" class="form-control" name="delete_date">
              <small class="form-text text-muted">If selected, only leads created on this date will be deleted.</small>
            </div>
          </div>
          <div class="modal-footer"><button type="button" class="btn btn-secondary"
              data-dismiss="modal">Cancel</button><button class="btn btn-danger" type="submit">Delete All Assigned
              Leads</button></div>
        </form>
      </div>
    </div>
  </div>
<?php endif; ?>

<!-- Clear Cache Button (superadmin only) -->
<?php if (($u['role'] ?? '') === 'superadmin'): ?>
  <div class="mt-3 text-right">
    <button id="btnClearCache" class="btn btn-sm btn-outline-secondary">
      <i class="fas fa-sync-alt"></i> Clear Table Cache
    </button>
  </div>
<?php endif; ?>

<script>
  (function () {
    // Clear Cache Handler
    var btnClearCache = document.getElementById('btnClearCache');
    if (btnClearCache) {
      btnClearCache.addEventListener('click', function() {
        if (confirm('Are you sure you want to clear the table cache (filters, sorting, pagination)?')) {
          try {
            // Clear DataTables state
            Object.keys(localStorage).forEach(function(key) {
               if (key.indexOf('DataTables_leadsTable_') === 0) {
                 localStorage.removeItem(key);
               }
            });
            // Clear custom filters
            localStorage.removeItem('leads_status_filter');
            localStorage.removeItem('leads_date_from');
            localStorage.removeItem('leads_date_to');
            localStorage.removeItem('leads_assigned_filter');
            
            // Reload
            location.reload();
          } catch(e) {
            alert('Error clearing cache: ' + e.message);
          }
        }
      });
    }

    // Initialize DataTable (AJAX/server-side) after jQuery + plugin are loaded
    function initDT() {
      var tbl = document.getElementById('leadsTable');
      if (window.jQuery && jQuery.fn && jQuery.fn.DataTable && tbl) {
        var savedStatus = 'All'; // Default to 'new' status
        try {
          var st = localStorage.getItem('leads_status_filter');
          if (st !== null) savedStatus = st; // Only override if explicitly saved
        } catch (e) { }
        var statusSelect = document.getElementById('statusFilter');
        var dateFrom = document.getElementById('dateFrom');
        var dateTo = document.getElementById('dateTo');
        var assignedFilter = document.getElementById('assignedFilter');

        if (statusSelect) {
          statusSelect.value = savedStatus;
        }

        // Load saved date filters
        try {
          var savedDateFrom = localStorage.getItem('leads_date_from');
          var savedDateTo = localStorage.getItem('leads_date_to');
          var savedAssigned = localStorage.getItem('leads_assigned_filter');
          if (savedDateFrom && dateFrom) dateFrom.value = savedDateFrom;
          if (savedDateTo && dateTo) dateTo.value = savedDateTo;
          if (savedAssigned && assignedFilter) assignedFilter.value = savedAssigned;
        } catch (e) { }

        var tableScrollHeight = '65vh';
        var userRole = '<?= e($u['role'] ?? 'staff') ?>';
        var dtConfig = {
          processing: true,
          serverSide: true,
          ajax: {
            url: '?page=leads_data<?= (isset($_GET['show_archived']) && $_GET['show_archived'] == '1') ? '&show_archived=1' : '' ?>',
            type: 'GET',
            data: function (d) {
              var sel = document.getElementById('statusFilter');
              var dfrom = document.getElementById('dateFrom');
              var dto = document.getElementById('dateTo');
              var assigned = document.getElementById('assignedFilter');
              d.status = sel ? sel.value : '';
              d.date_from = dfrom ? dfrom.value : '';
              d.date_to = dto ? dto.value : '';
              d.assigned_to = assigned ? assigned.value : '';
            }
          },
          stateSave: true,
          stateSaveCallback: function(settings, data) {
              var mode = (new URLSearchParams(window.location.search)).get('show_archived') || '0';
              localStorage.setItem('DataTables_leadsTable_' + mode, JSON.stringify(data));
          },
          stateLoadCallback: function(settings) {
              var mode = (new URLSearchParams(window.location.search)).get('show_archived') || '0';
              try {
                return JSON.parse(localStorage.getItem('DataTables_leadsTable_' + mode));
              } catch (e) { return null; }
          },
          pageLength: 10,
          order: [[2, 'desc']],
          columnDefs: [{ orderable: false, targets: [0, 4, 5] }],
          lengthMenu: [[10, 25, 50, -1], [10, 25, 50, 'All']],
          autoWidth: false,
          deferRender: true,
          retrieve: true,
          language: { emptyTable: 'No leads found.' },
        };
        // Only add scrollY for superadmin, hr and it specialist
        if (userRole === 'superadmin' || userRole === 'hr' || userRole === 'it specialist') {
          dtConfig.scrollY = tableScrollHeight;
          dtConfig.scrollCollapse = true;
        }
        var dt = jQuery('#leadsTable').DataTable(dtConfig);

        // Status filter change
        if (statusSelect) {
          statusSelect.addEventListener('change', function () {
            try { localStorage.setItem('leads_status_filter', statusSelect.value || ''); } catch (e) { }
            dt.ajax.reload();
          });
        }

        // Date filter changes
        if (dateFrom) {
          dateFrom.addEventListener('change', function () {
            try { localStorage.setItem('leads_date_from', dateFrom.value || ''); } catch (e) { }
            dt.ajax.reload();
          });
        }
        if (dateTo) {
          dateTo.addEventListener('change', function () {
            try { localStorage.setItem('leads_date_to', dateTo.value || ''); } catch (e) { }
            dt.ajax.reload();
          });
        }

        // Assigned filter change
        if (assignedFilter) {
          assignedFilter.addEventListener('change', function () {
            try { localStorage.setItem('leads_assigned_filter', assignedFilter.value || ''); } catch (e) { }
            dt.ajax.reload();
          });
        }

        // Clear filters button
        var btnClear = document.getElementById('btnClearFilters');
        if (btnClear) {
          btnClear.addEventListener('click', function () {
            if (statusSelect) statusSelect.value = '';
            if (dateFrom) dateFrom.value = '';
            if (dateTo) dateTo.value = '';
            if (assignedFilter) assignedFilter.value = '';
            try {
              localStorage.removeItem('leads_status_filter');
              localStorage.removeItem('leads_date_from');
              localStorage.removeItem('leads_date_to');
              localStorage.removeItem('leads_assigned_filter');
            } catch (e) { }
            dt.ajax.reload();
          });
        }
        
        // Export CSV button
        var btnExportCSV = document.getElementById('btnExportCSV');
        if (btnExportCSV) {
          btnExportCSV.addEventListener('click', function () {
            var status = statusSelect ? statusSelect.value : '';
            var dateFromVal = dateFrom ? dateFrom.value : '';
            var dateToVal = dateTo ? dateTo.value : '';
            var assignedTo = assignedFilter ? assignedFilter.value : '';
            
            var url = '?page=leads&action=export_xls' +
              '&status=' + encodeURIComponent(status) +
              '&date_from=' + encodeURIComponent(dateFromVal) +
              '&date_to=' + encodeURIComponent(dateToVal) +
              '&assigned_to=' + encodeURIComponent(assignedTo);
            
            window.location.href = url;
          });
        }
        dt.on('xhr', function (e, settings, json) {
          var container = document.getElementById('lead-modals-container');
          if (container && json && typeof json.modals_html === 'string') {
            container.innerHTML = json.modals_html;
          }
        });
        return true;
      }
      return false;
    }
    if (!initDT()) {
      window.addEventListener('load', function () { setTimeout(initDT, 0); });
    }
    var selAll = document.getElementById('selectAll');
    if (selAll) {
      selAll.addEventListener('change', function () {
        document.querySelectorAll('.sel').forEach(function (cb) { cb.checked = selAll.checked; });
      });
    }
    // Assign selected to staff (superadmin)
    var assignBtn = document.getElementById('btnAssign');
    if (assignBtn) {
      assignBtn.addEventListener('click', function (e) {
        e.preventDefault();
        var checked = document.querySelectorAll('.sel:checked');
        if (!checked.length) { alert('Select at least one lead'); return; }
        var idsDiv = document.getElementById('assignIds');
        idsDiv.innerHTML = '';
        checked.forEach(function (cb) {
          var inp = document.createElement('input');
          inp.type = 'hidden';
          inp.name = 'ids[]';
          inp.value = cb.value;
          idsDiv.appendChild(inp);
        });
        if (window.jQuery && jQuery.fn && jQuery.fn.modal) {
          jQuery('#assignModal').modal('show');
        } else {
          document.getElementById('assignModal').style.display = 'block';
        }
      });
    }
    
    // AJAX submit for Assign form
    var assignForm = document.getElementById('assignForm');
    if (assignForm) {
      assignForm.addEventListener('submit', function (e) {
        e.preventDefault();
        var submitBtn = assignForm.querySelector('button[type="submit"]');
        if (submitBtn) { submitBtn.disabled = true; }
        
        var fd = new FormData(assignForm);
        
        fetch(window.location.href, {
          method: 'POST',
          body: fd,
          headers: {'X-Requested-With': 'XMLHttpRequest'}
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
          if (submitBtn) { submitBtn.disabled = false; }
          
          if (data.success) {
            showToast(data.message || 'Leads assigned successfully', 'success');
            // Close the modal
            if (window.jQuery && jQuery.fn.modal) {
              jQuery('#assignModal').modal('hide');
            }
            // Reset form
            assignForm.reset();
            // Reload DataTable while preserving current page
            if (window.jQuery && jQuery.fn.DataTable) {
              var dt = jQuery('#leadsTable').DataTable();
              if (dt) {
                dt.ajax.reload(null, false);
              }
            } else {
              window.location.reload();
            }
            // Reset select all checkbox
            var sa = document.getElementById('selectAll');
            if(sa) sa.checked = false;
          } else {
            showToast(data.message || 'Failed to assign leads', 'error');
          }
        })
        .catch(function(err) {
          if (submitBtn) { submitBtn.disabled = false; }
          showToast('Failed to assign leads', 'error');
          console.error(err);
        });
      });
    }
    
    // Change status for selected leads
    var changeStatusBtn = document.getElementById('btnChangeStatus');
    if (changeStatusBtn) {
      changeStatusBtn.addEventListener('click', function (e) {
        e.preventDefault();
        var checked = document.querySelectorAll('.sel:checked');
        if (!checked.length) { alert('Select at least one lead'); return; }
        var idsDiv = document.getElementById('changeStatusIds');
        idsDiv.innerHTML = '';
        checked.forEach(function (cb) {
          var inp = document.createElement('input');
          inp.type = 'hidden';
          inp.name = 'ids[]';
          inp.value = cb.value;
          idsDiv.appendChild(inp);
        });
        if (window.jQuery && jQuery.fn && jQuery.fn.modal) {
          jQuery('#changeStatusModal').modal('show');
        } else {
          document.getElementById('changeStatusModal').style.display = 'block';
        }
      });
    }
    
    // AJAX submit for Change Status form
    var changeStatusForm = document.getElementById('changeStatusForm');
    if (changeStatusForm) {
      changeStatusForm.addEventListener('submit', function (e) {
        e.preventDefault();
        var submitBtn = changeStatusForm.querySelector('button[type="submit"]');
        if (submitBtn) { submitBtn.disabled = true; }
        
        var fd = new FormData(changeStatusForm);
        
        fetch(window.location.href, {
          method: 'POST',
          body: fd,
          headers: {'X-Requested-With': 'XMLHttpRequest'}
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
          if (submitBtn) { submitBtn.disabled = false; }
          
          if (data.success) {
            showToast(data.message || 'Status changed successfully', 'success');
            // Close the modal
            if (window.jQuery && jQuery.fn.modal) {
              jQuery('#changeStatusModal').modal('hide');
            }
            // Reload DataTable while preserving current page
            if (window.jQuery && jQuery.fn.DataTable) {
              var dt = jQuery('#leadsTable').DataTable();
              if (dt) {
                dt.ajax.reload(null, false);
              }
            } else {
              window.location.reload();
            }
            // Reset select all checkbox
            var sa = document.getElementById('selectAll');
            if(sa) sa.checked = false;
          } else {
            showToast(data.message || 'Failed to change status', 'error');
          }
        })
        .catch(function(err) {
          if (submitBtn) { submitBtn.disabled = false; }
          showToast('Failed to change status', 'error');
          console.error(err);
        });
      });
    }
    // Note: checkboxes live in the table, not inside bulkForm
    var bulkBtn = document.getElementById('btnBulkDelete');
    if (bulkBtn) {
      bulkBtn.addEventListener('click', function (e) {
        e.preventDefault();
        var checked = document.querySelectorAll('.sel:checked');
        var any = checked.length;
        if (!any) { alert('Select at least one lead'); return; }
        if (!confirm('Delete selected leads?')) return;
        var form = document.getElementById('bulkForm');
        form.innerHTML = '<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">' +
          '<input type="hidden" name="action" value="bulk_delete">';
        checked.forEach(function (cb) {
          var inp = document.createElement('input');
          inp.type = 'hidden';
          inp.name = 'ids[]';
          inp.value = cb.value;
          form.appendChild(inp);
        });
        form.submit();
      });
    }
    // Bulk Archive (superadmin)
    var archiveBtn = document.getElementById('btnBulkArchive');
    if (archiveBtn) {
      archiveBtn.addEventListener('click', function (e) {
        e.preventDefault();
        var checked = document.querySelectorAll('.sel:checked');
        var any = checked.length;
        if (!any) { alert('Select at least one lead'); return; }
        if (!confirm('Archive selected leads?')) return;
        var form = document.getElementById('bulkForm'); // Still used for CSRF token if needed, or just construct FormData
        
        var fd = new FormData();
        fd.append('csrf', '<?= e(csrf_token()) ?>');
        fd.append('action', 'bulk_archive');
        checked.forEach(function(cb) { fd.append('ids[]', cb.value); });

        // Disable button
        archiveBtn.disabled = true;
        archiveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Archiving...';

        fetch(window.location.href, {
          method: 'POST',
          body: fd,
          headers: {'X-Requested-With': 'XMLHttpRequest'}
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
          archiveBtn.disabled = false;
          archiveBtn.innerHTML = '<i class="fas fa-archive"></i> Add to Archive';
          if (data.message) alert(data.message);
          if (data.success) {
             if (window.jQuery && jQuery.fn.DataTable) {
              jQuery('#leadsTable').DataTable().ajax.reload();
            } else {
              window.location.reload();
            }
            var sa = document.getElementById('selectAll');
            if(sa) sa.checked = false;
          }
        })
        .catch(function(err) {
          archiveBtn.disabled = false;
          archiveBtn.innerHTML = '<i class="fas fa-archive"></i> Add to Archive';
          alert('Failed to archive');
          console.error(err);
        });
      });
    }

    // Bulk Unarchive/Restore (superadmin) - AJAX
    var unarchiveBtn = document.getElementById('btnBulkUnarchive');
    if (unarchiveBtn) {
      unarchiveBtn.addEventListener('click', function (e) {
        e.preventDefault();
        var checked = document.querySelectorAll('.sel:checked');
        var any = checked.length;
        if (!any) { alert('Select at least one lead'); return; }
        if (!confirm('Unarchive (restore) selected leads?')) return;
        
        var fd = new FormData();
        fd.append('csrf', '<?= e(csrf_token()) ?>');
        fd.append('action', 'bulk_unarchive');
        checked.forEach(function(cb) { fd.append('ids[]', cb.value); });
        
        // Disable button
        unarchiveBtn.disabled = true;
        unarchiveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Restoring...';

        fetch(window.location.href, {
          method: 'POST',
          body: fd,
          headers: {'X-Requested-With': 'XMLHttpRequest'}
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
          unarchiveBtn.disabled = false;
          unarchiveBtn.innerHTML = '<i class="fas fa-box-open"></i> Unarchive Selected';
          if (data.message) alert(data.message);
          if (data.success) {
            // Reload DataTable
            if (window.jQuery && jQuery.fn.DataTable) {
              jQuery('#leadsTable').DataTable().ajax.reload();
              // Create an "Unarchive" event to potentially force refresh unrelated UI if needed
            } else {
              window.location.reload();
            }
            // Reset select all
            var sa = document.getElementById('selectAll');
            if(sa) sa.checked = false;
          }
        })
        .catch(function(err) {
          unarchiveBtn.disabled = false;
          unarchiveBtn.innerHTML = '<i class="fas fa-box-open"></i> Unarchive Selected';
          alert('Failed to unarchive');
          console.error(err);
        });
      });
    }
    // Dedupe by name + number (superadmin)
    var ddBtn = document.getElementById('btnDedupe');
    if (ddBtn) {
      ddBtn.addEventListener('click', function (e) {
        e.preventDefault();
        if (!confirm('Remove duplicated leads (matched by Name + Number)?')) return;
        var form = document.getElementById('bulkForm');
        form.innerHTML = '<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">' +
          '<input type="hidden" name="action" value="dedupe">';
        form.submit();
      });
    }
    var allBtn = document.getElementById('btnDeleteAll');
    if (allBtn) {
      allBtn.addEventListener('click', function (e) {
        e.preventDefault();
        if (!confirm('Delete ALL visible leads?')) return;
        var form = document.getElementById('bulkForm');
        form.innerHTML = '<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">' +
          '<input type="hidden" name="action" value="delete_all">';
        form.submit();
      });
    }

    // Delete by Staff (superadmin)
    var delStaffBtn = document.getElementById('btnDeleteByStaff');
    if (delStaffBtn) {
      delStaffBtn.addEventListener('click', function (e) {
        e.preventDefault();
        if (window.jQuery && jQuery.fn && jQuery.fn.modal) {
          jQuery('#deleteByStaffModal').modal('show');
        } else {
          document.getElementById('deleteByStaffModal').style.display = 'block';
        }
      });
    }

    var delStaffForm = document.getElementById('deleteByStaffForm');
    if (delStaffForm) {
      delStaffForm.addEventListener('submit', function (e) {
        var sel = document.getElementById('deleteStaffSelect');
        var name = sel.options[sel.selectedIndex].text;
        if (!confirm('CRITICAL WARNING: Are you sure you want to delete ALL leads assigned to "' + name + '"? This cannot be undone!')) {
          e.preventDefault();
        }
      });
    }

    // Export Follow Up Logic
    document.addEventListener('DOMContentLoaded', function () {
      function getLocalDateStr(d) {
        var year = d.getFullYear();
        var month = (d.getMonth() + 1).toString().padStart(2, '0');
        var day = d.getDate().toString().padStart(2, '0');
        return year + '-' + month + '-' + day;
      }

      function doExport(days) {
        var status = document.getElementById('statusFilter') ? document.getElementById('statusFilter').value : '';
        var assigned = document.getElementById('exportStaffSelect') ? document.getElementById('exportStaffSelect').value : '';
        var dateFrom = '', dateTo = '';

        if (days !== null) {
          var d = new Date();
          dateTo = getLocalDateStr(d); // Today
          if (days === 1) {
            dateFrom = dateTo;
          } else {
            d.setDate(d.getDate() - days);
            dateFrom = getLocalDateStr(d);
          }
        } else {
          dateFrom = document.getElementById('dateFrom') ? document.getElementById('dateFrom').value : '';
          dateTo = document.getElementById('dateTo') ? document.getElementById('dateTo').value : '';
        }

        var url = '?page=leads&action=export_xls&status=' + encodeURIComponent(status) +
          '&date_from=' + encodeURIComponent(dateFrom) +
          '&date_to=' + encodeURIComponent(dateTo) +
          '&assigned_to=' + encodeURIComponent(assigned);
        window.location.href = url;
        if (window.jQuery) { jQuery('#exportFollowUpModal').modal('hide'); }
      }

      var btnExportConfirm = document.getElementById('btnExportConfirm');
      if (btnExportConfirm) {
        btnExportConfirm.addEventListener('click', function () { doExport(null); });
      }
      var btn1Day = document.getElementById('btnExport1Day');
      if (btn1Day) btn1Day.addEventListener('click', function () { doExport(1); });
      var btn1Week = document.getElementById('btnExport1Week');
      if (btn1Week) btn1Week.addEventListener('click', function () { doExport(7); });
      var btn1Month = document.getElementById('btnExport1Month');
      if (btn1Month) btn1Month.addEventListener('click', function () { doExport(30); });
    });
    // AJAX submit for lead notes (Add Note in modal)
    document.addEventListener('submit', function (e) {
      var form = e.target;
      if (!form || !form.classList || !form.classList.contains('lead-notes-form')) {
        return;
      }
      e.preventDefault();
      var submitBtn = form.querySelector('button[type="submit"]');
      if (submitBtn) { submitBtn.disabled = true; }
      var fd = new FormData(form);
      fetch(window.location.href, {
        method: 'POST',
        body: fd,
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'Accept': 'application/json'
        }
      }).then(function (resp) {
        return resp.json();
      }).then(function (json) {
        if (submitBtn) { submitBtn.disabled = false; }
        if (!json || !json.success) {
          alert(json && json.message ? json.message : 'Failed to add note');
          return;
        }
        var container = form.querySelector('.lead-notes-followups');
        if (container && json.note) {
          // Remove 'No notes yet' placeholder if present
          var emptyMsg = container.querySelector('.text-muted.small');
          if (emptyMsg && emptyMsg.parentElement === container) {
            emptyMsg.remove();
          }
          var list = container.querySelector('ul.list-group');
          if (!list) {
            list = document.createElement('ul');
            list.className = 'list-group';
            container.appendChild(list);
          }
          var li = document.createElement('li');
          li.className = 'list-group-item d-flex justify-content-between align-items-start';
          var info = document.createElement('div');
          var meta = document.createElement('div');
          meta.className = 'small text-muted';
          var metaText = (json.note.created_at || '');
          if (json.note.author) {
            metaText += (metaText ? ' · ' : '') + json.note.author;
          }
          meta.textContent = metaText;
          var body = document.createElement('div');
          body.textContent = json.note.note || '';
          info.appendChild(meta);
          info.appendChild(body);
          li.appendChild(info);
          list.insertBefore(li, list.firstChild);
        }
        var textarea = form.querySelector('textarea[name=\"note\"]');
        if (textarea) { textarea.value = ''; }
      }).catch(function () {
        if (submitBtn) { submitBtn.disabled = false; }
        alert('Failed to add note');
      });
    });
  })();
</script>

<script>
  // AJAX submit for lead edit form (preserves pagination)
  (function () {
    document.addEventListener('submit', function (e) {
      var form = e.target;
      if (!form || !form.classList || !form.classList.contains('lead-edit-form')) {
        return;
      }
      e.preventDefault();
      var submitBtn = form.querySelector('button[type="submit"]');
      if (submitBtn) { submitBtn.disabled = true; }
      var fd = new FormData(form);
      fetch(window.location.href, {
        method: 'POST',
        body: fd,
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'Accept': 'application/json'
        }
      }).then(function (resp) {
        return resp.json();
      }).then(function (json) {
        if (submitBtn) { submitBtn.disabled = false; }
        if (!json || !json.success) {
          showToast(json && json.message ? json.message : 'Failed to update lead', 'error');
          return;
        }
        showToast('Lead updated successfully', 'success');
        // Close the modal
        var modal = form.closest('.modal');
        if (modal && window.jQuery && jQuery.fn.modal) {
          jQuery(modal).modal('hide');
        }
        // Reload DataTable while preserving current page
        if (window.jQuery && jQuery.fn.DataTable) {
          var dt = jQuery('#leadsTable').DataTable();
          if (dt) {
            dt.ajax.reload(null, false); // false = don't reset pagination
          }
        }
      }).catch(function () {
        if (submitBtn) { submitBtn.disabled = false; }
        showToast('Failed to update lead', 'error');
      });
    });
  })();
</script>

<script>
  // AJAX submit for lead reminder
  (function () {
    document.addEventListener('submit', function (e) {
      var form = e.target;
      if (!form || !form.classList || !form.classList.contains('lead-reminder-form')) {
        return;
      }
      e.preventDefault();
      var submitBtn = form.querySelector('button[type="submit"]');
      if (submitBtn) { submitBtn.disabled = true; }
      var fd = new FormData(form);
      fetch(window.location.href, {
        method: 'POST',
        body: fd,
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'Accept': 'application/json'
        }
      }).then(function (resp) {
        return resp.json();
      }).then(function (json) {
        if (submitBtn) { submitBtn.disabled = false; }
        if (json.message) {
          alert(json.message);
        }
        if (json.success) {
          // Close the modal
          var modal = form.closest('.modal');
          if (modal && window.jQuery && jQuery.fn.modal) {
            jQuery(modal).modal('hide');
          }
          form.reset();
        }
      }).catch(function () {
        if (submitBtn) { submitBtn.disabled = false; }
        alert('Failed to set reminder');
      });
    });
  })();
</script>

<script>
  // Simple Toast Logic
  function showToast(message, type) {
    type = type || 'success';
    var container = document.getElementById('toast-container');
    if (!container) {
      container = document.createElement('div');
      container.id = 'toast-container';
      container.style.cssText = 'position: fixed; top: 1rem; right: 1rem; z-index: 9999;';
      document.body.appendChild(container);
    }
    
    var toastId = 'toast-' + Date.now();
    var bgClass = type === 'success' ? 'bg-success' : 'bg-danger';
    var icon = type === 'success' ? '<i class="fas fa-check-circle"></i>' : '<i class="fas fa-exclamation-circle"></i>';
    var title = type === 'success' ? 'Success' : 'Error';
    
    // Bootstrap 4 toast structure
    var html = 
      '<div id="' + toastId + '" class="toast show ' + bgClass + ' text-white" role="alert" aria-live="assertive" aria-atomic="true" style="min-width: 250px; margin-bottom: 0.5rem; opacity: 1;">' +
        '<div class="toast-header ' + bgClass + ' text-white">' +
          icon +
          '<strong class="mr-auto ml-2">' + title + '</strong>' +
          '<button type="button" class="ml-2 mb-1 close text-white" onclick="document.getElementById(\'' + toastId + '\').remove()">' +
            '<span aria-hidden="true">&times;</span>' +
          '</button>' +
        '</div>' +
        '<div class="toast-body">' + message + '</div>' +
      '</div>';
    
    var div = document.createElement('div');
    div.innerHTML = html;
    var toastEl = div.firstChild;
    container.appendChild(toastEl);
    
    setTimeout(function() {
      if (toastEl && toastEl.parentNode) {
         toastEl.style.transition = 'opacity 0.5s ease-out';
         toastEl.style.opacity = '0';
         setTimeout(function() { if(toastEl.parentNode) toastEl.remove(); }, 500);
      }
    }, 3000);
  }

  // AJAX submit for delete, status, convert
  (function () {
    // 1. Listen for change on status select to trigger submit
    document.addEventListener('change', function (e) {
      if (e.target && e.target.tagName === 'SELECT' && e.target.closest('.status-form')) {
        var form = e.target.closest('.status-form');
        // Trigger submit event so the listener below catches it
        if (typeof form.requestSubmit === 'function') {
           form.requestSubmit();
        } else {
           form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        }
      }
    });

    document.addEventListener('submit', function (e) {
      var form = e.target;
      if (!form || !form.classList) return;
      
      var isDelete = form.classList.contains('delete-lead-form');
      var isStatus = form.classList.contains('status-form');
      var isConvert = form.classList.contains('convert-form');

      if (!isDelete && !isStatus && !isConvert) {
        return;
      }

      e.preventDefault();
      
      // For status change, we want to visually indicate loading but maybe not disable the select immediately as it blurs
      var submitBtn = form.querySelector('button[type="submit"]');
      if (submitBtn) { submitBtn.disabled = true; }
      
      var fd = new FormData(form);

      // Specific loading state for status
      var statusSelect = form.querySelector('select[name="new_status"]');
      var originalStatus = '';
      if(isStatus && statusSelect) {
         originalStatus = statusSelect.getAttribute('data-original') || statusSelect.value;
         statusSelect.disabled = true;
      }

      fetch(window.location.href, {
        method: 'POST',
        body: fd,
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'Accept': 'application/json'
        }
      }).then(function (resp) {
        return resp.json();
      }).then(function (json) {
        if (submitBtn) { submitBtn.disabled = false; }
        if(isStatus && statusSelect) { statusSelect.disabled = false; }

        if (json.success) {
           showToast(json.message || 'Action completed successfully', 'success');
           if (isDelete) {
            var modal = form.closest('.modal');
            if (modal && window.jQuery && jQuery.fn.modal) {
              jQuery(modal).modal('hide');
            }
          }
          // Reload DataTable while preserving current page
          if (window.jQuery && jQuery.fn.DataTable) {
            var dt = jQuery('#leadsTable').DataTable();
            if (dt) {
              dt.ajax.reload(null, false); 
            }
          } else {
             window.location.reload();
          }
        } else {
           showToast(json.message || 'Action failed', 'error');
             // Revert status on failure
             if(isStatus && statusSelect) {
                 // We'd need to track the previous value to revert correctly, 
                 // but a reload is safer if we desync.
             }
        }
      }).catch(function () {
        if (submitBtn) { submitBtn.disabled = false; }
        if(isStatus && statusSelect) { statusSelect.disabled = false; }
        showToast('Request failed. Please try again.', 'error');
      });
    });
  })();
</script>

<!-- Create Lead Modal -->
<div class="modal fade" id="createLeadModal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="create">
        <div class="modal-header">
          <h5 class="modal-title">Create lead</h5><button type="button" class="close"
            data-dismiss="modal"><span>&times;</span></button>
        </div>
        <div class="modal-body">
          <div class="form-row">
            <div class="form-group col-12 col-md-6">
              <label>Campaign</label>
              <select class="form-control" name="campaign_id">
                <option value="">—</option>
                <?php foreach ($campaigns as $c): ?>
                  <option value="<?= e($c['id']) ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="form-group col-md-3"><label>First name</label><input class="form-control" name="first_name">
            </div>
            <div class="form-group col-md-3"><label>Last name</label><input class="form-control" name="last_name"></div>
            <div class="form-group col-12 col-md-6"><label>Email</label><input class="form-control" type="email"
                name="email"></div>
            <div class="form-group col-12 col-md-6"><label>Phone</label><input class="form-control" name="phone"></div>
            <div class="form-group col-12 col-md-6"><label>Company</label><input class="form-control" name="company">
            </div>
            <div class="form-group col-12 col-md-6"><label>Position</label><input class="form-control" name="position">
            </div>
            <div class="form-group col-12 col-md-6">
              <label>Assign to</label>
              <select class="form-control" name="assigned_to">
                <option value="">—</option>
                <?php foreach ($staff as $s): ?>
                  <option value="<?= e($s['id']) ?>"><?= e($s['full_name'] ?: $s['email']) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="form-group col-12 col-md-6">
              <label>Status</label>
              <select class="form-control" name="status">
                <?php foreach (["new", "contacted", "callback", "interested", "potential", "not_attended", "not_interested", "pay_later", "qualified", "proposal", "negotiation", "closed_won", "closed_lost"] as $st): ?>
                  <option value="<?= e($st) ?>"><?= e(ucwords(str_replace('_', ' ', $st))) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group col-12">
              <label>Notes</label>
              <textarea class="form-control" name="notes"></textarea>
            </div>
          </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary"
            data-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Create</button></div>
      </form>
    </div>
  </div>
</div>

<!-- Export Follow Up Modal -->
<div class="modal fade" id="exportFollowUpModal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Export Follow Up</h5>
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
      </div>
      <div class="modal-body">
        <div class="form-group">
          <label>Select Staff</label>
          <select class="form-control" id="exportStaffSelect">
            <option value="">All Staff</option>
            <?php foreach ($staff as $s): ?>
              <option value="<?= e($s['id']) ?>"><?= e($s['full_name'] ?: $s['email']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Quick Export</label>
          <div class="btn-group d-flex" role="group">
            <button type="button" class="btn btn-outline-secondary w-100" id="btnExport1Day">1 Day</button>
            <button type="button" class="btn btn-outline-secondary w-100" id="btnExport1Week">1 Week</button>
            <button type="button" class="btn btn-outline-secondary w-100" id="btnExport1Month">1 Month</button>
          </div>
        </div>
        <p class="text-muted small mt-3">The "Export XLS" button below uses the filters from the main page.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-info" id="btnExportConfirm">Export XLS</button>
      </div>
    </div>
  </div>
</div>



<?php render_footer();
