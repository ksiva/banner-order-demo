<?php
declare(strict_types=1);

namespace Banner;

use PDO;

/** Wiring: config, database, session, CSRF, escaping. */
final class App
{
    private static ?array $config = null;
    private static ?Store $store = null;

    public static function config(): array
    {
        if (self::$config === null) {
            $file = getenv('BANNER_CONFIG') ?: dirname(__DIR__) . '/config.php'; // BANNER_CONFIG: e.g. a staging copy
            if (!is_file($file)) {
                http_response_code(500);
                exit('Missing config.php: copy config.sample.php to config.php and fill in your database details.');
            }
            self::$config = require $file;
        }
        return self::$config;
    }

    public static function store(): Store
    {
        if (self::$store === null) {
            $c = self::config()['db'];
            $pdo = new PDO($c['dsn'], $c['user'] ?? null, $c['pass'] ?? null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            self::$store = new Store($pdo, self::config()['table_prefix'] ?? 'banner_');
        }
        return self::$store;
    }

    public static function storageDir(): string
    {
        return rtrim(self::config()['storage_dir'], '/\\');
    }

    /** URL of the folder that holds banner.php, e.g. "/banner/". */
    public static function baseUrl(): string
    {
        return self::config()['base_url'] ?? '/';
    }

    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        // Empty = PHP's default session (your shop's own), so the cart hook and your header see the same session.
        $name = (string) (self::config()['session_name'] ?? '');
        if ($name !== '') {
            session_name($name);
        }
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
        session_start();
    }

    public static function csrfToken(): string
    {
        self::startSession();
        if (empty($_SESSION['banner_csrf'])) {
            $_SESSION['banner_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['banner_csrf'];
    }

    public static function csrfField(): string
    {
        return '<input type="hidden" name="csrf" value="' . h(self::csrfToken()) . '">';
    }

    public static function checkCsrf(): bool
    {
        self::startSession();
        $sent = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        return is_string($sent) && !empty($_SESSION['banner_csrf']) && hash_equals($_SESSION['banner_csrf'], $sent);
    }

    public static function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function securityHeaders(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('X-Frame-Options: SAMEORIGIN');
    }
}

/** HTML-escape. */
function h(string|int|null $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
