<?php
/**
 * Application Configuration & Initialization
 */

// Load optional .env file if present (KEY=VALUE)
$envFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
if (is_file($envFile) && is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v, " \t\n\r\0\x0B\"'");
        if ($k !== '' && getenv($k) === false) {
            putenv("$k=$v");
            $_ENV[$k] = $v;
        }
    }
}

$isHttps = (
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
    (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) ||
    (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
);

// Start hardened session if not active
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Application & Store Constants (override via .env)
define('APP_NAME', getenv('APP_NAME') ?: 'NovaStore');
define('APP_TAGLINE', getenv('APP_TAGLINE') ?: 'Premium Multi-Category Store');
define('APP_SUPPORT_PHONE', getenv('APP_SUPPORT_PHONE') ?: '03117857616');
define('APP_WHATSAPP_NUMBER', getenv('APP_WHATSAPP_NUMBER') ?: '923117857616');
define('APP_BILLING_EMAIL', getenv('APP_BILLING_EMAIL') ?: 'malikumairnaich40@gmail.com');
define('APP_ADDRESS', getenv('APP_ADDRESS') ?: 'Pakistan • Worldwide Delivery');
define('APP_CURRENCY_CODE', getenv('APP_CURRENCY_CODE') ?: 'PKR');
$rawCurrencySymbol = getenv('CURRENCY_SYMBOL');
$allowedCurrencySymbols = ['Rs.', 'Rs. ', 'PKR ', 'PKR', '$', '€', '£', 'AED ', 'SAR ', '₹'];
// Strictly allow only valid currency symbols (never numeric/corrupt env values)
if ($rawCurrencySymbol === false || !in_array($rawCurrencySymbol, $allowedCurrencySymbols, true)) {
    $resolvedCurrencySymbol = 'Rs. ';
} else {
    $resolvedCurrencySymbol = $rawCurrencySymbol;
}
define('CURRENCY_SYMBOL', $resolvedCurrencySymbol);
define('TAX_RATE', getenv('TAX_RATE') !== false ? (float)getenv('TAX_RATE') : 0.08);
$rawFreeShip = getenv('FREE_SHIPPING_THRESHOLD');
define('FREE_SHIPPING_THRESHOLD', ($rawFreeShip !== false && (float)$rawFreeShip >= 500) ? (float)$rawFreeShip : 5000.00);
define('FLAT_SHIPPING_FEE', getenv('FLAT_SHIPPING_FEE') !== false ? (float)getenv('FLAT_SHIPPING_FEE') : 250.00);

// Show "This Website Is For Sale" banner & "Buy This Project" button on every page
// Set FOR_SALE_MODE=false in .env after selling/handing over to a buyer.
define('FOR_SALE_MODE', getenv('FOR_SALE_MODE') !== false ? filter_var(getenv('FOR_SALE_MODE'), FILTER_VALIDATE_BOOLEAN) : true);

// Directory Paths
define('BASE_PATH', dirname(__DIR__));
define('UPLOAD_DIR', BASE_PATH . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR);

// Dynamically compute BASE_URL for ANY subfolder name or virtual host root
if (getenv('APP_URL')) {
    define('BASE_URL', rtrim(getenv('APP_URL'), '/'));
} else {
    $protocol = $isHttps ? 'https://' : 'http://';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
    $appRoot = realpath(BASE_PATH) ?: BASE_PATH;

    $rootSubfolder = '';
    if ($docRoot !== '') {
        $normDoc = rtrim(str_replace('\\', '/', $docRoot), '/');
        $normApp = rtrim(str_replace('\\', '/', $appRoot), '/');
        if (stripos($normApp, $normDoc) === 0) {
            $rel = substr($normApp, strlen($normDoc));
            $rootSubfolder = $rel !== '' ? '/' . trim($rel, '/') : '';
        }
    }

    define('BASE_URL', $protocol . $host . $rootSubfolder);
}

// Include Database (auto-boots embedded SQLite without requiring MySQL!)
require_once __DIR__ . '/db.php';

// DEMO_MODE: honor APP_DEMO_MODE if explicitly set in .env;
// otherwise enable automatically for zero-setup SQLite client demos.
if (getenv('APP_DEMO_MODE') !== false) {
    define('DEMO_MODE', filter_var(getenv('APP_DEMO_MODE'), FILTER_VALIDATE_BOOLEAN));
} else {
    define('DEMO_MODE', Database::isAutoDemoMode());
}

// Include Global Functions
require_once BASE_PATH . '/includes/functions.php';
