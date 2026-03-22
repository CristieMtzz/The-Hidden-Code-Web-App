<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/app.php';

final class Notification
{
    public static function ensureSchema($pdo = null): void {
        $pdo = $pdo ?: Database::getConnection();
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS notificaciones_queue (
                id_queue        INT UNSIGNED NOT NULL AUTO_INCREMENT,
                target_user_id  INT UNSIGNED NULL,
                target_role     ENUM('user','coach','admin') NULL,
                event_type      VARCHAR(40) NOT NULL,
                priority        ENUM('critical','info') NOT NULL DEFAULT 'info',
                lang            CHAR(2) NOT NULL DEFAULT 'es',
                payload         JSON NOT NULL,
                channels        JSON NOT NULL DEFAULT ('[\"in_app\"]'),
                status          ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
                attempts        TINYINT UNSIGNED NOT NULL DEFAULT 0,
                created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                processed_at    DATETIME NULL,
                PRIMARY KEY (id_queue),
                INDEX idx_notifq_status (status),
                INDEX idx_notifq_target (target_user_id, target_role)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS notificaciones_logs (
                id_log      INT UNSIGNED NOT NULL AUTO_INCREMENT,
                id_queue    INT UNSIGNED NOT NULL,
                id_usuario  INT UNSIGNED NULL,
                channel     VARCHAR(20) NOT NULL,
                status      ENUM('ok','skipped','failed') NOT NULL,
                error_msg   VARCHAR(255) NULL,
                created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id_log),
                INDEX idx_notifl_queue (id_queue),
                CONSTRAINT fk_notifl_queue FOREIGN KEY (id_queue) REFERENCES notificaciones_queue(id_queue)
                    ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS notification_prefs (
                user_id       INT UNSIGNED NOT NULL PRIMARY KEY,
                mute_info     TINYINT(1) NOT NULL DEFAULT 0,
                channels      JSON NOT NULL DEFAULT ('[\"in_app\"]'),
                locale        CHAR(2) NOT NULL DEFAULT 'es',
                updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT fk_notifprefs_user FOREIGN KEY (user_id) REFERENCES usuarios(id_usuario)
                    ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
    }

    public static function enqueue(array $opts): void {
        $pdo = Database::getConnection();
        self::ensureSchema($pdo);
        $event = [
            'target_user_id' => $opts['target_user_id'] ?? null,
            'target_role'    => $opts['target_role']    ?? null,
            'event_type'     => (string)$opts['event_type'],
            'priority'       => $opts['priority'] ?? 'info',
            'lang'           => $opts['lang'] ?? 'es',
            'payload'        => $opts['payload'] ?? [],
            'channels'       => $opts['channels'] ?? ['in_app'],
        ];
        $stmt = $pdo->prepare("
            INSERT INTO notificaciones_queue (target_user_id, target_role, event_type, priority, lang, payload, channels)
            VALUES (:uid, :role, :type, :priority, :lang, :payload, :channels)
        ");
        $stmt->execute([
            ':uid'      => $event['target_user_id'],
            ':role'     => $event['target_role'],
            ':type'     => $event['event_type'],
            ':priority' => $event['priority'],
            ':lang'     => $event['lang'],
            ':payload'  => json_encode($event['payload'], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
            ':channels' => json_encode($event['channels'], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
        ]);
    }

    public static function compose(string $eventType, string $lang, array $data): array {
        $t = function($es, $en) use ($lang) { return $lang === 'en' ? $en : $es; };
        switch ($eventType) {
            case 'routine_assigned':
                $name = $data['routine_name'] ?? 'Rutina';
                return [
                    'title' => $t('Nueva rutina asignada', 'New routine assigned'),
                    'message' => $t("Tu coach te asignó una nueva rutina: $name.", "Your coach assigned you a new routine: $name.")
                ];
            case 'routine_completed':
                $u = $data['user_name'] ?? 'Usuario';
                $name = $data['routine_name'] ?? 'Rutina';
                return [
                    'title' => $t('Rutina completada', 'Routine completed'),
                    'message' => $t("$u completó la rutina: $name.", "$u completed the routine: $name.")
                ];
            case 'plan_completed':
                $user = $data['user_name'] ?? 'Usuario';
                return [
                    'title' => $t('Plan completado', 'Plan completed'),
                    'message' => $t("$user completó su plan de rutinas.", "$user completed their training plan.")
                ];
            case 'plan_purchase':
                $user = $data['user_name'] ?? 'Usuario';
                $plan = $data['plan_name'] ?? 'Plan';
                return [
                    'title' => $t('Nuevo pago de plan', 'New plan purchase'),
                    'message' => $t("$user adquirió el plan $plan.", "$user purchased the $plan plan.")
                ];
            case 'new_user':
                $user = $data['user_name'] ?? 'Usuario';
                return [
                    'title' => $t('Nuevo registro', 'New registration'),
                    'message' => $t("$user se registró en la plataforma.", "$user registered on the platform.")
                ];
            case 'new_comment':
                $user = $data['user_name'] ?? 'Usuario';
                $excerpt = $data['excerpt'] ?? '';
                return [
                    'title' => $t('Nuevo comentario', 'New comment'),
                    'message' => $t("$user dejó un comentario: \"$excerpt\".", "$user left a comment: \"$excerpt\".")
                ];
            case 'routine_edited':
                $u = $data['user_name'] ?? 'Usuario';
                $name = $data['routine_name'] ?? 'Rutina';
                return [
                    'title' => $t('Rutina editada', 'Routine edited'),
                    'message' => $t("$u editó la rutina: $name.", "$u edited the routine: $name.")
                ];
            default:
                return ['title' => 'Notificación', 'message' => json_encode($data)];
        }
    }

    public static function processPending(int $limit = 50): int {
        $pdo = Database::getConnection();
        self::ensureSchema($pdo);
        $stmt = $pdo->prepare("SELECT * FROM notificaciones_queue WHERE status = 'pending' ORDER BY id_queue ASC LIMIT :lim");
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $processed = 0;
        foreach ($rows as $row) {
            $recipients = self::resolveRecipients($row);
            $payload = json_decode($row['payload'] ?? '[]', true) ?: [];
            $channels = json_decode($row['channels'] ?? '["in_app"]', true) ?: ['in_app'];
            $okAny = false;
            foreach ($recipients as $uid) {
                $lang = self::resolveLocale($uid, $row['lang']);
                $tpl = self::compose($row['event_type'], $lang, $payload);
                if (!self::shouldDeliver($uid, $row['priority'])) {
                    self::log($row['id_queue'], $uid, 'in_app', 'skipped', 'Muted by user preferences');
                    continue;
                }
                if (in_array('in_app', $channels, true)) {
                    $ok = self::deliverInApp($uid, $row['priority'], $tpl['message']);
                    self::log($row['id_queue'], $uid, 'in_app', $ok ? 'ok' : 'failed', $ok ? null : 'DB insert error');
                    $okAny = $okAny || $ok;
                }
                // Email/SMS channels could be added here; for GDPR, avoid storing full PII in logs
            }
            $upd = $pdo->prepare("UPDATE notificaciones_queue SET status = :st, processed_at = NOW() WHERE id_queue = :id");
            $upd->execute([':st' => $okAny ? 'sent' : 'failed', ':id' => $row['id_queue']]);
            $processed++;
        }
        return $processed;
    }

    private static function resolveLocale(int $userId, string $fallback): string {
        $pdo = Database::getConnection();
        try {
            $stmt = $pdo->prepare("SELECT locale FROM notification_prefs WHERE user_id = ?");
            $stmt->execute([$userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && isset($row['locale']) && $row['locale'] !== '') {
                return (string)$row['locale'];
            }
        } catch (Exception $e) {}
        return $fallback ?: 'es';
    }

    private static function shouldDeliver(int $userId, string $priority): bool {
        return true;
    }

    private static function deliverInApp(int $userId, string $priority, string $message): bool {
        $pdo = Database::getConnection();
        try {
            $stmt = $pdo->prepare("INSERT INTO notificaciones (id_usuario, tipo, mensaje) VALUES (?, ?, ?)");
            $stmt->execute([$userId, $priority === 'critical' ? 'warning' : 'info', $message]);
            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    private static function log(int $queueId, ?int $userId, string $channel, string $status, ?string $err): void {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("INSERT INTO notificaciones_logs (id_queue, id_usuario, channel, status, error_msg) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$queueId, $userId, $channel, $status, $err]);
    }

    private static function resolveRecipients(array $row): array {
        $uids = [];
        if (!empty($row['target_user_id'])) {
            $uids[] = (int)$row['target_user_id'];
        } elseif (!empty($row['target_role'])) {
            $role = $row['target_role'];
            $pdo = Database::getConnection();
            if ($role === 'coach' && isset($row['payload'])) {
                $payload = json_decode($row['payload'] ?? '[]', true) ?: [];
                $userId = isset($payload['user_id']) ? (int)$payload['user_id'] : null;
                if ($userId) {
                    $stmt = $pdo->prepare("SELECT DISTINCT id_coach FROM rutinas WHERE id_usuario = :uid AND id_coach IS NOT NULL ORDER BY fecha_creacion DESC LIMIT 1");
                    $stmt->execute([':uid' => $userId]);
                    $c = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($c && isset($c['id_coach'])) {
                        $uids[] = (int)$c['id_coach'];
                    }
                }
            }
            if (empty($uids)) {
                $stmt = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE rol = :role");
                $stmt->execute([':role' => $role]);
                $uids = array_map('intval', array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'id_usuario'));
            }
        }
        return array_values(array_unique(array_filter($uids, fn($v) => (int)$v > 0)));
    }
}
