<?php
declare(strict_types=1);

session_start();

// Log errors but never display them — output corrupts JSON AJAX responses
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../src/bootstrap.php';

$page = $_GET['page'] ?? 'dashboard';

if (!is_logged_in() && $page !== 'login') {
    header('Location: ?page=login');
    exit;
}

switch ($page) {
    case 'login':
        require_once __DIR__ . '/../views/login.php';
        break;
    case 'logout':
        require_once __DIR__ . '/../src/activity_logger.php';
        $user = current_user();
        log_activity($pdo, 'logout', 'User logged out', null, null, $user);
        logout();
        header('Location: ?page=login');
        break;
    case 'dashboard':
        require_once __DIR__ . '/../views/dashboard.php';
        break;
    case 'users':
        require_once __DIR__ . '/../views/users.php';
        break;
    case 'roles':
        require_once __DIR__ . '/../views/roles.php';
        break;
    case 'leads':
        require_once __DIR__ . '/../views/leads.php';
        break;
    case 'customers':
        require_once __DIR__ . '/../views/customers.php';
        break;
    case 'payments':
        require_once __DIR__ . '/../views/payments.php';
        break;
    case 'daily_reports':
        require_once __DIR__ . '/../views/daily_reports.php';
        break;
    case 'attendance':
        require_once __DIR__ . '/../views/attendance.php';
        break;
    case 'sales_report':
        require_once __DIR__ . '/../views/sales_report.php';
        break;
    case 'monthly_customers':
        require_once __DIR__ . '/../views/monthly_customers.php';
        break;
    case 'salary':
        require_once __DIR__ . '/../views/salary.php';
        break;
    case 'targets':
        require_once __DIR__ . '/../views/targets.php';
        break;
    case 'purchase_bills':
        require_once __DIR__ . '/../views/purchase_bills.php';
        break;
    case 'expense_bills':
        require_once __DIR__ . '/../views/expense_bills.php';
        break;
    case 'account_closing':
        require_once __DIR__ . '/../views/account_closing.php';
        break;
    case 'address_types':
        require_once __DIR__ . '/../views/address_types.php';
        break;
    case 'sales_types':
        require_once __DIR__ . '/../views/sales_types.php';
        break;
    case 'leads_data':
        // Force HTTP 200 before anything runs — 500 breaks DataTables AJAX
        http_response_code(200);
        header('Content-Type: application/json');
        try {
            require_once __DIR__ . '/../src/leads_data.php';
        } catch (Throwable $__e) {
            ob_end_clean();
            echo json_encode([
                'draw' => (int) ($_GET['draw'] ?? 0),
                'recordsTotal' => 0, 'recordsFiltered' => 0,
                'data' => [], 'error' => $__e->getMessage(),
            ]);
        }
        break;
    case 'tasks':
        require_once __DIR__ . '/../views/tasks.php';
        break;
    case 'settings':
        require_once __DIR__ . '/../views/settings.php';
        break;
    case 'activity_history':
        require_once __DIR__ . '/../views/activity_history.php';
        break;
    case 'report_dashboard':
        require_once __DIR__ . '/../views/report_dashboard.php';
        break;
    case 'export_database':
        require_once __DIR__ . '/../views/export_database.php';
        break;
    case 'download_backup':
        // Very basic secure download from data/backups only
        $file = basename($_GET['file'] ?? '');
        $path = realpath(__DIR__ . '/../data/backups/' . $file);
        $base = realpath(__DIR__ . '/../data/backups');
        if ($file && $path && strpos($path, $base) === 0 && is_file($path)) {
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename=' . $file);
            header('Content-Length: ' . filesize($path));
            readfile($path);
        } else {
            http_response_code(404);
            echo 'File not found';
        }
        break;
    default:
        http_response_code(404);
        echo 'Not Found';
}
