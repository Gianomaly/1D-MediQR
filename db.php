<?php
// Shared PDO database connection for MediQR.
// Keep PHP-generated timestamps and MySQL NOW() values in Philippine Time.
date_default_timezone_set('Asia/Manila');

$configFile = __DIR__ . '/config.php';

if (!file_exists($configFile)) {
    http_response_code(500);
    exit('Database configuration is missing. Create config.php from config.example.php.');
}

$config = require $configFile;

try {
    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=utf8mb4',
        $config['host'],
        $config['name']
    );

    $pdo = new PDO($dsn, $config['user'], $config['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    // Explicit offset avoids relying on the hosting server's MySQL timezone setting.
    $pdo->exec("SET time_zone = '+08:00'");
} catch (PDOException $e) {
    error_log('MediQR database connection failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to connect to the database. Check the server configuration.');
}
