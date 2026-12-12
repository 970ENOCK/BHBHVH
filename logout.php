<?php
declare(strict_types=1);

require __DIR__ . '/includes/auth_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Méthode non autorisée.');
}

$token = $_POST['csrf_token'] ?? '';
if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
    http_response_code(403);
    exit('Session expirée. Rechargez la page et réessayez.');
}

$user = currentUser();
if ($user !== null) {
    try {
        writeAuditEvent(authPdo(), (int) $user['id'], 'auth.logout');
    } catch (PDOException $exception) {
        error_log('AeroMind logout audit error: ' . $exception->getMessage());
    }
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $cookie = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $cookie['path'],
        'domain' => $cookie['domain'],
        'secure' => $cookie['secure'],
        'httponly' => $cookie['httponly'],
        'samesite' => $cookie['samesite'] ?? 'Lax',
    ]);
}
session_destroy();
header('Location: login.php', true, 303);
exit;
