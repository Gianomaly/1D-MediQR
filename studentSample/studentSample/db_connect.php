<?php
$config = require __DIR__ . '/config.php';

$conn = new mysqli(
    $config['host'],
    $config['user'],
    $config['pass'],
    $config['name']
);

if ($conn->connect_error) {
    die("Database connection failed.");
}

$conn->set_charset('utf8mb4');