<?php
declare(strict_types=1);
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../src/activity_logger.php';

$u = current_user();

// Only superadmin and it specialist can access this page
if (!in_array(($u['role'] ?? 'staff'), ['superadmin', 'it specialist'])) {
    header('Location: ?page=dashboard');
    exit;
}

$message = '';

// Handle delete activity (IT Specialist only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_activity') {
    csrf_check();

    // Only IT Specialist can delete activities
    if (($u['role'] ?? 'staff') !== 'it specialist') {
        $message = 'Only IT Specialist can delete activity records';
    } else {
        $activityId = $_POST['activity_id'] ?? '';
        $activityType = $_POST['activity_type'] ?? 'activity_log'; // activity_log or lead_status_history

        if ($activityId) {
            try {
                if ($activityType === 'lead_status_history') {
                    $pdo->prepare('DELETE FROM lead_status_history WHERE id = :id')->execute([':id' => $activityId]);
                } else {
                    $pdo->prepare('DELETE FROM activity_log WHERE id = :id')->execute([':id' => $activityId]);
                }
                $message = 'Activity deleted successfully';
            } catch (Throwable $e) {
                $message = 'Error deleting activity: ' . $e->getMessage();
            }
        }
    }
}

// Get filter parameters
$filterUser = $_GET['user_id'] ?? '';
$filterType = $_GET['action_type'] ?? '';
$filterDateFrom = $_GET['date_from'] ?? '';
$filterDateTo = $_GET['date_to'] ?? '';
$page = max(1, (int) ($_GET['p'] ?? 1));
$perPage = 50;
$offset = ($page - 1) * $perPage;

// Build WHERE clause for activity_log
$whereAL = [];
$whereLSH = [];
$paramsAL = [];
$paramsLSH = [];

if ($filterUser) {
    $whereAL[] = 'al.user_id = :user_id';
    $whereLSH[] = 'lsh.changed_by = :user_id_lsh';
    $paramsAL[':user_id'] = $filterUser;
    $paramsLSH[':user_id_lsh'] = $filterUser;
}

if ($filterType) {
    $whereAL[] = 'al.action_type = :action_type';
    $paramsAL[':action_type'] = $filterType;
    // For lead_status_history, only include if filtering for 'lead_status_change'
    if ($filterType !== 'lead_status_change') {
        // If filtering for a different action type, exclude lead_status_history entirely
        $whereLSH[] = '1=0'; // This will exclude all lead_status_history records
    }
}

if ($filterDateFrom) {
    $whereAL[] = 'DATE(al.created_at) >= :date_from';
    $whereLSH[] = 'DATE(lsh.changed_at) >= :date_from_lsh';
    $paramsAL[':date_from'] = $filterDateFrom;
    $paramsLSH[':date_from_lsh'] = $filterDateFrom;
}

if ($filterDateTo) {
    $whereAL[] = 'DATE(al.created_at) <= :date_to';
    $whereLSH[] = 'DATE(lsh.changed_at) <= :date_to_lsh';
    $paramsAL[':date_to'] = $filterDateTo;
    $paramsLSH[':date_to_lsh'] = $filterDateTo;
}

$whereSqlAL = $whereAL ? ' WHERE ' . implode(' AND ', $whereAL) : '';
$whereSqlLSH = $whereLSH ? ' WHERE ' . implode(' AND ', $whereLSH) : '';

// Combine parameters for the UNION query
$paramsCount = array_merge($paramsAL, $paramsLSH);

// Get total count - combining both activity_log and lead_status_history
$countSql = "SELECT COUNT(*) as total FROM (
    SELECT al.id, al.created_at, al.user_id, al.action_type COLLATE utf8mb4_unicode_ci as action_type
    FROM activity_log al 
    $whereSqlAL
    
    UNION ALL
    
    SELECT lsh.id, lsh.changed_at as created_at, lsh.changed_by as user_id, 'lead_status_change' COLLATE utf8mb4_unicode_ci as action_type
    FROM lead_status_history lsh
    LEFT JOIN profiles p ON p.id = lsh.changed_by
    $whereSqlLSH
) as combined";

$countStmt = $pdo->prepare($countSql);
$countStmt->execute($paramsCount);
$totalRecords = (int) ($countStmt->fetch()['total'] ?? 0);
$totalPages = ceil($totalRecords / $perPage);

