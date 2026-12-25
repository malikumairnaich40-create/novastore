<?php
/**
 * Database Connection Handler (PDO Singleton)
 *
 * Works with ZERO MySQL setup on Hostinger or any PHP 8 host:
 *   1. If .env explicitly sets MySQL credentials (or DB_DRIVER=mysql), uses MySQL.
 *   2. Otherwise automatically boots embedded SQLite (storage/novastore.sqlite),
 *      falling back to sys_get_temp_dir() and finally :memory: so the demo site
 *      never shows "Service Temporarily Unavailable" on read-only hosts.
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
                    // In "auto" mode fall back gracefully to embedded SQLite
                }
            }

            try {
                self::$instance = self::connectSqlite();
                self::$driver = 'sqlite';
                self::$usingAutoDemo = ($configuredDriver !== 'mysql');
                return self::$instance;
            } catch (Throwable $e) {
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

        return new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
        ]);
    }

    private static function connectSqlite(): PDO {
        if (!extension_loaded('pdo_sqlite')) {
            throw new RuntimeException('The pdo_sqlite PHP extension is not enabled.');
        }

        $storageDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage';
        $candidates = [];

        if (getenv('SQLITE_PATH')) {
            $candidates[] = (string)getenv('SQLITE_PATH');
        } else {
            if (!is_dir($storageDir)) {
                @mkdir($storageDir, 0755, true);
            }
            $candidates[] = $storageDir . DIRECTORY_SEPARATOR . 'novastore.sqlite';
            $candidates[] = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'novastore_demo.sqlite';
            $candidates[] = ':memory:';
        }

        require_once __DIR__ . '/sqlite_seed.php';
        $lastError = null;

        foreach ($candidates as $dbPath) {
            try {
                if ($dbPath !== ':memory:') {
                    $dir = dirname($dbPath);
                    if (!is_dir($dir) || !is_writable($dir)) {
                        continue;
                    }
                }

                $pdo = new PDO('sqlite:' . $dbPath, null, null, [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]);

                $pdo->exec('PRAGMA foreign_keys = ON;');
                $pdo->exec('PRAGMA busy_timeout = 5000;');
                initialize_sqlite_database($pdo);

                return $pdo;
            } catch (Throwable $e) {
                $lastError = $e;
                error_log("SQLite candidate failed ({$dbPath}): " . $e->getMessage());
            }
        }

        throw $lastError ?? new RuntimeException('No writable SQLite location available.');
    }

    private static function renderFatalError(): void {
        $phone = defined('APP_SUPPORT_PHONE') ? htmlspecialchars(APP_SUPPORT_PHONE, ENT_QUOTES, 'UTF-8') : '03117857616';
        $wa = defined('APP_WHATSAPP_NUMBER') ? preg_replace('/\D/', '', APP_WHATSAPP_NUMBER) : '923117857616';
        $email = defined('APP_BILLING_EMAIL') ? htmlspecialchars(APP_BILLING_EMAIL, ENT_QUOTES, 'UTF-8') : 'malikumairnaich40@gmail.com';
        http_response_code(500);
        die("<div style='font-family: system-ui, sans-serif; padding: 2rem; background: #fff5f5; border: 1px solid #feb2b2; border-radius: 12px; max-width: 560px; margin: 48px auto; color: #9b2c2c;'>
                <h3 style='margin-top: 0;'>Database Extension Required</h3>
                <p style='font-size: 14px; color: #4a5568;'>Please enable <code>pdo_sqlite</code> in Hostinger PHP settings (or configure MySQL in <code>.env</code>).</p>
                <p style='font-size: 13px; color: #4a5568; margin-bottom: 0;'>Contact: <a href='https://wa.me/{$wa}'>WhatsApp {$phone}</a> | <a href='mailto:{$email}'>{$email}</a></p>
             </div>");
    }

    private function __construct() {}
    private function __clone() {}
}
