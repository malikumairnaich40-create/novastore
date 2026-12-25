<?php
/**
 * Database Connection Handler (PDO Singleton)
 *
 * Supports ZERO-SETUP embedded SQLite mode (works out of the box on Hostinger
 * or any PHP host without creating a MySQL database!) and MySQL via .env.
 *
 * DB_DRIVER values:
 *   - "auto"   (default): uses MySQL only when DB_NAME/DB_USER/DB_PASS are explicitly configured in .env;
 *                         otherwise automatically boots an embedded SQLite database with sample data.
 *   - "sqlite"          : always uses embedded SQLite (storage/novastore.sqlite).
 *   - "mysql"           : strictly uses MySQL with DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS.
 */

class Database {
    private static ?PDO $instance = null;
    private static string $driver = 'sqlite';
    private static bool $usingAutoDemo = false;

    public static function getDriver(): string {
        if (self::$instance === null) {
            self::getConnection();
        }
        return self::$driver;
    }

    public static function isAutoDemoMode(): bool {
        if (self::$instance === null) {
            self::getConnection();
        }
        return self::$usingAutoDemo;
    }

    public static function getConnection(): PDO {
        if (self::$instance === null) {
            $configuredDriver = strtolower(trim((string)(getenv('DB_DRIVER') ?: 'auto')));

            $hasMysqlEnv = (
                getenv('DB_HOST') !== false ||
                getenv('DB_NAME') !== false ||
                getenv('DB_USER') !== false ||
                (getenv('DB_PASS') !== false && getenv('DB_PASS') !== '')
            );

            $useMysql = false;
            if ($configuredDriver === 'mysql') {
                $useMysql = true;
            } elseif ($configuredDriver === 'auto' && $hasMysqlEnv) {
                $useMysql = true;
            }

            if ($useMysql) {
                try {
                    self::$instance = self::connectMysql();
                    self::$driver = 'mysql';
                    self::$usingAutoDemo = false;
                    return self::$instance;
                } catch (PDOException $e) {
                    error_log('MySQL Connection Failed: ' . $e->getMessage());
                    if ($configuredDriver === 'mysql') {
                        self::renderFatalError();
                    }
                    // In "auto" mode fall back gracefully to embedded SQLite so the site stays live
                }
            }

            try {
                self::$instance = self::connectSqlite();
                self::$driver = 'sqlite';
                self::$usingAutoDemo = ($configuredDriver !== 'mysql');
                return self::$instance;
            } catch (Exception $e) {
                error_log('SQLite Initialization Failed: ' . $e->getMessage());
                self::renderFatalError();
            }
        }

        return self::$instance;
    }

    private static function connectMysql(): PDO {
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

        return new PDO($dsn, $user, $pass, $options);
    }

    private static function connectSqlite(): PDO {
        $storageDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage';
        if (!is_dir($storageDir)) {
            @mkdir($storageDir, 0755, true);
        }

        $dbPath = getenv('SQLITE_PATH') ?: ($storageDir . DIRECTORY_SEPARATOR . 'novastore.sqlite');

        // Fall back to system temp dir if hosting folder is read-only
        if ((!is_dir(dirname($dbPath)) || !is_writable(dirname($dbPath))) && getenv('SQLITE_PATH') === false) {
            $dbPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'novastore_demo.sqlite';
        }

        $pdo = new PDO('sqlite:' . $dbPath, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        $pdo->exec('PRAGMA foreign_keys = ON;');
        $pdo->exec('PRAGMA busy_timeout = 5000;');

        require_once __DIR__ . '/sqlite_seed.php';
        initialize_sqlite_database($pdo);

        return $pdo;
    }

    private static function renderFatalError(): void {
        http_response_code(500);
        die("<div style='font-family: system-ui, sans-serif; padding: 2rem; background: #fff5f5; border: 1px solid #feb2b2; border-radius: 12px; max-width: 560px; margin: 48px auto; color: #9b2c2c;'>
                <h3 style='margin-top: 0;'>Service Temporarily Unavailable</h3>
                <p style='font-size: 14px; color: #4a5568; margin-bottom: 0;'>We are unable to connect to the database right now. Please try again later or contact the site administrator.</p>
             </div>");
    }

    private function __construct() {}
    private function __clone() {}
}
