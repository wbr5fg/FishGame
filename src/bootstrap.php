<?php
/**
 * Shared setup: configuration, database connection, sessions, CSRF,
 * output escaping, security headers and small helpers.
 */
declare(strict_types=1);

// ---------------------------------------------------------------------
// Configuration (from environment variables — never hard-code secrets)
// ---------------------------------------------------------------------
const MAX_FISH        = 10;   // fishbowl size (also enforced by trigger)
const MAX_SCHOOL_FISH = 5;    // fish per school (also enforced by trigger)
const SESSION_IDLE    = 7200; // seconds before an idle session expires

$isProd = getenv('GAE_ENV') === 'standard' || getenv('APP_ENV') === 'production';
ini_set('display_errors', $isProd ? '0' : '1');
ini_set('log_errors', '1');
error_reporting(E_ALL);

function env(string $key, ?string $default = null): ?string
{
    $v = getenv($key);
    return ($v === false || $v === '') ? $default : $v;
}

// ---------------------------------------------------------------------
// Database
// ---------------------------------------------------------------------
/**
 * Database connection. $who picks the MySQL account:
 *   'app'   -> fishgame_app   (player pages; least privilege for a player)
 *   'admin' -> fishgame_admin (moderation pages; read + reset names + delete players)
 */
function db(string $who = 'app'): PDO
{
    static $pool = [];
    if (isset($pool[$who])) {
        return $pool[$who];
    }
    [$user, $pass] = $who === 'admin'
        ? [env('DB_ADMIN_USER', 'fishgame_admin'), env('DB_ADMIN_PASS', '')]
        : [env('DB_USER', 'fishgame_app'), env('DB_PASS', '')];
    $name = env('DB_NAME', 'fishgame');
    $socket = env('DB_SOCKET');                     // e.g. /cloudsql/project:region:instance
    $dsn = $socket
        ? "mysql:unix_socket={$socket};dbname={$name};charset=utf8mb4"
        : 'mysql:host=' . env('DB_HOST', '127.0.0.1') . ';port=' . env('DB_PORT', '3306')
          . ";dbname={$name};charset=utf8mb4";

    return $pool[$who] = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,   // real server-side prepared statements
        PDO::ATTR_STRINGIFY_FETCHES  => false,
        // Store every time in UTC (e.g. battle.battledAt's CURRENT_TIMESTAMP default);
        // local_time() converts to Eastern Time for display. PHP 8.4+ renamed the
        // constant (the old name is deprecated from 8.5); App Engine runs 8.3.
        (defined('Pdo\Mysql::ATTR_INIT_COMMAND') ? Pdo\Mysql::ATTR_INIT_COMMAND : PDO::MYSQL_ATTR_INIT_COMMAND)
                                     => "SET time_zone = '+00:00'",
    ]);
}

