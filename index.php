<?php
declare(strict_types=1);

require __DIR__ . '/includes/auth_helpers.php';

$databaseError = null;
$aircraftCount = 0;
$runCount = 0;
$sampleCount = 0;
$criticalAlertCount = 0;
$latestSamples = [];
$recentRuns = [];
$activeSimulationId = null;
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$user = null;

try {
    $pdo = authPdo();
    if (!hasAdministrator($pdo)) {
        header('Location: setup.php', true, 303);
        exit;
    }
    $user = authenticatedUser($pdo);
    if ($user === null) {
        header('Location: login.php', true, 303);
        exit;
    }
    $activeSimulationId = isset($_SESSION['active_simulation_id']) && is_int($_SESSION['active_simulation_id'])
        ? $_SESSION['active_simulation_id']
        : null;
    $aircraftCount = (int) $pdo->query('SELECT COUNT(*) FROM aircraft')->fetchColumn();
    $runCount = (int) $pdo->query('SELECT COUNT(*) FROM simulation_runs')->fetchColumn();
    $sampleCount = (int) $pdo->query('SELECT COUNT(*) FROM telemetry_samples')->fetchColumn();
    $criticalAlertCount = (int) $pdo->query(
        "SELECT COUNT(*) FROM system_alerts WHERE severity = 'critical' AND acknowledged_at IS NULL"
    )->fetchColumn();
    $latestSamples = $pdo->query(
        'SELECT a.registration, r.scenario_name, t.captured_at, t.altitude_m,
                t.airspeed_kmh, t.heading_deg, t.fuel_percent
         FROM telemetry_samples t
         JOIN simulation_runs r ON r.id = t.simulation_run_id
         JOIN aircraft a ON a.id = r.aircraft_id
         ORDER BY t.captured_at DESC, t.id DESC
         LIMIT 8'
    )->fetchAll();
    $recentRuns = $pdo->query(
        'SELECT r.id, a.registration, r.scenario_name, r.status, r.started_at,
                COUNT(t.id) AS sample_count
         FROM simulation_runs r
         JOIN aircraft a ON a.id = r.aircraft_id
         LEFT JOIN telemetry_samples t ON t.simulation_run_id = r.id
         GROUP BY r.id, a.registration, r.scenario_name, r.status, r.started_at
         ORDER BY r.started_at DESC, r.id DESC
         LIMIT 6'
    )->fetchAll();
} catch (PDOException $exception) {
    error_log('AeroMind OS database error: ' . $exception->getMessage());
    $databaseError = 'Base de données indisponible. Vérifiez MySQL et les tables AeroMind dans XAMPP.';
}

