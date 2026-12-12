<?php
declare(strict_types=1);

require __DIR__ . '/includes/auth_helpers.php';

$errorMessage = null;
$infoMessage = isset($_GET['setup']) ? 'Compte administrateur créé. Vous pouvez vous connecter.' : null;
$pdo = null;

try {
    $pdo = authPdo();
    if (!hasAdministrator($pdo)) {
        header('Location: setup.php', true, 303);
        exit;
    }
} catch (PDOException $exception) {
    error_log('AeroMind login database error: ' . $exception->getMessage());
    http_response_code(503);
    $errorMessage = 'MariaDB est inaccessible. Démarrez MySQL dans XAMPP et réessayez.';
}

if (currentUser() !== null) {
    header('Location: index.php', true, 303);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo instanceof PDO) {
    $token = $_POST['csrf_token'] ?? '';
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';

    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        $errorMessage = 'Session expirée. Rechargez la page et réessayez.';
    } elseif (!is_string($email) || !is_string($password) || strlen($email) > 190 || strlen($password) > 200) {
        $errorMessage = 'Adresse courriel ou mot de passe incorrect.';
    } else {
        try {
            $email = strtolower(trim($email));
            $identifierHash = hash('sha256', $email . '|' . ($_SERVER['REMOTE_ADDR'] ?? 'local'));
            $attemptStatement = $pdo->prepare(
                'SELECT failed_attempts, locked_until
                 FROM auth_login_attempts WHERE identifier_hash = :identifier_hash'
            );
            $attemptStatement->execute(['identifier_hash' => $identifierHash]);
            $attempt = $attemptStatement->fetch();
            $isLocked = is_array($attempt)
                && $attempt['locked_until'] !== null
                && strtotime($attempt['locked_until'] . ' UTC') > time();

            if ($isLocked) {
                $errorMessage = 'Connexion temporairement bloquée après plusieurs essais. Réessayez plus tard.';
            } else {
                $userStatement = $pdo->prepare(
                    'SELECT id, email, display_name, password_hash, role, is_active
                     FROM app_users WHERE email = :email LIMIT 1'
                );
                $userStatement->execute(['email' => $email]);
                $user = $userStatement->fetch();
                $storedHash = is_array($user)
                    ? $user['password_hash']
                    : '$2y$10$j5ICZkq4ehTGB6msxmrTB.lLWVI6qAwnZobJZWS.OL2x9CMwGh7Ia';
                $passwordMatches = password_verify($password, $storedHash);
                $isValid = is_array($user)
                    && (int) $user['is_active'] === 1
                    && $passwordMatches;

                if (!$isValid) {
                    $upsertAttempt = $pdo->prepare(
                        'INSERT INTO auth_login_attempts
                            (identifier_hash, failed_attempts)
                         VALUES (:identifier_hash, 1)
                         ON DUPLICATE KEY UPDATE
                            failed_attempts = IF(
                                locked_until IS NOT NULL AND locked_until <= UTC_TIMESTAMP(),
                                1,
                                failed_attempts + 1
                            ),
                            locked_until = IF(
                                failed_attempts >= 5,
                                DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE),
                                NULL
                            )'
                    );
                    $upsertAttempt->execute(['identifier_hash' => $identifierHash]);
                    $lockStatus = $pdo->prepare(
                        'SELECT locked_until FROM auth_login_attempts
                         WHERE identifier_hash = :identifier_hash'
                    );
                    $lockStatus->execute(['identifier_hash' => $identifierHash]);
                    $lockedUntil = $lockStatus->fetchColumn();
                    writeAuditEvent($pdo, null, 'auth.login_failed');
                    $errorMessage = $lockedUntil === false || $lockedUntil === null
                        ? 'Adresse courriel ou mot de passe incorrect.'
                        : 'Connexion temporairement bloquée après plusieurs essais. Réessayez dans 15 minutes.';
                } else {
                    try {
                        $pdo->beginTransaction();
                        $pdo->prepare(
                            'DELETE FROM auth_login_attempts WHERE identifier_hash = :identifier_hash'
                        )->execute(['identifier_hash' => $identifierHash]);
                        $pdo->prepare(
                            'UPDATE app_users SET last_login_at = UTC_TIMESTAMP() WHERE id = :id'
                        )->execute(['id' => (int) $user['id']]);
                        writeAuditEvent($pdo, (int) $user['id'], 'auth.login_succeeded');
                        $pdo->commit();
                    } catch (PDOException $exception) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        error_log('AeroMind login audit error: ' . $exception->getMessage());
                        http_response_code(503);
                        $errorMessage = 'Connexion indisponible. Réessayez dans quelques instants.';
                    }

                    if ($errorMessage === null) {
                        session_regenerate_id(true);
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                        $_SESSION['user'] = [
                            'id' => (int) $user['id'],
                            'email' => $user['email'],
                            'display_name' => $user['display_name'],
                            'role' => $user['role'],
                        ];
                        unset(
                            $_SESSION['active_simulation_id'],
                            $_SESSION['active_simulation_scenario'],
                            $_SESSION['simulation_step']
                        );

                        header('Location: index.php', true, 303);
                        exit;
                    }
                }
            }
        } catch (PDOException $exception) {
            error_log('AeroMind login request error: ' . $exception->getMessage());
            http_response_code(503);
            $errorMessage = 'Connexion indisponible. Vérifiez la base XAMPP et réessayez.';
        }
    }
}
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#09111f">
    <title>Connexion | AeroMind OS</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth-page">
<main class="auth-shell">
    <a class="brand auth-brand" href="index.php" aria-label="AeroMind OS">
        <span class="brand-mark" aria-hidden="true">A</span>
        <span class="brand-copy"><strong>AEROMIND</strong><span>FLIGHT INTELLIGENCE</span></span>
    </a>
    <section class="auth-card">
        <p class="eyebrow">ESPACE SÉCURISÉ</p>
        <h1>Bon retour</h1>
        <p class="auth-copy">Connectez-vous au tableau de bord local de simulation.</p>
        <?php if ($infoMessage !== null): ?>
            <div class="flash flash-success" role="status"><?= h($infoMessage) ?></div>
        <?php endif; ?>
        <?php if ($errorMessage !== null): ?>
            <div class="flash flash-error" role="alert"><?= h($errorMessage) ?></div>
        <?php endif; ?>
        <form class="auth-form" method="post" action="login.php" autocomplete="on">
            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
            <label for="email">Adresse courriel</label>
            <input id="email" name="email" type="email" maxlength="190" autocomplete="username" required autofocus>
            <label for="password">Mot de passe</label>
            <input id="password" name="password" type="password" maxlength="200" autocomplete="current-password" required>
            <button class="primary-button" type="submit">Se connecter</button>
        </form>
        <p class="auth-footnote">Vos identifiants sont vérifiés par le serveur local; ils ne sont jamais intégrés à l’application cliente.</p>
    </section>
    <p class="auth-disclaimer">AeroMind OS · prototype local de simulation, hors avionique</p>
</main>
</body>
</html>
