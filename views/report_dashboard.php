<?php
declare(strict_types=1);
require_once __DIR__ . '/_layout.php';

$u = current_user();
$reportId = $_GET['id'] ?? '';
$jsAlert = null;
$report = null;

// Handle navigation by Staff ID + Date
if (!$reportId && !empty($_GET['staff_id']) && !empty($_GET['date'])) {
    $stmt = $pdo->prepare('SELECT id FROM daily_reports WHERE staff_id = :sid AND report_date = :date');
    $stmt->execute([':sid' => $_GET['staff_id'], ':date' => $_GET['date']]);
    $found = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($found) {
        $reportId = $found['id'];
    } else {
        // No report found
        $jsAlert = 'No report found for selected date.';
        // Create dummy report for display
        $staffId = $_GET['staff_id'];
        $date = $_GET['date'];

        // Fetch staff name
        $stmt = $pdo->prepare('SELECT full_name, email, role FROM profiles WHERE id = :id');
        $stmt->execute([':id' => $staffId]);
        $staff = $stmt->fetch(PDO::FETCH_ASSOC);
        $staffName = $staff ? ($staff['full_name'] ?: $staff['email']) : 'Unknown';

        $report = [
            'id' => '',
            'report_date' => $date,
            'staff_id' => $staffId,
            'staff_name' => $staffName,
            'created_at' => date('Y-m-d H:i:s'), // Just for display
            'updated_at' => null,
            'calls_made' => 0,
            'calls_answered' => 0,
            'calls_unattended' => 0,
            'interested_clients' => 0,
            'not_interested_clients' => 0,
            'followups_scheduled' => 0,
            'applications_collected' => 0,
            'documents_collected' => 0,
            'new_leads_generated' => '',
            'payments_received' => '',
            'mode_of_payment' => '',
            'issues_faced' => '',
            'remarks' => ''
        ];
    }
}

if ($reportId) {
    // Fetch the report
    $stmt = $pdo->prepare('SELECT * FROM daily_reports WHERE id = :id');
    $stmt->execute([':id' => $reportId]);
    $report = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$report) {
        header('Location: ?page=daily_reports');
        exit;
    }
} elseif ($report === null) {
    header('Location: ?page=daily_reports');
    exit;
}

// Permission check: staff can only view their own reports (unless it's a dummy report for themselves)
if (($u['role'] ?? 'staff') !== 'superadmin') {
    // If real report, check ownership
    if ($reportId) {
        $staffCheck = $pdo->prepare('SELECT COUNT(1) as c FROM daily_reports WHERE id = :id AND COALESCE(staff_id, created_by) = :aid');
        $staffCheck->execute([':id' => $reportId, ':aid' => $u['profile_id']]);
        if ((int) ($staffCheck->fetch()['c'] ?? 0) === 0) {
            header('Location: ?page=daily_reports');
            exit;
        }
    } else {
        // If dummy report, check if it matches their ID
        if ($report['staff_id'] !== $u['profile_id']) {
            header('Location: ?page=daily_reports');
            exit;
        }
    }
}

// Get staff profile info (if not already fetched for dummy)
$staffProfile = null;
if (!empty($report['staff_id'])) {
    $staffStmt = $pdo->prepare('SELECT * FROM profiles WHERE id = :id');
    $staffStmt->execute([':id' => $report['staff_id']]);
    $staffProfile = $staffStmt->fetch(PDO::FETCH_ASSOC);
}

// Calculate metrics
$totalCalls = (int) ($report['calls_made'] ?? 0);
$answered = (int) ($report['calls_answered'] ?? 0);
$unattended = (int) ($report['calls_unattended'] ?? 0);
$interested = (int) ($report['interested_clients'] ?? 0);
$notInterested = (int) ($report['not_interested_clients'] ?? 0);
$followups = (int) ($report['followups_scheduled'] ?? 0);
$applications = (int) ($report['applications_collected'] ?? 0);
$documents = (int) ($report['documents_collected'] ?? 0);

// Calculate percentages
$answerRate = $totalCalls > 0 ? round(($answered / $totalCalls) * 100, 1) : 0;
$interestRate = $answered > 0 ? round(($interested / $answered) * 100, 1) : 0;
$conversionRate = $interested > 0 ? round(($applications / $interested) * 100, 1) : 0;

