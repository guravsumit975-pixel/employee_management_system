<?php
/**
 * Database Connectivity Layer
 * Change these values to match your MySQL server (XAMPP default shown).
 */
define('DB_HOST', getenv('EMS_DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('EMS_DB_NAME') ?: 'ems_db');
define('DB_USER', getenv('EMS_DB_USER') ?: 'root');
define('DB_PASS', getenv('EMS_DB_PASS') !== false ? getenv('EMS_DB_PASS') : '');

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    die('<h3 style="font-family:sans-serif;color:#b00">Database connection failed.</h3>
         <p style="font-family:sans-serif">Start MySQL in XAMPP and import <code>database/ems_db.sql</code>.<br>
         Error: ' . htmlspecialchars($e->getMessage()) . '</p>');
}
