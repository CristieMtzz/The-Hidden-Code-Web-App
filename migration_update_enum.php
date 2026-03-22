<?php
require_once __DIR__ . '/config/database.php';

try {
    $pdo = Database::getConnection();
    echo "Updating 'suscripciones' table enum...\n";
    $pdo->exec("ALTER TABLE suscripciones MODIFY COLUMN estado ENUM('activa','cancelada','vencida','past_due') NOT NULL DEFAULT 'activa'");
    echo "Success!\n";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