// Get activities - combining activity_log and lead_status_history
$sql = "SELECT 
            al.id,
            al.user_id,
            al.user_name COLLATE utf8mb4_unicode_ci as user_name,
            al.action_type COLLATE utf8mb4_unicode_ci as action_type,
            al.action_description COLLATE utf8mb4_unicode_ci as action_description,
            al.entity_type COLLATE utf8mb4_unicode_ci as entity_type,
            al.entity_id,
            al.ip_address,
            al.mac_address,
            al.user_agent,
            al.created_at
        FROM activity_log al
        $whereSqlAL
        
        UNION ALL
        
        SELECT 
            lsh.id,
            lsh.changed_by as user_id,
            COALESCE(p.full_name, p.email, 'Unknown') COLLATE utf8mb4_unicode_ci as user_name,
            'lead_status_change' COLLATE utf8mb4_unicode_ci as action_type,
            CONCAT(
                'Changed status for \\\"', 
                COALESCE(CONCAT(l.first_name, ' ', l.last_name), l.email, l.phone, 'Unknown Lead'),
                '\\\" from \\\"', 
                COALESCE(lsh.old_status, 'none'), 
                '\\\" to \\\"', 
                lsh.new_status, 
                '\\\"'
            ) COLLATE utf8mb4_unicode_ci as action_description,
            'lead' COLLATE utf8mb4_unicode_ci as entity_type,
            lsh.lead_id as entity_id,
            NULL as ip_address,
            NULL as mac_address,
            NULL as user_agent,
            lsh.changed_at as created_at
        FROM lead_status_history lsh
        LEFT JOIN profiles p ON p.id = lsh.changed_by
        LEFT JOIN leads l ON l.id = lsh.lead_id
        $whereSqlLSH
        
        ORDER BY created_at DESC
        LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);
