<?php
require_once __DIR__ . '/../config/database.php';

class Statistic {
    public static function log($userId, $type, $refId = null) {
        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare("INSERT INTO estadisticas (id_usuario, tipo_evento, referencia_id, fecha_evento) VALUES (?, ?, ?, NOW())");
            $stmt->execute([$userId, $type, $refId]);
        } catch (Exception $e) {
            // Silently fail for statistics to not disrupt main flow
            error_log("Error logging statistic: " . $e->getMessage());
        }
    }
}
