<?php
declare(strict_types=1);

$dbHost = getenv('AEROMIND_DB_HOST') ?: 'localhost';
$dbName = getenv('AEROMIND_DB_NAME') ?: 'aeromind_os';
$dbUser = getenv('AEROMIND_DB_USER') ?: 'root';
$dbPassword = getenv('AEROMIND_DB_PASSWORD') ?: '';

$dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $dbHost, $dbName);

return new PDO($dsn, $dbUser, $dbPassword, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
