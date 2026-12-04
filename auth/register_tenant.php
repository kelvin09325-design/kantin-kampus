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

$in      = json_body();
$owner   = trim((string)($in['owner_name'] ?? ''));
$stall   = trim((string)($in['stall_name'] ?? ''));
$phone   = trim((string)($in['phone'] ?? ''));
$email   = strtolower(trim((string)($in['email'] ?? '')));
$address = trim((string)($in['address'] ?? ''));
$pass    = (string)($in['password'] ?? '');

$errors = [];
if (mb_strlen($owner) < 3 || mb_strlen($owner) > 100)  $errors[] = 'Nama pemilik 3-100 karakter.';
if (mb_strlen($stall) < 3 || mb_strlen($stall) > 100)  $errors[] = 'Nama stan 3-100 karakter.';
if (!preg_match('/^\+?[0-9]{9,15}$/', $phone))         $errors[] = 'No. HP/WhatsApp tidak valid (9-15 digit).';
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) $errors[] = 'Email tidak valid.';
if (mb_strlen($address) < 5 || mb_strlen($address) > 255) $errors[] = 'Alamat/NIK KTP wajib diisi.';
if (strlen($pass) < 8 || !preg_match('/[A-Za-z]/', $pass) || !preg_match('/\d/', $pass)) {
    $errors[] = 'Password minimal 8 karakter, kombinasi huruf dan angka.';
}
if ($errors) {
    json_out(['ok' => false, 'error' => implode(' ', $errors)], 422);
}

$pdo = db();
$st  = $pdo->prepare('SELECT 1 FROM users WHERE email = ?');
$st->execute([$email]);
if ($st->fetchColumn()) {
    json_out(['ok' => false, 'error' => 'Email sudah terdaftar.'], 409);
}

$auto   = get_setting('tenant_auto_approve', '0') === '1';
$status = $auto ? 'active' : 'pending';

try {
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO users (role, full_name, email, phone, address_ktp, password_hash, status) VALUES (?,?,?,?,?,?,?)')
        ->execute(['tenant', $owner, $email, $phone, $address, password_hash($pass, PASSWORD_DEFAULT), $status]);
    $uid = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO tenants (user_id, name) VALUES (?,?)')->execute([$uid, $stall]);
    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Register tenant failed: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Pendaftaran gagal. Coba lagi.'], 500);
}

json_out([
    'ok'      => true,
    'active'  => $auto,
    'message' => $auto
        ? 'Pendaftaran berhasil! Akun Anda langsung aktif, silakan login.'
        : 'Pendaftaran berhasil! Akun Anda menunggu persetujuan Admin sebelum bisa login.',
]);
