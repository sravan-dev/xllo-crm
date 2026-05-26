METAHIRE CRM SYSTEM
==================

A PHP-based Customer Relationship Management system designed for recruitment and staffing agencies.

OVERVIEW
--------
Metahire CRM (branded as PIXMATE CRM in the interface) is a comprehensive business management platform
that handles lead tracking, customer relationships, marketing campaigns, and business operations for
recruitment agencies.

TECHNOLOGY STACK
----------------
- Backend: PHP (procedural)
- Database: MySQL/MariaDB (with SQLite support option)
- Frontend: HTML/CSS/JavaScript with modern responsive design
- Email: PHPMailer integration
- File Structure: MVC-like pattern

SYSTEM REQUIREMENTS
-------------------
- PHP 7.4 or higher
- MySQL/MariaDB 5.7+ or SQLite 3+
- Web server (Apache/Nginx)
- PHPMailer for email functionality

INSTALLATION
------------

1. Database Setup:
   - Create MySQL database: u167346847_metahiredb
   - Import schema from mysql_schema.sql or u167346847_metahiredb.sql
   - Configure database credentials in .env file

2. Configuration:
   - Copy .env.example to .env (if exists)
   - Update database settings:
     DB_DRIVER=mysql
     MYSQL_HOST=localhost
     MYSQL_PORT=3306
     MYSQL_DATABASE=u167346847_metahiredb
     MYSQL_USER=your_username
     MYSQL_PASSWORD=your_password

3. Web Server Setup:
   - Point document root to the project directory
   - Ensure /public is accessible
   - Configure URL rewriting if needed

DATABASE SCHEMA
---------------
The system manages 11 core tables:

Core Tables:
- users & profiles - User management and authentication
- campaigns & campaign_assignments - Marketing campaign organization
- leads, lead_status_history & lead_notes - Lead tracking pipeline
- customers - Client relationship management
- payments - Financial transaction tracking
- daily_reports - Business metrics and KPIs
- tasks & task_comments - Internal task management
- settings & roles - System configuration and permissions

FEATURES
--------
1. Lead Management
   - Import leads from CSV/Excel files
   - Track lead status through recruitment pipeline
   - Add notes and status history
   - Lead assignment to team members

2. Campaign Management
   - Create and manage marketing campaigns
   - Assign campaigns to team members
   - Track campaign performance

3. Customer Relations
   - Client database management
   - Customer interaction tracking
   - Payment history

4. Business Analytics
   - Daily reports generation
   - KPI tracking (new leads, applications, payments)
   - Export functionality

5. Task Management
   - Internal task assignment
   - Task comments and updates
   - Progress tracking

6. User Management
   - Multi-user system with role-based access
   - User profiles and permissions
   - Authentication system

FILE STRUCTURE
--------------
/
├── .env                    - Database configuration
├── index.html              - Entry point redirect
├── default.php             - Main application file
├── src/                    - Core application logic
│   ├── auth.php           - Authentication system
│   ├── config.php         - Application configuration
│   ├── db.php             - Database connection
│   ├── helpers.php        - Utility functions
│   ├── init_db.php        - Database initialization
│   ├── mailer.php         - Email functionality
│   └── settings.php       - System settings
├── views/                  - User interface templates
│   ├── _layout.php        - Main layout template
│   ├── dashboard.php      - Main dashboard
│   ├── leads.php          - Lead management
│   ├── customers.php      - Customer management
│   ├── campaigns.php      - Campaign management
│   ├── payments.php       - Payment tracking
│   ├── daily_reports.php  - Reports and analytics
│   ├── tasks.php          - Task management
│   ├── users.php          - User administration
│   └── settings.php       - System settings
├── public/                 - Public assets
├── data/                   - Data storage directory
├── leads.csv              - Sample lead data
├── leads.xlsx             - Excel lead data
├── mysql_schema.sql       - Database schema
├── migrate.sql            - Migration scripts
└── u167346847_metahiredb.sql - Complete database dump

CONFIGURATION
-------------
Environment variables in .env:

Database Settings:
- DB_DRIVER=mysql (or sqlite)
- MYSQL_HOST=localhost
- MYSQL_PORT=3306
- MYSQL_DATABASE=u167346847_metahiredb
- MYSQL_USER=username
- MYSQL_PASSWORD=password

Optional SMTP Settings:
- SMTP_HOST=smtp.example.com
- SMTP_PORT=587
- SMTP_USER=no-reply@example.com
- SMTP_PASSWORD=changeme
- SMTP_SECURE=tls
- SMTP_FROM_EMAIL=no-reply@example.com
- SMTP_FROM_NAME=PIXMATE CRM

USAGE
-----
1. Access the application through your web browser
2. Login with administrator credentials
3. Navigate through the main menu:
   - Dashboard: Overview of key metrics
   - Leads: Manage recruitment leads
   - Customers: Client management
   - Campaigns: Marketing campaigns
   - Payments: Financial tracking
   - Reports: Business analytics
   - Tasks: Internal task management
   - Users: User administration
   - Settings: System configuration

SECURITY CONSIDERATIONS
-----------------------
- Database credentials should be secured
- Consider implementing HTTPS
- Regular database backups recommended
- Update PHPMailer to latest version
- Review file permissions on sensitive files

TROUBLESHOOTING
---------------
Common Issues:
1. Database connection errors - Check .env configuration
2. Missing PHPMailer - Install via Composer or include manually
3. Permission errors - Check file/directory permissions
4. Import failures - Verify CSV/Excel file format

VERSION INFORMATION
------------------
- Current Version: v0.1
- Last Updated: November 2025
- Database: MySQL/MariaDB compatible

SUPPORT
-------
For technical support or questions about the Metahire CRM system,
refer to the source code documentation or contact the development team.

LICENSE
-------
This project is proprietary software. All rights reserved.
