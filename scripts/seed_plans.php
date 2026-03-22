<?php
require_once __DIR__ . '/../config/database.php';

try {
    $pdo = Database::getConnection();
    // Check if plans exist
    $stmt = $pdo->query("SELECT count(*) FROM planes");
    if ($stmt->fetchColumn() == 0) {
        $plans = [
            ['CÓDIGO AVANZADO', 'Optimización total. Datos, métricas y conciencia corporal.', 499.90, 30],
            ['CÓDIGO MAESTRO', 'Supervisión directa. Perfección técnica y mental.', 1490.00, 30]
        ];
        $stmt = $pdo->prepare("INSERT INTO planes (nombre, descripcion, precio, duracion_dias) VALUES (?, ?, ?, ?)");
        foreach ($plans as $p) {
            $stmt->execute($p);
        }
        echo json_encode(['success' => true, 'message' => 'Planes insertados.']);
    } else {
        echo json_encode(['success' => true, 'message' => 'Planes ya existen.']);
    }
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