render_header('Daily Report Dashboard');
?>

<style>
    .stat-card {
        border-radius: 12px;
        padding: 24px;
        margin-bottom: 24px;
        box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        transition: transform 0.2s;
        position: relative;
        overflow: hidden;
        height: 100%;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }

    .stat-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 8px 15px rgba(0, 0, 0, 0.15);
    }

    .stat-number {
        font-size: 2.8rem;
        font-weight: 700;
        margin: 5px 0;
        line-height: 1.2;
        color: #fff;
    }

    .stat-label {
        font-size: 0.85rem;
        color: rgba(255, 255, 255, 0.8);
        text-transform: uppercase;
        letter-spacing: 1px;
        font-weight: 600;
    }

    .stat-icon {
        position: absolute;
        right: 20px;
        top: 20px;
        font-size: 2.5rem;
        opacity: 0.2;
        color: #fff;
    }

    .stat-card small {
        color: rgba(255, 255, 255, 0.9);
        font-weight: 500;
        font-size: 0.9rem;
        margin-top: auto;
    }

    .progress-custom {
        height: 25px;
        border-radius: 10px;
        font-size: 0.9rem;
    }

    .info-row {
        padding: 12px 0;
        border-bottom: 1px solid #dee2e6;
    }

    .info-row:last-child {
        border-bottom: none;
    }

    .info-label {
        font-weight: 600;
        color: #495057;
    }

    .info-value {
        color: #212529;
    }
</style>

<div class="mb-3">
    <a href="?page=daily_reports" class="btn btn-outline-secondary">
        <i class="fas fa-arrow-left"></i> Back to Reports
    </a>
</div>

<!-- Header Card -->
<div class="card card-primary mb-4">
    <div class="card-header">
        <h3 class="card-title mb-0">
            <i class="fas fa-chart-line mr-2"></i>
            Daily Report - <?= e($report['report_date']) ?>
        </h3>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-6">
                <div class="info-row">
                    <span class="info-label">Staff Name:</span>
                    <span class="info-value ml-2"><?= e($report['staff_name'] ?: '-') ?></span>
                </div>
                <?php if ($staffProfile): ?>
                    <div class="info-row">
                        <span class="info-label">Email:</span>
                        <span class="info-value ml-2"><?= e($staffProfile['email'] ?? '-') ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Role:</span>
                        <span class="info-value ml-2">
                            <span class="badge badge-info"><?= e(ucfirst($staffProfile['role'] ?? 'staff')) ?></span>
                        </span>
                    </div>
                <?php endif; ?>
            </div>
            <div class="col-md-6">
                <div class="info-row d-flex align-items-center">
                    <span class="info-label">Report Date:</span>
                    <input type="date" class="form-control d-inline-block w-auto ml-2" id="dashboardDate"
                        value="<?= e(substr($report['report_date'], 0, 10)) ?>">
                </div>
                <div class="info-row">
                    <span class="info-label">Created:</span>
                    <span
                        class="info-value ml-2"><?= e(date('M j, Y g:i A', strtotime($report['created_at']))) ?></span>
                </div>
                <?php if (!empty($report['updated_at']) && $report['updated_at'] !== $report['created_at']): ?>
                    <div class="info-row">
                        <span class="info-label">Last Updated:</span>
                        <span
                            class="info-value ml-2"><?= e(date('M j, Y g:i A', strtotime($report['updated_at']))) ?></span>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Key Metrics -->
