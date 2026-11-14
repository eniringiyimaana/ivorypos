<?php
/**
 * IvoryPOS - Database Connection
 *
 * Single PDO connection (with prepared statements) used by the whole app.
 * All settings come from includes/config.php.
 */

require_once __DIR__ . '/config.php';

class Database {
    private static $instance = null;
    private $pdo;

    private function __construct() {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 5,
            ];

            $this->pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log('IvoryPOS database connection error: ' . $e->getMessage());

            $hint = 'Check DB_HOST / DB_PORT / DB_USER / DB_PASS in includes/config.php '
                  . '(or the IVORYPOS_DB_* environment variables) and make sure the '
                  . 'MariaDB/MySQL service is running.';

            $message = 'Database connection failed. ' . $hint;
            if (defined('APP_DEBUG') && APP_DEBUG) {
                $message .= ' Details: ' . $e->getMessage();
            }

            if (PHP_SAPI !== 'cli') {
                http_response_code(500);
            }
            die($message);
        }
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getConnection() {
        return $this->pdo;
    }
}

// Helper function to get DB connection
function getDB() {
    return Database::getInstance()->getConnection();
}