/** Run $fn inside a transaction; roll back on any exception. */
function tx(callable $fn, string $who = 'app')
{
    $pdo = db($who);
    $pdo->beginTransaction();
    try {
        $result = $fn($pdo);
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** A user-facing game rule was broken (safe to show the message). */
final class GameError extends RuntimeException {}

/**
 * Turn an exception into a message that is safe to show a player.
 * Trigger errors (SQLSTATE 45000) carry our own friendly text; anything
 * else is logged and replaced with a generic message so no SQL details leak.
 */
function friendly_error(Throwable $e): string
{
    if ($e instanceof GameError) {
        return $e->getMessage();
    }
    if ($e instanceof PDOException) {
        $state = $e->errorInfo[0] ?? '';
        $code  = $e->errorInfo[1] ?? 0;
        if ($state === '45000') {
            return (string)($e->errorInfo[2] ?? 'That action is not allowed.');
        }
        if ($code === 1062) {
            return 'That name is already taken.';
        }
        if ($code === 1142 || $code === 1143) {
            error_log('[fishgame] permission denied: ' . $e->getMessage());
            return 'You are not allowed to do that.';
        }
        if ($code === 3819) {
            return 'That value is not allowed.';
        }
    }
    error_log('[fishgame] ' . get_class($e) . ': ' . $e->getMessage());
    return 'Something went wrong. Please try again.';
}

/** Escape a value for use in a LIKE pattern. */
function like_escape(string $s): string
{
    return '%' . addcslashes($s, '%_\\') . '%';
}

// ---------------------------------------------------------------------
// Sessions
// ---------------------------------------------------------------------
function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function start_session(): void
{
    session_name('fishgame');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();

    $now = time();
    if (isset($_SESSION['last_seen']) && $now - $_SESSION['last_seen'] > SESSION_IDLE) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['last_seen'] = $now;
}

function current_user_id(): ?int
{
    return isset($_SESSION['uid']) ? (int)$_SESSION['uid'] : null;
}

function current_user(): ?array
{
    static $cache = null;
    $uid = current_user_id();
    if ($uid === null) {
        return null;
    }
    if ($cache === null) {
        $st = db()->prepare('SELECT userID, displayName, fishCount, isAdmin, lastRestAt, catchProgress FROM `user` WHERE userID = ?');
        $st->execute([$uid]);
        $cache = $st->fetch() ?: null;
        if ($cache === null) {            // account was deleted in another session
            logout_user();
        }
    }
    return $cache;
}

function login_user(int $uid): void
{
    session_regenerate_id(true);          // prevent session fixation
    $_SESSION['uid'] = $uid;
    unset($_SESSION['battle'], $_SESSION['cast']);
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function require_login(): int
{
    $uid = current_user_id();
    if ($uid === null || current_user() === null) {
        if (is_api_request()) {
            json_out(['error' => 'Please log in again.'], 401);
        }
        redirect('/login');
    }
    return $uid;
}

/** Admin pages: the admin flag is re-read from the database on every request. */
function require_admin(): int
{
    $uid = require_login();
    if ((int)current_user()['isAdmin'] !== 1) {
        http_response_code(403);
        render('error', ['message' => 'That page is for admins only.'], 'Forbidden');
    }
    return $uid;
}

// ---------------------------------------------------------------------
// CSRF protection: every state-changing request must carry the token,
// either as a hidden form field or as an X-CSRF-Token header (fetch).
// ---------------------------------------------------------------------
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . h(csrf_token()) . '">';
}

function csrf_check(): void
{
    $sent = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        if (is_api_request()) {
            json_out(['error' => 'Your session expired. Reload the page.'], 403);
        }
        http_response_code(403);
        exit('Invalid form token. Go back, reload the page and try again.');
    }
}

// ---------------------------------------------------------------------
// Output helpers
// ---------------------------------------------------------------------
function h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function send_security_headers(): void
{
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; "
        . "style-src 'self' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; "
        . "script-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

function is_api_request(): bool
{
    return str_starts_with(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/api/');
}

function redirect(string $path): never
{
    // Only same-site absolute paths, so this can't become an open redirect.
    if (!preg_match('#^/[A-Za-z0-9/_\-?=&.%]*$#', $path) || str_starts_with($path, '//')) {
        $path = '/';
    }
    header('Location: ' . $path, true, 303);
    exit;
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = [$type, $msg];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function json_out(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/** JSON body of a fetch() POST. */
function json_body(): array
{
    $raw = file_get_contents('php://input', false, null, 0, 10000);
    $data = json_decode($raw ?: '[]', true);
    return is_array($data) ? $data : [];
}

function post_str(string $key, int $maxLen = 100): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $maxLen) : '';
}

function post_int(string $key): int
{
    $v = $_POST[$key] ?? '';
    return (is_string($v) && ctype_digit($v)) ? (int)$v : 0;
}

function get_str(string $key, int $maxLen = 50): string
{
    $v = $_GET[$key] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $maxLen) : '';
}

/** Render a view inside the page layout. */
function render(string $view, array $vars = [], string $title = 'Bait & Tackle'): never
{
    $user = current_user();
    $flashes = take_flashes();
    extract($vars, EXTR_SKIP);
    ob_start();
    require __DIR__ . '/views/' . $view . '.php';
    $content = ob_get_clean();
    require __DIR__ . '/views/layout.php';
    exit;
}

/** DB timestamps are UTC; show them in the game's time zone (APP_TIMEZONE). */
function local_time(string $utc): string
{
    $d = new DateTime($utc, new DateTimeZone('UTC'));
    $d->setTimezone(new DateTimeZone(env('APP_TIMEZONE', 'America/New_York')));
    return $d->format('M j, g:i a');
}

/** Validate a fish or school name typed by a player. */
function clean_name(string $name, string $what): string
{
    $name = preg_replace('/\s+/u', ' ', trim($name));
    if ($name === '' || mb_strlen($name) > 30) {
        throw new GameError("$what must be 1–30 characters.");
    }
    if (!preg_match('/^[\p{L}\p{N} \'\-_.!?]+$/u', $name)) {
        throw new GameError("$what can only use letters, numbers, spaces and ' - _ . ! ?");
    }
    return $name;
}
