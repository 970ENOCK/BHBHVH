<?php
declare(strict_types=1);

require __DIR__ . '/includes/auth_helpers.php';

$errorMessage = null;
$alreadyConfigured = false;

try {
    $pdo = authPdo();
    $alreadyConfigured = hasAdministrator($pdo);
} catch (PDOException $exception) {
    error_log('AeroMind setup database error: ' . $exception->getMessage());
    http_response_code(503);
    $errorMessage = 'MariaDB est inaccessible. Démarrez MySQL dans XAMPP et réessayez.';
}

if ($alreadyConfigured) {
    header('Location: login.php', true, 303);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $errorMessage === null) {
    $token = $_POST['csrf_token'] ?? '';
    $name = $_POST['display_name'] ?? '';
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirmation = $_POST['password_confirmation'] ?? '';

    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        $errorMessage = 'Session expirée. Rechargez la page et réessayez.';
    } elseif (!is_string($name) || !is_string($email)) {
        $errorMessage = 'Vérifiez les champs du formulaire.';
    } else {
        $name = trim($name);
        $email = strtolower(trim($email));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
            $errorMessage = 'Le nom doit contenir entre 2 et 80 caractères.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            $errorMessage = 'Saisissez une adresse courriel valide.';
        } elseif (!is_string($password) || strlen($password) < 12 || strlen($password) > 200) {
            $errorMessage = 'Le mot de passe doit contenir entre 12 et 200 caractères.';
        } elseif (!is_string($confirmation) || !hash_equals($password, $confirmation)) {
            $errorMessage = 'Les deux mots de passe ne correspondent pas.';
        } else {
            $lockName = 'aeromind_first_admin_setup';
            try {
                $lockStatement = $pdo->prepare('SELECT GET_LOCK(:lock_name, 5)');
                $lockStatement->execute(['lock_name' => $lockName]);
                if ((int) $lockStatement->fetchColumn() !== 1) {
                    throw new RuntimeException('Setup lock unavailable');
                }

                if (hasAdministrator($pdo)) {
                    $alreadyConfigured = true;
                } else {
                    $pdo->beginTransaction();
                    $insert = $pdo->prepare(
                        "INSERT INTO app_users (email, display_name, password_hash, role)
                         VALUES (:email, :display_name, :password_hash, 'admin')"
                    );
                    $insert->execute([
                        'email' => $email,
                        'display_name' => $name,
                        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    ]);
                    writeAuditEvent($pdo, (int) $pdo->lastInsertId(), 'auth.first_admin_created');
                    $pdo->commit();
                    header('Location: login.php?setup=complete', true, 303);
                    exit;
                }
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('AeroMind administrator setup failed: ' . $exception->getMessage());
                $errorMessage = $exception->getCode() === '23000'
                    ? 'Cette adresse courriel est déjà utilisée.'
                    : 'Impossible de créer le compte. Vérifiez la base XAMPP.';
            } catch (RuntimeException $exception) {
                error_log('AeroMind administrator setup lock failed: ' . $exception->getMessage());
                $errorMessage = 'Configuration en cours ailleurs. Réessayez dans quelques secondes.';
            } finally {
                $release = $pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
                $release->execute(['lock_name' => $lockName]);
            }

            if ($alreadyConfigured) {
                header('Location: login.php', true, 303);
                exit;
            }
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
    <title>Configuration sécurisée | AeroMind OS</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth-page">
<main class="auth-shell">
    <a class="brand auth-brand" href="index.php" aria-label="AeroMind OS">
        <span class="brand-mark" aria-hidden="true">A</span>
        <span class="brand-copy"><strong>AEROMIND</strong><span>FLIGHT INTELLIGENCE</span></span>
    </a>
    <section class="auth-card">
        <p class="eyebrow">CONFIGURATION INITIALE</p>
        <h1>Créer l’administrateur</h1>
        <p class="auth-copy">Ce formulaire n’est disponible que tant qu’aucun compte administrateur n’a été créé.</p>
        <?php if ($errorMessage !== null): ?>
            <div class="flash flash-error" role="alert"><?= h($errorMessage) ?></div>
        <?php endif; ?>
        <form class="auth-form" method="post" action="setup.php" autocomplete="on">
            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
            <label for="display-name">Nom affiché</label>
            <input id="display-name" name="display_name" type="text" minlength="2" maxlength="80" autocomplete="name" required>
            <label for="email">Adresse courriel</label>
            <input id="email" name="email" type="email" maxlength="190" autocomplete="email" required>
            <label for="password">Mot de passe (12 caractères minimum)</label>
            <input id="password" name="password" type="password" minlength="12" maxlength="200" autocomplete="new-password" required>
            <label for="password-confirmation">Confirmer le mot de passe</label>
            <input id="password-confirmation" name="password_confirmation" type="password" minlength="12" maxlength="200" autocomplete="new-password" required>
            <button class="primary-button" type="submit">Créer mon compte administrateur</button>
        </form>
        <p class="auth-footnote">Le mot de passe est stocké sous forme de hachage; choisissez un mot de passe unique.</p>
    </section>
    <p class="auth-disclaimer">Application locale de simulation uniquement · aucune fonction avionique</p>
</main>
</body>
</html>
