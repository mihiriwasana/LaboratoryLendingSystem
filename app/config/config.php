<?php
/**
 * Application configuration
 */

// Database credentials live in env.php, which is excluded from Git (NFR01)
if (!file_exists(__DIR__ . '/env.php')) {
    exit('Missing app/config/env.php - copy env.example.php to env.php and set your database details.');
}
require_once __DIR__ . '/env.php';

define('APP_NAME', 'University Laboratory Equipment Lending Management System');

// Base URL, e.g. /LaboratoryLendingSystem (works no matter which folder the project is in)
$base = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
$base = preg_replace('#/public$#', '', $base);
define('BASE_URL', rtrim($base, '/'));

date_default_timezone_set('Asia/Colombo');

// Errors are logged, never shown on screen; users see a friendly page instead (see ErrorHandler)
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
require_once dirname(__DIR__) . '/core/ErrorHandler.php';
ErrorHandler::register();
