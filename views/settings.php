<?php
declare(strict_types=1);
require_superadmin();
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../src/activity_logger.php';

$message = '';
$messageType = 'success';
$recentBackup = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = $_POST['action'] ?? '';
  if ($action === 'save_settings') {
    $title = trim($_POST['app_title'] ?? '');
    $currency = strtoupper(trim($_POST['currency'] ?? 'AED'));
    if ($title === '')
      $title = 'PIXMATE CRM';
    set_setting($pdo, 'app_title', $title);
    set_setting($pdo, 'currency', $currency);
    log_activity($pdo, 'settings_update', "Updated application settings (Title: $title, Currency: $currency)", null, null, current_user());
    $message = 'Settings saved';
  } elseif ($action === 'reset_all_data') {
    $confirmText = $_POST['confirm_text'] ?? '';
    if ($confirmText !== 'RESET') {
      $message = 'Reset cancelled — type RESET exactly to confirm.';
      $messageType = 'warning';
    } else {
      $tables = [
        'account_closing', 'purchase_bills', 'expense_bills',
        'staff_salary', 'staff_targets',
        'attendance',
        'lead_reminders', 'lead_notes', 'lead_status_history', 'lead_imports',
        'task_comments', 'tasks',
        'payments', 'customers',
        'leads', 'daily_reports', 'activity_log',
      ];
      try {
        $driver = db_driver_name($pdo);

        if ($driver === 'mysql') {
          $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        }

        // Delete all business data
        foreach ($tables as $t) {
          if ($driver === 'mysql') {
            $pdo->exec("DELETE FROM `$t`");
          } else {
            $pdo->exec("DELETE FROM \"$t\"");
          }
        }

        // Keep superadmin, wipe all other staff
        $superadminUserId = $pdo->query("SELECT user_id FROM profiles WHERE role='superadmin' LIMIT 1")->fetchColumn();
        if ($driver === 'mysql') {
          $pdo->exec("DELETE FROM `profiles` WHERE role != 'superadmin'");
          $pdo->prepare("DELETE FROM `users` WHERE id != :id")->execute([':id' => (string)$superadminUserId]);
        } else {
          $pdo->exec("DELETE FROM \"profiles\" WHERE role != 'superadmin'");
          $pdo->prepare("DELETE FROM \"users\" WHERE id != :id")->execute([':id' => (string)$superadminUserId]);
        }

        if ($driver === 'mysql') {
          $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }

        // Seed one demo staff
        $demoUserId    = uuid();
        $demoProfileId = uuid();
        $demoEmail     = 'staff@demo.com';
        $demoHash      = password_hash('staff123', PASSWORD_BCRYPT);
        $pdo->prepare('INSERT INTO users (id, email, password_hash) VALUES (:id, :email, :hash)')
            ->execute([':id' => $demoUserId, ':email' => $demoEmail, ':hash' => $demoHash]);
        $pdo->prepare('INSERT INTO profiles (id, user_id, email, full_name, role) VALUES (:id, :uid, :email, :name, :role)')
            ->execute([':id' => $demoProfileId, ':uid' => $demoUserId, ':email' => $demoEmail, ':name' => 'Demo Staff', ':role' => 'staff']);

        log_activity($pdo, 'data_reset', 'All data reset; demo staff seeded (staff@demo.com / staff123)', null, null, current_user());
        $message = 'All data reset. Demo staff — email: staff@demo.com / password: staff123';
      } catch (Throwable $ex) {
        if ($driver === 'mysql') { try { $pdo->exec('SET FOREIGN_KEY_CHECKS=1'); } catch (Throwable $e2) {} }
        $message = 'Reset failed: ' . $ex->getMessage();
        $messageType = 'danger';
      }
    }
  } elseif ($action === 'backup') {
    $src = realpath(__DIR__ . '/../data/pixmate.sqlite');
    $dir = __DIR__ . '/../data/backups';
    if (!is_dir($dir))
      mkdir($dir, 0777, true);
    $name = 'pixmate-' . date('Ymd_His') . '.sqlite';
    $dest = $dir . '/' . $name;
    if ($src && is_file($src) && copy($src, $dest)) {
      log_activity($pdo, 'backup_create', "Created database backup: $name", null, null, current_user());
      $message = 'Backup created';
      $recentBackup = $name;
    } else {
      $message = 'Backup failed';
    }
  }
}

$settings = all_settings($pdo);
$currency = $settings['currency'] ?? 'AED';
$title = $settings['app_title'] ?? 'PIXMATE CRM';

