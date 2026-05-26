<?php
declare(strict_types=1);
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../src/activity_logger.php';

$u = current_user();
$message = '';
$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && in_array(strtolower((string) $_SERVER['HTTP_X_REQUESTED_WITH']), ['xmlhttprequest', 'fetch'], true);
$ajaxPayload = null;

// Treat common placeholder strings as empty
function _nz_str($v): string
{
  $s = strtolower(trim((string) $v));
  if ($s === '' || $s === 'nil' || $s === 'nill' || $s === 'null' || $s === 'na' || $s === 'n/a' || $s === '-') {
    return '';
  }
  return trim((string) $v);
}

function customer_display_name(array $row): string
{
  $first = trim((string) ($row['first_name'] ?? ''));
  $last = trim((string) ($row['last_name'] ?? ''));
  $email = trim((string) ($row['email'] ?? ''));
  $phone = trim((string) ($row['phone'] ?? ''));

  $display = trim($first . ' ' . $last);
  if ($display !== '') {
    return $display;
  }
  if ($email !== '') {
    return $email;
  }
  if ($phone !== '') {
    return $phone;
  }
  return 'N/A';
}

// Ensure converted leads (closed_won) have matching customers
try {
  if (in_array($u['role'], ['superadmin', 'it specialist'])) {
    $q = $pdo->query('SELECT l.* FROM leads l LEFT JOIN customers c ON c.lead_id = l.id WHERE l.status = "closed_won" AND c.id IS NULL');
  } else {
    $stmt = $pdo->prepare('SELECT l.* FROM leads l LEFT JOIN customers c ON c.lead_id = l.id WHERE l.status = "closed_won" AND c.id IS NULL AND l.assigned_to = :aid');
    $stmt->execute([':aid' => $u['profile_id']]);
    $q = $stmt;
  }
  foreach ($q->fetchAll() as $L) {
    // Normalize values from leads (ignore NIL-like placeholders)
    $fn = _nz_str($L['first_name'] ?? '');
    $ln = _nz_str($L['last_name'] ?? '');
    $em = _nz_str($L['email'] ?? '');
    $ph = _nz_str($L['phone'] ?? '');
    if ($fn === '' && $ln === '' && $em === '' && $ph === '') {
      continue; // skip auto-create when lead lacks contact data
    }
    $pdo->prepare('INSERT INTO customers (id, lead_id, first_name, last_name, email, phone, company, position, notes, converted_at, converted_by) VALUES (:id,:lid,:fn,:ln,:em,:ph,:co,:po,:no,CURRENT_TIMESTAMP,:by)')
      ->execute([
        ':id' => uuid(),
        ':lid' => $L['id'],
        ':fn' => $fn !== '' ? $fn : null,
        ':ln' => $ln !== '' ? $ln : null,
        ':em' => $em !== '' ? $em : null,
        ':ph' => $ph !== '' ? $ph : null,
        ':co' => _nz_str($L['company'] ?? '') ?: null,
        ':po' => _nz_str($L['position'] ?? '') ?: null,
        ':no' => _nz_str($L['notes'] ?? '') ?: null,
        ':by' => $u['profile_id'],
      ]);
  }
} catch (Throwable $e) {
  // Non-fatal: show on page if helpful
}

