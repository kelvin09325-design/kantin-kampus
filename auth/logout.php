<?php
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
start_secure_session();

// Logout hanya lewat POST + token CSRF (form di dashboard)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_valid()) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', (bool)$p['secure'], true);
    }
    session_destroy();
}
header('Location: ../index.php');
exit;
