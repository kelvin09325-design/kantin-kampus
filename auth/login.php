<?php
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
security_headers();
start_secure_session();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'Method tidak diizinkan.'], 405);
}
if (!csrf_valid()) {
    json_out(['ok' => false, 'error' => 'Sesi kedaluwarsa. Muat ulang halaman.'], 419);
}

$in    = json_body();
$email = strtolower(trim((string)($in['email'] ?? '')));
$pass  = (string)($in['password'] ?? '');
$pdo   = db();
$ip    = client_ip();

// Throttle: maks 8 percobaan gagal per IP dalam 10 menit
$pdo->exec("DELETE FROM login_attempts WHERE created_at < (NOW() - INTERVAL 1 DAY)");
$st = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND created_at > (NOW() - INTERVAL 10 MINUTE)");
$st->execute([$ip]);
if ((int)$st->fetchColumn() >= 8) {
    json_out(['ok' => false, 'error' => 'Terlalu banyak percobaan login. Coba lagi dalam 10 menit.'], 429);
}

$st = $pdo->prepare('SELECT id, role, password_hash, status FROM users WHERE email = ?');
$st->execute([$email]);
$u = $st->fetch();

// Selalu jalankan verifikasi agar waktu respons tidak membocorkan keberadaan akun
$hash = $u['password_hash'] ?? '$2y$10$usesomesillystringforsaltuMXiZIZ6s8nCw8BUl3FQ5nOnC5Zq6';
$ok   = password_verify($pass, $hash) && $u;

if (!$ok) {
    $pdo->prepare('INSERT INTO login_attempts (ip, email) VALUES (?,?)')->execute([$ip, substr($email, 0, 120)]);
    json_out(['ok' => false, 'error' => 'Email atau password salah.'], 401);
}
if ($u['status'] === 'pending') {
    json_out(['ok' => false, 'error' => 'Akun Anda masih menunggu persetujuan Admin.'], 403);
}
if ($u['status'] === 'suspended') {
    json_out(['ok' => false, 'error' => 'Akun Anda dinonaktifkan. Hubungi Admin kantin.'], 403);
}

session_regenerate_id(true);
$_SESSION['uid'] = (int)$u['id'];
$_SESSION['csrf'] = bin2hex(random_bytes(32));
if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
    $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
}
$pdo->prepare('DELETE FROM login_attempts WHERE ip = ?')->execute([$ip]);

json_out(['ok' => true, 'redirect' => $u['role'] === 'admin' ? 'admin/dashboard.php' : 'tenant/dashboard.php']);
