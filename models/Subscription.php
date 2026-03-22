<?php
require_once __DIR__ . '/../config/database.php';

class Subscription {
    public static function create($userId, $planId, $startDate, $endDate) {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("INSERT INTO suscripciones (id_usuario, id_plan, fecha_inicio, fecha_fin, estado) VALUES (?, ?, ?, ?, 'activa')");
        $stmt->execute([$userId, $planId, $startDate, $endDate]);
        return $pdo->lastInsertId();
    }

    public static function getByUserId($userId) {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT s.*, p.nombre as plan_nombre FROM suscripciones s JOIN planes p ON s.id_plan = p.id_plan WHERE s.id_usuario = ? ORDER BY s.fecha_inicio DESC");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public static function getActiveByUserId($userId) {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM suscripciones WHERE id_usuario = ? AND estado = 'activa' AND fecha_fin > NOW() LIMIT 1");
        $stmt->execute([$userId]);
        return $stmt->fetch();
    }

    public static function findByStripeId($stripeId) {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM suscripciones WHERE stripe_subscription_id = ? LIMIT 1");
        $stmt->execute([$stripeId]);
        return $stmt->fetch();
    }

    public static function updateStatus($id, $status) {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("UPDATE suscripciones SET estado = ? WHERE id_suscripcion = ?");
        $stmt->execute([$status, $id]);
    }

    public static function updateEndDate($id, $newDate) {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("UPDATE suscripciones SET fecha_fin = ? WHERE id_suscripcion = ?");
        $stmt->execute([$newDate, $id]);
    }
}
