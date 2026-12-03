<?php
declare(strict_types=1);

// Local WampServer defaults. Create/import database.sql to initialize matt_carbon_db.
$host = getenv('MAT_CARBON_DB_HOST') ?: '127.0.0.1';
$db = getenv('MAT_CARBON_DB_NAME') ?: 'matt_carbon_db';
$user = getenv('MAT_CARBON_DB_USER') ?: 'root';
$pass = getenv('MAT_CARBON_DB_PASS') ?: '';

try {
    $pdo = new PDO(
        "mysql:host={$host};dbname={$db};charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    error_log('Matt Carbon database connection failed: ' . $e->getMessage());
    exit('Database connection unavailable. Check the database host, name, username, password, and import database.sql.');
}