<div class="row">
    <!-- Total Calls -->
    <div class="col-lg-3 col-md-6">
        <div class="stat-card bg-primary">
            <i class="fas fa-phone stat-icon"></i>
            <div class="stat-label">Total Calls</div>
            <div class="stat-number"><?= e($totalCalls) ?></div>
        </div>
    </div>

    <!-- Answered -->
    <div class="col-lg-3 col-md-6">
        <div class="stat-card bg-success">
            <i class="fas fa-phone-volume stat-icon"></i>
            <div class="stat-label">Answered</div>
            <div class="stat-number"><?= e($answered) ?></div>
            <small><?= e($answerRate) ?>% answer rate</small>
        </div>
    </div>

    <!-- Interested -->
    <div class="col-lg-3 col-md-6">
        <div class="stat-card bg-info">
            <i class="fas fa-star stat-icon"></i>
            <div class="stat-label">Interested</div>
            <div class="stat-number"><?= e($interested) ?></div>
            <small><?= e($interestRate) ?>% of answered</small>
        </div>
    </div>

    <!-- Applications -->
    <div class="col-lg-3 col-md-6">
        <div class="stat-card bg-warning">
            <i class="fas fa-file-alt stat-icon"></i>
            <div class="stat-label">Applications</div>
            <div class="stat-number"><?= e($applications) ?></div>
            <small><?= e($conversionRate) ?>% conversion</small>
        </div>
    </div>
</div>





<!-- Interested Leads Table -->
<div class="row mt-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header bg-info text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <h3 class="card-title mb-0"><i class="fas fa-star mr-2"></i>Interested Leads</h3>
                    <button class="btn btn-sm btn-light text-info font-weight-bold" id="btnExportInterested">
                        <i class="fas fa-file-excel mr-1"></i> Export XLS
                    </button>
                </div>
            </div>
            <div class="card-body p-0">
                <table id="interestedLeadsTable" class="table table-striped table-hover mb-0" style="width:100%">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Date</th>
                            <th>Campaign</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Remarks -->
<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-comment-dots mr-2"></i>Remarks / Action Required</h3>
            </div>
            <div class="card-body">
                <?php if (!empty($report['remarks'])): ?>
                    <div style="white-space: pre-line; word-break: break-word; padding: 15px; background: #f8f9fa; border-radius: 5px;">
                        <?= e($report['remarks']) ?>
                    </div>
                <?php else: ?>
                    <p class="text-muted mb-0">No remarks provided.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Performance Summary -->
<div class="card">
    <div class="card-header bg-dark text-white">
        <h3 class="card-title mb-0"><i class="fas fa-chart-bar mr-2"></i>Performance Summary</h3>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-3 text-center border-right">
                <h4 class="text-primary"><?= e($answerRate) ?>%</h4>
                <p class="text-muted mb-0">Answer Rate</p>
                <small class="text-muted"><?= e($answered) ?> / <?= e($totalCalls) ?> calls</small>
            </div>
            <div class="col-md-3 text-center border-right">
                <h4 class="text-info"><?= e($interestRate) ?>%</h4>
                <p class="text-muted mb-0">Interest Rate</p>
                <small class="text-muted"><?= e($interested) ?> / <?= e($answered) ?> answered</small>
            </div>
            <div class="col-md-3 text-center border-right">
                <h4 class="text-warning"><?= e($conversionRate) ?>%</h4>
                <p class="text-muted mb-0">Conversion Rate</p>
                <small class="text-muted"><?= e($applications) ?> / <?= e($interested) ?> interested</small>
            </div>
            <div class="col-md-3 text-center">
                <h4 class="text-success"><?= e($followups) ?></h4>
                <p class="text-muted mb-0">Follow-ups</p>
                <small class="text-muted">Scheduled for later</small>
            </div>
        </div>
    </div>
</div>

