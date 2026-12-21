<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Shanghai');

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

/**
 * 解析仓库根目录的 .env（位于 public/ 之外，不可被 Web 访问）。
 */
function env_load(string $file): array
{
    $env = [];
    if (!is_file($file)) {
        return $env;
    }
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        [$key, $value] = array_pad(explode('=', $line, 2), 2, '');
        $env[trim($key)] = trim($value, " \t\"'");
    }
    return $env;
}

$GLOBALS['ENV'] = env_load(dirname(__DIR__, 3) . '/.env');

function env(string $key, ?string $default = null): ?string
{
    return $GLOBALS['ENV'][$key] ?? $default;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        env('DB_HOST', '127.0.0.1'),
        env('DB_PORT', '3306'),
        env('DB_NAME', '')
    );
    $pdo = new PDO($dsn, env('DB_USER', ''), env('DB_PASS', ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

function json_input(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '', true);
    return is_array($data) ? $data : [];
}

function json_out($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function require_method(string $method): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== $method) {
        json_out(['error' => 'Method Not Allowed'], 405);
    }
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'secure' => $https,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function current_user(): ?array
{
    $startedHere = false;
    if (session_status() !== PHP_SESSION_ACTIVE) {
        // 没有 session cookie 的访客直接视为未登录，不创建空 session 文件
        $sessionName = session_name();
        if (!isset($_COOKIE[$sessionName]) || $_COOKIE[$sessionName] === '') {
            return null;
        }
        start_session();
        $startedHere = true;
    }
    $uid = $_SESSION['uid'] ?? null;
    // 登录态只读：拿到 uid 后立即释放 session 文件锁，避免同一用户并发请求被串行化
    if ($startedHere && session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    if (!$uid) {
        return null;
    }
    try {
        $stmt = db()->prepare('SELECT id, username, avatar, created_at FROM users WHERE id = ?');
        $stmt->execute([$uid]);
        $user = $stmt->fetch();
    } catch (Throwable $e) {
        // 未执行 006_avatar.sql 迁移时兼容旧结构
        $stmt = db()->prepare('SELECT id, username, created_at FROM users WHERE id = ?');
        $stmt->execute([$uid]);
        $user = $stmt->fetch();
        if ($user) {
            $user['avatar'] = null;
        }
    }
    return $user ?: null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        json_out(['error' => '未登录'], 401);
    }
    return $user;
}

set_exception_handler(function (Throwable $e): void {
    error_log('[api] ' . $e->getMessage());
    json_out(['error' => '服务器错误'], 500);
});
