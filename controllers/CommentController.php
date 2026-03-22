<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

final class CommentController {
    public static function create(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { json(['success'=>false, 'message'=>'Método no permitido'],405); return; }
        $user = App::authenticate();
        $token = $_POST['csrf_token'] ?? '';
        if (!verify_csrf((string)$token)) { json(['success'=>false,'message'=>'Token de seguridad inválido'],403); return; }
        $content = trim((string)($_POST['comentario'] ?? ''));
        if (strlen($content) < 5 || strlen($content) > 5000) { json(['success'=>false,'message'=>'Comentario inválido (min 5 chars)'],422); return; }
        $pdo = db();
        self::ensureTable($pdo);
        $stmt = $pdo->prepare('INSERT INTO comentarios (id_usuario, contenido, estado) VALUES (?,?,?)');
        $stmt->execute([(int)$user['id_usuario'], $content, 'visible']);
        require_once __DIR__ . '/../models/Notification.php';
        $excerpt = mb_substr($content, 0, 120);
        Notification::enqueue([
            'target_role' => 'admin',
            'event_type' => 'new_comment',
            'priority' => 'info',
            'payload' => [
                'user_id' => (int)$user['id_usuario'],
                'user_name' => $user['nombre'] ?? ('Usuario #' . (int)$user['id_usuario']),
                'excerpt' => $excerpt,
                'date' => date('d/m/Y')
            ],
            'channels' => ['in_app']
        ]);
        Notification::processPending(10);
        json(['success'=>true],201);
    }
    private static function ensureTable(PDO $pdo): void {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS comentarios (
                id_comentario INT UNSIGNED NOT NULL AUTO_INCREMENT,
                id_usuario INT UNSIGNED NOT NULL,
                contenido TEXT NOT NULL,
                estado ENUM('visible','oculto') NOT NULL DEFAULT 'visible',
                PRIMARY KEY (id_comentario),
                CONSTRAINT fk_comentarios_usuario
                    FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario)
                    ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}
