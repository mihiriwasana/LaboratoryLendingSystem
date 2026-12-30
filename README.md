# University Laboratory Equipment Lending Management System

A web application for a university laboratory to lend equipment to students and staff.
Laboratory staff register borrowers and equipment, issue, return and renew loans, and send reminder emails.
Students log in to see their loans and reserve equipment. Administrators manage staff accounts.

Built with plain PHP (own MVC structure, no framework), MySQL / MariaDB, Bootstrap 5 and PHPMailer.

## Requirements

- XAMPP 8.2 or later (Apache with mod_rewrite, PHP 8.2, MariaDB 10.4+), or the same versions installed separately
- PHP extensions: pdo_mysql, openssl, mbstring (all enabled in XAMPP by default)
- A Gmail account with an App Password, only if emails should be sent

No Composer install is needed. PHPMailer and Bootstrap are already included in `app/lib/` and `public/assets/vendor/`.

## Setup

1. **Copy the project** into the XAMPP web folder: `C:\xampp\htdocs\LaboratoryLendingSystem`
2. **Start Apache and MySQL** in the XAMPP Control Panel.
3. **Create the database.** Open phpMyAdmin, choose Import, and import `database/schema.sql`.
   This creates the `lab_lending` database with all tables.
   (The other `.sql` files in `database/` are upgrade scripts for older copies of the database. A new install does not need them.)
4. **Create the settings file.** Copy `app/config/env.example.php` to `app/config/env.php` and fill in:
   - the database details (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`)
   - the SMTP details for sending emails (`SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `SMTP_FROM`)

   `env.php` holds passwords, so it is listed in `.gitignore` and is never committed.
5. **Create the first Administrator** from the project folder:
   ```
   C:\xampp\php\php.exe database\setup_admin.php "Full Name" admin@university.lk "Password"
   ```
6. **Open the system** at `http://localhost/LaboratoryLendingSystem/` and log in with the Administrator account.
   The Administrator then creates the Laboratory Staff accounts.

## Daily reminder emails (optional)

`scripts/send_due_reminders.php` emails every borrower whose items are due tomorrow.

```
C:\xampp\php\php.exe scripts\send_due_reminders.php --preview   (shows who would be emailed, sends nothing)
C:\xampp\php\php.exe scripts\send_due_reminders.php             (sends the emails)
```

To run it every morning, add a Windows Task Scheduler task that runs the second command daily (for example at 8:00 AM).

## Who uses it

| Role | Logs in with | Main tasks |
|---|---|---|
| Administrator | email and password | Manage staff accounts |
| Laboratory Staff | email and password | Borrowers, equipment, issue / return / renew, reminders, reports |
| Student | email and password (after activating the account with the emailed code) | View loans, reserve equipment, return and renewal history |

## Folder structure

```
app/
  config/       settings (config.php, env.php) and the URL table (routes.php)
  core/         framework parts: Router, Controller, Database, Auth, Mailer, ErrorHandler, helpers
  controllers/  one controller per area (loans, borrowers, equipment, reports ...)
  models/       database queries (prepared statements through PDO)
  views/        HTML pages, layouts and error pages
  lib/          PHPMailer
public/         index.php (every request enters here), CSS, JavaScript, images
database/       schema.sql, upgrade scripts, setup_admin.php
scripts/        daily reminder script
tests/          unit and integration tests (run_tests.php)
postman/        Postman collection
```

## Security

- Passwords are stored with `password_hash()`; logins are checked with `password_verify()`.
- A new session ID is created at login; sessions end after 30 minutes without activity.
- Every form has a CSRF token; every page checks the user's role.
- All database queries that use user input are prepared statements.
- Errors are written to the PHP error log and never shown on screen. Users see a friendly page,
  including a clear message when the database cannot be reached.

## Running the tests

```
C:\xampp\php\php.exe tests\run_tests.php
```

The script builds a separate database called `lab_lending_test` from `database/schema.sql`, runs 47 unit and
integration tests (issue, return, renew, reservations, database rules), prints PASS / FAIL with a summary per area,
and then deletes the test database. The real `lab_lending` database is never touched.

## Testing with Postman

Import `postman/LaboratoryLendingSystem.postman_collection.json` into Postman. It holds requests for
login, profile, student accounts and the JSON API for returning a loan (`POST /staff/api/loan/return`).