$chartSamples = array_reverse($latestSamples);
$chartPoints = '';
if (count($chartSamples) > 1) {
    $altitudes = array_map(static fn(array $sample): float => (float) $sample['altitude_m'], $chartSamples);
    $minAltitude = min($altitudes);
    $maxAltitude = max($altitudes);
    $altitudeRange = max(1.0, $maxAltitude - $minAltitude);
    $pointCoordinates = [];
    foreach ($altitudes as $index => $altitude) {
        $x = 16 + ($index / (count($altitudes) - 1)) * 568;
        $y = 142 - (($altitude - $minAltitude) / $altitudeRange) * 112;
        $pointCoordinates[] = number_format($x, 1, '.', '') . ',' . number_format($y, 1, '.', '');
    }
    $chartPoints = implode(' ', $pointCoordinates);
}
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#09111f">
    <title>AeroMind OS | Centre de simulation</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar">
        <a class="brand" href="index.php" aria-label="AeroMind OS, accueil">
            <span class="brand-mark" aria-hidden="true">A</span>
            <span class="brand-copy">
                <strong>AEROMIND</strong>
                <span>FLIGHT INTELLIGENCE</span>
            </span>
        </a>
        <div class="sidebar-label">ESPACE DE TRAVAIL</div>
        <nav class="navigation" aria-label="Navigation principale">
            <a class="nav-link active" href="#overview"><span class="nav-icon">◫</span>Vue d’ensemble</a>
            <a class="nav-link" href="#architecture"><span class="nav-icon">⇢</span>Architecture</a>
            <a class="nav-link" href="#simulations"><span class="nav-icon">⌁</span>Simulations</a>
            <a class="nav-link" href="#telemetry"><span class="nav-icon">⌗</span>Télémétrie</a>
            <?php if (userHasRole($user, ['admin'])): ?>
                <a class="nav-link" href="users.php"><span class="nav-icon">♙</span>Utilisateurs</a>
            <?php endif; ?>
        </nav>
        <div class="sidebar-bottom">
            <span class="connection-dot"></span>
            <span>Base de données locale</span>
            <span class="side-status">XAMPP</span>
        </div>
    </aside>

    <main class="main-content" id="overview">
        <header class="topbar">
            <div class="breadcrumb">AeroMind OS <span>/</span> Centre de simulation</div>
            <div class="topbar-right">
                <span class="live-pill"><span></span>ENVIRONNEMENT DE TEST</span>
                <span class="account-name"><?= h($user['display_name']) ?> · <?= h($user['role']) ?></span>
                <form action="logout.php" method="post" class="logout-form">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                    <button class="logout-button" type="submit">Déconnexion</button>
                </form>
            </div>
        </header>

        <div class="page-content">
            <section class="page-heading">
                <div>
                    <p class="eyebrow">TABLEAU DE BORD</p>
                    <h1>Bonjour, pilote de simulation <span class="heading-spark">✦</span></h1>
                    <p class="heading-copy">Visualisez vos scénarios et explorez des données aéronautiques fictives.</p>
                </div>
                <a class="text-link" href="README.md">Guide du projet <span aria-hidden="true">↗</span></a>
            </section>

            <section class="safety-banner" aria-label="Limite de sécurité">
                <span class="safety-icon" aria-hidden="true">!</span>
                <div>
                    <strong>Simulation uniquement</strong>
                    <p>Données synthétiques sans liaison, commande ni fonction de pilotage d’un avion réel.</p>
                </div>
                <span class="safety-tag">HORS AVIONIQUE</span>
            </section>

            <section class="panel architecture-panel" id="architecture" aria-labelledby="architecture-title">
                <div class="panel-heading architecture-heading">
                    <div>
                        <p class="eyebrow">VUE CONCEPTUELLE</p>
                        <h2 id="architecture-title">De la cabine à la plateforme au sol</h2>
                    </div>
                    <span class="concept-badge">NON CONNECTÉ</span>
                </div>
                <p class="architecture-intro">Chaîne de communication proposée pour Protect Air. Ce schéma décrit un concept; aucun équipement satellite ni réseau d’avion n’est connecté à AeroMind OS.</p>

                <ol class="architecture-flow" aria-label="Flux conceptuel sortant vers la plateforme au sol">
                    <li class="flow-node">
                        <span class="flow-index">01</span>
                        <strong>Cabine</strong>
                        <span>Capteurs et données fictifs</span>
                    </li>
                    <li class="flow-node">
                        <span class="flow-index">02</span>
                        <strong>Routeur de bord</strong>
                        <span>Répartition des usages</span>
                    </li>
                    <li class="flow-node">
                        <span class="flow-index">03</span>
                        <strong>Pare-feu + passerelle</strong>
                        <span>Zones séparées · flux sortant</span>
                    </li>
                    <li class="flow-node">
                        <span class="flow-index">04</span>
                        <strong>Antenne + modem</strong>
                        <span>Liaison satellite · TLS/VPN (concept)</span>
                    </li>
                    <li class="flow-node">
                        <span class="flow-index">05</span>
                        <strong>Station au sol</strong>
                        <span>Protect Air (concept)</span>
                    </li>
                </ol>

                <div class="zones-heading">
                    <div>
                        <p class="eyebrow">SEGMENTATION PROPOSÉE</p>
                        <h3>Trois zones réseau distinctes</h3>
                    </div>
                    <span>Principe d’architecture — non implémenté</span>
                </div>
                <div class="network-zones">
                    <article class="network-zone zone-passenger">
                        <span class="zone-label">ZONE 01</span>
                        <h4>Passagers</h4>
                        <p>Wi-Fi cabine · accès Internet uniquement</p>
                    </article>
                    <article class="network-zone zone-operations">
                        <span class="zone-label">ZONE 02</span>
                        <h4>Équipage et exploitation</h4>
                        <p>Messagerie · documents · rapports opérationnels</p>
                    </article>
                    <article class="network-zone zone-aircraft">
                        <span class="zone-label">ZONE 03</span>
                        <h4>Systèmes de l’avion</h4>
                        <p>Zone critique isolée · non joignable depuis les deux autres</p>
                    </article>
                </div>
                <div class="architecture-note">
                    <span aria-hidden="true">↗</span>
                    Télémétrie sortante illustrée uniquement : le prototype n’envoie ni ne reçoit de données par satellite et ne pilote aucun matériel.
                </div>
            </section>

            <section class="panel lab-panel" id="prototype-lab" aria-labelledby="lab-title">
                <div class="panel-heading lab-heading">
                    <div>
                        <p class="eyebrow">MAQUETTE AU SOL</p>
                        <h2 id="lab-title">Prototype de laboratoire proposé</h2>
                    </div>
                    <span class="concept-badge">NON CONFIGURÉ</span>
                </div>
                <p class="lab-intro">Une piste d’expérimentation isolée, avec des capteurs simulés et du matériel de test uniquement — jamais reliée aux réseaux d’un avion.</p>

                <div class="lab-components">
                    <article class="lab-component">
                        <div class="lab-component-top">
                            <span class="lab-icon lab-icon-pi">Pi</span>
                            <span class="lab-step">01 · PASSERELLE DE LABO</span>
                        </div>
                        <h3>Raspberry Pi</h3>
                        <p>Routeur de laboratoire avec pare-feu <strong>nftables</strong>. pfSense est à réserver à du matériel compatible, généralement x86-64.</p>
                    </article>
                    <article class="lab-component">
                        <div class="lab-component-top">
                            <span class="lab-icon lab-icon-esp">E</span>
                            <span class="lab-step">02 · CAPTEURS FICTIFS</span>
                        </div>
                        <h3>ESP32</h3>
                        <p>Génère des valeurs de démonstration (température ou vibration) pour alimenter un banc de test, sans capteur avionique.</p>
                    </article>
                    <article class="lab-component">
                        <div class="lab-component-top">
                            <span class="lab-icon lab-icon-link">↗</span>
                            <span class="lab-step">03 · TRANSPORT DE TEST</span>
                        </div>
                        <h3>4G + WireGuard</h3>
                        <p>Une liaison cellulaire peut remplacer le satellite dans une maquette. WireGuard chiffre le tunnel, mais le tunnel reste bidirectionnel par défaut.</p>
                    </article>
                    <article class="lab-component">
                        <div class="lab-component-top">
                            <span class="lab-icon lab-icon-dashboard">◫</span>
                            <span class="lab-step">04 · STATION AU SOL</span>
                        </div>
                        <h3>Protect Air</h3>
                        <p>Tableau de bord de test. Ici, AeroMind OS affiche les données synthétiques enregistrées par le simulateur local; aucune réception réseau en direct n’est active.</p>
                    </article>
                </div>

                <div class="lab-security-note" role="note">
                    <span class="lab-security-icon" aria-hidden="true">!</span>
                    <p><strong>À retenir :</strong> un VPN ne constitue pas une passerelle à sens unique. La propriété « rien ne peut entrer » doit être conçue et vérifiée séparément dans un environnement de laboratoire autorisé.</p>
                </div>
            </section>

            <?php if (is_array($flash) && isset($flash['message'], $flash['type'])): ?>
                <div class="flash <?= $flash['type'] === 'success' ? 'flash-success' : 'flash-error' ?>" role="status">
                    <?= h((string) $flash['message']) ?>
                </div>
            <?php endif; ?>

            <?php if ($databaseError !== null): ?>
                <div class="flash flash-error" role="alert"><?= h($databaseError) ?></div>
            <?php else: ?>
                <section class="metrics-grid" aria-label="Indicateurs de simulation">
                    <article class="metric-card">
                        <div class="metric-top"><span class="metric-icon icon-blue">✈</span><span class="metric-trend">LOCAL</span></div>
                        <p class="metric-label">Aéronefs de démonstration</p>
                        <p class="metric-value"><?= $aircraftCount ?><span class="metric-unit"> appareil(s)</span></p>
                        <p class="metric-foot">Aucun aéronef réel connecté</p>
                    </article>
                    <article class="metric-card">
                        <div class="metric-top"><span class="metric-icon icon-violet">⌁</span><span class="metric-trend">TOTAL</span></div>
                        <p class="metric-label">Scénarios exécutés</p>
                        <p class="metric-value" id="run-count"><?= $runCount ?></p>
                        <p class="metric-foot">Scénarios de démonstration</p>
                    </article>
                    <article class="metric-card">
                        <div class="metric-top"><span class="metric-icon icon-teal">⌗</span><span class="metric-trend">ARCHIVÉS</span></div>
                        <p class="metric-label">Points de télémétrie simulés</p>
                        <p class="metric-value" id="sample-count"><?= $sampleCount ?></p>
                        <p class="metric-foot">Mesures enregistrées en local</p>
                    </article>
                    <article class="metric-card">
                        <div class="metric-top"><span class="metric-icon icon-amber">△</span><span class="metric-trend">À SUIVRE</span></div>
                        <p class="metric-label">Alertes critiques ouvertes</p>
                        <p class="metric-value"><?= $criticalAlertCount ?></p>
                        <p class="metric-foot">Alertes de démonstration uniquement</p>
                    </article>
                </section>

                <section class="content-grid">
                    <article class="panel simulator-panel" id="simulations">
                        <div class="panel-heading">
                            <div>
                                <p class="eyebrow">LABORATOIRE</p>
                                <h2>Lancer une simulation</h2>
                            </div>
                            <span class="panel-symbol">✦</span>
                        </div>
                        <?php if (userHasRole($user, ['admin', 'operator'])): ?>
                        <p class="panel-description">Génère un point de télémétrie synthétique toutes les deux secondes et l’enregistre dans MariaDB.</p>
                        <form id="simulation-form" action="simulate.php" method="post" class="simulation-form"
                              data-api-url="api/simulation.php" data-active-run="<?= h((string) ($activeSimulationId ?? '')) ?>">
                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                            <label for="scenario">Type de scénario</label>
                            <select name="scenario" id="scenario" required>
                                <option value="cruise">Vol de croisière</option>
                                <option value="descent">Descente simulée</option>
                                <option value="turbulence">Turbulence fictive</option>
                            </select>
                            <button class="primary-button" id="simulation-start" type="submit">
                                <span aria-hidden="true">▶</span> Démarrer le flux
                            </button>
                            <button class="secondary-button" id="simulation-stop" type="button" hidden>
                                <span aria-hidden="true">■</span> Arrêter le flux
                            </button>
                        </form>
                        <p class="simulation-status" id="simulation-status" role="status" aria-live="polite">
                            <span class="status-indicator"></span><span id="simulation-status-text">Flux arrêté · données de test locales</span>
                        </p>
                        <div class="live-readings" aria-label="Dernière télémétrie simulée">
                            <div><span>Altitude</span><strong id="live-altitude">—</strong></div>
                            <div><span>Vitesse</span><strong id="live-speed">—</strong></div>
                            <div><span>Cap</span><strong id="live-heading">—</strong></div>
                            <div><span>Carburant fictif</span><strong id="live-fuel">—</strong></div>
                        </div>
                        <p class="form-footnote"><span class="connection-dot"></span> Générateur local · aucun matériel connecté</p>
                        <?php else: ?>
                        <p class="panel-description">Votre rôle permet de consulter les données de simulation. Un administrateur peut vous attribuer le rôle opérateur pour lancer un scénario.</p>
                        <?php endif; ?>
                    </article>

                    <article class="panel chart-panel">
                        <div class="panel-heading chart-heading">
                            <div>
                                <p class="eyebrow">TÉLÉMÉTRIE</p>
                                <h2>Profil d’altitude</h2>
                            </div>
                            <span class="chart-unit">mètres</span>
                        </div>
                        <?php if ($chartPoints !== ''): ?>
                            <div class="chart-summary">
                                <strong><?= h(number_format((float) $chartSamples[array_key_last($chartSamples)]['altitude_m'], 0, ',', ' ')) ?> <span>m</span></strong>
                                <span>Dernière mesure simulée</span>
                            </div>
                            <svg class="altitude-chart" viewBox="0 0 600 170" role="img" aria-label="Courbe des dernières altitudes simulées">
                                <defs>
                                    <linearGradient id="area-fill" x1="0" x2="0" y1="0" y2="1">
                                        <stop offset="0%" stop-color="#6ce2ce" stop-opacity=".24"/>
                                        <stop offset="100%" stop-color="#6ce2ce" stop-opacity="0"/>
                                    </linearGradient>
                                </defs>
                                <path class="chart-area" d="M <?= str_replace(' ', ' L ', h($chartPoints)) ?> L 584 154 L 16 154 Z"/>
                                <polyline class="chart-line" points="<?= h($chartPoints) ?>"/>
                                <?php foreach (explode(' ', $chartPoints) as $point): ?>
                                    <?php [$pointX, $pointY] = array_map('floatval', explode(',', $point)); ?>
                                    <circle class="chart-dot" cx="<?= h((string) $pointX) ?>" cy="<?= h((string) $pointY) ?>" r="3.5"/>
                                <?php endforeach; ?>
                            </svg>
                            <div class="chart-axis"><span>Anciennes mesures</span><span>Mesures récentes</span></div>
                        <?php else: ?>
                            <div class="chart-empty">
                                <span class="empty-chart-icon">⌁</span>
                                <strong>Pas encore de données</strong>
                                <span>Lance une simulation pour afficher le profil.</span>
                            </div>
                        <?php endif; ?>
                    </article>
                </section>

                <section class="panel table-panel" id="telemetry">
                    <div class="panel-heading table-heading">
                        <div>
                            <p class="eyebrow">ACTIVITÉ RÉCENTE</p>
                            <h2>Dernières mesures</h2>
                        </div>
                        <span class="table-caption">Jusqu’à 8 entrées · UTC</span>
                    </div>
                    <?php if ($latestSamples === []): ?>
                        <div class="empty-state">
                            <span class="empty-state-icon">⌗</span>
                            <strong>Aucune mesure pour le moment</strong>
                            <span>Lance un scénario de démonstration pour remplir ce tableau.</span>
                        </div>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table>
                                <thead>
                                <tr>
                                    <th>Scénario</th>
                                    <th>Immatriculation démo</th>
                                    <th>Heure UTC</th>
                                    <th>Altitude</th>
                                    <th>Vitesse</th>
                                    <th>Cap</th>
                                    <th>Carburant fictif</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($latestSamples as $sample): ?>
                                    <tr>
                                        <td><span class="scenario-dot"></span><?= h($sample['scenario_name']) ?></td>
                                        <td><span class="registration-chip"><?= h($sample['registration']) ?></span></td>
                                        <td><?= h($sample['captured_at']) ?></td>
                                        <td><?= h(number_format((float) $sample['altitude_m'], 0, ',', ' ')) ?> m</td>
                                        <td><?= h(number_format((float) $sample['airspeed_kmh'], 0, ',', ' ')) ?> km/h</td>
                                        <td><?= h((string) $sample['heading_deg']) ?>°</td>
                                        <td><?= h((string) $sample['fuel_percent']) ?> %</td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="panel table-panel runs-panel">
                    <div class="panel-heading table-heading">
                        <div>
                            <p class="eyebrow">JOURNAL</p>
                            <h2>Scénarios récents</h2>
                        </div>
                        <span class="table-caption">6 derniers scénarios</span>
                    </div>
                    <?php if ($recentRuns === []): ?>
                        <p class="empty-inline">L’historique apparaîtra après le premier lancement.</p>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table>
                                <thead>
                                <tr>
                                    <th>Scénario</th>
                                    <th>Aéronef fictif</th>
                                    <th>Mesures</th>
                                    <th>État</th>
                                    <th>Démarré (UTC)</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($recentRuns as $run): ?>
                                    <tr>
                                        <td><?= h($run['scenario_name']) ?></td>
                                        <td><span class="registration-chip"><?= h($run['registration']) ?></span></td>
                                        <td><?= h((string) $run['sample_count']) ?></td>
                                        <td><span class="status-badge"><?= h($run['status']) ?></span></td>
                                        <td><?= h($run['started_at']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <footer class="page-footer">
                <span>AeroMind OS</span><span>Prototype local · simulation uniquement</span>
            </footer>
        </div>
    </main>
</div>
    <script src="assets/js/live-simulation.js" defer></script>
</body>
</html>
