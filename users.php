<?php
declare(strict_types=1);

require __DIR__ . '/includes/auth_helpers.php';

try {
    $pdo = authPdo();
    $admin = requireAdminPage($pdo);
} catch (PDOException $exception) {
    error_log('AeroMind user management database error: ' . $exception->getMessage());
    http_response_code(503);
    exit('La base de données locale est indisponible.');
}

$errorMessage = null;
$successMessage = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $name = $_POST['display_name'] ?? '';
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? '';

    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        $errorMessage = 'Session expirée. Rechargez la page.';
    } elseif (!is_string($name) || !is_string($email)) {
        $errorMessage = 'Vérifiez les champs du formulaire.';
    } else {
        $name = trim($name);
        $email = strtolower(trim($email));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
            $errorMessage = 'Le nom doit contenir entre 2 et 80 caractères.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            $errorMessage = 'Adresse courriel invalide.';
        } elseif (!is_string($password) || strlen($password) < 12 || strlen($password) > 200) {
            $errorMessage = 'Le mot de passe doit contenir entre 12 et 200 caractères.';
        } elseif (!is_string($role) || !in_array($role, ['operator', 'viewer'], true)) {
            $errorMessage = 'Choisissez le rôle opérateur ou consultation.';
        } else {
            try {
                $pdo->beginTransaction();
                $insert = $pdo->prepare(
                    'INSERT INTO app_users (email, display_name, password_hash, role)
                     VALUES (:email, :display_name, :password_hash, :role)'
                );
                $insert->execute([
                    'email' => $email,
                    'display_name' => $name,
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'role' => $role,
                ]);
                writeAuditEvent($pdo, (int) $admin['id'], 'users.created', $role);
                $pdo->commit();
                $successMessage = 'Le compte a été créé.';
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('AeroMind user creation error: ' . $exception->getMessage());
                $errorMessage = $exception->getCode() === '23000'
                    ? 'Cette adresse courriel est déjà utilisée.'
                    : 'Impossible de créer le compte.';
            }
        }
    }
}

$users = $pdo->query(
    'SELECT id, email, display_name, role, is_active, created_at, last_login_at
     FROM app_users ORDER BY created_at DESC'
)->fetchAll();
$auditEvents = $pdo->query(
    'SELECT e.event_type, e.details, e.created_at, u.display_name
     FROM audit_events e
     LEFT JOIN app_users u ON u.id = e.user_id
     ORDER BY e.id DESC
     LIMIT 20'
)->fetchAll();
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#09111f">
    <title>Utilisateurs | AeroMind OS</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth-page">
<main class="management-shell">
    <header class="management-header">
        <a class="brand" href="index.php">
            <span class="brand-mark" aria-hidden="true">A</span>
            <span class="brand-copy"><strong>AEROMIND</strong><span>FLIGHT INTELLIGENCE</span></span>
        </a>
        <a class="text-link" href="index.php">← Retour au tableau de bord</a>
    </header>
    <section class="management-heading">
        <p class="eyebrow">ADMINISTRATION</p>
        <h1>Gestion des utilisateurs</h1>
        <p class="auth-copy">Créez des comptes opérateur ou consultation. Seul un administrateur peut gérer les accès.</p>
    </section>
    <div class="management-grid">
        <section class="auth-card management-form-card">
            <h2>Ajouter un compte</h2>
            <?php if ($errorMessage !== null): ?><div class="flash flash-error" role="alert"><?= h($errorMessage) ?></div><?php endif; ?>
            <?php if ($successMessage !== null): ?><div class="flash flash-success" role="status"><?= h($successMessage) ?></div><?php endif; ?>
            <form class="auth-form" method="post" action="users.php">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                <label for="display-name">Nom affiché</label>
                <input id="display-name" name="display_name" type="text" minlength="2" maxlength="80" required>
                <label for="email">Adresse courriel</label>
                <input id="email" name="email" type="email" maxlength="190" required>
                <label for="role">Rôle</label>
                <select id="role" name="role" required>
                    <option value="operator">Opérateur — lancer des simulations</option>
                    <option value="viewer">Consultation — voir le tableau de bord</option>
                </select>
                <label for="password">Mot de passe temporaire (12 caractères minimum)</label>
                <input id="password" name="password" type="password" minlength="12" maxlength="200" autocomplete="new-password" required>
                <button class="primary-button" type="submit">Créer l’utilisateur</button>
            </form>
        </section>
        <section class="auth-card users-list-card">
            <h2>Comptes existants</h2>
            <div class="users-list">
                <?php foreach ($users as $user): ?>
                    <article class="user-row">
                        <div class="user-avatar"><?= h(mb_strtoupper(mb_substr($user['display_name'], 0, 1))) ?></div>
                        <div class="user-copy">
                            <strong><?= h($user['display_name']) ?></strong>
                            <span><?= h($user['email']) ?></span>
                        </div>
                        <span class="role-badge"><?= h($user['role']) ?></span>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    </div>
    <section class="auth-card audit-card">
        <div class="audit-heading">
            <div>
                <p class="eyebrow">TRAÇABILITÉ</p>
                <h2>Activité récente</h2>
            </div>
            <span class="table-caption">20 derniers événements</span>
        </div>
        <?php if ($auditEvents === []): ?>
            <p class="auth-footnote">Aucun événement enregistré.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr><th>Événement</th><th>Utilisateur</th><th>Détail</th><th>Date UTC</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($auditEvents as $event): ?>
                        <tr>
                            <td><?= h($event['event_type']) ?></td>
                            <td><?= h($event['display_name'] ?? 'Système') ?></td>
                            <td><?= h($event['details']) ?></td>
                            <td><?= h($event['created_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
    <p class="auth-disclaimer">Comptes de la plateforme locale de simulation uniquement.</p>
</main>
</body>
</html>
