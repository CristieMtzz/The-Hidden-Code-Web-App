<?php
require_once __DIR__ . '/../config/database.php';

class Plan {
    public static function getAll() {
        $pdo = Database::getConnection();
        $stmt = $pdo->query("SELECT * FROM planes WHERE activo = 1");
        return $stmt->fetchAll();
    }

    public static function getById($id) {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM planes WHERE id_plan = ? AND activo = 1");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    public static function disableByName(string $name): void {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("UPDATE planes SET activo = 0 WHERE nombre = ? AND activo = 1");
        $stmt->execute([$name]);
    }
}
