<?php
/**
 * Copy this file to env.php and fill in your local values.
 * env.php is excluded from Git so credentials never reach the repository (NFR01).
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'lab_lending');
define('DB_USER', 'root');
define('DB_PASS', '');

// SMTP server used to send overdue reminder emails (UC10). For Gmail: smtp.gmail.com, port 587 and an App Password.
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', 'your-address@gmail.com');
define('SMTP_PASS', 'your-app-password');
define('SMTP_FROM', 'your-address@gmail.com');
define('SMTP_FROM_NAME', 'University Laboratory');
