<?php
declare(strict_types=1);

function init_db(PDO $pdo): void
{
    $drv = db_driver_name($pdo);
    if ($drv === 'mysql') {
        // MySQL-compatible schema
        $stmts = [
            'CREATE TABLE IF NOT EXISTS `users` (
                `id` CHAR(36) NOT NULL,
                `email` VARCHAR(255) NOT NULL UNIQUE,
                `password_hash` VARCHAR(255) DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS `profiles` (
                `id` CHAR(36) NOT NULL,
                `user_id` CHAR(36) DEFAULT NULL,
                `email` VARCHAR(255) DEFAULT NULL,
                `full_name` VARCHAR(255) DEFAULT NULL,
                `role` ENUM("superadmin","staff") DEFAULT "staff",
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `ux_profiles_user_id` (`user_id`),
                KEY `idx_profiles_email` (`email`),
                CONSTRAINT `fk_profiles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS `campaigns` (
                `id` CHAR(36) NOT NULL,
                `name` VARCHAR(255) NOT NULL,
                `description` TEXT DEFAULT NULL,
                `status` VARCHAR(50) DEFAULT "active",
                `created_by` CHAR(36) DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_campaigns_created_by` (`created_by`),
                CONSTRAINT `fk_campaigns_created_by` FOREIGN KEY (`created_by`) REFERENCES `profiles` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS `campaign_assignments` (
                `id` CHAR(36) NOT NULL,
                `campaign_id` CHAR(36) NOT NULL,
                `staff_id` CHAR(36) NOT NULL,
                `assigned_by` CHAR(36) DEFAULT NULL,
                `assigned_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_campaign_assign_campaign` (`campaign_id`),
                KEY `idx_campaign_assign_staff` (`staff_id`),
                CONSTRAINT `fk_ca_campaign` FOREIGN KEY (`campaign_id`) REFERENCES `campaigns` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_ca_staff` FOREIGN KEY (`staff_id`) REFERENCES `profiles` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS `leads` (
                `id` CHAR(36) NOT NULL,
                `campaign_id` CHAR(36) DEFAULT NULL,
                `first_name` VARCHAR(255) DEFAULT NULL,
                `last_name` VARCHAR(255) DEFAULT NULL,
                `email` VARCHAR(255) DEFAULT NULL,
                `phone` VARCHAR(50) DEFAULT NULL,
                `company` VARCHAR(255) DEFAULT NULL,
                `position` VARCHAR(255) DEFAULT NULL,
                `status` VARCHAR(50) DEFAULT "new",
                `notes` TEXT DEFAULT NULL,
                `assigned_to` CHAR(36) DEFAULT NULL,
                `assigned_at` DATETIME DEFAULT NULL,
                `created_by` CHAR(36) DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_leads_campaign` (`campaign_id`),
                KEY `idx_leads_assigned_to` (`assigned_to`),
                KEY `idx_leads_created_by` (`created_by`),
                CONSTRAINT `fk_leads_campaign` FOREIGN KEY (`campaign_id`) REFERENCES `campaigns` (`id`) ON DELETE SET NULL,
                CONSTRAINT `fk_leads_assigned` FOREIGN KEY (`assigned_to`) REFERENCES `profiles` (`id`) ON DELETE SET NULL,
                CONSTRAINT `fk_leads_created_by` FOREIGN KEY (`created_by`) REFERENCES `profiles` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS `lead_status_history` (
                `id` CHAR(36) NOT NULL,
                `lead_id` CHAR(36) NOT NULL,
                `old_status` VARCHAR(50) DEFAULT NULL,
                `new_status` VARCHAR(50) DEFAULT NULL,
                `changed_by` CHAR(36) DEFAULT NULL,
                `changed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_lsh_lead` (`lead_id`),
                CONSTRAINT `fk_lsh_lead` FOREIGN KEY (`lead_id`) REFERENCES `leads` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_lsh_changed_by` FOREIGN KEY (`changed_by`) REFERENCES `profiles` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS `activity_log` (
                `id` CHAR(36) NOT NULL,
                `user_id` CHAR(36) DEFAULT NULL,
                `user_name` VARCHAR(255) DEFAULT NULL,
                `action_type` VARCHAR(50) NOT NULL,
                `action_description` TEXT DEFAULT NULL,
                `entity_type` VARCHAR(50) DEFAULT NULL,
                `entity_id` CHAR(36) DEFAULT NULL,
                `ip_address` VARCHAR(45) DEFAULT NULL,
                `mac_address` VARCHAR(17) DEFAULT NULL,
                `user_agent` TEXT DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_activity_user` (`user_id`),
                KEY `idx_activity_type` (`action_type`),
                KEY `idx_activity_entity` (`entity_type`, `entity_id`),
                KEY `idx_activity_created` (`created_at`),
                KEY `idx_activity_mac` (`mac_address`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS `lead_notes` (
                `id` CHAR(36) NOT NULL,
                `lead_id` CHAR(36) NOT NULL,
                `note` TEXT NOT NULL,
                `created_by` CHAR(36) DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_lead_notes_lead` (`lead_id`),
                CONSTRAINT `fk_lead_notes_lead` FOREIGN KEY (`lead_id`) REFERENCES `leads` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_lead_notes_created_by` FOREIGN KEY (`created_by`) REFERENCES `profiles` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS `customers` (
                `id` CHAR(36) NOT NULL,
                `lead_id` CHAR(36) DEFAULT NULL,
                `first_name` VARCHAR(255) DEFAULT NULL,
                `last_name` VARCHAR(255) DEFAULT NULL,
                `email` VARCHAR(255) DEFAULT NULL,
                `phone` VARCHAR(50) DEFAULT NULL,
                `company` VARCHAR(255) DEFAULT NULL,
                `position` VARCHAR(255) DEFAULT NULL,
                `notes` TEXT DEFAULT NULL,
                `converted_at` DATETIME DEFAULT NULL,
                `converted_by` CHAR(36) DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_customers_lead` (`lead_id`),
                CONSTRAINT `fk_customers_lead` FOREIGN KEY (`lead_id`) REFERENCES `leads` (`id`) ON DELETE SET NULL,
                CONSTRAINT `fk_customers_converted_by` FOREIGN KEY (`converted_by`) REFERENCES `profiles` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS `payments` (
                `id` CHAR(36) NOT NULL,
                `customer_id` CHAR(36) NOT NULL,
                `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `currency` VARCHAR(10) DEFAULT "USD",
                `payment_date` DATETIME DEFAULT NULL,
                `due_date` DATETIME DEFAULT NULL,
                `status` ENUM("pending","paid","overdue","cancelled") DEFAULT "pending",
                `payment_method` VARCHAR(100) DEFAULT NULL,
                `notes` TEXT DEFAULT NULL,
                `parent_payment_id` CHAR(36) DEFAULT NULL,
                `created_by` CHAR(36) DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_payments_customer` (`customer_id`),
                KEY `idx_payments_parent` (`parent_payment_id`),
                CONSTRAINT `fk_payments_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_payments_parent` FOREIGN KEY (`parent_payment_id`) REFERENCES `payments` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_payments_created_by` FOREIGN KEY (`created_by`) REFERENCES `profiles` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS `settings` (
                `key` VARCHAR(191) NOT NULL,
                `value` TEXT DEFAULT NULL,
                PRIMARY KEY (`key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            // Attendance
            'CREATE TABLE IF NOT EXISTS `attendance` (
                `id` CHAR(36) NOT NULL,
                `staff_id` CHAR(36) NOT NULL,
                `attendance_date` DATE NOT NULL,
                `entry_time` TIME DEFAULT NULL,
                `exit_time` TIME DEFAULT NULL,
                `early_exit` TINYINT(1) NOT NULL DEFAULT 0,
                `early_exit_reason` VARCHAR(255) DEFAULT NULL,
                `status` VARCHAR(20) NOT NULL DEFAULT "present",
                `notes` TEXT DEFAULT NULL,
                `marked_by` CHAR(36) DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `ux_attendance_staff_date` (`staff_id`, `attendance_date`),
                KEY `idx_attendance_date` (`attendance_date`),
                KEY `idx_attendance_staff` (`staff_id`),
                KEY `idx_attendance_marked_by` (`marked_by`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            // Lead reminders
            'CREATE TABLE IF NOT EXISTS `lead_reminders` (
                `id` CHAR(36) NOT NULL,
                `lead_id` CHAR(36) NOT NULL,
                `reminder_date` DATE NOT NULL,
                `reminder_note` TEXT DEFAULT NULL,
                `created_by` CHAR(36) DEFAULT NULL,
                `is_completed` TINYINT(1) NOT NULL DEFAULT 0,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_lead_reminders_lead` (`lead_id`),
                KEY `idx_lead_reminders_date` (`reminder_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            // Daily reports
            'CREATE TABLE IF NOT EXISTS `daily_reports` (
                `id` CHAR(36) NOT NULL,
                `report_date` DATE NOT NULL,
                `staff_id` CHAR(36) DEFAULT NULL,
                `staff_name` VARCHAR(255) NOT NULL,
                `calls_made` INT NOT NULL DEFAULT 0,
                `calls_answered` INT NOT NULL DEFAULT 0,
                `calls_unattended` INT NOT NULL DEFAULT 0,
                `interested_clients` INT NOT NULL DEFAULT 0,
                `not_interested_clients` INT NOT NULL DEFAULT 0,
                `followups_scheduled` INT NOT NULL DEFAULT 0,
                `new_leads_generated` VARCHAR(50) DEFAULT NULL,
                `applications_collected` INT NOT NULL DEFAULT 0,
                `payments_received` VARCHAR(100) DEFAULT NULL,
                `mode_of_payment` VARCHAR(100) DEFAULT NULL,
                `documents_collected` INT NOT NULL DEFAULT 0,
                `issues_faced` VARCHAR(255) DEFAULT NULL,
                `remarks` TEXT DEFAULT NULL,
                `created_by` CHAR(36) DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_daily_reports_date` (`report_date`),
                KEY `idx_daily_reports_staff` (`staff_id`),
                CONSTRAINT `fk_daily_reports_staff` FOREIGN KEY (`staff_id`) REFERENCES `profiles` (`id`) ON DELETE SET NULL,
                CONSTRAINT `fk_daily_reports_created_by` FOREIGN KEY (`created_by`) REFERENCES `profiles` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS `address_types` (
                `id` CHAR(36) NOT NULL,
                `name` VARCHAR(100) NOT NULL,
                `created_by` CHAR(36) DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            'CREATE TABLE IF NOT EXISTS `sales_types` (
                `id` CHAR(36) NOT NULL,
                `name` VARCHAR(100) NOT NULL,
                `created_by` CHAR(36) DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            'CREATE TABLE IF NOT EXISTS `staff_salary` (
                `id` CHAR(36) NOT NULL,
                `staff_id` CHAR(36) NOT NULL,
                `month` TINYINT NOT NULL,
                `year` SMALLINT NOT NULL,
                `basic_salary` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `incentives` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `deductions` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `notes` TEXT DEFAULT NULL,
                `created_by` CHAR(36) DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `ux_salary_staff_month` (`staff_id`,`month`,`year`),
                KEY `idx_salary_month_year` (`month`,`year`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            'CREATE TABLE IF NOT EXISTS `staff_targets` (
                `id` CHAR(36) NOT NULL,
                `staff_id` CHAR(36) NOT NULL,
                `month` TINYINT NOT NULL,
                `year` SMALLINT NOT NULL,
                `target_leads` INT NOT NULL DEFAULT 0,
                `achieved_leads` INT NOT NULL DEFAULT 0,
                `target_sales` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `achieved_sales` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `notes` TEXT DEFAULT NULL,
                `created_by` CHAR(36) DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `ux_target_staff_month` (`staff_id`,`month`,`year`),
                KEY `idx_target_month_year` (`month`,`year`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            'CREATE TABLE IF NOT EXISTS `purchase_bills` (
                `id` CHAR(36) NOT NULL,
                `bill_no` VARCHAR(100) DEFAULT NULL,
                `vendor` VARCHAR(255) DEFAULT NULL,
                `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `bill_date` DATE NOT NULL,
                `category` VARCHAR(100) DEFAULT NULL,
                `description` TEXT DEFAULT NULL,
                `created_by` CHAR(36) DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_purchase_date` (`bill_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            'CREATE TABLE IF NOT EXISTS `expense_bills` (
                `id` CHAR(36) NOT NULL,
                `bill_no` VARCHAR(100) DEFAULT NULL,
                `category` VARCHAR(100) DEFAULT NULL,
                `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `expense_date` DATE NOT NULL,
                `description` TEXT DEFAULT NULL,
                `created_by` CHAR(36) DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_expense_date` (`expense_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            'CREATE TABLE IF NOT EXISTS `account_closing` (
                `id` CHAR(36) NOT NULL,
                `closing_date` DATE NOT NULL,
                `opening_balance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `total_income` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `total_expense` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `closing_balance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `notes` TEXT DEFAULT NULL,
                `created_by` CHAR(36) DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `ux_account_closing_date` (`closing_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ];
        foreach ($stmts as $sql) {
            $pdo->exec($sql);
        }
    } else {
        // SQLite schema
        $pdo->exec('CREATE TABLE IF NOT EXISTS users (
            id TEXT PRIMARY KEY,
            email TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            updated_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP)
        )');

        $pdo->exec('CREATE TABLE IF NOT EXISTS profiles (
            id TEXT PRIMARY KEY,
            user_id TEXT UNIQUE,
            email TEXT,
            full_name TEXT,
            role TEXT NOT NULL DEFAULT "staff",
            created_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            updated_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL
        )');

        $pdo->exec('CREATE TABLE IF NOT EXISTS campaigns (
            id TEXT PRIMARY KEY,
            name TEXT NOT NULL,
            description TEXT,
            status TEXT DEFAULT "active",
            created_by TEXT,
            created_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            updated_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            FOREIGN KEY(created_by) REFERENCES profiles(id) ON DELETE SET NULL
        )');

        $pdo->exec('CREATE TABLE IF NOT EXISTS campaign_assignments (
            id TEXT PRIMARY KEY,
            campaign_id TEXT NOT NULL,
            staff_id TEXT NOT NULL,
            assigned_by TEXT,
            assigned_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            FOREIGN KEY(campaign_id) REFERENCES campaigns(id) ON DELETE CASCADE,
            FOREIGN KEY(staff_id) REFERENCES profiles(id) ON DELETE CASCADE
        )');

        $pdo->exec('CREATE TABLE IF NOT EXISTS leads (
            id TEXT PRIMARY KEY,
            campaign_id TEXT,
            first_name TEXT,
            last_name TEXT,
            email TEXT,
            phone TEXT,
            company TEXT,
            position TEXT,
            status TEXT DEFAULT "new",
            notes TEXT,
            assigned_to TEXT,
            assigned_at TEXT,
            created_by TEXT,
            created_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            updated_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            FOREIGN KEY(campaign_id) REFERENCES campaigns(id) ON DELETE SET NULL,
            FOREIGN KEY(assigned_to) REFERENCES profiles(id) ON DELETE SET NULL,
            FOREIGN KEY(created_by) REFERENCES profiles(id) ON DELETE SET NULL
        )');

        $pdo->exec('CREATE TABLE IF NOT EXISTS lead_status_history (
            id TEXT PRIMARY KEY,
            lead_id TEXT NOT NULL,
            old_status TEXT,
            new_status TEXT,
            changed_by TEXT,
            changed_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            FOREIGN KEY(lead_id) REFERENCES leads(id) ON DELETE CASCADE,
            FOREIGN KEY(changed_by) REFERENCES profiles(id) ON DELETE SET NULL
        )');

        $pdo->exec('CREATE TABLE IF NOT EXISTS activity_log (
            id TEXT PRIMARY KEY,
            user_id TEXT,
            user_name TEXT,
            action_type TEXT NOT NULL,
            action_description TEXT,
            entity_type TEXT,
            entity_id TEXT,
            ip_address TEXT,
            mac_address TEXT,
            user_agent TEXT,
            created_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP)
        )');

        // Lead notes (comment-style follow-ups)
        $pdo->exec('CREATE TABLE IF NOT EXISTS lead_notes (
            id TEXT PRIMARY KEY,
            lead_id TEXT NOT NULL,
            note TEXT NOT NULL,
            created_by TEXT,
            created_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            FOREIGN KEY(lead_id) REFERENCES leads(id) ON DELETE CASCADE,
            FOREIGN KEY(created_by) REFERENCES profiles(id) ON DELETE SET NULL
        )');

        // Daily reports (SQLite)
        $pdo->exec('CREATE TABLE IF NOT EXISTS daily_reports (
            id TEXT PRIMARY KEY,
            report_date TEXT NOT NULL,
            staff_id TEXT,
            staff_name TEXT NOT NULL,
            calls_made INTEGER NOT NULL DEFAULT 0,
            calls_answered INTEGER NOT NULL DEFAULT 0,
            calls_unattended INTEGER NOT NULL DEFAULT 0,
            interested_clients INTEGER NOT NULL DEFAULT 0,
            not_interested_clients INTEGER NOT NULL DEFAULT 0,
            followups_scheduled INTEGER NOT NULL DEFAULT 0,
            new_leads_generated TEXT,
            applications_collected INTEGER NOT NULL DEFAULT 0,
            payments_received TEXT,
            mode_of_payment TEXT,
            documents_collected INTEGER NOT NULL DEFAULT 0,
            issues_faced TEXT,
            remarks TEXT,
            created_by TEXT,
            created_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            updated_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            FOREIGN KEY(staff_id) REFERENCES profiles(id) ON DELETE SET NULL,
            FOREIGN KEY(created_by) REFERENCES profiles(id) ON DELETE SET NULL
        )');

        $pdo->exec('CREATE TABLE IF NOT EXISTS customers (
            id TEXT PRIMARY KEY,
            lead_id TEXT,
            first_name TEXT,
            last_name TEXT,
            email TEXT,
            phone TEXT,
            company TEXT,
            position TEXT,
            notes TEXT,
            converted_at TEXT,
            converted_by TEXT,
            created_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            updated_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            FOREIGN KEY(lead_id) REFERENCES leads(id) ON DELETE SET NULL,
            FOREIGN KEY(converted_by) REFERENCES profiles(id) ON DELETE SET NULL
        )');

        $pdo->exec('CREATE TABLE IF NOT EXISTS payments (
            id TEXT PRIMARY KEY,
            customer_id TEXT NOT NULL,
            amount REAL NOT NULL DEFAULT 0.0,
            currency TEXT DEFAULT "USD",
            payment_date TEXT,
            due_date TEXT,
            status TEXT DEFAULT "pending",
            payment_method TEXT,
            notes TEXT,
            parent_payment_id TEXT,
            created_by TEXT,
            created_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            updated_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            FOREIGN KEY(customer_id) REFERENCES customers(id) ON DELETE CASCADE,
            FOREIGN KEY(parent_payment_id) REFERENCES payments(id) ON DELETE CASCADE,
            FOREIGN KEY(created_by) REFERENCES profiles(id) ON DELETE SET NULL
        )');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_payments_parent ON payments(parent_payment_id)');

        // Attendance
        $pdo->exec('CREATE TABLE IF NOT EXISTS attendance (
            id TEXT PRIMARY KEY,
            staff_id TEXT NOT NULL,
            attendance_date TEXT NOT NULL,
            entry_time TEXT,
            exit_time TEXT,
            early_exit INTEGER NOT NULL DEFAULT 0,
            early_exit_reason TEXT,
            status TEXT NOT NULL DEFAULT "present",
            notes TEXT,
            marked_by TEXT,
            created_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            updated_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            UNIQUE(staff_id, attendance_date),
            FOREIGN KEY(staff_id) REFERENCES profiles(id) ON DELETE CASCADE,
            FOREIGN KEY(marked_by) REFERENCES profiles(id) ON DELETE SET NULL
        )');

        // Lead reminders
        $pdo->exec('CREATE TABLE IF NOT EXISTS lead_reminders (
            id TEXT PRIMARY KEY,
            lead_id TEXT NOT NULL,
            reminder_date TEXT NOT NULL,
            reminder_note TEXT,
            created_by TEXT,
            is_completed INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            updated_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            FOREIGN KEY(lead_id) REFERENCES leads(id) ON DELETE CASCADE
        )');

        $pdo->exec('CREATE TABLE IF NOT EXISTS address_types (
            id TEXT PRIMARY KEY,
            name TEXT NOT NULL,
            created_by TEXT,
            created_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            updated_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP)
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS sales_types (
            id TEXT PRIMARY KEY,
            name TEXT NOT NULL,
            created_by TEXT,
            created_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            updated_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP)
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS staff_salary (
            id TEXT PRIMARY KEY,
            staff_id TEXT NOT NULL,
            month INTEGER NOT NULL,
            year INTEGER NOT NULL,
            basic_salary REAL NOT NULL DEFAULT 0.0,
            incentives REAL NOT NULL DEFAULT 0.0,
            deductions REAL NOT NULL DEFAULT 0.0,
            notes TEXT,
            created_by TEXT,
            created_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            updated_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            UNIQUE(staff_id, month, year)
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS staff_targets (
            id TEXT PRIMARY KEY,
            staff_id TEXT NOT NULL,
            month INTEGER NOT NULL,
            year INTEGER NOT NULL,
            target_leads INTEGER NOT NULL DEFAULT 0,
            achieved_leads INTEGER NOT NULL DEFAULT 0,
            target_sales REAL NOT NULL DEFAULT 0.0,
            achieved_sales REAL NOT NULL DEFAULT 0.0,
            notes TEXT,
            created_by TEXT,
            created_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            updated_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            UNIQUE(staff_id, month, year)
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS purchase_bills (
            id TEXT PRIMARY KEY,
            bill_no TEXT,
            vendor TEXT,
            amount REAL NOT NULL DEFAULT 0.0,
            bill_date TEXT NOT NULL,
            category TEXT,
            description TEXT,
            created_by TEXT,
            created_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            updated_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP)
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS expense_bills (
            id TEXT PRIMARY KEY,
            bill_no TEXT,
            category TEXT,
            amount REAL NOT NULL DEFAULT 0.0,
            expense_date TEXT NOT NULL,
            description TEXT,
            created_by TEXT,
            created_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            updated_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP)
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS account_closing (
            id TEXT PRIMARY KEY,
            closing_date TEXT NOT NULL UNIQUE,
            opening_balance REAL NOT NULL DEFAULT 0.0,
            total_income REAL NOT NULL DEFAULT 0.0,
            total_expense REAL NOT NULL DEFAULT 0.0,
            closing_balance REAL NOT NULL DEFAULT 0.0,
            notes TEXT,
            created_by TEXT,
            created_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            updated_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP)
        )');
        // App settings (key-value)
        $pdo->exec('CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY,
            value TEXT
        )');
    }

    // Ensure roles table exists (for both drivers)
    $drv = db_driver_name($pdo);
    if ($drv === 'mysql') {
        $pdo->exec('CREATE TABLE IF NOT EXISTS `roles` (
            `id` CHAR(36) NOT NULL,
            `name` VARCHAR(100) NOT NULL UNIQUE,
            `description` TEXT DEFAULT NULL,
            `sort_order` INT NOT NULL DEFAULT 0,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        // Ensure profiles.role can store custom roles
        try {
            $pdo->exec("ALTER TABLE `profiles` MODIFY `role` VARCHAR(50) NOT NULL DEFAULT 'staff'");
        } catch (Throwable $e) { /* ignore if already modified */
        }

        // Lead imports table (for tracking file uploads)
        $pdo->exec('CREATE TABLE IF NOT EXISTS `lead_imports` (
            `id` CHAR(36) NOT NULL,
            `filename` VARCHAR(255) NOT NULL,
            `filetype` VARCHAR(20) NOT NULL,
            `rows_ok` INT NOT NULL DEFAULT 0,
            `rows_skipped` INT NOT NULL DEFAULT 0,
            `rows_errors` INT NOT NULL DEFAULT 0,
            `created_by` CHAR(36) DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        // Fix attendance collation to match profiles (utf8mb4_unicode_ci) on existing installs
        try {
            $pdo->exec('ALTER TABLE `attendance` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        } catch (Throwable $e) { /* ignore */
        }
        // Add import_id column to leads if missing
        try {
            $pdo->exec('ALTER TABLE `leads` ADD COLUMN `import_id` CHAR(36) DEFAULT NULL');
        } catch (Throwable $e) { /* ignore */
        }
        try {
            $pdo->exec('ALTER TABLE `leads` ADD KEY `idx_leads_import_id` (`import_id`)');
        } catch (Throwable $e) { /* ignore */
        }
        // Add updated_at to sales_types if missing
        try {
            $pdo->exec('ALTER TABLE `sales_types` ADD COLUMN `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
        } catch (Throwable $e) { /* ignore */
        }
        // Add updated_at to address_types if missing
        try {
            $pdo->exec('ALTER TABLE `address_types` ADD COLUMN `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
        } catch (Throwable $e) { /* ignore */
        }

        // Tasks (admin assigns to staff)
        $pdo->exec('CREATE TABLE IF NOT EXISTS `tasks` (
            `id` CHAR(36) NOT NULL,
            `title` VARCHAR(255) NOT NULL,
            `description` TEXT DEFAULT NULL,
            `assigned_to` CHAR(36) NOT NULL,
            `status` VARCHAR(32) NOT NULL DEFAULT "new",
            `deadline` DATETIME DEFAULT NULL,
            `reminder_sent_at` DATETIME DEFAULT NULL,
            `created_by` CHAR(36) DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_tasks_assigned_to` (`assigned_to`),
            KEY `idx_tasks_status` (`status`),
            KEY `idx_tasks_deadline` (`deadline`),
            CONSTRAINT `fk_tasks_assigned` FOREIGN KEY (`assigned_to`) REFERENCES `profiles` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_tasks_created_by` FOREIGN KEY (`created_by`) REFERENCES `profiles` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $pdo->exec('CREATE TABLE IF NOT EXISTS `task_comments` (
            `id` CHAR(36) NOT NULL,
            `task_id` CHAR(36) NOT NULL,
            `comment` TEXT NOT NULL,
            `created_by` CHAR(36) DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_task_comments_task` (`task_id`),
            CONSTRAINT `fk_task_comments_task` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_task_comments_user` FOREIGN KEY (`created_by`) REFERENCES `profiles` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    } else {
        $pdo->exec('CREATE TABLE IF NOT EXISTS roles (
            id TEXT PRIMARY KEY,
            name TEXT NOT NULL UNIQUE,
            description TEXT,
            sort_order INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            updated_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP)
        )');

        // Lead imports table (SQLite)
        $pdo->exec('CREATE TABLE IF NOT EXISTS lead_imports (
            id TEXT PRIMARY KEY,
            filename TEXT NOT NULL,
            filetype TEXT NOT NULL,
            rows_ok INTEGER NOT NULL DEFAULT 0,
            rows_skipped INTEGER NOT NULL DEFAULT 0,
            rows_errors INTEGER NOT NULL DEFAULT 0,
            created_by TEXT,
            created_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP)
        )');
        // Add import_id column to leads if missing
        try {
            $pdo->exec('ALTER TABLE leads ADD COLUMN import_id TEXT');
        } catch (Throwable $e) { /* ignore */
        }

        // Tasks (SQLite)
        $pdo->exec('CREATE TABLE IF NOT EXISTS tasks (
            id TEXT PRIMARY KEY,
            title TEXT NOT NULL,
            description TEXT,
            assigned_to TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT "new",
            deadline TEXT,
            reminder_sent_at TEXT,
            created_by TEXT,
            created_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            updated_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            FOREIGN KEY(assigned_to) REFERENCES profiles(id) ON DELETE CASCADE,
            FOREIGN KEY(created_by) REFERENCES profiles(id) ON DELETE SET NULL
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS task_comments (
            id TEXT PRIMARY KEY,
            task_id TEXT NOT NULL,
            comment TEXT NOT NULL,
            created_by TEXT,
            created_at TEXT NOT NULL DEFAULT (CURRENT_TIMESTAMP),
            FOREIGN KEY(task_id) REFERENCES tasks(id) ON DELETE CASCADE,
            FOREIGN KEY(created_by) REFERENCES profiles(id) ON DELETE SET NULL
        )');
    }

    // Seed defaults if missing
    if ($drv === 'mysql') {
        $pdo->exec("INSERT IGNORE INTO settings (`key`,`value`) VALUES ('app_title','PIXMATE CRM')");
        $pdo->exec("INSERT IGNORE INTO settings (`key`,`value`) VALUES ('currency','AED')");
        // Seed default roles
        $roles = [
            ['superadmin', 'Full access', 0],
            ['staff', 'General staff', 10],
            ['telecaller', 'Telecalling role', 20],
            ['recruiter', 'Recruitment role', 30],
        ];
        foreach ($roles as $r) {
            $stmt = $pdo->prepare('INSERT IGNORE INTO roles (id, name, description, sort_order) VALUES (:id,:n,:d,:o)');
            $stmt->execute([':id' => uuid(), ':n' => $r[0], ':d' => $r[1], ':o' => $r[2]]);
        }
    } else {
        $seedStmt = $pdo->prepare('INSERT OR IGNORE INTO settings (key, value) VALUES (:k, :v)');
        $seedStmt->execute([':k' => 'app_title', ':v' => 'PIXMATE CRM']);
        $seedStmt->execute([':k' => 'currency', ':v' => 'AED']);
        // Seed default roles
        $rs = $pdo->prepare('INSERT OR IGNORE INTO roles (id,name,description,sort_order) VALUES (:id,:n,:d,:o)');
        foreach ([
            ['superadmin', 'Full access', 0],
            ['staff', 'General staff', 10],
            ['telecaller', 'Telecalling role', 20],
            ['recruiter', 'Recruitment role', 30],
        ] as $r) {
            $rs->execute([':id' => uuid(), ':n' => $r[0], ':d' => $r[1], ':o' => $r[2]]);
        }
    }

    // Seed superadmin if not present
    $stmt = $pdo->query('SELECT COUNT(1) as cnt FROM users');
    $count = (int) ($stmt->fetch()['cnt'] ?? 0);
    if ($count === 0) {
        $userId = uuid();
        $profileId = uuid();
        $email = 'admin@example.com';
        $password = 'admin123';
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $pdo->prepare('INSERT INTO users (id, email, password_hash) VALUES (:id, :email, :hash)')
            ->execute([':id' => $userId, ':email' => $email, ':hash' => $hash]);
        $pdo->prepare('INSERT INTO profiles (id, user_id, email, full_name, role) VALUES (:id, :uid, :email, :name, :role)')
            ->execute([':id' => $profileId, ':uid' => $userId, ':email' => $email, ':name' => 'Super Admin', ':role' => 'superadmin']);
    }
}
