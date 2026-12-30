<?php
/**
 * CORE: ErrorHandler - shows a friendly page instead of technical errors (NFR, error handling).
 *
 * Full error details (message, file, line) are written to the PHP error log only,
 * so users never see file paths, SQL or database details on screen.
 * A lost database connection gets its own clear message.
 */
class ErrorHandler
{
    public static function register(): void
    {
        set_exception_handler([self::class, 'handleException']);
        register_shutdown_function([self::class, 'handleFatal']);
    }

    /** Any exception nobody caught, e.g. PDOException when MySQL is stopped. */
    public static function handleException(Throwable $e): void
    {
        error_log(get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        self::show($e instanceof PDOException);
    }

    /** Fatal PHP errors (not exceptions), e.g. running out of memory or time. */
    public static function handleFatal(): void
    {
        $error = error_get_last();
        if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            self::show(false);   // PHP has already logged the details
        }
    }

    private static function show(bool $databaseDown): void
    {
        $message = $databaseDown
            ? 'The system cannot connect to the database right now. Please try again in a few minutes.'
            : 'Something went wrong while processing your request. Please try again.';

        // Command-line scripts (daily reminders, setup) get a plain line
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, 'Error: ' . $message . ' Details are in the PHP error log.' . PHP_EOL);
            exit(1);
        }

        // Throw away any half-built page so it is not shown
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (headers_sent()) {
            echo '<p>' . htmlspecialchars($message) . '</p>';
            exit;
        }

        http_response_code($databaseDown ? 503 : 500);

        // The JSON API answers in JSON
        if (str_contains($_GET['url'] ?? '', '/api/')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => $message]);
            exit;
        }

        require APP_ROOT . '/views/errors/500.php';
        exit;
    }
}
