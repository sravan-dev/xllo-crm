<?php
declare(strict_types=1);
require_once __DIR__ . '/_layout.php';

$u = current_user();

// Only superadmin can access this page
if (($u['role'] ?? 'staff') !== 'superadmin') {
    header('Location: ?page=dashboard');
    exit;
}

$email = 'karthika@metahiresolutions.com';

render_header('Lead Count Check');
?>

<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-search"></i> Lead Count Check for: <?= e($email) ?></h3>
    </div>
    <div class="card-body">
        <?php
        try {
            // Get profile info
            $profileStmt = $pdo->prepare('SELECT id, email, full_name, role FROM profiles WHERE email = :email');
            $profileStmt->execute([':email' => $email]);
            $profile = $profileStmt->fetch();

            if (!$profile) {
                echo '<div class="alert alert-danger">Profile not found for email: ' . e($email) . '</div>';
            } else {
                ?>
                <div class="alert alert-success">
                    <h5>Profile Found:</h5>
                    <ul>
                        <li><strong>ID:</strong> <?= e($profile['id']) ?></li>
                        <li><strong>Name:</strong> <?= e($profile['full_name']) ?></li>
                        <li><strong>Email:</strong> <?= e($profile['email']) ?></li>
                        <li><strong>Role:</strong> <?= e($profile['role']) ?></li>
                    </ul>
                </div>

                <?php
                // Get total lead count
                $countStmt = $pdo->prepare('SELECT COUNT(*) as total FROM leads l WHERE l.assigned_to = :profile_id');
                $countStmt->execute([':profile_id' => $profile['id']]);
                $totalCount = (int) $countStmt->fetch()['total'];
                ?>

                <div class="alert alert-info">
                    <h4>Total Leads Assigned: <strong><?= number_format($totalCount) ?></strong></h4>
                </div>

                <?php if ($totalCount > 0): ?>
                    <?php
                    // Get breakdown by status
                    $statusStmt = $pdo->prepare('
                        SELECT l.status, COUNT(*) as count
                        FROM leads l
                        WHERE l.assigned_to = :profile_id
                        GROUP BY l.status
                        ORDER BY count DESC
                    ');
                    $statusStmt->execute([':profile_id' => $profile['id']]);
                    $statusBreakdown = $statusStmt->fetchAll();
                    ?>

                    <h5>Breakdown by Status:</h5>
                    <table class="table table-bordered table-striped">
                        <thead>
                            <tr>
                                <th>Status</th>
                                <th>Count</th>
                                <th>Percentage</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($statusBreakdown as $row): ?>
                                <tr>
                                    <td><?= e(ucwords(str_replace('_', ' ', $row['status']))) ?></td>
                                    <td><?= number_format($row['count']) ?></td>
                                    <td><?= number_format(($row['count'] / $totalCount) * 100, 1) ?>%</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr class="font-weight-bold">
                                <td>TOTAL</td>
                                <td><?= number_format($totalCount) ?></td>
                                <td>100%</td>
                            </tr>
                        </tfoot>
                    </table>

                    <?php
                    // Get recent leads (last 20)
                    $recentStmt = $pdo->prepare('
                        SELECT 
                            l.id,
                            CONCAT(COALESCE(l.first_name, ""), " ", COALESCE(l.last_name, "")) as lead_name,
                            l.email as lead_email,
                            l.phone,
                            l.status,
                            l.created_at,
                            l.assigned_at,
                            c.name as campaign_name
                        FROM leads l
                        LEFT JOIN campaigns c ON c.id = l.campaign_id
                        WHERE l.assigned_to = :profile_id
                        ORDER BY l.created_at DESC
                        LIMIT 20
                    ');
                    $recentStmt->execute([':profile_id' => $profile['id']]);
                    $recentLeads = $recentStmt->fetchAll();
                    ?>

                    <h5 class="mt-4">Recent Leads (Last 20):</h5>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover">
                            <thead>
                                <tr>
                                    <th>Lead Name</th>
                                    <th>Email</th>
                                    <th>Phone</th>
                                    <th>Status</th>
                                    <th>Campaign</th>
                                    <th>Created At</th>
                                    <th>Assigned At</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentLeads as $lead): ?>
                                    <tr>
                                        <td><?= e(trim($lead['lead_name']) ?: 'N/A') ?></td>
                                        <td><?= e($lead['lead_email'] ?: '-') ?></td>
                                        <td><?= e($lead['phone'] ?: '-') ?></td>
                                        <td>
                                            <span class="badge badge-secondary">
                                                <?= e(ucwords(str_replace('_', ' ', $lead['status']))) ?>
                                            </span>
                                        </td>
                                        <td><?= e($lead['campaign_name'] ?: '-') ?></td>
                                        <td><?= e(date('Y-m-d H:i', strtotime($lead['created_at']))) ?></td>
                                        <td><?= $lead['assigned_at'] ? e(date('Y-m-d H:i', strtotime($lead['assigned_at']))) : '-' ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <?php
            } // end else (profile found)
        
        } catch (Exception $e) {
            echo '<div class="alert alert-danger">Error: ' . e($e->getMessage()) . '</div>';
        }
        ?>
    </div>
</div>

<?php render_footer(); ?>