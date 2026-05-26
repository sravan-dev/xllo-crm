<?php
declare(strict_types=1);

function render_header(string $title = 'PIXMATE CRM'): void
{ ?>
  <!doctype html>
  <html lang="en">

  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(app_setting('app_title', 'PIXMATE CRM')) ?> — <?= e($title) ?></title>
    <link rel="icon" type="image/png" href="/favicon.png">
    <!-- AdminLTE & dependencies (CDN) -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@5.15.4/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@3.2/dist/css/adminlte.min.css">
    <!-- DataTables CSS (global, used in Leads) -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <style>
      .brand-text {
        font-weight: 600;
      }

      .content-header h1 {
        font-size: 1.4rem;
        margin: 0;
      }

      /* Sidebar theming (dark, soft borders, accent hover) */
      :root {
        --sb-bg: #0f1117;
        --sb-bg-2: #12151e;
        --sb-border: #1b2030;
        --sb-text: #cdd3df;
        --sb-muted: #8a90a6;
        --sb-accent: #6c63ff;
      }

      .main-sidebar {
        background: linear-gradient(180deg, var(--sb-bg), #0c0e13 80%);
      }

      .main-sidebar .brand-link {
        background: transparent;
        border-bottom: 1px solid var(--sb-border);
        color: #fff !important;
      }

      .main-sidebar .brand-link .brand-text {
        letter-spacing: .2px;
      }

      .sidebar {
        color: var(--sb-text);
      }

      .sidebar .user-panel {
        margin: 14px 12px;
        padding: 0;
      }

      .sidebar .workspace-card {
        background: var(--sb-bg-2);
        border: 1px solid var(--sb-border);
        border-radius: 10px;
        padding: 12px;
        width: 100%;
      }

      .sidebar .workspace-card .role-pill {
        display: inline-block;
        margin-top: 6px;
        padding: 2px 10px;
        border-radius: 999px;
        background: var(--sb-accent);
        color: #fff;
        font-size: .72rem;
        font-weight: 600;
      }

      .nav-sidebar>.nav-item>.nav-link {
        color: var(--sb-text);
        border-radius: 10px;
        margin: 2px 8px;
        padding: 9px 12px;
      }

      .nav-sidebar .nav-link i.nav-icon {
        color: var(--sb-muted);
      }

      .nav-sidebar>.nav-item>.nav-link:hover {
        background: color-mix(in hsl, var(--sb-accent) 10%, #0000);
        color: #fff;
      }

      .nav-sidebar>.nav-item>.nav-link:hover i.nav-icon {
        color: #fff;
      }

      .nav-sidebar>.nav-item>.nav-link.active {
        background: color-mix(in hsl, var(--sb-accent) 16%, #0000);
        border: 1px solid color-mix(in hsl, var(--sb-accent) 35%, #0000);
        color: #fff;
      }

      .nav-sidebar>.nav-item>.nav-link.active i.nav-icon {
        color: #fff;
      }

      .sidebar-dark-primary .nav-sidebar>.nav-item>.nav-link.active,
      .sidebar-light-primary .nav-sidebar>.nav-item>.nav-link.active {
        background-color: #67676c75;
        color: #ede4e4;
      }

      .main-footer {
        position: fixed;
        bottom: 0;
        left: 0;
        right: 0;
        background: var(--sb-bg-2);
        color: #fff;
        border-top: 1px solid var(--sb-border);
        z-index: 1030;
        padding: 8px 16px;
      }

      .main-footer a {
        color: #cfd3df;
      }

      .main-footer .db-status {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        margin-right: 12px;
      }

      .main-footer .db-dot {
        display: inline-block;
        width: 10px;
        height: 10px;
        border-radius: 50%;
        background: #dc3545;
        box-shadow: 0 0 0 2px rgba(0, 0, 0, .15) inset;
      }

      .main-footer .db-dot.ok {
        background: #28a745;
      }

      .content-wrapper {
        padding-bottom: 56px;
      }

      .main-header.navbar {
        background: var(--sb-bg-2);
        border-bottom: 1px solid var(--sb-border);
        color: #fff;
      }

      .main-header.navbar .nav-link {
        color: #e6e8ef !important;
      }

      .main-header.navbar .nav-link:hover {
        color: #fff !important;
      }

      .main-header.navbar .navbar-nav .nav-link i {
        color: #cfd3df;
      }

      .card-primary:not(.card-outline)>.card-header,
      .card-primary>.card-header {
        background: linear-gradient(180deg, #2c60fc, #0a0d15 95%) !important;
        color: #fff;
        border-bottom: 1px solid var(--sb-border);
      }

      .card.card-primary {
        border: 1px solid var(--sb-border);
      }

      .card.card-primary .card-title {
        color: #fff;
      }

      .btn-primary {
        background-color: #08017c !important;
        border-color: #08017c !important;
        color: #fff !important;
      }

      .btn-primary:hover,
      .btn-primary:focus,
      .btn-primary:active {
        background-color: #0601a0 !important;
        border-color: #0601a0 !important;
      }

      .main-footer strong {
        display: none !important;
      }

      /* Modal animations */
      .modal.fade .modal-dialog {
        transform: scale(0.8) translateY(-50px);
        opacity: 0;
        transition: transform 0.4s cubic-bezier(0.34, 1.56, 0.64, 1), opacity 0.4s ease-out;
      }

      .modal.show .modal-dialog {
        transform: scale(1) translateY(0);
        opacity: 1;
      }

      .modal.fade {
        transition: opacity 0.3s ease-out;
      }

      .modal .modal-content .form-group {
        animation: slideInUp 0.5s ease-out backwards;
      }

      @keyframes slideInUp {
        from {
          opacity: 0;
          transform: translateY(20px);
        }

        to {
          opacity: 1;
          transform: translateY(0);
        }
      }

      .modal .modal-header {
        animation: fadeInDown 0.4s ease-out;
      }

      @keyframes fadeInDown {
        from {
          opacity: 0;
          transform: translateY(-20px);
        }

        to {
          opacity: 1;
          transform: translateY(0);
        }
      }

      .modal .modal-footer {
        animation: fadeInUp 0.4s ease-out 0.3s backwards;
      }

      @keyframes fadeInUp {
        from {
          opacity: 0;
          transform: translateY(20px);
        }

        to {
          opacity: 1;
          transform: translateY(0);
        }
      }

      .modal .modal-body {
        animation: fadeIn 0.5s ease-out 0.2s backwards;
      }

      @keyframes fadeIn {
        from {
          opacity: 0;
        }

        to {
          opacity: 1;
        }
      }

      .modal.fade:not(.show) .modal-dialog {
        transform: scale(0.9) translateY(20px);
        opacity: 0;
        transition: transform 0.25s ease-in, opacity 0.25s ease-in;
      }
    </style>
  </head>
  <?php $authed = is_logged_in(); ?>

  <body class="hold-transition <?= $authed ? 'sidebar-mini' : 'login-page' ?>">
    <?php if ($authed):
      $u = current_user(); ?>
      <?php
      // Build notifications (task comments and upcoming deadlines)
      global $pdo;
      $notifications = [];
      try {
        if (!isset($pdo) || !($pdo instanceof PDO)) {
          throw new Exception('No DB');
        }
        // Recent task comments relevant to user
        if (in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist'])) {
          $stmt = $pdo->query('SELECT c.created_at, c.comment, t.title, p.full_name FROM task_comments c LEFT JOIN tasks t ON t.id = c.task_id LEFT JOIN profiles p ON p.id = c.created_by ORDER BY c.created_at DESC LIMIT 10');
          $comments = $stmt->fetchAll();
        } else {
          $stmt = $pdo->prepare('SELECT c.created_at, c.comment, t.title, p.full_name FROM task_comments c LEFT JOIN tasks t ON t.id = c.task_id LEFT JOIN profiles p ON p.id = c.created_by WHERE t.assigned_to = :id AND (c.created_by IS NULL OR c.created_by <> :me) ORDER BY c.created_at DESC LIMIT 10');
          $stmt->execute([':id' => $u['profile_id'] ?? '', ':me' => $u['profile_id'] ?? '']);
          $comments = $stmt->fetchAll();
        }
        // Recently assigned tasks (show only to staff)
        if (!in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist'])) {
          $qs = $pdo->prepare('SELECT title, created_at FROM tasks WHERE assigned_to = :id ORDER BY created_at DESC LIMIT 10');
          $qs->execute([':id' => $u['profile_id'] ?? '']);
          foreach ($qs->fetchAll() as $r) {
            $when = $r['created_at'] ?? '';
            $whenTxt = $when ? date('d/m H:i', strtotime($when)) : '';
            $text = 'New task assigned: ' . (string) $r['title'];
            $notifications[] = ['icon' => 'fas fa-tasks text-info', 'text' => $text, 'when' => $whenTxt, 'href' => '?page=tasks'];
          }
        }
        foreach ($comments as $row) {
          $when = $row['created_at'] ?? '';
          $whenTxt = $when ? date('d/m H:i', strtotime($when)) : '';
          $who = trim((string) ($row['full_name'] ?? 'Someone'));
          $title = (string) ($row['title'] ?? 'Task');
          $text = $who . ' commented on "' . $title . '"';
          $notifications[] = ['icon' => 'fas fa-comment-dots text-primary', 'text' => $text, 'when' => $whenTxt, 'href' => '?page=tasks'];
        }
        // Upcoming deadlines (next 24h)
        $now = new DateTime();
        $next = (clone $now)->modify('+1 day')->format('Y-m-d H:i:s');
        $nowStr = $now->format('Y-m-d H:i:s');
        if (in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist'])) {
          $q = $pdo->prepare('SELECT title, deadline FROM tasks WHERE deadline IS NOT NULL AND deadline >= :now AND deadline <= :next AND status NOT IN ("done","cancelled") ORDER BY deadline ASC LIMIT 10');
          $q->execute([':now' => $nowStr, ':next' => $next]);
        } else {
          $q = $pdo->prepare('SELECT title, deadline FROM tasks WHERE assigned_to = :id AND deadline IS NOT NULL AND deadline >= :now AND deadline <= :next AND status NOT IN ("done","cancelled") ORDER BY deadline ASC LIMIT 10');
          $q->execute([':id' => $u['profile_id'] ?? '', ':now' => $nowStr, ':next' => $next]);
        }
        foreach ($q->fetchAll() as $t) {
          $dl = $t['deadline'] ? date('d/m H:i', strtotime((string) $t['deadline'])) : '';
          $notifications[] = ['icon' => 'fas fa-hourglass-half text-warning', 'text' => 'Due soon: ' . (string) $t['title'], 'when' => $dl, 'href' => '?page=tasks'];
        }

        // Lead reminders (2 days before, 1 day before, and same day)
        try {
          $today = date('Y-m-d');
          $tomorrow = date('Y-m-d', strtotime('+1 day'));
          $twoDays = date('Y-m-d', strtotime('+2 days'));

          if (in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist'])) {
            $remSql = $pdo->prepare("SELECT r.*, l.first_name, l.last_name, l.phone 
              FROM lead_reminders r 
              LEFT JOIN leads l ON l.id = r.lead_id 
              WHERE r.is_completed = 0 
              AND r.reminder_date IN (:today, :tomorrow, :twodays)
              ORDER BY r.reminder_date ASC LIMIT 20");
            $remSql->execute([':today' => $today, ':tomorrow' => $tomorrow, ':twodays' => $twoDays]);
          } else {
            $remSql = $pdo->prepare("SELECT r.*, l.first_name, l.last_name, l.phone 
              FROM lead_reminders r 
              LEFT JOIN leads l ON l.id = r.lead_id 
              WHERE r.is_completed = 0 
              AND r.reminder_date IN (:today, :tomorrow, :twodays)
              AND (r.created_by = :uid OR l.assigned_to = :aid)
              ORDER BY r.reminder_date ASC LIMIT 20");
            $remSql->execute([':today' => $today, ':tomorrow' => $tomorrow, ':twodays' => $twoDays, ':uid' => $u['profile_id'] ?? '', ':aid' => $u['profile_id'] ?? '']);
          }

          foreach ($remSql->fetchAll() as $rem) {
            $leadName = trim(($rem['first_name'] ?? '') . ' ' . ($rem['last_name'] ?? '')) ?: ($rem['phone'] ?? 'Lead');
            $note = $rem['reminder_note'] ?? 'Call reminder';
            $remDate = $rem['reminder_date'];

            if ($remDate === $today) {
              $icon = 'fas fa-bell text-danger';
              $urgency = '📞 TODAY';
            } elseif ($remDate === $tomorrow) {
              $icon = 'fas fa-bell text-warning';
              $urgency = '⏰ Tomorrow';
            } else {
              $icon = 'fas fa-bell text-info';
              $urgency = '📅 In 2 days';
            }

            $text = $urgency . ': ' . $note . ' - ' . $leadName;
            $whenTxt = date('d/m', strtotime($remDate));
            $notifications[] = ['icon' => $icon, 'text' => $text, 'when' => $whenTxt, 'href' => '?page=leads'];
          }
        } catch (Throwable $e) { /* ignore if table missing */
        }

      } catch (Throwable $e) { /* ignore if tables missing */
      }
      $notifCount = min(99, count($notifications));
      ?>
      <div class="wrapper">
        <!-- Navbar -->
        <nav class="main-header navbar navbar-expand navbar-dark">
          <ul class="navbar-nav">
            <li class="nav-item">
              <a class="nav-link" data-widget="pushmenu" href="#" role="button"><i class="fas fa-bars"></i></a>
            </li>
          </ul>
          <ul class="navbar-nav ml-auto">
            <li class="nav-item">
              <span class="nav-link">
                <i class="fas fa-user-circle mr-1"></i>
                Hello, <strong><?= e($u['full_name'] ?: $u['email']) ?></strong>
              </span>
            </li>
            <li class="nav-item dropdown">
              <a class="nav-link" data-toggle="dropdown" href="#" title="Notifications">
                <i class="far fa-bell"></i>
                <?php if ($notifCount): ?><span
                    class="badge badge-warning navbar-badge"><?= e((string) $notifCount) ?></span><?php endif; ?>
              </a>
              <div class="dropdown-menu dropdown-menu-lg dropdown-menu-right" style="width: 500px; max-width: 90vw;">
                <span class="dropdown-header"><?= e($notifCount) ?> Updates</span>
                <div class="dropdown-divider"></div>
                <?php if ($notifications):
                  foreach ($notifications as $n): ?>
                    <a href="<?= e($n['href']) ?>" class="dropdown-item d-flex align-items-start py-2">
                      <div class="mr-auto pr-2" style="white-space: normal; line-height: 1.4;">
                        <i class="<?= e($n['icon']) ?> mr-2"></i><?= e($n['text']) ?>
                      </div>
                      <?php if (!empty($n['when'])): ?>
                        <span class="text-muted text-sm text-nowrap"><?= e($n['when']) ?></span>
                      <?php endif; ?>
                    </a>
                    <div class="dropdown-divider"></div>
                  <?php endforeach; else: ?>
                  <span class="dropdown-item text-muted">No updates</span>
                <?php endif; ?>
                <a href="?page=tasks" class="dropdown-item dropdown-footer">View all</a>
              </div>
            </li>
            <li class="nav-item"><a class="nav-link" href="?page=logout"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
          </ul>
        </nav>

        <!-- Main Sidebar Container -->
        <aside class="main-sidebar sidebar-dark-primary elevation-4">
          <a href="?page=dashboard" class="brand-link">
            &nbsp;&nbsp;&nbsp;&nbsp;<i class="fas fa-layer-group"></i>
            <span class="brand-text"><?= e(app_setting('app_title', 'PIXMATE CRM')) ?></span>
          </a>
          <div class="sidebar">
            <div class="user-panel mt-3 pb-3 mb-1 d-flex">
              <div class="workspace-card">
                <span class="role-pill">Hi, <?= e(ucfirst($u['role'])) ?></span>
              </div>
            </div>
            <nav class="mt-2">
              <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" role="menu" data-accordion="false">
                <li class="nav-item"><a href="?page=dashboard" class="nav-link"><i
                      class="nav-icon fas fa-tachometer-alt"></i>
                    <p>Dashboard</p>
                  </a></li>
                <li class="nav-item"><a href="?page=attendance" class="nav-link"><i
                      class="nav-icon fas fa-calendar-check"></i>
                    <p>Attendance</p>
                  </a></li>
                <li class="nav-item"><a href="?page=leads" class="nav-link"><i class="nav-icon fas fa-user-plus"></i>
                    <p>Leads</p>
                  </a></li>
                <li class="nav-item"><a href="?page=customers" class="nav-link"><i class="nav-icon fas fa-users"></i>
                    <p>Customers</p>
                  </a></li>
                <li class="nav-item"><a href="?page=sales_report" class="nav-link"><i class="nav-icon fas fa-chart-bar"></i>
                    <p>Sales Report</p>
                  </a></li>
                <li class="nav-item"><a href="?page=monthly_customers" class="nav-link"><i class="nav-icon fas fa-user-clock"></i>
                    <p>Monthly Customers</p>
                  </a></li>
                <li class="nav-item"><a href="?page=payments" class="nav-link"><i class="nav-icon fas fa-credit-card"></i>
                    <p>Payments</p>
                  </a></li>
                <?php if (in_array($u['role'], ['superadmin', 'it specialist'])): ?>
                <li class="nav-item"><a href="?page=purchase_bills" class="nav-link"><i class="nav-icon fas fa-file-invoice"></i>
                    <p>Purchase Bills</p>
                  </a></li>
                <li class="nav-item"><a href="?page=expense_bills" class="nav-link"><i class="nav-icon fas fa-receipt"></i>
                    <p>Expense Bills</p>
                  </a></li>
                <?php endif; ?>
                <li class="nav-item"><a href="?page=account_closing" class="nav-link"><i class="nav-icon fas fa-calculator"></i>
                    <p>Account Closing</p>
                  </a></li>
                <li class="nav-item"><a href="?page=daily_reports" class="nav-link"><i
                      class="nav-icon fas fa-clipboard-list"></i>
                    <p>Daily Reports</p>
                  </a></li>
                <li class="nav-item"><a href="?page=tasks" class="nav-link"><i class="nav-icon fas fa-tasks"></i>
                    <p>Tasks</p>
                  </a></li>
                <li class="nav-item"><a href="?page=salary" class="nav-link"><i class="nav-icon fas fa-money-bill-wave"></i>
                    <p>Salary &amp; Incentives</p>
                  </a></li>
                <li class="nav-item"><a href="?page=targets" class="nav-link"><i class="nav-icon fas fa-bullseye"></i>
                    <p>Targets</p>
                  </a></li>
                <?php if (in_array($u['role'], ['superadmin', 'it specialist'])): ?>
                  <li class="nav-item"><a href="?page=address_types" class="nav-link"><i class="nav-icon fas fa-map-marker-alt"></i>
                      <p>Address Types</p>
                    </a></li>
                  <li class="nav-item"><a href="?page=sales_types" class="nav-link"><i class="nav-icon fas fa-tags"></i>
                      <p>Sales Types</p>
                    </a></li>
                  <li class="nav-item"><a href="?page=users" class="nav-link"><i class="nav-icon fas fa-user-cog"></i>
                      <p>Staff</p>
                    </a></li>
                  <li class="nav-item"><a href="?page=roles" class="nav-link"><i class="nav-icon fas fa-id-badge"></i>
                      <p>Roles</p>
                    </a></li>
                  <li class="nav-item"><a href="?page=activity_history" class="nav-link"><i
                        class="nav-icon fas fa-history"></i>
                      <p>Activity History</p>
                    </a></li>
                  <li class="nav-item"><a href="?page=settings" class="nav-link"><i class="nav-icon fas fa-cog"></i>
                      <p>Settings</p>
                    </a></li>
                <?php endif; ?>
                <li class="nav-item"><a href="#" class="nav-link" data-toggle="modal" data-target="#supportModal"><i
                      class="nav-icon fas fa-life-ring"></i>
                    <p>Support</p>
                  </a></li>
                <li class="nav-item mt-2"><a href="?page=logout" class="nav-link text-danger"><i
                      class="nav-icon fas fa-sign-out-alt"></i>
                    <p>Sign out</p>
                  </a></li>
              </ul>
            </nav>
          </div>
        </aside>

        <!-- Content Wrapper. Contains page content -->
        <div class="content-wrapper">
          <div class="content-header">
            <div class="container-fluid">
              <div class="row mb-2">
                <div class="col-sm-6">
                  <h1 class="m-0"><?= e($title) ?></h1>
                </div>
              </div>
            </div>
          </div>
          <section class="content">
            <div class="container-fluid">
            <?php else: ?>
              <!-- Minimal container for unauthenticated pages (e.g., login) -->
              <div class="container" style="max-width:540px; margin-top:48px;">
                <div class="card card-outline card-primary">
                  <div class="card-body">
                  <?php endif; ?>
                <?php }

function render_footer(): void
{ ?>
                  <?php if (is_logged_in()): ?>
                  </div>
          </section>
        </div>
        <?php
        // DB status and uptime (MySQL only) for footer
        $dbOk = false;
        $uptimeTxt = 'n/a';
        $drv = '';
        try {
          if (isset($pdo) && $pdo instanceof PDO) {
            $pdo->query('SELECT 1');
            $dbOk = true;
            $drv = strtoupper(db_driver_name($pdo));
            if ($drv === 'MYSQL') {
              try {
                $row = $pdo->query("SHOW GLOBAL STATUS LIKE 'Uptime'")->fetch();
                $secs = (int) ($row['Value'] ?? $row['VARIABLE_VALUE'] ?? 0);
                if ($secs > 0) {
                  $d = intdiv($secs, 86400);
                  $secs %= 86400;
                  $h = intdiv($secs, 3600);
                  $secs %= 3600;
                  $m = intdiv($secs, 60);
                  $parts = [];
                  if ($d)
                    $parts[] = $d . 'd';
                  if ($h || $d)
                    $parts[] = $h . 'h';
                  $parts[] = $m . 'm';
                  $uptimeTxt = implode(' ', $parts);
                }
              } catch (Throwable $e2) { /* ignore */
              }
            }
          }
        } catch (Throwable $e) {
          $dbOk = false;
        }
        ?>
        <footer class="main-footer small">
          <div class="db-status">
            <span class="db-dot <?= $dbOk ? 'ok' : '' ?>"></span>
            <span><?= e($drv ?: 'DB') ?></span>
          </div>
          <div class="float-right d-none d-sm-inline">
            v0.1<sup>Beta</sup>
          </div>
          <strong></strong>
        </footer>
      </div>
    <?php else: ?>
      </div>
      </div>
      </div>
    <?php endif; ?>

    <!-- Support Modal -->
    <?php if (is_logged_in()): ?>
      <?php $supportUser = current_user(); ?>
      <div class="modal fade" id="supportModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
          <div class="modal-content">
            <form id="supportForm">
              <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-life-ring mr-2"></i>Contact Support</h5>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
              </div>
              <div class="modal-body">
                <div class="alert alert-info">
                  <i class="fas fa-info-circle mr-2"></i>Need help? Send us a message and we'll get back to you as soon as
                  possible.
                </div>
                <div id="supportMessage" class="alert" style="display:none;"></div>
                <div class="form-group">
                  <label>Your Name</label>
                  <input type="text" class="form-control" name="name"
                    value="<?= e($supportUser['full_name'] ?: $supportUser['email']) ?>" readonly>
                </div>
                <div class="form-group">
                  <label>Subject <span class="text-danger">*</span></label>
                  <input type="text" class="form-control" name="subject" required
                    placeholder="Brief description of your issue">
                </div>
                <div class="form-group">
                  <label>Message <span class="text-danger">*</span></label>
                  <textarea class="form-control" name="message" rows="5" required
                    placeholder="Please describe your issue or question in detail..."></textarea>
                </div>
              </div>
              <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="supportSubmitBtn">
                  <i class="fas fa-paper-plane mr-1"></i>Send Message
                </button>
              </div>
            </form>
          </div>
        </div>
      </div>
    <?php endif; ?>

    <!-- Core JS (jQuery first, then dependencies) -->
    <script src="https://cdn.jsdelivr.net/npm/jquery@3.6.4/dist/jquery.min.js"></script>
    <!-- DataTables JS (after jQuery) -->
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/admin-lte@3.2/dist/js/adminlte.min.js"></script>
    <script>
      // Highlight active sidebar link based on current page
      $(document).ready(function () {
        // Get current page and parameters
        const urlParams = new URLSearchParams(window.location.search);
        const currentPage = urlParams.get('page') || 'dashboard';
        const showArchived = urlParams.get('show_archived');

        // Remove active class from all nav links
        $('.nav-sidebar .nav-link').removeClass('active');

        // Add active class to current page link
        // We construct a specific selector to differentiate Leads vs Archives
        let selector = '.nav-sidebar .nav-link[href*="page=' + currentPage + '"]';
        
        if (currentPage === 'leads') {
          if (showArchived === '1') {
            selector += '[href*="show_archived=1"]';
          } else {
            // For main leads, ensure we don't select the archived link
            // Use :not to exclude the one that has show_archived=1
            selector += ':not([href*="show_archived=1"])';
          }
        }

        $(selector).addClass('active');
      });

      // Support form AJAX submission
      $('#supportForm').on('submit', function (e) {
        e.preventDefault();

        var submitBtn = $('#supportSubmitBtn');
        var messageDiv = $('#supportMessage');
        var formData = $(this).serialize();

        // Disable submit button
        submitBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i>Sending...');
        messageDiv.hide();

        $.ajax({
          url: '?page=support_send',
          type: 'POST',
          data: formData,
          dataType: 'json',
          success: function (response) {
            if (response.success) {
              messageDiv.removeClass('alert-danger').addClass('alert-success')
                .html('<i class="fas fa-check-circle mr-2"></i>' + response.message)
                .show();
              // Clear form fields except name
              $('#supportForm')[0].reset();
              $('input[name="name"]').val('<?= e($supportUser['full_name'] ?: $supportUser['email']) ?>');

              // Auto-close modal after 2 seconds
              setTimeout(function () {
                $('#supportModal').modal('hide');
                messageDiv.hide();
              }, 2000);
            } else {
              messageDiv.removeClass('alert-success').addClass('alert-danger')
                .html('<i class="fas fa-exclamation-circle mr-2"></i>' + (response.message || 'Failed to send message'))
                .show();
            }
          },
          error: function () {
            messageDiv.removeClass('alert-success').addClass('alert-danger')
              .html('<i class="fas fa-exclamation-circle mr-2"></i>An error occurred. Please try again.')
              .show();
          },
          complete: function () {
            submitBtn.prop('disabled', false).html('<i class="fas fa-paper-plane mr-1"></i>Send Message');
          }
        });
      });
    </script>
  </body>

  </html>
<?php }
