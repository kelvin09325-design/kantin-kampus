<?php
declare(strict_types=1);

/**
 * Konfigurasi database, session, dan fungsi bantu bersama.
 * Ubah kredensial di bawah sesuai server (XAMPP/Laragon default: root tanpa password).
 * Bisa juga lewat environment variable KANTIN_DB_HOST, KANTIN_DB_NAME, KANTIN_DB_USER, KANTIN_DB_PASS.
 */
date_default_timezone_set('Asia/Jakarta');

define('DB_HOST', getenv('KANTIN_DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('KANTIN_DB_NAME') ?: 'db_kantin_kampus');
define('DB_USER', getenv('KANTIN_DB_USER') ?: 'root');
define('DB_PASS', getenv('KANTIN_DB_PASS') !== false ? getenv('KANTIN_DB_PASS') : '');

const PAYMENT_METHODS = ['tunai' => 'Tunai di Kasir', 'qris' => 'QRIS', 'ewallet' => 'E-Wallet'];
const CATEGORIES      = ['Makanan Berat', 'Minuman', 'Snack', 'Paket Hemat'];

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4, time_zone = '+07:00'",
                ]
            );
        } catch (PDOException $e) {
            error_log('DB connection failed: ' . $e->getMessage());
            http_response_code(500);
            $wantsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'json') || str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api');
            if ($wantsJson) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'Database tidak dapat dihubungi. Periksa config/database.php.']);
            } else {
                echo 'Database tidak dapat dihubungi. Periksa config/database.php dan pastikan db_kantin_kampus.sql sudah diimpor.';
            }
            exit;
        }
    }
    return $pdo;
}

/* ---------------- Session & keamanan ---------------- */

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_name('KANTINSESS');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function security_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

function csrf_token(): string
{
    start_secure_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_valid(): bool
{
    start_secure_session();
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? '');
    return !empty($_SESSION['csrf']) && is_string($sent) && hash_equals($_SESSION['csrf'], $sent);
}

/** Pengguna login saat ini (selalu dibaca ulang dari DB agar akun yang di-suspend langsung ditolak). */
function current_user(): ?array
{
    start_secure_session();
    $uid = $_SESSION['uid'] ?? null;
    if (!$uid) {
        return null;
    }
    static $cache = [];
    if (isset($cache[$uid])) {
        return $cache[$uid];
    }
    $st = db()->prepare(
        'SELECT u.id, u.role, u.full_name, u.email, u.status, t.id AS tenant_id, t.name AS tenant_name, t.commission_percent
         FROM users u LEFT JOIN tenants t ON t.user_id = u.id WHERE u.id = ?'
    );
    $st->execute([$uid]);
    $u = $st->fetch();
    if (!$u || $u['status'] !== 'active') {
        $_SESSION = [];
        return null;
    }
    return $cache[$uid] = $u;
}

/** Guard halaman HTML (redirect ke beranda bila tidak berhak). */
function require_role_page(string ...$roles): array
{
    security_headers();
    $u = current_user();
    if (!$u || !in_array($u['role'], $roles, true)) {
        header('Location: ' . app_root() . 'index.php');
        exit;
    }
    return $u;
}

/** Guard endpoint JSON. Untuk method selain GET wajib token CSRF. */
function require_role_api(string ...$roles): array
{
    security_headers();
    $u = current_user();
    if (!$u) {
        json_out(['ok' => false, 'error' => 'Sesi berakhir. Silakan login ulang.'], 401);
    }
    if (!in_array($u['role'], $roles, true)) {
        json_out(['ok' => false, 'error' => 'Anda tidak memiliki akses.'], 403);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'GET' && !csrf_valid()) {
        json_out(['ok' => false, 'error' => 'Token keamanan tidak valid. Muat ulang halaman.'], 419);
    }
    return $u;
}

/** Path root aplikasi relatif terhadap script (mis. "../" dari /admin). */
function app_root(): string
{
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $depth  = 0;
    foreach (['/admin/', '/tenant/', '/auth/', '/api/'] as $dir) {
        if (str_contains($script, $dir)) {
            $depth = 1;
        }
    }
    return $depth ? '../' : '';
}

/* ---------------- Helper umum ---------------- */

function json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return [];
    }
    $d = json_decode($raw, true);
    return is_array($d) ? $d : [];
}

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function rupiah(int|float $n): string
{
    return 'Rp ' . number_format((float)$n, 0, ',', '.');
}

function get_setting(string $key, string $default = ''): string
{
    $st = db()->prepare('SELECT `value` FROM settings WHERE `key` = ?');
    $st->execute([$key]);
    $v = $st->fetchColumn();
    return $v === false ? $default : (string)$v;
}

function set_setting(string $key, string $value): void
{
    db()->prepare('INSERT INTO settings (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)')
        ->execute([$key, $value]);
}

function menu_image_url(string $img, string $prefix = ''): string
{
    if ($img === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $img)) {
        return $img;
    }
    return $prefix . 'uploads/menus/' . rawurlencode($img);
}

function valid_date(string $d): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt && $dt->format('Y-m-d') === $d;
}

function client_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
}
