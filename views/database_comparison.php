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

render_header('Database Comparison - Lead Count Analysis');
?>

<div class="card">
    <div class="card-header bg-warning">
        <h3 class="card-title"><i class="fas fa-exclamation-triangle"></i> Database Comparison Report</h3>
        <p class="mb-0">Comparing lead counts for: <strong><?= e($email) ?></strong></p>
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
                // Get current database name
                $dbNameStmt = $pdo->query('SELECT DATABASE() as db_name');
                $currentDb = $dbNameStmt->fetch()['db_name'];

                // Get total lead count
                $countStmt = $pdo->prepare('SELECT COUNT(*) as total FROM leads l WHERE l.assigned_to = :profile_id');
                $countStmt->execute([':profile_id' => $profile['id']]);
                $currentCount = (int) $countStmt->fetch()['total'];

                ?>

                <div class="row">
                    <div class="col-md-6">
                        <div class="card bg-light">
                            <div class="card-body">
                                <h5>Current Database Info</h5>
                                <ul class="list-unstyled">
                                    <li><strong>Database:</strong> <?= e($currentDb) ?></li>
                                    <li><strong>Profile ID:</strong> <?= e($profile['id']) ?></li>
                                    <li><strong>Name:</strong> <?= e($profile['full_name']) ?></li>
                                    <li><strong>Role:</strong> <?= e($profile['role']) ?></li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card bg-info text-white">
                            <div class="card-body text-center">
                                <h5>Current Lead Count</h5>
                                <h1 class="display-3"><?= number_format($currentCount) ?></h1>
                            </div>
                        </div>
                    </div>
                </div>

                <hr>

                <div class="alert alert-warning">
                    <h5><i class="fas fa-info-circle"></i> Discrepancy Detected</h5>
                    <p>Based on the screenshots provided:</p>
                    <ul>
                        <li><strong>Database `cdb1`:</strong> 34 leads</li>
                        <li><strong>Database `crm-live-v1`:</strong> 72 leads</li>
                        <li><strong>Difference:</strong> 38 leads (112% increase)</li>
                    </ul>
                </div>

                <h5>Possible Reasons for Discrepancy:</h5>
                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead class="thead-dark">
                            <tr>
                                <th>Reason</th>
                                <th>Description</th>
                                <th>Likelihood</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><i class="fas fa-file-import text-primary"></i> Lead Import</td>
                                <td>38 new leads were imported into crm-live-v1 and assigned to Karthika</td>
                                <td><span class="badge badge-success">High</span></td>
                            </tr>
                            <tr>
                                <td><i class="fas fa-user-plus text-info"></i> Manual Assignment</td>
                                <td>Leads were manually reassigned from other users to Karthika</td>
                                <td><span class="badge badge-warning">Medium</span></td>
                            </tr>
                            <tr>
                                <td><i class="fas fa-copy text-secondary"></i> Database Migration</td>
                                <td>Data was migrated from cdb1 to crm-live-v1 with additional records</td>
                                <td><span class="badge badge-warning">Medium</span></td>
                            </tr>
                            <tr>
                                <td><i class="fas fa-trash text-danger"></i> Data Deletion</td>
                                <td>38 leads were deleted from cdb1 but remain in crm-live-v1</td>
                                <td><span class="badge badge-info">Low</span></td>
                            </tr>
                            <tr>
                                <td><i class="fas fa-database text-warning"></i> Different Databases</td>
                                <td>cdb1 and crm-live-v1 are completely separate databases with different data</td>
                                <td><span class="badge badge-success">High</span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <?php
                // Get status breakdown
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

                <h5 class="mt-4">Current Database Status Breakdown (<?= e($currentDb) ?>):</h5>
                <table class="table table-sm table-striped">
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
                                <td><?= number_format(($row['count'] / $currentCount) * 100, 1) ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="alert alert-info mt-4">
                    <h5><i class="fas fa-lightbulb"></i> Recommendations:</h5>
                    <ol>
                        <li><strong>Check Activity Log:</strong> Review the activity_history page to see when leads were
                            imported or assigned</li>
                        <li><strong>Verify Database:</strong> Confirm which database is the production database</li>
                        <li><strong>Check Import History:</strong> Look at the lead_imports table to see recent imports</li>
                        <li><strong>Compare Lead IDs:</strong> Export lead lists from both databases and compare</li>
                        <li><strong>Review Assignment History:</strong> Check when leads were assigned to Karthika</li>
                    </ol>
                </div>

                <?php
                // Check recent imports
                $importStmt = $pdo->prepare('
                    SELECT 
                        li.*,
                        p.full_name as imported_by_name
                    FROM lead_imports li
                    LEFT JOIN profiles p ON p.id = li.created_by
                    ORDER BY li.created_at DESC
                    LIMIT 10
                ');
                $importStmt->execute();
                $recentImports = $importStmt->fetchAll();

                if ($recentImports):
                    ?>
                    <h5 class="mt-4">Recent Lead Imports:</h5>
                    <table class="table table-sm table-hover">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Filename</th>
                                <th>Type</th>
                                <th>Success</th>
                                <th>Skipped</th>
                                <th>Errors</th>
                                <th>Imported By</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentImports as $import): ?>
                                <tr>
                                    <td><?= e(date('Y-m-d H:i', strtotime($import['created_at']))) ?></td>
                                    <td><?= e($import['filename']) ?></td>
                                    <td><?= e($import['filetype']) ?></td>
                                    <td><span class="badge badge-success"><?= $import['rows_ok'] ?></span></td>
                                    <td><span class="badge badge-warning"><?= $import['rows_skipped'] ?></span></td>
                                    <td><span class="badge badge-danger"><?= $import['rows_errors'] ?></span></td>
                                    <td><?= e($import['imported_by_name'] ?: 'Unknown') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>

                <?php
            }

        } catch (Exception $e) {
            echo '<div class="alert alert-danger">Error: ' . e($e->getMessage()) . '</div>';
        }
        ?>
    </div>
</div>

<?php render_footer(); ?>