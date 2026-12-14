<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    if (PHP_SAPI !== 'cli') {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    session_start();
}
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
if (!empty($_SESSION['user_id'])) {
    $activity = (int)($_SESSION['last_activity'] ?? time());
    if (time() - $activity > 1800) {
        $_SESSION = [];
        redirect('/Semester%20Project/login.php');
    }
    $_SESSION['last_activity'] = time();
}
if (empty($_SESSION['initiated'])) {
    session_regenerate_id(true);
    $_SESSION['initiated'] = true;
}

function require_login(): void
{
    if (empty($_SESSION['user_id'])) {
        redirect('/Semester%20Project/login.php');
    }
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id, name, profile_picture, role, is_active FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || (int)$user['is_active'] !== 1) {
        $_SESSION = [];
        redirect('/Semester%20Project/login.php');
    }
    $_SESSION['name'] = $user['name'];
    $_SESSION['profile_picture'] = $user['profile_picture'];
    $_SESSION['role'] = $user['role'];
}

function require_role(array $roles): void
{
    require_login();
    if (!in_array($_SESSION['role'] ?? '', $roles, true)) {
        http_response_code(403);
        require __DIR__ . '/403.php';
        exit;
    }
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id, name, email, role, is_active FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch() ?: null;
}
