<?php
/**
 * IvoryPOS - Configuration File
 * 
 * Edit this file to match your database credentials
 */

// ---------------------------------------------------------------------------
// Helper: read an environment variable with a fallback default.
// This lets a portable install override settings WITHOUT editing this file,
// e.g.  set IVORYPOS_DB_PASS=secret   before starting PHP.
// ---------------------------------------------------------------------------
if (!function_exists('ivorypos_env')) {
    function ivorypos_env($key, $default = null) {
        $value = getenv($key);
        if ($value === false || $value === '') {
            return $default;
        }
        return $value;
    }
}

// ---------------------------------------------------------------------------
// Database Configuration
// ---------------------------------------------------------------------------
if (!defined('DB_HOST'))    define('DB_HOST', ivorypos_env('IVORYPOS_DB_HOST', '127.0.0.1'));
if (!defined('DB_PORT'))    define('DB_PORT', (int) ivorypos_env('IVORYPOS_DB_PORT', 3306));
if (!defined('DB_NAME'))    define('DB_NAME', ivorypos_env('IVORYPOS_DB_NAME', 'ivorypos'));
if (!defined('DB_USER'))    define('DB_USER', ivorypos_env('IVORYPOS_DB_USER', 'root'));
if (!defined('DB_PASS'))    define('DB_PASS', ivorypos_env('IVORYPOS_DB_PASS', ''));
if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');

// ---------------------------------------------------------------------------
// Base URL auto-detection
//
// Works whether the app is served at the web root
//   (php -S 127.0.0.1:8080 -t "<project root>"), i.e. http://127.0.0.1:8080/ivorypos
// or from a XAMPP sub-folder (http://localhost/ivorypos).
// Set IVORYPOS_BASE_URL to force a specific value (e.g. behind a proxy).
// ---------------------------------------------------------------------------
if (!function_exists('ivorypos_detect_base_url')) {
    function ivorypos_detect_base_url() {
        $override = ivorypos_env('IVORYPOS_BASE_URL');
        if ($override) {
            return rtrim($override, '/');
        }

        $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
        $scheme = $https ? 'https' : 'http';

        $host = $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost');
        if (!preg_match('/^[A-Za-z0-9\.\-\[\]:]+$/', $host)) {
            $host = 'localhost';
        }

        // Absolute path to the application root (the folder that holds index.php).
        $appRoot = str_replace('\\', '/', dirname(__DIR__));
        $basePath = '';

        // Strategy 1: path of the app relative to the web server document root.
        $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
        if ($docRoot !== false) {
            $docRoot = str_replace('\\', '/', $docRoot);
            if (strpos($appRoot, $docRoot) === 0) {
                $basePath = substr($appRoot, strlen($docRoot));
            }
        }

        // Strategy 2 (fallback): strip the running script's path from SCRIPT_NAME.
        if ($basePath === '') {
            $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
            $scriptFile = str_replace('\\', '/', (string) realpath($_SERVER['SCRIPT_FILENAME'] ?? ''));
            // SCRIPT_NAME is only meaningful here when it is a URL path (begins with "/").
            // Under the CLI it holds a filesystem path, so this strategy is skipped.
            if ($scriptName !== '' && $scriptName[0] === '/' && $scriptFile !== '' && strpos($scriptFile, $appRoot) === 0) {
                $rel = substr($scriptFile, strlen($appRoot)); // e.g. /modules/auth/login.php
                if ($rel !== '' && $rel !== '/' && substr($scriptName, -strlen($rel)) === $rel) {
                    $basePath = substr($scriptName, 0, strlen($scriptName) - strlen($rel));
                }
            }
        }

        return $scheme . '://' . $host . rtrim($basePath, '/');
    }
}

// ---------------------------------------------------------------------------
// Application Settings
// ---------------------------------------------------------------------------
if (!defined('APP_NAME'))    define('APP_NAME', 'IvoryPOS');
if (!defined('APP_VERSION')) define('APP_VERSION', '1.0.0');
if (!defined('BASE_URL'))    define('BASE_URL', ivorypos_detect_base_url());
if (!defined('UPLOAD_PATH')) define('UPLOAD_PATH', dirname(__DIR__) . '/uploads/');
if (!defined('UPLOAD_DIR'))  define('UPLOAD_DIR', UPLOAD_PATH);
if (!defined('UPLOAD_URL'))  define('UPLOAD_URL', BASE_URL . '/uploads/');

// Session Settings (must be set before session_start() - guard for early-started sessions)
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_secure', strpos(BASE_URL, 'https://') === 0 ? '1' : '0');
}

// Debug / error reporting. Defaults to ON for local use.
// Set IVORYPOS_DEBUG=0 (or change the default below) for production.
if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', (bool) ivorypos_env('IVORYPOS_DEBUG', true));
}
error_reporting(APP_DEBUG ? E_ALL : (E_ALL & ~E_DEPRECATED));
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');

// Timezone
date_default_timezone_set(ivorypos_env('IVORYPOS_TIMEZONE', 'America/New_York'));

// Pagination
if (!defined('ITEMS_PER_PAGE')) define('ITEMS_PER_PAGE', 20);

// Receipt Settings
if (!defined('RECEIPT_WIDTH_MM')) define('RECEIPT_WIDTH_MM', 80); // POS receipt width in mm
