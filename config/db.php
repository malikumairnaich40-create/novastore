<?php
/**
 * Database Connection Handler (PDO Singleton)
 *
 * Reads credentials from environment variables (.env) with safe local defaults.
 */

class Database {
    private static ?PDO $instance = null;

    /**
     * Get the PDO Database Instance
     */
    public static function getConnection(): PDO {
        if (self::$instance === null) {
            $host    = getenv('DB_HOST') ?: '127.0.0.1';
            $port    = getenv('DB_PORT') ?: '3306';
            $dbName  = getenv('DB_NAME') ?: 'ecommerce_db';
            $user    = getenv('DB_USER') ?: 'root';
            $pass    = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';
            $charset = 'utf8mb4';

            $dsn = "mysql:host={$host};port={$port};dbname={$dbName};charset={$charset}";

            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
            ];

            try {
                self::$instance = new PDO($dsn, $user, $pass, $options);
            } catch (PDOException $e) {
                error_log('Database Connection Failed: ' . $e->getMessage());
                http_response_code(500);
                die("<div style='font-family: system-ui, sans-serif; padding: 2rem; background: #fff5f5; border: 1px solid #feb2b2; border-radius: 12px; max-width: 560px; margin: 48px auto; color: #9b2c2c;'>
                        <h3 style='margin-top: 0;'>Service Temporarily Unavailable</h3>
                        <p style='font-size: 14px; color: #4a5568; margin-bottom: 0;'>We are unable to connect to the database right now. Please try again later or contact the site administrator.</p>
                     </div>");
            }
        }

        return self::$instance;
    }

    // Prevent direct instantiation & cloning
    private function __construct() {}
    private function __clone() {}
}