// Database info and connection status
$dbDriver = db_driver_name($pdo);
$dbStatus = 'OK';
$dbDetails = '';
try {
  if ($dbDriver === 'mysql') {
    $pdo->query('SELECT 1');
    $dbName = ($pdo->query('SELECT DATABASE() as db')->fetch()['db'] ?? '') ?: '';
    $hostRow = ($pdo->query('SELECT @@hostname as host')->fetch()['host'] ?? '') ?: '';
    $dbDetails = 'MySQL — DB: ' . e($dbName) . ' @ ' . e($hostRow);
  } else {
    $pdo->query('SELECT 1');
    $file = '';
    try {
      $dbList = $pdo->query('PRAGMA database_list')->fetchAll();
      $file = $dbList[0]['file'] ?? '';
    } catch (Throwable $e2) {
    }
    $dbDetails = 'SQLite — ' . ($file ? ('file: ' . e($file)) : 'in-memory/file');
  }
} catch (Throwable $e) {
  $dbStatus = 'ERROR: ' . e($e->getMessage());
}

render_header('Settings');
?>
<?php if ($message): ?>
  <div class="alert alert-<?= e($messageType) ?> my-2"><?= e($message) ?></div><?php endif; ?>

<div class="card">
  <div class="card-header">
    <h3 class="card-title">Database</h3>
  </div>
  <div class="card-body">
    <div class="row">
      <div class="col-md-6"><strong>Driver:</strong> <?= e(strtoupper($dbDriver)) ?></div>
      <div class="col-md-6"><strong>Status:</strong> <?= e($dbStatus) ?></div>
    </div>
    <?php if ($dbDetails): ?>
      <div class="text-muted mt-2 small"><?= $dbDetails ?></div>
    <?php endif; ?>

    <?php if ($dbDriver === 'mysql'): ?>
      <div class="mt-3">
        <a href="?page=export_database&action=export_db&csrf=<?= e(csrf_token()) ?>" class="btn btn-success">
          <i class="fas fa-download"></i> Export Database
        </a>
        <p class="text-muted mt-2 small">Download a complete SQL backup of your current database.</p>
      </div>
    <?php endif; ?>
  </div>
</div>