// Handle CSV/Excel import
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'import') {
  csrf_check();

  $importResults = [
    'success' => 0,
    'errors' => 0,
    'skipped' => 0,
    'messages' => []
  ];

  if (isset($_FILES['customer_file']) && $_FILES['customer_file']['error'] === UPLOAD_ERR_OK) {
    $fileTmpPath = $_FILES['customer_file']['tmp_name'];
    $fileName = $_FILES['customer_file']['name'];
    $fileSize = $_FILES['customer_file']['size'];
    $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

    // Validate file size (5MB max)
    if ($fileSize > 5 * 1024 * 1024) {
      $message = 'File size exceeds 5MB limit.';
    } elseif (!in_array($fileExtension, ['csv', 'xls', 'xlsx'])) {
      $message = 'Invalid file format. Please upload CSV, XLS, or XLSX file.';
    } else {
      // Read CSV file
      if (($handle = fopen($fileTmpPath, 'r')) !== false) {
        $headers = fgetcsv($handle); // Read header row
        $rowNumber = 1;

        while (($data = fgetcsv($handle)) !== false) {
          $rowNumber++;

          // Skip empty rows
          if (empty(array_filter($data))) {
            $importResults['skipped']++;
            continue;
          }

          // Map CSV columns to database fields
          $first = trim($data[0] ?? '');
          $last = trim($data[1] ?? '');
          $email = trim($data[2] ?? '');
          $phone = trim($data[3] ?? '');
          $company = trim($data[4] ?? '');
          $position = trim($data[5] ?? '');
          $country = trim($data[6] ?? '');
          $program = trim($data[7] ?? '');
          $duration = trim($data[8] ?? '');
          $documents = trim($data[9] ?? '');
          $paymentsReceived = !empty($data[10]) ? (float) $data[10] : 0.00;
          $balancePayment = !empty($data[11]) ? (float) $data[11] : 0.00;
          $notes = trim($data[12] ?? '');

          // Validate required fields
          if ($first === '' && $last === '' && $email === '' && $phone === '') {
            $importResults['errors']++;
            $importResults['messages'][] = "Row $rowNumber: At least one of First Name, Last Name, Email, or Phone is required.";
            continue;
          }

          // Check for duplicates based on email or phone
          $isDuplicate = false;
          $duplicateReason = '';

          if ($email !== '') {
            $checkEmail = $pdo->prepare('SELECT COUNT(*) as count FROM customers WHERE email = :email');
            $checkEmail->execute([':email' => $email]);
            if ((int) $checkEmail->fetch()['count'] > 0) {
              $isDuplicate = true;
              $duplicateReason = "email '$email'";
            }
          }

          if (!$isDuplicate && $phone !== '') {
            $checkPhone = $pdo->prepare('SELECT COUNT(*) as count FROM customers WHERE phone = :phone');
            $checkPhone->execute([':phone' => $phone]);
            if ((int) $checkPhone->fetch()['count'] > 0) {
              $isDuplicate = true;
              $duplicateReason = "phone '$phone'";
            }
          }

          if ($isDuplicate) {
            $importResults['skipped']++;
            $importResults['messages'][] = "Row $rowNumber: Skipped - duplicate customer with $duplicateReason already exists.";
            continue;
          }

          try {
            $newId = uuid();
            $insertData = [
              ':id' => $newId,
              ':first_name' => $first !== '' ? $first : null,
              ':last_name' => $last !== '' ? $last : null,
              ':email' => $email !== '' ? $email : null,
              ':phone' => $phone !== '' ? $phone : null,
              ':company' => $company !== '' ? $company : null,
              ':position' => $position !== '' ? $position : null,
              ':country' => $country !== '' ? $country : null,
              ':program_applied_for' => $program !== '' ? $program : null,
              ':time_duration' => $duration !== '' ? $duration : null,
              ':documents_received' => $documents !== '' ? $documents : null,
              ':payments_received' => $paymentsReceived,
              ':balance_payment' => $balancePayment,
              ':notes' => $notes !== '' ? $notes : null,
              ':converted_by' => $u['profile_id'],
            ];

            $pdo->prepare('INSERT INTO customers (id, first_name, last_name, email, phone, company, position, country, program_applied_for, time_duration, documents_received, payments_received, balance_payment, notes, converted_at, converted_by, created_at, updated_at) VALUES (:id, :first_name, :last_name, :email, :phone, :company, :position, :country, :program_applied_for, :time_duration, :documents_received, :payments_received, :balance_payment, :notes, CURRENT_TIMESTAMP, :converted_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)')->execute($insertData);

            $importResults['success']++;
          } catch (Exception $e) {
            $importResults['errors']++;
            $importResults['messages'][] = "Row $rowNumber: " . $e->getMessage();
          }
        }
        fclose($handle);

        $message = "Import completed: {$importResults['success']} customers imported, {$importResults['errors']} errors, {$importResults['skipped']} skipped (duplicates/empty rows).";
        if ($isAjax) {
          $ajaxPayload = [
            'ok' => true,
            'message' => $message,
            'results' => $importResults
          ];
        }
      } else {
        $message = 'Failed to read the uploaded file.';
      }
    }
  } else {
    $message = 'No file uploaded or upload error occurred.';
  }

  if ($isAjax && $ajaxPayload === null) {
    $ajaxPayload = ['ok' => false, 'message' => $message];
  }
}