foreach ($paramsCount as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$activities = $stmt->fetchAll();

// Get all users for filter dropdown
$users = $pdo->query('SELECT id, full_name, email FROM profiles ORDER BY full_name')->fetchAll();

// Get unique action types - combining both sources
$actionTypes = $pdo->query("
    SELECT DISTINCT action_type FROM activity_log 
    UNION 
    SELECT DISTINCT 'lead_status_change' as action_type FROM lead_status_history
    ORDER BY action_type
")->fetchAll();

// Check for AJAX partial request
if (($_GET['ajax_partial'] ?? '') === '1') {
    if (empty($activities)) {
        ?>
        <tr>
            <td colspan="7" class="text-center text-muted py-4">
                <i class="fas fa-inbox fa-3x mb-3 d-block"></i>
                No activities found
            </td>
        </tr>
        <?php
    } else {
        foreach ($activities as $activity) {
            ?>
            <tr>
                <td>
                    <small class="text-muted">
                        <?php
                        $date = new DateTime($activity['created_at']);
                        $date->setTimezone(new DateTimeZone('Asia/Dubai'));
                        echo $date->format('d/m/Y h:i:s A');
                        ?>
                    </small>
                </td>
                <td>
                    <strong><?= e($activity['user_name']) ?></strong>
                </td>
                <td>
                    <span class="badge badge-<?= get_activity_type_badge($activity['action_type']) ?>">
                        <?= e(get_activity_type_label($activity['action_type'])) ?>
                    </span>
                </td>
                <td>
                    <?php if ($activity['action_description']): ?>
                        <?= e($activity['action_description']) ?>
                    <?php else: ?>
                        <span class="text-muted">—</span>
                    <?php endif; ?>
                    <?php if ($activity['entity_type'] && $activity['entity_id']): ?>
                        <br><small class="text-muted">
                            <?= e(ucfirst($activity['entity_type'])) ?> ID:
                            <?= e(substr($activity['entity_id'], 0, 8)) ?>...
                        </small>
                    <?php endif; ?>
                </td>
                <td>
                    <small class="text-muted"><?= e($activity['ip_address'] ?? '—') ?></small>
                </td>
                <td>
                    <small class="text-muted"><?= e($activity['mac_address'] ?? '—') ?></small>
                </td>
                <?php if (($u['role'] ?? 'staff') === 'it specialist'): ?>
                    <td class="text-right">
                        <button class="btn btn-sm btn-outline-danger" data-toggle="modal"
                            data-target="#deleteActivity<?= e($activity['id']) ?>" title="Delete">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                <?php else: ?>
                    <td class="text-right"></td>
                <?php endif; ?>
            </tr>
            <?php if (($u['role'] ?? 'staff') === 'it specialist'): ?>
                <!-- Delete Activity Modal -->
                <div class="modal fade" id="deleteActivity<?= e($activity['id']) ?>" tabindex="-1" role="dialog" aria-hidden="true">
                    <div class="modal-dialog" role="document">
                        <div class="modal-content">
                            <form method="post">
                                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="delete_activity">
                                <input type="hidden" name="activity_id" value="<?= e($activity['id']) ?>">
                                <input type="hidden" name="activity_type"
                                    value="<?= $activity['action_type'] === 'lead_status_change' ? 'lead_status_history' : 'activity_log' ?>">
                                <div class="modal-header bg-danger text-white">
                                    <h5 class="modal-title"><i class="fas fa-trash"></i> Delete Activity</h5>
                                    <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
                                </div>
                                <div class="modal-body">
                                    <p>Are you sure you want to delete this activity record?</p>
                                    <div class="alert alert-secondary">
                                        <strong><?= e(get_activity_type_label($activity['action_type'])) ?></strong><br>
                                        <small><?= e($activity['action_description'] ?? 'No description') ?></small>
                                    </div>
                                    <p class="text-danger mb-0"><i class="fas fa-exclamation-triangle"></i> This action cannot be
                                        undone.</p>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-danger">Delete</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        <?php
        }
    }
    exit;
}

render_header('Activity History');
?>

<?php if ($message): ?>
    <div
        class="alert alert-<?= strpos($message, 'Error') !== false ? 'danger' : 'success' ?> alert-dismissible fade show my-2">
        <?= e($message) ?>
        <button type="button" class="close" data-dismiss="alert"><span>&times;</span></button>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-history"></i> Activity History</h3>
        <div class="card-tools">
            <span class="badge badge-info"><?= number_format($totalRecords) ?> Total Activities</span>
        </div>
    </div>

    <!-- Filters -->
    <div class="card-body border-bottom">
        <form method="get" class="form-inline">
            <input type="hidden" name="page" value="activity_history">

            <div class="form-group mr-3">
                <label class="mr-2"><i class="fas fa-user"></i> User:</label>
                <select name="user_id" class="form-control form-control-sm" style="min-width: 200px;">
                    <option value="">All Users</option>
                    <?php foreach ($users as $user): ?>
                        <option value="<?= e($user['id']) ?>" <?= $filterUser === $user['id'] ? 'selected' : '' ?>>
                            <?= e($user['full_name'] ?: $user['email']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mr-3">
                <label class="mr-2"><i class="fas fa-tag"></i> Action:</label>
                <select name="action_type" class="form-control form-control-sm" style="min-width: 180px;">
                    <option value="">All Actions</option>
                    <?php foreach ($actionTypes as $type): ?>
                        <option value="<?= e($type['action_type']) ?>" <?= $filterType === $type['action_type'] ? 'selected' : '' ?>>
                            <?= e(get_activity_type_label($type['action_type'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mr-3">
                <label class="mr-2"><i class="fas fa-calendar"></i> From:</label>
                <input type="date" name="date_from" id="dateFrom" value="<?= e($filterDateFrom) ?>"
                    class="form-control form-control-sm">
            </div>

            <div class="form-group mr-3">
                <label class="mr-2"><i class="fas fa-calendar"></i> To:</label>
                <input type="date" name="date_to" id="dateTo" value="<?= e($filterDateTo) ?>"
                    class="form-control form-control-sm">
            </div>

            <button type="submit" class="btn btn-primary btn-sm mr-2">
                <i class="fas fa-filter"></i> Filter
            </button>

            <a href="?page=activity_history" class="btn btn-secondary btn-sm mr-2">
                <i class="fas fa-times"></i> Clear
            </a>
        </form>
    </div>

    <!-- Activity List -->
    <div class="card-body p-0">
        <div class="table-responsive" style="max-height: 600px; overflow-y: auto;">
            <table class="table table-striped table-hover mb-0">
                <thead class="thead-light" style="position: sticky; top: 0; z-index: 10;">
                    <tr>
                        <th style="width: 200px;">Date & Time</th>
                        <th style="width: 150px;">User</th>
                        <th style="width: 150px;">Action</th>
                        <th>Description</th>
                        <th style="width: 120px;">IP Address</th>
                        <th style="width: 140px;">MAC Address</th>
                        <th style="width: 80px;" class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($activities)): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                <i class="fas fa-inbox fa-3x mb-3 d-block"></i>
                                No activities found
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($activities as $activity): ?>
                            <tr>
                                <td>
                                    <small class="text-muted">
                                        <?php
                                        $date = new DateTime($activity['created_at']);
                                        $date->setTimezone(new DateTimeZone('Asia/Dubai'));
                                        echo $date->format('d/m/Y h:i:s A');
                                        ?>
                                    </small>
                                </td>
                                <td>
                                    <strong><?= e($activity['user_name']) ?></strong>
                                </td>
                                <td>
                                    <span class="badge badge-<?= get_activity_type_badge($activity['action_type']) ?>">
                                        <?= e(get_activity_type_label($activity['action_type'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($activity['action_description']): ?>
                                        <?= e($activity['action_description']) ?>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                    <?php if ($activity['entity_type'] && $activity['entity_id']): ?>
                                        <br><small class="text-muted">
                                            <?= e(ucfirst($activity['entity_type'])) ?> ID:
                                            <?= e(substr($activity['entity_id'], 0, 8)) ?>...
                                        </small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <small class="text-muted"><?= e($activity['ip_address'] ?? '—') ?></small>
                                </td>
                                <td>
                                    <small class="text-muted"><?= e($activity['mac_address'] ?? '—') ?></small>
                                </td>
                                <?php if (($u['role'] ?? 'staff') === 'it specialist'): ?>
                                    <td class="text-right">
                                        <button class="btn btn-sm btn-outline-danger" data-toggle="modal"
                                            data-target="#deleteActivityMain<?= e($activity['id']) ?>" title="Delete">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </td>
                                <?php else: ?>
                                    <td class="text-right"></td>
                                <?php endif; ?>
                            </tr>
                            <?php if (($u['role'] ?? 'staff') === 'it specialist'): ?>
                                <!-- Delete Activity Modal -->
                                <div class="modal fade" id="deleteActivityMain<?= e($activity['id']) ?>" tabindex="-1" role="dialog"
                                    aria-hidden="true">
                                    <div class="modal-dialog" role="document">
                                        <div class="modal-content">
                                            <form method="post">
                                                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="delete_activity">
                                                <input type="hidden" name="activity_id" value="<?= e($activity['id']) ?>">
                                                <input type="hidden" name="activity_type"
                                                    value="<?= $activity['action_type'] === 'lead_status_change' ? 'lead_status_history' : 'activity_log' ?>">
                                                <div class="modal-header bg-danger text-white">
                                                    <h5 class="modal-title"><i class="fas fa-trash"></i> Delete Activity</h5>
                                                    <button type="button" class="close text-white"
                                                        data-dismiss="modal"><span>&times;</span></button>
                                                </div>
                                                <div class="modal-body">
                                                    <p>Are you sure you want to delete this activity record?</p>
                                                    <div class="alert alert-secondary">
                                                        <strong><?= e(get_activity_type_label($activity['action_type'])) ?></strong><br>
                                                        <small><?= e($activity['action_description'] ?? 'No description') ?></small>
                                                    </div>
                                                    <p class="text-danger mb-0"><i class="fas fa-exclamation-triangle"></i> This
                                                        action cannot be undone.</p>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary"
                                                        data-dismiss="modal">Cancel</button>
                                                    <button type="submit" class="btn btn-danger">Delete</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
        <div class="card-footer">
            <nav>
                <ul class="pagination pagination-sm mb-0">
                    <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link"
                                href="?page=activity_history&p=<?= $page - 1 ?>&user_id=<?= urlencode($filterUser) ?>&action_type=<?= urlencode($filterType) ?>&date_from=<?= urlencode($filterDateFrom) ?>&date_to=<?= urlencode($filterDateTo) ?>">
                                Previous
                            </a>
                        </li>
                    <?php endif; ?>

                    <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                        <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                            <a class="page-link"
                                href="?page=activity_history&p=<?= $i ?>&user_id=<?= urlencode($filterUser) ?>&action_type=<?= urlencode($filterType) ?>&date_from=<?= urlencode($filterDateFrom) ?>&date_to=<?= urlencode($filterDateTo) ?>">
                                <?= $i ?>
                            </a>
                        </li>
                    <?php endfor; ?>

                    <?php if ($page < $totalPages): ?>
                        <li class="page-item">
                            <a class="page-link"
                                href="?page=activity_history&p=<?= $page + 1 ?>&user_id=<?= urlencode($filterUser) ?>&action_type=<?= urlencode($filterType) ?>&date_from=<?= urlencode($filterDateFrom) ?>&date_to=<?= urlencode($filterDateTo) ?>">
                                Next
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
            <small class="text-muted">
                Showing <?= number_format($offset + 1) ?> to <?= number_format(min($offset + $perPage, $totalRecords)) ?> of
                <?= number_format($totalRecords) ?> activities
            </small>
        </div>
    <?php endif; ?>
</div>

<script>
    // Auto-refresh activity history every 10 seconds
    setInterval(function () {
        const urlParams = new URLSearchParams(window.location.search);
        urlParams.set('ajax_partial', '1');

        fetch(window.location.pathname + '?' + urlParams.toString())
            .then(response => response.text())
            .then(html => {
                const tbody = document.querySelector('table tbody');
                if (tbody) {
                    tbody.innerHTML = html;
                }
            })
            .catch(err => console.error('Auto-refresh failed', err));
    }, 10000);
</script>

<?php render_footer(); ?>