<!-- Container for Modals (injected via AJAX) -->
<div id="lead-modals-container"></div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const dateInput = document.getElementById('dashboardDate');
        if (dateInput) {
            dateInput.addEventListener('change', function () {
                const date = this.value;
                const staffId = '<?= e($report['staff_id'] ?? '') ?>';
                if (date && staffId) {
                    window.location.href = `?page=report_dashboard&staff_id=${staffId}&date=${date}`;
                }
            });
        }

        <?php if ($jsAlert): ?>
            alert('<?= e($jsAlert) ?>');
        <?php endif; ?>

        // Initialize DataTables for Interested Leads
        if (jQuery && jQuery.fn.DataTable && document.getElementById('interestedLeadsTable')) {
            var dt = jQuery('#interestedLeadsTable').DataTable({
                stateSave: true,
                processing: true,
                serverSide: true,
                ajax: {
                    url: '?page=leads_data',
                    type: 'GET',
                    data: function(d) {
                        d.status = 'interested';
                        d.assigned_to = '<?= e($report['staff_id'] ?? '') ?>';
                    }
                },
                pageLength: 10,
                lengthMenu: [[10, 25, 50], [10, 25, 50]],
                order: [[1, 'desc']], // Sort by Date desc
                columns: [
                    { data: 1, name: 'l.first_name' }, // Name
                    { data: 2, name: 'l.created_at' }, // Date
                    { data: 3, name: 'c.name' },       // Campaign
                    { data: 6, name: 'l.status' },     // Status (index 6 in leads_data mapping is status cell)
                    { data: 7, orderable: false }      // Actions
                ],
                columnDefs: [
                    { targets: 0, render: function(data, type, row) { return row[1]; } },
                    { targets: 1, render: function(data, type, row) { return row[2]; } },
                    { targets: 2, render: function(data, type, row) { return row[3]; } },
                    { targets: 3, render: function(data, type, row) { return row[6]; } },
                    { targets: 4, render: function(data, type, row) { return row[7]; } }
                ],
                language: { emptyTable: 'No interested leads found for this staff member.' },
                autoWidth: false,
                responsive: true
            });

            // Handle modals HTML injection
            dt.on('xhr', function (e, settings, json) {
                var container = document.getElementById('lead-modals-container');
                if (container && json && typeof json.modals_html === 'string') {
                    container.innerHTML = json.modals_html;
                }
            });
        }
        
        // Export Interested Leads
        var btnExp = document.getElementById('btnExportInterested');
        if (btnExp) {
            btnExp.addEventListener('click', function() {
                var staffId = '<?= e($report['staff_id'] ?? '') ?>';
                if (!staffId) return;
                var url = '?page=leads&action=export_xls&status=interested&assigned_to=' + encodeURIComponent(staffId);
                // Optional: add date filters if needed, but "Interested" implies all current active ones usually
                // var date = '<?= e($report['report_date'] ?? '') ?>';
                // if (date) { url += '&date_from=' + date + '&date_to=' + date; }
                
                window.location.href = url;
            });
        }
    });

    // Scripts for Lead Actions (Notes, Edit, Reminder, etc.)
    (function() {
         // AJAX submit for lead notes
        document.addEventListener('submit', function (e) {
            var form = e.target;
            if (!form || !form.classList || !form.classList.contains('lead-notes-form')) return;
            e.preventDefault();
            var submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn) submitBtn.disabled = true;
            var fd = new FormData(form);
            fetch('?page=leads', { // Post to leads page handler
                method: 'POST',
                body: fd,
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            }).then(r => r.json()).then(json => {
                if (submitBtn) submitBtn.disabled = false;
                if (!json.success) { alert(json.message || 'Failed'); return; }
                
                // Update UI (insert new note)
                var container = form.querySelector('.lead-notes-followups');
                if (container && json.note) {
                    var emptyMsg = container.querySelector('.text-muted.small');
                    if (emptyMsg) emptyMsg.remove();
                    var list = container.querySelector('ul.list-group');
                    if (!list) {
                        list = document.createElement('ul');
                        list.className = 'list-group';
                        container.appendChild(list);
                    }
                    var li = document.createElement('li');
                    li.className = 'list-group-item d-flex justify-content-between align-items-start';
                    li.innerHTML = '<div><div class="small text-muted">' + (json.note.created_at || '') + (json.note.author ? ' · ' + json.note.author : '') + '</div><div>' + (json.note.note || '') + '</div></div>';
                    list.insertBefore(li, list.firstChild);
                }
                var textarea = form.querySelector('textarea[name="note"]');
                if (textarea) textarea.value = '';
            }).catch(e => {
                if (submitBtn) submitBtn.disabled = false;
                alert('Error submitting note');
            });
        });

        // AJAX submit for lead edit
        document.addEventListener('submit', function (e) {
            var form = e.target;
            if (!form || !form.classList || !form.classList.contains('lead-edit-form')) return;
            e.preventDefault();
            var submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn) submitBtn.disabled = true;
            var fd = new FormData(form);
            fetch('?page=leads', {
                method: 'POST',
                body: fd,
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            }).then(r => r.json()).then(json => {
                if (submitBtn) submitBtn.disabled = false;
                if (!json.success) { alert(json.message || 'Failed'); return; }
                
                // Close modal
                var modal = form.closest('.modal');
                if (modal && window.jQuery) jQuery(modal).modal('hide');
                
                // Reload table
                if (window.jQuery && jQuery.fn.DataTable) {
                    jQuery('#interestedLeadsTable').DataTable().ajax.reload(null, false);
                } else {
                    window.location.reload();
                }
            }).catch(e => {
                if (submitBtn) submitBtn.disabled = false;
                alert('Error updating lead');
            });
        });

        // AJAX submit for lead reminder
        document.addEventListener('submit', function (e) {
            var form = e.target;
            if (!form || !form.classList || !form.classList.contains('lead-reminder-form')) return;
            e.preventDefault();
            var submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn) submitBtn.disabled = true;
            var fd = new FormData(form);
            fetch('?page=leads', {
                method: 'POST',
                body: fd,
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            }).then(r => r.json()).then(json => {
                if (submitBtn) submitBtn.disabled = false;
                if (json.message) alert(json.message);
                if (json.success) {
                    var modal = form.closest('.modal');
                    if (modal && window.jQuery) jQuery(modal).modal('hide');
                    form.reset();
                }
            }).catch(e => {
                if (submitBtn) submitBtn.disabled = false;
                alert('Error setting reminder');
            });
        });

        // GENERIC HANDLER for other Lead Actions (Convert, Delete, Status Change)
        // These forms come from leads_data.php and lack specific classes but have hidden 'action' inputs.
        // We capture them and send the request to ?page=leads
        document.addEventListener('submit', function(e) {
            var form = e.target;
            // Check if it's one of our handled forms already
            if (form.classList.contains('lead-notes-form') || 
                form.classList.contains('lead-edit-form') || 
                form.classList.contains('lead-reminder-form') ||
                form.id === 'supportForm') return;

            // Check if it has an action input related to leads
            var actionInput = form.querySelector('input[name="action"]');
            var validActions = ['status', 'convert', 'delete', 'update'];
            
            if (actionInput && validActions.includes(actionInput.value)) {
                e.preventDefault();
                var submitBtn = form.querySelector('button[type="submit"]');
                // For status change dropdown, there might not be a submit button if triggered by onchange
                
                if (submitBtn) submitBtn.disabled = true;
                
                var fd = new FormData(form);
                
                fetch('?page=leads', {
                    method: 'POST',
                    body: fd,
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                })
                .then(r => {
                    // Start of response handling
                    // If it's a redirect (like Convert sometimes does), we might get HTML back if not JSON
                    const contentType = r.headers.get("content-type");
                    if (contentType && contentType.indexOf("application/json") !== -1) {
                        return r.json().then(json => {
                             if (submitBtn) submitBtn.disabled = false;
                             if (!json.success && json.message) { alert(json.message); return; }
                             
                             // Success
                             if (json.message) alert(json.message);
                             
                             // Close modal if exists (for Delete)
                             var modal = form.closest('.modal');
                             if (modal && window.jQuery) jQuery(modal).modal('hide');

                             // Reload Table
                             if (window.jQuery && jQuery.fn.DataTable) {
                                jQuery('#interestedLeadsTable').DataTable().ajax.reload(null, false);
                             } else {
                                window.location.reload();
                             }
                        });
                    } else {
                        // Likely a successful action that didn't return JSON (legacy backend)
                        // or a redirect. Just reload to be safe.
                         if (submitBtn) submitBtn.disabled = false;
                         if (window.jQuery && jQuery.fn.DataTable) {
                            jQuery('#interestedLeadsTable').DataTable().ajax.reload(null, false);
                         } else {
                            window.location.reload();
                         }
                         // Close modal if exists
                         var modal = form.closest('.modal');
                         if (modal && window.jQuery) jQuery(modal).modal('hide');
                    }
                })
                .catch(err => {
                    if (submitBtn) submitBtn.disabled = false;
                    console.error(err);
                    alert('Action failed or returned unexpected response');
                });
            }
        });

    })();

</script>

<?php render_footer(); ?>