// Handle customer actions: create, update, delete, revert_to_lead
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(($_POST['action'] ?? ''), ['create', 'update', 'delete', 'revert_to_lead'], true)) {
  csrf_check();
  $action = $_POST['action'];

  // CREATE new customer
  if ($action === 'create') {
    $first = trim((string) ($_POST['first_name'] ?? ''));
    $last = trim((string) ($_POST['last_name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));

    if ($first === '' && $last === '' && $email === '' && $phone === '') {
      $message = 'Provide at least a name, email, or phone for the customer.';
      if ($isAjax) {
        $ajaxPayload = ['ok' => false, 'message' => $message];
      }
    } else {
      $newId = uuid();
      $data = [
        ':id' => $newId,
        ':first_name' => $first !== '' ? $first : null,
        ':last_name' => $last !== '' ? $last : null,
        ':email' => $email !== '' ? $email : null,
        ':phone' => $phone !== '' ? $phone : null,
        ':company' => trim((string) ($_POST['company'] ?? '')) ?: null,
        ':position' => trim((string) ($_POST['position'] ?? '')) ?: null,
        ':country' => trim((string) ($_POST['country'] ?? '')) ?: null,
        ':program_applied_for' => trim((string) ($_POST['program_applied_for'] ?? '')) ?: null,
        ':time_duration' => trim((string) ($_POST['time_duration'] ?? '')) ?: null,
        ':documents_received' => trim((string) ($_POST['documents_received'] ?? '')) ?: null,
        ':payments_received' => !empty($_POST['payments_received']) ? (float) $_POST['payments_received'] : 0.00,
        ':balance_payment' => !empty($_POST['balance_payment']) ? (float) $_POST['balance_payment'] : 0.00,
        ':notes' => trim((string) ($_POST['notes'] ?? '')) ?: null,
        ':converted_by' => $u['profile_id'],
      ];

      $pdo->prepare('INSERT INTO customers (id, first_name, last_name, email, phone, company, position, country, program_applied_for, time_duration, documents_received, payments_received, balance_payment, notes, converted_at, converted_by, created_at, updated_at) VALUES (:id, :first_name, :last_name, :email, :phone, :company, :position, :country, :program_applied_for, :time_duration, :documents_received, :payments_received, :balance_payment, :notes, CURRENT_TIMESTAMP, :converted_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)')->execute($data);

      $message = 'Customer created successfully';
      if ($isAjax) {
        $stmt = $pdo->prepare('SELECT * FROM customers WHERE id = :id');
        $stmt->execute([':id' => $newId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $ajaxPayload = [
          'ok' => true,
          'message' => $message,
          'customer' => [
            'id' => $row['id'] ?? $newId,
            'first_name' => trim((string) ($row['first_name'] ?? '')),
            'last_name' => trim((string) ($row['last_name'] ?? '')),
            'email' => trim((string) ($row['email'] ?? '')),
            'phone' => trim((string) ($row['phone'] ?? '')),
            'company' => trim((string) ($row['company'] ?? '')),
            'position' => trim((string) ($row['position'] ?? '')),
            'country' => trim((string) ($row['country'] ?? '')),
            'program_applied_for' => trim((string) ($row['program_applied_for'] ?? '')),
            'time_duration' => trim((string) ($row['time_duration'] ?? '')),
            'documents_received' => trim((string) ($row['documents_received'] ?? '')),
            'payments_received' => (float) ($row['payments_received'] ?? 0.00),
            'balance_payment' => (float) ($row['balance_payment'] ?? 0.00),
            'notes' => trim((string) ($row['notes'] ?? '')),
            'converted_at' => $row['converted_at'] ?? '',
            'display_name' => customer_display_name($row ?: ['first_name' => $first, 'last_name' => $last, 'email' => $email, 'phone' => $phone]),
          ],
        ];
      }
    }
  }

  // UPDATE or DELETE existing customer
  $id = $_POST['id'] ?? '';
  if ($id) {
    // access check for staff
    if (!in_array($u['role'], ['superadmin', 'it specialist'])) {
      $chk = $pdo->prepare(
        'SELECT COUNT(1) as c FROM customers c
         LEFT JOIN leads l ON l.id = c.lead_id
         WHERE c.id = :id AND (c.converted_by = :aid OR l.assigned_to = :aid2)'
      );
      $chk->execute([':id' => $id, ':aid' => $u['profile_id'], ':aid2' => $u['profile_id']]);
      if ((int) ($chk->fetch()['c'] ?? 0) === 0) {
        $message = 'Forbidden';
      }
    }
    if (empty($message)) {
      if ($action === 'update') {
        $first = trim((string) ($_POST['first_name'] ?? ''));
        $last = trim((string) ($_POST['last_name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        if ($first === '' && $last === '' && $email === '' && $phone === '') {
          $message = 'Provide at least a name, email, or phone for the customer.';
          if ($isAjax) {
            $ajaxPayload = ['ok' => false, 'message' => $message];
          }
        } else {
          $data = [
            ':id' => $id,
            ':first_name' => $first !== '' ? $first : null,
            ':last_name' => $last !== '' ? $last : null,
            ':email' => $email !== '' ? $email : null,
            ':phone' => $phone !== '' ? $phone : null,
            ':company' => trim((string) ($_POST['company'] ?? '')) ?: null,
            ':position' => trim((string) ($_POST['position'] ?? '')) ?: null,
            ':country' => trim((string) ($_POST['country'] ?? '')) ?: null,
            ':program_applied_for' => trim((string) ($_POST['program_applied_for'] ?? '')) ?: null,
            ':time_duration' => trim((string) ($_POST['time_duration'] ?? '')) ?: null,
            ':documents_received' => trim((string) ($_POST['documents_received'] ?? '')) ?: null,
            ':payments_received' => !empty($_POST['payments_received']) ? (float) $_POST['payments_received'] : 0.00,
            ':balance_payment' => !empty($_POST['balance_payment']) ? (float) $_POST['balance_payment'] : 0.00,
            ':notes' => trim((string) ($_POST['notes'] ?? '')) ?: null,
          ];
          $pdo->prepare('UPDATE customers SET first_name=:first_name, last_name=:last_name, email=:email, phone=:phone, company=:company, position=:position, country=:country, program_applied_for=:program_applied_for, time_duration=:time_duration, documents_received=:documents_received, payments_received=:payments_received, balance_payment=:balance_payment, notes=:notes, updated_at=CURRENT_TIMESTAMP WHERE id=:id')->execute($data);
          $message = 'Customer updated';
          if ($isAjax) {
            $stmt = $pdo->prepare('SELECT * FROM customers WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $ajaxPayload = [
              'ok' => true,
              'message' => $message,
              'customer' => [
                'id' => $row['id'] ?? $id,
                'first_name' => trim((string) ($row['first_name'] ?? '')),
                'last_name' => trim((string) ($row['last_name'] ?? '')),
                'email' => trim((string) ($row['email'] ?? '')),
                'phone' => trim((string) ($row['phone'] ?? '')),
                'company' => trim((string) ($row['company'] ?? '')),
                'position' => trim((string) ($row['position'] ?? '')),
                'country' => trim((string) ($row['country'] ?? '')),
                'program_applied_for' => trim((string) ($row['program_applied_for'] ?? '')),
                'time_duration' => trim((string) ($row['time_duration'] ?? '')),
                'documents_received' => trim((string) ($row['documents_received'] ?? '')),
                'payments_received' => (float) ($row['payments_received'] ?? 0.00),
                'balance_payment' => (float) ($row['balance_payment'] ?? 0.00),
                'notes' => trim((string) ($row['notes'] ?? '')),
                'converted_at' => $row['converted_at'] ?? '',
                'display_name' => customer_display_name($row ?: ['first_name' => $first, 'last_name' => $last, 'email' => $email, 'phone' => $phone]),
              ],
            ];
          }
        }
      } elseif ($action === 'delete') {
        try {
          $pdo->beginTransaction();
          $pdo->prepare('DELETE FROM payments WHERE customer_id = :id')->execute([':id' => $id]);
          $pdo->prepare('DELETE FROM customers WHERE id = :id')->execute([':id' => $id]);
          $pdo->commit();
          log_activity($pdo, 'customer_delete', "Deleted customer ID: $id", 'customer', $id, $u);
          $message = 'Customer deleted';
          if ($isAjax) {
            $ajaxPayload = ['ok' => true, 'message' => $message, 'id' => $id];
          }
        } catch (Throwable $e) {
          if ($pdo->inTransaction()) $pdo->rollBack();
          $message = 'Delete failed: ' . $e->getMessage();
          if ($isAjax) {
            $ajaxPayload = ['ok' => false, 'message' => $message];
          }
        }
      } elseif ($action === 'revert_to_lead') {
        if (!in_array($u['role'], ['superadmin', 'it specialist'])) {
          $message = 'Forbidden';
        } else {
          $stmt = $pdo->prepare('SELECT * FROM customers WHERE id = :id');
          $stmt->execute([':id' => $id]);
          $cust = $stmt->fetch();

          if ($cust) {
            $pdo->beginTransaction();
            try {
              if (!empty($cust['lead_id'])) {
                // Revert existing lead status
                $pdo->prepare('UPDATE leads SET status = "negotiation", updated_at = CURRENT_TIMESTAMP WHERE id = :lid')
                  ->execute([':lid' => $cust['lead_id']]);

                $pdo->prepare('INSERT INTO lead_status_history (id, lead_id, old_status, new_status, changed_by) VALUES (:id, :lid, :o, :n, :by)')
                  ->execute([
                    ':id' => uuid(),
                    ':lid' => $cust['lead_id'],
                    ':o' => 'closed_won',
                    ':n' => 'negotiation',
                    ':by' => $u['profile_id']
                  ]);
              } else {
                // Create new lead if no linked lead exists
                $newLeadId = uuid();
                $pdo->prepare('INSERT INTO leads (id, first_name, last_name, email, phone, company, position, status, notes, created_by) VALUES (:id, :fn, :ln, :em, :ph, :co, :po, "negotiation", :no, :by)')
                  ->execute([
                    ':id' => $newLeadId,
                    ':fn' => $cust['first_name'],
                    ':ln' => $cust['last_name'],
                    ':em' => $cust['email'],
                    ':ph' => $cust['phone'],
                    ':co' => $cust['company'],
                    ':po' => $cust['position'],
                    ':no' => "Reverted from customer. " . $cust['notes'],
                    ':by' => $u['profile_id']
                  ]);
              }

              $pdo->prepare('DELETE FROM customers WHERE id = :id')->execute([':id' => $id]);

              $pdo->commit();
              log_activity($pdo, 'customer_revert', "Reverted customer to lead: " . customer_display_name($cust), 'customer', $id, $u);
              $message = 'Customer reverted to lead';
              if ($isAjax) {
                $ajaxPayload = ['ok' => true, 'message' => $message, 'id' => $id];
              }
            } catch (Throwable $e) {
              $pdo->rollBack();
              $message = 'Error reverting customer: ' . $e->getMessage();
              if ($isAjax) {
                $ajaxPayload = ['ok' => false, 'message' => $message];
              }
            }
          } else {
            $message = 'Customer not found';
          }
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

// Visibility: staff see customers from their leads
if (in_array($u['role'], ['superadmin', 'it specialist'])) {
  $rows = $pdo->query("SELECT * FROM customers WHERE (COALESCE(TRIM(first_name), '') != '' OR COALESCE(TRIM(last_name), '') != '' OR COALESCE(TRIM(email), '') != '' OR COALESCE(TRIM(phone), '') != '') ORDER BY created_at DESC")->fetchAll();
} else {
  // Staff can see customers from their assigned leads OR customers they converted
  $stmt = $pdo->prepare("SELECT c.*
               FROM customers c
               LEFT JOIN leads l ON l.id = c.lead_id
               WHERE (l.assigned_to = :id1 OR c.converted_by = :id2)
               AND (COALESCE(TRIM(c.first_name), '') != '' OR COALESCE(TRIM(c.last_name), '') != '' OR COALESCE(TRIM(c.email), '') != '' OR COALESCE(TRIM(c.phone), '') != '')
               ORDER BY c.created_at DESC");
  $stmt->execute([':id1' => $u['profile_id'], ':id2' => $u['profile_id']]);
  $rows = $stmt->fetchAll();
}

render_header('Customers');
$flashClass = $message ? 'alert-success' : 'd-none';
?>
<style>
  /* DataTables custom styling */
  .dataTables_wrapper .dataTables_length,
  .dataTables_wrapper .dataTables_filter {
    padding: 15px;
  }

  .dataTables_wrapper .dataTables_filter input {
    border: 1px solid #ced4da;
    border-radius: 4px;
    padding: 6px 12px;
    margin-left: 8px;
  }

  .dataTables_wrapper .dataTables_length select {
    border: 1px solid #ced4da;
    border-radius: 4px;
    padding: 6px 12px;
    margin: 0 8px;
  }

  .dataTables_wrapper .dataTables_info {
    padding: 15px;
  }

  .dataTables_wrapper .dataTables_paginate {
    padding: 15px;
  }

  .dataTables_wrapper .dataTables_paginate .paginate_button {
    padding: 6px 12px;
    margin: 0 2px;
    border: 1px solid #dee2e6;
    border-radius: 4px;
    background: #fff;
    cursor: pointer;
  }

  .dataTables_wrapper .dataTables_paginate .paginate_button:hover {
    background: #e9ecef;
    border-color: #dee2e6;
  }

  .dataTables_wrapper .dataTables_paginate .paginate_button.current {
    background: var(--sb-accent);
    color: #fff !important;
    border-color: var(--sb-accent);
  }

  .dataTables_wrapper .dataTables_paginate .paginate_button.disabled {
    opacity: 0.5;
    cursor: not-allowed;
  }

  #customersTable_wrapper {
    background: #fff;
  }
</style>
<div id="customerFlash" class="alert <?= $flashClass ?> my-2" role="alert" <?= $message ? '' : ' aria-hidden="true"' ?>>
  <?= $message ? e($message) : '' ?>
</div>
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <h3 class="card-title mb-0">All customers</h3>
    <div>
      <button class="btn btn-success mr-2" data-toggle="modal" data-target="#importCustomersModal">
        <i class="fas fa-file-upload"></i> Import Customers
      </button>
      <button class="btn btn-primary" data-toggle="modal" data-target="#addCustomerModal">
        <i class="fas fa-plus"></i> Add Customer
      </button>
    </div>
  </div>
  <div class="card-body p-0">
    <table id="customersTable" class="table table-striped mb-0">
      <thead>
        <tr>
          <th>Name</th>
          <th>Email</th>
          <th>Phone</th>
          <th>Company</th>
          <th>Converted</th>
          <th class="text-right">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r):
          $hasName = trim(($r['first_name'] ?? '')) !== '' || trim(($r['last_name'] ?? '')) !== '';
          $hasEmail = trim(($r['email'] ?? '')) !== '';
          $hasPhone = trim(($r['phone'] ?? '')) !== '';
          if (!$hasName && !$hasEmail && !$hasPhone)
            continue;
          ?>
          <tr data-customer-id="<?= e($r['id']) ?>">
            <?php
            $displayName = trim(((string) ($r['first_name'] ?? '')) . ' ' . ((string) ($r['last_name'] ?? '')));
            if ($displayName === '') {
              $displayName = (string) ($r['email'] ?? '');
            }
            if ($displayName === '') {
              $displayName = (string) ($r['phone'] ?? '');
            }
            if ($displayName === '') {
              $displayName = 'N/A';
            }
            ?>
            <td><?= e($displayName) ?></td>
            <td><?= e($r['email'] ?? '') ?></td>
            <td><?= e($r['phone'] ?? '') ?></td>
            <td><?= e($r['company'] ?? '') ?></td>
            <td><?= e($r['converted_at'] ?? '') ?></td>
            <td class="text-right pr-2">
              <?php
              $waLink = '';
              $rawPhone = trim((string) ($r['phone'] ?? ''));
              if ($rawPhone !== '') {
                $digits = preg_replace('/\D+/', '', $rawPhone);
                if ($digits !== '') {
                  $custName = trim(((string) ($r['first_name'] ?? '')) . ' ' . ((string) ($r['last_name'] ?? '')));
                  $prefill = rawurlencode(($custName ? ("Hello " . $custName . ", ") : 'Hello, ') . 'following up from ' . (app_setting('app_title', 'PIXMATE CRM')) . '.');
                  $waLink = 'https://wa.me/' . $digits . '?text=' . $prefill;
                }
              }
              ?>
              <?php if ($waLink): ?>
                <a class="btn btn-sm btn-success" target="_blank" rel="noopener" href="<?= e($waLink) ?>"
                  title="WhatsApp"><i class="fab fa-whatsapp"></i></a>
              <?php endif; ?>
              <?php if (in_array($u['role'], ['superadmin', 'it specialist'])): ?>
                <button class="btn btn-sm btn-outline-warning" data-toggle="modal"
                  data-target="#revertCustomer<?= e($r['id']) ?>" title="Revert to Lead"><i
                    class="fas fa-undo"></i></button>
              <?php endif; ?>
              <button class="btn btn-sm btn-outline-primary" data-toggle="modal"
                data-target="#editCustomer<?= e($r['id']) ?>" title="Edit"><i class="fas fa-edit"></i></button>
              <button class="btn btn-sm btn-outline-danger" data-toggle="modal"
                data-target="#deleteCustomer<?= e($r['id']) ?>" title="Delete"><i class="fas fa-trash"></i></button>
            </td>
          </tr>
          <!-- Edit customer modal -->
          <div class="modal fade" id="editCustomer<?= e($r['id']) ?>" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog modal-lg" role="document">
              <div class="modal-content">
                <form method="post" class="customer-form" data-action="update">
                  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="update">
                  <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                  <div class="modal-header">
                    <h5 class="modal-title">Edit customer</h5><button type="button" class="close"
                      data-dismiss="modal"><span>&times;</span></button>
                  </div>
                  <div class="modal-body">
                    <div class="row">
                      <div class="col-md-6">
                        <div class="form-group"><label>First name</label><input class="form-control" name="first_name"
                            value="<?= e($r['first_name'] ?? '') ?>"></div>
                      </div>
                      <div class="col-md-6">
                        <div class="form-group"><label>Last name</label><input class="form-control" name="last_name"
                            value="<?= e($r['last_name'] ?? '') ?>"></div>
                      </div>
                    </div>
                    <div class="row">
                      <div class="col-md-6">
                        <div class="form-group"><label>Email</label><input class="form-control" type="email" name="email"
                            value="<?= e($r['email'] ?? '') ?>"></div>
                      </div>
                      <div class="col-md-6">
                        <div class="form-group"><label>Phone</label><input class="form-control" name="phone"
                            value="<?= e($r['phone'] ?? '') ?>"></div>
                      </div>
                    </div>
                    <div class="row">
                      <div class="col-md-6">
                        <div class="form-group"><label>Company</label><input class="form-control" name="company"
                            value="<?= e($r['company'] ?? '') ?>"></div>
                      </div>
                      <div class="col-md-6">
                        <div class="form-group"><label>Position</label><input class="form-control" name="position"
                            value="<?= e($r['position'] ?? '') ?>"></div>
                      </div>
                    </div>
                    <div class="row">
                      <div class="col-md-6">
                        <div class="form-group"><label>Country</label><input class="form-control" name="country"
                            value="<?= e($r['country'] ?? '') ?>"></div>
                      </div>
                      <div class="col-md-6">
                        <div class="form-group"><label>Program Applied For</label><input class="form-control"
                            name="program_applied_for" value="<?= e($r['program_applied_for'] ?? '') ?>"></div>
                      </div>
                    </div>
                    <div class="row">
                      <div class="col-md-6">
                        <div class="form-group"><label>Time Duration</label><input class="form-control"
                            name="time_duration" placeholder="e.g., 2 years" value="<?= e($r['time_duration'] ?? '') ?>">
                        </div>
                      </div>
                      <div class="col-md-6">
                        <div class="form-group"><label>Documents Received</label><input class="form-control"
                            name="documents_received" placeholder="e.g., Passport, Certificates"
                            value="<?= e($r['documents_received'] ?? '') ?>"></div>
                      </div>
                    </div>
                    <div class="row">
                      <div class="col-md-6">
                        <div class="form-group"><label>Payments Received</label><input class="form-control" type="number"
                            step="0.01" name="payments_received" value="<?= e($r['payments_received'] ?? '0.00') ?>">
                        </div>
                      </div>
                      <div class="col-md-6">
                        <div class="form-group"><label>Balance Payment</label><input class="form-control" type="number"
                            step="0.01" name="balance_payment" value="<?= e($r['balance_payment'] ?? '0.00') ?>"></div>
                      </div>
                    </div>
                    <div class="form-group"><label>Notes</label><textarea class="form-control" rows="3"
                        name="notes"><?= e($r['notes'] ?? '') ?></textarea></div>
                  </div>
                  <div class="modal-footer"><button type="button" class="btn btn-secondary"
                      data-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save</button>
                  </div>
                </form>
              </div>
            </div>
          </div>
          <!-- Delete customer modal -->
          <div class="modal fade" id="deleteCustomer<?= e($r['id']) ?>" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog" role="document">
              <div class="modal-content">
                <form method="post" class="customer-form" data-action="delete">
                  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                  <div class="modal-header">
                    <h5 class="modal-title">Delete customer</h5><button type="button" class="close"
                      data-dismiss="modal"><span>&times;</span></button>
                  </div>
                  <div class="modal-body">Delete customer
                    <strong><?= e(trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''))) ?></strong>? Related
                    payments
                    will also be removed.
                  </div>
                  <div class="modal-footer"><button type="button" class="btn btn-secondary"
                      data-dismiss="modal">Cancel</button><button class="btn btn-danger" type="submit">Delete</button>
                  </div>
                </form>
              </div>
            </div>
          </div>
          <?php if (in_array($u['role'], ['superadmin', 'it specialist'])): ?>
            <!-- Revert customer modal -->
            <div class="modal fade" id="revertCustomer<?= e($r['id']) ?>" tabindex="-1" role="dialog" aria-hidden="true">
              <div class="modal-dialog" role="document">
                <div class="modal-content">
                  <form method="post" class="customer-form" data-action="revert_to_lead">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="revert_to_lead">
                    <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                    <div class="modal-header">
                      <h5 class="modal-title">Revert to Lead</h5><button type="button" class="close"
                        data-dismiss="modal"><span>&times;</span></button>
                    </div>
                    <div class="modal-body">
                      Revert customer
                      <strong><?= e(trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''))) ?></strong> back to lead
                      status?
                      <br><br>
                      <small class="text-muted">This will remove the customer record and set the lead status to
                        'Negotiation'. If no linked lead exists, a new one will be created.</small>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-secondary"
                        data-dismiss="modal">Cancel</button><button class="btn btn-warning" type="submit">Revert</button>
                    </div>
                  </form>
                </div>
              </div>
            </div>
          <?php endif; ?>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Import Customers Modal -->
<div class="modal fade" id="importCustomersModal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
      <form method="post" enctype="multipart/form-data" id="importCustomersForm">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="import">
        <div class="modal-header">
          <h5 class="modal-title"><i class="fas fa-file-upload"></i> Import Customers</h5>
          <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
        </div>
        <div class="modal-body">
          <div class="alert alert-info">
            <i class="fas fa-info-circle"></i> <strong>Instructions:</strong>
            <ul class="mb-0 mt-2">
              <li>Download the template file below</li>
              <li>Fill in your customer data (keep the header row)</li>
              <li>Save as CSV or Excel file</li>
              <li>Upload the file using the form below</li>
            </ul>
          </div>

          <div class="mb-3">
            <a href="/public/templates/customers_import_template.csv" download
              class="btn btn-outline-primary btn-block">
              <i class="fas fa-download"></i> Download Sample Template
            </a>
          </div>

          <div class="form-group">
            <label for="customerFile"><strong>Select File to Upload</strong></label>
            <div class="custom-file">
              <input type="file" class="custom-file-input" id="customerFile" name="customer_file"
                accept=".csv,.xls,.xlsx" required>
              <label class="custom-file-label" for="customerFile">Choose file...</label>
            </div>
            <small class="form-text text-muted">Accepted formats: CSV, XLS, XLSX (Max 5MB)</small>
          </div>

          <div id="importProgress" class="d-none">
            <div class="progress">
              <div class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar"
                style="width: 100%">
                Processing...
              </div>
            </div>
          </div>

          <div id="importResults" class="mt-3"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
          <button class="btn btn-success" type="submit" id="importBtn">
            <i class="fas fa-upload"></i> Upload & Import
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Add Customer Modal -->
<div class="modal fade" id="addCustomerModal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
      <form method="post" class="customer-form" data-action="create">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="create">
        <div class="modal-header">
          <h5 class="modal-title">Add New Customer</h5>
          <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
        </div>
        <div class="modal-body">
          <div class="row">
            <div class="col-md-6">
              <div class="form-group"><label>First name</label><input class="form-control" name="first_name"></div>
            </div>
            <div class="col-md-6">
              <div class="form-group"><label>Last name</label><input class="form-control" name="last_name"></div>
            </div>
          </div>
          <div class="row">
            <div class="col-md-6">
              <div class="form-group"><label>Email</label><input class="form-control" type="email" name="email"></div>
            </div>
            <div class="col-md-6">
              <div class="form-group"><label>Phone</label><input class="form-control" name="phone"></div>
            </div>
          </div>
          <div class="row">
            <div class="col-md-6">
              <div class="form-group"><label>Company</label><input class="form-control" name="company"></div>
            </div>
            <div class="col-md-6">
              <div class="form-group"><label>Position</label><input class="form-control" name="position"></div>
            </div>
          </div>
          <div class="row">
            <div class="col-md-6">
              <div class="form-group"><label>Country</label><input class="form-control" name="country"></div>
            </div>
            <div class="col-md-6">
              <div class="form-group"><label>Program Applied For</label><input class="form-control"
                  name="program_applied_for"></div>
            </div>
          </div>
          <div class="row">
            <div class="col-md-6">
              <div class="form-group"><label>Time Duration</label><input class="form-control" name="time_duration"
                  placeholder="e.g., 2 years"></div>
            </div>
            <div class="col-md-6">
              <div class="form-group"><label>Documents Received</label><input class="form-control"
                  name="documents_received" placeholder="e.g., Passport, Certificates"></div>
            </div>
          </div>
          <div class="row">
            <div class="col-md-6">
              <div class="form-group"><label>Payments Received</label><input class="form-control" type="number"
                  step="0.01" name="payments_received" value="0.00"></div>
            </div>
            <div class="col-md-6">
              <div class="form-group"><label>Balance Payment</label><input class="form-control" type="number"
                  step="0.01" name="balance_payment" value="0.00"></div>
            </div>
          </div>
          <div class="form-group"><label>Notes</label><textarea class="form-control" rows="3" name="notes"></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
          <button class="btn btn-primary" type="submit">Create Customer</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
  document.addEventListener('DOMContentLoaded', function () {
    const flashEl = document.getElementById('customerFlash');

    function showFlash(message, ok = true) {
      if (!flashEl) return;
      flashEl.textContent = message;
      flashEl.classList.remove('d-none', 'alert-success', 'alert-danger');
      flashEl.classList.add(ok ? 'alert-success' : 'alert-danger');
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

    document.querySelectorAll('.customer-form').forEach(function (form) {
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

            if (form.dataset.action === 'update' && payload.customer) {
              const row = document.querySelector('tr[data-customer-id="' + payload.customer.id + '"]');
              if (row) {
                const cells = row.querySelectorAll('td');
                if (cells.length >= 5) {
                  cells[0].textContent = payload.customer.display_name || 'N/A';
                  cells[1].textContent = payload.customer.email || '';
                  cells[2].textContent = payload.customer.phone || '';
                  cells[3].textContent = payload.customer.company || '';
                  cells[4].textContent = payload.customer.converted_at || '';
                }
              }
              const editModal = document.getElementById('editCustomer' + payload.customer.id);
              if (editModal) {
                const setValue = function (selector, value) {
                  const input = editModal.querySelector(selector);
                  if (input) {
                    if (input.tagName === 'TEXTAREA') {
                      input.value = value || '';
                    } else {
                      input.value = value || '';
                    }
                  }
                };
                setValue('input[name="first_name"]', payload.customer.first_name);
                setValue('input[name="last_name"]', payload.customer.last_name);
                setValue('input[name="email"]', payload.customer.email);
                setValue('input[name="phone"]', payload.customer.phone);
                setValue('input[name="company"]', payload.customer.company);
                setValue('input[name="position"]', payload.customer.position);
                setValue('input[name="country"]', payload.customer.country);
                setValue('input[name="program_applied_for"]', payload.customer.program_applied_for);
                setValue('input[name="time_duration"]', payload.customer.time_duration);
                setValue('input[name="documents_received"]', payload.customer.documents_received);
                setValue('input[name="payments_received"]', payload.customer.payments_received);
                setValue('input[name="balance_payment"]', payload.customer.balance_payment);
                setValue('textarea[name="notes"]', payload.customer.notes);
              }
            }

            if (form.dataset.action === 'create' && payload.customer) {
              // For create, reload the page to show the new customer with all modals
              showFlash(payload.message || 'Customer created successfully');
              setTimeout(function () {
                window.location.reload();
              }, 1000);
            }

            if (form.dataset.action === 'delete' && payload.id) {
              const row = document.querySelector('tr[data-customer-id="' + payload.id + '"]');
              if (row && row.parentNode) {
                row.parentNode.removeChild(row);
              }
              const editModal = document.getElementById('editCustomer' + payload.id);
              if (editModal && editModal.parentNode) {
                editModal.parentNode.removeChild(editModal);
              }
              const deleteModal = document.getElementById('deleteCustomer' + payload.id);
              if (deleteModal && deleteModal.parentNode) {
                deleteModal.parentNode.removeChild(deleteModal);
              }
            }

            showFlash(payload.message || 'Done');
          })
          .catch(function (err) {
            console.error(err);
            showFlash('Request failed. Please try again.', false);
          });
      });
    });

    // Handle Import Customers form
    const importForm = document.getElementById('importCustomersForm');
    if (importForm) {
      // Update file input label with selected filename
      const fileInput = document.getElementById('customerFile');
      if (fileInput) {
        fileInput.addEventListener('change', function () {
          const fileName = this.files[0] ? this.files[0].name : 'Choose file...';
          const label = this.nextElementSibling;
          if (label) label.textContent = fileName;
        });
      }

      importForm.addEventListener('submit', function (ev) {
        ev.preventDefault();

        const formData = new FormData(importForm);
        const progressDiv = document.getElementById('importProgress');
        const resultsDiv = document.getElementById('importResults');
        const importBtn = document.getElementById('importBtn');

        // Show progress, hide results
        if (progressDiv) progressDiv.classList.remove('d-none');
        if (resultsDiv) resultsDiv.innerHTML = '';
        if (importBtn) importBtn.disabled = true;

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
            // Hide progress
            if (progressDiv) progressDiv.classList.add('d-none');
            if (importBtn) importBtn.disabled = false;

            if (!payload || payload.ok === false) {
              if (resultsDiv) {
                resultsDiv.innerHTML = '<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> ' +
                  (payload && payload.message ? payload.message : 'Import failed') + '</div>';
              }
              showFlash(payload && payload.message ? payload.message : 'Import failed', false);
              return;
            }

            // Show results
            if (resultsDiv && payload.results) {
              let html = '<div class="alert alert-success"><i class="fas fa-check-circle"></i> <strong>Import Summary:</strong><ul class="mb-0 mt-2">';
              html += '<li>Successfully imported: <strong>' + payload.results.success + '</strong> customers</li>';
              if (payload.results.errors > 0) {
                html += '<li>Errors: <strong>' + payload.results.errors + '</strong></li>';
              }
              if (payload.results.skipped > 0) {
                html += '<li>Skipped (duplicates/empty rows): <strong>' + payload.results.skipped + '</strong></li>';
              }
              html += '</ul></div>';

              // Show error messages if any
              if (payload.results.messages && payload.results.messages.length > 0) {
                html += '<div class="alert alert-warning"><strong>Details:</strong><ul class="mb-0 mt-2">';
                payload.results.messages.forEach(function (msg) {
                  html += '<li>' + msg + '</li>';
                });
                html += '</ul></div>';
              }

              resultsDiv.innerHTML = html;
            }

            showFlash(payload.message || 'Import completed successfully');

            // Reload page after 3 seconds to show new customers
            setTimeout(function () {
              window.location.reload();
            }, 3000);
          })
          .catch(function (err) {
            console.error(err);
            if (progressDiv) progressDiv.classList.add('d-none');
            if (importBtn) importBtn.disabled = false;
            if (resultsDiv) {
              resultsDiv.innerHTML = '<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> Upload failed. Please try again.</div>';
            }
            showFlash('Upload failed. Please try again.', false);
          });
      });
    }

    // Reset Add Customer form when modal opens
    const addCustomerModal = document.getElementById('addCustomerModal');
    if (addCustomerModal) {
      if (typeof window.jQuery !== 'undefined') {
        window.jQuery(addCustomerModal).on('show.bs.modal', function () {
          const form = addCustomerModal.querySelector('form');
          if (form) form.reset();
        });
      } else {
        addCustomerModal.addEventListener('show.bs.modal', function () {
          const form = addCustomerModal.querySelector('form');
          if (form) form.reset();
        });
      }
    }

    // Initialize DataTables
    if (typeof $.fn.DataTable !== 'undefined') {
      $('#customersTable').DataTable({
        "order": [[4, "desc"]], // Sort by Converted date (column 4) descending
        "pageLength": 10,
        "lengthMenu": [[10, 25, 50, 100, -1], [10, 25, 50, 100, "All"]],
        "language": {
          "search": "Search customers:",
          "lengthMenu": "Show _MENU_ customers per page",
          "info": "Showing _START_ to _END_ of _TOTAL_ customers",
          "infoEmpty": "No customers found",
          "infoFiltered": "(filtered from _MAX_ total customers)",
          "zeroRecords": "No matching customers found",
          "paginate": {
            "first": "First",
            "last": "Last",
            "next": "Next",
            "previous": "Previous"
          }
        },
        "columnDefs": [
          {
            "targets": 5, // Actions column
            "orderable": false,
            "searchable": false
          }
        ],
        "dom": '<"row"<"col-sm-12 col-md-6"l><"col-sm-12 col-md-6"f>>' +
          '<"row"<"col-sm-12"tr>>' +
          '<"row"<"col-sm-12 col-md-5"i><"col-sm-12 col-md-7"p>>',
        "responsive": true,
        "autoWidth": false
      });
    }
  });
</script>

<?php render_footer();
