<?php
require_once __DIR__ . '/../config/database.php';

class Payment {
    public static function create($userId, $subscriptionId, $provider, $transactionId, $amount, $currency = 'MXN') {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("INSERT INTO pagos (id_usuario, id_suscripcion, proveedor, id_transaccion, monto, moneda, estado, fecha_pago) VALUES (?, ?, ?, ?, ?, ?, 'exitoso', NOW())");
        $stmt->execute([$userId, $subscriptionId, $provider, $transactionId, $amount, $currency]);
        return $pdo->lastInsertId();
    }

    public static function findByTransactionId($transactionId) {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM pagos WHERE id_transaccion = ? LIMIT 1");
        $stmt->execute([$transactionId]);
        return $stmt->fetch();
    }
}
