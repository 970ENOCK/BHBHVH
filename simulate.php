<?php
declare(strict_types=1);

require __DIR__ . '/includes/auth_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php', true, 303);
    exit;
}

$pdo = null;
$user = null;
try {
    $pdo = authPdo();
    $user = authenticatedUser($pdo);
} catch (PDOException $exception) {
    error_log('AeroMind simulation auth error: ' . $exception->getMessage());
    http_response_code(503);
    exit('Base de données locale indisponible.');
}
if ($user === null) {
    header('Location: login.php', true, 303);
    exit;
}
if (!userHasRole($user, ['admin', 'operator'])) {
    http_response_code(403);
    exit('Le rôle consultation ne peut pas lancer de simulation.');
}

$submittedToken = $_POST['csrf_token'] ?? '';
if (!is_string($submittedToken) || !hash_equals($_SESSION['csrf_token'], $submittedToken)) {
    http_response_code(403);
    exit('Requête refusée. Rechargez le tableau de bord et réessayez.');
}

$scenarioKey = $_POST['scenario'] ?? '';
$scenarios = [
    'cruise' => [
        'name' => 'Vol de croisière',
        'altitude' => 9200,
        'speed' => 760,
        'heading' => 85,
        'fuel' => 88.0,
        'altitude_variation' => 70,
        'speed_variation' => 12,
    ],
    'descent' => [
        'name' => 'Descente simulée',
        'altitude' => 3200,
        'speed' => 430,
        'heading' => 110,
        'fuel' => 64.0,
        'altitude_variation' => 90,
        'speed_variation' => 10,
    ],
    'turbulence' => [
        'name' => 'Turbulence fictive',
        'altitude' => 7100,
        'speed' => 690,
        'heading' => 72,
        'fuel' => 76.0,
        'altitude_variation' => 240,
        'speed_variation' => 35,
    ],
];

if (!is_string($scenarioKey) || !isset($scenarios[$scenarioKey])) {
    $_SESSION['flash'] = [
        'type' => 'error',
        'message' => 'Scénario invalide. Choisissez une option de la liste.',
    ];
    header('Location: index.php#simulations', true, 303);
    exit;
}

$scenario = $scenarios[$scenarioKey];
$pdo = null;

try {
    $aircraftStatement = $pdo->prepare('SELECT id FROM aircraft WHERE registration = :registration LIMIT 1');
    $aircraftStatement->execute(['registration' => 'DEMO-001']);
    $aircraftId = $aircraftStatement->fetchColumn();

    if ($aircraftId === false) {
        $_SESSION['flash'] = [
            'type' => 'error',
            'message' => 'Aucun aéronef fictif trouvé. Vérifiez la table aircraft dans phpMyAdmin.',
        ];
        header('Location: index.php#simulations', true, 303);
        exit;
    }

    $startTime = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $pdo->beginTransaction();

    $runStatement = $pdo->prepare(
        'INSERT INTO simulation_runs (aircraft_id, scenario_name, status, started_at, ended_at)
         VALUES (:aircraft_id, :scenario_name, :status, :started_at, :ended_at)'
    );
    $runStatement->execute([
        'aircraft_id' => $aircraftId,
        'scenario_name' => $scenario['name'],
        'status' => 'completed',
        'started_at' => $startTime->format('Y-m-d H:i:s'),
        'ended_at' => $startTime->modify('+50 seconds')->format('Y-m-d H:i:s'),
    ]);
    $runId = (int) $pdo->lastInsertId();

    $sampleStatement = $pdo->prepare(
        'INSERT INTO telemetry_samples
            (simulation_run_id, captured_at, altitude_m, airspeed_kmh, heading_deg, fuel_percent)
         VALUES
            (:simulation_run_id, :captured_at, :altitude_m, :airspeed_kmh, :heading_deg, :fuel_percent)'
    );

    for ($index = 0; $index < 6; $index++) {
        $altitude = max(0, $scenario['altitude'] + random_int(
            -$scenario['altitude_variation'],
            $scenario['altitude_variation']
        ));
        $speed = max(0, $scenario['speed'] + random_int(
            -$scenario['speed_variation'],
            $scenario['speed_variation']
        ));
        $heading = ($scenario['heading'] + random_int(-8, 8) + 360) % 360;
        $fuel = max(0, $scenario['fuel'] - ($index * 0.1));
        $capturedAt = $startTime->modify('+' . ($index * 10) . ' seconds');

        $sampleStatement->execute([
            'simulation_run_id' => $runId,
            'captured_at' => $capturedAt->format('Y-m-d H:i:s'),
            'altitude_m' => $altitude,
            'airspeed_kmh' => $speed,
            'heading_deg' => $heading,
            'fuel_percent' => number_format($fuel, 2, '.', ''),
        ]);
    }

    $pdo->commit();
    writeAuditEvent($pdo, (int) $user['id'], 'simulation.completed', $scenario['name']);
    $_SESSION['flash'] = [
        'type' => 'success',
        'message' => 'Scénario « ' . $scenario['name'] . ' » terminé : six mesures fictives ont été enregistrées.',
    ];
} catch (PDOException $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('AeroMind OS simulation error: ' . $exception->getMessage());
    $_SESSION['flash'] = [
        'type' => 'error',
        'message' => 'La simulation n’a pas pu être enregistrée. Vérifiez la connexion à la base de données.',
    ];
}

header('Location: index.php#simulations', true, 303);
exit;