<div class="card card-primary">
  <div class="card-header">
    <h3 class="card-title">Application Settings</h3>
  </div>
  <div class="card-body">
    <form method="post" style="max-width:720px;">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="save_settings">
      <div class="form-group row">
        <label class="col-sm-3 col-form-label">Software title</label>
        <div class="col-sm-9"><input class="form-control" name="app_title" value="<?= e($title) ?>" required></div>
      </div>
      <div class="form-group row">
        <label class="col-sm-3 col-form-label">Global currency</label>
        <div class="col-sm-4">
          <select class="form-control" name="currency">
            <?php foreach (["AED", "INR", "USD", "EUR", "GBP", "SAR"] as $c): ?>
              <option value="<?= e($c) ?>" <?= $c === $currency ? 'selected' : '' ?>><?= e($c) ?>
                (<?= currency_symbol($c) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="form-group"><button class="btn btn-primary" type="submit">Save</button></div>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <h3 class="card-title">Backup</h3>
  </div>
  <div class="card-body">
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="backup">
      <button class="btn btn-secondary" type="submit"><i class="fas fa-database"></i> Create Backup</button>
      <?php if ($recentBackup): ?>
        <a class="btn btn-link" href="?page=download_backup&file=<?= e($recentBackup) ?>">Download latest backup</a>
      <?php endif; ?>
    </form>
    <p class="text-muted mt-2 small">Backups are stored under data/backups and can be downloaded.</p>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <h3 class="card-title">SMTP Email</h3>
  </div>
  <div class="card-body">
    <?php
    $smtp = [
      'smtp_host' => get_setting($pdo, 'smtp_host', ''),
      'smtp_port' => get_setting($pdo, 'smtp_port', '587'),
      'smtp_user' => get_setting($pdo, 'smtp_user', ''),
      'smtp_pass' => get_setting($pdo, 'smtp_pass', ''),
      'smtp_secure' => get_setting($pdo, 'smtp_secure', 'tls'),
      'smtp_from_email' => get_setting($pdo, 'smtp_from_email', ''),
      'smtp_from_name' => get_setting($pdo, 'smtp_from_name', $title),
    ];
    if (($_POST['action'] ?? '') === 'save_smtp' && $_SERVER['REQUEST_METHOD'] === 'POST') {
      csrf_check();
      set_setting($pdo, 'smtp_host', trim($_POST['smtp_host'] ?? ''));
      set_setting($pdo, 'smtp_port', trim($_POST['smtp_port'] ?? '587'));
      set_setting($pdo, 'smtp_user', trim($_POST['smtp_user'] ?? ''));
      if (trim((string) ($_POST['smtp_pass'] ?? '')) !== '') {
        set_setting($pdo, 'smtp_pass', (string) $_POST['smtp_pass']);
      }
      set_setting($pdo, 'smtp_secure', trim($_POST['smtp_secure'] ?? 'tls'));
      set_setting($pdo, 'smtp_from_email', trim($_POST['smtp_from_email'] ?? ''));
      set_setting($pdo, 'smtp_from_name', trim($_POST['smtp_from_name'] ?? $title));
      log_activity($pdo, 'settings_update', "Updated SMTP settings", null, null, current_user());
      $message = $message ? ($message . ' • SMTP saved') : 'SMTP saved';
      foreach ($smtp as $k => $_) {
        $smtp[$k] = get_setting($pdo, $k, $smtp[$k]);
      }
    }
    ?>
    <form method="post" style="max-width:760px;">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="save_smtp">
      <div class="form-row">
        <div class="form-group col-md-6"><label>SMTP Host</label><input class="form-control" name="smtp_host"
            value="<?= e($smtp['smtp_host']) ?>" placeholder="smtp.example.com"></div>
        <div class="form-group col-md-2"><label>Port</label><input class="form-control" name="smtp_port"
            value="<?= e($smtp['smtp_port']) ?>" placeholder="587"></div>
        <div class="form-group col-md-4"><label>Encryption</label>
          <select class="form-control" name="smtp_secure">
            <?php foreach (['tls', 'ssl', ''] as $sec): ?>
              <option value="<?= e($sec) ?>" <?= ($smtp['smtp_secure'] === $sec) ? 'selected' : '' ?>>
                <?= $sec === '' ? 'None' : strtoupper($sec) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="form-row">
        <div class="form-group col-md-6"><label>Username</label><input class="form-control" name="smtp_user"
            value="<?= e($smtp['smtp_user']) ?>" placeholder="user@example.com"></div>
        <div class="form-group col-md-6"><label>Password</label><input class="form-control" type="password"
            name="smtp_pass" value="" placeholder="Leave blank to keep current"></div>
      </div>
      <div class="form-row">
        <div class="form-group col-md-6"><label>From Email</label><input class="form-control" name="smtp_from_email"
            value="<?= e($smtp['smtp_from_email']) ?>" placeholder="no-reply@example.com"></div>
        <div class="form-group col-md-6"><label>From Name</label><input class="form-control" name="smtp_from_name"
            value="<?= e($smtp['smtp_from_name']) ?>" placeholder="<?= e($title) ?>"></div>
      </div>
      <button class="btn btn-primary" type="submit">Save SMTP</button>
      <span class="text-muted small ml-2">Requires Composer dependency phpmailer/phpmailer.</span>
    </form>
  </div>
</div>

<!-- Reset All Data Card -->
<div class="card card-danger">
  <div class="card-header">
    <h3 class="card-title"><i class="fas fa-exclamation-triangle mr-1"></i> Danger Zone</h3>
  </div>
  <div class="card-body">
    <p class="mb-1"><strong>Reset All Data</strong> — permanently deletes all business records:</p>
    <ul class="small text-muted mb-3">
      <li>Leads &amp; customers</li>
      <li>Tasks, payments, daily reports</li>
      <li>Activity log, lead notes &amp; import history</li>
      <li>Upcoming reminders &amp; attendance</li>
      <li>All staff (replaced with one demo staff)</li>
    </ul>
    <p class="text-muted small mb-3">Superadmin account and app settings are <strong>not</strong> affected.</p>
    <button type="button" class="btn btn-danger" data-toggle="modal" data-target="#resetModal">
      <i class="fas fa-trash-alt mr-1"></i> Reset All Data
    </button>
  </div>
</div>

<!-- Reset Confirmation Modal -->
<div class="modal fade" id="resetModal" tabindex="-1" role="dialog" aria-labelledby="resetModalLabel" aria-hidden="true">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header bg-danger text-white">
        <h5 class="modal-title" id="resetModalLabel"><i class="fas fa-exclamation-triangle mr-1"></i> Confirm Data Reset</h5>
        <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="reset_all_data">
        <div class="modal-body">
          <div class="alert alert-danger">
            <strong>This action cannot be undone.</strong> All leads, customers, tasks, payments, activity history, and staff will be permanently deleted. A single demo staff account will be created.
          </div>
          <div class="form-group">
            <label for="confirm_text">Type <strong>RESET</strong> to confirm:</label>
            <input type="text" class="form-control" id="confirm_text" name="confirm_text"
              placeholder="RESET" autocomplete="off">
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-danger" id="resetSubmitBtn" disabled>
            <i class="fas fa-trash-alt mr-1"></i> Reset All Data
          </button>
        </div>
      </form>
    </div>
  </div>
</div>
<script>
  document.getElementById('confirm_text').addEventListener('input', function () {
    document.getElementById('resetSubmitBtn').disabled = this.value !== 'RESET';
  });
</script>

<?php render_footer();
