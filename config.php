<?php
/**
 * Configuration File — Sistema de Tickets
 */

if (!function_exists('mysqli_connect')) {
    die('Error: PHP mysqli extension is required.');
}

// ── Soporte para .env local
$envFile = __DIR__ . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (strpos($line, '#') === 0 || strpos($line, '=') === false)
            continue;
        list($name, $value) = explode('=', $line, 2);
        $name = trim($name);
        $value = trim(trim($value), '"\'');
        putenv(sprintf('%s=%s', $name, $value));
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
    }
}

function get_env($key, $default = null)
{
    if (isset($_ENV[$key]) && $_ENV[$key] !== '')
        return $_ENV[$key];
    $val = getenv($key);
    if ($val !== false && $val !== '')
        return $val;
    if (isset($_SERVER[$key]) && $_SERVER[$key] !== '')
        return $_SERVER[$key];
    return $default;
}


// ── Base de datos
define('DB_HOST', get_env('DB_HOST', '127.0.0.1'));
define('DB_PORT', get_env('DB_PORT', '3306'));
define('DB_USER', get_env('DB_USER', ''));
define('DB_PASS', get_env('DB_PASS', ''));
define('DB_NAME', get_env('DB_NAME', ''));

// ── Aplicación
define('APP_NAME', get_env('APP_NAME', 'Sistema de Tickets'));
define('TIMEZONE', 'America/Bogota');

// APP_DEBUG: true = stack trace en pantalla (solo desarrollo) | false = página amigable + log
define('APP_DEBUG', false);

// HIDE_URLS: true = oculta los parámetros de la URL usando un hash (#), false = URLs normales
define('HIDE_URLS', false);

// CHRISTMAS_THEME: true = nieve sutil y gorrito navideño en el logo | false = diseño normal
define('CHRISTMAS_THEME', true);

// ── Notificaciones de error: email del admin para alertas de errores críticos
define('ERROR_NOTIFY_EMAIL', get_env('ERROR_NOTIFY_EMAIL', ''));

// ── Resend API (envío vía HTTP REST sin necesidad de puertos SMTP)
define('RESEND_API_KEY', get_env('RESEND_API_KEY', ''));
define('RESEND_FROM', get_env('RESEND_FROM', 'onboarding@resend.dev'));

// ── SMTP de emergencia (usado cuando la DB está caída)
// Gmail: crea una contraseña de aplicación en https://myaccount.google.com/apppasswords
define('SMTP_HOST', get_env('SMTP_HOST', ''));
define('SMTP_PORT', (int) get_env('SMTP_PORT', 587));
define('SMTP_SECURE', get_env('SMTP_SECURE', 'tls'));
define('SMTP_USER', get_env('SMTP_USER', ''));
define('SMTP_PASS', get_env('SMTP_PASS', ''));
define('MAIL_FROM', get_env('MAIL_FROM', ''));
define('MAIL_FROM_NAME', get_env('MAIL_FROM_NAME', APP_NAME));

// ── Seguridad
define('SECRET_KEY', get_env('SECRET_KEY', ''));
define('CSRF_TIMEOUT', 3600);
define('SESSION_LIFETIME', 86400);

// ── Web Push (PWA Notificaciones)
define('VAPID_PUBLIC_KEY', get_env('VAPID_PUBLIC_KEY', 'BLm6QC8t7FWn4vSIj7oj6VLlUzxE1t7JoP_QVA4DaSIW6X7KUc7xTbcalGFgQ0a_SZ8pzR1EOifcfC8ZJFqy6-w'));
define('VAPID_PRIVATE_KEY', get_env('VAPID_PRIVATE_KEY', 'BZpeLM9ff93nq7JEZyKkE9srYn2ANJ-lprrSpuzynac'));
define('VAPID_SUBJECT', get_env('VAPID_SUBJECT', 'mailto:dominguezf225@gmail.com'));

// ── Detección HTTPS (directo o detrás de Nginx Proxy Manager)
$isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443')
    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');

// ── APP_URL (calculado dinámicamente desde DOCUMENT_ROOT)
$__appUrl = 'http://localhost/sistema-tickets';
if (!empty($_SERVER['HTTP_HOST'])) {
    $scheme = $isSecure ? 'https' : 'http';
    $host = (string) $_SERVER['HTTP_HOST'];
    $docRootReal = ($r = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '')) !== '' ? realpath($r) : false;
    $projectReal = realpath(__DIR__);

    if ($docRootReal && $projectReal) {
        $docRootReal = str_replace('\\', '/', $docRootReal);
        $projectReal = str_replace('\\', '/', $projectReal);
        if (stripos($projectReal, $docRootReal) === 0) {
            $rel = '/' . ltrim(substr($projectReal, strlen($docRootReal)), '/');
            $__appUrl = $scheme . '://' . $host . rtrim($rel, '/');
        } else {
            $__appUrl = $scheme . '://' . $host;
        }
    } else {
        $__appUrl = $scheme . '://' . $host;
    }
}
define('APP_URL', $__appUrl);
define('ATTACHMENTS_DIR', __DIR__ . '/upload/uploads/attachments');

date_default_timezone_set(TIMEZONE);

// ── Error Handler (antes de sesión y DB para capturar todo)
require_once __DIR__ . '/includes/Logger.php';
require_once __DIR__ . '/includes/ErrorHandler.php';
ErrorHandler::register();

// Bloquear PATH_INFO (/script.php/ruta) → devuelve 404 amigable
if (!empty($_SERVER['PATH_INFO']) && php_sapi_name() !== 'cli') {
    $code = ErrorHandler::generateErrorCode();
    ErrorHandler::logError($code, [
        'type' => 'HTTP404',
        'errno' => 404,
        'message' => 'PATH_INFO no permitido: ' . $_SERVER['PATH_INFO'],
        'file' => $_SERVER['SCRIPT_NAME'] ?? '',
        'line' => 0,
    ]);
    ErrorHandler::renderErrorPage(404, $code);
}

// ── Sesión
if (session_status() === PHP_SESSION_NONE) {
    if (!headers_sent()) {
        session_set_cookie_params([
            'lifetime' => SESSION_LIFETIME,
            'path' => '/',
            'domain' => '',
            'secure' => $isSecure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    } else {
        @session_start();
    }
}

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ── Base de datos
if (!defined('SKIP_DB_CONNECTION') || !SKIP_DB_CONNECTION) {
    try {
        $mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
        if ($mysqli->connect_error) {
            throw new RuntimeException('Database connection failed: ' . $mysqli->connect_error, 503);
        }
        $mysqli->set_charset('utf8mb4');
    } catch (Exception $e) {
        ErrorHandler::handleException($e);
    }
}

// ── Composer autoloader
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

// ── Autoloader (includes/)
spl_autoload_register(function ($class) {
    $classPath = str_replace('\\', '/', $class);
    $file = __DIR__ . '/includes/' . $classPath . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

// ── Validar timeout de sesión
if (isset($_SESSION['user_login_time'])) {
    if (time() - $_SESSION['user_login_time'] > SESSION_LIFETIME) {
        session_destroy();
        header('Location: login.php?msg=session_expired');
        exit;
    } else {
        $_SESSION['user_login_time'] = time();
    }
}